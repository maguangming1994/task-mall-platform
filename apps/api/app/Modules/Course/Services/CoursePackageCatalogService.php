<?php

namespace App\Modules\Course\Services;

use App\Models\User;
use App\Modules\Course\Models\Course;
use App\Modules\Course\Models\CourseCategory;
use App\Modules\Course\Models\CoursePackage;
use App\Modules\Course\Models\CoursePackageEnrollment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class CoursePackageCatalogService
{
    public function __construct(
        private readonly CourseAccessService $access,
        private readonly CourseCatalogService $courses,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function paginate(array $filters, ?int $campusId, ?User $viewer = null): array
    {
        $page = (int) ($filters['page'] ?? 1);
        $size = (int) ($filters['page_size'] ?? 20);

        $query = $this->visibleQuery($campusId);

        if (! empty($filters['access_type'])) {
            $query->where('access_type', $filters['access_type']);
        }
        if (! empty($filters['sale_type'])) {
            $query->where('sale_type', $filters['sale_type']);
        }
        if (! empty($filters['category_id'])) {
            $query->whereHas('category', fn (Builder $q) => $q->where('public_id', $filters['category_id']));
        }
        if (! empty($filters['keyword'])) {
            $keyword = $filters['keyword'];
            $query->where(function (Builder $q) use ($keyword): void {
                $q->where('title', 'like', "%{$keyword}%")->orWhere('subtitle', 'like', "%{$keyword}%");
            });
        }

        match ($filters['sort'] ?? 'latest') {
            'hot' => $query->orderByDesc('student_count')->orderByDesc('id'),
            'price_asc' => $query->orderBy('price_cents')->orderByDesc('id'),
            default => $query->orderByDesc('published_at')->orderByDesc('id'),
        };

        $total = (clone $query)->count();
        $items = $query->forPage($page, $size)->with('category')->get();

        return [
            'items' => $items->map(fn (CoursePackage $package) => $this->presentCard($package, $viewer))->values(),
            'pagination' => ['page' => $page, 'page_size' => $size, 'total' => $total],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function findVisible(string $publicId, ?int $campusId, ?int $userId): array
    {
        $package = $this->visiblePackage($publicId, $campusId);
        $package->load('category');
        $courses = $this->packageCourses($package);
        $viewer = $userId === null ? null : User::query()->find($userId);

        $enrollment = $userId === null
            ? null
            : CoursePackageEnrollment::query()
                ->where('package_id', $package->id)
                ->where('user_id', $userId)
                ->where('status', CoursePackageEnrollment::STATUS_ACTIVE)
                ->latest('id')
                ->first();

        $pending = $enrollment === null && $userId !== null
            ? CoursePackageEnrollment::query()
                ->where('package_id', $package->id)
                ->where('user_id', $userId)
                ->where('status', CoursePackageEnrollment::STATUS_PENDING_PAYMENT)
                ->latest('id')
                ->first()
            : null;

        $membership = $enrollment ?? $pending;

        return [
            'package' => $this->presentDetail($package, $courses, $enrollment, $viewer),
            'enrollment' => $membership === null ? null : [
                'id' => $membership->public_id,
                'status' => $membership->status,
            ],
        ];
    }

    /**
     * 课程目录：分类 → 课程包 / 课程 → 章节，用于小程序「课程目录」页。
     *
     * @return array<string, mixed>
     */
    public function catalog(?int $campusId, ?User $viewer = null, ?string $categoryId = null): array
    {
        $packages = $this->visibleQuery($campusId)
            ->when($categoryId !== null && $categoryId !== '', fn (Builder $q) => $q->whereHas(
                'category',
                fn (Builder $category) => $category->where('public_id', $categoryId),
            ))
            ->with('category')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $courses = $this->courses->visibleQuery($campusId)
            ->when($categoryId !== null && $categoryId !== '', fn (Builder $q) => $q->whereHas(
                'category',
                fn (Builder $category) => $category->where('public_id', $categoryId),
            ))
            ->with(['category', 'tutor', 'chapters.lessons'])
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        $categories = CourseCategory::query()
            ->where('status', 'active')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $groups = [];
        foreach ($categories as $category) {
            $groupPackages = $packages->where('category_id', $category->id)->values();
            $groupCourses = $courses->where('category_id', $category->id)->values();
            if ($groupPackages->isEmpty() && $groupCourses->isEmpty()) {
                continue;
            }
            $groups[] = $this->catalogGroup($category->public_id, $category->name, $groupPackages, $groupCourses, $viewer);
        }

        $uncategorizedPackages = $packages->whereNull('category_id')->values();
        $uncategorizedCourses = $courses->whereNull('category_id')->values();
        if ($uncategorizedPackages->isNotEmpty() || $uncategorizedCourses->isNotEmpty()) {
            $groups[] = $this->catalogGroup(null, '未分类', $uncategorizedPackages, $uncategorizedCourses, $viewer);
        }

        return [
            'categories' => $categories->map(fn (CourseCategory $category) => [
                'id' => $category->public_id,
                'name' => $category->name,
                'package_count' => $packages->where('category_id', $category->id)->count(),
                'course_count' => $courses->where('category_id', $category->id)->count(),
            ])->values(),
            'groups' => $groups,
        ];
    }

    public function visiblePackage(string $publicId, ?int $campusId): CoursePackage
    {
        $package = $this->visibleQuery($campusId)->where('public_id', $publicId)->first();
        abort_if($package === null, 404, '课程包不存在或不可见。');

        return $package;
    }

    /**
     * @return Collection<int, Course>
     */
    public function packageCourses(CoursePackage $package): Collection
    {
        return $package->courses()
            ->withoutGlobalScope('campus_context')
            ->with(['category', 'tutor', 'chapters.lessons'])
            ->get();
    }

    /**
     * @return array<string, mixed>
     */
    public function presentCard(CoursePackage $package, ?User $viewer = null): array
    {
        $granted = $this->access->allowsAccess($viewer, $package->access_type, $package->access_rules);

        return [
            'id' => $package->public_id,
            'title' => $package->title,
            'subtitle' => $package->subtitle,
            'cover' => $package->cover,
            'access_type' => $package->access_type,
            'access_label' => $this->access->typeLabel($package->access_type),
            'access_rules' => $this->access->normalizeRules($package->access_rules),
            'access_rule_labels' => $this->access->ruleLabelsFor($package->access_rules),
            'access_granted' => $granted,
            'access_hint' => $this->access->hintAccess($viewer, $package->access_type, $package->access_rules, $granted),
            'sale_type' => $package->sale_type,
            'price_cents' => $package->price_cents,
            'original_price_cents' => $package->original_price_cents,
            'points_price' => $package->points_price,
            'visible_scope' => $package->visible_scope,
            'course_count' => $package->course_count,
            'student_count' => $package->student_count,
            'category' => $package->category ? [
                'id' => $package->category->public_id,
                'name' => $package->category->name,
            ] : null,
            'published_at' => $package->published_at?->toIso8601String(),
        ];
    }

    /**
     * @param  Collection<int, Course>  $courses
     * @return array<string, mixed>
     */
    public function presentDetail(
        CoursePackage $package,
        Collection $courses,
        ?CoursePackageEnrollment $enrollment = null,
        ?User $viewer = null,
    ): array {
        return array_merge($this->presentCard($package, $viewer), [
            'intro' => $package->intro,
            'is_enrolled' => $enrollment !== null,
            'courses' => $courses->map(fn (Course $course) => array_merge(
                $this->courses->presentCard($course, $viewer),
                [
                    'chapters' => $course->chapters->map(fn ($chapter) => [
                        'id' => $chapter->id,
                        'title' => $chapter->title,
                        'lesson_count' => $chapter->lessons->count(),
                    ])->values(),
                ],
            ))->values(),
        ]);
    }

    /**
     * @param  Collection<int, CoursePackage>  $packages
     * @param  Collection<int, Course>  $courses
     * @return array<string, mixed>
     */
    private function catalogGroup(
        ?string $categoryId,
        string $categoryName,
        Collection $packages,
        Collection $courses,
        ?User $viewer,
    ): array {
        return [
            'category' => ['id' => $categoryId, 'name' => $categoryName],
            'packages' => $packages->map(fn (CoursePackage $package) => $this->presentCard($package, $viewer))->values(),
            'courses' => $courses->map(fn (Course $course) => array_merge(
                $this->courses->presentCard($course, $viewer),
                [
                    'chapters' => $course->chapters->map(fn ($chapter) => [
                        'id' => $chapter->id,
                        'title' => $chapter->title,
                        'lesson_count' => $chapter->lessons->count(),
                    ])->values(),
                ],
            ))->values(),
        ];
    }

    private function visibleQuery(?int $campusId): Builder
    {
        $query = CoursePackage::query()
            ->withoutGlobalScope('campus_context')
            ->where('status', CoursePackage::STATUS_PUBLISHED);

        if ($campusId === null) {
            return $query->where('visible_scope', CoursePackage::VISIBLE_ALL);
        }

        return $query->where(function (Builder $q) use ($campusId): void {
            $q->where('campus_id', $campusId)->orWhere('visible_scope', CoursePackage::VISIBLE_ALL);
        });
    }
}
