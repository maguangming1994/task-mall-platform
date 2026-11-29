<?php

namespace Database\Seeders;

use App\Modules\Community\Models\CommunityAdPackage;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class CommunityAdPackageSeeder extends Seeder
{
    public function run(): void
    {
        $defaults = [
            ['post_pin', '置顶 1 天', 1, 500],
            ['post_pin', '置顶 3 天', 3, 1200],
            ['post_pin', '置顶 7 天', 7, 2500],
            ['community_ad', '投放 1 天', 1, 8000],
            ['community_ad', '投放 3 天', 3, 21000],
            ['community_ad', '投放 5 天', 5, 32000],
            ['community_ad', '投放 7 天', 7, 42000],
        ];
        foreach ($defaults as $index => [$scene, $name, $days, $price]) {
            CommunityAdPackage::query()->firstOrCreate(
                ['scene' => $scene, 'days' => $days],
                [
                    'public_id' => (string) Str::ulid(),
                    'name' => $name,
                    'price_cents' => $price,
                    'enabled' => true,
                    'sort_order' => $index,
                ],
            );
        }
    }
}
