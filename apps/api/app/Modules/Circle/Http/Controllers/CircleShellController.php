<?php

namespace App\Modules\Circle\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Circle\Models\Circle;
use App\Modules\Circle\Models\CircleAnnouncement;
use App\Modules\Circle\Models\CircleCheckin;
use App\Modules\Circle\Models\CircleMember;
use App\Modules\Circle\Services\CircleCourseService;
use App\Modules\Circle\Services\CircleDecorationService;
use App\Modules\Community\Models\CommunityPost;
use App\Modules\Community\Models\CommunityPostLike;
use App\Modules\Course\Models\Course;
use App\Modules\Course\Models\CourseEnrollment;
use App\Modules\Course\Models\CourseLessonProgress;
use App\Modules\Material\Models\Material;
use App\Modules\Material\Models\MaterialFetch;
use App\Modules\Notification\Models\Notification;
use App\Modules\Task\Models\Task;
use App\Modules\Task\Models\TaskClaim;
use App\Modules\Task\Services\TaskClaimService;
use App\Modules\Upload\Models\UploadedFile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * 圈子壳（pages-circle）专用接口：圈首页 / 动态 / 任务 / 课程 / 圈主台。
 * 与校区壳的接口分开，避免校区上下文与圈子上下文互相污染。
 */
class CircleShellController extends Controller
{
    public function __construct(private readonly CircleDecorationService $decorations) {}

    /**
     * 圈子 DIY 装修内容：只返回已启用的页面，未配置页面由前端使用默认布局。
     */
    public function decoration(Request $request, Circle $circle): JsonResponse
    {
        $this->assertAccessible($request, $circle);
        $this->requireMember($request, $circle);

        return ApiResponse::success([
            'circle_id' => $circle->public_id,
            'pages' => $this->decorations->enabledPages($circle),
        ]);
    }

    private function learningStats(Circle $circle, User $user): array
    {
        $claims = TaskClaim::query()->where('user_id', $user->id)->whereNull('cancelled_at')
            ->whereIn('task_id', Task::query()->withoutGlobalScope('campus_context')
                ->where('circle_id', $circle->id)->select('id'));
        $total = (clone $claims)->count();
        $enrollments = CourseEnrollment::query()->withoutGlobalScope('campus_context')
            ->where('user_id', $user->id)
            ->whereIn('course_id', $this->courseQuery($circle, null)->reorder()->select('id'))
            ->select('id');

        return [
            'checkin_days' => CircleCheckin::query()->where('circle_id', $circle->id)
                ->where('user_id', $user->id)->distinct()->count('checkin_date'),
            'study_seconds' => (int) CourseLessonProgress::query()->whereIn('enrollment_id', $enrollments)
                ->sum('position_seconds'),
            'completion_rate' => $total ? (int) round(100 * $claims->whereNotNull('approved_at')->count() / $total) : null,
        ];
    }

    public function home(Request $request, Circle $circle, TaskClaimService $claims): JsonResponse
    {
        $this->assertAccessible($request, $circle);
        $member = $this->member($request, $circle);
        if ($member === null) {
            return ApiResponse::success([
                'circle' => $this->brief($circle),
                'is_member' => false,
                'locked' => true,
                'my_role' => null,
            ]);
        }

        // 记录活跃时间，供后台成员列表展示
        $member->forceFill(['last_active_at' => now()])->saveQuietly();

        $recentPosts = $this->postQuery($circle, null)->limit(5)->get();
        $recentTasks = $this->publishedTasks($circle)
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->limit(3)
            ->get();

        return ApiResponse::success([
            'circle' => $this->brief($circle),
            'is_member' => true,
            'locked' => false,
            'my_role' => $member->role,
            'can_manage' => $member->isManager(),
            'announcement_unread' => $this->announcementUnread($circle, $member),
            'my_membership' => [
                'role' => $member->role,
                'joined_via' => $member->joined_via,
                'joined_at' => $member->joined_at?->toDateTimeString(),
                // 成员被禁言时在圈首页直接提示，避免发帖后才看到报错
                'muted_until' => $member->isMuted() ? $member->muted_until?->toDateTimeString() : null,
                'mute_reason' => $member->isMuted() ? $member->mute_reason : null,
            ],
            'member_preview' => $this->memberPreview($circle),
            'learning_stats' => $request->boolean('learning_stats')
                ? $this->learningStats($circle, $request->user()) : null,
            'stats' => [
                'member_count' => $circle->activeMembers()->count(),
                'post_count' => $this->postQuery($circle, null)->count(),
                'task_count' => $this->publishedTasks($circle)->count(),
                'course_count' => $this->courseQuery($circle, null)->count(),
            ],
            'recent_posts' => $this->presentPosts($recentPosts, $request),
            'recent_tasks' => $this->presentTasks($recentTasks, $request, $claims),
        ]);
    }

    public function posts(Request $request, Circle $circle): JsonResponse
    {
        $this->assertAccessible($request, $circle);
        $this->requireMember($request, $circle);

        $data = $request->validate([
            'keyword' => ['nullable', 'string', 'max:60'],
            'filter' => ['nullable', 'string', 'in:all,featured,question,experience,guide'],
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $page = (int) ($data['page'] ?? 1);
        $size = (int) ($data['page_size'] ?? 20);
        $query = $this->postQuery($circle, $data['keyword'] ?? null, $data['filter'] ?? null);
        $total = (clone $query)->count();
        $items = $query->forPage($page, $size)->get();

        return ApiResponse::success([
            'items' => $this->presentPosts($items, $request),
            'pagination' => ['page' => $page, 'page_size' => $size, 'total' => $total, 'has_more' => $page * $size < $total],
        ]);
    }

    private function publishedTasks(Circle $circle): Builder
    {
        return Task::query()->withoutGlobalScope('campus_context')
            ->where('status', 'published')
            ->where(fn ($query) => $query
                ->where('circle_id', $circle->id)
                ->orWhere(fn ($nested) => $nested->whereNull('circle_id')->where('is_platform_wide', true)));
    }

    public function tasks(Request $request, Circle $circle, TaskClaimService $claims): JsonResponse
    {
        $this->assertAccessible($request, $circle);
        $this->requireMember($request, $circle);

        $data = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $page = (int) ($data['page'] ?? 1);
        $size = (int) ($data['page_size'] ?? 20);

        $query = $this->publishedTasks($circle);
        $total = (clone $query)->count();
        $tasks = $query->orderByDesc('published_at')->orderByDesc('id')->forPage($page, $size)->get();

        return ApiResponse::success([
            'items' => $this->presentTasks($tasks, $request, $claims),
            'pagination' => ['page' => $page, 'page_size' => $size, 'total' => $total, 'has_more' => $page * $size < $total],
        ]);
    }

    public function courses(Request $request, Circle $circle, CircleCourseService $courses): JsonResponse
    {
        $this->assertAccessible($request, $circle);
        $this->requireMember($request, $circle);

        $data = $request->validate([
            'status' => ['nullable', Rule::in(['all', 'learning', 'completed'])],
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        return ApiResponse::success($courses->paginate($circle, $request->user(), $data));
    }

    public function course(Request $request, Circle $circle, string $course, CircleCourseService $courses): JsonResponse
    {
        $this->assertAccessible($request, $circle);
        $this->requireMember($request, $circle);

        return ApiResponse::success($courses->detail($circle, $request->user(), $course));
    }

    /**
     * 圈内资料：本圈投喂的资料 + 平台级共享资料，按圈内优先排序。
     */
    public function materials(Request $request, Circle $circle): JsonResponse
    {
        $this->assertAccessible($request, $circle);
        $this->requireMember($request, $circle);

        $data = $request->validate([
            'keyword' => ['nullable', 'string', 'max:60'],
            'category_id' => ['nullable', 'string', 'max:40'],
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $page = (int) ($data['page'] ?? 1);
        $size = (int) ($data['page_size'] ?? 20);

        $query = Material::query()
            // 圈内资料按圈子隔离，不叠加校区过滤（口令圈本身是跨校入口）。
            ->withoutGlobalScope('campus_context')
            ->where('status', 'approved')
            ->where(fn ($nested) => $nested
                ->where('circle_id', $circle->id)
                ->orWhereNull('circle_id'))
            ->when($data['keyword'] ?? null, fn ($nested, $keyword) => $nested
                ->where(fn ($text) => $text
                    ->where('title', 'like', '%'.$keyword.'%')
                    ->orWhere('description', 'like', '%'.$keyword.'%')))
            ->when($data['category_id'] ?? null, fn ($nested, $categoryId) => $nested
                ->whereHas('category', fn ($category) => $category->where('public_id', $categoryId)));
        $total = (clone $query)->count();
        $items = $query
            ->with('category')
            ->orderByRaw('CASE WHEN circle_id IS NULL THEN 1 ELSE 0 END')
            ->latest('id')
            ->forPage($page, $size)
            ->get();

        return ApiResponse::success([
            'items' => $items->map(fn (Material $material) => [
                'id' => $material->public_id,
                'title' => $material->title,
                'description' => $material->description,
                'category' => $material->category ? [
                    'id' => $material->category->public_id,
                    'name' => $material->category->name,
                ] : null,
                'netdisk_type' => $material->netdisk_type,
                'netdisk_label' => Material::NETDISK_TYPES[$material->netdisk_type] ?? '其他资源',
                'file_type' => $material->file_type,
                'uploader_name' => $material->uploader_name ?: '圈成员',
                'view_count' => (int) $material->view_count,
                'fetch_count' => (int) $material->fetch_count,
                'is_circle_material' => $material->circle_id === $circle->id,
                'created_at' => $material->created_at?->toDateTimeString(),
            ]),
            'pagination' => ['page' => $page, 'page_size' => $size, 'total' => $total, 'has_more' => $page * $size < $total],
        ]);
    }

    /**
     * 圈内资料详情：本圈资料 + 平台共享资料，附带分享人信息与获取状态。
     */
    public function material(Request $request, Circle $circle, string $material): JsonResponse
    {
        $this->assertAccessible($request, $circle);
        $this->requireMember($request, $circle);

        $item = Material::query()
            ->withoutGlobalScope('campus_context')
            ->where('public_id', $material)
            ->where('status', 'approved')
            ->where(fn ($nested) => $nested
                ->where('circle_id', $circle->id)
                ->orWhereNull('circle_id'))
            ->with(['category', 'uploader'])
            ->first();
        abort_if($item === null, 404, '资料不存在或尚未通过审核。');

        $item->increment('view_count');
        $user = $request->user();

        return ApiResponse::success([
            'material' => [
                'id' => $item->public_id,
                'title' => $item->title,
                'description' => $item->description,
                'category' => $item->category ? [
                    'id' => $item->category->public_id,
                    'name' => $item->category->name,
                ] : null,
                'netdisk_type' => $item->netdisk_type,
                'netdisk_label' => Material::NETDISK_TYPES[$item->netdisk_type] ?? '其他资源',
                'file_type' => $item->file_type,
                'uploader' => [
                    'id' => $item->uploader?->public_id,
                    'name' => $item->uploader_name ?: ($item->uploader?->nickname ?? '圈成员'),
                ],
                'view_count' => (int) $item->view_count,
                'fetch_count' => (int) $item->fetch_count,
                'created_at' => $item->created_at?->toDateTimeString(),
                'is_circle_material' => $item->circle_id === $circle->id,
            ],
            'already_fetched' => $user !== null && MaterialFetch::query()
                ->where('material_id', $item->id)
                ->where('user_id', $user->id)
                ->exists(),
        ]);
    }

    /**
     * 圈公告历史：仅圈成员可见，最新公告未读时返回 unread 标记。
     */
    public function announcements(Request $request, Circle $circle): JsonResponse
    {
        $this->assertAccessible($request, $circle);
        $member = $this->requireMember($request, $circle);
        $data = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $page = (int) ($data['page'] ?? 1);
        $size = (int) ($data['page_size'] ?? 20);

        $query = CircleAnnouncement::query()
            ->where('circle_id', $circle->id)
            ->with('publisher:id,public_id,nickname')
            ->orderByDesc('created_at')
            ->orderByDesc('id');
        $total = (clone $query)->count();
        $items = $query->forPage($page, $size)->get()->map(fn (CircleAnnouncement $item) => [
            'id' => (string) $item->id,
            'content' => $item->content,
            'publisher' => $item->publisher === null ? null : [
                'id' => $item->publisher->public_id,
                'nickname' => $item->publisher->nickname,
            ],
            'created_at' => $item->created_at?->toDateTimeString(),
        ])->values();

        // 兼容历史数据：有公告但还没有历史记录时，把当前公告作为唯一一条展示
        if ($total === 0 && $circle->announcement !== null) {
            $items = collect([[
                'id' => null,
                'content' => $circle->announcement,
                'publisher' => null,
                'created_at' => ($circle->announcement_updated_at ?? $circle->updated_at)?->toDateTimeString(),
            ]]);
            $total = 1;
        }

        return ApiResponse::success([
            'items' => $items,
            'pagination' => ['page' => $page, 'page_size' => $size, 'total' => $total, 'has_more' => $page * $size < $total],
            'unread' => $this->announcementUnread($circle, $member),
        ]);
    }

    /** 成员进入公告页后标记已读 */
    public function markAnnouncementsRead(Request $request, Circle $circle): JsonResponse
    {
        $this->assertAccessible($request, $circle);
        $member = $this->requireMember($request, $circle);
        $member->forceFill(['announcement_read_at' => now()])->saveQuietly();

        return ApiResponse::success([
            'unread' => false,
            'read_at' => $member->announcement_read_at?->toDateTimeString(),
        ]);
    }

    /** 我的圈内动态审核状态：待审核与未通过，方便作者及时处理 */
    public function myPosts(Request $request, Circle $circle): JsonResponse
    {
        $this->assertAccessible($request, $circle);
        $this->requireMember($request, $circle);

        $posts = $circle->posts()
            ->withoutGlobalScope('campus_context')
            ->where('community_posts.user_id', $request->user()->id)
            ->whereIn('community_posts.status', ['pending_review', 'rejected'])
            ->orderByDesc('community_posts.created_at')
            ->limit(20)
            ->get();

        return ApiResponse::success([
            'items' => $posts->map(fn (CommunityPost $post) => [
                'id' => $post->public_id,
                'title' => $post->title,
                'status' => $post->status,
                'review_note' => $post->review_note,
                'review_reason_code' => $post->review_reason_code,
                'created_at' => $post->created_at?->toDateTimeString(),
            ])->values(),
            'count' => $posts->count(),
        ]);
    }

    /** 本圈未读通知摘要：仅为当前圈子聚合，供圈子消息入口展示 */
    public function notificationSummary(Request $request, Circle $circle): JsonResponse
    {
        $this->assertAccessible($request, $circle);
        $this->requireMember($request, $circle);

        $base = Notification::query()
            ->where('user_id', $request->user()->id)
            ->where('data->circle_id', $circle->public_id)
            // 圈内动态的评论/回复复用社区场景，同样归入本圈消息聚合。
            ->where(fn ($query) => $query
                ->where('category', 'circle')
                ->orWhereIn('scene_code', ['community_post_commented', 'community_comment_replied']));

        return ApiResponse::success([
            'unread_count' => (clone $base)->whereNull('read_at')->count(),
            'latest' => (clone $base)->latest('id')->limit(5)->get()->map(fn (Notification $notification) => [
                'id' => $notification->public_id,
                'title' => $notification->title,
                'body' => $notification->body,
                'read_at' => $notification->read_at?->toDateTimeString(),
                'created_at' => $notification->created_at?->toDateTimeString(),
            ])->values(),
        ]);
    }

    /**
     * 圈主 / 管理员工作台：圈子概览与成员列表（支持关键词、角色筛选与分页）。
     */
    public function manage(Request $request, Circle $circle): JsonResponse
    {
        $this->assertAccessible($request, $circle);
        $member = $this->member($request, $circle);
        if ($member === null || ! $member->isManager()) {
            return ApiResponse::error('CIRCLE_MANAGER_ONLY', '仅圈主与圈管理员可以进入圈子工作台。', 403);
        }

        $data = $request->validate([
            'member_keyword' => ['nullable', 'string', 'max:30'],
            'recent_only' => ['sometimes', 'boolean'],
            'overview' => ['sometimes', 'boolean'],
            'member_role' => ['nullable', Rule::in([CircleMember::ROLE_OWNER, CircleMember::ROLE_ADMIN, CircleMember::ROLE_MEMBER])],
            'member_muted' => ['nullable', Rule::in(['0', '1'])],
            'member_page' => ['nullable', 'integer', 'min:1'],
            'member_page_size' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $memberPage = (int) ($data['member_page'] ?? 1);
        $memberSize = (int) ($data['member_page_size'] ?? 20);

        $since = now()->subDays(7);
        $overview = null;
        if ($request->boolean('overview')) {
            $active = $circle->activeMembers()->where('last_active_at', '>=', $since);
            $notices = CircleAnnouncement::query()->where('circle_id', $circle->id);
            $overview = [
                'recent_count' => (clone $active)->count(),
                'recent' => $active->with('user:id,public_id,nickname')->latest('last_active_at')->limit(3)->get()
                    ->map(fn ($item) => ['user_id' => $item->user?->public_id, 'nickname' => $item->user?->nickname ?? '同学']),
                'announcement_count' => max($circle->announcement ? 1 : 0, (clone $notices)->count()),
                'latest' => $circle->announcement ?? $notices->latest('id')->value('content'),
            ];
        }
        $memberQuery = $circle->activeMembers()
            ->when($request->boolean('recent_only'), fn ($q) => $q->where('last_active_at', '>=', $since)->latest('last_active_at'))
            ->with('user:id,public_id,nickname')
            ->when($data['member_keyword'] ?? null, fn ($query, $keyword) => $query
                ->whereHas('user', fn ($user) => $user->where('nickname', 'like', '%'.$keyword.'%')))
            ->when($data['member_role'] ?? null, fn ($query, $role) => $query->where('role', $role))
            // 圈主台按禁言状态筛选，便于快速找到需要解禁的成员
            ->when(($data['member_muted'] ?? null) !== null, fn ($query) => $data['member_muted'] === '1'
                ? $query->where('muted_until', '>', now())
                : $query->where(fn ($state) => $state->whereNull('muted_until')->orWhere('muted_until', '<=', now())))
            ->orderByRaw("CASE WHEN role = 'owner' THEN 0 WHEN role = 'admin' THEN 1 ELSE 2 END")
            ->orderBy('id');
        $memberTotal = (clone $memberQuery)->count();
        $members = $memberQuery
            ->forPage($memberPage, $memberSize)
            ->get()
            ->map(fn (CircleMember $item) => [
                'user_id' => $item->user?->public_id,
                'nickname' => $item->user?->nickname ?: '同学',
                'role' => $item->role,
                'joined_via' => $item->joined_via,
                'joined_at' => $item->joined_at?->toDateTimeString(),
                'last_active_at' => $item->last_active_at?->toDateTimeString(),
                'muted_until' => $item->isMuted() ? $item->muted_until?->toDateTimeString() : null,
                'mute_reason' => $item->isMuted() ? $item->mute_reason : null,
            ])
            ->values();

        return ApiResponse::success([
            'circle' => $this->brief($circle),
            'my_role' => $member->role,
            'stats' => [
                'member_count' => $circle->activeMembers()->count(),
                'new_members_7d' => $circle->activeMembers()->where('joined_at', '>=', now()->subDays(7))->count(),
                'post_count' => $this->postQuery($circle, null)->count(),
                'task_count' => $this->publishedTasks($circle)->count(),
                'course_count' => $this->courseQuery($circle, null)->count(),
            ],
            'code' => [
                'enabled' => $circle->isCodeEntry(),
                // 圈主台内可查看并转告口令
                'join_code' => $circle->join_code,
                'expires_at' => $circle->code_expires_at?->toDateTimeString(),
                'max_uses' => $circle->code_max_uses,
                'used_count' => (int) $circle->code_used_count,
                'remaining_uses' => $circle->remainingCodeUses(),
            ],
            'overview' => $overview,
            'members' => $members,
            'member_pagination' => [
                'page' => $memberPage,
                'page_size' => $memberSize,
                'total' => $memberTotal,
                'has_more' => $memberPage * $memberSize < $memberTotal,
            ],
        ]);
    }

    /**
     * 圈首页成员预览：圈主、管理员优先，最多 6 人。
     *
     * @return array<int, array<string, mixed>>
     */
    private function memberPreview(Circle $circle, int $limit = 6): array
    {
        $members = $circle->activeMembers()
            ->with('user:id,public_id,nickname,avatar_file_id')
            ->orderByRaw("CASE WHEN role = 'owner' THEN 0 WHEN role = 'admin' THEN 1 ELSE 2 END")
            ->orderBy('id')
            ->limit($limit)
            ->get();
        $avatars = UploadedFile::query()->whereIn('id', $members->pluck('user.avatar_file_id')->filter())
            ->get()->mapWithKeys(fn ($file) => [$file->id => rtrim((string) config('app.url'), '/')
                .route('user-avatars.show', ['file' => $file], false)]);

        return $members->map(fn (CircleMember $member) => [
            'user_id' => $member->user?->public_id,
            'avatar_url' => $avatars->get($member->user?->avatar_file_id),
            'nickname' => $member->user?->nickname ?: '同学',
            'role' => $member->role,
        ])
            ->values()
            ->all();
    }

    /** 最新公告是否未读：没有公告视为已读 */
    private function announcementUnread(Circle $circle, CircleMember $member): bool
    {
        if ($circle->announcement === null) {
            return false;
        }
        if ($circle->announcement_updated_at === null) {
            return $member->announcement_read_at === null;
        }

        return $member->announcement_read_at === null || $member->announcement_read_at->lt($circle->announcement_updated_at);
    }

    private function member(Request $request, Circle $circle): ?CircleMember
    {
        $user = $request->user();
        if ($user === null) {
            return null;
        }

        return CircleMember::query()
            ->where('circle_id', $circle->id)
            ->where('user_id', $user->id)
            ->where('status', CircleMember::STATUS_ACTIVE)
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    private function brief(Circle $circle): array
    {
        $circle->loadCount(['posts' => fn ($query) => $query->where('status', 'published')]);

        return [
            'id' => $circle->public_id,
            'name' => $circle->name,
            'description' => $circle->description,
            'announcement' => $circle->announcement,
            'announcement_updated_at' => $circle->announcement_updated_at?->toDateTimeString(),
            'cover_url' => $circle->cover_url,
            'category' => $circle->category,
            'access_mode' => $circle->access_mode,
            'member_count' => (int) $circle->member_count,
            'post_count' => (int) ($circle->posts_count ?? 0),
            'joinable_by_code' => $circle->isCodeUsable(),
        ];
    }

    private function postQuery(Circle $circle, ?string $keyword, ?string $filter = null)
    {
        return CommunityPost::query()
            // 圈内动态按圈子隔离，不再叠加校区过滤（口令圈本身就是跨校入口）
            ->withoutGlobalScope('campus_context')
            ->where('status', 'published')
            ->whereHas('circles', fn ($query) => $query->where('circles.id', $circle->id))
            ->when($keyword, fn ($query, $value) => $query->where('title', 'like', '%'.$value.'%'))
            ->when($filter === 'featured', fn ($query) => $query
                ->whereNotNull('circle_featured_at')
                ->where(fn ($nested) => $nested
                    ->whereNull('circle_featured_until')
                    ->orWhere('circle_featured_until', '>', now())))
            ->when(in_array($filter, ['question', 'experience', 'guide'], true), fn ($query, $value) => $query
                ->where('category_code', $value))
            ->orderByRaw('CASE WHEN circle_pinned_at IS NOT NULL THEN 0 ELSE 1 END')
            ->orderBy('circle_pin_order')
            ->orderByDesc('published_at')
            ->orderByDesc('id');
    }

    /**
     * @param  Collection<int, CommunityPost>  $posts
     * @return array<int, array<string, mixed>>
     */
    private function presentPosts(Collection $posts, Request $request): array
    {
        $authors = User::query()
            ->whereIn('id', $posts->pluck('user_id')->unique()->values())
            ->get(['id', 'public_id', 'nickname'])
            ->keyBy('id');

        $userId = $request->user()?->id;
        $likedIds = $userId === null ? [] : CommunityPostLike::query()
            ->whereIn('community_post_id', $posts->pluck('id'))
            ->where('user_id', $userId)
            ->pluck('community_post_id')
            ->all();

        $now = now();

        return $posts->map(function (CommunityPost $post) use ($authors, $likedIds, $now): array {
            $author = $authors->get($post->user_id);

            return [
                'id' => $post->public_id,
                'title' => $post->title,
                'content' => mb_substr((string) $post->content, 0, 180),
                'author' => [
                    'id' => $author?->public_id,
                    'nickname' => $author?->nickname ?: '同学',
                ],
                'category_code' => $post->category_code,
                'like_count' => (int) $post->like_count,
                'liked_by_me' => in_array($post->id, $likedIds, true),
                'comment_count' => (int) $post->comment_count,
                'is_pinned' => $post->circle_pinned_at !== null
                    && ($post->circle_pinned_until === null || $post->circle_pinned_until->greaterThan($now)),
                'is_featured' => $post->circle_featured_at !== null
                    && ($post->circle_featured_until === null || $post->circle_featured_until->greaterThan($now)),
                'published_at' => $post->published_at?->toDateTimeString(),
            ];
        })->values()->all();
    }

    /**
     * @param  Collection<int, Task>  $tasks
     * @return array<int, array<string, mixed>>
     */
    private function presentTasks(Collection $tasks, Request $request, TaskClaimService $claims): array
    {
        $user = $request->user();

        $mine = $user ? TaskClaim::query()->where('user_id', $user->id)
            ->whereIn('task_id', $tasks->pluck('id'))->latest('id')->get() : collect();
        $latest = $mine->whereNotIn('status', ['cancelled', 'expired'])->groupBy('task_id');

        return $tasks
            ->map(function (Task $task) use ($claims, $user, $mine, $latest): array {
                $item = $claims->publicTask($task, false, $user, $mine);
                $item['my_claim_id'] = $latest->get($task->id)?->first()?->public_id;

                return $item;
            })
            ->filter(fn (array $task) => ($task['visibility'] ?? 'public') === 'public')
            ->values()
            ->all();
    }

    private function courseQuery(Circle $circle, ?string $keyword)
    {
        return Course::query()
            ->withoutGlobalScope('campus_context')
            ->where('status', Course::STATUS_PUBLISHED)
            // 与 CourseCatalogService::visibleQuery 保持一致，保证列表里的课程都能报名
            ->when(
                $circle->campus_id === null,
                fn ($query) => $query->where('visible_scope', Course::VISIBLE_ALL),
                fn ($query) => $query->where(fn ($nested) => $nested
                    ->where('campus_id', $circle->campus_id)
                    ->orWhere('visible_scope', Course::VISIBLE_ALL)),
            )
            ->when($keyword, fn ($query, $value) => $query->where('title', 'like', '%'.$value.'%'))
            ->orderByDesc('published_at')
            ->orderByDesc('id');
    }

    private function assertAccessible(Request $request, Circle $circle): void
    {
        if (! $circle->is_published) {
            abort(404);
        }
        if ($circle->isCodeEntry()) {
            return;
        }

        $campusId = $request->attributes->get('campus_database_id');
        if ($circle->campus_id === null || $circle->campus_id === $campusId) {
            return;
        }

        abort(404);
    }

    private function requireMember(Request $request, Circle $circle): CircleMember
    {
        $member = $this->member($request, $circle);
        if ($member === null) {
            abort(response()->json([
                'code' => 'CIRCLE_MEMBERSHIP_REQUIRED',
                'message' => '请先加入圈子后再查看。',
                'data' => null,
            ], 403));
        }

        return $member;
    }
}
