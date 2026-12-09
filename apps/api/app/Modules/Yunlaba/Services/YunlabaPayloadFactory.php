<?php

namespace App\Modules\Yunlaba\Services;

use App\Modules\Yunlaba\DTO\CallbackData;
use App\Modules\Yunlaba\DTO\DeliveryOrderData;
use App\Modules\Yunlaba\DTO\StoreMappingData;
use App\Modules\Yunlaba\Models\YunlabaDelivery;
use Carbon\Carbon;
use UnexpectedValueException;

/**
 * 云喇叭报文工厂（真实协议）。
 * 下单字段对齐 order.create，门店绑定对齐 shop.bind.msg，回调对齐 order.DeliveryStateSync。
 */
class YunlabaPayloadFactory
{
    /** 云喇叭后台未配置来源时的兜底平台名称。 */
    private const DEFAULT_SOURCE = '星火校园送';

    public function __construct(private readonly YunlabaSettingsService $settings) {}

    /** 云喇叭侧注册的平台来源，优先使用后台配置，避免正文 source 与签名 source 不一致。 */
    private function source(): string
    {
        $source = trim((string) ($this->settings->effective()['source'] ?? ''));

        return $source !== '' ? $source : self::DEFAULT_SOURCE;
    }

    /** @return array<string, mixed> */
    public function storeMapping(StoreMappingData $mapping): array
    {
        return [
            'shopId' => $mapping->uuid,
            'name' => $mapping->name,
            // 授权校验码：云喇叭跳转授权 H5 时传入的 state，授权完成后必须原样带回。
            'state' => $mapping->state,
            'address' => $mapping->address,
            'phone' => $mapping->contactPhone,
        ];
    }

    /** @return array<string, mixed> */
    public function create(DeliveryOrderData $order): array
    {
        $totalQuantity = array_sum(array_map(static fn (array $item): int => (int) ($item['quantity'] ?? 1), $order->items));
        $priceYuan = number_format($order->amountCents / 100, 2, '.', '');

        $payload = [
            'source' => $this->source(),
            'shop_id' => $order->externalShopId,
            'shop_name' => $order->pickupName,
            'shop_address' => $order->pickupAddress,
            'shop_phone' => $order->pickupPhone,
            'recipient_name' => $order->receiverName,
            'recipient_phone' => $order->receiverPhone,
            'recipient_address' => $order->receiverAddress,
            'order_id' => (string) ($order->orderId ?? $order->orderNo),
            'created_time' => (string) time(),
            'estimate_arrival_time' => $order->expectedAt !== null ? (int) strtotime($order->expectedAt) : time() + 1800,
            'original_price' => $priceYuan,
            'paid_price' => $priceYuan,
            'quantity' => $totalQuantity,
            'remarks' => $order->remark ?? '',
            'delivery_time' => 0,
            'day_seq' => $order->daySeq ?? 1,
            'notify_url' => rtrim((string) config('app.url'), '/').'/api/v1/yunlaba/callback',
            'foods' => array_map(static function (array $item): array {
                $unitCents = (int) ($item['unit_cash_amount'] ?? $item['price_cents'] ?? 0);

                return [
                    'name' => (string) ($item['name'] ?? $item['product_name'] ?? '商品'),
                    'quantity' => (int) ($item['quantity'] ?? 1),
                    'price' => number_format($unitCents / 100, 2, '.', ''),
                    'box_num' => 1,
                    'box_price' => '0.00',
                ];
            }, $order->items),
        ];
        if (filled($order->extraPlatformOrderId)) {
            $payload['extra_platform_order_id'] = $order->extraPlatformOrderId;
        }
        if (filled($order->recipientLatitude)) {
            $payload['recipient_latitude'] = $order->recipientLatitude;
        }
        if (filled($order->recipientLongitude)) {
            $payload['recipient_longitude'] = $order->recipientLongitude;
        }

        return $payload;
    }

    /** @return array<string, mixed> */
    public function urge(string $orderNo, string $shopId): array
    {
        return [
            'source' => $this->source(),
            'shop_id' => $shopId,
            'order_id' => $orderNo,
        ];
    }

    /** @return array<string, mixed> */
    public function cancel(string $orderNo, string $reason, string $shopId): array
    {
        return [
            'source' => $this->source(),
            'shop_id' => $shopId,
            'order_id' => $orderNo,
            'cancel_reason' => $reason,
        ];
    }

    /** @param array<string, mixed> $payload */
    public function callback(array $payload): CallbackData
    {
        $body = $this->normalizeCallbackBody($payload);
        $orderNo = $this->callbackOrderNo($body);
        if ($orderNo === '' && isset($body['data']) && is_array($body['data'])) {
            $body = $body['data'];
            $orderNo = $this->callbackOrderNo($body);
        }
        if ($orderNo === '') {
            $keys = implode(',', array_slice(array_keys($body), 0, 20));
            throw new UnexpectedValueException('回调缺少 order_id（body 字段：'.$keys.'）。');
        }

        // 官方真实回调字段：orderId / logisticsStatus / courierName / courierPhone / latitude / longitude
        $rawStatus = trim((string) (
            $body['logisticsStatus']
            ?? $body['logistics_status']
            ?? $body['delivery_status']
            ?? $body['deliveryStatus']
            ?? $body['status']
            ?? $body['state']
            ?? ''
        ));
        $status = $this->normalizeStatus($rawStatus);
        $occurredAt = filled($body['event_time'] ?? $body['eventTime'] ?? null)
            ? Carbon::parse((string) ($body['event_time'] ?? $body['eventTime']))
            : now();

        return new CallbackData(
            $orderNo,
            $status,
            $rawStatus,
            $occurredAt,
            $this->nullableString($body['courierName'] ?? $body['courier_name'] ?? $body['rider_name'] ?? $body['riderName'] ?? null),
            $this->nullableString($body['courierPhone'] ?? $body['courier_phone'] ?? $body['rider_phone'] ?? $body['riderPhone'] ?? null),
            $this->nullableString($body['rider_lat'] ?? $body['riderLat'] ?? $body['latitude'] ?? null),
            $this->nullableString($body['rider_lng'] ?? $body['riderLng'] ?? $body['longitude'] ?? null),
            $payload,
        );
    }

    /**
     * 兼容云喇叭回调 body 的多种承载方式：JSON 对象、JSON 字符串、URL 编码字符串。
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function normalizeCallbackBody(array $payload): array
    {
        $body = $payload['body'] ?? null;
        if (is_array($body)) {
            return $body;
        }
        if (! is_string($body)) {
            return $payload;
        }

        $trimmed = ltrim($body);
        if ($trimmed !== '' && str_starts_with($trimmed, '{')) {
            $decoded = json_decode($body, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        $parsed = [];
        parse_str($body, $parsed);

        return $parsed;
    }

    /** @param array<string, mixed> $body */
    private function callbackOrderNo(array $body): string
    {
        return trim((string) ($body['order_id']
            ?? $body['orderId']
            ?? $body['order_no']
            ?? $body['orderNo']
            ?? $body['extra_platform_order_id']
            ?? $body['extraPlatformOrderId']
            ?? ''));
    }

    /**
     * 将云喇叭回调的原始配送状态归一化为内部 canonical 状态。
     * 覆盖完整配送生命周期（含中英文/数字变体）；无法识别时返回 unknown，
     * 由回调服务记日志并 2xx 确认，避免平台因未知状态重试失败。
     */
    private function normalizeStatus(string $rawStatus): string
    {
        $raw = strtolower(trim($rawStatus));
        if ($raw === '') {
            return YunlabaDelivery::CALLBACK_STATUS_UNKNOWN;
        }

        $exact = [
            // 骑手接单
            'received' => 'accepted', 'accepted' => 'accepted', '接单' => 'accepted',
            '已接单' => 'accepted', '骑手已接单' => 'accepted', '骑手接单' => 'accepted',
            '102' => 'accepted', '10' => 'accepted',
            // 官方 4=商家出餐（我方近似为已接单/已开始处理）
            '商家出餐' => 'accepted', '已出餐' => 'accepted', '出餐' => 'accepted', '4' => 'accepted',
            // 骑手到店
            'arrived' => 'arrived', 'arrive' => 'arrived', 'arrive_store' => 'arrived',
            '到店' => 'arrived', '骑手到店' => 'arrived', '已到店' => 'arrived', '到店取货' => 'arrived',
            '骑手到店取餐' => 'arrived', '到店取餐' => 'arrived', '201' => 'arrived', '5' => 'arrived',
            // 骑手取货
            'picked_up' => 'picked_up', 'pickup' => 'picked_up', '取货' => 'picked_up',
            '已取货' => 'picked_up', '取餐' => 'picked_up', '已取餐' => 'picked_up',
            '收餐' => 'picked_up', '已收餐' => 'picked_up', '骑手已收餐' => 'picked_up',
            '骑手已取货' => 'picked_up', '骑手取货中' => 'picked_up', '202' => 'picked_up', '1' => 'picked_up',
            // 配送中
            'delivering' => 'delivering', '配送中' => 'delivering',
            '骑手配送中' => 'delivering', '送货中' => 'delivering', '203' => 'delivering', '2' => 'delivering',
            // 已送达
            'delivered' => 'delivered', 'completed' => 'delivered', '送达' => 'delivered',
            '已送达' => 'delivered', '骑手已送达' => 'delivered', '完成' => 'delivered', '302' => 'delivered', '3' => 'delivered',
            // 取消
            'cancelled' => 'cancelled', 'cancel' => 'cancelled', '取消' => 'cancelled',
            '已取消' => 'cancelled', '商家取消' => 'cancelled', '取消订单' => 'cancelled', '103' => 'cancelled',
            // 异常
            'exception' => 'exception', 'abnormal' => 'exception', '异常' => 'exception', '配送异常' => 'exception',
            // 退款
            'refunded' => 'refunded', 'refund' => 'refunded', '退款' => 'refunded',
            '已退款' => 'refunded', '退款成功' => 'refunded', '204' => 'refunded',
            // 超时
            'timeout' => 'timeout', 'overtime' => 'timeout', '超时' => 'timeout',
            '配送超时' => 'timeout', '已超时' => 'timeout', '205' => 'timeout',
        ];
        if (isset($exact[$raw])) {
            return $exact[$raw];
        }

        // 关键字兜底：按优先级从后往前匹配（终态优先于中间态）
        foreach (['超时' => 'timeout', '退款' => 'refunded', '异常' => 'exception', '取消' => 'cancelled', '送达' => 'delivered', '取货' => 'picked_up', '取餐' => 'picked_up', '收餐' => 'picked_up', '配送中' => 'delivering', '到店' => 'arrived', '接单' => 'accepted'] as $keyword => $canonical) {
            if (str_contains($raw, $keyword)) {
                return $canonical;
            }
        }

        return YunlabaDelivery::CALLBACK_STATUS_UNKNOWN;
    }

    private function nullableString(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
