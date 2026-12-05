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
            'received' => YunlabaDelivery::STATUS_ACCEPTED,
            'delivering' => YunlabaDelivery::STATUS_DELIVERING,
            'delivered' => YunlabaDelivery::STATUS_DELIVERED,
            default => throw new UnexpectedValueException('不支持的云喇叭回调状态。'),
        };
    }

    public function expressStatus(string $callbackStatus): string
    {
        return match ($callbackStatus) {
            'received' => ExpressPickupOrder::STATUS_ACCEPTED,
            'delivering' => ExpressPickupOrder::STATUS_PICKED_UP,
            'delivered' => ExpressPickupOrder::STATUS_DELIVERED,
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
            YunlabaDelivery::STATUS_DELIVERING,
            ExpressPickupOrder::STATUS_PICKED_UP => 2,
            YunlabaDelivery::STATUS_DELIVERED,
            ExpressPickupOrder::STATUS_DELIVERED => 3,
            YunlabaDelivery::STATUS_CANCELLED,
            ExpressPickupOrder::STATUS_CANCELLED,
            ExpressPickupOrder::STATUS_COMPLETED => 99,
            default => -1,
        };
    }
}
