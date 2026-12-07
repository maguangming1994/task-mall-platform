<?php

namespace App\Modules\Talent\Services;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Assets\Services\AssetLedgerService;
use App\Modules\Talent\Models\TalentBusinessRecord;
use App\Modules\Talent\Models\TalentProfile;
use App\Modules\Talent\Models\TalentSettlement;
use App\Modules\Wallet\Models\UserBankCard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TalentSettlementService
{
    public function __construct(
        private readonly AssetLedgerService $assets,
        private readonly TalentNotificationService $notifications,
    ) {}

    /**
     * 一口价直接取价格；分成按四舍五入到分。
     */
    public static function amountCents(string $pricingMode, int $priceCents, int $basisCents, int $rateBps): int
    {
        if ($pricingMode === TalentBusinessRecord::PRICING_COMMISSION) {
            return intdiv($basisCents * $rateBps + 5000, 10000);
        }

        return $priceCents;
    }

    public function create(AdminUser $admin, TalentBusinessRecord $record, array $data): TalentSettlement
    {
        if (TalentSettlement::query()->where('business_record_id', $record->id)->exists()) {
            throw ValidationException::withMessages(['settlement' => ['该合作记录已生成结算单。']]);
        }
        if ($record->stage === TalentBusinessRecord::STAGE_CANCELLED) {
            throw ValidationException::withMessages(['settlement' => ['已取消的合作不可结算。']]);
        }

        $profile = TalentProfile::query()->findOrFail($record->talent_profile_id);
        if ($profile->status !== TalentProfile::STATUS_ACTIVE) {
            throw ValidationException::withMessages(['settlement' => ['达人已停用，无法结算。']]);
        }
        if ($profile->user_id === null) {
            throw ValidationException::withMessages(['settlement' => ['达人未绑定平台用户，无法结算。']]);
        }

        $user = User::query()->findOrFail($profile->user_id);
        $identityStatus = $user->identityVerification()->first()?->status ?? 'not_submitted';
        if ($identityStatus !== 'verified') {
            throw ValidationException::withMessages(['settlement' => ['达人未完成实名认证，无法结算。']]);
        }

        $bankCard = UserBankCard::query()
            ->where('user_id', $user->id)
            ->where('is_default', true)
            ->first();
        if ($bankCard === null) {
            throw ValidationException::withMessages(['settlement' => ['达人未绑定默认银行卡，无法结算。']]);
        }

        $amount = self::amountCents(
            $record->pricing_mode,
            (int) $record->price_cents,
            (int) $record->settlement_basis_cents,
            (int) $record->commission_rate_bps,
        );
        if ($amount <= 0) {
            throw ValidationException::withMessages(['settlement' => ['结算金额必须大于 0。']]);
        }

        $idempotencyKey = (string) ($data['idempotency_key'] ?? 'talent-settlement:'.$record->public_id);
        $idempotencyHash = hash('sha256', $idempotencyKey);
        $existing = TalentSettlement::query()->where('idempotency_key_hash', $idempotencyHash)->first();
        if ($existing !== null) {
            return $existing;
        }

        return TalentSettlement::query()->create([
            'settlement_no' => 'TS'.now()->format('Ymd').strtoupper(substr((string) Str::ulid(), -10)),
            'business_record_id' => $record->id,
            'talent_profile_id' => $profile->id,
            'user_id' => $user->id,
            'campus_id' => $profile->campus_id,
            'amount_cents' => $amount,
            'basis_cents' => (int) $record->settlement_basis_cents,
            'rate_bps' => (int) $record->commission_rate_bps,
            'pricing_mode' => $record->pricing_mode,
            'status' => TalentSettlement::STATUS_PENDING,
            'idempotency_key_hash' => $idempotencyHash,
            'bank_card_snapshot' => [
                'bank_name' => $bankCard->bank_name,
                'card_tail' => $bankCard->card_tail,
                'cardholder_name' => $bankCard->cardholder_name,
            ],
            'identity_status' => $identityStatus,
            'requested_by_admin_id' => $admin->id,
        ]);
    }

    public function decide(AdminUser $admin, TalentSettlement $settlement, string $action, ?string $remark = null): TalentSettlement
    {
        if (! in_array($action, ['approve', 'reject', 'credit'], true)) {
            throw ValidationException::withMessages(['action' => ['结算操作无效。']]);
        }

        if ($action === 'credit') {
            return $this->credit($admin, $settlement);
        }

        return DB::transaction(function () use ($admin, $settlement, $action, $remark): TalentSettlement {
            $locked = TalentSettlement::query()->lockForUpdate()->findOrFail($settlement->id);
            if ($action === 'approve') {
                if ($locked->status !== TalentSettlement::STATUS_PENDING) {
                    throw ValidationException::withMessages(['settlement' => ['仅待复核的结算可确认。']]);
                }
                $locked->forceFill([
                    'status' => TalentSettlement::STATUS_APPROVED,
                    'reviewed_by_admin_id' => $admin->id,
                    'reviewed_at' => now(),
                    'remark' => $remark,
                ])->save();

                return $locked->fresh();
            }

            if (! in_array($locked->status, [TalentSettlement::STATUS_PENDING, TalentSettlement::STATUS_APPROVED], true)) {
                throw ValidationException::withMessages(['settlement' => ['当前结算状态不可驳回。']]);
            }
            if ($remark === null || trim($remark) === '') {
                throw ValidationException::withMessages(['remark' => ['驳回时必须填写原因。']]);
            }
            $locked->forceFill([
                'status' => TalentSettlement::STATUS_REJECTED,
                'reviewed_by_admin_id' => $admin->id,
                'reviewed_at' => now(),
                'remark' => $remark,
            ])->save();

            return $locked->fresh();
        });
    }

    private function credit(AdminUser $admin, TalentSettlement $settlement): TalentSettlement
    {
        $credited = DB::transaction(function () use ($admin, $settlement): TalentSettlement {
            $locked = TalentSettlement::query()->lockForUpdate()->findOrFail($settlement->id);
            if ($locked->status === TalentSettlement::STATUS_CREDITED) {
                return $locked;
            }
            if ($locked->status !== TalentSettlement::STATUS_APPROVED) {
                throw ValidationException::withMessages(['settlement' => ['仅已复核的结算可入账。']]);
            }

            $user = User::query()->findOrFail($locked->user_id);
            $eventKey = 'talent-settlement:'.$locked->public_id;
            $this->assets->changeWallet($user, (int) $locked->amount_cents, '达人合作结算入账。', $eventKey, $admin, 'talent_settlement');

            $locked->forceFill([
                'status' => TalentSettlement::STATUS_CREDITED,
                'wallet_event_key' => $eventKey,
                'reviewed_by_admin_id' => $locked->reviewed_by_admin_id ?? $admin->id,
                'reviewed_at' => $locked->reviewed_at ?? now(),
                'credited_at' => now(),
            ])->save();

            return $locked->fresh();
        });

        $this->notifications->settlementCredited($credited);

        return $credited;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function adminList(array $filters): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $size = min(50, max(1, (int) ($filters['page_size'] ?? 10)));

        $query = TalentSettlement::query()->with(['profile', 'user', 'businessRecord'])->latest('id');
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['keyword'])) {
            $keyword = $filters['keyword'];
            $query->where(function ($builder) use ($keyword): void {
                $builder->where('settlement_no', 'like', "%{$keyword}%")
                    ->orWhereHas('profile', fn ($profileQuery) => $profileQuery->where('display_name', 'like', "%{$keyword}%"));
            });
        }
        $campusId = request()->attributes->get('campus_database_id');
        if (is_int($campusId)) {
            $query->where('campus_id', $campusId);
        }

        $total = (clone $query)->count();
        $items = $query->forPage($page, $size)->get();

        return [
            'items' => $items->map(fn (TalentSettlement $settlement) => $this->present($settlement))->values()->all(),
            'pagination' => ['page' => $page, 'page_size' => $size, 'total' => $total],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function present(TalentSettlement $settlement): array
    {
        $settlement->loadMissing(['profile', 'user', 'businessRecord']);
        $profile = $settlement->profile;

        return [
            'id' => $settlement->public_id,
            'settlement_no' => $settlement->settlement_no,
            'status' => $settlement->status,
            'pricing_mode' => $settlement->pricing_mode,
            'amount_cents' => $settlement->amount_cents,
            'basis_cents' => $settlement->basis_cents,
            'rate_bps' => $settlement->rate_bps,
            'identity_status' => $settlement->identity_status,
            'bank_card' => $settlement->bank_card_snapshot,
            'remark' => $settlement->remark,
            'reviewed_at' => $settlement->reviewed_at?->toIso8601String(),
            'credited_at' => $settlement->credited_at?->toIso8601String(),
            'created_at' => $settlement->created_at?->toIso8601String(),
            'talent' => $profile === null ? null : [
                'id' => $profile->public_id,
                'display_name' => $profile->display_name,
            ],
            'business_record' => $settlement->businessRecord === null ? null : [
                'id' => $settlement->businessRecord->public_id,
                'title' => $settlement->businessRecord->title,
            ],
            'user' => $settlement->user === null ? null : [
                'id' => $settlement->user->public_id,
                'nickname' => $settlement->user->nickname,
            ],
        ];
    }
}
