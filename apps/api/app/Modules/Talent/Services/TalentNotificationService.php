<?php

namespace App\Modules\Talent\Services;

use App\Modules\Notification\Services\NotificationService;
use App\Modules\Talent\Models\TalentApplication;
use App\Modules\Talent\Models\TalentLevel;
use App\Modules\Talent\Models\TalentProfile;
use App\Modules\Talent\Models\TalentProfileChangeRequest;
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

    /** 资料变更复核结果通知本人，避免用户长期停留在「待复核」状态。 */
    public function profileChangeReviewed(TalentProfileChangeRequest $request, bool $approved): void
    {
        $user = $request->user()->first();
        if ($user === null) {
            return;
        }
        $labels = $this->changedFieldLabels($request);
        $fields = $labels === [] ? '资料' : implode('、', $labels);
        if ($approved) {
            $this->notifications->create(
                $user, 'talent', 'talent_profile_change_approved',
                '达人资料变更已通过',
                "你的{$fields}变更已通过平台复核并生效。",
                'talent-profile-change:'.$request->public_id.':approved',
                false, ['in_app', 'wechat_mini'],
                ['change_request_id' => $request->public_id],
            );

            return;
        }

        $this->notifications->create(
            $user, 'talent', 'talent_profile_change_rejected',
            '达人资料变更未通过',
            "你的{$fields}变更未通过平台复核：".($request->review_note ?: '请修改后重新提交'),
            'talent-profile-change:'.$request->public_id.':rejected',
            false, ['in_app', 'wechat_mini'],
            ['change_request_id' => $request->public_id],
        );
    }

    /**
     * 变更字段中文名（changes 仅值加密，字段名可直接读取）。
     *
     * @return list<string>
     */
    private function changedFieldLabels(TalentProfileChangeRequest $request): array
    {
        $map = [
            'display_name' => '昵称',
            'gender' => '性别',
            'wechat' => '微信',
            'phone' => '手机号',
            'intro' => '简介',
            'avatar_url' => '头像',
        ];

        return collect(array_keys($request->changes ?? []))
            ->map(fn (string $key): ?string => $map[$key] ?? null)
            ->filter()
            ->values()
            ->all();
    }

    /** 等级提升时通知本人，并附带新等级权益入口。 */
    public function levelUpgraded(TalentProfile $profile, string $fromCode, string $toCode): void
    {
        $user = $profile->user()->first();
        if ($user === null) {
            return;
        }
        $toName = TalentLevel::query()->where('code', $toCode)->value('name') ?: $toCode;
        $fromName = TalentLevel::query()->where('code', $fromCode)->value('name') ?: $fromCode;
        $this->notifications->create(
            $user, 'talent', 'talent_level_upgraded',
            '达人等级提升',
            "恭喜你从 {$fromName} 升级为 {$toName}，可前往达人中心查看新的等级权益。",
            'talent-level-upgraded:'.$profile->public_id.':'.$toCode,
            false, ['in_app', 'wechat_mini'],
            ['profile_id' => $profile->public_id, 'level_code' => $toCode, 'level_name' => $toName],
        );
    }

    /**
     * 达人账号被停用 / 恢复时告知本人，避免停用后仍在大厅寻找达人专属任务。
     */
    public function statusChanged(TalentProfile $profile, bool $suspended, ?string $reason = null): void
    {
        $user = $profile->user()->first();
        if ($user === null) {
            return;
        }
        $eventKey = 'talent-profile-status:'.$profile->public_id.':'.($suspended ? 'suspended' : 'active').':'.now()->format('YmdHis');
        if ($suspended) {
            $this->notifications->create(
                $user, 'talent', 'talent_profile_suspended',
                '达人身份已停用',
                '你的达人身份已被平台停用，达人专属任务将不再展示与可领取。原因：'.($reason ?: '违反平台规则').'。如有异议请联系客服。',
                $eventKey,
                true, ['in_app', 'wechat_mini'],
                ['profile_id' => $profile->public_id, 'review_note' => $reason ?: '违反平台规则'],
            );

            return;
        }

        $this->notifications->create(
            $user, 'talent', 'talent_profile_resumed',
            '达人身份已恢复',
            '你的达人身份已恢复，可继续查看与领取达人专属任务。',
            $eventKey,
            true, ['in_app', 'wechat_mini'],
            ['profile_id' => $profile->public_id],
        );
    }
}
