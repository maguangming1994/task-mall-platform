<?php

namespace App\Modules\Talent\Services;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Auth\Services\PhoneVerificationService;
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
    /** 变更手机号时的短信验证码场景。 */
    public const PHONE_CHANGE_SCENE = 'talent_profile_change';

    /** 变更字段 => 主档列名。 */
    private const COLUMN_MAP = [
        'display_name' => 'display_name',
        'gender' => 'gender',
        'intro' => 'intro',
        'avatar_url' => 'avatar_url',
    ];

    private const ENCRYPTED_KEYS = ['wechat', 'phone'];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly PhoneVerificationService $phones,
        private readonly TalentNotificationService $notifications,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function submit(User $user, TalentProfile $profile, array $data): ?TalentProfileChangeRequest
    {
        return DB::transaction(function () use ($user, $profile, $data): ?TalentProfileChangeRequest {
            // 锁定主档行，串行化同一达人的提交，避免并发请求各自看不到对方的待审记录而重复生成。
            $locked = TalentProfile::query()->lockForUpdate()->findOrFail($profile->id);
            $changes = $this->collectChanges($locked, $data);
            if ($changes === []) {
                return null;
            }

            $pending = TalentProfileChangeRequest::query()
                ->where('talent_profile_id', $locked->id)
                ->where('status', TalentProfileChangeRequest::STATUS_PENDING)
                ->lockForUpdate()
                ->exists();
            if ($pending) {
                throw ValidationException::withMessages(['profile' => ['你已有资料变更正在复核，请等待审核结果后再提交。']]);
            }

            // 手机号是结算与找回的关键触达渠道，变更必须由新号码完成短信验证。
            if (array_key_exists('phone', $changes)) {
                $this->assertPhoneChangeVerified((string) $changes['phone'], $data);
            }

            return TalentProfileChangeRequest::query()->create([
                'talent_profile_id' => $locked->id,
                'user_id' => $user->id,
                'campus_id' => $locked->campus_id,
                'status' => TalentProfileChangeRequest::STATUS_PENDING,
                'changes' => $this->encodeChanges($changes),
                'reason' => $data['reason'] ?? null,
            ]);
        });
    }

    public function review(AdminUser $admin, TalentProfileChangeRequest $request, bool $approved, ?string $note): TalentProfileChangeRequest
    {
        $reviewed = DB::transaction(function () use ($admin, $request, $approved, $note): TalentProfileChangeRequest {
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

        // 审核结论需要触达本人，避免用户长期停留在「待复核」状态。
        $this->notifications->profileChangeReviewed($reviewed, $approved);

        return $reviewed;
    }

    /**
     * 待复核记录；$status 传 null 时返回该用户最近一次任意状态的记录（用于查询历史）。
     *
     * @return array<string, mixed>|null
     */
    public function pendingFor(User $user, ?string $status = TalentProfileChangeRequest::STATUS_PENDING): ?array
    {
        $pending = TalentProfileChangeRequest::query()
            ->where('user_id', $user->id)
            ->when($status !== null, fn ($query) => $query->where('status', $status))
            ->latest('id')
            ->first();

        return $pending === null ? null : $this->present($pending);
    }

    /**
     * 用户侧的变更记录：最新一条用于展示当前进度，列表用于回看历史与驳回原因。
     *
     * @return array{latest: array<string, mixed>|null, items: array<int, array<string, mixed>>}
     */
    public function historyFor(User $user, int $limit = 10): array
    {
        $requests = TalentProfileChangeRequest::query()
            ->with('reviewer')
            ->where('user_id', $user->id)
            ->latest('id')
            ->limit(max(1, $limit))
            ->get()
            ->map(fn (TalentProfileChangeRequest $request): array => $this->present($request))
            ->values()
            ->all();

        return ['latest' => $requests[0] ?? null, 'items' => $requests];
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

    /**
     * 收集相对主档真实发生变化的字段；与原值一致时不生成复核单，避免用户仅保存账号也触发一次无意义复核。
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function collectChanges(TalentProfile $profile, array $data): array
    {
        $changes = [];
        foreach (self::COLUMN_MAP as $key => $column) {
            if (! array_key_exists($key, $data)) {
                continue;
            }
            $value = is_string($data[$key]) ? trim($data[$key]) : $data[$key];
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

        return $changes;
    }

    /**
     * 新手机号必须通过 talent_profile_change 场景的短信验证码，避免资料变更把联系方式改成任意未验证号码。
     *
     * @param  array<string, mixed>  $data
     */
    private function assertPhoneChangeVerified(string $phone, array $data): void
    {
        $code = (string) ($data['phone_verification_code'] ?? '');
        if ($code === '' || ! $this->phones->verify($phone, self::PHONE_CHANGE_SCENE, $code)) {
            throw ValidationException::withMessages(['phone_verification_code' => ['手机验证码无效或已过期，请重新获取。']]);
        }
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
