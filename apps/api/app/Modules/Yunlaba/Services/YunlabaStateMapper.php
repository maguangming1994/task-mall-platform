<?php

namespace App\Modules\Yunlaba\Services;

use App\Modules\ExpressPickup\Models\ExpressPickupOrder;
use App\Modules\Yunlaba\Models\YunlabaDelivery;
use UnexpectedValueException;

class YunlabaStateMapper
{
    public function deliveryStatus(string $callbackStatus): string
    {
        return match ($callbackStatus) {
            'accepted' => YunlabaDelivery::STATUS_ACCEPTED,
            'arrived' => YunlabaDelivery::STATUS_ARRIVED,
            'picked_up' => YunlabaDelivery::STATUS_PICKED_UP,
            'delivering' => YunlabaDelivery::STATUS_DELIVERING,
            'delivered' => YunlabaDelivery::STATUS_DELIVERED,
            'cancelled' => YunlabaDelivery::STATUS_CANCELLED,
            'exception' => YunlabaDelivery::STATUS_EXCEPTION,
            'refunded' => YunlabaDelivery::STATUS_REFUNDED,
            'timeout' => YunlabaDelivery::STATUS_TIMEOUT,
            default => throw new UnexpectedValueException('不支持的云喇叭回调状态。'),
        };
    }

    public function expressStatus(string $callbackStatus): string
    {
        return match ($callbackStatus) {
            'accepted', 'arrived' => ExpressPickupOrder::STATUS_ACCEPTED,
            'picked_up', 'delivering' => ExpressPickupOrder::STATUS_PICKED_UP,
            'delivered' => ExpressPickupOrder::STATUS_DELIVERED,
            'cancelled', 'exception', 'refunded', 'timeout' => ExpressPickupOrder::STATUS_CANCELLED,
            default => throw new UnexpectedValueException('不支持的云喇叭回调状态。'),
        };
    }

    public function rank(string $status): int
    {
        return match ($status) {
            YunlabaDelivery::STATUS_AWAITING_CONFIRMATION,
            YunlabaDelivery::STATUS_PENDING,
            ExpressPickupOrder::STATUS_PENDING_ACCEPT => 0,
            YunlabaDelivery::STATUS_ACCEPTED,
            ExpressPickupOrder::STATUS_ACCEPTED => 1,
            YunlabaDelivery::STATUS_ARRIVED => 2,
            YunlabaDelivery::STATUS_PICKED_UP,
            ExpressPickupOrder::STATUS_PICKED_UP => 3,
            YunlabaDelivery::STATUS_DELIVERING => 4,
            YunlabaDelivery::STATUS_DELIVERED,
            ExpressPickupOrder::STATUS_DELIVERED => 5,
            YunlabaDelivery::STATUS_CANCELLED,
            YunlabaDelivery::STATUS_EXCEPTION,
            YunlabaDelivery::STATUS_REFUNDED,
            YunlabaDelivery::STATUS_TIMEOUT,
            ExpressPickupOrder::STATUS_CANCELLED,
            ExpressPickupOrder::STATUS_COMPLETED => 99,
            default => -1,
        };
    }
}
