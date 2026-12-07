<?php

namespace App\Modules\Store\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Store\Http\Controllers\Concerns\ResolvesStoreContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StoreManagerHomeController extends Controller
{
    use ResolvesStoreContext;

    /** 门店主页装修区块：横幅与公告，按数组顺序展示。 */
    public function show(Request $request): JsonResponse
    {
        return ApiResponse::success([
            'sections' => $this->currentStore($request)->home_sections ?? [],
            'types' => [
                ['value' => 'banner', 'label' => '图片横幅'],
                ['value' => 'notice', 'label' => '文字公告'],
            ],
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $this->assertCanManage($request);
        $data = $request->validate([
            'sections' => ['present', 'array', 'max:10'],
            'sections.*.type' => ['required', 'in:banner,notice'],
            'sections.*.title' => ['nullable', 'string', 'max:60'],
            'sections.*.image_url' => ['nullable', 'url:http,https', 'max:1500'],
            'sections.*.link_url' => ['nullable', 'string', 'max:500'],
            'sections.*.enabled' => ['nullable', 'boolean'],
        ]);
        $sections = collect($data['sections'])->map(fn (array $section): array => [
            'type' => $section['type'],
            'title' => isset($section['title']) ? trim((string) $section['title']) : null,
            'image_url' => $section['image_url'] ?? null,
            'link_url' => $section['link_url'] ?? null,
            'enabled' => (bool) ($section['enabled'] ?? true),
        ])->values()->all();
        $store = $this->currentStore($request);
        $store->update(['home_sections' => $sections]);

        return ApiResponse::success(['sections' => $store->fresh()->home_sections ?? []], 200, '门店主页已保存。');
    }
}
