<?php

namespace App\Modules\Talent\Services;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Talent\Models\TalentProfile;
use App\Modules\Talent\Models\TalentProfileChangeRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * 达人资料关键字段变更复核。
 *
 * 昵称、性别、微信、手机、简介、头像会影响平台对达人的识别与结算触达，
 * 因此用户提交后先生成待复核记录，平台通过后才写入主档；未涉及关键字段的修改
 * （例如平台账号增删改）仍由 TalentSelfService 直接生效。
 */
class TalentProfileChangeService
{
    /** 变更字段 => 主档列名。 */
    private const COLUMN_MAP = [
        'display_name' => 'display_name',
        'gender' => 'gender',
        'intro' => 'intro',
        'avatar_url' => 'avatar_url',
    ];

    private const ENCRYPTED_KEYS = ['wechat', 'phone'];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function submit(User $user, TalentProfile $profile, array $data): ?TalentProfileChangeRequest
    {
        $changes = [];
        foreach (self::COLUMN_MAP as $key => $column) {
            if (! array_key_exists($key, $data)) {
                continue;
            }
            $value = is_string($data[$key]) ? trim($data[$key]) : $data[$key];
            // 与原值一致时不生成复核单，避免用户仅保存账号也触发一次无意义复核。
            if ((string) ($value ?? '') === (string) ($profile->{$column} ?? '')) {
                continue;
            }
            $changes[$key] = $value;
        }
        foreach (self::ENCRYPTED_KEYS as $key) {
            if (empty($data[$key])) {
                continue;
            }
            $value = (string) $data[$key];
            $column = $key === 'wechat' ? 'wechat_encrypted' : 'phone_encrypted';
            if ($value === (string) ($profile->{$column} ?? '')) {
                continue;
            }
            $changes[$key] = $value;
        }

        if ($changes === []) {
            return null;
        }

        $pending = TalentProfileChangeRequest::query()
            ->where('talent_profile_id', $profile->id)
            ->where('status', TalentProfileChangeRequest::STATUS_PENDING)
            ->first();
        if ($pending !== null) {
            throw ValidationException::withMessages(['profile' => ['你已有资料变更正在复核，请等待审核结果后再提交。']]);
        }

        return TalentProfileChangeRequest::query()->create([
            'talent_profile_id' => $profile->id,
            'user_id' => $user->id,
            'campus_id' => $profile->campus_id,
            'status' => TalentProfileChangeRequest::STATUS_PENDING,
            'changes' => $this->encodeChanges($changes),
            'reason' => $data['reason'] ?? null,
        ]);
    }

    public function review(AdminUser $admin, TalentProfileChangeRequest $request, bool $approved, ?string $note): TalentProfileChangeRequest
    {
        return DB::transaction(function () use ($admin, $request, $approved, $note): TalentProfileChangeRequest {
            $locked = TalentProfileChangeRequest::query()->lockForUpdate()->findOrFail($request->id);
            if ($locked->status !== TalentProfileChangeRequest::STATUS_PENDING) {
                throw ValidationException::withMessages(['status' => ['该变更已处理，请勿重复审核。']]);
            }
            if (! $approved && blank($note)) {
                throw ValidationException::withMessages(['note' => ['驳回变更时必须填写原因。']]);
            }

            $before = $this->present($locked);
            if ($approved) {
                $this->applyChanges($locked);
            }
            $locked->update([
                'status' => $approved ? TalentProfileChangeRequest::STATUS_APPROVED : TalentProfileChangeRequest::STATUS_REJECTED,
                'review_note' => $note,
                'reviewed_by_admin_id' => $admin->id,
                'reviewed_at' => now(),
            ]);
            $fresh = $locked->fresh(['user', 'reviewer', 'profile']);
            $this->audit->record(
                $admin,
                'talent_profile_change_request.'.($approved ? 'approve' : 'reject'),
                'talent_profile_change_request',
                $locked->public_id,
                $before,
                $this->present($fresh),
                $note,
            );

            return $fresh;
        });
    }

    /** @return array<string, mixed>|null */
    public function pendingFor(User $user): ?array
    {
        $pending = TalentProfileChangeRequest::query()
            ->where('user_id', $user->id)
            ->where('status', TalentProfileChangeRequest::STATUS_PENDING)
            ->latest('id')
            ->first();

        return $pending === null ? null : $this->present($pending);
    }

    /** @return array<string, mixed> */
    public function present(TalentProfileChangeRequest $request): array
    {
        $changes = $this->decodeChanges($request->changes ?? []);
        foreach (self::ENCRYPTED_KEYS as $key) {
            if (isset($changes[$key])) {
                $changes[$key] = $this->maskContact((string) $changes[$key]);
            }
        }

        return [
            'id' => $request->public_id,
            'status' => $request->status,
            'changes' => $changes,
            'reason' => $request->reason,
            'review_note' => $request->review_note,
            'reviewed_by' => $request->reviewer?->display_name,
            'reviewed_at' => $request->reviewed_at?->toIso8601String(),
            'submitted_at' => $request->created_at?->toIso8601String(),
        ];
    }

    /** @param array<string, mixed> $changes */
    private function applyChanges(TalentProfileChangeRequest $request): void
    {
        $changes = $this->decodeChanges($request->changes ?? []);
        $profile = TalentProfile::query()->lockForUpdate()->findOrFail($request->talent_profile_id);

        $fill = [];
        foreach (self::COLUMN_MAP as $key => $column) {
            if (array_key_exists($key, $changes)) {
                $fill[$column] = $changes[$key];
            }
        }
        if ($fill !== []) {
            $profile->fill($fill);
        }
        if (array_key_exists('wechat', $changes)) {
            $profile->wechat_encrypted = (string) $changes['wechat'];
        }
        if (array_key_exists('phone', $changes)) {
            $profile->phone_encrypted = (string) $changes['phone'];
        }
        $profile->save();
    }

    /** @param array<string, mixed> $changes */
    private function encodeChanges(array $changes): array
    {
        foreach (self::ENCRYPTED_KEYS as $key) {
            if (isset($changes[$key]) && $changes[$key] !== '') {
                $changes[$key] = Crypt::encryptString((string) $changes[$key]);
            }
        }

        return $changes;
    }

    /** @param array<string, mixed> $changes */
    private function decodeChanges(array $changes): array
    {
        foreach (self::ENCRYPTED_KEYS as $key) {
            if (! isset($changes[$key]) || $changes[$key] === '') {
                continue;
            }
            try {
                $changes[$key] = Crypt::decryptString((string) $changes[$key]);
            } catch (\Throwable) {
                // 历史明文或密钥轮换：保持原值，避免复核流程整体失败。
            }
        }

        return $changes;
    }

    private function maskContact(string $value): string
    {
        $length = mb_strlen($value);
        if ($length <= 2) {
            return str_repeat('*', $length);
        }

        return mb_substr($value, 0, 1).str_repeat('*', max(1, $length - 2)).mb_substr($value, -1);
    }
}
