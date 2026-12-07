<?php

namespace App\Modules\Talent\Services;

use App\Modules\Notification\Services\NotificationService;
use App\Modules\Talent\Models\TalentApplication;
use App\Modules\Talent\Models\TalentSettlement;

class TalentNotificationService
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function submitted(TalentApplication $application): void
    {
        $user = $application->user()->first();
        if ($user === null) {
            return;
        }
        $this->notifications->create(
            $user, 'talent', 'talent_application_submitted',
            '达人入驻申请已提交',
            '你的达人入驻申请已提交，平台将尽快审核。',
            'talent-application-submitted:'.$application->public_id,
            false, ['in_app'],
            ['application_id' => $application->public_id],
        );
    }

    public function reviewed(TalentApplication $application, bool $approved): void
    {
        $user = $application->user()->first();
        if ($user === null) {
            return;
        }
        if ($approved) {
            $this->notifications->create(
                $user, 'talent', 'talent_application_approved',
                '达人入驻审核通过',
                '恭喜你已通过达人入驻审核，可前往达人中心查看资料与收益。',
                'talent-application-reviewed:'.$application->public_id.':approved',
                false, ['in_app', 'wechat_mini'],
                ['application_id' => $application->public_id],
            );

            return;
        }

        $this->notifications->create(
            $user, 'talent', 'talent_application_rejected',
            '达人入驻审核未通过',
            '你的达人入驻申请暂未通过：'.($application->review_remark ?: '请修改后重新提交'),
            'talent-application-reviewed:'.$application->public_id.':rejected',
            false, ['in_app', 'wechat_mini'],
            ['application_id' => $application->public_id],
        );
    }

    public function settlementCredited(TalentSettlement $settlement): void
    {
        $user = $settlement->user()->first();
        if ($user === null) {
            return;
        }
        $this->notifications->create(
            $user, 'talent', 'talent_settlement_credited',
            '达人合作结算到账',
            '合作结算 ¥'.number_format($settlement->amount_cents / 100, 2).' 已入账到你的钱包。',
            'talent-settlement-credited:'.$settlement->public_id,
            true, ['in_app', 'wechat_mini'],
            ['settlement_id' => $settlement->public_id],
        );
    }
}
