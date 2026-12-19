<?php

namespace App\Modules\CardKey\Services;

use App\Models\User;
use App\Modules\CardKey\Models\CardKeyAuditLog;
use App\Modules\CardKey\Models\CardKeyItem;
use App\Modules\CardKey\Models\CardKeyStock;
use App\Modules\CardKey\Support\CardKeyScope;
use App\Modules\Fulfillment\Models\Fulfillment;
use App\Modules\Notification\Services\NotificationBusinessEventService;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\OrderItem;
use App\Modules\Product\Models\ProductSku;
use App\Modules\Refund\Models\Refund;
use App\Modules\Store\Models\StoreProductSku;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * 卡密自动发放：支付成功后按订单项分配、写入履约快照并完成订单履约状态。
 */
class CardKeyDeliveryService
{
    public function __construct(
        private readonly CardKeyCipher $cipher,
        private readonly CardKeyFieldService $fields,
        private readonly CardKeyContentService $content,
        private readonly CardKeyStockService $stocks,
        private readonly CardKeyAuditService $audit,
        private readonly NotificationBusinessEventService $events,
    ) {}

    /** 支付成功后自动发放；返回本次是否完成发放。 */
    public function deliver(Order $order): bool
    {
        return DB::transaction(function () use ($order): bool {
            $locked = Order::query()->with('items')->lockForUpdate()->findOrFail($order->id);
            if ($locked->status !== 'pending_fulfillment') {
                return false;
            }
            $cardItems = $this->cardKeyItems($locked);
            if ($cardItems->isEmpty()) {
                return false;
            }

            // 整单一次性锁定：任一订单项不足则整单不发放，避免部分发放后无法走原路退款。
            // 同一订单可能有多个卡密订单项共用同一个卡密池，卡密要等全部订单项分配完才改状态，
            // 因此必须排除本事务内已被前序订单项取走的卡密，否则会出现同一张卡发给两个订单项。
            $allocations = [];
            $claimedIds = [];
            foreach ($cardItems as $item) {
                $allocated = $this->lockAvailable($item, $claimedIds);
                if ($allocated->count() < (int) $item->quantity) {
                    $this->markStockout($locked, $item, $allocated->count());

                    return false;
                }
                $allocations[$item->id] = $allocated;
                $claimedIds = array_merge($claimedIds, $allocated->pluck('id')->all());
            }

            foreach ($cardItems as $item) {
                $this->issue($locked, $item, $allocations[$item->id]);
            }
            if ($locked->card_key_stockout_at !== null) {
                $locked->forceFill(['card_key_stockout_at' => null])->save();
            }
            $this->finalize($locked);
            $this->notify($locked);

            return true;
        });
    }

    /** 补货后重试待补货订单；返回成功发放的订单数。 */
    public function retryStockoutForStock(CardKeyStock $stock): int
    {
        $column = $stock->store_product_sku_id !== null ? 'store_sku_id' : 'product_sku_id';
        $skuId = $stock->store_product_sku_id ?? $stock->product_sku_id;
        if ($skuId === null) {
            return 0;
        }
        $orderIds = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereNotNull('orders.card_key_stockout_at')
            ->where('orders.status', 'pending_fulfillment')
            ->where('order_items.'.$column, $skuId)
            ->pluck('orders.id');
        $count = 0;
        foreach ($orderIds->unique() as $orderId) {
            $order = Order::query()->find((int) $orderId);
            if ($order !== null && $this->deliver($order)) {
                $count++;
            }
        }

        return $count;
    }

    /** 管理员退款成功后作废对应卡密，不回池。 */
    public function voidForRefund(Refund $refund): void
    {
        if ($refund->order_id === null) {
            return;
        }
        DB::transaction(function () use ($refund): void {
            foreach (DB::table('refund_items')->where('refund_id', $refund->id)->get() as $row) {
                $items = CardKeyItem::query()
                    ->where('order_item_id', $row->order_item_id)
                    ->where('status', CardKeyItem::STATUS_SOLD)
                    ->orderBy('id')
                    ->limit((int) $row->quantity)
                    ->lockForUpdate()
                    ->get();
                foreach ($items as $item) {
                    CardKeyItem::query()->whereKey($item->id)->update([
                        'status' => CardKeyItem::STATUS_VOIDED,
                        'voided_at' => now(),
                        'void_reason' => '订单退款作废',
                        'updated_at' => now(),
                    ]);
                    $stock = CardKeyStock::query()->find($item->card_key_stock_id);
                    if ($stock !== null) {
                        $this->stocks->voided($stock, 1, true);
                    }
                    DB::table('card_key_batches')->where('id', $item->card_key_batch_id)->update([
                        'sold_count' => DB::raw('sold_count - 1'),
                        'voided_count' => DB::raw('voided_count + 1'),
                        'updated_at' => now(),
                    ]);
                    $this->audit->record(
                        CardKeyAuditLog::ACTION_VOID_ITEM,
                        'system',
                        null,
                        '系统',
                        ['reason' => '订单退款作废', 'refund_no' => $refund->refund_no],
                        $item->card_key_stock_id,
                        $item->card_key_batch_id,
                        $item->id,
                        $refund->order_id,
                    );
                }
            }
        });
    }

    /** @return Collection<int,OrderItem> */
    private function cardKeyItems(Order $order): Collection
    {
        return $order->items->filter(fn (OrderItem $item): bool => (bool) $item->is_card_key)->values();
    }

    /**
     * @param  array<int,int>  $claimedIds  本事务内已被其它订单项占用的卡密 ID
     * @return Collection<int,CardKeyItem>
     */
    private function lockAvailable(OrderItem $item, array $claimedIds = []): Collection
    {
        $need = (int) $item->quantity;
        $result = new Collection;
        foreach ($this->candidateScopes($item) as $scope) {
            if ($result->count() >= $need) {
                break;
            }
            $stock = CardKeyStock::query()->where('scope_key', $scope->scopeKey())->first();
            if ($stock === null) {
                continue;
            }
            $rows = CardKeyItem::query()
                ->where('card_key_stock_id', $stock->id)
                ->where('status', CardKeyItem::STATUS_AVAILABLE)
                ->when($claimedIds !== [], fn ($query) => $query->whereNotIn('id', $claimedIds))
                ->orderBy('id')
                ->limit($need - $result->count())
                ->lockForUpdate()
                ->get();
            $result = $result->concat($rows);
        }

        return $result;
    }

    /**
     * 卡密池按订单项归属取唯一作用域：门店商品用门店池，平台商品用平台池。
     * 门店 SKU 与平台 SKU 是两套独立实体，不做跨池兜底，避免门店订单消耗平台卡密。
     *
     * @return array<int,CardKeyScope>
     */
    private function candidateScopes(OrderItem $item): array
    {
        if ($item->store_sku_id !== null && $item->store_id !== null) {
            return [CardKeyScope::store((int) $item->store_id, (int) $item->store_sku_id)];
        }
        if ($item->product_sku_id !== null) {
            return [CardKeyScope::platform((int) $item->product_sku_id)];
        }

        return [];
    }

    /** @param Collection<int,CardKeyItem> $cards */
    private function issue(Order $order, OrderItem $item, Collection $cards): void
    {
        $hash = hash('sha256', 'card-key-delivery:'.$item->public_id);
        if (Fulfillment::query()->where('idempotency_key_hash', $hash)->exists()) {
            return;
        }
        $sku = $this->skuFor($item);
        $values = $cards->map(fn (CardKeyItem $card): array => $this->cipher->decrypt($card->payload))->all();
        $built = $this->content->buildCards($this->fieldsForCards($cards), $values, $sku?->card_key_copy_template);

        $fulfillment = Fulfillment::query()->create([
            'fulfillment_no' => 'F'.now()->format('YmdHis').strtoupper(Str::random(8)),
            'order_id' => $order->id,
            'method' => 'virtual_delivery',
            'status' => 'delivered',
            'no_logistics_reason' => '卡密自动发放',
            'virtual_delivery_snapshot' => $this->content->snapshot($built, $sku?->card_key_delivery_note),
            'idempotency_key_hash' => $hash,
            'created_by_admin_id' => null,
            'created_by_user_id' => null,
            'fulfilled_at' => now(),
        ]);
        DB::table('fulfillment_items')->insert([
            'fulfillment_id' => $fulfillment->id,
            'order_item_id' => $item->id,
            'quantity' => (int) $item->quantity,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        CardKeyItem::query()->whereIn('id', $cards->pluck('id')->all())->update([
            'status' => CardKeyItem::STATUS_SOLD,
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'sold_at' => now(),
            'updated_at' => now(),
        ]);
        foreach ($cards->groupBy('card_key_stock_id') as $stockId => $group) {
            $stock = CardKeyStock::query()->find((int) $stockId);
            if ($stock !== null) {
                $this->stocks->sold($stock, $group->count());
            }
        }
        foreach ($cards->groupBy('card_key_batch_id') as $batchId => $group) {
            DB::table('card_key_batches')->where('id', $batchId)->update([
                'available_count' => DB::raw('available_count - '.$group->count()),
                'sold_count' => DB::raw('sold_count + '.$group->count()),
                'updated_at' => now(),
            ]);
        }

        $this->audit->record(
            CardKeyAuditLog::ACTION_DELIVER,
            'system',
            null,
            '系统自动发放',
            [
                'order_no' => $order->order_no,
                'order_item' => $item->public_id,
                'sku_name' => $item->sku_name,
                'quantity' => (int) $item->quantity,
                'cards' => $cards->pluck('public_id')->all(),
            ],
            (int) $cards->first()->card_key_stock_id,
            null,
            null,
            $order->id,
        );
    }

    /**
     * 合并本次实际命中池的字段配置，兼容门店池不足时混用平台池的情况。
     *
     * @param  Collection<int,CardKeyItem>  $cards
     * @return array<int,array{field_key:string,field_label:string,is_sensitive:bool,include_in_copy_all:bool}>
     */
    private function fieldsForCards(Collection $cards): array
    {
        $merged = [];
        foreach ($cards->pluck('card_key_stock_id')->unique() as $stockId) {
            $stock = CardKeyStock::query()->find((int) $stockId);
            if ($stock === null) {
                continue;
            }
            $scope = $stock->store_product_sku_id !== null
                ? CardKeyScope::store((int) $stock->store_id, (int) $stock->store_product_sku_id)
                : CardKeyScope::platform((int) $stock->product_sku_id);
            foreach ($this->fields->fields($scope) as $field) {
                $merged[$field['field_key']] ??= $field;
            }
        }

        return array_values($merged);
    }

    private function skuFor(OrderItem $item): ProductSku|StoreProductSku|null
    {
        return $item->store_sku_id !== null
            ? StoreProductSku::query()->find($item->store_sku_id)
            : ProductSku::query()->find($item->product_sku_id);
    }

    private function markStockout(Order $order, OrderItem $item, int $available): void
    {
        if ($order->card_key_stockout_at === null) {
            $order->forceFill(['card_key_stockout_at' => now()])->save();
        }
        $detail = [
            'order_no' => $order->order_no,
            'order_item' => $item->public_id,
            'sku_name' => $item->sku_name,
            'need' => (int) $item->quantity,
            'available' => $available,
        ];
        $this->audit->record(CardKeyAuditLog::ACTION_STOCKOUT, 'system', null, '系统', $detail, null, null, null, $order->id);
        Log::critical('card key stockout, order awaiting replenishment', $detail);
    }

    private function finalize(Order $order): void
    {
        $totalDone = (int) DB::table('fulfillment_items')
            ->join('fulfillments', 'fulfillments.id', '=', 'fulfillment_items.fulfillment_id')
            ->where('fulfillments.order_id', $order->id)
            ->sum('fulfillment_items.quantity');
        $total = (int) $order->items->sum('quantity');
        if ($total === 0 || $totalDone < $total || $order->status !== 'pending_fulfillment') {
            return;
        }
        $order->update([
            'status' => 'fulfilled',
            'shipped_at' => $order->shipped_at ?? now(),
            'auto_complete_at' => now()->addDays(7),
        ]);
        DB::table('order_status_changes')->insert([
            'order_id' => $order->id,
            'from_status' => 'pending_fulfillment',
            'to_status' => 'fulfilled',
            'event' => 'card_key_delivered',
            'reason' => '卡密已自动发放。',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function notify(Order $order): void
    {
        $user = User::query()->find($order->user_id);
        if ($user === null) {
            return;
        }
        $this->events->record($user, 'order_fulfilled', [
            'order_no' => $order->order_no,
            'tracking_text' => '卡密已自动发放，可在订单详情查看并一键复制',
        ], 'card-key-delivered:'.$order->public_id, ['order_id' => $order->public_id]);
    }
}
