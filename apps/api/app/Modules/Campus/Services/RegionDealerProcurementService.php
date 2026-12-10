<?php

namespace App\Modules\Campus\Services;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Campus\Models\DealerInventoryReservation;
use App\Modules\Campus\Models\DealerPurchaseOrder;
use App\Modules\Campus\Models\DealerPurchaseOrderItem;
use App\Modules\Campus\Models\RegionAssignment;
use App\Modules\Inventory\Models\Inventory;
use App\Modules\Inventory\Models\InventoryTransaction;
use App\Modules\Product\Models\Product;
use App\Modules\Product\Models\ProductSku;
use App\Modules\Product\Models\SkuPurchaseOption;
use App\Modules\Settings\Services\SystemSettingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RegionDealerProcurementService
{
    private const LEVELS = ['province', 'city', 'district'];

    public function __construct(
        private readonly RegionAgentScope $regions,
        private readonly SystemSettingService $settings,
    ) {}

    /** @return array{province_bps:int,city_bps:int,district_bps:int} */
    public function discounts(): array
    {
        $value = $this->settings->read('region_dealer.purchase_discounts')['value'];

        return [
            'province_bps' => (int) $value['province_bps'],
            'city_bps' => (int) $value['city_bps'],
            'district_bps' => (int) $value['district_bps'],
        ];
    }

    /** @return array{level:string,discount_bps:int,assignment:RegionAssignment} */
    public function bestDiscount(AdminUser $dealer): array
    {
        $this->assertDealer($dealer);
        $dealer->loadMissing('regionAssignments');
        $discounts = $this->discounts();
        $assignment = $dealer->regionAssignments
            ->filter(fn (RegionAssignment $item) => in_array($item->level, self::LEVELS, true))
            ->sort(function (RegionAssignment $left, RegionAssignment $right) use ($discounts): int {
                $byDiscount = $discounts[$left->level.'_bps'] <=> $discounts[$right->level.'_bps'];

                return $byDiscount !== 0 ? $byDiscount : array_search($left->level, self::LEVELS, true) <=> array_search($right->level, self::LEVELS, true);
            })->first();
        if (! $assignment instanceof RegionAssignment) {
            throw ValidationException::withMessages(['dealer' => ['请先在“省市区经销商”中为当前账号分配负责区域。']]);
        }

        return [
            'level' => $assignment->level,
            'discount_bps' => $discounts[$assignment->level.'_bps'],
            'assignment' => $assignment,
        ];
    }

    /** @return array<string,mixed> */
    public function catalog(AdminUser $dealer): array
    {
        $pricing = $this->bestDiscount($dealer);
        $products = Product::query()
            ->where('product_type', 'dealer')
            ->where('status', 'on_sale')
            ->with(['skus' => fn ($query) => $query->where('status', 'active')->with(['purchaseOptions', 'inventory'])])
            ->orderByDesc('id')
            ->get();

        return [
            'dealer_level' => $pricing['level'],
            'discount_bps' => $pricing['discount_bps'],
            'region_label' => $pricing['assignment']->label(),
            'discounts' => $this->discounts(),
            'items' => $products->flatMap(fn (Product $product) => $product->skus->map(
                fn (ProductSku $sku) => $this->catalogItem($product, $sku, $pricing['discount_bps']),
            ))->filter()->values()->all(),
        ];
    }

    /**
     * @param  array<int,array{sku_id:string,quantity:int}>  $items
     * @return array<string,mixed>
     */
    public function quote(AdminUser $dealer, array $items): array
    {
        $pricing = $this->bestDiscount($dealer);
        $skus = ProductSku::query()
            ->whereIn('public_id', array_column($items, 'sku_id'))
            ->with(['product', 'purchaseOptions'])
            ->get()->keyBy('public_id');
        $quotedItems = [];
        $retailAmount = 0;
        $purchaseAmount = 0;

        foreach ($items as $index => $line) {
            $sku = $skus->get($line['sku_id']);
            if (! $sku instanceof ProductSku) {
                throw ValidationException::withMessages(["items.{$index}.sku_id" => ['所选商品规格不存在。']]);
            }
            $option = $this->purchasableOption($sku);
            $quantity = (int) $line['quantity'];
            $retail = (int) $option->cash_amount;
            $purchase = $this->purchasePrice($retail, $pricing['discount_bps']);
            $retailSubtotal = $retail * $quantity;
            $purchaseSubtotal = $purchase * $quantity;
            $retailAmount += $retailSubtotal;
            $purchaseAmount += $purchaseSubtotal;
            $quotedItems[] = [
                'sku_id' => $sku->public_id,
                'product_id' => $sku->product->public_id,
                'product_name' => $sku->product->name,
                'sku_name' => $sku->name,
                'specs' => $sku->specs,
                'quantity' => $quantity,
                'retail_unit_amount' => $retail,
                'purchase_unit_amount' => $purchase,
                'retail_subtotal' => $retailSubtotal,
                'purchase_subtotal' => $purchaseSubtotal,
            ];
        }

        return [
            'dealer_level' => $pricing['level'],
            'discount_bps' => $pricing['discount_bps'],
            'region_label' => $pricing['assignment']->label(),
            'items' => $quotedItems,
            'retail_amount' => $retailAmount,
            'purchase_amount' => $purchaseAmount,
        ];
    }

    /** @param array<int,array{sku_id:string,quantity:int}> $items */
    public function create(AdminUser $dealer, array $items, array $delivery, string $idempotencyKey): DealerPurchaseOrder
    {
        $this->assertDealer($dealer);
        $hash = hash('sha256', $idempotencyKey);
        $existing = DealerPurchaseOrder::query()
            ->where('dealer_admin_user_id', $dealer->id)->where('idempotency_key_hash', $hash)->first();
        if ($existing) {
            return $existing->load(['items', 'dealer']);
        }

        return DB::transaction(function () use ($dealer, $items, $delivery, $hash): DealerPurchaseOrder {
            $quote = $this->quote($dealer, $items);
            $order = DealerPurchaseOrder::query()->create([
                'order_no' => 'DP'.now()->format('YmdHis').strtoupper(Str::random(8)),
                'dealer_admin_user_id' => $dealer->id,
                'dealer_level' => $quote['dealer_level'],
                'discount_bps' => $quote['discount_bps'],
                'retail_amount' => $quote['retail_amount'],
                'purchase_amount' => $quote['purchase_amount'],
                'recipient_name' => $delivery['recipient_name'],
                'recipient_phone' => $delivery['recipient_phone'],
                'shipping_address' => $delivery['shipping_address'],
                'remark' => $delivery['remark'] ?? null,
                'idempotency_key_hash' => $hash,
            ]);

            foreach ($quote['items'] as $line) {
                $sku = ProductSku::query()->where('public_id', $line['sku_id'])->firstOrFail();
                $item = $order->items()->create([
                    'product_sku_id' => $sku->id,
                    'product_public_id' => $line['product_id'],
                    'sku_public_id' => $line['sku_id'],
                    'product_name' => $line['product_name'],
                    'sku_name' => $line['sku_name'],
                    'specs_snapshot' => $line['specs'],
                    'dealer_level' => $quote['dealer_level'],
                    'discount_bps' => $quote['discount_bps'],
                    'retail_unit_amount' => $line['retail_unit_amount'],
                    'purchase_unit_amount' => $line['purchase_unit_amount'],
                    'quantity' => $line['quantity'],
                    'retail_subtotal' => $line['retail_subtotal'],
                    'purchase_subtotal' => $line['purchase_subtotal'],
                ]);
                $inventory = Inventory::query()->where('product_sku_id', $sku->id)->lockForUpdate()->firstOrCreate(['product_sku_id' => $sku->id]);
                $available = $inventory->on_hand_quantity - $inventory->reserved_quantity;
                if ($available < $item->quantity) {
                    throw ValidationException::withMessages(['items' => ["{$item->product_name} / {$item->sku_name} 可进货库存不足，当前可进货 {$available} 件。"]]);
                }
                DealerInventoryReservation::query()->create([
                    'dealer_purchase_order_item_id' => $item->id,
                    'inventory_id' => $inventory->id,
                    'quantity' => $item->quantity,
                ]);
                $this->recordInventory($inventory, $order, 0, $item->quantity, 'dealer_reserve', '经销商进货单预占库存', $dealer);
            }

            return $order->load(['items', 'dealer']);
        });
    }

    public function cancel(AdminUser $dealer, DealerPurchaseOrder $order, string $reason): DealerPurchaseOrder
    {
        $this->assertDealer($dealer);

        return DB::transaction(function () use ($dealer, $order): DealerPurchaseOrder {
            $locked = DealerPurchaseOrder::query()->whereKey($order->id)->where('dealer_admin_user_id', $dealer->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending_payment') {
                throw ValidationException::withMessages(['order' => ['只有待付款的进货单可以取消。']]);
            }
            $this->releaseReservations($locked, $dealer);
            $locked->update([
                'status' => 'cancelled', 'cancelled_at' => now(), 'lock_version' => $locked->lock_version + 1,
            ]);

            return $locked->fresh(['items', 'dealer']);
        });
    }

    public function confirmPayment(AdminUser $actor, DealerPurchaseOrder $order, string $reference, string $reason): DealerPurchaseOrder
    {
        return DB::transaction(function () use ($actor, $order, $reference, $reason): DealerPurchaseOrder {
            $locked = DealerPurchaseOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending_payment') {
                throw ValidationException::withMessages(['order' => ['只有待付款的进货单可以确认收款。']]);
            }
            $reservations = $this->reservations($locked);
            foreach ($reservations as $reservation) {
                $inventory = Inventory::query()->whereKey($reservation->inventory_id)->lockForUpdate()->firstOrFail();
                if ($reservation->status !== 'reserved' || $inventory->reserved_quantity < $reservation->quantity || $inventory->on_hand_quantity < $reservation->quantity) {
                    throw ValidationException::withMessages(['order' => ['库存预占状态异常，请先核查库存流水。']]);
                }
                $this->recordInventory($inventory, $locked, -$reservation->quantity, -$reservation->quantity, 'dealer_consume', '平台确认经销商线下收款：'.$reason, $actor);
                $reservation->update(['status' => 'consumed', 'consumed_at' => now()]);
            }
            $locked->update([
                'status' => 'paid', 'paid_at' => now(), 'payment_reference' => $reference,
                'confirmed_by_admin_id' => $actor->id, 'lock_version' => $locked->lock_version + 1,
            ]);

            return $locked->fresh(['items', 'dealer']);
        });
    }

    /**
     * 已付款进货单发货：只记录物流信息，库存已在确认收款时消耗。
     *
     * @param  array{carrier_code?:?string,carrier_name:string,tracking_no:string}  $shipping
     */
    public function ship(AdminUser $actor, DealerPurchaseOrder $order, array $shipping): DealerPurchaseOrder
    {
        return DB::transaction(function () use ($actor, $order, $shipping): DealerPurchaseOrder {
            $locked = DealerPurchaseOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'paid') {
                throw ValidationException::withMessages(['order' => ['只有已付款的进货单可以发货。']]);
            }
            $locked->update([
                'status' => 'shipped',
                'carrier_code' => $shipping['carrier_code'] ?? null,
                'carrier_name' => $shipping['carrier_name'],
                'tracking_no' => $shipping['tracking_no'],
                'shipped_at' => now(),
                'shipped_by_admin_id' => $actor->id,
                'lock_version' => $locked->lock_version + 1,
            ]);

            return $locked->fresh(['items', 'dealer', 'shippedBy']);
        });
    }

    /** @return array<string,mixed> */
    public function dealerOrders(AdminUser $dealer, array $filters): array
    {
        $this->assertDealer($dealer);
        $query = DealerPurchaseOrder::query()->where('dealer_admin_user_id', $dealer->id);

        return $this->paginate($query, $filters);
    }

    /** @return array<string,mixed> */
    public function platformOrders(array $filters): array
    {
        $base = DealerPurchaseOrder::query()
            ->when(isset($filters['keyword']), function (Builder $query) use ($filters): void {
                $keyword = '%'.trim($filters['keyword']).'%';
                $query->where(fn (Builder $nested) => $nested->where('order_no', 'like', $keyword)
                    ->orWhere('tracking_no', 'like', $keyword)
                    ->orWhereHas('dealer', fn (Builder $dealer) => $dealer->where('account', 'like', $keyword)->orWhere('display_name', 'like', $keyword)));
            });

        // 与列表共用关键词过滤，唯独去掉 status 维度，保证各状态页签计数互斥且与列表一致。
        $statusCounts = (clone $base)
            ->reorder()
            ->selectRaw('status, COUNT(*) AS aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->map(fn ($value): int => (int) $value);
        $tabCounts = [
            'all' => (int) $statusCounts->sum(),
            'pending_payment' => (int) ($statusCounts->get('pending_payment') ?? 0),
            'paid' => (int) ($statusCounts->get('paid') ?? 0),
            'shipped' => (int) ($statusCounts->get('shipped') ?? 0),
            'cancelled' => (int) ($statusCounts->get('cancelled') ?? 0),
        ];
        $pendingPaymentAmountCents = (int) (clone $base)->where('status', 'pending_payment')->sum('purchase_amount');

        $result = $this->paginate($base, $filters);
        $result['summary'] = [
            'total' => $tabCounts['all'],
            'tab_counts' => $tabCounts,
            'pending_payment_amount_cents' => $pendingPaymentAmountCents,
        ];

        return $result;
    }

    public function dealerOrder(AdminUser $dealer, DealerPurchaseOrder $order): DealerPurchaseOrder
    {
        $this->assertDealer($dealer);
        abort_unless($order->dealer_admin_user_id === $dealer->id, 404);

        return $order->load(['items', 'dealer']);
    }

    /** @return array<string,mixed> */
    public function present(DealerPurchaseOrder $order): array
    {
        $order->loadMissing(['items', 'dealer', 'shippedBy', 'latestPrintJob']);

        return [
            'id' => $order->public_id,
            'order_no' => $order->order_no,
            'status' => $order->status,
            'dealer' => [
                'id' => $order->dealer->public_id,
                'account' => $order->dealer->account,
                'display_name' => $order->dealer->display_name,
            ],
            'dealer_level' => $order->dealer_level,
            'discount_bps' => $order->discount_bps,
            'retail_amount' => $order->retail_amount,
            'purchase_amount' => $order->purchase_amount,
            'recipient_name' => $order->recipient_name,
            'recipient_phone' => $order->recipient_phone,
            'shipping_address' => $order->shipping_address,
            'remark' => $order->remark,
            'payment_reference' => $order->payment_reference,
            'paid_at' => $order->paid_at?->toIso8601String(),
            'cancelled_at' => $order->cancelled_at?->toIso8601String(),
            'carrier_code' => $order->carrier_code,
            'carrier_name' => $order->carrier_name,
            'tracking_no' => $order->tracking_no,
            'shipped_at' => $order->shipped_at?->toIso8601String(),
            'shipped_by' => $order->shippedBy === null ? null : [
                'id' => $order->shippedBy->public_id,
                'display_name' => $order->shippedBy->display_name,
            ],
            'print' => $order->latestPrintJob === null ? null : [
                'id' => $order->latestPrintJob->public_id,
                'status' => $order->latestPrintJob->status,
                'source' => $order->latestPrintJob->source,
                'attempts' => $order->latestPrintJob->attempts,
                'error_message' => $order->latestPrintJob->error_message,
                'printed_at' => $order->latestPrintJob->printed_at?->toIso8601String(),
                'created_at' => $order->latestPrintJob->created_at?->toIso8601String(),
            ],
            'created_at' => $order->created_at?->toIso8601String(),
            'items' => $order->items->map(fn (DealerPurchaseOrderItem $item) => [
                'id' => $item->public_id,
                'product_name' => $item->product_name,
                'sku_name' => $item->sku_name,
                'specs' => $item->specs_snapshot,
                'dealer_level' => $item->dealer_level,
                'discount_bps' => $item->discount_bps,
                'retail_unit_amount' => $item->retail_unit_amount,
                'purchase_unit_amount' => $item->purchase_unit_amount,
                'quantity' => $item->quantity,
                'retail_subtotal' => $item->retail_subtotal,
                'purchase_subtotal' => $item->purchase_subtotal,
            ])->values()->all(),
        ];
    }

    private function assertDealer(AdminUser $admin): void
    {
        abort_unless($admin->status === 'active' && $this->regions->isRegionAgent($admin), 403, '仅状态正常的省市区经销商可执行进货操作。');
    }

    private function purchasePrice(int $retail, int $discountBps): int
    {
        return max(1, intdiv($retail * $discountBps + 5000, 10000));
    }

    private function purchasableOption(ProductSku $sku): SkuPurchaseOption
    {
        $option = $sku->purchaseOptions->first(fn (SkuPurchaseOption $option) => $option->purchase_mode === 'cash'
            && $option->enabled
            && (! $option->starts_at || $option->starts_at->lte(now()))
            && (! $option->ends_at || $option->ends_at->gt(now())));
        if ($sku->status !== 'active' || $sku->product->product_type !== 'dealer' || $sku->product->status !== 'on_sale' || ! $option) {
            throw ValidationException::withMessages(['items' => ["{$sku->product->name} / {$sku->name} 当前不可进货，请刷新采购目录。"]]);
        }

        return $option;
    }

    /** @return array<string,mixed>|null */
    private function catalogItem(Product $product, ProductSku $sku, int $discountBps): ?array
    {
        $option = $sku->purchaseOptions->first(fn (SkuPurchaseOption $option) => $option->purchase_mode === 'cash'
            && $option->enabled
            && (! $option->starts_at || $option->starts_at->lte(now()))
            && (! $option->ends_at || $option->ends_at->gt(now())));
        if (! $option) {
            return null;
        }
        $retail = (int) $option->cash_amount;

        return [
            'product_id' => $product->public_id,
            'product_name' => $product->name,
            'sku_id' => $sku->public_id,
            'sku_name' => $sku->name,
            'specs' => $sku->specs,
            'retail_amount' => $retail,
            'purchase_amount' => $this->purchasePrice($retail, $discountBps),
            'available_quantity' => max(0, ($sku->inventory?->on_hand_quantity ?? 0) - ($sku->inventory?->reserved_quantity ?? 0)),
        ];
    }

    private function recordInventory(Inventory $inventory, DealerPurchaseOrder $order, int $onHandChange, int $reservedChange, string $type, string $reason, AdminUser $actor): void
    {
        $onHandBefore = $inventory->on_hand_quantity;
        $reservedBefore = $inventory->reserved_quantity;
        $inventory->update([
            'on_hand_quantity' => $onHandBefore + $onHandChange,
            'reserved_quantity' => $reservedBefore + $reservedChange,
            'version' => $inventory->version + 1,
        ]);
        InventoryTransaction::query()->create([
            'inventory_id' => $inventory->id,
            'transaction_type' => $type,
            'on_hand_change' => $onHandChange,
            'reserved_change' => $reservedChange,
            'on_hand_before' => $onHandBefore,
            'on_hand_after' => $onHandBefore + $onHandChange,
            'reserved_before' => $reservedBefore,
            'reserved_after' => $reservedBefore + $reservedChange,
            'business_type' => 'dealer_purchase_order',
            'business_id' => $order->public_id,
            'admin_user_id' => $actor->id,
            'reason' => $reason,
            'idempotency_key_hash' => hash('sha256', $type.':'.$order->public_id.':'.$inventory->id),
        ]);
    }

    private function releaseReservations(DealerPurchaseOrder $order, AdminUser $actor): void
    {
        foreach ($this->reservations($order) as $reservation) {
            if ($reservation->status !== 'reserved') {
                continue;
            }
            $inventory = Inventory::query()->whereKey($reservation->inventory_id)->lockForUpdate()->firstOrFail();
            $this->recordInventory($inventory, $order, 0, -$reservation->quantity, 'dealer_release', '经销商取消进货单，释放预占库存', $actor);
            $reservation->update(['status' => 'released', 'released_at' => now()]);
        }
    }

    /** @return Collection<int,DealerInventoryReservation> */
    private function reservations(DealerPurchaseOrder $order): Collection
    {
        return DealerInventoryReservation::query()
            ->whereHas('item', fn (Builder $query) => $query->where('dealer_purchase_order_id', $order->id))
            ->lockForUpdate()->get();
    }

    /** @return array<string,mixed> */
    private function paginate(Builder $query, array $filters): array
    {
        $paginator = $query->with(['items', 'dealer'])->when(
            isset($filters['status']),
            fn (Builder $query) => $query->where('status', $filters['status']),
        )->orderByDesc('id')->paginate((int) ($filters['page_size'] ?? 20));

        return [
            'items' => $paginator->getCollection()->map(fn (DealerPurchaseOrder $order) => $this->present($order))->values(),
            'pagination' => [
                'page' => $paginator->currentPage(), 'page_size' => $paginator->perPage(),
                'total' => $paginator->total(), 'last_page' => $paginator->lastPage(),
            ],
        ];
    }
}
