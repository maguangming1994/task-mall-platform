<?php

namespace App\Modules\Community\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Auth\Models\UserIdentity;
use App\Modules\Campus\Models\Campus;
use App\Modules\Circle\Models\Circle;
use App\Modules\Circle\Models\CircleMember;
use App\Modules\Circle\Services\CircleNotificationService;
use App\Modules\Community\Models\CommunityPost;
use App\Modules\Community\Models\CommunityPostFavorite;
use App\Modules\Community\Models\CommunityPostPin;
use App\Modules\Community\Models\CommunityPostVersion;
use App\Modules\Community\Models\CommunityTopic;
use App\Modules\Community\Models\UserBlock;
use App\Modules\Community\Models\UserFollow;
use App\Modules\Community\Services\CommunityContentService;
use App\Modules\Community\Services\CommunityPromotionService;
use App\Modules\Community\Services\CommunityShareableProductService;
use App\Modules\Identity\Models\UserIdentityVerification;
use App\Modules\Operations\Services\ModuleGateService;
use App\Modules\Robot\Models\RobotPostForwardLog;
use App\Modules\Robot\Services\RobotForwardDispatchService;
use App\Modules\Store\Models\StoreProduct;
use App\Modules\Upload\Models\UploadedFile;
use App\Modules\Upload\Services\ControlledUploadDiskResolver;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CommunityPostController extends Controller
{
    private const FEEDS = ['discover', 'following', 'nearby', 'featured'];

    public function __construct(
        private readonly ModuleGateService $modules,
        private readonly CommunityPromotionService $promotions,
        private readonly CircleNotificationService $circleNotifications,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:50'],
            'category' => ['nullable', Rule::in(array_keys(CommunityPost::CATEGORIES))],
            'feed' => ['nullable', Rule::in(self::FEEDS)],
            'circle_id' => ['nullable', 'string', 'size:26'],
            'circle_ids' => ['nullable', 'array', 'max:5'],
            'circle_ids.*' => ['string', 'size:26'],
        ]);
        $page = (int) ($data['page'] ?? 1);
        $size = (int) ($data['page_size'] ?? 20);
        $feed = $data['feed'] ?? 'discover';
        $circle = $this->resolveCircle($request, $data['circle_id'] ?? null);
        $viewer = $request->user();
        $followEnabled = $this->followEnabled($request);
        if ($feed === 'following' && ! $followEnabled) {
            return $this->followDisabled();
        }

        $query = CommunityPost::query()->where('status', 'published')->visibleTo($viewer, $followEnabled)
            ->with(['circle:id,public_id,name', 'circles:id,public_id,name', 'product:id,public_id,status'])
            ->when($circle !== null, fn ($query) => $query->whereHas('circles', fn ($circleQuery) => $circleQuery->where('circles.id', $circle->id)))
            ->when($data['category'] ?? null, fn ($query, $category) => $query->where('category_code', $category));
        $query = UserBlock::excludeFromQuery($query, $viewer, 'community_posts.user_id');

        if ($feed === 'following') {
            abort_unless($viewer !== null, 401);
            $followingIds = UserFollow::query()->where('follower_id', $viewer->id)->pluck('following_id')->all();
            if ($followingIds === []) {
                return ApiResponse::success(['items' => [], 'pagination' => ['page' => $page, 'page_size' => $size, 'total' => 0]]);
            }
            $query->whereIn('user_id', $followingIds)->orderByDesc('published_at')->orderByDesc('id');
        } elseif ($feed === 'nearby') {
            abort_unless($viewer !== null, 401);
            $campus = $viewer->campus_id !== null ? Campus::query()->find($viewer->campus_id) : null;
            $nearbyUserIds = User::query()
                ->when($campus !== null, fn ($q) => $q->where('campus_id', $campus->id))
                ->pluck('id')->all();
            if ($nearbyUserIds === []) {
                return ApiResponse::success(['items' => [], 'pagination' => ['page' => $page, 'page_size' => $size, 'total' => 0]]);
            }
            $query->whereIn('user_id', $nearbyUserIds)->orderByDesc('published_at')->orderByDesc('id');
        } elseif ($feed === 'featured') {
            $query->orderByRaw('(like_count + comment_count * 2) desc, published_at desc');
        } else {
            $query->orderByDesc('published_at')->orderByDesc('id');
        }

        if ($circle !== null) {
            // 圈子动态：有效置顶 > 有效精华 > 发布时间倒序。
            $now = now();
            $pinActive = '(circle_pinned_at IS NOT NULL AND (circle_pinned_until IS NULL OR circle_pinned_until > ?))';
            $featureActive = '(circle_featured_at IS NOT NULL AND (circle_featured_until IS NULL OR circle_featured_until > ?))';
            $query->reorder()
                ->orderByRaw("CASE WHEN {$pinActive} THEN 0 ELSE 1 END", [$now])
                ->orderByRaw("CASE WHEN {$pinActive} THEN circle_pin_order ELSE 0 END DESC", [$now])
                ->orderByRaw("CASE WHEN {$pinActive} THEN circle_pinned_at END DESC", [$now])
                ->orderByRaw("CASE WHEN {$featureActive} THEN 0 ELSE 1 END", [$now])
                ->orderByRaw("CASE WHEN {$featureActive} THEN circle_featured_at END DESC", [$now])
                ->orderByDesc('published_at')
                ->orderByDesc('id');
        }

        $total = $query->count();
        $posts = $query->forPage($page, $size)->get();
        $meta = $this->viewerMeta($request, $posts, $followEnabled);

        $pinnedItems = [];
        $sponsored = null;
        if ($page === 1 && $feed === 'discover' && $circle === null) {
            $promotions = $this->promotions->feedPromotions($viewer);
            $sponsored = $promotions['sponsored'];
            $pinnedIds = $promotions['pinned_post_ids'];
            if ($pinnedIds !== []) {
                $pinnedPosts = CommunityPost::query()->whereIn('id', $pinnedIds)->get()
                    ->sortBy(fn (CommunityPost $post): int => (int) array_search($post->id, $pinnedIds, true))
                    ->values();
                $pinnedMeta = $this->viewerMeta($request, $pinnedPosts, $followEnabled);
                $pinnedItems = $pinnedPosts->map(fn (CommunityPost $post): array => $this->data($post, meta: $pinnedMeta))->all();
                $posts = $posts->reject(fn (CommunityPost $post): bool => in_array($post->id, $pinnedIds, true))->values();
            }
        }

        return ApiResponse::success([
            'items' => $posts->map(fn (CommunityPost $post) => $this->data($post, meta: $meta)),
            'pinned' => $pinnedItems,
            'sponsored' => $sponsored,
            'pagination' => ['page' => $page, 'page_size' => $size, 'total' => $total],
        ]);
    }

    public function show(Request $request, string $post): JsonResponse
    {
        // 分享/短链详情：已发布帖子允许跨校区直接阅读；列表与互动仍按校区隔离。
        $followEnabled = $this->followEnabled($request);
        $model = CommunityPost::query()->withoutGlobalScope('campus_context')->where('public_id', $post)->first();
        abort_unless($model !== null && $model->status === 'published' && $model->isVisibleTo($request->user(), $followEnabled), 404);
        abort_if(UserBlock::existsBetween($request->user(), $model->user_id), 404);

        return ApiResponse::success($this->data($model, meta: $this->viewerMeta($request, collect([$model]), $followEnabled)));
    }

    public function categories(CommunityContentService $service): JsonResponse
    {
        return ApiResponse::success([
            'items' => collect(CommunityPost::CATEGORIES)->map(fn (string $label, string $code) => ['code' => $code, 'label' => $label])->values(),
            'publishing_rules' => $service->publishingRules(),
            'post_reward_points' => $service->postRewardPoints(),
        ]);
    }

    public function shareableProducts(Request $request, CommunityShareableProductService $shareable): JsonResponse
    {
        $data = $request->validate([
            'keyword' => ['nullable', 'string', 'max:120'],
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $page = (int) ($data['page'] ?? 1);
        $size = (int) ($data['page_size'] ?? 20);
        $keyword = trim((string) ($data['keyword'] ?? ''));

        $query = $shareable->scopeForUser($request->user())
            ->with(['store:id,name'])
            ->when($keyword !== '', fn ($q) => $q->where('name', 'like', '%'.$keyword.'%'))
            ->orderByDesc('sold_count')
            ->orderByDesc('id');

        $total = $query->count();
        $items = $query->forPage($page, $size)->get()
            ->map(fn (StoreProduct $product): array => [
                'id' => $product->public_id,
                'name' => $product->name,
                'cover_url' => $product->cover_url,
                'price_amount' => $shareable->displayPriceAmount($product),
                'store_id' => $product->store_id,
                'store_name' => $product->store?->name,
                'status' => $product->status,
            ])->values()->all();

        return ApiResponse::success([
            'items' => $items,
            'pagination' => ['page' => $page, 'page_size' => $size, 'total' => $total],
        ]);
    }

    public function media(Request $request, UploadedFile $file, ControlledUploadDiskResolver $disks): StreamedResponse|RedirectResponse
    {
        $attachmentPost = DB::table('community_attachments as attachment')
            ->join('community_post_versions as version', 'version.id', '=', 'attachment.community_post_version_id')
            ->join('community_posts as post', 'post.id', '=', 'version.community_post_id')
            ->where('attachment.uploaded_file_id', $file->id)
            ->where('post.status', 'published')
            ->whereNull('post.deleted_at')
            ->whereColumn('post.published_version_no', 'version.version_no')
            ->first(['post.visibility']);
        abort_unless($attachmentPost !== null && $file->purpose === 'community' && $file->status === 'clean', 404);
        // 关注者可见帖子的附件仅在有权读取帖子的接口中签发限时地址，不能凭文件 ID 绕过可见范围。
        abort_if($attachmentPost->visibility === 'followers' && ! $request->hasValidSignature(), 404);

        // 已写入公共桶的帖子媒体直接 302 到 CDN，图片/视频带宽不再经过服务器。
        if (filled($file->public_url)) {
            return redirect()->away($file->public_url, 302, [
                'Cache-Control' => 'public, max-age=300',
                'X-Robots-Tag' => 'noindex',
            ]);
        }

        abort_unless($disks->disk($file->disk)->exists($file->quarantine_path), 404);

        $mime = (string) ($file->detected_mime ?? $file->declared_mime);
        $isVideo = str_starts_with($mime, 'video/');
        $size = max(0, (int) $file->actual_size);
        $start = 0;
        $end = $size - 1;
        $status = 200;
        $headers = [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ];
        if ($isVideo) {
            $headers['Accept-Ranges'] = 'bytes';
        }

        if ($isVideo && $request->headers->has('Range')) {
            $range = trim((string) $request->headers->get('Range'));
            $matched = $size > 0 && preg_match('/^bytes=(\d*)-(\d*)$/', $range, $matches) === 1 && ($matches[1] !== '' || $matches[2] !== '');
            if ($matched) {
                if ($matches[1] === '') {
                    $suffixLength = (int) $matches[2];
                    $matched = $suffixLength > 0;
                    $start = max(0, $size - $suffixLength);
                } else {
                    $start = (int) $matches[1];
                    $end = $matches[2] === '' ? $size - 1 : min((int) $matches[2], $size - 1);
                }
            }
            if (! $matched || $start >= $size || $start > $end) {
                return response()->stream(static function (): void {}, 416, [
                    'Content-Range' => "bytes */{$size}",
                    'Accept-Ranges' => 'bytes',
                    'Content-Length' => 0,
                ]);
            }
            $status = 206;
            $headers['Content-Range'] = "bytes {$start}-{$end}/{$size}";
        }

        $length = $size > 0 ? $end - $start + 1 : 0;
        $headers['Content-Length'] = $length;

        return response()->stream(function () use ($file, $disks, $start, $length): void {
            $stream = $disks->disk($file->disk)->readStream($file->quarantine_path);
            if (! is_resource($stream)) {
                return;
            }
            if ($start > 0 && fseek($stream, $start) !== 0) {
                $skip = $start;
                while ($skip > 0 && ! feof($stream)) {
                    $chunk = fread($stream, min(64 * 1024, $skip));
                    if ($chunk === false || $chunk === '') {
                        fclose($stream);

                        return;
                    }
                    $skip -= strlen($chunk);
                }
            }
            $remaining = $length;
            while ($remaining > 0 && ! feof($stream) && ! connection_aborted()) {
                $chunk = fread($stream, min(64 * 1024, $remaining));
                if ($chunk === false || $chunk === '') {
                    break;
                }
                echo $chunk;
                $remaining -= strlen($chunk);
            }
            fclose($stream);
        }, $status, $headers);
    }

    public function store(Request $request, CommunityContentService $service, CommunityShareableProductService $shareable): JsonResponse
    {
        $data = $this->input($request);
        $data += $shareable->mergeIntoData($request->user(), $data);
        if (($data['visibility'] ?? null) === 'followers' && ! $this->followEnabled($request)) {
            return $this->followDisabled();
        }

        $circles = $this->resolveInputCircles($request, $data);
        foreach ($circles as $circle) {
            $member = CircleMember::query()
                ->where('circle_id', $circle->id)
                ->where('user_id', $request->user()->id)
                ->where('status', CircleMember::STATUS_ACTIVE)
                ->first();
            if ($member === null) {
                return ApiResponse::error('CIRCLE_MEMBERSHIP_REQUIRED', '请先加入所有目标圈子后再发布动态。', 403);
            }
            if ($muted = $member->mutePayload()) {
                return ApiResponse::error('CIRCLE_MUTED', '你已被圈管理员禁言，'.$member->muted_until?->format('Y-m-d H:i').' 后可再次发言。', 403, $muted);
            }
        }
        $circleIds = array_map(fn (Circle $circle) => $circle->id, $circles);
        if ($circleIds !== []) {
            $data['circle_ids'] = $circleIds;
            $data['circle_id'] = $circleIds[0];
        } else {
            unset($data['circle_ids'], $data['circle_id']);
        }

        $post = $service->createPost($request->user(), $data, $this->key($request));
        $this->notifyCirclesOnPublish($post);

        return ApiResponse::success($this->data($post, true, true), 201);
    }

    public function update(Request $request, CommunityPost $post, CommunityContentService $service, CommunityShareableProductService $shareable): JsonResponse
    {
        $data = $this->input($request);
        $data += $shareable->mergeIntoData($request->user(), $data);
        // 帖子归属圈子在创建时确定，编辑不改变圈子，避免跨圈迁移带来权限问题。
        unset($data['circle_id'], $data['circle_ids']);
        if (($data['visibility'] ?? $post->visibility) === 'followers' && ! $this->followEnabled($request)) {
            return $this->followDisabled();
        }

        return ApiResponse::success($this->data($service->editPost($request->user(), $post, $data), true, true));
    }

    public function destroy(Request $request, CommunityPost $post, CommunityContentService $service): JsonResponse
    {
        $service->deletePost($request->user(), $post);

        return ApiResponse::success(['deleted' => true]);
    }

    public function mine(Request $request): JsonResponse
    {
        $data = $request->validate(['page' => ['nullable', 'integer', 'min:1'], 'page_size' => ['nullable', 'integer', 'min:1', 'max:50']]);
        $page = $data['page'] ?? 1;
        $size = $data['page_size'] ?? 20;
        $query = CommunityPost::withTrashed()->where('user_id', $request->user()->id)->with(['circle:id,public_id,name', 'circles:id,public_id,name', 'product:id,public_id,status'])->latest();
        $total = $query->count();
        $posts = $query->forPage($page, $size)->get();
        $pins = CommunityPostPin::query()
            ->whereIn('community_post_id', $posts->pluck('id'))
            ->whereIn('status', ['pending_payment', 'pending_review', 'active'])
            ->orderByDesc('id')
            ->get()
            ->unique('community_post_id')
            ->keyBy('community_post_id');

        return ApiResponse::success(['items' => $posts->map(function (CommunityPost $post) use ($pins): array {
            $pin = $pins->get($post->id);

            return array_merge($this->data($post, true, true), [
                'pin' => $pin === null ? null : [
                    'id' => $pin->public_id,
                    'status' => $pin->status,
                    'starts_at' => $pin->starts_at?->toIso8601String(),
                    'ends_at' => $pin->ends_at?->toIso8601String(),
                ],
            ]);
        }), 'pagination' => ['page' => $page, 'page_size' => $size, 'total' => $total]]);
    }

    public function adminIndex(Request $request): JsonResponse
    {
        $data = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:50'],
            'id' => ['nullable', 'string', 'max:26'],
            'keyword' => ['nullable', 'string', 'max:120'],
            'category_code' => ['nullable', Rule::in(array_keys(CommunityPost::CATEGORIES))],
            'audit_status' => ['nullable', Rule::in(['pending_review', 'published', 'rejected', 'hidden', 'deleted'])],
            'circle_id' => ['nullable', 'string', 'size:26'],
            'circle_ids' => ['nullable', 'array', 'max:5'],
            'circle_ids.*' => ['string', 'size:26'],
        ]);
        $page = (int) ($data['page'] ?? 1);
        $size = (int) ($data['page_size'] ?? 20);
        $circle = $this->resolveCircle($request, $data['circle_id'] ?? null, false, true);
        $base = CommunityPost::with(['campus', 'circle:id,public_id,name', 'circles:id,public_id,name', 'product:id,public_id,status'])->withTrashed();
        if ($circle !== null) {
            $base->whereHas('circles', fn ($circles) => $circles->where('circles.id', $circle->id));
        }
        $query = clone $base;
        if (! empty($data['id'])) {
            $query->where('public_id', 'like', '%'.$data['id'].'%');
        }
        if (! empty($data['keyword'])) {
            $keyword = '%'.$data['keyword'].'%';
            $query->where(function ($query) use ($keyword): void {
                $query->whereHas('versions', fn ($version) => $version
                    ->whereColumn('community_post_versions.version_no', 'community_posts.current_version_no')
                    ->where(fn ($text) => $text->where('title', 'like', $keyword)->orWhere('content', 'like', $keyword)))
                    ->orWhereExists(function ($users) use ($keyword): void {
                        $users->selectRaw('1')->from('users')
                            ->whereColumn('users.id', 'community_posts.user_id')
                            ->where('nickname', 'like', $keyword);
                    });
            });
        }
        if (! empty($data['category_code'])) {
            $query->whereHas('versions', fn ($version) => $version
                ->whereColumn('community_post_versions.version_no', 'community_posts.current_version_no')
                ->where('category_code', $data['category_code']));
        }
        if (! empty($data['audit_status'])) {
            $this->applyAdminStatus($query, $data['audit_status']);
        }
        $total = $query->count();
        $posts = $query->latest('id')->forPage($page, $size)->get();
        $meta = $this->viewerMeta($request, $posts);
        $forwards = $this->forwardSummaries($posts);
        $stats = ['total' => (clone $base)->count()];
        foreach (['pending_review', 'published', 'rejected', 'hidden', 'deleted'] as $status) {
            $statusQuery = clone $base;
            $this->applyAdminStatus($statusQuery, $status);
            $stats[$status] = $statusQuery->count();
        }

        return ApiResponse::success([
            'items' => $posts->map(function (CommunityPost $post) use ($meta, $forwards): array {
                $item = $this->data($post, true, false, $meta, true);
                $item['forward'] = $forwards[(int) $post->id] ?? ['status' => 'none', 'groups' => []];

                return $item;
            })->values(),
            'pagination' => ['page' => $page, 'page_size' => $size, 'total' => $total, 'last_page' => max(1, (int) ceil($total / $size))],
            'stats' => $stats,
        ]);
    }

    /** 汇总当前页帖子在各转发群的最新结果：none / success / failed。 */
    private function forwardSummaries($posts): array
    {
        $ids = $posts->pluck('id')->map(fn (mixed $id): int => (int) $id)->values()->all();
        if ($ids === []) {
            return [];
        }

        $summaries = [];
        foreach ($ids as $id) {
            $summaries[$id] = ['status' => 'none', 'groups' => []];
        }

        $logs = RobotPostForwardLog::query()
            ->whereIn('post_id', $ids)
            ->orderByDesc('forwarded_at')
            ->orderByDesc('id')
            ->get(['post_id', 'group_id', 'group_name', 'status', 'error_message', 'manual', 'forwarded_at']);

        foreach ($logs as $log) {
            $postId = (int) $log->post_id;
            $groups = $summaries[$postId]['groups'];
            if (array_key_exists($log->group_id, $groups)) {
                continue;
            }
            $groups[$log->group_id] = [
                'group_id' => $log->group_id,
                'group_name' => $log->group_name,
                'status' => $log->status,
                'error_message' => $log->error_message,
                'manual' => (bool) $log->manual,
                'forwarded_at' => $log->forwarded_at?->toIso8601String(),
            ];
            $summaries[$postId]['groups'] = $groups;
        }

        foreach ($summaries as $id => $summary) {
            if ($summary['groups'] === []) {
                continue;
            }
            $summaries[$id]['groups'] = array_values($summary['groups']);
            $summaries[$id]['status'] = collect($summary['groups'])
                ->every(fn (array $group): bool => $group['status'] === 'success') ? 'success' : 'failed';
        }

        return $summaries;
    }

    public function forward(Request $request, CommunityPost $post, RobotForwardDispatchService $dispatch, AuditLogger $audit): JsonResponse
    {
        /** @var AdminUser $admin */
        $admin = $request->user();
        $result = $dispatch->forwardPost($admin, $post);
        $audit->record(
            $admin,
            'community.post.forward',
            'community_post',
            $post->public_id,
            null,
            $result,
            '后台手动重发帖子到转发群。',
        );

        return ApiResponse::success($result);
    }

    public function review(Request $request, CommunityPost $post, CommunityContentService $service, AuditLogger $audit): JsonResponse
    {
        $data = $this->reviewInput($request);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $result = $this->performReview($admin, $post, $data, $service, $audit);
        if (! $result['success']) {
            return ApiResponse::error($result['code'], $result['message'], $result['status']);
        }

        return ApiResponse::success($result['item']);
    }

    public function batchReview(Request $request, CommunityContentService $service, AuditLogger $audit): JsonResponse
    {
        $data = $this->reviewInput($request, true);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $items = [];
        foreach (array_unique($data['ids']) as $id) {
            $post = CommunityPost::query()->where('public_id', $id)->first();
            $result = $post === null
                ? ['success' => false, 'code' => 'NOT_FOUND', 'message' => '帖子不存在或无权操作。', 'status' => 404]
                : $this->performReview($admin, $post, $data, $service, $audit);
            $items[] = [
                'id' => $id,
                'success' => $result['success'],
                'code' => $result['code'] ?? null,
                'message' => $result['message'] ?? '审核完成。',
                'item' => $result['item'] ?? null,
            ];
        }

        return ApiResponse::success(['items' => $items]);
    }

    public function authors(Request $request): JsonResponse
    {
        $data = $request->validate(['keyword' => ['nullable', 'string', 'max:64']]);
        $keyword = trim((string) ($data['keyword'] ?? ''));
        $users = User::query()
            ->where('status', 'active')
            ->when($keyword !== '', fn ($query) => $query->where(fn ($sub) => $sub
                ->where('nickname', 'like', '%'.$keyword.'%')
                ->orWhere('public_id', $keyword)))
            ->orderByDesc('id')
            ->limit(20)
            ->get(['id', 'public_id', 'nickname']);

        return ApiResponse::success(['items' => $users->map(fn (User $user) => [
            'id' => $user->public_id,
            'nickname' => $user->nickname ?: '社区用户',
        ])->values()]);
    }

    public function adminStore(Request $request, CommunityContentService $service, AuditLogger $audit, CommunityShareableProductService $shareable): JsonResponse
    {
        $data = $this->resolveTopic($request->validate([
            'author_id' => ['required', 'string', 'size:26'],
            'title' => ['required', 'string', 'max:200'],
            'content' => ['required', 'string', 'max:20000'],
            'category_code' => ['nullable', Rule::in(array_keys(CommunityPost::CATEGORIES))],
            'topic_id' => ['nullable', 'string', 'size:26', Rule::exists('community_topics', 'public_id')],
            'location_name' => ['nullable', 'string', 'max:100'],
            'visibility' => ['sometimes', 'string', Rule::in(CommunityPost::VISIBILITIES)],
            'location_latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:location_longitude'],
            'location_longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:location_latitude'],
            'admin_note' => ['nullable', 'string', 'max:500'],
            'circle_id' => ['nullable', 'string', 'size:26'],
            'circle_ids' => ['nullable', 'array', 'max:5'],
            'circle_ids.*' => ['string', 'size:26'],
            'product_public_id' => ['nullable', 'string', 'size:26'],
        ]));
        $author = User::query()->where('public_id', $data['author_id'])->first();
        if ($author === null || $author->status !== 'active') {
            return ApiResponse::error('AUTHOR_NOT_FOUND', '作者不存在、不在当前校区或账号不可用。', 404);
        }
        $circles = $this->resolveInputCircles($request, $data, false, true);
        $circleIds = array_map(fn (Circle $circle) => $circle->id, $circles);
        if ($circleIds !== []) {
            $data['circle_ids'] = $circleIds;
            $data['circle_id'] = $circleIds[0];
        } else {
            unset($data['circle_ids'], $data['circle_id']);
        }
        /** @var AdminUser $admin */
        $admin = $request->user();
        $data['idempotency_key'] = (string) $request->header('Idempotency-Key');
        try {
            $data += $shareable->mergeIntoData($admin, $data);
            $post = $service->createPostAsAdmin($admin, $author, $data);
        } catch (ValidationException $exception) {
            return ApiResponse::error('POST_CREATE_REJECTED', (string) collect($exception->errors())->flatten()->first(), 422);
        }
        $after = $this->data($post, revealAnonymousAuthor: true);
        $audit->record(
            $admin,
            'community.post.admin_create',
            'community_post',
            $post->public_id,
            null,
            $after,
            trim((string) ($data['admin_note'] ?? '')) ?: '后台运营代发帖子。',
        );
        // 代发帖子直接公开发布，同步扇出到目标圈成员。
        $this->notifyCirclesOnPublish($post);

        return ApiResponse::success($after, 201);
    }

    /** @return array<string,mixed> */
    private function reviewInput(Request $request, bool $batch = false): array
    {
        return $request->validate([
            'ids' => [$batch ? 'required' : 'exclude', 'array', 'min:1', 'max:50'],
            'ids.*' => ['string', 'size:26', 'distinct'],
            'decision' => ['required', 'in:approve,reject'],
            'reason_code' => ['nullable', 'required_if:decision,reject', 'string', 'max:64', 'in:spam,sexual,fraud,abuse,infringement,illegal,other'],
            'note' => ['required', 'string', 'max:500'],
        ]);
    }

    /** @return array<string,mixed> */
    private function performReview(AdminUser $admin, CommunityPost $post, array $data, CommunityContentService $service, AuditLogger $audit): array
    {
        // 路由模型绑定可能早于校园 scope 中间件执行，跨校访问维持 404 语义。
        if (! CommunityPost::query()->whereKey($post->id)->exists()) {
            return ['success' => false, 'code' => 'NOT_FOUND', 'message' => '帖子不存在或无权操作。', 'status' => 404];
        }
        $pendingVersionExists = CommunityPostVersion::query()
            ->where('community_post_id', $post->id)
            ->where('version_no', $post->current_version_no)
            ->where('review_status', 'pending')
            ->exists();
        if (! $pendingVersionExists) {
            return ['success' => false, 'code' => 'REVIEW_ALREADY_FINISHED', 'message' => '该帖子当前版本已经完成审核，不能重复操作。', 'status' => 409];
        }

        if ($data['decision'] === 'approve' && in_array($post->status, ['hidden', 'deleted'], true)) {
            return ['success' => false, 'code' => 'REVIEW_STATE_CONFLICT', 'message' => '帖子已隐藏或删除，不能审核发布。', 'status' => 409];
        }

        // 仅首次发布扇出圈内通知；已上线帖子的编辑审核不再重复打扰成员。
        $firstPublish = $post->published_version_no === null;
        $before = $this->data($post, true, revealAnonymousAuthor: true);
        try {
            $reviewed = $service->reviewPost($admin, $post, $data);
        } catch (ValidationException $exception) {
            return ['success' => false, 'code' => 'REVIEW_STATE_CONFLICT', 'message' => (string) collect($exception->errors())->flatten()->first(), 'status' => 409];
        } catch (ModelNotFoundException) {
            return ['success' => false, 'code' => 'REVIEW_ALREADY_FINISHED', 'message' => '该帖子当前版本已经完成审核，不能重复操作。', 'status' => 409];
        }
        if ($data['decision'] === 'approve' && $firstPublish) {
            $this->notifyCirclesOnPublish($reviewed);
        }
        $after = $this->data($reviewed, true, revealAnonymousAuthor: true);
        $audit->record(
            $admin,
            'community.post.'.$data['decision'],
            'community_post',
            $post->public_id,
            $before,
            $after,
            $data['note'].(! empty($data['reason_code']) ? '（原因码：'.$data['reason_code'].'）' : ''),
        );

        return ['success' => true, 'item' => $after];
    }

    /**
     * 圈内动态发布后扇出站内通知：发给本圈活跃成员，作者本人不重复接收。
     */
    private function notifyCirclesOnPublish(CommunityPost $post): void
    {
        if ($post->status !== 'published') {
            return;
        }
        $circles = $post->circles()->get();
        if ($circles->isEmpty() && $post->circle_id !== null) {
            $circle = Circle::query()->find($post->circle_id);
            if ($circle !== null) {
                $circles = collect([$circle]);
            }
        }
        if ($circles->isEmpty()) {
            return;
        }
        $authorName = (string) (User::query()->whereKey($post->user_id)->value('nickname') ?? '');
        foreach ($circles as $circle) {
            $this->circleNotifications->postPublished($circle, $post->user_id, $authorName, $post->public_id, $post->title);
        }
    }

    private function applyAdminStatus($query, string $status): void
    {
        if ($status === 'deleted') {
            $query->where(fn ($query) => $query->whereNotNull('deleted_at')->orWhere('status', 'deleted'));

            return;
        }
        $query->whereNull('deleted_at')->where('status', '<>', 'deleted');
        if ($status === 'hidden') {
            $query->where('status', 'hidden');

            return;
        }
        $query->where('status', '<>', 'hidden');
        $reviewStatus = ['pending_review' => 'pending', 'rejected' => 'rejected', 'published' => 'approved'][$status];
        $query->whereHas('versions', fn ($version) => $version
            ->whereColumn('community_post_versions.version_no', 'community_posts.current_version_no')
            ->where('review_status', $reviewStatus));
        if ($status === 'published') {
            $query->where('status', 'published');
        }
    }

    private function followEnabled(Request $request): bool
    {
        return $this->modules->effectiveForRequest($request, 'module_follow');
    }

    private function followDisabled(): JsonResponse
    {
        return ApiResponse::error('MODULE_DISABLED', '关注作者当前未开放，敬请期待。', 403, ['module' => 'module_follow']);
    }

    private function input(Request $request): array
    {
        $data = $this->resolveTopic($request->validate([
            'title' => ['required', 'string', 'max:120'],
            'content' => ['required', 'string', 'max:20000'],
            'category_code' => ['nullable', Rule::in(array_keys(CommunityPost::CATEGORIES))],
            'topic_id' => ['nullable', 'string', 'size:26', Rule::exists('community_topics', 'public_id')],
            'circle_id' => ['nullable', 'string', 'size:26'],
            'circle_ids' => ['nullable', 'array', 'max:5'],
            'circle_ids.*' => ['string', 'size:26'],
            'location_name' => ['nullable', 'string', 'max:80'],
            'visibility' => ['sometimes', 'string', Rule::in(CommunityPost::VISIBILITIES)],
            'location_latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:location_longitude'],
            'location_longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:location_latitude'],
            'image_file_ids' => ['nullable', 'array', 'max:9'],
            'image_file_ids.*' => ['string', 'size:26'],
            'video_file_id' => ['nullable', 'string', 'size:26'],
            'external_video_url' => ['nullable', app()->environment('production') ? 'url:https' : 'url:http,https', 'max:2048'],
            'product_public_id' => ['nullable', 'string', 'size:26'],
        ]));
        if (! empty($data['video_file_id']) && ! empty($data['external_video_url'])) {
            throw ValidationException::withMessages(['external_video_url' => '上传视频与外部视频直链只能选择一种。']);
        }

        return $data;
    }

    /** 前端传话题公开 ID，落库前转换为内部外键。 */
    private function resolveTopic(array $data): array
    {
        if (! empty($data['topic_id'])) {
            $data['topic_id'] = (int) CommunityTopic::query()->where('public_id', $data['topic_id'])->value('id');
        } else {
            unset($data['topic_id']);
        }

        return $data;
    }

    /**
     * 解析帖子提交时的目标圈子，兼容单个 circle_id 与多圈 circle_ids。
     *
     * @return array<int, Circle>
     */
    private function resolveInputCircles(Request $request, array $data, bool $enforceCampus = true, bool $includeUnpublished = false): array
    {
        $publicIds = $data['circle_ids'] ?? [];
        if (($data['circle_id'] ?? null) !== null && $data['circle_id'] !== '') {
            array_unshift($publicIds, $data['circle_id']);
        }

        $circles = [];
        foreach (array_unique($publicIds) as $publicId) {
            $circle = $this->resolveCircle($request, $publicId, $enforceCampus, $includeUnpublished);
            if ($circle !== null) {
                $circles[$circle->id] = $circle;
            }
        }

        return array_values($circles);
    }

    /**
     * 解析圈子公开 ID，并校验圈子已发布且当前校区可见。
     */
    private function resolveCircle(Request $request, ?string $publicId, bool $enforceCampus = true, bool $includeUnpublished = false): ?Circle
    {
        if ($publicId === null || $publicId === '') {
            return null;
        }

        $circle = Circle::query()->where('public_id', $publicId)->first();
        if ($circle === null || (! $includeUnpublished && ! $circle->is_published)) {
            abort(404);
        }
        // 口令圈不按校区限制发帖与浏览
        if ($enforceCampus && $circle->campus_id !== null && ! $circle->isCodeEntry()) {
            $campusId = $request->attributes->get('campus_database_id');
            if ($circle->campus_id !== $campusId) {
                abort(404);
            }
        }

        return $circle;
    }

    private function key(Request $request): string
    {
        $key = (string) $request->header('Idempotency-Key');
        abort_unless(strlen($key) >= 12, 422);

        return $key;
    }

    /**
     * 批量预加载当前请求 viewer 对这批帖子的互动状态与作者信息，避免 N+1。
     *
     * @param  Collection<int,CommunityPost>  $posts
     * @return array{liked:array<int,bool>,favorited:array<int,bool>,authors:array<int,array<string,mixed>>}
     */
    private function viewerMeta(Request $request, $posts, bool $followEnabled = true): array
    {
        $viewer = $request->user();
        $postIds = $posts->pluck('id')->all();
        $userIds = $posts->pluck('user_id')->unique()->values()->all();

        $liked = [];
        $favorited = [];
        $followedIds = [];
        if ($viewer !== null) {
            $liked = DB::table('community_post_likes')
                ->where('user_id', $viewer->id)->whereIn('community_post_id', $postIds)
                ->pluck('community_post_id')->mapWithKeys(fn ($id) => [(int) $id => true])->all();
            $favorited = CommunityPostFavorite::query()
                ->where('user_id', $viewer->id)->whereIn('community_post_id', $postIds)
                ->pluck('community_post_id')->mapWithKeys(fn ($id) => [(int) $id => true])->all();
            if ($followEnabled) {
                $followedIds = UserFollow::query()
                    ->where('follower_id', $viewer->id)->whereIn('following_id', $userIds)
                    ->pluck('following_id')->all();
            }
        }

        $users = User::query()->whereIn('id', $userIds)->get(['id', 'public_id', 'nickname', 'avatar_file_id', 'campus_id', 'is_talent']);
        $avatarIds = $users->pluck('avatar_file_id')->filter()->unique()->all();
        $avatarFiles = UploadedFile::query()->whereIn('id', $avatarIds)->get();
        $verifiedUserIds = UserIdentityVerification::query()
            ->whereIn('user_id', $userIds)->where('status', 'verified')
            ->pluck('user_id')->unique()->all();
        $campusNames = Campus::query()
            ->whereIn('id', $users->pluck('campus_id')->filter()->unique()->all())
            ->pluck('name', 'id');

        // 未上传头像时回退到公众号 / 小程序授权时同步的微信头像。
        $wechatAvatars = [];
        $identities = UserIdentity::query()
            ->whereIn('user_id', $userIds)
            ->whereIn('provider', UserIdentity::WECHAT_PROVIDERS)
            ->get(['user_id', 'metadata']);
        foreach ($identities as $identity) {
            $profile = is_array($identity->metadata) ? ($identity->metadata['wechat_profile'] ?? null) : null;
            $headimg = is_array($profile) ? ($profile['headimgurl'] ?? null) : null;
            if (is_string($headimg) && trim($headimg) !== '' && ! isset($wechatAvatars[(int) $identity->user_id])) {
                $wechatAvatars[(int) $identity->user_id] = $headimg;
            }
        }

        $authors = [];
        foreach ($users as $user) {
            $avatar = $avatarFiles->firstWhere('id', $user->avatar_file_id);
            $avatarUrl = $avatar === null
                ? null
                : rtrim((string) config('app.url'), '/').route('user-avatars.show', ['file' => $avatar], false);
            $authors[(int) $user->id] = [
                'id' => $user->public_id,
                'nickname' => $user->nickname ?: '社区用户',
                'avatar_url' => $avatarUrl ?? ($wechatAvatars[(int) $user->id] ?? null),
                'campus_name' => $user->campus_id !== null ? ($campusNames[$user->campus_id] ?? null) : null,
                'verified' => in_array($user->id, $verifiedUserIds, true),
                'is_talent' => (bool) $user->is_talent,
                'is_followed' => in_array($user->id, $followedIds, true),
                'is_self' => $viewer !== null && $user->id === $viewer->id,
            ];
        }

        return ['liked' => $liked, 'favorited' => $favorited, 'authors' => $authors];
    }

    private function data(CommunityPost $post, bool $includeLatestVersion = false, bool $includeOwnerActions = false, array $meta = [], bool $revealAnonymousAuthor = false): array
    {
        $author = $meta['authors'][$post->user_id] ?? null;
        if ($author === null) {
            $fallback = DB::table('users')->where('id', $post->user_id)->first();
            $author = ['id' => $fallback?->public_id, 'nickname' => $fallback?->nickname ?: '社区用户', 'avatar_url' => null, 'campus_name' => null, 'verified' => false, 'is_talent' => (bool) ($fallback?->is_talent ?? false), 'is_followed' => false, 'is_self' => false];
        }
        if ($post->visibility === 'anonymous' && ! $revealAnonymousAuthor && ! $includeOwnerActions && ! ($author['is_self'] ?? false)) {
            $author = ['id' => null, 'nickname' => '匿名用户', 'avatar_url' => null, 'campus_name' => null, 'verified' => false, 'is_talent' => false, 'is_followed' => false, 'is_self' => false];
        }
        $latestVersion = $includeLatestVersion
            ? DB::table('community_post_versions')->where('community_post_id', $post->id)->where('version_no', $post->current_version_no)->first()
            : null;
        $latestVersionData = $latestVersion ? [
            'version_no' => (int) $latestVersion->version_no,
            'title' => $latestVersion->title,
            'content' => $latestVersion->content,
            'external_video_url' => $latestVersion->external_video_url,
            'category_code' => $latestVersion->category_code,
            'review_status' => $latestVersion->review_status,
            'review_reason_code' => $latestVersion->review_reason_code,
            'review_note' => $latestVersion->review_note,
            'reviewed_at' => $latestVersion->reviewed_at,
            'attachments' => $this->attachments($post, (int) $latestVersion->version_no),
        ] : null;
        $auditStatus = $post->trashed() || $post->status === 'deleted'
            ? 'deleted'
            : ($post->status === 'hidden'
                ? 'hidden'
                : match ($latestVersion?->review_status ?? $post->status) {
                    'pending', 'pending_review' => 'pending_review',
                    'rejected' => 'rejected',
                    default => 'published',
                });
        if ($post->circle_id !== null) {
            $post->loadMissing('circle:id,public_id,name');
        }
        $post->loadMissing('circles:id,public_id,name');
        $now = now();
        $pinnedActive = $post->circle_pinned_at !== null
            && ($post->circle_pinned_until === null || $post->circle_pinned_until->greaterThan($now));
        $featuredActive = $post->circle_featured_at !== null
            && ($post->circle_featured_until === null || $post->circle_featured_until->greaterThan($now));
        $publishedVersion = $post->published_version_no === null ? null : (
            $latestVersion !== null && (int) $latestVersion->version_no === $post->published_version_no
                ? $latestVersion
                : DB::table('community_post_versions')->where('community_post_id', $post->id)->where('version_no', $post->published_version_no)->first(['external_video_url'])
        );

        $post->loadMissing('product:id,public_id,status');

        return [
            'id' => $post->public_id,
            'campus_id' => $post->campus_id,
            'campus_name' => $post->campus?->name,
            'circle' => $post->circle === null ? null : [
                'id' => $post->circle->public_id,
                'name' => $post->circle->name,
            ],
            'circles' => $post->circles->map(fn (Circle $circle) => [
                'id' => $circle->public_id,
                'name' => $circle->name,
            ])->values()->all(),
            'is_pinned' => $pinnedActive,
            'is_featured' => $featuredActive,
            'circle_pinned_at' => $post->circle_pinned_at?->toDateTimeString(),
            'circle_pinned_until' => $post->circle_pinned_until?->toDateTimeString(),
            'circle_featured_at' => $post->circle_featured_at?->toDateTimeString(),
            'circle_featured_until' => $post->circle_featured_until?->toDateTimeString(),
            'circle_pin_order' => (int) ($post->circle_pin_order ?? 0),
            'author' => $author,
            'title' => $post->title,
            'content' => $post->content,
            'external_video_url' => $publishedVersion?->external_video_url,
            'category_code' => $post->category_code,
            'category_label' => CommunityPost::CATEGORIES[$post->category_code] ?? '经验分享',
            'location_name' => $post->location_name,
            'visibility' => $post->visibility,
            'location_latitude' => $post->location_latitude,
            'location_longitude' => $post->location_longitude,
            'status' => $post->trashed() ? 'deleted' : $post->status,
            'audit_status' => $auditStatus,
            'current_version_no' => $post->current_version_no,
            'published_version_no' => $post->published_version_no,
            'comment_count' => $post->comment_count,
            'like_count' => $post->like_count,
            'liked_by_me' => (bool) ($meta['liked'][$post->id] ?? false),
            'favorite_count' => (int) ($post->favorite_count ?? 0),
            'favorited_by_me' => (bool) ($meta['favorited'][$post->id] ?? false),
            'reward_granted' => $post->reward_granted,
            'attachments' => $this->attachments($post, $post->published_version_no),
            'latest_version' => $latestVersionData,
            'review_reason_code' => $latestVersion?->review_reason_code ?? $post->review_reason_code,
            'review_note' => $latestVersion?->review_note ?? $post->review_note,
            'reviewed_at' => $latestVersion?->reviewed_at,
            'can_edit' => $includeOwnerActions && ! $post->trashed() && $post->status !== 'hidden' && $latestVersion?->review_status !== 'pending',
            'can_delete' => $includeOwnerActions && ! $post->trashed(),
            'published_at' => $post->published_at?->toIso8601String(),
            'created_at' => $post->created_at->toIso8601String(),
            'product' => $this->productData($post),
        ];
    }

    /**
     * 帖子挂载商品的展示数据：快照字段 + 实时可购状态。
     * 商品下架/删除后快照仍返回，available=false 供前端置灰。
     *
     * @return array<string,mixed>|null
     */
    private function productData(CommunityPost $post): ?array
    {
        if ($post->store_product_id === null) {
            return null;
        }
        $product = $post->product;

        return [
            'id' => $product?->public_id,
            'name' => $post->product_name,
            'cover_url' => $post->product_cover_url,
            'price_amount' => $post->product_price_amount,
            'store_id' => $post->product_store_id,
            'store_name' => $post->product_store_name,
            'available' => $product !== null && $product->status === StoreProduct::STATUS_ON_SALE,
        ];
    }

    private function attachments(CommunityPost $post, ?int $versionNo): array
    {
        if ($versionNo === null) {
            return [];
        }

        return DB::table('community_attachments as attachment')
            ->join('community_post_versions as version', 'version.id', '=', 'attachment.community_post_version_id')
            ->join('uploaded_files as file', 'file.id', '=', 'attachment.uploaded_file_id')
            ->where('version.community_post_id', $post->id)
            ->where('version.version_no', $versionNo)
            ->where('file.status', 'clean')
            ->orderBy('attachment.sort_order')
            ->get(['file.public_id as file_id', 'file.public_url', 'attachment.file_type as type'])
            ->map(function ($attachment) use ($post, $versionNo): array {
                $published = $versionNo === $post->published_version_no && $post->status === 'published' && ! $post->trashed();
                $url = null;
                if ($published) {
                    // 已写入公共桶的媒体直接下发 CDN 地址，避免客户端再请求一次 302。
                    $url = filled($attachment->public_url)
                        ? $attachment->public_url
                        : ($post->visibility === 'followers'
                            ? URL::temporarySignedRoute('community.media', now()->addHour(), ['file' => $attachment->file_id])
                            : "/community/media/{$attachment->file_id}");
                }

                return ['file_id' => $attachment->file_id, 'type' => $attachment->type, 'url' => $url];
            })->all();
    }
}
