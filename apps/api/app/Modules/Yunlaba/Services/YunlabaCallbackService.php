<?php

namespace App\Modules\Yunlaba\Services;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\ExpressPickup\Models\ExpressPickupOrder;
use App\Modules\ExpressPickup\Models\ExpressPickupOrderEvent;
use App\Modules\Fulfillment\Models\Fulfillment;
use App\Modules\Fulfillment\Services\FulfillmentService;
use App\Modules\Order\Models\Order;
use App\Modules\Yunlaba\DTO\CallbackData;
use App\Modules\Yunlaba\Models\YunlabaCallbackLog;
use App\Modules\Yunlaba\Models\YunlabaDelivery;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class YunlabaCallbackService
{
    public function __construct(
        private readonly YunlabaClient $client,
        private readonly YunlabaPayloadFactory $payloads,
        private readonly YunlabaStateMapper $states,
        private readonly FulfillmentService $fulfillments,
    ) {}

    /** @param array<string, mixed> $payload
     * @return array{accepted:bool,result:string,message:string,http_status:int}
     */
    public function handle(array $payload): array
    {
        $eventHash = hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $log = YunlabaCallbackLog::query()->firstOrCreate(
            ['event_hash' => $eventHash],
            ['payload' => $payload, 'signature_valid' => false, 'result' => 'received'],
        );
        if (! $log->wasRecentlyCreated && in_array($log->result, ['processed', 'stale'], true)) {
            return $this->result(true, 'duplicate', '重复回调已忽略。');
        }
        if (! $log->wasRecentlyCreated && $log->result === 'rejected') {
            return $this->result(false, 'rejected', (string) $log->message, 422);
        }

        if (! $this->client->callbackSignatureIsValid($payload)) {
            $log->update(['result' => 'rejected', 'message' => '回调签名无效。']);

            return $this->result(false, 'rejected', '回调签名无效。', 401);
        }
        $log->update(['signature_valid' => true]);

        try {
            $data = $this->payloads->callback($payload);
        } catch (Throwable $exception) {
            $log->update(['result' => 'rejected', 'message' => mb_substr($exception->getMessage(), 0, 500)]);

            return $this->result(false, 'rejected', $exception->getMessage(), 422);
        }

        $delivery = YunlabaDelivery::query()->where('external_order_no', $data->orderNo)->first();
        $log->update(['delivery_id' => $delivery?->id]);
        if ($delivery === null) {
            $message = '找不到对应的云喇叭配送单。';
            $log->update(['result' => 'not_found', 'message' => $message]);

            return $this->result(false, 'not_found', $message, 404);
        }

        try {
            return DB::transaction(function () use ($delivery, $data, $log): array {
                $locked = YunlabaDelivery::query()->lockForUpdate()->findOrFail($delivery->id);
                $nextStatus = $this->states->deliveryStatus($data->status);
                $isStale = ($locked->last_event_at !== null && $data->occurredAt->lessThanOrEqualTo($locked->last_event_at))
                    || $this->states->rank($nextStatus) < $this->states->rank($locked->status);
                if ($isStale) {
                    $log->update(['result' => 'stale', 'message' => '过期或倒退的配送事件已忽略。']);

                    return $this->result(true, 'stale', '过期或倒退的配送事件已忽略。');
                }

                if ($locked->express_pickup_order_id !== null) {
                    $this->applyExpressCallback($locked, $data);
                } else {
                    $this->applyStoreCallback($locked, $data);
                }
                $payloadSnapshot = $locked->payload ?? [];
                $payloadSnapshot['last_callback'] = $data->raw;
                $locked->update([
                    'status' => $nextStatus,
                    'rider_name' => $data->riderName ?? $locked->rider_name,
                    'rider_phone' => $data->riderPhone ?? $locked->rider_phone,
                    'rider_latitude' => $data->latitude ?? $locked->rider_latitude,
                    'rider_longitude' => $data->longitude ?? $locked->rider_longitude,
                    'last_event_at' => $data->occurredAt,
                    'payload' => $payloadSnapshot,
                ]);
                $log->update(['result' => 'processed', 'message' => '配送状态已更新。']);

                return $this->result(true, 'processed', '配送状态已更新。');
            });
        } catch (Throwable $exception) {
            $log->update(['result' => 'failed', 'message' => mb_substr($exception->getMessage(), 0, 500)]);

            return $this->result(false, 'failed', $exception->getMessage(), 500);
        }
    }

    private function applyExpressCallback(YunlabaDelivery $delivery, CallbackData $data): void
    {
        $order = ExpressPickupOrder::query()->lockForUpdate()->findOrFail($delivery->express_pickup_order_id);
        $nextStatus = $this->states->expressStatus($data->status);
        if ($this->states->rank($nextStatus) < $this->states->rank($order->status)) {
            throw new RuntimeException('快递代取订单已处于更靠后的状态。');
        }
        $from = $order->status;
        $timestampField = [
            ExpressPickupOrder::STATUS_ACCEPTED => 'accepted_at',
            ExpressPickupOrder::STATUS_PICKED_UP => 'picked_up_at',
            ExpressPickupOrder::STATUS_DELIVERED => 'delivered_at',
        ][$nextStatus];
        $order->forceFill([
            'status' => $nextStatus,
            $timestampField => $order->{$timestampField} ?? $data->occurredAt,
        ])->save();
        if ($from !== $nextStatus) {
            ExpressPickupOrderEvent::query()->create([
                'order_id' => $order->id,
                'from_status' => $from,
                'to_status' => $nextStatus,
                'event' => 'yunlaba_'.$data->status,
                'actor_type' => 'system',
                'actor_id' => null,
                'reason' => '云喇叭骑手配送状态回调。',
            ]);
        }
    }

    private function applyStoreCallback(YunlabaDelivery $delivery, CallbackData $data): void
    {
        if ($data->status === 'delivering') {
            return;
        }
        if ($data->status === 'delivered') {
            $fulfillmentId = $delivery->payload['fulfillment_id'] ?? null;
            $fulfillment = $fulfillmentId !== null
                ? Fulfillment::query()->find($fulfillmentId)
                : Fulfillment::query()
                    ->where('order_id', $delivery->order_id)
                    ->where('carrier_code', 'yunlaba')
                    ->where('tracking_no', $delivery->external_order_no)
                    ->first();
            if ($fulfillment === null) {
                throw new RuntimeException('商城订单尚未创建云喇叭履约记录。');
            }
            $fulfillment->update(['status' => 'delivered']);

            return;
        }

        $order = Order::query()->with('items')->findOrFail($delivery->order_id);
        $items = $order->items->where('store_id', $delivery->store_id)->values();
        if ($items->isEmpty()) {
            throw new RuntimeException('商城配送单没有需要履约的订单项。');
        }
        $fulfillment = $this->fulfillments->create($this->actor(), $order, [
            'method' => 'logistics',
            'carrier_code' => 'yunlaba',
            'carrier_name' => '云喇叭',
            'tracking_no' => $delivery->external_order_no,
            'items' => $items->map(fn ($item): array => [
                'order_item_id' => $item->public_id,
                'quantity' => $item->quantity,
            ])->all(),
        ], 'yunlaba:'.$delivery->public_id.':received');
        $snapshot = $delivery->payload ?? [];
        $snapshot['fulfillment_id'] = $fulfillment->id;
        $delivery->payload = $snapshot;
    }

    private function actor(): AdminUser
    {
        return AdminUser::query()->where('is_service_account', true)->orderBy('id')->first()
            ?? AdminUser::query()->orderBy('id')->firstOrFail();
    }

    /** @return array{accepted:bool,result:string,message:string,http_status:int} */
    private function result(bool $accepted, string $result, string $message, int $httpStatus = 200): array
    {
        return ['accepted' => $accepted, 'result' => $result, 'message' => $message, 'http_status' => $httpStatus];
    }
}
