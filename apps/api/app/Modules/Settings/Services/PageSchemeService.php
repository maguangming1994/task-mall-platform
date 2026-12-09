<?php

namespace App\Modules\Settings\Services;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Campus\Models\Campus;
use App\Modules\Settings\Exceptions\SettingException;
use App\Modules\Settings\Models\SystemSettingDefinition;
use App\Modules\Settings\Models\SystemSettingDraft;
use Illuminate\Support\Str;

/**
 * 页面装修方案：同一页面可按学校（校区）保存多套方案，并按渠道选择生效。
 *
 * - scheme.campus_id 为 null 表示全站方案，非空表示只对指定学校生效；
 * - 生效指针按「区域 → 页面 → 渠道」存储（区域 all 或校区数据库 ID）；
 * - 公众号渠道的全站方案会镜像写入 decoration.pages，保持老逻辑零改动；
 * - 小程序渠道不走镜像，读取时按 miniapp 指针覆盖对应页面；
 * - 学校方案不镜像，由公开接口按用户所在学校 + 当前渠道覆盖页面，未配置则回落到全站。
 */
class PageSchemeService
{
    public const SETTING_KEY = 'decoration.schemes';

    public const CHANNELS = ['h5', 'miniapp'];

    public const SCHEMA_VERSION = 2;

    /** 允许创建方案的页面类型：标准页面 + 可自由装修的自定义页面。 */
    public const CUSTOM_PAGE_KEY = 'custom';

    public const SCHEME_PAGE_KEYS = [
        'home', 'community', 'discover', 'message', 'mall', 'account', 'custom',
    ];

    /** 全站（未绑定学校）作用域键。 */
    public const ALL_SCOPE = 'all';

    private const PAGE_LABELS = [
        'home' => '首页',
        'community' => '社区',
        'discover' => '发现',
        'message' => '消息',
        'mall' => '商城',
        'account' => '我的',
        'custom' => '自定义页面',
    ];

    public function __construct(
        private readonly SystemSettingService $settings,
        private readonly PageDecorationService $pages,
    ) {}

    /** @return array<string, mixed> */
    public function overview(): array
    {
        $resolved = $this->settings->read(self::SETTING_KEY);
        $stored = $this->normalize($resolved['value']);
        $storedIds = array_column($stored['schemes'], 'id');
        $config = $this->ensureScopes($this->withDefaults($stored));
        $campusNames = $this->campusNames($config['schemes']);

        return [
            'schema_version' => $config['schema_version'],
            'pages' => $config['pages'],
            'schemes' => array_map(
                function (array $scheme) use ($storedIds, $config, $campusNames): array {
                    $scope = $this->scopeKey($scheme);

                    return [
                        ...$scheme,
                        'derived' => ! in_array($scheme['id'], $storedIds, true),
                        'campus_name' => $scheme['campus_id'] === null ? null : ($campusNames[$scheme['campus_id']] ?? null),
                        // 小程序自定义页面路径：可在装修跳转、公众号菜单等位置直接复制使用。
                        'mini_path' => 'pages/decoration/index?id='.$scheme['id'],
                        'active' => [
                            'h5' => ($config['pages'][$scope][$scheme['page_key']]['h5'] ?? null) === $scheme['id'],
                            'miniapp' => ($config['pages'][$scope][$scheme['page_key']]['miniapp'] ?? null) === $scheme['id'],
                        ],
                    ];
                },
                $config['schemes'],
            ),
            'page_types' => collect(self::SCHEME_PAGE_KEYS)->map(fn (string $key): array => [
                'key' => $key,
                'label' => self::PAGE_LABELS[$key] ?? $key,
            ])->values()->all(),
            'channels' => [
                ['key' => 'h5', 'label' => '公众号', 'effective' => true],
                ['key' => 'miniapp', 'label' => '小程序', 'effective' => true],
            ],
            'version' => $resolved['version'],
        ];
    }

    /**
     * 用户端读取：全站已发布页面 + 当前渠道已生效的方案覆盖。
     *
     * 公众号：全站方案由镜像写入 decoration.pages，这里只叠加学校方案；
     * 小程序：没有镜像渠道，先叠加全站 miniapp 方案，再叠加学校 miniapp 方案。
     *
     * @return array<string, mixed>
     */
    public function resolve(?int $campusId, string $channel = 'h5'): array
    {
        $channel = in_array($channel, self::CHANNELS, true) ? $channel : 'h5';
        $published = $this->pages->published();
        $config = $this->storedConfig();

        if ($channel === 'miniapp') {
            $published = $this->applyScopedSchemes($published, $config, self::ALL_SCOPE, $channel);
        }
        if ($campusId === null || $campusId <= 0) {
            return $published;
        }

        return $this->applyScopedSchemes($published, $config, (string) $campusId, $channel);
    }

    /**
     * 用户端按方案 ID 读取装修页面，供小程序通用 DIY 页面渲染。
     * 返回 null 表示方案不存在（含默认派生方案）。
     *
     * @return array<string, mixed>|null
     */
    public function page(string $id): ?array
    {
        $config = $this->ensureScopes($this->withDefaults($this->storedConfig()));
        $scheme = $this->findScheme($config, $id);
        if ($scheme === null) {
            return null;
        }

        return [
            'id' => (string) $scheme['id'],
            'name' => (string) ($scheme['name'] ?? ''),
            'page_key' => (string) ($scheme['page_key'] ?? ''),
            'campus_id' => $scheme['campus_id'] ?? null,
            'page' => $this->normalizePage($scheme['page'] ?? []),
        ];
    }

    /**
     * 把指定区域、指定渠道下已启用的方案覆盖到页面配置上，未配置的页面保持原样。
     *
     * @param  array<string, mixed>  $published
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    private function applyScopedSchemes(array $published, array $config, string $scope, string $channel): array
    {
        foreach (PageDecorationService::PAGES as $pageKey) {
            $schemeId = $config['pages'][$scope][$pageKey][$channel] ?? null;
            if (! is_string($schemeId) || $schemeId === '') {
                continue;
            }
            $scheme = $this->findScheme($config, $schemeId);
            if ($scheme === null || $scheme['page_key'] !== $pageKey) {
                continue;
            }
            $published['pages'][$pageKey] = $this->normalizePage($scheme['page']);
        }

        return $published;
    }

    /** 读取已落库的单个方案，用于代理越权校验。 @return array<string, mixed>|null */
    public function find(string $id): ?array
    {
        return $this->findScheme($this->storedConfig(), $id);
    }

    /** @return array<string, mixed> */
    public function create(string $name, string $pageKey, ?int $campusId, AdminUser $actor): array
    {
        return $this->createWithPage($name, $pageKey, $campusId, $this->basePageFor($pageKey, $campusId), $actor);
    }

    /**
     * 使用指定页面内容创建方案：模板库套用时直接写入模板页面，而不是复制当前线上页面。
     *
     * @param  array<string, mixed>  $page
     * @return array<string, mixed>
     */
    public function createWithPage(string $name, string $pageKey, ?int $campusId, array $page, AdminUser $actor): array
    {
        $config = $this->materialized();
        $scheme = [
            'id' => 'sch-'.strtolower((string) Str::ulid()),
            'name' => $name,
            'page_key' => $pageKey,
            'campus_id' => $campusId,
            'page' => $this->normalizePage($page),
            'created_at' => now()->toIso8601String(),
            'updated_at' => now()->toIso8601String(),
        ];
        $config['schemes'][] = $scheme;
        $this->persist($config, $actor, '新建页面方案：'.$name);

        return $this->findScheme($this->storedConfig(), $scheme['id']) ?? $scheme;
    }

    /** @param  array<string, mixed>  $page */
    public function update(string $id, string $name, array $page, AdminUser $actor): array
    {
        $config = $this->materialized();
        $index = $this->indexOf($config, $id);
        if ($index === null) {
            $this->notFound();
        }
        $scheme = $config['schemes'][$index];
        $scope = $this->scopeKey($scheme);
        $wasActive = ($config['pages'][$scope][$scheme['page_key']]['h5'] ?? null) === $id;
        if ($wasActive && $scheme['campus_id'] === null) {
            $this->assertPagesDraftAbsent();
        }
        $config['schemes'][$index]['name'] = $name;
        $config['schemes'][$index]['page'] = $this->normalizePage($page);
        $config['schemes'][$index]['updated_at'] = now()->toIso8601String();
        $this->persist($config, $actor, '保存页面方案：'.$name);

        $stored = $this->findScheme($this->storedConfig(), $id);
        if ($stored !== null && $wasActive && $stored['campus_id'] === null) {
            $this->mirror($stored, $actor);
        }

        return $stored ?? $config['schemes'][$index];
    }

    /** @return array<string, mixed> */
    public function duplicate(string $id, AdminUser $actor): array
    {
        $config = $this->materialized();
        $source = $this->findScheme($config, $id);
        if ($source === null) {
            $this->notFound();
        }
        $copy = [
            ...$source,
            'id' => 'sch-'.strtolower((string) Str::ulid()),
            'name' => mb_substr($source['name'].' 副本', 0, 40),
            'created_at' => now()->toIso8601String(),
            'updated_at' => now()->toIso8601String(),
        ];
        $config['schemes'][] = $copy;
        $this->persist($config, $actor, '复制页面方案：'.$source['name']);

        return $this->findScheme($this->storedConfig(), $copy['id']) ?? $copy;
    }

    /** @return array<string, mixed> */
    public function setChannel(string $id, string $channel, bool $enabled, AdminUser $actor): array
    {
        if (! in_array($channel, self::CHANNELS, true)) {
            throw new SettingException('DECORATION_CHANNEL_INVALID', '不支持的装修渠道。', 422);
        }
        $config = $this->materialized();
        $scheme = $this->findScheme($config, $id);
        if ($scheme === null) {
            $this->notFound();
        }
        $scope = $this->scopeKey($scheme);
        $config['pages'][$scope] ??= $this->emptyPages();
        $pageKey = (string) $scheme['page_key'];
        $current = $config['pages'][$scope][$pageKey][$channel] ?? null;
        $config['pages'][$scope][$pageKey][$channel] = $enabled
            ? $id
            : ($current === $id ? null : $current);
        $global = $scheme['campus_id'] === null;
        if ($enabled && $channel === 'h5' && $global) {
            // 先确认线上装修没有未发布草稿，避免方案指针已切换但页面未同步。
            $this->assertPagesDraftAbsent();
        }
        $action = $enabled ? '启用' : '停用';
        $this->persist($config, $actor, "{$action}页面方案：{$scheme['name']}");

        if ($enabled && $channel === 'h5' && $global) {
            $stored = $this->findScheme($this->storedConfig(), $id);
            if ($stored !== null) {
                $this->mirror($stored, $actor);
            }
        }

        return $this->overview();
    }

    public function remove(string $id, AdminUser $actor): void
    {
        if (str_starts_with($id, 'default-')) {
            throw new SettingException('DECORATION_SCHEME_DERIVED', '默认方案由当前线上配置派生，请先新建并启用其他方案再删除。', 409);
        }
        $config = $this->materialized();
        $index = $this->indexOf($config, $id);
        if ($index === null) {
            $this->notFound();
        }
        foreach ($config['pages'] as $pages) {
            foreach (PageDecorationService::PAGES as $pageKey) {
                foreach (self::CHANNELS as $channel) {
                    if (($pages[$pageKey][$channel] ?? null) === $id) {
                        throw new SettingException('DECORATION_SCHEME_ACTIVE', '该方案正在生效，请先切换到其他方案再删除。', 409);
                    }
                }
            }
        }
        $name = (string) $config['schemes'][$index]['name'];
        unset($config['schemes'][$index]);
        $config['schemes'] = array_values($config['schemes']);
        $this->persist($config, $actor, '删除页面方案：'.$name);
    }

    /** @return array<string, mixed> */
    private function normalize(mixed $value): array
    {
        $config = $this->emptyConfig();
        if (! is_array($value) || array_is_list($value)) {
            return $config;
        }

        $sourcePages = is_array($value['pages'] ?? null) && ! array_is_list($value['pages']) ? $value['pages'] : [];
        // schema v1 的 pages 直接以页面键开头（{home:{h5,miniapp}}），迁移到全站作用域。
        foreach (PageDecorationService::PAGES as $pageKey) {
            if (array_key_exists($pageKey, $sourcePages)) {
                $sourcePages = [self::ALL_SCOPE => $sourcePages];
                break;
            }
        }
        foreach ($sourcePages as $scopeKey => $scopePages) {
            $scope = $this->normalizeScopeKey($scopeKey);
            if ($scope === null || ! is_array($scopePages) || array_is_list($scopePages)) {
                continue;
            }
            $config['pages'][$scope] ??= $this->emptyPages();
            foreach (PageDecorationService::PAGES as $pageKey) {
                $channels = $scopePages[$pageKey] ?? null;
                if (! is_array($channels) || array_is_list($channels)) {
                    continue;
                }
                foreach (self::CHANNELS as $channel) {
                    $pointer = $channels[$channel] ?? null;
                    $config['pages'][$scope][$pageKey][$channel] = is_string($pointer) && $pointer !== '' ? $pointer : null;
                }
            }
        }

        $schemes = $value['schemes'] ?? null;
        if (is_array($schemes) && array_is_list($schemes)) {
            $config['schemes'] = array_values(array_filter(
                $schemes,
                fn ($scheme) => is_array($scheme)
                    && ! array_is_list($scheme)
                    && is_string($scheme['id'] ?? null)
                    && is_string($scheme['page_key'] ?? null)
                    && in_array($scheme['page_key'], self::SCHEME_PAGE_KEYS, true)
                    && is_array($scheme['page'] ?? null)
                    && ! array_is_list($scheme['page']),
            ));
            $config['schemes'] = array_map(
                fn (array $scheme): array => [
                    ...$scheme,
                    'campus_id' => $this->normalizeCampusId($scheme['campus_id'] ?? null),
                ],
                $config['schemes'],
            );
        }

        return $config;
    }

    /** @return array<string, mixed> */
    private function emptyConfig(): array
    {
        return [
            'schema_version' => self::SCHEMA_VERSION,
            'pages' => [self::ALL_SCOPE => $this->emptyPages()],
            'schemes' => [],
        ];
    }

    /** @return array<string, array{h5: string|null, miniapp: string|null}> */
    private function emptyPages(): array
    {
        $pages = [];
        foreach (PageDecorationService::PAGES as $pageKey) {
            $pages[$pageKey] = ['h5' => null, 'miniapp' => null];
        }

        return $pages;
    }

    private function normalizeScopeKey(mixed $key): ?string
    {
        if (is_int($key)) {
            return $key > 0 ? (string) $key : null;
        }
        if (! is_string($key)) {
            return null;
        }
        if ($key === self::ALL_SCOPE) {
            return self::ALL_SCOPE;
        }

        return ctype_digit($key) && (int) $key > 0 ? (string) (int) $key : null;
    }

    private function normalizeCampusId(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }
        if (is_string($value) && ctype_digit($value) && (int) $value > 0) {
            return (int) $value;
        }

        return null;
    }

    /** @param  array<string, mixed>  $scheme */
    private function scopeKey(array $scheme): string
    {
        $campusId = $scheme['campus_id'] ?? null;

        return $campusId === null ? self::ALL_SCOPE : (string) (int) $campusId;
    }

    /**
     * @param  array<int, array<string, mixed>>  $schemes
     * @return array<int, string>
     */
    private function campusNames(array $schemes): array
    {
        $ids = collect($schemes)->pluck('campus_id')->filter()->unique()->values()->all();
        if ($ids === []) {
            return [];
        }

        return Campus::query()
            ->whereIn('id', $ids)
            ->pluck('name', 'id')
            ->map(fn ($name): string => (string) $name)
            ->all();
    }

    /** @return array<string, mixed> */
    private function ensureScopes(array $config): array
    {
        $config['pages'][self::ALL_SCOPE] ??= $this->emptyPages();
        foreach ($config['schemes'] as $scheme) {
            $config['pages'][$this->scopeKey($scheme)] ??= $this->emptyPages();
        }

        return $config;
    }

    /** @return array<string, mixed> */
    private function storedConfig(): array
    {
        return $this->normalize($this->settings->read(self::SETTING_KEY)['value']);
    }

    /**
     * 把“当前线上配置”派生为全站默认方案，保证老部署打开方案列表时也有可装修的内容；
     * 默认方案在首次执行写操作时落库，之后按普通方案管理。
     *
     * @return array<string, mixed>
     */
    private function materialized(): array
    {
        $config = $this->storedConfig();
        $live = null;
        foreach (PageDecorationService::PAGES as $pageKey) {
            if ($this->pageHasScheme($config, $pageKey)) {
                continue;
            }
            $live ??= $this->pages->published()['pages'];
            $page = $this->normalizePage($live[$pageKey]);
            $id = 'default-'.$pageKey;
            $config['schemes'][] = [
                'id' => $id,
                'name' => ($page['name'] !== '' ? $page['name'] : (self::PAGE_LABELS[$pageKey] ?? $pageKey)).'默认方案',
                'page_key' => $pageKey,
                'campus_id' => null,
                'page' => $page,
                'created_at' => now()->toIso8601String(),
                'updated_at' => now()->toIso8601String(),
            ];
            if (($config['pages'][self::ALL_SCOPE][$pageKey]['h5'] ?? null) === null) {
                $config['pages'][self::ALL_SCOPE][$pageKey]['h5'] = $id;
            }
        }

        return $config;
    }

    /** @return array<string, mixed> */
    private function withDefaults(array $config): array
    {
        $live = null;
        foreach (PageDecorationService::PAGES as $pageKey) {
            if ($this->pageHasScheme($config, $pageKey)) {
                continue;
            }
            $live ??= $this->pages->published()['pages'];
            $page = $this->normalizePage($live[$pageKey]);
            $id = 'default-'.$pageKey;
            $config['schemes'][] = [
                'id' => $id,
                'name' => ($page['name'] !== '' ? $page['name'] : (self::PAGE_LABELS[$pageKey] ?? $pageKey)).'默认方案',
                'page_key' => $pageKey,
                'campus_id' => null,
                'page' => $page,
                'created_at' => '',
                'updated_at' => '',
            ];
            if (($config['pages'][self::ALL_SCOPE][$pageKey]['h5'] ?? null) === null) {
                $config['pages'][self::ALL_SCOPE][$pageKey]['h5'] = $id;
            }
        }

        return $config;
    }

    /**
     * 新建方案时的初始内容：学校方案优先复制该校当前实际看到的页面，没有则复制全站。
     *
     * @return array<string, mixed>
     */
    private function basePageFor(string $pageKey, ?int $campusId): array
    {
        // 自定义页面不属于标准页面，首次创建从空白画布开始。
        if (! in_array($pageKey, PageDecorationService::PAGES, true)) {
            return $this->normalizePage([]);
        }

        $pages = $campusId === null
            ? $this->pages->published()['pages']
            : $this->resolve($campusId, 'h5')['pages'];

        return $this->normalizePage($pages[$pageKey] ?? []);
    }

    private function pageHasScheme(array $config, string $pageKey): bool
    {
        foreach ($config['schemes'] as $scheme) {
            if (($scheme['campus_id'] ?? null) === null && ($scheme['page_key'] ?? null) === $pageKey) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, mixed>|null */
    private function findScheme(array $config, string $id): ?array
    {
        $index = $this->indexOf($config, $id);

        return $index === null ? null : $config['schemes'][$index];
    }

    private function indexOf(array $config, string $id): ?int
    {
        foreach ($config['schemes'] as $index => $scheme) {
            if (($scheme['id'] ?? null) === $id) {
                return (int) $index;
            }
        }

        return null;
    }

    private function notFound(): never
    {
        throw new SettingException('DECORATION_SCHEME_NOT_FOUND', '页面方案不存在或已被删除。', 404);
    }

    /**
     * @param  array<string, mixed>  $page
     * @return array<string, mixed>
     */
    private function normalizePage(array $page): array
    {
        return [
            'name' => is_string($page['name'] ?? null) ? $page['name'] : '',
            'title' => is_string($page['title'] ?? null) ? $page['title'] : '',
            'description' => is_string($page['description'] ?? null) ? $page['description'] : '',
            'cover_url' => is_string($page['cover_url'] ?? null) ? $page['cover_url'] : '',
            'background_color' => is_string($page['background_color'] ?? null) ? $page['background_color'] : '',
            'background_url' => is_string($page['background_url'] ?? null) ? $page['background_url'] : '',
            'style_version' => ($page['style_version'] ?? 'v1') === 'v2' ? 'v2' : 'v1',
            'sections' => is_array($page['sections'] ?? null) && array_is_list($page['sections'])
                ? PageDecorationService::sanitizeSections($page['sections'])
                : [],
        ];
    }

    private function persist(array $config, AdminUser $actor, string $reason): void
    {
        $this->settings->saveDraft(self::SETTING_KEY, [
            'schema_version' => self::SCHEMA_VERSION,
            'pages' => $config['pages'],
            'schemes' => $config['schemes'],
        ], $reason, $actor);
        $this->settings->publish(self::SETTING_KEY, $actor);
    }

    /**
     * 启用全站方案的公众号渠道时把方案内容写入已发布的页面装修配置，用户端保持零改动。
     *
     * @param  array<string, mixed>  $scheme
     */
    private function mirror(array $scheme, AdminUser $actor): void
    {
        $this->assertPagesDraftAbsent();
        $published = $this->pages->published();
        $pages = $published['pages'];
        $pageKey = (string) $scheme['page_key'];
        $pages[$pageKey] = $this->normalizePage($scheme['page']);

        $this->settings->saveDraft(PageDecorationService::SETTING_KEY, [
            'schema_version' => max(1, (int) $published['schema_version']),
            'pages' => $pages,
        ], '启用页面方案：'.$scheme['name'], $actor);
        $this->settings->publish(PageDecorationService::SETTING_KEY, $actor);
    }

    private function assertPagesDraftAbsent(): void
    {
        $definition = SystemSettingDefinition::query()
            ->where('setting_key', PageDecorationService::SETTING_KEY)
            ->first();
        if ($definition !== null && SystemSettingDraft::query()->where('setting_definition_id', $definition->id)->exists()) {
            throw new SettingException(
                'DECORATION_PAGES_DRAFT_PENDING',
                '页面装修还有未发布的草稿，请先在「页面装修」中发布后再启用方案。',
                409,
            );
        }
    }
}
