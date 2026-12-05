<?php

namespace App\Modules\Yunlaba\DTO;

use Carbon\CarbonInterface;

class CallbackData
{
    /** @param array<string, mixed> $raw */
    public function __construct(
        public readonly string $orderNo,
        public readonly string $status,
        public readonly CarbonInterface $occurredAt,
        public readonly ?string $riderName,
        public readonly ?string $riderPhone,
        public readonly ?string $latitude,
        public readonly ?string $longitude,
        public readonly array $raw,
    ) {}
}
