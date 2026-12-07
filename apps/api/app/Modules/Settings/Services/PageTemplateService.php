<?php

namespace App\Modules\Settings\Services;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Settings\Exceptions\SettingException;

/**
 * 装修模板库持久化：平台预置模板 + 管理端保存的覆盖内容。
 *
 * 预置模板定义在 PageTemplateLibrary；管理端编辑后以同 ID 写入设置，
 * 读取时覆盖预置内容，预置模板仍保持可维护、可升级的默认值。
 */
class PageTemplateService
{
    public const SETTING_KEY = 'decoration.templates';

    public const SCHEMA_VERSION = 1;

    public function __construct(
        private readonly SystemSettingService $settings,
        private readonly PageTemplateLibrary $defaults,
    ) {}

    /** @return array<string, mixed> */
    public function overview(): array
    {
        $items = array_map(
            fn (array $template): array => [
                ...$template,
                'page_label' => $this->defaults->pageLabel((string) ($template['page_key'] ?? '')),
            ],
            array_values($this->items()),
        );

        return [
            'items' => $items,
            'page_types' => $this->defaults->pageTypes(),
        ];
    }

    /** @return array<string, mixed>|null */
    public function find(string $id): ?array
    {
        return $this->items()[$id] ?? null;
    }

    /**
     * 保存模板编辑内容。模板本身的页面类型不可修改，避免已套用方出现错位。
     *
     * @param  array{name:string,description:string,tags:array<int,string>,accent:string,page:array<string,mixed>}  $data
     * @return array<string, mixed>
     */
    public function update(string $id, array $data, AdminUser $actor, string $reason = ''): array
    {
        $items = $this->items();
        if (! isset($items[$id])) {
            throw new SettingException('DECORATION_TEMPLATE_NOT_FOUND', '装修模板不存在或已下架。', 404);
        }

        $item = [
            ...$items[$id],
            'name' => mb_substr(trim($data['name']), 0, 40),
            'description' => mb_substr(trim($data['description']), 0, 200),
            'tags' => array_values(array_filter(array_map(
                fn (mixed $tag): string => mb_substr(trim((string) $tag), 0, 20),
                $data['tags'],
            ))),
            'accent' => trim($data['accent']) !== '' ? mb_substr(trim($data['accent']), 0, 20) : '#1268DC',
            'page' => $data['page'],
            'updated_at' => now()->toIso8601String(),
        ];

        $stored = $this->storedItems();
        $stored[$id] = $item;
        $this->persist($stored, $actor, $reason !== '' ? $reason : '保存装修模板：'.$item['name']);

        return $item;
    }

    /** @return array<string, array<string, mixed>> */
    private function items(): array
    {
        $items = [];
        foreach ($this->defaults->all() as $template) {
            $items[(string) $template['id']] = $template;
        }
        foreach ($this->storedItems() as $id => $template) {
            if (is_string($id) && is_array($template)) {
                $items[$id] = $template;
            }
        }

        return $items;
    }

    /** @return array<string, array<string, mixed>> */
    private function storedItems(): array
    {
        $value = $this->settings->read(self::SETTING_KEY)['value'];
        $items = is_array($value['items'] ?? null) ? $value['items'] : [];
        $keyed = [];
        foreach ($items as $item) {
            if (is_array($item) && isset($item['id'])) {
                $keyed[(string) $item['id']] = $item;
            }
        }

        return $keyed;
    }

    /** @param array<string, array<string, mixed>> $items */
    private function persist(array $items, AdminUser $actor, string $reason): void
    {
        $this->settings->saveDraft(self::SETTING_KEY, [
            'schema_version' => self::SCHEMA_VERSION,
            'items' => array_values($items),
        ], $reason, $actor);
        $this->settings->publish(self::SETTING_KEY, $actor);
    }
}
