<?php

namespace App\Modules\Talent\Services;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Talent\Models\TalentBusinessRecord;
use App\Modules\Talent\Models\TalentProfile;
use Illuminate\Validation\ValidationException;

class TalentBusinessService
{
    /** @var array<string, list<string>> */
    private const TRANSITIONS = [
        TalentBusinessRecord::STAGE_CONTACTED => [TalentBusinessRecord::STAGE_REPORTED, TalentBusinessRecord::STAGE_CANCELLED],
        TalentBusinessRecord::STAGE_REPORTED => [TalentBusinessRecord::STAGE_COOPERATING, TalentBusinessRecord::STAGE_CANCELLED],
        TalentBusinessRecord::STAGE_COOPERATING => [TalentBusinessRecord::STAGE_COMPLETED, TalentBusinessRecord::STAGE_CANCELLED],
        TalentBusinessRecord::STAGE_COMPLETED => [],
        TalentBusinessRecord::STAGE_CANCELLED => [],
    ];

    public function __construct(private readonly TalentDictionaryService $dictionary) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(AdminUser $admin, array $data): TalentBusinessRecord
    {
        $profile = TalentProfile::query()->where('public_id', $data['talent_profile_id'])->first();
        if ($profile === null) {
            throw ValidationException::withMessages(['talent_profile_id' => ['达人不存在。']]);
        }

        $this->assertPricing($data);

        return TalentBusinessRecord::query()->create([
            'talent_profile_id' => $profile->id,
            'campus_id' => $profile->campus_id,
            'title' => (string) $data['title'],
            'stage' => (string) ($data['stage'] ?? TalentBusinessRecord::STAGE_CONTACTED),
            'report_at' => $data['report_at'] ?? null,
            'report_platform_code' => $data['report_platform_code'] ?? null,
            'cooperation_start_at' => $data['cooperation_start_at'] ?? null,
            'cooperation_end_at' => $data['cooperation_end_at'] ?? null,
            'cooperation_platform_codes' => $data['cooperation_platform_codes'] ?? [],
            'pricing_mode' => (string) ($data['pricing_mode'] ?? TalentBusinessRecord::PRICING_FIXED),
            'price_cents' => (int) ($data['price_cents'] ?? 0),
            'commission_rate_bps' => (int) ($data['commission_rate_bps'] ?? 0),
            'settlement_basis_cents' => (int) ($data['settlement_basis_cents'] ?? 0),
            'bd_admin_id' => $admin->id,
            'bd_wechat_encrypted' => $data['bd_wechat'] ?? null,
            'internal_remark' => $data['internal_remark'] ?? null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(TalentBusinessRecord $record, array $data): TalentBusinessRecord
    {
        $this->assertPricing(array_merge([
            'pricing_mode' => $record->pricing_mode,
            'price_cents' => $record->price_cents,
            'commission_rate_bps' => $record->commission_rate_bps,
        ], $data));

        // 后台未获敏感权限时回传的是脱敏值，忽略该值避免覆盖真实微信号。
        $bdWechat = $data['bd_wechat'] ?? null;
        if ($bdWechat !== null && str_contains($bdWechat, '*')) {
            $bdWechat = null;
        }

        $record->fill(array_filter([
            'title' => $data['title'] ?? null,
            'report_at' => $data['report_at'] ?? null,
            'report_platform_code' => $data['report_platform_code'] ?? null,
            'cooperation_start_at' => $data['cooperation_start_at'] ?? null,
            'cooperation_end_at' => $data['cooperation_end_at'] ?? null,
            'cooperation_platform_codes' => $data['cooperation_platform_codes'] ?? null,
            'pricing_mode' => $data['pricing_mode'] ?? null,
            'price_cents' => $data['price_cents'] ?? null,
            'commission_rate_bps' => $data['commission_rate_bps'] ?? null,
            'settlement_basis_cents' => $data['settlement_basis_cents'] ?? null,
            'bd_wechat_encrypted' => $bdWechat,
            'internal_remark' => $data['internal_remark'] ?? null,
        ], fn ($value) => $value !== null));
        $record->save();

        return $record->fresh();
    }

    public function advance(TalentBusinessRecord $record, string $stage): TalentBusinessRecord
    {
        $allowed = self::TRANSITIONS[$record->stage] ?? [];
        if (! in_array($stage, $allowed, true)) {
            throw ValidationException::withMessages(['stage' => ['当前合作阶段不允许该流转。']]);
        }
        $record->forceFill(['stage' => $stage])->save();

        return $record->fresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertPricing(array $data): void
    {
        $mode = (string) ($data['pricing_mode'] ?? TalentBusinessRecord::PRICING_FIXED);
        if (! in_array($mode, [TalentBusinessRecord::PRICING_FIXED, TalentBusinessRecord::PRICING_COMMISSION], true)) {
            throw ValidationException::withMessages(['pricing_mode' => ['结算方式无效。']]);
        }
        if ($mode === TalentBusinessRecord::PRICING_FIXED && (int) ($data['price_cents'] ?? 0) <= 0) {
            throw ValidationException::withMessages(['price_cents' => ['一口价必须大于 0。']]);
        }
        if ($mode === TalentBusinessRecord::PRICING_COMMISSION) {
            $rate = (int) ($data['commission_rate_bps'] ?? 0);
            if ($rate <= 0 || $rate > 10000) {
                throw ValidationException::withMessages(['commission_rate_bps' => ['分成比例需在 0-100% 之间。']]);
            }
        }
    }
}
