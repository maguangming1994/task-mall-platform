<?php

namespace App\Modules\Circle\Services;

use App\Modules\Circle\Models\Circle;
use App\Modules\Circle\Models\CirclePageDecoration;
use App\Modules\Settings\Services\PageDecorationService;
use Illuminate\Support\Facades\DB;

/**
 * 圈子 DIY 装修：复用平台装修组件协议，按圈子 + 页面独立存储。
 *
 * 页面键与圈子壳一级页一致：home / posts / tasks / courses / mine。
 * 未启用或没有任何有效区块时，用户端回落圈子默认布局。
 */
class CircleDecorationService
{
    public const PAGE_KEYS = ['home', 'posts', 'tasks', 'courses', 'mine'];

    private const PAGE_LABELS = [
        'home' => '圈首页',
        'posts' => '动态',
        'tasks' => '任务',
        'courses' => '课程',
        'mine' => '我的',
    ];

    /** @return array<int, array{key:string,label:string}> */
    public function pageTypes(): array
    {
        return collect(self::PAGE_KEYS)->map(fn (string $key): array => [
            'key' => $key,
            'label' => self::PAGE_LABELS[$key],
        ])->values()->all();
    }

    /**
     * 后台读取：返回全部一级页的装修内容与启用状态。
     *
     * @return array{pages: array<string, array<string, mixed>>, enabled: array<string, bool>}
     */
    public function overview(Circle $circle): array
    {
        $stored = CirclePageDecoration::query()
            ->where('circle_id', $circle->id)
            ->get()
            ->keyBy('page_key');

        $pages = [];
        $enabled = [];
        foreach (self::PAGE_KEYS as $key) {
            $row = $stored->get($key);
            $pages[$key] = $this->normalizePage(is_array($row?->page) ? $row->page : []);
            $enabled[$key] = (bool) ($row?->is_enabled ?? false);
        }

        return ['pages' => $pages, 'enabled' => $enabled];
    }

    /**
     * 用户端读取：只下发已启用且存在有效区块的页面。
     *
     * @return array<string, array<string, mixed>>
     */
    public function enabledPages(Circle $circle): array
    {
        $overview = $this->overview($circle);
        $result = [];
        foreach (self::PAGE_KEYS as $key) {
            if (! $overview['enabled'][$key]) {
                continue;
            }
            if (! $this->hasVisibleSection($overview['pages'][$key])) {
                continue;
            }
            $result[$key] = $overview['pages'][$key];
        }

        return $result;
    }

    /** 用户端单页读取；未启用时返回 null。 */
    public function page(Circle $circle, string $pageKey): ?array
    {
        return $this->enabledPages($circle)[$pageKey] ?? null;
    }

    /**
     * 全量保存 5 个页面；未提交的页面保持原状。
     *
     * @param  array<string, mixed>  $pages
     * @param  array<string, mixed>  $enabled
     */
    public function save(Circle $circle, array $pages, array $enabled, ?int $adminId): void
    {
        DB::transaction(function () use ($circle, $pages, $enabled, $adminId): void {
            foreach (self::PAGE_KEYS as $key) {
                if (! array_key_exists($key, $pages) && ! array_key_exists($key, $enabled)) {
                    continue;
                }
                $normalized = $this->normalizePage(is_array($pages[$key] ?? null) ? $pages[$key] : []);
                $isEnabled = (bool) ($enabled[$key] ?? false) && $this->hasVisibleSection($normalized);

                CirclePageDecoration::query()->updateOrCreate(
                    ['circle_id' => $circle->id, 'page_key' => $key],
                    [
                        'page' => $normalized,
                        'is_enabled' => $isEnabled,
                        'updated_by_admin_id' => $adminId,
                    ],
                );
            }
        });
    }

    /** 清空某个圈子的全部 DIY 装修，用户端立即回落默认布局。 */
    public function reset(Circle $circle): void
    {
        CirclePageDecoration::query()->where('circle_id', $circle->id)->delete();
    }

    /**
     * 与平台装修页面保持同一数据形状，并复用区块清洗规则。
     *
     * @param  array<string, mixed>  $value
     * @return array<string, mixed>
     */
    private function normalizePage(array $value): array
    {
        $sections = is_array($value['sections'] ?? null) && array_is_list($value['sections'])
            ? $value['sections']
            : [];

        return [
            'name' => is_string($value['name'] ?? null) ? $value['name'] : '',
            'title' => is_string($value['title'] ?? null) ? $value['title'] : '',
            'description' => is_string($value['description'] ?? null) ? $value['description'] : '',
            'cover_url' => is_string($value['cover_url'] ?? null) ? $value['cover_url'] : '',
            'background_color' => is_string($value['background_color'] ?? null) ? $value['background_color'] : '',
            'background_url' => is_string($value['background_url'] ?? null) ? $value['background_url'] : '',
            'style_version' => ($value['style_version'] ?? 'v1') === 'v2' ? 'v2' : 'v1',
            'sections' => PageDecorationService::sanitizeSections($sections),
        ];
    }

    /** @param array<string, mixed> $page */
    private function hasVisibleSection(array $page): bool
    {
        $sections = is_array($page['sections'] ?? null) ? $page['sections'] : [];

        return collect($sections)->contains(fn ($section) => is_array($section) && ($section['enabled'] ?? true) !== false);
    }
}
