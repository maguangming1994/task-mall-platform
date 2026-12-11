<?php

namespace App\Modules\Course\Services;

use App\Models\User;
use App\Modules\Course\Models\Course;
use App\Modules\Course\Models\CourseRoleApplication;
use App\Modules\Course\Models\CourseTutorProfile;
use Illuminate\Validation\ValidationException;

class CourseAccessService
{
    public const RULE_REAL_NAME = 'real_name_verified';

    public const RULE_TUTOR = 'tutor';

    public const RULE_CLASS_TEACHER = 'class_teacher';

    private const TYPE_LABELS = [
        Course::ACCESS_FREE => '免费课程',
        Course::ACCESS_PAID => '收费课程',
        Course::ACCESS_PERMISSION => '权限课程',
    ];

    private const RULE_LABELS = [
        self::RULE_REAL_NAME => '已完成实名认证',
        self::RULE_TUTOR => '已通过导师认证',
        self::RULE_CLASS_TEACHER => '已通过班主任认证',
    ];

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public function typeOptions(): array
    {
        return collect(self::TYPE_LABELS)
            ->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])
            ->values()
            ->all();
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public function ruleOptions(): array
    {
        return collect(self::RULE_LABELS)
            ->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])
            ->values()
            ->all();
    }

    public function typeLabel(?string $accessType): string
    {
        return self::TYPE_LABELS[$accessType] ?? self::TYPE_LABELS[Course::ACCESS_FREE];
    }

    /**
     * 统一校准课程类型、售卖方式与价格，保证三者语义一致。
     *
     * @return array{access_type: string, sale_type: string, price_cents: int, original_price_cents: int, points_price: int, access_rules: array<int, string>}
     */
    public function normalizeForSave(
        mixed $accessType,
        mixed $saleType,
        int $priceCents,
        int $originalPriceCents,
        int $pointsPrice,
        mixed $rules,
    ): array {
        $type = in_array($accessType, array_keys(self::TYPE_LABELS), true)
            ? $accessType
            : Course::ACCESS_FREE;

        if ($type === Course::ACCESS_PAID) {
            $sale = in_array($saleType, [Course::SALE_POINTS, Course::SALE_CASH], true)
                ? $saleType
                : Course::SALE_CASH;

            if ($sale === Course::SALE_CASH && $priceCents <= 0) {
                throw ValidationException::withMessages(['price_cents' => ['请填写收费课程的现金价格。']]);
            }
            if ($sale === Course::SALE_POINTS && $pointsPrice <= 0) {
                throw ValidationException::withMessages(['points_price' => ['请填写收费课程的积分价格。']]);
            }

            return [
                'access_type' => Course::ACCESS_PAID,
                'sale_type' => $sale,
                'price_cents' => $sale === Course::SALE_CASH ? $priceCents : 0,
                'original_price_cents' => $sale === Course::SALE_CASH ? $originalPriceCents : 0,
                'points_price' => $sale === Course::SALE_POINTS ? $pointsPrice : 0,
                'access_rules' => [],
            ];
        }

        if ($type === Course::ACCESS_PERMISSION) {
            $normalized = $this->normalizeRules($rules);
            if ($normalized === []) {
                throw ValidationException::withMessages(['access_rules' => ['请至少选择一项权限课程的准入条件。']]);
            }

            return [
                'access_type' => Course::ACCESS_PERMISSION,
                'sale_type' => Course::SALE_FREE,
                'price_cents' => 0,
                'original_price_cents' => 0,
                'points_price' => 0,
                'access_rules' => $normalized,
            ];
        }

        return [
            'access_type' => Course::ACCESS_FREE,
            'sale_type' => Course::SALE_FREE,
            'price_cents' => 0,
            'original_price_cents' => 0,
            'points_price' => 0,
            'access_rules' => [],
        ];
    }

    /**
     * @return array<int, string>
     */
    public function normalizeRules(mixed $rules): array
    {
        if (! is_array($rules)) {
            return [];
        }

        return array_values(array_unique(array_filter(
            array_map(fn ($rule) => is_string($rule) ? $rule : '', $rules),
            fn (string $rule): bool => array_key_exists($rule, self::RULE_LABELS),
        )));
    }

    /**
     * @return array<int, string>
     */
    public function ruleLabels(Course $course): array
    {
        return $this->ruleLabelsFor($course->access_rules);
    }

    /**
     * 课程包与课程共用同一套准入规则，这里按原始字段判定。
     *
     * @return array<int, string>
     */
    public function ruleLabelsFor(mixed $rules): array
    {
        return array_values(array_map(
            fn (string $rule): string => self::RULE_LABELS[$rule],
            $this->normalizeRules($rules),
        ));
    }

    /**
     * 判断用户是否满足课程准入条件；免费与收费课程不做身份限制。
     */
    public function allows(?User $user, Course $course): bool
    {
        return $this->allowsAccess($user, $course->access_type, $course->access_rules);
    }

    public function allowsAccess(?User $user, ?string $accessType, mixed $rules): bool
    {
        if ($accessType !== Course::ACCESS_PERMISSION) {
            return true;
        }

        if ($user === null) {
            return false;
        }

        foreach ($this->normalizeRules($rules) as $rule) {
            if ($this->satisfies($user, $rule)) {
                return true;
            }
        }

        return false;
    }

    public function hint(?User $user, Course $course, ?bool $granted = null): string
    {
        return $this->hintAccess($user, $course->access_type, $course->access_rules, $granted);
    }

    public function hintAccess(?User $user, ?string $accessType, mixed $rules, ?bool $granted = null): string
    {
        if ($accessType !== Course::ACCESS_PERMISSION) {
            return '';
        }

        if ($this->normalizeRules($rules) === []) {
            return '该权限课程暂未配置开放范围。';
        }

        $conditions = implode('、', $this->ruleLabelsFor($rules));

        if ($user === null) {
            return '权限课程，报名需满足：'.$conditions;
        }

        return ($granted ?? $this->allowsAccess($user, $accessType, $rules))
            ? '已满足报名条件：'.$conditions
            : '你暂不满足报名条件：'.$conditions;
    }

    private function satisfies(User $user, string $rule): bool
    {
        return match ($rule) {
            self::RULE_REAL_NAME => $user->identityVerification()
                ->where('status', 'verified')
                ->exists(),
            self::RULE_TUTOR => CourseTutorProfile::query()
                ->where('user_id', $user->id)
                ->where('status', 'active')
                ->exists(),
            self::RULE_CLASS_TEACHER => CourseRoleApplication::query()
                ->where('user_id', $user->id)
                ->where('role', CourseRoleApplication::ROLE_CLASS_TEACHER)
                ->where('status', CourseRoleApplication::STATUS_APPROVED)
                ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->exists(),
            default => false,
        };
    }
}
