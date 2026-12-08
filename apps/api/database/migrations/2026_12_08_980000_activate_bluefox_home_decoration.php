<?php

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Settings\Models\SystemSettingDefinition;
use App\Modules\Settings\Services\PageTemplateLibrary;
use App\Modules\Settings\Services\SystemSettingService;
use Illuminate\Database\Migrations\Migration;

/**
 * 上线蓝狐校圈首页与蓝狐底栏导航。
 *
 * 只在“从未装修过”的环境执行，已存在线上首页装修或已发布过底部导航时自动跳过，
 * 不会覆盖运营已经配置好的内容。
 */
return new class extends Migration
{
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
        $this->activateHomeDecoration($settings, $admin);
        $this->activateBottomNavigation($settings, $admin);
    }

    public function down(): void
    {
        // 已上线的装修与导航数据不做自动回滚，避免误删运营内容。
    }

    private function activateHomeDecoration(SystemSettingService $settings, AdminUser $admin): void
    {
        $current = $settings->read('decoration.pages');
        $value = is_array($current['value']) ? $current['value'] : [];
        $pages = is_array($value['pages'] ?? null) ? $value['pages'] : [];
        $home = $pages['home'] ?? null;
        if (is_array($home) && is_array($home['sections'] ?? null) && count($home['sections']) > 0) {
            return;
        }

        $template = app(PageTemplateLibrary::class)->find('home-bluefox-campus');
        if ($template === null) {
            return;
        }

        $pages['home'] = $template['page'];
        $settings->saveDraft('decoration.pages', [
            'schema_version' => is_int($value['schema_version'] ?? null) ? $value['schema_version'] : 1,
            'pages' => $pages,
        ], '上线蓝狐校圈首页模板', $admin);
        $settings->publish('decoration.pages', $admin);
    }

    private function activateBottomNavigation(SystemSettingService $settings, AdminUser $admin): void
    {
        $current = $settings->read('navigation.bottom_tabs');
        if ($current['version'] !== null) {
            return;
        }

        $icons = [
            'home' => 'tabbar-home',
            'tasks' => 'tabbar-tasks',
            'products' => 'tabbar-mall',
            'community' => 'tabbar-community',
            'account' => 'tabbar-account',
        ];
        $labels = ['home' => '首页', 'tasks' => '任务', 'products' => '积分', 'community' => '圈子', 'account' => '我的'];
        $items = [];
        foreach ($icons as $target => $icon) {
            $items[] = [
                'id' => $target,
                'label' => $labels[$target],
                'target' => $target,
                'enabled' => true,
                'icon_url' => '/static/icons/'.$icon.'.svg',
                'active_icon_url' => '/static/icons/'.$icon.'-active.svg',
            ];
        }

        $settings->saveDraft('navigation.bottom_tabs', [
            'items' => $items,
            'style' => [
                'background_color' => '#FFFFFF',
                'text_color' => '#5D7CA3',
                'active_color' => '#1E5AFF',
                'border_color' => '#E7EBF2',
            ],
        ], '上线蓝狐底栏导航', $admin);
        $settings->publish('navigation.bottom_tabs', $admin);
    }
};
