<?php

namespace App\Modules\Yunlaba\Services;

use App\Modules\ExpressPickup\Models\ExpressPickupOrder;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\OrderItem;
use App\Modules\Store\Models\Store;
use App\Modules\Yunlaba\DTO\DeliveryOrderData;
use App\Modules\Yunlaba\Jobs\PushYunlabaRecordJob;
use App\Modules\Yunlaba\Models\YunlabaDelivery;
use App\Modules\Yunlaba\Models\YunlabaPushRecord;
use App\Modules\Yunlaba\Models\YunlabaStoreMapping;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class YunlabaPushService
{
    public function __construct(
        private readonly YunlabaClient $client,
        private readonly YunlabaPayloadFactory $payloads,
        private readonly YunlabaSettingsService $settings,
    ) {}

    public function queueExpressCreate(ExpressPickupOrder $order): ?YunlabaPushRecord
    {
        if (! $this->enabled()) {
            return null;
        }
        $mapping = YunlabaStoreMapping::query()
            ->where('kind', YunlabaStoreMapping::KIND_CAMPUS)
            ->where('campus_id', $order->campus_id)
            ->where('status', YunlabaStoreMapping::STATUS_ACTIVE)
            ->first();
        $delivery = YunlabaDelivery::query()->firstOrCreate(
            ['express_pickup_order_id' => $order->id],
            [
                'mapping_id' => $mapping?->id,
                'external_order_no' => $order->order_no,
                'status' => YunlabaDelivery::STATUS_PENDING,
            ],
        );
        if ($delivery->mapping_id === null && $mapping !== null) {
            $delivery->update(['mapping_id' => $mapping->id]);
        }

        return $this->enqueue($delivery, YunlabaPushRecord::ACTION_CREATE, 'create');
    }

    public function isExpressDispatched(ExpressPickupOrder $order): bool
    {
        return YunlabaDelivery::query()->where('express_pickup_order_id', $order->id)->exists();
    }

    public function queueExpressCancel(ExpressPickupOrder $order, string $reason): ?YunlabaPushRecord
    {
        if (! $this->enabled()) {
            return null;
        }
        $delivery = YunlabaDelivery::query()->where('express_pickup_order_id', $order->id)->first();
        if ($delivery === null) {
            return null;
        }

        return $this->enqueue($delivery, YunlabaPushRecord::ACTION_CANCEL, 'cancel', $reason);
    }

    /** @return Collection<int, YunlabaDelivery> */
    public function prepareStoreDeliveries(Order $order): Collection
    {
        if (! $this->enabled()
            || $order->fulfillment_type !== 'logistics'
            || $order->store_fulfillment_mode !== 'delivery'
            || $order->paid_at === null) {
            return new Collection;
        }

        $order->loadMissing('items');
        $deliveries = new Collection;
        foreach ($order->items->whereNotNull('store_id')->groupBy('store_id') as $storeId => $items) {
            $mapping = YunlabaStoreMapping::query()
                ->where('kind', YunlabaStoreMapping::KIND_STORE)
                ->where('store_id', $storeId)
                ->where('status', YunlabaStoreMapping::STATUS_ACTIVE)
                ->first();
            $delivery = YunlabaDelivery::query()->firstOrCreate(
                ['order_id' => $order->id, 'store_id' => $storeId],
                [
                    'mapping_id' => $mapping?->id,
                    'external_order_no' => $order->order_no.'-'.$items->first()->store->public_id,
                    'status' => 'awaiting_confirmation',
                ],
            );
            if ($delivery->mapping_id === null && $mapping !== null) {
                $delivery->update(['mapping_id' => $mapping->id]);
            }
            $deliveries->push($delivery);
        }

        return $deliveries;
    }

    public function confirmStoreDelivery(YunlabaDelivery $delivery): YunlabaPushRecord
    {
        if (! $this->enabled()) {
            throw ValidationException::withMessages(['delivery' => '云喇叭配送尚未启用。']);
        }
        if ($delivery->order_id === null || $delivery->store_id === null) {
            throw ValidationException::withMessages(['delivery' => '该配送单不是商城门店配送单。']);
        }
        if (! in_array($delivery->status, ['awaiting_confirmation', YunlabaDelivery::STATUS_PENDING], true)) {
            throw ValidationException::withMessages(['delivery' => '配送单当前不可确认接单。']);
        }
        $delivery->update(['status' => YunlabaDelivery::STATUS_PENDING]);

        return $this->enqueue($delivery, YunlabaPushRecord::ACTION_CREATE, 'create');
    }

    public function pushDelivery(YunlabaDelivery $delivery): YunlabaPushRecord
    {
        if (! $this->enabled()) {
            throw ValidationException::withMessages(['delivery' => '云喇叭配送尚未启用。']);
        }
        if (! in_array($delivery->status, [YunlabaDelivery::STATUS_AWAITING_CONFIRMATION, YunlabaDelivery::STATUS_PENDING], true)) {
            throw ValidationException::withMessages(['delivery' => '配送单当前不可执行创建推送。']);
        }
        $record = $delivery->pushRecords()->where('action', YunlabaPushRecord::ACTION_CREATE)->latest('id')->first();
        if ($record !== null) {
            if ($record->status === YunlabaPushRecord::STATUS_SUCCEEDED) {
                throw ValidationException::withMessages(['delivery' => '创建订单已成功推送，不能重复执行。']);
            }
            if ($delivery->status === YunlabaDelivery::STATUS_AWAITING_CONFIRMATION) {
                $delivery->update(['status' => YunlabaDelivery::STATUS_PENDING]);
            }
            $this->retryNow($record);

            return $record->fresh();
        }
        if ($delivery->order_id !== null) {
            return $this->confirmStoreDelivery($delivery);
        }

        return $this->enqueue($delivery, YunlabaPushRecord::ACTION_CREATE, 'create');
    }

    public function urge(YunlabaDelivery $delivery, string $eventKey): YunlabaPushRecord
    {
        return $this->enqueue($delivery, YunlabaPushRecord::ACTION_URGE, 'urge:'.$eventKey);
    }

    /**
     * 店长催单：归属校验 + 状态校验 + 创建推送成功校验 + 限频幂等。
     * 限频通过「时间桶」幂等键实现：同一 cooldown 窗口内重复调用命中同一 push_record，不再派发。
     *
     * @return array{delivery: YunlabaDelivery, push_record: YunlabaPushRecord}
     */
    public function urgeForStoreManager(Store $store, string $publicId): array
    {
        if (! $this->enabled()) {
            throw ValidationException::withMessages(['delivery' => '云喇叭配送尚未启用。']);
        }

        return DB::transaction(function () use ($store, $publicId): array {
            $delivery = YunlabaDelivery::query()
                ->where('store_id', $store->id)
                ->where('public_id', $publicId)
                ->lockForUpdate()
                ->first();
            if ($delivery === null || $delivery->order_id === null) {
                throw ValidationException::withMessages(['delivery' => '配送单不存在。']);
            }

            $urgeable = [
                YunlabaDelivery::STATUS_ACCEPTED,
                YunlabaDelivery::STATUS_ARRIVED,
                YunlabaDelivery::STATUS_PICKED_UP,
                YunlabaDelivery::STATUS_DELIVERING,
            ];
            if (! in_array($delivery->status, $urgeable, true)) {
                throw ValidationException::withMessages(['delivery' => '配送单当前状态不可催单。']);
            }

            $createSucceeded = $delivery->pushRecords()
                ->where('action', YunlabaPushRecord::ACTION_CREATE)
                ->where('status', YunlabaPushRecord::STATUS_SUCCEEDED)
                ->exists();
            if (! $createSucceeded) {
                throw ValidationException::withMessages(['delivery' => '订单尚未推送成功，暂不能催单。']);
            }

            $cooldown = max(0, (int) ($this->settings->effective()['urge_cooldown_seconds'] ?? 300));
            $timestamp = now()->timestamp;
            $bucket = $cooldown > 0 ? (string) floor($timestamp / $cooldown) : (string) $timestamp;
            $record = $this->urge($delivery, 'store-manager:'.$delivery->public_id.':'.$bucket);
            if (! $record->wasRecentlyCreated) {
                throw ValidationException::withMessages([
                    'delivery' => '催单过于频繁，请于 '.now()->addSeconds($cooldown > 0 ? $cooldown : 1)->toDateTimeString().' 后再试。',
                ]);
            }

            return [
                'delivery' => $delivery->fresh(),
                'push_record' => $record,
            ];
        });
    }

    public function dispatch(int $recordId): void
    {
        $record = DB::transaction(function () use ($recordId): ?YunlabaPushRecord {
            $locked = YunlabaPushRecord::query()->lockForUpdate()->find($recordId);
            if ($locked === null || in_array($locked->status, [YunlabaPushRecord::STATUS_SUCCEEDED, YunlabaPushRecord::STATUS_FAILED], true)) {
                return null;
            }
            if ($locked->status === YunlabaPushRecord::STATUS_PROCESSING && $locked->dispatched_at?->greaterThan(now()->subMinutes(5))) {
                return null;
            }
            if ($locked->attempts >= (int) $this->settings->effective()['retry_limit']) {
                $locked->update(['status' => YunlabaPushRecord::STATUS_FAILED, 'last_error' => '已达到自动重试上限，请人工处理。']);

                return null;
            }
            $locked->update([
                'attempts' => $locked->attempts + 1,
                'status' => YunlabaPushRecord::STATUS_PROCESSING,
                'dispatched_at' => now(),
                'next_retry_at' => now()->addMinutes(5),
                'last_error' => null,
            ]);

            return $locked->fresh(['delivery.mapping.store', 'delivery.mapping.campus', 'delivery.expressPickupOrder', 'delivery.order.items.store', 'delivery.store']);
        });
        if ($record === null) {
            return;
        }

        try {
            $payload = $this->payloadFor($record);
            $response = match ($record->action) {
                YunlabaPushRecord::ACTION_CREATE => $this->client->createOrder($payload),
                YunlabaPushRecord::ACTION_URGE => $this->client->urgeOrder($payload),
                YunlabaPushRecord::ACTION_CANCEL => $this->client->cancelOrder($payload),
                default => throw new RuntimeException('不支持的云喇叭推送动作。'),
            };
            DB::transaction(function () use ($record, $payload, $response): void {
                $locked = YunlabaPushRecord::query()->lockForUpdate()->findOrFail($record->id);
                $locked->update([
                    'payload' => $payload,
                    'response' => $response,
                    'status' => YunlabaPushRecord::STATUS_SUCCEEDED,
                    'next_retry_at' => null,
                    'succeeded_at' => now(),
                    'last_error' => null,
                ]);
                if ($locked->action === YunlabaPushRecord::ACTION_CREATE && $locked->delivery !== null) {
                    $externalOrderNo = $this->client->externalOrderNo($response, (string) $locked->delivery->external_order_no);
                    $locked->delivery->update(['external_order_no' => $externalOrderNo]);
                }
            });
        } catch (Throwable $exception) {
            $this->recordFailure($record->id, $exception);
        }
    }

    public function retryDue(int $limit = 50): int
    {
        $ids = YunlabaPushRecord::query()
            ->whereIn('status', [YunlabaPushRecord::STATUS_PENDING, YunlabaPushRecord::STATUS_RETRYING, YunlabaPushRecord::STATUS_PROCESSING])
            ->whereNotNull('next_retry_at')
            ->where('next_retry_at', '<=', now())
            ->oldest('next_retry_at')
            ->limit($limit)
            ->pluck('id');
        foreach ($ids as $id) {
            PushYunlabaRecordJob::dispatch((int) $id);
        }

        return $ids->count();
    }

    public function retryNow(YunlabaPushRecord $record): void
    {
        $record->update([
            'attempts' => 0,
            'status' => YunlabaPushRecord::STATUS_PENDING,
            'next_retry_at' => now(),
            'last_error' => null,
            'response' => null,
            'dispatched_at' => null,
            'succeeded_at' => null,
        ]);
        $this->dispatchAfterCommit($record->id);
    }

    private function enqueue(YunlabaDelivery $delivery, string $action, string $eventKey, string $reason = ''): YunlabaPushRecord
    {
        $key = 'yunlaba:'.$action.':'.$delivery->public_id.':'.hash('sha256', $eventKey);
        $record = YunlabaPushRecord::query()->firstOrCreate(
            ['idempotency_key' => $key],
            [
                'delivery_id' => $delivery->id,
                'action' => $action,
                'payload' => $action === YunlabaPushRecord::ACTION_CANCEL ? ['reason' => $reason] : null,
                'status' => YunlabaPushRecord::STATUS_PENDING,
                'next_retry_at' => now(),
            ],
        );
        if ($record->wasRecentlyCreated) {
            $this->dispatchAfterCommit($record->id);
        }

        return $record;
    }

    private function dispatchAfterCommit(int $recordId): void
    {
        DB::afterCommit(fn () => PushYunlabaRecordJob::dispatch($recordId));
    }

    /** @return array<string, mixed> */
    private function payloadFor(YunlabaPushRecord $record): array
    {
        $delivery = $record->delivery;
        if ($delivery === null || ! filled($delivery->external_order_no)) {
            throw new RuntimeException('云喇叭配送单不存在或缺少订单号。');
        }

        if ($record->action === YunlabaPushRecord::ACTION_CREATE) {
            return $this->payloads->create($this->deliveryData($delivery));
        }
        // 催单/取消均需携带 source 与 shop_id（官方文档要求）
        $shopId = (string) $this->resolveMapping($delivery)->external_shop_id;

        return match ($record->action) {
            YunlabaPushRecord::ACTION_URGE => $this->payloads->urge((string) $delivery->external_order_no, $shopId),
            YunlabaPushRecord::ACTION_CANCEL => $this->payloads->cancel(
                (string) $delivery->external_order_no,
                (string) ($record->payload['reason'] ?? '商家取消订单'),
                $shopId,
            ),
            default => throw new RuntimeException('不支持的云喇叭推送动作。'),
        };
    }

    private function deliveryData(YunlabaDelivery $delivery): DeliveryOrderData
    {
        $mapping = $this->resolveMapping($delivery);

        if ($delivery->expressPickupOrder !== null) {
            $order = $delivery->expressPickupOrder;

            return new DeliveryOrderData(
                'express_pickup',
                (string) $delivery->external_order_no,
                (string) $mapping->external_shop_id,
                $order->pickup_site,
                $order->pickup_site,
                $order->contact_phone,
                $order->contact_name,
                $order->contact_phone,
                $order->deliver_building.' '.$order->deliver_address,
                [[
                    'name' => $order->package_info ?: '快递包裹',
                    'quantity' => $order->package_count,
                    'pickup_code' => $order->pickup_code,
                ]],
                $order->total_cents,
                $order->expected_at?->toIso8601String(),
                $order->remark,
                (int) $order->id,
                (string) $order->order_no,
            );
        }

        $order = $delivery->order;
        $store = $delivery->store;
        if ($order === null || $store === null) {
            throw new RuntimeException('商城配送单关联数据不完整。');
        }
        $address = $order->address_snapshot ?? [];
        $items = $order->items->where('store_id', $delivery->store_id)->values();

        return new DeliveryOrderData(
            'store_order',
            (string) $delivery->external_order_no,
            (string) $mapping->external_shop_id,
            $store->name,
            (string) $store->address,
            (string) ($store->service_phone ?: $store->contact_phone),
            (string) ($address['recipient_name'] ?? ''),
            (string) ($address['phone'] ?? ''),
            $this->receiverAddress($address),
            $items->map(fn (OrderItem $item): array => [
                'name' => $item->product_name.' '.$item->sku_name,
                'quantity' => $item->quantity,
            ])->all(),
            $items->sum('paid_cash_amount') + $items->sum('shipping_allocated'),
            $order->fulfill_by?->toIso8601String(),
            $order->remark,
            (int) $order->id,
            (string) $order->order_no,
            isset($address['latitude']) ? (string) $address['latitude'] : null,
            isset($address['longitude']) ? (string) $address['longitude'] : null,
        );
    }

    private function resolveMapping(YunlabaDelivery $delivery): YunlabaStoreMapping
    {
        $mapping = $delivery->mapping;
        if ($mapping !== null && $mapping->status === YunlabaStoreMapping::STATUS_ACTIVE && filled($mapping->external_shop_id)) {
            return $mapping;
        }

        $mapping = YunlabaStoreMapping::query()
            ->where('status', YunlabaStoreMapping::STATUS_ACTIVE)
            ->whereNotNull('external_shop_id')
            ->when(
                $delivery->expressPickupOrder !== null,
                fn ($query) => $query->where('kind', YunlabaStoreMapping::KIND_CAMPUS)
                    ->where('campus_id', $delivery->expressPickupOrder->campus_id),
                fn ($query) => $query->where('kind', YunlabaStoreMapping::KIND_STORE)
                    ->where('store_id', $delivery->store_id),
            )
            ->first();
        if ($mapping === null) {
            throw new RuntimeException('云喇叭店铺尚未完成授权映射。');
        }
        $delivery->update(['mapping_id' => $mapping->id]);
        $delivery->setRelation('mapping', $mapping);

        return $mapping;
    }

    /** @param array<string, mixed> $address */
    private function receiverAddress(array $address): string
    {
        return collect([
            $address['province'] ?? null,
            $address['city'] ?? null,
            $address['district'] ?? null,
            $address['campus_address_path'] ?? null,
            $address['detail'] ?? null,
        ])->filter(fn ($value) => filled($value))->implode(' ');
    }

    private function recordFailure(int $recordId, Throwable $exception): void
    {
        $record = YunlabaPushRecord::query()->findOrFail($recordId);
        $message = $exception->getMessage();
        $unbound = $this->shopUnbound($message);
        if ($unbound) {
            $this->revokeMappingAfterUnbound($record, $message);
        }
        $failed = $unbound || $record->attempts >= (int) $this->settings->effective()['retry_limit'];
        $delay = min(3600, 60 * (2 ** max(0, $record->attempts - 1)));
        $record->update([
            'status' => $failed ? YunlabaPushRecord::STATUS_FAILED : YunlabaPushRecord::STATUS_RETRYING,
            'next_retry_at' => $failed ? null : now()->addSeconds($delay),
            'last_error' => mb_substr(($unbound ? '云喇叭店铺授权已失效，已自动解绑：' : '').$message, 0, 2000),
        ]);
    }

    private function shopUnbound(string $message): bool
    {
        // 兼容云喇叭真实错误：如「未查询到该shopId，请确认是否已经授权」「店铺信息不完整」。
        return (bool) preg_match(
            '/(店铺|门店|商户).{0,16}(未授权|未绑定|不存在|已解绑|授权已失效|授权过期|信息不完整)'
            .'|未查询到.{0,12}(shopId|店铺|门店)'
            .'|(shopId|店铺|门店).{0,16}(请确认是否已经授权|授权状态异常)'
            .'|shop.{0,24}(not\s*(found|exist|authorized|bound)|unbound|unauthorized)/iu',
            $message,
        );
    }

    private function revokeMappingAfterUnbound(YunlabaPushRecord $record, string $message): void
    {
        $mapping = $record->delivery?->mapping;
        if ($mapping === null || $mapping->status === YunlabaStoreMapping::STATUS_REVOKED) {
            return;
        }
        $payload = $mapping->payload ?? [];
        $payload['revocation'] = [
            'reason' => '云喇叭返回店铺未授权/未绑定，系统自动解绑。',
            'at' => now()->toIso8601String(),
            'auto' => true,
            'message' => mb_substr($message, 0, 500),
        ];
        $mapping->update([
            'status' => YunlabaStoreMapping::STATUS_REVOKED,
            'payload' => $payload,
        ]);
    }

    private function enabled(): bool
    {
        return (bool) $this->settings->effective()['enabled'];
    }
}
