<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminPageFavorite;
use App\Modules\Admin\Models\AdminUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminPageFavoriteController extends Controller
{
    /** 当前管理员收藏的页面列表。 */
    public function index(Request $request): JsonResponse
    {
        /** @var AdminUser $admin */
        $admin = $request->user();

        $items = $admin->pageFavorites
            ->map(fn (AdminPageFavorite $favorite): array => $this->present($favorite))
            ->values()
            ->all();

        return ApiResponse::success(['items' => $items]);
    }

    /** 收藏页面；同一页面重复收藏为幂等。 */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'page_path' => ['required', 'string', 'starts_with:/', 'max:200'],
            'page_title' => ['nullable', 'string', 'max:120'],
        ]);

        /** @var AdminUser $admin */
        $admin = $request->user();

        $favorite = $admin->pageFavorites()->firstOrCreate(
            ['page_path' => $data['page_path']],
            ['page_title' => $data['page_title'] ?? null],
        );

        // 已存在则刷新标题快照，保证侧边栏展示与当前路由标题一致。
        if (! $favorite->wasRecentlyCreated && array_key_exists('page_title', $data)) {
            $favorite->forceFill(['page_title' => $data['page_title'] ?? null])->save();
            $favorite->refresh();
        }

        return ApiResponse::success($this->present($favorite), $favorite->wasRecentlyCreated ? 201 : 200);
    }

    /** 取消收藏；传入的 page_path 不属于当前管理员时静默成功。 */
    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate([
            'page_path' => ['required', 'string', 'max:200'],
        ]);

        /** @var AdminUser $admin */
        $admin = $request->user();

        $admin->pageFavorites()->where('page_path', $data['page_path'])->delete();

        return ApiResponse::success(null, 200, '已取消收藏');
    }

    /**
     * @return array{page_path:string,page_title:string|null,created_at:string|null}
     */
    private function present(AdminPageFavorite $favorite): array
    {
        return [
            'page_path' => $favorite->page_path,
            'page_title' => $favorite->page_title,
            'created_at' => $favorite->created_at?->toIso8601String(),
        ];
    }
}
