<?php

namespace App\Modules\CampusAgent\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Auth\Models\UserIdentity;
use App\Modules\CampusAgent\Models\CampusAgentPost;
use App\Modules\CampusAgent\Models\CampusAgentWechatBinding;
use App\Modules\CampusAgent\Services\CampusAgentMomentService;
use App\Modules\Upload\Models\UploadedFile;
use App\Modules\Upload\Services\ControlledUploadDiskResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 校区代理交流板（C 端入口）
 * 仅「后台绑定过公众号 / 小程序 openid 的代理」可访问。所有代理互相可见。
 */
class CampusAgentPostController extends Controller
{
    /** 允许用于识别代理身份的微信登录渠道。 */
    private const IDENTITY_PROVIDERS = ['wechat_mini', 'wechat_oa'];

    /** 列表（所有代理帖，可按“我的”筛选） */
    public function index(Request $request): JsonResponse
    {
        $identity = $this->resolveAgentIdentity($request);
        if ($identity === null) {
            return ApiResponse::error('NOT_CAMPUS_AGENT', '仅校区代理可访问。', 403);
        }

        $data = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:50'],
            'category' => ['nullable', Rule::in(array_keys(CampusAgentPost::CATEGORIES))],
            'mine' => ['nullable', 'boolean'],
        ]);
        $page = $data['page'] ?? 1;
        $size = $data['page_size'] ?? 20;

        $query = CampusAgentPost::query()
            ->where('status', 'published')
            ->with(['author:id,name', 'campus:id,name'])
            ->when($data['category'] ?? null, fn ($q, $c) => $q->where('category_code', $c))
            ->when((bool) ($data['mine'] ?? false), fn ($q) => $q->where('author_admin_id', $identity['admin_user_id']))
            ->orderByDesc('published_at')->orderByDesc('id');

        $total = $query->count();
        $items = $query->forPage($page, $size)->get()
            ->map(fn (CampusAgentPost $p) => $this->data($p, $identity['admin_user_id']));

        return ApiResponse::success([
            'items' => $items,
            'pagination' => ['page' => $page, 'page_size' => $size, 'total' => $total],
            'identity' => $identity,
        ]);
    }

    /** 详情 */
    public function show(Request $request, string $post): JsonResponse
    {
        $identity = $this->resolveAgentIdentity($request);
        if ($identity === null) {
            return ApiResponse::error('NOT_CAMPUS_AGENT', '仅校区代理可访问。', 403);
        }

        $model = CampusAgentPost::query()
            ->with(['author:id,name', 'campus:id,name'])
            ->where('public_id', $post)
            ->first();

        abort_unless($model !== null && $model->status === 'published', 404);
        $model->increment('view_count');

        return ApiResponse::success(['item' => $this->data($model, $identity['admin_user_id'], withContent: true)]);
    }

    /** 发布 */
    public function store(Request $request): JsonResponse
    {
        $identity = $this->resolveAgentIdentity($request);
        if ($identity === null) {
            return ApiResponse::error('NOT_CAMPUS_AGENT', '仅校区代理可发布。', 403);
        }

        $data = $request->validate([
            'title' => ['required', 'string', 'max:140'],
            'content' => ['required', 'string', 'max:5000'],
            'category_code' => ['nullable', Rule::in(array_keys(CampusAgentPost::CATEGORIES))],
            'images' => ['nullable', 'array', 'max:9'],
            'images.*' => ['string', 'max:26', 'distinct'],
        ]);

        $fileIds = $this->validateImages($request->user(), $data['images'] ?? []);
        $campusId = $identity['campus_id'];
        $model = CampusAgentPost::create([
            'author_admin_id' => $identity['admin_user_id'],
            'author_campus_id' => $campusId,
            'title' => $data['title'],
            'content' => $data['content'],
            'images' => $fileIds,
            'category_code' => $data['category_code'] ?? 'notice',
            'status' => 'published',
            'published_at' => now(),
        ]);

        return ApiResponse::success(['item' => $this->data($model, $identity['admin_user_id'], withContent: true)], 201);
    }

    /** 删除（仅作者本人） */
    public function destroy(Request $request, string $post): JsonResponse
    {
        $identity = $this->resolveAgentIdentity($request);
        if ($identity === null) {
            return ApiResponse::error('NOT_CAMPUS_AGENT', '仅校区代理可操作。', 403);
        }

        $model = CampusAgentPost::where('public_id', $post)->first();
        abort_unless($model !== null, 404);
        abort_unless($model->author_admin_id === $identity['admin_user_id'], 403, '仅作者可删除。');
        $model->delete();

        return ApiResponse::success(['deleted' => true]);
    }

    /** 把作者本人的帖子发布到平台统一配置的朋友圈账号。 */
    public function shareMoment(Request $request, string $post, CampusAgentMomentService $moments): JsonResponse
    {
        $identity = $this->resolveAgentIdentity($request);
        if ($identity === null) {
            return ApiResponse::error('NOT_CAMPUS_AGENT', '仅校区代理可操作。', 403);
        }

        $model = CampusAgentPost::query()->where('public_id', $post)->first();
        abort_unless($model !== null && $model->status === 'published', 404);
        if ($model->author_admin_id !== $identity['admin_user_id']) {
            return ApiResponse::error('NOT_POST_AUTHOR', '仅作者本人可以发圈。', 403);
        }

        $key = (string) $request->header('Idempotency-Key');
        if (strlen($key) < 12 || strlen($key) > 200) {
            throw ValidationException::withMessages(['idempotency_key' => 'Idempotency-Key 长度必须为 12 至 200 个字符。']);
        }

        return ApiResponse::success($moments->share($model, $key), 200, '朋友圈发布请求已提交，请在微信中确认。');
    }

    /** 公开读取帖子图片，供 XP 设备拉取发圈配图。 */
    public function media(string $post, UploadedFile $file, ControlledUploadDiskResolver $disks): StreamedResponse
    {
        $model = CampusAgentPost::query()->where('public_id', $post)->first();
        abort_unless($model !== null && $model->status === 'published', 404);
        abort_unless(in_array($file->public_id, (array) ($model->images ?? []), true), 404);
        abort_unless($file->purpose === 'campus_agent_post' && $file->status === 'clean', 404);
        abort_unless($disks->disk($file->disk)->exists($file->quarantine_path), 404);

        return response()->stream(function () use ($file, $disks): void {
            $stream = $disks->disk($file->disk)->readStream($file->quarantine_path);
            if (is_resource($stream)) {
                fpassthru($stream);
                fclose($stream);
            }
        }, 200, [
            'Content-Type' => $file->detected_mime ?? $file->declared_mime,
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'public, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * 把 C 端 User（公众号 / 小程序登录）解析为代理身份。
     * 通过 auth_identities 找到该 user 的微信 openid，再按渠道匹配绑定表。
     *
     * @return array{admin_user_id:int, campus_id:?int, nickname:?string}|null
     */
    private function resolveAgentIdentity(Request $request): ?array
    {
        /** @var User|null $user */
        $user = $request->user();
        if ($user === null) {
            return null;
        }

        // 必须走 UserIdentity 模型查询：provider_user_value 在模型里 encrypted cast，
        // 用 DB::table 拿到的是密文，无法和绑定表里的 openid_hash 匹配。
        $identities = UserIdentity::query()
            ->where('user_id', $user->id)
            ->whereIn('provider', self::IDENTITY_PROVIDERS)
            ->orderByDesc('last_login_at')
            ->get();

        foreach ($identities as $identity) {
            $openid = trim((string) ($identity->provider_user_value ?? ''));
            if ($openid === '') {
                continue;
            }
            $binding = CampusAgentWechatBinding::query()
                ->where('app_id', $identity->provider)
                ->where('openid_hash', CampusAgentWechatBinding::hashOpenid($openid))
                ->with(['adminUser:id,name'])
                ->first();
            if ($binding === null) {
                continue;
            }

            // 取代理主校区
            $campusId = DB::table('admin_user_campus')
                ->where('admin_user_id', $binding->admin_user_id)
                ->where('is_primary', true)
                ->value('campus_id');

            if ($campusId === null) {
                $campusId = DB::table('admin_user_campus')
                    ->where('admin_user_id', $binding->admin_user_id)
                    ->value('campus_id');
            }

            $binding->update(['last_used_at' => now()]);

            return [
                'admin_user_id' => $binding->admin_user_id,
                'campus_id' => $campusId !== null ? (int) $campusId : null,
                'nickname' => $binding->nickname_snapshot ?? $binding->adminUser?->name,
            ];
        }

        return null;
    }

    /** @param array<int, string> $fileIds @return array<int, string> */
    private function validateImages(?User $user, array $fileIds): array
    {
        $fileIds = array_values(array_unique(array_map('strval', $fileIds)));
        if ($fileIds === []) {
            return [];
        }
        if ($user === null) {
            throw ValidationException::withMessages(['images' => ['请先登录后再上传图片。']]);
        }

        $files = UploadedFile::query()->whereIn('public_id', $fileIds)->get();
        $valid = $files->count() === count($fileIds)
            && ! $files->contains(fn (UploadedFile $file): bool => (int) $file->owner_user_id !== (int) $user->id
                || $file->purpose !== 'campus_agent_post'
                || $file->status !== 'clean'
                || ! str_starts_with((string) $file->detected_mime, 'image/'));
        if (! $valid) {
            throw ValidationException::withMessages(['images' => ['图片必须由当前账号上传、用途为代理帖子且已通过安全扫描。']]);
        }

        return $fileIds;
    }

    /** @return array<int, string> */
    private function imageUrls(CampusAgentPost $post): array
    {
        $base = rtrim((string) config('app.url'), '/');

        return array_map(
            fn (string $fileId): string => $base.'/api/v1/campus-agent/posts/'.$post->public_id.'/images/'.$fileId,
            array_values((array) ($post->images ?? [])),
        );
    }

    private function data(CampusAgentPost $post, int $viewerAdminId, bool $withContent = false): array
    {
        $campusName = $post->campus?->name;
        $authorName = $post->author?->name ?? '校区代理';
        $isMine = $post->author_admin_id === $viewerAdminId;
        $out = [
            'public_id' => $post->public_id,
            'title' => $post->title,
            'category_code' => $post->category_code,
            'category_label' => CampusAgentPost::CATEGORIES[$post->category_code] ?? $post->category_code,
            'author_name' => $authorName,
            'campus_name' => $campusName,
            'view_count' => $post->view_count,
            'like_count' => $post->like_count,
            'comment_count' => $post->comment_count,
            'published_at' => optional($post->published_at)->toIso8601String(),
            'images' => $this->imageUrls($post),
            'moment_status' => $post->moment_status,
            'moment_shared_at' => optional($post->moment_shared_at)->toIso8601String(),
            'moment_sns_id' => $post->moment_sns_id,
            'is_mine' => $isMine,
        ];
        if ($isMine) {
            $out['moment_error'] = $post->moment_error;
        }
        if ($withContent) {
            $out['content'] = $post->content;
        }

        return $out;
    }
}
