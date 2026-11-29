<?php

namespace Database\Seeders;

use App\Modules\Distribution\Models\DistributionLevel;
use Illuminate\Database\Seeder;

class DistributionLevelSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['code' => 'D1', 'name' => 'D1 推广员', 'coefficient' => 1.000, 'min_commission_amount' => 0, 'min_order_count' => 0, 'sort_order' => 0],
            ['code' => 'D2', 'name' => 'D2 资深推广员', 'coefficient' => 1.100, 'min_commission_amount' => 100000, 'min_order_count' => 50, 'sort_order' => 10],
            ['code' => 'D3', 'name' => 'D3 核心推广员', 'coefficient' => 1.200, 'min_commission_amount' => 500000, 'min_order_count' => 200, 'sort_order' => 20],
        ] as $level) {
            DistributionLevel::query()->firstOrCreate(
                ['code' => $level['code']],
                $level + ['status' => DistributionLevel::STATUS_ACTIVE],
            );
        }
    }
}
