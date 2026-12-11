<?php

namespace App\Modules\Course\Services;

use App\Common\Support\RichTextSanitizer;
use App\Modules\Course\Models\Course;
use App\Modules\Course\Models\CourseCategory;
use App\Modules\Course\Models\CoursePackage;
use App\Modules\Course\Models\CoursePackageEnrollment;
use App\Modules\Course\Models\CoursePackageItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CoursePackageAdminService
{
    public function __construct(
        private readonly CoursePackageCatalogService $catalog,
        private readonly CourseAccessService $access,
        private readonly RichTextSanitizer $richText,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function list(array $filters): array
    {
        $page = (int) ($filters['page'] ?? 1);
        $size = (int) ($filters['page_size'] ?? 10);

        $buildQuery = function (bool $applyStatus) use ($filters): Builder {
            $query = CoursePackage::query()->with('category')->latest('id');
            if ($applyStatus && ! empty($filters['status'])) {
                $query->where('status', $filters['status']);
            }
            if (! empty($filters['access_type'])) {
                $query->where('access_type', $filters['access_type']);
            }
            if (! empty($filters['keyword'])) {
                $keyword = $filters['keyword'];
                $query->where(function ($q) use ($keyword): void {
                    $q->where('title', 'like', "%{$keyword}%")
                        ->orWhere('subtitle', 'like', "%{$keyword}%");
                });
            }

            return $query;
        };

        $statusCounts = (clone $buildQuery(false))
            ->reorder()
            ->selectRaw('status, COUNT(*) AS aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->map(fn ($value): int => (int) $value);
        $tabCounts = [
            'all' => (int) $statusCounts->sum(),
            'draft' => (int) ($statusCounts->get('draft') ?? 0),
            'published' => (int) ($statusCounts->get('published') ?? 0),
            'suspended' => (int) ($statusCounts->get('suspended') ?? 0),
        ];

        $query = $buildQuery(true);
        $total = (clone $query)->count();
        $items = $query->forPage($page, $size)->get();

        return [
            'items' => $items->map(fn (CoursePackage $package) => $this->presentAdmin($package))->values(),
            'summary' => ['total' => $tabCounts['all'], 'tab_counts' => $tabCounts],
            'pagination' => ['page' => $page, 'page_size' => $size, 'total' => $total],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function show(CoursePackage $package): array
    {
        $package->load('category');

        return $this->presentAdmin($package, true);
    }

    /**
     * 后台课程包报名学员列表。
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function enrollments(CoursePackage $package, array $filters): array
    {
        $page = (int) ($filters['page'] ?? 1);
        $size = (int) ($filters['page_size'] ?? 10);

        $base = CoursePackageEnrollment::query()
            ->withoutGlobalScope('campus_context')
            ->where('package_id', $package->id);

        $statusCounts = (clone $base)
            ->reorder()
            ->selectRaw('status, COUNT(*) AS aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->map(fn ($value): int => (int) $value);
        $tabCounts = [
            'all' => (int) $statusCounts->sum(),
            'active' => (int) ($statusCounts->get(CoursePackageEnrollment::STATUS_ACTIVE) ?? 0),
            'pending_payment' => (int) ($statusCounts->get(CoursePackageEnrollment::STATUS_PENDING_PAYMENT) ?? 0),
            'cancelled' => (int) ($statusCounts->get(CoursePackageEnrollment::STATUS_CANCELLED) ?? 0),
        ];

        $query = (clone $base)->with('user')->latest('id');
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['keyword'])) {
            $keyword = $filters['keyword'];
            $query->whereHas('user', function ($q) use ($keyword): void {
                $q->where('nickname', 'like', "%{$keyword}%")
                    ->orWhere('phone', 'like', "%{$keyword}%");
            });
        }

        $total = (clone $query)->count();
        $items = $query->forPage($page, $size)->get();

        return [
            'items' => $items->map(fn (CoursePackageEnrollment $enrollment) => [
                'id' => $enrollment->public_id,
                'status' => $enrollment->status,
                'source' => $enrollment->source,
                'price_cents' => $enrollment->price_cents,
                'paid_amount_cents' => $enrollment->paid_amount_cents,
                'payment_method' => $enrollment->payment_method,
                'paid_at' => $enrollment->paid_at?->toIso8601String(),
                'created_at' => $enrollment->created_at?->toIso8601String(),
                'user' => $enrollment->user ? [
                    'id' => $enrollment->user->public_id,
                    'nickname' => $enrollment->user->nickname,
                    'phone' => $enrollment->user->phone,
                ] : null,
            ])->values(),
            'summary' => ['total' => $tabCounts['all'], 'tab_counts' => $tabCounts],
            'pagination' => ['page' => $page, 'page_size' => $size, 'total' => $total],
        ];
    }

    /**
     * 后台建包时校验可见范围：无校区上下文却选“仅本校”会导致全校区不可见。
     */
    private function assertCampusVisibility(string $scope, ?int $campusId): void
    {
        if ($scope === CoursePackage::VISIBLE_CAMPUS && $campusId === null) {
            throw ValidationException::withMessages([
                'visible_scope' => ['当前账号未绑定校区，仅本校可见会使所有校区都无法访问，请选择“允许跨校区”。'],
            ]);
        }
    }

    private function currentCampusId(): ?int
    {
        if (! app()->bound('request')) {
            return null;
        }
        $campusId = request()->attributes->get('campus_database_id');

        return is_int($campusId) ? $campusId : null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function store(array $data): CoursePackage
    {
        $courseIds = $this->resolveCourseIds($data['course_ids'] ?? []);
        $access = $this->access->normalizeForSave(
            $data['access_type'],
            $data['sale_type'] ?? CoursePackage::SALE_FREE,
            (int) ($data['price_cents'] ?? 0),
            (int) ($data['original_price_cents'] ?? 0),
            (int) ($data['points_price'] ?? 0),
            $data['access_rules'] ?? [],
        );

        $visibleScope = $this->visibleScope($data['visible_scope'] ?? null);
        $this->assertCampusVisibility($visibleScope, $this->currentCampusId());

        return DB::transaction(function () use ($data, $courseIds, $access, $visibleScope): CoursePackage {
            $package = CoursePackage::query()->create(array_merge($access, [
                'category_id' => $this->resolveCategoryId($data['category_id'] ?? null),
                'title' => (string) $data['title'],
                'subtitle' => $this->text($data['subtitle'] ?? null, 200),
                'cover' => $this->text($data['cover'] ?? null, 500),
                'intro' => $this->sanitizeIntro($data['intro'] ?? null),
                'visible_scope' => $visibleScope,
                'status' => CoursePackage::STATUS_DRAFT,
            ]));
            $this->syncCourses($package, $courseIds);

            return $package->fresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(CoursePackage $package, array $data): CoursePackage
    {
        $attributes = [];
        if (array_key_exists('title', $data)) {
            $attributes['title'] = (string) $data['title'];
        }
        if (array_key_exists('subtitle', $data)) {
            $attributes['subtitle'] = $this->text($data['subtitle'], 200);
        }
        if (array_key_exists('cover', $data)) {
            $attributes['cover'] = $this->text($data['cover'], 500);
        }
        if (array_key_exists('intro', $data)) {
            $attributes['intro'] = $this->sanitizeIntro($data['intro']);
        }
        if (array_key_exists('category_id', $data)) {
            $attributes['category_id'] = $this->resolveCategoryId($data['category_id']);
        }
        if (array_key_exists('visible_scope', $data)) {
            $attributes['visible_scope'] = $this->visibleScope($data['visible_scope']);
            $this->assertCampusVisibility($attributes['visible_scope'], $package->campus_id ?? $this->currentCampusId());
        }
        if (array_key_exists('access_type', $data)) {
            $attributes = array_merge($attributes, $this->access->normalizeForSave(
                $data['access_type'],
                $data['sale_type'] ?? $package->sale_type,
                (int) ($data['price_cents'] ?? $package->price_cents),
                (int) ($data['original_price_cents'] ?? $package->original_price_cents),
                (int) ($data['points_price'] ?? $package->points_price),
                $data['access_rules'] ?? $package->access_rules,
            ));
        }

        $courseIds = array_key_exists('course_ids', $data) ? $this->resolveCourseIds($data['course_ids']) : null;

        DB::transaction(function () use ($package, $attributes, $courseIds): void {
            if ($attributes !== []) {
                $package->forceFill($attributes)->save();
            }
            if ($courseIds !== null) {
                $this->syncCourses($package, $courseIds);
            }
        });

        return $package->fresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateAccess(CoursePackage $package, array $data): CoursePackage
    {
        $normalized = $this->access->normalizeForSave(
            $data['access_type'],
            $data['sale_type'] ?? $package->sale_type,
            (int) ($data['price_cents'] ?? $package->price_cents),
            (int) ($data['original_price_cents'] ?? $package->original_price_cents),
            (int) ($data['points_price'] ?? $package->points_price),
            $data['access_rules'] ?? $package->access_rules,
        );

        $package->forceFill($normalized)->save();

        return $package->fresh();
    }

    public function changeStatus(CoursePackage $package, string $status): CoursePackage
    {
        $allowed = [
            CoursePackage::STATUS_DRAFT => [CoursePackage::STATUS_PUBLISHED],
            CoursePackage::STATUS_PUBLISHED => [CoursePackage::STATUS_SUSPENDED],
            CoursePackage::STATUS_SUSPENDED => [CoursePackage::STATUS_PUBLISHED],
        ];
        if (! in_array($status, $allowed[$package->status] ?? [], true)) {
            throw ValidationException::withMessages(['status' => ['当前状态不支持该操作。']]);
        }

        $attributes = ['status' => $status];
        if ($status === CoursePackage::STATUS_PUBLISHED && $package->published_at === null) {
            $attributes['published_at'] = now();
        }
        $package->forceFill($attributes)->save();

        return $package->fresh();
    }

    /**
     * @return array<string, mixed>
     */
    public function presentAdmin(CoursePackage $package, bool $detail = false): array
    {
        $payload = array_merge($this->catalog->presentCard($package), [
            'status' => $package->status,
            'intro' => $package->intro,
            'created_at' => $package->created_at?->toIso8601String(),
            'updated_at' => $package->updated_at?->toIso8601String(),
        ]);

        if ($detail) {
            $payload['courses'] = $this->catalog->packageCourses($package)
                ->map(fn (Course $course) => [
                    'id' => $course->public_id,
                    'title' => $course->title,
                    'cover' => $course->cover,
                    'status' => $course->status,
                    'sale_type' => $course->sale_type,
                    'access_label' => $this->access->typeLabel($course->access_type),
                    'lesson_count' => $course->lesson_count,
                ])->values();
        }

        return $payload;
    }

    /**
     * @param  array<int, mixed>  $publicIds
     * @return array<int, int>
     */
    private function resolveCourseIds(array $publicIds): array
    {
        $publicIds = array_values(array_unique(array_filter(
            array_map(fn ($id) => is_string($id) ? $id : '', $publicIds),
            fn (string $id): bool => $id !== '',
        )));

        if ($publicIds === []) {
            throw ValidationException::withMessages(['course_ids' => ['请至少选择一门课程。']]);
        }

        $courses = Course::query()
            ->withoutGlobalScope('campus_context')
            ->whereIn('public_id', $publicIds)
            ->get()
            ->keyBy('public_id');

        $ids = [];
        foreach ($publicIds as $publicId) {
            $course = $courses->get($publicId);
            if ($course === null) {
                throw ValidationException::withMessages(['course_ids' => ['课程包中包含不存在的课程。']]);
            }
            if ($course->status !== Course::STATUS_PUBLISHED) {
                throw ValidationException::withMessages(['course_ids' => ['课程包只能包含已发布的课程：'.$course->title]]);
            }
            $ids[] = $course->id;
        }

        return $ids;
    }

    /**
     * @param  array<int, int>  $courseIds
     */
    private function syncCourses(CoursePackage $package, array $courseIds): void
    {
        CoursePackageItem::query()->where('package_id', $package->id)->delete();
        foreach ($courseIds as $index => $courseId) {
            CoursePackageItem::query()->create([
                'package_id' => $package->id,
                'course_id' => $courseId,
                'sort_order' => ($index + 1) * 10,
            ]);
        }
        $package->forceFill(['course_count' => count($courseIds)])->save();
    }

    private function resolveCategoryId(mixed $publicId): ?int
    {
        if (! is_string($publicId) || $publicId === '') {
            return null;
        }

        $category = CourseCategory::query()->where('public_id', $publicId)->first();
        if ($category === null) {
            throw ValidationException::withMessages(['category_id' => ['课程分类不存在。']]);
        }

        return $category->id;
    }

    private function visibleScope(mixed $scope): string
    {
        return $scope === CoursePackage::VISIBLE_ALL ? CoursePackage::VISIBLE_ALL : CoursePackage::VISIBLE_CAMPUS;
    }

    private function text(mixed $value, int $limit): ?string
    {
        $value = trim((string) ($value ?? ''));

        return $value === '' ? null : mb_substr($value, 0, $limit);
    }

    private function sanitizeIntro(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $clean = $this->richText->sanitize((string) $value);

        return $clean === '' ? null : $clean;
    }
}
