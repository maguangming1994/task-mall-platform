<?php

namespace App\Modules\Yunlaba\Services;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\ExpressPickup\Models\ExpressPickupOrder;
use App\Modules\ExpressPickup\Models\ExpressPickupOrderEvent;
use App\Modules\Fulfillment\Models\Fulfillment;
use App\Modules\Fulfillment\Services\FulfillmentService;
use App\Modules\Order\Models\Order;
use App\Modules\Yunlaba\DTO\CallbackData;
use App\Modules\Yunlaba\Jobs\RefundYunlabaReverseDeliveryJob;
use App\Modules\Yunlaba\Models\YunlabaCallbackLog;
use App\Modules\Yunlaba\Models\YunlabaDelivery;
use App\Modules\Yunlaba\Models\YunlabaPushRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class YunlabaCallbackService
{
    /** 配送单终态：进入后不再接受后续回调，避免状态回退。 */
    private const TERMINAL_STATUSES = [
        YunlabaDelivery::STATUS_DELIVERED,
        YunlabaDelivery::STATUS_CANCELLED,
        YunlabaDelivery::STATUS_EXCEPTION,
        YunlabaDelivery::STATUS_REFUNDED,
        YunlabaDelivery::STATUS_TIMEOUT,
    ];

    /** 逆向终止事件：需要触发买家退款补偿。 */
    private const REVERSE_STATUSES = ['cancelled', 'exception', 'refunded', 'timeout'];

    public function __construct(
        private readonly YunlabaClient $client,
        private readonly YunlabaPayloadFactory $payloads,
        private readonly YunlabaStateMapper $states,
        private readonly FulfillmentService $fulfillments,
        private readonly YunlabaDeliveryNotifier $notifier,
    ) {}

    /** @param array<string, mixed> $payload
     * @return array{accepted:bool,result:string,message:string,http_status:int}
     */
    public function handle(array $payload, bool $force = false): array
    {
        $eventHash = hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $log = YunlabaCallbackLog::query()->firstOrCreate(
            ['event_hash' => $eventHash],
            ['payload' => $payload, 'signature_valid' => false, 'result' => 'received'],
        );
        if (! $force && ! $log->wasRecentlyCreated && in_array($log->result, ['processed', 'stale', 'ignored_unknown'], true)) {
            return $this->result(true, 'duplicate', '重复回调已忽略。');
        }
        if (! $force && ! $log->wasRecentlyCreated && $log->result === 'rejected') {
            return $this->result(false, 'rejected', (string) $log->message, 422);
        }

        // 验签或解析失败也尽量关联配送单，否则订单时间线看不到失败回调，与“云喇叭未发送”无法区分。
        $this->linkDelivery($log, $payload);

        $signature = $this->client->callbackSignatureValidation($payload);
        if (! $signature['valid']) {
            $log->update(['result' => 'rejected', 'message' => '回调签名无效。']);

            return $this->result(false, 'rejected', '回调签名无效。', 401);
        }
        $log->update(['signature_valid' => true]);

        // 云喇叭异常推送回调通知（push.ErrorCallback）：按 traceId 回写推送记录，不推进配送状态。
        if (strcasecmp((string) ($payload['cmd'] ?? ''), 'push.ErrorCallback') === 0) {
            $this->handleErrorCallback($payload, $log);

            return $this->result(true, 'error_notified', '云喇叭异常推送回调已记录。');
        }

        try {
            $data = $this->payloads->callback($payload);
        } catch (Throwable $exception) {
            $log->update(['result' => 'rejected', 'message' => mb_substr($exception->getMessage(), 0, 500)]);

            return $this->result(false, 'rejected', $exception->getMessage(), 422);
        }

        $delivery = YunlabaDelivery::query()
            ->where('external_order_id', $data->orderNo)
            ->orWhere('external_order_no', $data->orderNo)
            ->first();
        $log->update(['delivery_id' => $delivery?->id]);
        if ($delivery === null) {
            $message = '找不到对应的云喇叭配送单。';
            $log->update(['result' => 'not_found', 'message' => $message]);

            return $this->result(false, 'not_found', $message, 404);
        }

        // 未识别的配送状态：2xx 确认并记日志，不推进状态，避免平台重试失败
        if ($data->isUnknown()) {
            $log->update([
                'result' => 'ignored_unknown',
                'message' => '未识别的配送状态已忽略：'.mb_substr($data->rawStatus, 0, 120),
                'delivery_id' => $delivery->id,
            ]);

            return $this->result(true, 'ignored_unknown', '未识别的配送状态已忽略。');
        }

        try {
            return DB::transaction(function () use ($delivery, $data, $log, $signature): array {
                $locked = YunlabaDelivery::query()->lockForUpdate()->findOrFail($delivery->id);
                $nextStatus = $this->states->deliveryStatus($data->status);
                // 终态保护：送达/取消/异常/退款/超时后不再接受任何后续回调，
                // 防止骑手/平台补发的旧事件把已完成订单回退或改成取消。
                if (in_array($locked->status, self::TERMINAL_STATUSES, true)) {
                    $log->update(['result' => 'stale', 'message' => '配送单已处于终态，忽略后续回调。']);

                    return $this->result(true, 'stale', '配送单已处于终态，忽略后续回调。');
                }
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
                // 取消/异常/退款/超时回调提交后异步执行买家退款，避免拖慢回调响应。
                if (in_array($data->status, self::REVERSE_STATUSES, true)) {
                    DB::afterCommit(fn () => RefundYunlabaReverseDeliveryJob::dispatch($locked->id));
                }
                $this->notifier->statusChanged($locked, $nextStatus);
                $log->update([
                    'result' => 'processed',
                    'message' => '配送状态已更新（签名口径：'.($signature['scheme'] === 'documented' ? '五字段' : '全字段').'）。',
                ]);

                return $this->result(true, 'processed', '配送状态已更新。');
            });
        } catch (Throwable $exception) {
            $log->update(['result' => 'failed', 'message' => mb_substr($exception->getMessage(), 0, 500)]);

            return $this->result(false, 'failed', $exception->getMessage(), 500);
        }
    }

    /**
     * 后台人工标记送达：用于回调丢失或配送单卡在中间态时兜底完结业务订单。
     */
    public function markDeliveredByAdmin(YunlabaDelivery $delivery, AdminUser $admin, string $reason): YunlabaDelivery
    {
        return DB::transaction(function () use ($delivery, $admin, $reason): YunlabaDelivery {
            $locked = YunlabaDelivery::query()->lockForUpdate()->findOrFail($delivery->id);
            if ($locked->status === YunlabaDelivery::STATUS_DELIVERED) {
                return $locked->fresh();
            }
            if (in_array($locked->status, self::TERMINAL_STATUSES, true)) {
                throw ValidationException::withMessages(['delivery' => ['配送单已处于终态，不能标记送达。']]);
            }

            $data = new CallbackData(
                orderNo: (string) ($locked->external_order_no ?? ''),
                status: 'delivered',
                rawStatus: 'manual',
                occurredAt: now(),
                riderName: $locked->rider_name,
                riderPhone: $locked->rider_phone,
                latitude: $locked->rider_latitude,
                longitude: $locked->rider_longitude,
                raw: [
                    'source' => 'admin',
                    'admin_id' => (string) ($admin->public_id ?? $admin->id),
                    'reason' => $reason,
                ],
            );
            if ($locked->express_pickup_order_id !== null) {
                $this->applyExpressCallback($locked, $data);
            } else {
                $this->applyStoreCallback($locked, $data);
            }

            $payload = $locked->payload ?? [];
            $payload['manual_delivery'] = [
                'admin_id' => (string) ($admin->public_id ?? $admin->id),
                'reason' => $reason,
                'at' => now()->toIso8601String(),
            ];
            $locked->update([
                'status' => YunlabaDelivery::STATUS_DELIVERED,
                'last_event_at' => now(),
                'payload' => $payload,
            ]);
            $locked = $locked->fresh();
            $this->notifier->statusChanged($locked, YunlabaDelivery::STATUS_DELIVERED);

            return $locked;
        });
    }

    /**
     * 异常推送回调（push.ErrorCallback）：body 为 JSON 字符串，含 traceId/pushType/errorMsg。
     * 我方推送时以 idempotency_key 作为 traceId 请求头，据此定位并回写推送记录。
     *
     * @param  array<string, mixed>  $payload
     */
    private function handleErrorCallback(array $payload, YunlabaCallbackLog $log): void
    {
        $body = $payload['body'] ?? null;
        if (is_string($body)) {
            $decoded = json_decode($body, true);
            $body = is_array($decoded) ? $decoded : [];
        } elseif (! is_array($body)) {
            $body = [];
        }
        $traceId = trim((string) ($body['traceId'] ?? $body['trace_id'] ?? ''));
        $errorMsg = trim((string) ($body['errorMsg'] ?? $body['error_msg'] ?? ''));
        $record = $traceId === '' ? null : YunlabaPushRecord::query()
            ->where('idempotency_key', $traceId)
            ->first();

        if ($record !== null) {
            $record->update([
                'status' => YunlabaPushRecord::STATUS_FAILED,
                'next_retry_at' => null,
                'last_error' => mb_substr('云喇叭推送异常：'.$errorMsg, 0, 2000),
            ]);
            $log->update(['delivery_id' => $record->delivery_id]);
        }

        $log->update([
            'result' => 'error_notified',
            'message' => mb_substr(($record === null ? '未匹配推送记录；' : '').'推送异常：'.$errorMsg, 0, 500),
        ]);
    }

    /** @param array<string, mixed> $payload */
    private function linkDelivery(YunlabaCallbackLog $log, array $payload): void
    {
        try {
            $orderNo = $this->payloads->callback($payload)->orderNo;
        } catch (Throwable) {
            return;
        }

        $delivery = YunlabaDelivery::query()
            ->where('external_order_id', $orderNo)
            ->orWhere('external_order_no', $orderNo)
            ->first();

        if ($delivery !== null) {
            $log->update(['delivery_id' => $delivery->id]);
        }
    }

    private function applyExpressCallback(YunlabaDelivery $delivery, CallbackData $data): void
    {
        $order = ExpressPickupOrder::query()->lockForUpdate()->findOrFail($delivery->express_pickup_order_id);
        // 已送达/已完成的订单不再被后续回调回退
        if (in_array($order->status, [ExpressPickupOrder::STATUS_DELIVERED, ExpressPickupOrder::STATUS_COMPLETED], true)) {
            return;
        }
        $nextStatus = $this->states->expressStatus($data->status);
        if ($this->states->rank($nextStatus) < $this->states->rank($order->status)) {
            throw new RuntimeException('快递代取订单已处于更靠后的状态。');
        }
        $from = $order->status;
        $attributes = ['status' => $nextStatus];
        $timestampField = match ($nextStatus) {
            ExpressPickupOrder::STATUS_ACCEPTED => 'accepted_at',
            ExpressPickupOrder::STATUS_PICKED_UP => 'picked_up_at',
            ExpressPickupOrder::STATUS_DELIVERED => 'delivered_at',
            ExpressPickupOrder::STATUS_CANCELLED => 'cancelled_at',
            default => null,
        };
        if ($timestampField !== null) {
            $attributes[$timestampField] = $order->{$timestampField} ?? $data->occurredAt;
        }
        if ($nextStatus === ExpressPickupOrder::STATUS_CANCELLED) {
            $attributes['cancel_reason'] = $order->cancel_reason ?? ('云喇叭配送回调：'.$data->rawStatus);
        }
        $order->forceFill($attributes)->save();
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
        if ($data->status === 'delivered') {
            $fulfillment = $this->resolveFulfillment($delivery) ?? $this->createFulfillment($delivery);
            $fulfillment->update(['status' => 'delivered']);
            // 送达即视为交付完成：同步把订单推进为已完成，并复用确认完成的结算口径。
            $order = Order::query()->find($delivery->order_id);
            if ($order !== null) {
                $this->fulfillments->completeByDelivery($order, '云喇叭配送已送达，系统自动完成订单。');
            }

            return;
        }
        // 逆向终态：履约标记异常，不再标记已送达
        if (in_array($data->status, ['cancelled', 'exception', 'refunded', 'timeout'], true)) {
            $fulfillment = $this->resolveFulfillment($delivery);
            if ($fulfillment !== null) {
                $fulfillment->update(['status' => 'exception']);
            }

            return;
        }

        // 前进中间态（accepted/arrived/picked_up/delivering）：
        // 云喇叭可能只下发「已收餐/配送中/已送达」，首个回调未必是接单，
        // 因此任何前进事件都要确保履约已创建，避免送达时缺失履约记录。
        if ($this->resolveFulfillment($delivery) === null) {
            $this->createFulfillment($delivery);
        }
    }

    private function createFulfillment(YunlabaDelivery $delivery): Fulfillment
    {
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

        return $fulfillment;
    }

    private function resolveFulfillment(YunlabaDelivery $delivery): ?Fulfillment
    {
        $fulfillmentId = $delivery->payload['fulfillment_id'] ?? null;
        if ($fulfillmentId !== null) {
            return Fulfillment::query()->find($fulfillmentId);
        }

        return Fulfillment::query()
            ->where('order_id', $delivery->order_id)
            ->where('carrier_code', 'yunlaba')
            ->where('tracking_no', $delivery->external_order_no)
            ->first();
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
