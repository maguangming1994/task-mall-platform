<?php

namespace Database\Seeders;

use App\Modules\Payment\Models\PaymentSceneChannel;
use App\Modules\Payment\Services\PaymentSceneChannelService;
use Illuminate\Database\Seeder;

class PaymentSceneChannelSeeder extends Seeder
{
    public function run(): void
    {
        foreach (PaymentSceneChannelService::SCENES as $scene => $meta) {
            foreach ($meta['channels'] as $index => $channel) {
                PaymentSceneChannel::query()->firstOrCreate(
                    ['scene' => $scene, 'channel' => $channel],
                    [
                        'enabled' => true,
                        'is_default' => $index === 0,
                        'sort_order' => ($index + 1) * 10,
                    ],
                );
            }
        }
    }
}
