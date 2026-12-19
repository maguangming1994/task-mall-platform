<?php

namespace App\Console\Commands;

use App\Modules\Community\Services\CommunityPromotionService;
use Illuminate\Console\Command;

class ExpireCommunityPromotions extends Command
{
    protected $signature = 'community:expire-promotions';

    protected $description = '推进到期的帖子置顶与社区广告位';

    public function handle(CommunityPromotionService $promotions): int
    {
        $result = $promotions->expireDue();
        $this->info(sprintf(
            '置顶到期 %d 条，超时未支付置顶 %d 条，超时未支付广告 %d 条，广告位开始 %d 条，广告位结束 %d 条。',
            $result['pins_expired'],
            $result['pins_cancelled'],
            $result['campaigns_cancelled'],
            $result['schools_started'],
            $result['schools_finished'],
        ));

        return self::SUCCESS;
    }
}
