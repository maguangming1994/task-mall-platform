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

class YunlabaDeliveryService
{
    public function __construct(
        private readonly StoreCampusService $campuses,
        private readonly YunlabaPushService $pushes,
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
