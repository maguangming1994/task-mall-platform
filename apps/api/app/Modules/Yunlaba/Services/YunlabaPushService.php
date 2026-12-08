<?php

namespace App\Modules\Yunlaba\Services;

use App\Modules\Campus\Models\Campus;
use App\Modules\Campus\Services\CampusLocationResolver;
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
use Illuminate\Support\Facades\Log;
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
        if (! $this->expressExternalEnabled()) {
            return null;
        }
        $mapping = YunlabaStoreMapping::query()
            ->where('kind', YunlabaStoreMapping::KIND_CAMPUS)
            ->where('campus_id', $order->campus_id)
            ->where('status', YunlabaStoreMapping::STATUS_ACTIVE)
            ->first();
        $ready = $mapping !== null && filled($mapping->external_shop_id);
        if (! $ready) {
            Log::warning('yunlaba express delivery created without active campus mapping', [
                'express_pickup_order_id' => $order->id,
                'campus_id' => $order->campus_id,
            ]);
        }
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
        // 校区尚未完成云喇叭授权时先保留待推送，授权成功后再由映射恢复推送。
        if (! $ready) {
            return null;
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
        // 仅在创建推送已成功时才撤单，避免对云喇叭不存在的订单下发 order.cancel.push。
        $createSucceeded = $delivery->pushRecords()
            ->where('action', YunlabaPushRecord::ACTION_CREATE)
            ->where('status', YunlabaPushRecord::STATUS_SUCCEEDED)
            ->exists();
        if (! $createSucceeded) {
            return null;
        }

        return $this->enqueue($delivery, YunlabaPushRecord::ACTION_CANCEL, 'cancel', $reason);
    }

    /**
     * 商城订单整单退款/取消时，向云喇叭推送撤单（仅对已成功创建且未终结的配送单）。
     * 传入 storeId 时只撤销该门店的配送单，用于按门店整店退款的场景。
     */
    public function queueStoreCancel(Order $order, string $reason, ?int $storeId = null): ?YunlabaPushRecord
    {
        if (! $this->enabled()) {
            return null;
        }
        $terminal = [
            YunlabaDelivery::STATUS_DELIVERED,
            YunlabaDelivery::STATUS_CANCELLED,
            YunlabaDelivery::STATUS_EXCEPTION,
            YunlabaDelivery::STATUS_REFUNDED,
            YunlabaDelivery::STATUS_TIMEOUT,
        ];
        $record = null;
        foreach (YunlabaDelivery::query()
            ->where('order_id', $order->id)
            ->when($storeId !== null, fn ($query) => $query->where('store_id', $storeId))
            ->get() as $delivery) {
            if (in_array($delivery->status, $terminal, true)) {
                continue;
            }
            $createSucceeded = $delivery->pushRecords()
                ->where('action', YunlabaPushRecord::ACTION_CREATE)
                ->where('status', YunlabaPushRecord::STATUS_SUCCEEDED)
                ->exists();
            if (! $createSucceeded) {
                continue;
            }
            $record = $this->enqueue($delivery, YunlabaPushRecord::ACTION_CANCEL, 'cancel:store', $reason);
        }

        return $record;
    }

    /**
     * 门店资料变更后同步至云喇叭（shop.change.push）。
     */
    public function syncStoreInfo(Store $store): void
    {
        if (! $this->enabled()) {
            return;
        }
        $mappings = YunlabaStoreMapping::query()
            ->where('kind', YunlabaStoreMapping::KIND_STORE)
            ->where('store_id', $store->id)
            ->where('status', YunlabaStoreMapping::STATUS_ACTIVE)
            ->get();
        if ($mappings->isEmpty()) {
            return;
        }

        $campus = $store->campus_id === null ? null : Campus::query()->find($store->campus_id);
        $coordinates = $campus === null
            ? ['latitude' => null, 'longitude' => null]
            : app(CampusLocationResolver::class)->resolve($campus);

        foreach ($mappings as $mapping) {
            try {
                $payload = [
                    'shopId' => (string) ($mapping->uuid ?? $mapping->external_shop_id),
                    'name' => (string) $store->name,
                    'address' => (string) ($store->address ?? ''),
                    'phone' => (string) ($store->service_phone ?: $store->contact_phone),
                ];
                if (filled($store->logo_url)) {
                    $payload['pictureUrl'] = (string) $store->logo_url;
                }
                if ($coordinates['latitude'] !== null) {
                    $payload['latitude'] = (float) $coordinates['latitude'];
                }
                if ($coordinates['longitude'] !== null) {
                    $payload['longitude'] = (float) $coordinates['longitude'];
                }
                $state = $mapping->payload['state'] ?? null;
                if (filled($state)) {
                    $payload['state'] = (string) $state;
                }
                $this->client->changeStore($payload);
                $this->recordStoreSync($mapping, true, null);
            } catch (Throwable $exception) {
                $this->recordStoreSync($mapping, false, $exception->getMessage());
                Log::warning('yunlaba store info sync failed', [
                    'store_id' => $store->id,
                    'mapping' => $mapping->public_id,
                    'error' => $exception->getMessage(),
                ]);
            }
        }
    }

    private function recordStoreSync(YunlabaStoreMapping $mapping, bool $ok, ?string $error): void
    {
        try {
            $payload = $mapping->payload ?? [];
            $payload['last_sync'] = [
                'ok' => $ok,
                'at' => now()->toIso8601String(),
                'error' => $error === null ? null : mb_substr($error, 0, 500),
            ];
            $mapping->update(['payload' => $payload]);
        } catch (Throwable) {
            // 同步结果只用于可观测性，写入失败不影响门店资料同步。
        }
    }

    /** @return Collection<int, YunlabaDelivery> */
    public function prepareStoreDeliveries(Order $order): Collection
    {
        if (! $this->storeExternalEnabled()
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
                    'status' => YunlabaDelivery::STATUS_PENDING,
                ],
            );
            if ($delivery->mapping_id === null && $mapping !== null) {
                $delivery->update(['mapping_id' => $mapping->id]);
            }
            // 门店配送订单支付后自动推送到云喇叭，不再等待门店确认。
            if (in_array($delivery->status, [YunlabaDelivery::STATUS_AWAITING_CONFIRMATION, YunlabaDelivery::STATUS_PENDING], true)) {
                if ($delivery->status === YunlabaDelivery::STATUS_AWAITING_CONFIRMATION) {
                    $delivery->update(['status' => YunlabaDelivery::STATUS_PENDING]);
                }
                // 门店尚未完成云喇叭授权时先保留待推送，授权成功后再由映射恢复推送。
                if ($mapping === null || ! filled($mapping->external_shop_id)) {
                    Log::warning('yunlaba store delivery awaiting store authorization', [
                        'delivery' => $delivery->public_id,
                        'store_id' => $storeId,
                        'order_id' => $order->id,
                    ]);
                } else {
                    $this->enqueue($delivery, YunlabaPushRecord::ACTION_CREATE, 'create');
                }
            }
            $deliveries->push($delivery->fresh());
        }

        return $deliveries;
    }

    /**
     * 门店/校区完成云喇叭授权后，恢复此前因缺少映射而暂缓的创建推送。
     */
    public function pushPendingDeliveriesForMapping(YunlabaStoreMapping $mapping): int
    {
        if ($mapping->status !== YunlabaStoreMapping::STATUS_ACTIVE || ! filled($mapping->external_shop_id)) {
            return 0;
        }
        if ($mapping->kind === YunlabaStoreMapping::KIND_STORE && ! $this->storeExternalEnabled()) {
            return 0;
        }
        if ($mapping->kind === YunlabaStoreMapping::KIND_CAMPUS && ! $this->expressExternalEnabled()) {
            return 0;
        }

        $deliveries = YunlabaDelivery::query()
            ->where('status', YunlabaDelivery::STATUS_PENDING)
            ->where(fn ($query) => $query->whereNull('mapping_id')->orWhere('mapping_id', $mapping->id))
            ->when(
                $mapping->kind === YunlabaStoreMapping::KIND_STORE,
                fn ($query) => $query->where('store_id', $mapping->store_id),
                fn ($query) => $query->whereNotNull('express_pickup_order_id')
                    ->whereHas('expressPickupOrder', fn ($inner) => $inner->where('campus_id', $mapping->campus_id)),
            )
            ->whereDoesntHave('pushRecords', fn ($query) => $query->where('action', YunlabaPushRecord::ACTION_CREATE)
                ->where('status', YunlabaPushRecord::STATUS_SUCCEEDED))
            ->get();

        $count = 0;
        foreach ($deliveries as $delivery) {
            try {
                if ($delivery->mapping_id === null) {
                    $delivery->update(['mapping_id' => $mapping->id]);
                }
                // 已存在失败/待重试的创建推送时直接重置重试，避免重复创建记录。
                $record = $delivery->pushRecords()
                    ->where('action', YunlabaPushRecord::ACTION_CREATE)
                    ->latest('id')
                    ->first();
                if ($record !== null && in_array($record->status, [YunlabaPushRecord::STATUS_FAILED, YunlabaPushRecord::STATUS_PENDING], true)) {
                    $this->retryNow($record);
                } else {
                    $this->enqueue($delivery, YunlabaPushRecord::ACTION_CREATE, 'create');
                }
                $count++;
            } catch (Throwable $exception) {
                Log::warning('yunlaba pending delivery resume failed', [
                    'delivery' => $delivery->public_id,
                    'mapping' => $mapping->public_id,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        return $count;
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

    /**
     * 强制重新创建推送：为已完成/已终结的配送单生成新的云喇叭订单号并重新下单。
     *
     * 云喇叭按 order_id 去重，同一订单号重复推送不会创建新单，因此这里改写
     * external_order_id，并把配送单状态重置为待推送，使后续回调可以正常推进状态。
     * 仅用于联调验证与异常救援场景，旧单号保留在 payload.recreate_history 中。
     */
    public function recreatePush(YunlabaDelivery $delivery): YunlabaPushRecord
    {
        if (! $this->enabled()) {
            throw ValidationException::withMessages(['delivery' => '云喇叭配送尚未启用。']);
        }
        if (! filled($delivery->external_order_no)) {
            throw ValidationException::withMessages(['delivery' => '配送单缺少订单号，无法重新推送。']);
        }
        $mapping = $this->resolveMapping($delivery);
        if (! filled($mapping->external_shop_id)) {
            throw ValidationException::withMessages(['delivery' => '云喇叭店铺尚未完成授权映射。']);
        }

        $payload = $delivery->payload ?? [];
        $history = is_array($payload['recreate_history'] ?? null) ? $payload['recreate_history'] : [];
        $history[] = [
            'at' => now()->toIso8601String(),
            'status' => $delivery->status,
            'external_order_id' => $delivery->external_order_id,
            'external_order_no' => $delivery->external_order_no,
        ];
        $payload['recreate_history'] = array_slice($history, -10);

        $delivery->update([
            'status' => YunlabaDelivery::STATUS_PENDING,
            'external_order_id' => $this->freshExternalOrderId(),
            'rider_name' => null,
            'rider_phone' => null,
            'rider_latitude' => null,
            'rider_longitude' => null,
            'last_event_at' => null,
            'payload' => $payload,
        ]);

        return $this->enqueue(
            $delivery->fresh(),
            YunlabaPushRecord::ACTION_CREATE,
            'recreate:'.now()->format('YmdHis').':'.random_int(100000, 999999),
        );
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

    /**
     * 管理端人工撤单：要求创建推送已成功且配送未终结；重复提交幂等复用最近一条撤单记录。
     */
    public function cancelForAdmin(YunlabaDelivery $delivery, string $reason): YunlabaPushRecord
    {
        if (! $this->enabled()) {
            throw ValidationException::withMessages(['delivery' => '云喇叭配送尚未启用。']);
        }
        $terminal = [
            YunlabaDelivery::STATUS_DELIVERED,
            YunlabaDelivery::STATUS_CANCELLED,
            YunlabaDelivery::STATUS_REFUNDED,
            YunlabaDelivery::STATUS_TIMEOUT,
        ];
        if (in_array($delivery->status, $terminal, true)) {
            throw ValidationException::withMessages(['delivery' => '配送单已终结，不能撤销。']);
        }
        $createSucceeded = $delivery->pushRecords()
            ->where('action', YunlabaPushRecord::ACTION_CREATE)
            ->where('status', YunlabaPushRecord::STATUS_SUCCEEDED)
            ->exists();
        if (! $createSucceeded) {
            throw ValidationException::withMessages(['delivery' => '订单尚未推送成功，暂不能撤销。']);
        }

        $existing = $delivery->pushRecords()
            ->where('action', YunlabaPushRecord::ACTION_CANCEL)
            ->latest('id')
            ->first();
        if ($existing !== null && $existing->status !== YunlabaPushRecord::STATUS_FAILED) {
            return $existing;
        }
        if ($existing !== null) {
            $this->retryNow($existing);

            return $existing->fresh();
        }

        return $this->enqueue($delivery, YunlabaPushRecord::ACTION_CANCEL, 'cancel:admin', $reason);
    }

    /**
     * 管理端人工催单：状态与创建成功校验同店长催单，按冷却窗口幂等。
     */
    public function urgeForAdmin(YunlabaDelivery $delivery): YunlabaPushRecord
    {
        if (! $this->enabled()) {
            throw ValidationException::withMessages(['delivery' => '云喇叭配送尚未启用。']);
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
        $bucket = $cooldown > 0 ? (string) floor(now()->timestamp / $cooldown) : (string) now()->timestamp;

        return $this->urge($delivery, 'admin:'.$delivery->public_id.':'.$bucket);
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
            $traceId = (string) $record->idempotency_key;
            $response = match ($record->action) {
                YunlabaPushRecord::ACTION_CREATE => $this->client->createOrder($payload, $traceId),
                YunlabaPushRecord::ACTION_URGE => $this->client->urgeOrder($payload, $traceId),
                YunlabaPushRecord::ACTION_CANCEL => $this->client->cancelOrder($payload, $traceId),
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
            $this->ensureExternalOrderId($delivery);

            return $this->payloads->create($this->deliveryData($delivery));
        }
        // 催单/取消均需携带 source 与 shop_id（官方文档要求）
        $shopId = (string) $this->resolveMapping($delivery)->external_shop_id;
        $cloudOrderId = (string) ($delivery->external_order_id ?: $delivery->external_order_no);

        return match ($record->action) {
            YunlabaPushRecord::ACTION_URGE => $this->payloads->urge($cloudOrderId, $shopId),
            YunlabaPushRecord::ACTION_CANCEL => $this->payloads->cancel(
                $cloudOrderId,
                (string) ($record->payload['reason'] ?? '商家取消订单'),
                $shopId,
            ),
            default => throw new RuntimeException('不支持的云喇叭推送动作。'),
        };
    }

    /**
     * 云喇叭 order.create 的 order_id 必须是纯数字字符串，且需要全局唯一。
     * 仅用本地自增 ID 容易与其他环境或历史订单撞号；云喇叭按 order_id 去重时
     * 会返回成功但不再创建新单，表现为商家端看不到订单、也没有回调。
     * 这里使用「配送单创建时间 + 自增 ID」生成唯一数字串，长度固定 18 位，
     * 避免超过 64 位整型上限导致云喇叭侧溢出、状态回调无法路由。
     */
    private function ensureExternalOrderId(YunlabaDelivery $delivery): void
    {
        if (! filled($delivery->external_order_id)) {
            $createdAt = $delivery->created_at ?? now();

            $delivery->update([
                'external_order_id' => $createdAt->format('ymdHis').str_pad((string) $delivery->id, 6, '0', STR_PAD_LEFT),
            ]);
        }
    }

    /**
     * 强制重建推送时生成新的 18 位纯数字订单号，避免命中云喇叭的 order_id 去重。
     */
    private function freshExternalOrderId(): string
    {
        return now()->format('ymdHis').str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    private function deliveryData(YunlabaDelivery $delivery): DeliveryOrderData
    {
        $mapping = $this->resolveMapping($delivery);

        if ($delivery->expressPickupOrder !== null) {
            $order = $delivery->expressPickupOrder;
            [$latitude, $longitude] = $this->recipientCoordinates($delivery, []);

            return new DeliveryOrderData(
                'express_pickup',
                (string) $delivery->external_order_no,
                (string) ($delivery->external_order_id ?: $delivery->external_order_no),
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
                $this->daySequence($delivery, $mapping),
                (string) $order->order_no,
                $latitude,
                $longitude,
            );
        }

        $order = $delivery->order;
        $store = $delivery->store;
        if ($order === null || $store === null) {
            throw new RuntimeException('商城配送单关联数据不完整。');
        }
        $address = $order->address_snapshot ?? [];
        $items = $order->items->where('store_id', $delivery->store_id)->values();
        [$latitude, $longitude] = $this->recipientCoordinates($delivery, $address);

        return new DeliveryOrderData(
            'store_order',
            (string) $delivery->external_order_no,
            (string) ($delivery->external_order_id ?: $delivery->external_order_no),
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
                'unit_cash_amount' => $item->unit_cash_amount,
            ])->all(),
            $items->sum('paid_cash_amount') + $items->sum('shipping_allocated'),
            $order->fulfill_by?->toIso8601String(),
            $order->remark,
            $this->daySequence($delivery, $mapping),
            (string) $order->order_no,
            $latitude,
            $longitude,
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

    /**
     * 店铺当日订单序号：按映射（店铺）维度、配送单创建日统计，供官方 order.create.day_seq 使用。
     */
    private function daySequence(YunlabaDelivery $delivery, YunlabaStoreMapping $mapping): int
    {
        $createdAt = $delivery->created_at ?? now();
        $sequence = YunlabaDelivery::query()
            ->where('mapping_id', $mapping->id)
            ->where('id', '<=', $delivery->id)
            ->whereBetween('created_at', [$createdAt->copy()->startOfDay(), $createdAt->copy()->endOfDay()])
            ->count();
        $sequence = max(1, $sequence);
        if ($sequence > 999) {
            Log::warning('yunlaba day_seq exceeded expected daily range', [
                'delivery' => $delivery->public_id,
                'mapping' => $mapping->public_id,
                'day_seq' => $sequence,
                'date' => $createdAt->toDateString(),
            ]);
        }

        return $sequence;
    }

    /**
     * 收餐地址经纬度：优先取地址快照，缺失时回退到订单所属校区坐标。
     * 官方 order.create 要求 recipient_latitude/recipient_longitude。
     *
     * @param  array<string, mixed>  $address
     * @return array{0:?string,1:?string}
     */
    private function recipientCoordinates(YunlabaDelivery $delivery, array $address): array
    {
        $latitude = $address['latitude'] ?? $address['lat'] ?? null;
        $longitude = $address['longitude'] ?? $address['lng'] ?? null;
        if (filled($latitude) && filled($longitude)) {
            return [(string) $latitude, (string) $longitude];
        }

        $campusId = $delivery->order?->campus_id ?? $delivery->expressPickupOrder?->campus_id;
        $campus = $campusId === null ? null : Campus::query()->find($campusId);
        if ($campus === null) {
            Log::warning('yunlaba recipient coordinates missing and campus not found', [
                'delivery' => $delivery->public_id,
                'campus_id' => $campusId,
            ]);

            return [null, null];
        }
        $coordinates = app(CampusLocationResolver::class)->resolve($campus);
        if ($coordinates['latitude'] === null || $coordinates['longitude'] === null) {
            Log::warning('yunlaba recipient coordinates unresolved from campus fallback', [
                'delivery' => $delivery->public_id,
                'campus_id' => $campusId,
            ]);
        }

        return [
            $coordinates['latitude'] === null ? null : (string) $coordinates['latitude'],
            $coordinates['longitude'] === null ? null : (string) $coordinates['longitude'],
        ];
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

    public function expressExternalEnabled(): bool
    {
        if (! $this->enabled()) {
            return false;
        }

        return (bool) ($this->settings->effective()['express_external_enabled'] ?? true);
    }

    public function storeExternalEnabled(): bool
    {
        if (! $this->enabled()) {
            return false;
        }

        return (bool) ($this->settings->effective()['store_external_enabled'] ?? true);
    }

    private function enabled(): bool
    {
        return (bool) $this->settings->effective()['enabled'];
    }
}
