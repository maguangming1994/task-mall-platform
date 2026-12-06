<?php

namespace App\Modules\Yunlaba\DTO;

class DeliveryOrderData
{
    /** @param array<int, array<string, mixed>> $items */
    public function __construct(
        public readonly string $businessType,
        public readonly string $orderNo,
        public readonly ?string $orderId,
        public readonly string $externalShopId,
        public readonly string $pickupName,
        public readonly string $pickupAddress,
        public readonly string $pickupPhone,
        public readonly string $receiverName,
        public readonly string $receiverPhone,
        public readonly string $receiverAddress,
        public readonly array $items,
        public readonly int $amountCents,
        public readonly ?string $expectedAt = null,
        public readonly ?string $remark = null,
        public readonly ?int $daySeq = null,
        public readonly ?string $extraPlatformOrderId = null,
        public readonly ?string $recipientLatitude = null,
        public readonly ?string $recipientLongitude = null,
    ) {}
}
