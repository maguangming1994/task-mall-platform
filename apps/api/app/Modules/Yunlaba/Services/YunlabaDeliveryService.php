<?php

namespace App\Modules\Yunlaba\Services;

use App\Modules\Order\Models\OrderItem;
use App\Modules\Store\Models\Store;
use App\Modules\Store\Services\StoreCampusService;
use App\Modules\Yunlaba\Models\YunlabaCallbackLog;
use App\Modules\Yunlaba\Models\YunlabaDelivery;
use App\Modules\Yunlaba\Models\YunlabaPushRecord;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class YunlabaDeliveryService
{
    public function __construct(
        private readonly StoreCampusService $campuses,
        private readonly YunlabaPushService $pushes,
        private readonly YunlabaStateMapper $stateMapper,
        private readonly YunlabaPayloadFactory $payloads,
    ) {}

    /** @return LengthAwarePaginator<int, YunlabaDelivery> */
    public function paginateForStore(Store $store, array $filters, ?string $campusPublicId): LengthAwarePaginator
    {
        $campusId = $this->campuses->resolve($store, $campusPublicId, false);
        $status = trim((string) ($filters['status'] ?? ''));
        $keyword = trim((string) ($filters['keyword'] ?? ''));
        $pageSize = min(50, max(1, (int) ($filters['page_size'] ?? 20)));

        return YunlabaDelivery::query()
            ->where('store_id', $store->id)
            ->whereHas('order', fn ($query) => $this->campuses->applyOrderCampus(
                $query->withoutGlobalScope('campus_context'),
                $store,
                $campusId,
            ))
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($keyword !== '', function ($query) use ($keyword): void {
                $query->where(function ($inner) use ($keyword): void {
                    $inner->where('public_id', $keyword)
                        ->orWhere('external_order_no', 'like', '%'.$keyword.'%')
                        ->orWhereHas('order', fn ($orders) => $orders->withoutGlobalScope('campus_context')->where('order_no', 'like', '%'.$keyword.'%'));
                });
            })
            ->with($this->relations())
            ->latest('id')
            ->paginate($pageSize);
    }

    public function findForStore(Store $store, string $publicId): YunlabaDelivery
    {
        return YunlabaDelivery::query()
            ->where('store_id', $store->id)
            ->where('public_id', $publicId)
            ->with($this->relations())
            ->firstOrFail();
    }

    /** 按订单归属查询买家可见的配送单；越权或无配送单时返回 null。 */
    public function findForBuyer(int $userId, string $businessType, string $orderNo): ?YunlabaDelivery
    {
        return YunlabaDelivery::query()
            ->with($this->relations())
            ->when($businessType === 'express_pickup', function ($query) use ($userId, $orderNo): void {
                $query->whereHas('expressPickupOrder', fn ($inner) => $inner
                    ->withoutGlobalScope('campus_context')
                    ->where('user_id', $userId)
                    ->where('order_no', $orderNo));
            }, function ($query) use ($userId, $orderNo): void {
                $query->whereHas('order', fn ($inner) => $inner
                    ->withoutGlobalScope('campus_context')
                    ->where('user_id', $userId)
                    ->where('order_no', $orderNo));
            })
            ->latest('id')
            ->first();
    }

    /**
     * 将长时间无回调进展的进行中配送单标记为超时，避免配送单长期悬挂。
     * 不自动退款或变更业务订单，但会通知买家并记录超时标记，等待人工处理。
     */
    public function markStaleTimeout(int $hours = 6, int $limit = 200): int
    {
        $threshold = now()->subHours(max(1, $hours));
        $active = [
            YunlabaDelivery::STATUS_ACCEPTED,
            YunlabaDelivery::STATUS_ARRIVED,
            YunlabaDelivery::STATUS_PICKED_UP,
            YunlabaDelivery::STATUS_DELIVERING,
        ];
        $ids = YunlabaDelivery::query()
            ->where(function ($query) use ($active): void {
                $query->whereIn('status', $active)
                    // 已成功推送但迟迟没有骑手接单回调的待推送单同样需要兜底超时。
                    ->orWhere(fn ($inner) => $inner->where('status', YunlabaDelivery::STATUS_PENDING)
                        ->whereHas('pushRecords', fn ($records) => $records
                            ->where('action', YunlabaPushRecord::ACTION_CREATE)
                            ->where('status', YunlabaPushRecord::STATUS_SUCCEEDED)));
            })
            ->where(function ($query) use ($threshold): void {
                $query->where('last_event_at', '<=', $threshold)
                    ->orWhere(fn ($inner) => $inner->whereNull('last_event_at')->where('updated_at', '<=', $threshold));
            })
            ->oldest('id')
            ->limit(max(1, $limit))
            ->pluck('id');

        $count = 0;
        foreach ($ids as $id) {
            $delivery = YunlabaDelivery::query()->find($id);
            if ($delivery === null || ! in_array($delivery->status, [...$active, YunlabaDelivery::STATUS_PENDING], true)) {
                continue;
            }
            $delivery->update(['status' => YunlabaDelivery::STATUS_TIMEOUT]);
            $payload = $delivery->payload ?? [];
            $payload['timeout'] = [
                'at' => now()->toIso8601String(),
                'hours' => $hours,
            ];
            $delivery->update(['payload' => $payload]);
            app(YunlabaDeliveryNotifier::class)->statusChanged($delivery, YunlabaDelivery::STATUS_TIMEOUT);
            Log::warning('yunlaba delivery marked timeout', [
                'delivery' => $delivery->public_id,
                'external_order_no' => $delivery->external_order_no,
                'last_event_at' => $delivery->last_event_at?->toIso8601String(),
                'timeout_hours' => $hours,
            ]);
            $count++;
        }

        return $count;
    }

    /** @return array{delivery:YunlabaDelivery,push_record:YunlabaPushRecord,already_confirmed:bool} */
    public function confirmForStore(Store $store, string $publicId, int $userId): array
    {
        $result = DB::transaction(function () use ($store, $publicId, $userId): array {
            $delivery = YunlabaDelivery::query()
                ->where('store_id', $store->id)
                ->where('public_id', $publicId)
                ->lockForUpdate()
                ->firstOrFail();
            $alreadyConfirmed = $delivery->status !== YunlabaDelivery::STATUS_AWAITING_CONFIRMATION;
            $record = $this->pushes->confirmStoreDelivery($delivery);
            $payload = $delivery->payload ?? [];
            $payload['confirmation'] = [
                'confirmed_by_user_id' => $userId,
                'confirmed_at' => now()->toIso8601String(),
            ];
            $delivery->update(['payload' => $payload]);

            return ['delivery' => $delivery, 'push_record' => $record, 'already_confirmed' => $alreadyConfirmed];
        });
        $result['delivery'] = $this->findForStore($store, $publicId);

        return $result;
    }

    /** @return array<string, mixed> */
    public function present(YunlabaDelivery $delivery, bool $detailed = false, bool $sensitive = true): array
    {
        $delivery->loadMissing($this->relations());
        $order = $delivery->order;
        $express = $delivery->expressPickupOrder;
        $items = $order?->items?->where('store_id', $delivery->store_id)->values() ?? collect();
        $address = $order?->address_snapshot ?? [];
        $latestPush = $delivery->pushRecords->sortByDesc('id')->first();

        $result = [
            'id' => $delivery->public_id,
            'business_type' => $express !== null ? 'express_pickup' : 'store_order',
            'status' => $delivery->status,
            'external_order_no' => $delivery->external_order_no,
            'order_no' => $express?->order_no ?? $order?->order_no,
            'store' => $delivery->store === null ? null : [
                'id' => $delivery->store->public_id,
                'name' => $delivery->store->name,
            ],
            'campus' => $delivery->mapping?->campus === null ? null : [
                'id' => $delivery->mapping->campus->public_id,
                'name' => $delivery->mapping->campus->name,
            ],
            'mapping' => $delivery->mapping === null ? null : [
                'id' => $delivery->mapping->public_id,
                'status' => $delivery->mapping->status,
                'external_shop_id' => $delivery->mapping->external_shop_id,
            ],
            'items' => $express !== null ? [[
                'name' => $express->package_info ?: '快递包裹',
                'quantity' => $express->package_count,
            ]] : $items->map(fn (OrderItem $item): array => [
                'id' => $item->public_id,
                'name' => $item->product_name,
                'sku_name' => $item->sku_name,
                'quantity' => $item->quantity,
                'amount' => $item->paid_cash_amount,
            ])->all(),
            'receiver' => $express !== null ? [
                'name' => $express->contact_name,
                'phone' => $sensitive ? $express->contact_phone : $this->maskPhone($express->contact_phone),
                'address' => $express->deliver_building.' '.$express->deliver_address,
            ] : [
                'name' => $address['recipient_name'] ?? null,
                'phone' => $sensitive ? ($address['phone'] ?? null) : $this->maskPhone($address['phone'] ?? null),
                'address' => collect([$address['province'] ?? null, $address['city'] ?? null, $address['district'] ?? null, $address['campus_address_path'] ?? null, $address['detail'] ?? null])->filter()->implode(' '),
            ],
            'rider' => [
                'name' => $delivery->rider_name,
                'phone' => $sensitive ? $delivery->rider_phone : $this->maskPhone($delivery->rider_phone),
                'latitude' => $delivery->rider_latitude,
                'longitude' => $delivery->rider_longitude,
            ],
            'last_event_at' => $delivery->last_event_at?->toIso8601String(),
            'latest_push' => $latestPush === null ? null : $this->presentPush($latestPush),
            'created_at' => $delivery->created_at?->toIso8601String(),
            'updated_at' => $delivery->updated_at?->toIso8601String(),
            'timeline' => $this->timeline($delivery),
        ];
        if ($detailed) {
            $result['push_records'] = $delivery->pushRecords->sortByDesc('id')->values()
                ->map(fn (YunlabaPushRecord $record): array => $this->presentPush($record, true))->all();
            $result['callback_logs'] = $delivery->callbackLogs->sortByDesc('id')->values()
                ->map(fn (YunlabaCallbackLog $log): array => [
                    'id' => $log->id,
                    'event_hash' => $log->event_hash,
                    'signature_valid' => $log->signature_valid,
                    'payload' => $this->sanitize($log->payload),
                    'result' => $log->result,
                    'message' => $log->message,
                    'created_at' => $log->created_at?->toIso8601String(),
                ])->all();
        }

        return $result;
    }

    /** @return array<string, mixed> */
    public function presentPush(YunlabaPushRecord $record, bool $detailed = false): array
    {
        $result = [
            'id' => $record->id,
            'action' => $record->action,
            'status' => $record->status,
            'attempts' => $record->attempts,
            'next_retry_at' => $record->next_retry_at?->toIso8601String(),
            'last_error' => $record->last_error,
            'dispatched_at' => $record->dispatched_at?->toIso8601String(),
            'succeeded_at' => $record->succeeded_at?->toIso8601String(),
            'created_at' => $record->created_at?->toIso8601String(),
        ];
        if ($detailed) {
            $result['idempotency_key'] = $record->idempotency_key;
            $result['payload'] = $this->sanitize($record->payload ?? []);
            $result['response'] = $this->sanitize($record->response ?? []);
        }

        return $result;
    }

    /**
     * 由回调日志构建配送时间线：按生命周期顺序输出每个节点，
     * 标注已到达（done）与当前节点（current），供前端直接渲染。
     *
     * @return array<int, array{status: string, label: string, at: ?string, done: bool, current: bool}>
     */
    private function timeline(YunlabaDelivery $delivery): array
    {
        $statuses = [];
        foreach ($delivery->callbackLogs->sortBy('id') as $log) {
            if (! $log->signature_valid) {
                continue;
            }
            try {
                $data = $this->payloads->callback(is_array($log->payload) ? $log->payload : []);
            } catch (Throwable) {
                continue;
            }
            if ($data->isUnknown() || isset($statuses[$data->status])) {
                continue;
            }
            $statuses[$data->status] = ($log->created_at ?? $data->occurredAt)?->toIso8601String();
        }

        $current = (string) $delivery->status;
        $currentRank = $this->stateMapper->rank($current);
        $forward = $currentRank >= 0 && $currentRank < 99;
        $ordered = [
            YunlabaDelivery::STATUS_ACCEPTED,
            YunlabaDelivery::STATUS_ARRIVED,
            YunlabaDelivery::STATUS_PICKED_UP,
            YunlabaDelivery::STATUS_DELIVERING,
            YunlabaDelivery::STATUS_DELIVERED,
        ];
        $timeline = [];
        foreach ($ordered as $status) {
            $reached = isset($statuses[$status]);
            $timeline[] = [
                'status' => $status,
                'label' => $this->statusLabel($status),
                'at' => $statuses[$status] ?? null,
                'done' => $reached || ($forward && $currentRank >= $this->stateMapper->rank($status)),
                'current' => $current === $status,
            ];
        }
        if (in_array($current, [
            YunlabaDelivery::STATUS_CANCELLED,
            YunlabaDelivery::STATUS_EXCEPTION,
            YunlabaDelivery::STATUS_REFUNDED,
            YunlabaDelivery::STATUS_TIMEOUT,
        ], true)) {
            $timeline[] = [
                'status' => $current,
                'label' => $this->statusLabel($current),
                'at' => $statuses[$current] ?? $delivery->last_event_at?->toIso8601String(),
                'done' => true,
                'current' => true,
            ];
        }

        return $timeline;
    }

    private function statusLabel(string $status): string
    {
        return match ($status) {
            YunlabaDelivery::STATUS_AWAITING_CONFIRMATION => '待确认',
            YunlabaDelivery::STATUS_PENDING => '待推送',
            YunlabaDelivery::STATUS_ACCEPTED => '骑手已接单',
            YunlabaDelivery::STATUS_ARRIVED => '骑手已到店',
            YunlabaDelivery::STATUS_PICKED_UP => '骑手已取货',
            YunlabaDelivery::STATUS_DELIVERING => '配送中',
            YunlabaDelivery::STATUS_DELIVERED => '已送达',
            YunlabaDelivery::STATUS_CANCELLED => '已取消',
            YunlabaDelivery::STATUS_EXCEPTION => '配送异常',
            YunlabaDelivery::STATUS_REFUNDED => '已退款',
            YunlabaDelivery::STATUS_TIMEOUT => '配送超时',
            default => $status,
        };
    }

    /** @return array<string, mixed> */
    public function sanitize(array $value): array
    {
        foreach ($value as $key => $item) {
            $normalized = strtolower((string) $key);
            if (in_array($normalized, ['sign', 'signature', 'app_secret', 'authorization'], true)) {
                $value[$key] = '[filtered]';
            } elseif (str_contains($normalized, 'phone') && is_string($item)) {
                $value[$key] = $this->maskPhone($item);
            } elseif (is_array($item)) {
                $value[$key] = $this->sanitize($item);
            }
        }

        return $value;
    }

    private function relations(): array
    {
        return [
            'mapping.store' => fn ($query) => $query->withoutGlobalScope('campus_context'),
            'mapping.campus',
            'store' => fn ($query) => $query->withoutGlobalScope('campus_context'),
            'order' => fn ($query) => $query->withoutGlobalScope('campus_context'),
            'order.items',
            'expressPickupOrder' => fn ($query) => $query->withoutGlobalScope('campus_context'),
            'pushRecords' => fn ($query) => $query->latest('id'),
            'callbackLogs' => fn ($query) => $query->latest('id'),
        ];
    }

    private function maskPhone(?string $phone): ?string
    {
        if ($phone === null || $phone === '') {
            return null;
        }

        return mb_substr($phone, 0, 3).'****'.mb_substr($phone, -2);
    }
}
