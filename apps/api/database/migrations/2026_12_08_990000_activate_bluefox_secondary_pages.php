<?php

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Settings\Models\SystemSettingDefinition;
use App\Modules\Settings\Services\PageTemplateLibrary;
use App\Modules\Settings\Services\SystemSettingService;
use Illuminate\Database\Migrations\Migration;

/**
 * 上线蓝狐圈子 / 发现 / 消息 / 我的四个页面模板，并把底栏切换为设计稿五栏。
 *
 * 页面只在“从未装修过”时套用模板；底栏只在“从未发布”或仍是上一版蓝狐预设时切换，
 * 不会覆盖运营已经调整过的页面或导航。
 */
return new class extends Migration
{
    private const PAGE_TEMPLATES = [
        'community' => 'community-bluefox',
        'discover' => 'discover-bluefox',
        'message' => 'message-bluefox',
        'account' => 'account-bluefox',
    ];

    public function up(): void
    {
        $definition = SystemSettingDefinition::query()
            ->where('setting_key', 'decoration.pages')
            ->where('enabled', true)
            ->first();
        if ($definition === null) {
            return;
        }

        $admin = AdminUser::query()->orderBy('id')->first();
        if ($admin === null) {
            return;
        }

        $settings = app(SystemSettingService::class);
        $this->activatePages($settings, $admin);
        $this->activateBottomNavigation($settings, $admin);
    }

    public function down(): void
    {
        // 已上线的装修与导航数据不做自动回滚。
    }

    private function activatePages(SystemSettingService $settings, AdminUser $admin): void
    {
        $current = $settings->read('decoration.pages');
        $value = is_array($current['value']) ? $current['value'] : [];
        $pages = is_array($value['pages'] ?? null) ? $value['pages'] : [];
        $library = app(PageTemplateLibrary::class);
        $changed = false;

        foreach (self::PAGE_TEMPLATES as $pageKey => $templateId) {
            $page = $pages[$pageKey] ?? null;
            if (is_array($page) && is_array($page['sections'] ?? null) && count($page['sections']) > 0) {
                continue;
            }
            $template = $library->find($templateId);
            if ($template === null) {
                continue;
            }
            $pages[$pageKey] = $template['page'];
            $changed = true;
        }

        if (! $changed) {
            return;
        }

        $settings->saveDraft('decoration.pages', [
            'schema_version' => is_int($value['schema_version'] ?? null) ? $value['schema_version'] : 1,
            'pages' => $pages,
        ], '上线蓝狐圈子/发现/消息/我的模板', $admin);
        $settings->publish('decoration.pages', $admin);
    }

    private function activateBottomNavigation(SystemSettingService $settings, AdminUser $admin): void
    {
        $current = $settings->read('navigation.bottom_tabs');
        $items = is_array($current['value']['items'] ?? null) ? $current['value']['items'] : [];
        $targets = array_map(static fn (array $item): string => (string) ($item['target'] ?? ''), $items);
        $isInitialPreset = $targets === ['home', 'tasks', 'products', 'community', 'account'];
        if ($current['version'] !== null && ! $isInitialPreset) {
            return;
        }

        $design = [
            ['target' => 'community', 'label' => '圈子', 'icon' => 'tabbar-community'],
            ['target' => 'discover', 'label' => '发现', 'icon' => 'tabbar-discover'],
            ['target' => 'home', 'label' => '首页', 'icon' => 'tabbar-home'],
            ['target' => 'message', 'label' => '消息', 'icon' => 'tabbar-message'],
            ['target' => 'account', 'label' => '我的', 'icon' => 'tabbar-account'],
        ];
        $navItems = [];
        foreach ($design as $item) {
            $navItems[] = [
                'id' => $item['target'],
                'label' => $item['label'],
                'target' => $item['target'],
                'enabled' => true,
                'icon_url' => '/static/icons/'.$item['icon'].'.svg',
                'active_icon_url' => '/static/icons/'.$item['icon'].'-active.svg',
            ];
        }

        $settings->saveDraft('navigation.bottom_tabs', [
            'items' => $navItems,
            'style' => [
                'background_color' => '#FFFFFF',
                'text_color' => '#5D7CA3',
                'active_color' => '#1E5AFF',
                'border_color' => '#E7EBF2',
            ],
        ], '切换为蓝狐五栏导航', $admin);
        $settings->publish('navigation.bottom_tabs', $admin);
    }
};
