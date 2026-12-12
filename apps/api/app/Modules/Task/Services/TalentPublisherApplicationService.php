<?php

namespace App\Modules\Task\Services;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Task\Models\TalentPublisherApplication;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TalentPublisherApplicationService
{
    /** 发布主体的展示文案，前后端共用同一口径。 */
    public const TYPE_LABELS = [
        TalentPublisherApplication::TYPE_INDIVIDUAL => '个人任务主',
        TalentPublisherApplication::TYPE_MCN => 'MCN 机构',
    ];

    public function __construct(private readonly TaskPublishingPermissionService $permissions) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function apply(User $user, array $data, string $idempotencyKey): TalentPublisherApplication
    {
        $hash = $this->fingerprint('talent-publisher-apply:'.$user->id.':'.$idempotencyKey);
        $applicantType = (string) ($data['applicant_type'] ?? '');
        if (! in_array($applicantType, TalentPublisherApplication::TYPES, true)) {
            throw ValidationException::withMessages(['applicant_type' => ['请选择入驻主体类型。']]);
        }

        $organizationName = null;
        $organizationCode = null;
        if ($applicantType === TalentPublisherApplication::TYPE_MCN) {
            $organizationName = trim((string) ($data['organization_name'] ?? ''));
            $organizationCode = strtoupper(trim((string) ($data['organization_code'] ?? '')));
            if ($organizationName === '') {
                throw ValidationException::withMessages(['organization_name' => ['MCN 机构必须填写机构名称。']]);
            }
            if (! preg_match('/^[0-9A-Z]{18}$/', $organizationCode)) {
                throw ValidationException::withMessages(['organization_code' => ['请填写 18 位统一社会信用代码。']]);
            }
        }

        $contactName = trim((string) ($data['contact_name'] ?? ''));
        $contactPhone = trim((string) ($data['contact_phone'] ?? ''));
        if ($contactPhone !== '' && ! preg_match('/^1[3-9]\d{9}$/', $contactPhone)) {
            throw ValidationException::withMessages(['contact_phone' => ['请填写有效的联系电话。']]);
        }

        return DB::transaction(function () use ($user, $data, $hash, $applicantType, $organizationName, $organizationCode, $contactName, $contactPhone): TalentPublisherApplication {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            if ($locked->status !== 'active') {
                throw ValidationException::withMessages(['user' => ['当前账号状态不可提交申请。']]);
            }
            if ($locked->can_publish_talent_tasks) {
                throw ValidationException::withMessages(['user' => ['当前账号已开通达人任务发布权限。']]);
            }
            $pending = TalentPublisherApplication::query()
                ->where('user_id', $locked->id)
                ->where('status', 'pending')
                ->lockForUpdate()
                ->first();
            if ($pending !== null) {
                return $pending;
            }

            return TalentPublisherApplication::query()->create([
                'user_id' => $locked->id,
                'status' => 'pending',
                'applicant_type' => $applicantType,
                'organization_name' => $organizationName,
                'organization_code' => $organizationCode,
                'contact_name' => $contactName !== '' ? $contactName : $locked->nickname,
                'contact_phone' => $contactPhone !== '' ? $contactPhone : null,
                'application_reason' => $data['reason'] ?? null,
                'idempotency_key_hash' => $hash,
            ]);
        });
    }

    public function review(AdminUser $admin, TalentPublisherApplication $application, bool $approved, ?string $note): TalentPublisherApplication
    {
        return DB::transaction(function () use ($admin, $application, $approved, $note): TalentPublisherApplication {
            $locked = TalentPublisherApplication::query()->lockForUpdate()->findOrFail($application->id);
            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages(['status' => ['该申请已处理，请勿重复审核。']]);
            }
            if (! $approved && blank($note)) {
                throw ValidationException::withMessages(['note' => ['驳回申请时必须填写原因。']]);
            }
            $user = User::query()->lockForUpdate()->findOrFail($locked->user_id);
            if ($approved) {
                $this->permissions->grantTalentPublishing($admin, $user, $locked->applicant_type, $locked->organization_name);
            }
            $locked->update([
                'status' => $approved ? 'approved' : 'rejected',
                'review_note' => $note,
                'reviewed_by_admin_id' => $admin->id,
                'reviewed_at' => now(),
            ]);

            return $locked->fresh(['user', 'reviewer']);
        });
    }

    /** @return array<string, mixed> */
    public function present(User $user): array
    {
        $application = TalentPublisherApplication::query()
            ->with('reviewer')
            ->where('user_id', $user->id)
            ->latest('id')
            ->first();

        return [
            'can_publish_talent_tasks' => $user->status === 'active' && $user->can_publish_talent_tasks,
            'deposit_exempt' => (bool) $user->talent_publish_deposit_exempt,
            'approved_at' => $user->talent_publisher_approved_at?->toIso8601String(),
            'publisher_type' => $user->talent_publisher_type,
            'publisher_type_label' => $user->talent_publisher_type === null
                ? null
                : (self::TYPE_LABELS[$user->talent_publisher_type] ?? $user->talent_publisher_type),
            'publisher_org_name' => $user->talent_publisher_org_name,
            'applicant_types' => collect(TalentPublisherApplication::TYPES)
                ->map(fn (string $type) => ['value' => $type, 'label' => self::TYPE_LABELS[$type]])
                ->values()
                ->all(),
            'application' => $application === null ? null : $this->presentApplication($application),
        ];
    }

    /** @return array<string, mixed> */
    public function presentApplication(TalentPublisherApplication $application): array
    {
        $application->loadMissing('user');

        return [
            'id' => $application->public_id,
            'status' => $application->status,
            'deposit_exempt' => (bool) ($application->user?->talent_publish_deposit_exempt ?? false),
            'applicant_type' => $application->applicant_type,
            'applicant_type_label' => self::TYPE_LABELS[$application->applicant_type] ?? $application->applicant_type,
            'organization_name' => $application->organization_name,
            'organization_code' => $this->maskOrganizationCode($application->organization_code),
            'contact_name' => $application->contact_name,
            'contact_phone' => $this->maskPhone($application->contact_phone),
            'application_reason' => $application->application_reason,
            'review_note' => $application->review_note,
            'reviewed_by' => $application->reviewer?->display_name,
            'reviewed_at' => $application->reviewed_at?->toIso8601String(),
            'submitted_at' => $application->created_at?->toIso8601String(),
        ];
    }

    private function maskOrganizationCode(?string $code): ?string
    {
        if ($code === null || $code === '') {
            return $code;
        }

        return mb_substr($code, 0, 4).str_repeat('*', max(0, mb_strlen($code) - 8)).mb_substr($code, -4);
    }

    private function maskPhone(?string $phone): ?string
    {
        if ($phone === null || strlen($phone) < 7) {
            return $phone;
        }

        return substr($phone, 0, 3).'****'.substr($phone, -4);
    }

    private function fingerprint(string $value): string
    {
        return hash_hmac('sha256', $value, hash('sha256', (string) config('admin_auth.hash_secret')));
    }
}
