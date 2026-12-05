<?php

namespace App\Modules\Yunlaba\DTO;

use App\Modules\Yunlaba\Models\YunlabaDelivery;
use Carbon\CarbonInterface;

class CallbackData
{
    /** @param array<string, mixed> $raw */
    public function __construct(
        public readonly string $orderNo,
        public readonly string $status,
        public readonly string $rawStatus,
        public readonly CarbonInterface $occurredAt,
        public readonly ?string $riderName,
        public readonly ?string $riderPhone,
        public readonly ?string $latitude,
        public readonly ?string $longitude,
        public readonly array $raw,
    ) {}

    public function isUnknown(): bool
    {
        return $this->status === YunlabaDelivery::CALLBACK_STATUS_UNKNOWN;
    }
}
