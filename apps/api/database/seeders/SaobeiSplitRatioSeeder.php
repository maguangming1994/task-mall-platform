<?php

namespace Database\Seeders;

use App\Modules\Saobei\Models\SaobeiSplitRatio;
use Illuminate\Database\Seeder;

class SaobeiSplitRatioSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['role_code' => 'runner', 'bps' => 10000],
            ['role_code' => 'tutor', 'bps' => 8000],
            ['role_code' => 'agent', 'bps' => 0],
        ] as $row) {
            SaobeiSplitRatio::query()->firstOrCreate(
                ['role_code' => $row['role_code']],
                ['bps' => $row['bps'], 'enabled' => true],
            );
        }
    }
}
