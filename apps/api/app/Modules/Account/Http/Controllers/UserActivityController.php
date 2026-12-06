<?php

namespace App\Modules\Account\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Account\Models\UserBrowseHistory;
use App\Modules\Community\Models\CommunityPost;
use App\Modules\Community\Models\CommunityPostFavorite;
use App\Modules\Product\Models\Product;
use App\Modules\Product\Models\ProductFavorite;
use App\Modules\Product\Services\ProductCatalogService;
use App\Modules\SecondHand\Models\SecondHandFavorite;
use App\Modules\SecondHand\Models\SecondHandItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * 个人中心「收藏 / 浏览足迹」：商品、闲置与社区帖子统一入口，列表按类型分开返回。
 */
class UserActivityController extends Controller
{
    private const TYPES = ['product', 'second_hand', 'post'];

    public function recordView(Request $request): JsonResponse
    {
        $data = $request->validate([
            'target_type' => ['required', Rule::in(self::TYPES)],
            'target_id' => ['required', 'string', 'size:26'],
        ]);
        $exists = match ($data['target_type']) {
            'product' => Product::query()->where('public_id', $data['target_id'])->where('status', 'on_sale')->exists(),
            'second_hand' => SecondHandItem::query()->withoutGlobalScope('campus_context')
                ->where('public_id', $data['target_id'])->whereIn('status', ['on_sale', 'reserved', 'sold'])->exists(),
            'post' => CommunityPost::query()->withoutGlobalScope('campus_context')
                ->where('public_id', $data['target_id'])->where('status', 'published')->exists(),
        };
        abort_unless($exists, 404);

        UserBrowseHistory::query()->updateOrCreate(
            [
                'user_id' => $request->user()->id,
                'target_type' => $data['target_type'],
                'target_public_id' => $data['target_id'],
            ],
            ['viewed_at' => now()],
        );

        return ApiResponse::success(['recorded' => true]);
    }

    public function history(Request $request, ProductCatalogService $catalog): JsonResponse
    {
        [$type, $page, $size] = $this->listParams($request);
        $query = UserBrowseHistory::query()->where('user_id', $request->user()->id)->where('target_type', $type);
        $total = $query->count();
        $rows = $query->orderByDesc('viewed_at')->orderByDesc('id')->forPage($page, $size)->get();

        $items = match ($type) {
            'product' => $this->productCards($rows->pluck('target_public_id')->all(), $catalog),
            'second_hand' => $this->secondHandCards($rows->pluck('target_public_id')->all()),
            'post' => $this->postCards($rows->pluck('target_public_id')->all()),
        };

        return ApiResponse::success([
            'items' => $items,
            'pagination' => ['page' => $page, 'page_size' => $size, 'total' => $total],
        ]);
    }

    public function favorites(Request $request, ProductCatalogService $catalog): JsonResponse
    {
        [$type, $page, $size] = $this->listParams($request);
        /** @var User $user */ $user = $request->user();

        if ($type === 'product') {
            $query = ProductFavorite::query()->where('user_id', $user->id);
            $total = $query->count();
            $favorites = $query->latest('id')->forPage($page, $size)->get();
            $products = Product::query()
                ->whereIn('id', $favorites->pluck('product_id')->all())
                ->where('status', 'on_sale')
                ->with('category')
                ->get()
                ->keyBy('id');
            $items = $favorites
                ->map(fn (ProductFavorite $favorite) => $products->get($favorite->product_id))
                ->filter()
                ->map(fn (Product $product) => $catalog->presentCard($product))
                ->values()
                ->all();
        } elseif ($type === 'second_hand') {
            $query = SecondHandFavorite::query()->where('user_id', $user->id);
            $total = $query->count();
            $favorites = $query->latest('id')->forPage($page, $size)->get();
            $itemIds = $favorites->pluck('second_hand_item_id')->all();
            $publicIds = SecondHandItem::query()->whereIn('id', $itemIds)->pluck('public_id', 'id');
            $items = $this->secondHandCards(
                collect($itemIds)->map(fn (int $id) => $publicIds[$id] ?? null)->filter()->values()->all()
            );
        } else {
            $query = CommunityPostFavorite::query()->where('user_id', $user->id);
            $total = $query->count();
            $favorites = $query->latest('id')->forPage($page, $size)->get();
            $posts = CommunityPost::query()
                ->withoutGlobalScope('campus_context')
                ->whereIn('id', $favorites->pluck('community_post_id')->all())
                ->where('status', 'published')
                ->get()
                ->keyBy('id');
            $items = $this->postCards(
                $favorites
                    ->map(fn (CommunityPostFavorite $favorite) => $posts->get($favorite->community_post_id))
                    ->filter()
                    ->pluck('public_id')
                    ->all()
            );
        }

        return ApiResponse::success([
            'items' => $items,
            'pagination' => ['page' => $page, 'page_size' => $size, 'total' => $total],
        ]);
    }

    /** @return array{0: string, 1: int, 2: int} */
    private function listParams(Request $request): array
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(self::TYPES)],
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        return [$data['type'], (int) ($data['page'] ?? 1), (int) ($data['page_size'] ?? 20)];
    }

    /** @param array<int, string> $publicIds */
    private function productCards(array $publicIds, ProductCatalogService $catalog): array
    {
        if ($publicIds === []) {
            return [];
        }
        $products = Product::query()
            ->whereIn('public_id', $publicIds)
            ->where('status', 'on_sale')
            ->with('category')
            ->get()
            ->keyBy('public_id');

        return collect($publicIds)
            ->map(fn (string $id) => $products->get($id))
            ->filter()
            ->map(fn (Product $product) => $catalog->presentCard($product))
            ->values()
            ->all();
    }

    /** @param array<int, string> $publicIds */
    private function secondHandCards(array $publicIds): array
    {
        if ($publicIds === []) {
            return [];
        }
        $items = SecondHandItem::query()
            ->withoutGlobalScope('campus_context')
            ->whereIn('public_id', $publicIds)
            ->whereIn('status', ['on_sale', 'reserved', 'sold'])
            ->get()
            ->keyBy('public_id');

        return collect($publicIds)
            ->map(fn (string $id) => $items->get($id))
            ->filter()
            ->map(fn (SecondHandItem $item) => [
                'id' => $item->public_id,
                'title' => $item->title,
                'cover' => $item->cover_file_public_id,
                'price' => round($item->price / 100, 2),
                'status' => $item->status,
            ])
            ->values()
            ->all();
    }

    /** @param array<int, string> $publicIds */
    private function postCards(array $publicIds): array
    {
        if ($publicIds === []) {
            return [];
        }
        $posts = CommunityPost::query()
            ->withoutGlobalScope('campus_context')
            ->whereIn('public_id', $publicIds)
            ->where('status', 'published')
            ->get()
            ->keyBy('public_id');
        $authors = User::query()
            ->whereIn('id', $posts->pluck('user_id')->unique()->all())
            ->pluck('nickname', 'id');

        return collect($publicIds)
            ->map(fn (string $id) => $posts->get($id))
            ->filter()
            ->map(fn (CommunityPost $post) => [
                'id' => $post->public_id,
                'title' => $post->title,
                'excerpt' => mb_substr(trim(strip_tags((string) $post->content)), 0, 80),
                'category' => CommunityPost::CATEGORIES[$post->category_code] ?? '校园动态',
                'author' => (string) ($authors[$post->user_id] ?? '校园伙伴'),
                'published_at' => $post->published_at?->toIso8601String(),
            ])
            ->values()
            ->all();
    }
}
