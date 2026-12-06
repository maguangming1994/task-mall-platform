<?php

namespace App\Modules\Yunlaba\DTO;

class StoreMappingData
{
    public function __construct(
        public readonly string $source,
        public readonly string $uuid,
        public readonly string $state,
        public readonly string $kind,
        public readonly string $internalId,
        public readonly string $name,
        public readonly string $address,
        public readonly string $contactPhone,
    ) {}
}
