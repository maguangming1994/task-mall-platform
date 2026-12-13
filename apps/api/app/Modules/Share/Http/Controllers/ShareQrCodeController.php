<?php

namespace App\Modules\Share\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Circle\Models\Circle;
use App\Modules\Circle\Models\CircleMember;
use App\Modules\Community\Models\CommunityPost;
use App\Modules\Community\Models\ShortLink;
use App\Modules\Material\Models\Material;
use App\Modules\Product\Models\Product;
use App\Modules\SecondHand\Models\SecondHandItem;
use App\Modules\Share\Services\MiniProgramCodeService;
use App\Modules\Store\Models\Store;
use App\Modules\Store\Models\StoreProduct;
use App\Modules\Task\Models\Task;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 分享二维码：海报二维码优先返回微信小程序码，小程序未上线时回退 H5 链接。
 *
 * 公开接口：分享落地页可能未登录，因此不要求登录态；target 使用 public_id，避免暴露自增 ID。
 * 例外：圈子口令分享仅圈主/管理员可用（需登录态），避免公开接口泄露入圈口令。
 */
class ShareQrCodeController extends Controller
{
    private const TARGETS = ['community_post', 'task', 'product', 'store', 'store_product', 'material', 'second_hand', 'referral', 'circle'];

    public function __construct(private readonly MiniProgramCodeService $codes) {}

    /**
     * 返回二维码决策：mode=mini 时给出小程序码图片地址，mode=h5 时给出 H5 链接。
     */
    public function show(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $target = $this->resolve($data['type'], $data['id'], $data['share_token'], $request->user());
        if ($target === null) {
            return ApiResponse::error('SHARE_TARGET_NOT_FOUND', '分享内容不存在或已下架。', 404);
        }

        $png = $this->codes->png($target['path']);
        if ($png === null) {
            return ApiResponse::success([
                'mode' => 'h5',
                'image_url' => null,
                'image_base64' => null,
                'link' => $target['h5'],
            ]);
        }

        return ApiResponse::success([
            'mode' => 'mini',
            'image_url' => $this->imageUrl($data['type'], $data['id'], $data['share_token']),
            // H5 直接使用 base64 绘制，避免跨域图片污染画布导致海报无法导出；
            // 小程序端直接用图片地址，避免每次预取都多传一份 base64。
            'image_base64' => $request->header('X-Client-Platform') === 'wechat-mini'
                ? null
                : 'data:image/png;base64,'.base64_encode($png),
            'link' => $target['h5'],
        ]);
    }

    /** 输出小程序码 PNG；小程序不可用时 404，前端回退到 H5 二维码。 */
    public function image(Request $request): Response
    {
        $data = $this->validated($request);
        // 圈子口令属于圈主权限，二维码图片接口不带登录态，直接拒绝由前端回退 H5 链接二维码。
        $target = $this->resolve($data['type'], $data['id'], $data['share_token'], null);
        $png = $target === null ? null : $this->codes->png($target['path']);
        if ($png === null) {
            abort(404, '小程序码暂不可用');
        }

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=2592000',
            // 允许 H5 画布跨域绘制图片后导出海报
            'Access-Control-Allow-Origin' => '*',
        ]);
    }

    /** @return array{type:string,id:string,share_token:?string} */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'type' => ['required', 'string', 'in:'.implode(',', self::TARGETS)],
            'id' => ['required', 'string', 'max:64'],
            'share_token' => ['sometimes', 'nullable', 'string', 'max:128'],
        ]);

        return [
            'type' => (string) $data['type'],
            'id' => trim((string) $data['id']),
            'share_token' => isset($data['share_token']) ? trim((string) $data['share_token']) : null,
        ];
    }

    /** @return array{path:string,h5:string}|null */
    private function resolve(string $type, string $id, ?string $shareToken = null, ?User $user = null): ?array
    {
        if ($id === '') {
            return null;
        }
        $h5Base = $this->h5Base();

        return match ($type) {
            'community_post' => $this->communityPost($id, $h5Base),
            'task' => Task::query()->where('public_id', $id)->exists()
                ? $this->page('/pages/task-detail/index', $id, $h5Base)
                : null,
            'product' => Product::query()->where('public_id', $id)->exists()
                ? $this->page('/pages/product-detail/index', $id, $h5Base, $shareToken)
                : null,
            'store' => Store::query()->where('public_id', $id)->where('status', Store::STATUS_ACTIVE)->exists()
                ? $this->page('/pages-store/store-home', $id, $h5Base)
                : null,
            'store_product' => StoreProduct::query()->where('public_id', $id)->exists()
                ? $this->page('/pages-store/product', $id, $h5Base, $shareToken)
                : null,
            'material' => Material::query()->where('public_id', $id)->exists()
                ? $this->page('/pages/material-detail/index', $id, $h5Base)
                : null,
            'second_hand' => SecondHandItem::query()->where('public_id', $id)->exists()
                ? $this->page('/pages/second-hand-detail/index', $id, $h5Base)
                : null,
            // 邀请码本身不落库（由用户 public_id 派生），这里仅做格式校验
            'referral' => preg_match('/^[A-Za-z0-9]{4,32}$/', $id) === 1
                ? $this->referral($id, $h5Base)
                : null,
            'circle' => $this->circle($id, $h5Base, $user),
            default => null,
        };
    }

    /** @return array{path:string,h5:string}|null */
    private function communityPost(string $publicId, string $h5Base): ?array
    {
        $post = CommunityPost::query()->where('public_id', $publicId)->first();
        if ($post === null) {
            return null;
        }
        // 帖子沿用短链：不暴露自增 ID，并可在短链表统计点击
        $link = ShortLink::ensureFor('community_post', (int) $post->id);
        $h5 = rtrim((string) config('app.url'), '/').'/s/'.$link->code;

        return ['path' => '/pages/community-detail/index?id='.rawurlencode($publicId), 'h5' => $h5];
    }

    /** @return array{path:string,h5:string} */
    private function page(string $page, string $publicId, string $h5Base, ?string $shareToken = null): array
    {
        $query = ['id' => $publicId];
        if ($shareToken !== null && $shareToken !== '') {
            $query['share_token'] = $shareToken;
        }
        $queryString = http_build_query($query);

        return [
            'path' => $page.'?'.$queryString,
            'h5' => $h5Base.'/#'.$page.'?'.$queryString,
        ];
    }

    /**
     * 圈子口令分享：仅圈主与管理员可生成，避免公开接口泄露入圈口令。
     *
     * @return array{path:string,h5:string}|null
     */
    private function circle(string $publicId, string $h5Base, ?User $user): ?array
    {
        if ($user === null) {
            return null;
        }
        $circle = Circle::query()
            ->where('public_id', $publicId)
            ->where('is_published', true)
            ->first();
        if ($circle === null || ! $circle->isCodeUsable()) {
            return null;
        }
        $isManager = CircleMember::query()
            ->where('circle_id', $circle->id)
            ->where('user_id', $user->id)
            ->where('status', CircleMember::STATUS_ACTIVE)
            ->whereIn('role', [CircleMember::ROLE_OWNER, CircleMember::ROLE_ADMIN])
            ->exists();
        if (! $isManager) {
            return null;
        }

        $path = '/pages-circle/join/index?code='.rawurlencode(strtoupper((string) $circle->join_code));

        return ['path' => $path, 'h5' => $h5Base.'/#'.$path];
    }

    /** @return array{path:string,h5:string} */
    private function referral(string $code, string $h5Base): array
    {
        $normalized = strtoupper($code);
        $query = '?referral_code='.rawurlencode($normalized);

        return [
            'path' => '/pages/referrals/index'.$query,
            'h5' => $h5Base.'/#/pages/referrals/index'.$query,
        ];
    }

    private function h5Base(): string
    {
        $base = rtrim((string) config('app.user_h5_url'), '/');

        return $base !== '' ? $base : rtrim((string) config('app.url'), '/');
    }

    private function imageUrl(string $type, string $id, ?string $shareToken = null): string
    {
        return rtrim((string) config('app.url'), '/').'/api/v1/share/qrcode/image?'
            .http_build_query(array_filter(['type' => $type, 'id' => $id, 'share_token' => $shareToken], fn ($value) => $value !== null && $value !== ''));
    }
}
