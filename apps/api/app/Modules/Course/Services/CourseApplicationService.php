<?php

namespace App\Modules\Course\Services;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Course\Models\CourseRoleApplication;
use App\Modules\Course\Models\CourseTutorProfile;
use Illuminate\Validation\ValidationException;

class CourseApplicationService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function apply(User $user, string $role, array $data): CourseRoleApplication
    {
        if (! in_array($role, [CourseRoleApplication::ROLE_TUTOR, CourseRoleApplication::ROLE_CLASS_TEACHER], true)) {
            throw ValidationException::withMessages(['role' => ['认证身份无效。']]);
        }
        if ($user->real_name_status !== 'verified') {
            throw ValidationException::withMessages(['real_name' => ['请先完成实名认证后再申请。']]);
        }
        if ($user->campus_id === null) {
            throw ValidationException::withMessages(['campus' => ['请先绑定学校后再申请。']]);
        }

        $pending = CourseRoleApplication::query()
            ->where('user_id', $user->id)
            ->where('role', $role)
            ->where('status', CourseRoleApplication::STATUS_PENDING)
            ->exists();
        if ($pending) {
            throw ValidationException::withMessages(['application' => ['你已有该身份的申请正在审核中。']]);
        }

        $approved = CourseRoleApplication::query()
            ->where('user_id', $user->id)
            ->where('role', $role)
            ->where('status', CourseRoleApplication::STATUS_APPROVED)
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->exists();
        if ($approved) {
            throw ValidationException::withMessages(['application' => ['你已拥有该身份，无需重复申请。']]);
        }

        return CourseRoleApplication::query()->create([
            'user_id' => $user->id,
            'role' => $role,
            'campus_id' => (int) $user->campus_id,
            'real_name' => (string) $data['real_name'],
            'identity_type' => (string) $data['identity_type'],
            'materials' => $data['materials'] ?? [],
            'intro' => $data['intro'] ?? null,
            'status' => CourseRoleApplication::STATUS_PENDING,
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function mine(User $user): array
    {
        return CourseRoleApplication::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->get()
            ->map(fn (CourseRoleApplication $application) => $this->present($application))
            ->values()
            ->all();
    }

    public function review(AdminUser $admin, CourseRoleApplication $application, string $decision, ?string $remark = null): CourseRoleApplication
    {
        if ($application->status !== CourseRoleApplication::STATUS_PENDING) {
            throw ValidationException::withMessages(['application' => ['该申请已处理。']]);
        }
        if (! in_array($decision, ['approve', 'reject'], true)) {
            throw ValidationException::withMessages(['decision' => ['审核结论无效。']]);
        }

        if ($decision === 'approve') {
            $application->forceFill([
                'status' => CourseRoleApplication::STATUS_APPROVED,
                'reviewer_id' => $admin->id,
                'review_remark' => $remark,
                'expires_at' => now()->addYear(),
            ])->save();

            if ($application->role === CourseRoleApplication::ROLE_TUTOR) {
                CourseTutorProfile::query()->updateOrCreate(
                    ['user_id' => $application->user_id],
                    [
                        'campus_id' => $application->campus_id,
                        'bio' => $application->intro,
                        'status' => 'active',
                    ],
                );
            }
        } else {
            if ($remark === null || trim($remark) === '') {
                throw ValidationException::withMessages(['remark' => ['驳回时必须填写原因。']]);
            }
            $application->forceFill([
                'status' => CourseRoleApplication::STATUS_REJECTED,
                'reviewer_id' => $admin->id,
                'review_remark' => $remark,
            ])->save();
        }

        return $application->fresh();
    }

    /**
     * @return array<string, mixed>
     */
    public function present(CourseRoleApplication $application): array
    {
        return [
            'id' => $application->public_id,
            'role' => $application->role,
            'real_name' => $application->real_name,
            'identity_type' => $application->identity_type,
            'materials' => $application->materials ?? [],
            'intro' => $application->intro,
            'status' => $application->status,
            'review_remark' => $application->review_remark,
            'expires_at' => $application->expires_at?->toIso8601String(),
            'created_at' => $application->created_at?->toIso8601String(),
        ];
    }
}
