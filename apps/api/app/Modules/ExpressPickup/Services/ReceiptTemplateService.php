<?php

namespace App\Modules\ExpressPickup\Services;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Campus\Models\Campus;
use App\Modules\ExpressPickup\Support\ReceiptTemplateCompiler;
use App\Modules\Settings\Exceptions\SettingException;
use App\Modules\Settings\Services\SystemSettingService;
use App\Modules\Store\Models\Store;
use Illuminate\Support\Str;
use Throwable;

/**
 * 小票打印模板：装修中心保存多套模板，按打印场景绑定后由现有小票机流程消费。
 */
class ReceiptTemplateService
{
    public const SETTING_KEY = 'decoration.receipt_templates';

    public const SCENES = [
        'express_pickup' => '跑腿（快递代取）',
        'mobile_store' => '移动门店（线上外卖/零食配送）',
        'delivery' => '外卖',
        'pickup' => '自提',
        'dine_in' => '堂食',
        'wechat_reserve' => '微信预定',
        'store_order' => '门店订单（到店自提）',
        'dealer_order' => '经销商订单',
    ];

    public const SLOTS = ['receipt' => '整单', 'split' => '分单', 'label' => '标签'];

    /** 目前已接入真实打印的场景，其余场景先保存绑定，待订单模块接入后生效。 */
    public const ACTIVE_SCENES = ['express_pickup', 'mobile_store', 'store_order', 'dealer_order'];

    public function __construct(
        private readonly SystemSettingService $settings,
        private readonly ReceiptTemplateCompiler $compiler,
    ) {}

    /** @return array<string, mixed> */
    public function overview(): array
    {
        $resolved = $this->settings->read(self::SETTING_KEY);
        $config = $this->normalize($resolved['value']);
        $campusNames = Campus::query()->whereIn('id', collect($config['templates'])->pluck('campus_id')->filter()->unique()->values())->pluck('name', 'id');
        $allStoreIds = collect($config['templates'])->pluck('store_ids')->flatten()->filter()->unique()->values()->all();
        $storeNames = Store::withoutGlobalScope('campus_context')->whereIn('id', $allStoreIds)->pluck('name', 'id');
        $allDealerIds = collect($config['templates'])->pluck('dealer_ids')->flatten()->filter()->unique()->values()->all();
        $dealerNames = AdminUser::query()->whereIn('id', $allDealerIds)->pluck('display_name', 'id');

        return [
            'schema_version' => $config['schema_version'],
            'templates' => array_map(fn (array $template): array => [
                ...$template,
                'campus_name' => $template['campus_id'] === null ? '全站' : (string) ($campusNames[$template['campus_id']] ?? '已删除校区'),
                'store_names' => collect($template['store_ids'])->map(fn (int $id): string => (string) ($storeNames[$id] ?? '已删除门店'))->values()->all(),
                'dealer_names' => collect($template['dealer_ids'])->map(fn (int $id): string => (string) ($dealerNames[$id] ?? '已删除代理'))->values()->all(),
            ], $config['templates']),
            'bindings' => $config['bindings'],
            'scenes' => collect(self::SCENES)->map(fn (string $label, string $code): array => [
                'code' => $code,
                'label' => $label,
                'status' => in_array($code, self::ACTIVE_SCENES, true) ? 'active' : 'pending',
            ])->values()->all(),
            'slots' => collect(self::SLOTS)->map(fn (string $label, string $code): array => [
                'code' => $code,
                'label' => $label,
            ])->values()->all(),
            'block_types' => collect(ReceiptTemplateCompiler::BLOCK_TYPES)->map(fn (string $label, string $code): array => [
                'code' => $code,
                'label' => $label,
            ])->values()->all(),
            'variables' => collect($this->compiler->variables())->map(fn (string $label, string $key): array => [
                'key' => '${'.$key.'}',
                'label' => $label,
            ])->values()->all(),
            // 按业务类型分组的变量面板：跑腿、移动门店、门店订单、经销商各用各的参数。
            'variable_groups' => collect(self::SCENES)->map(fn (string $label, string $code): array => [
                'scene' => $code,
                'label' => $label,
                'variables' => collect($this->compiler->variablesForScene($code))
                    ->map(fn (string $variableLabel, string $key): array => ['key' => '${'.$key.'}', 'label' => $variableLabel])
                    ->values()->all(),
            ])->values()->all(),
            // 各业务类型的默认排版，新建模板或切换打印类型时可直接载入。
            'starter_blocks' => collect(self::SCENES)
                ->map(fn (string $label, string $code): array => $this->compiler->starterBlocks($code))
                ->all(),
            'version' => $resolved['version'],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function save(?string $id, array $input, AdminUser $actor): array
    {
        $config = $this->storedConfig();
        $index = $id === null ? null : $this->indexOf($config, $id);
        if ($id !== null && $index === null) {
            $this->notFound();
        }
        $template = [
            'id' => $id ?? 'rcp-'.strtolower((string) Str::ulid()),
            'name' => (string) $input['name'],
            'campus_id' => ($input['campus_id'] ?? null) === null ? null : (int) $input['campus_id'],
            'paper_width' => (int) ($input['paper_width'] ?? 58),
            'print_type' => (string) ($input['print_type'] ?? 'express_pickup'),
            'status' => (string) ($input['status'] ?? 'enabled'),
            'blocks' => $this->normalizeBlocks($input['blocks'] ?? null),
            'store_ids' => $this->normalizeIdList($input['store_ids'] ?? null),
            'dealer_ids' => $this->normalizeIdList($input['dealer_ids'] ?? null),
            'created_at' => $index === null
                ? now()->toIso8601String()
                : (string) ($config['templates'][$index]['created_at'] ?? now()->toIso8601String()),
            'updated_at' => now()->toIso8601String(),
        ];
        if ($index === null) {
            $config['templates'][] = $template;
        } else {
            $config['templates'][$index] = $template;
        }
        $this->persist($config, $actor, ($index === null ? '新建' : '保存').'小票模板：'.$template['name']);

        return $this->find($this->storedConfig(), $template['id']) ?? $template;
    }

    /** @return array<string, mixed> */
    public function duplicate(string $id, AdminUser $actor): array
    {
        $config = $this->storedConfig();
        $source = $this->find($config, $id);
        if ($source === null) {
            $this->notFound();
        }
        $copy = [
            ...$source,
            'id' => 'rcp-'.strtolower((string) Str::ulid()),
            'name' => mb_substr($source['name'].' 副本', 0, 40),
            'status' => 'disabled',
            'store_ids' => [],
            'dealer_ids' => [],
            'created_at' => now()->toIso8601String(),
            'updated_at' => now()->toIso8601String(),
        ];
        $config['templates'][] = $copy;
        $this->persist($config, $actor, '复制小票模板：'.$source['name']);

        return $this->find($this->storedConfig(), $copy['id']) ?? $copy;
    }

    /** @return array<string, mixed> */
    public function toggle(string $id, AdminUser $actor): array
    {
        $config = $this->storedConfig();
        $index = $this->indexOf($config, $id);
        if ($index === null) {
            $this->notFound();
        }
        $status = $config['templates'][$index]['status'] === 'enabled' ? 'disabled' : 'enabled';
        $config['templates'][$index]['status'] = $status;
        $config['templates'][$index]['updated_at'] = now()->toIso8601String();
        $name = (string) $config['templates'][$index]['name'];
        $this->persist($config, $actor, ($status === 'enabled' ? '启用' : '停用').'小票模板：'.$name);

        return $this->find($this->storedConfig(), $id) ?? $config['templates'][$index];
    }

    public function remove(string $id, AdminUser $actor): void
    {
        $config = $this->storedConfig();
        $index = $this->indexOf($config, $id);
        if ($index === null) {
            $this->notFound();
        }
        $name = (string) $config['templates'][$index]['name'];
        unset($config['templates'][$index]);
        $config['templates'] = array_values($config['templates']);
        foreach ($config['bindings'] as $scene => $slots) {
            foreach ($slots as $slot => $templateId) {
                if ($templateId === $id) {
                    $config['bindings'][$scene][$slot] = null;
                }
            }
        }
        $this->persist($config, $actor, '删除小票模板：'.$name);
    }

    /**
     * @param  array<string, mixed>  $bindings
     * @return array<string, mixed>
     */
    public function saveBindings(array $bindings, AdminUser $actor): array
    {
        $config = $this->storedConfig();
        $config['bindings'] = $this->normalizeBindings($bindings, array_column($config['templates'], 'id'));
        $this->persist($config, $actor, '调整打印模板绑定。');

        return $this->overview();
    }

    /**
     * @param  array<int, mixed>  $blocks
     * @return array{content: string, preview: string}
     */
    public function preview(array $blocks, int $paperWidth, ?string $scene = null, ?string $vendor = null): array
    {
        $template = ['paper_width' => $paperWidth, 'blocks' => $blocks];
        $variables = $this->sampleVariables($scene);

        return [
            'content' => $this->compiler->compile($template, $variables, false, $vendor),
            'preview' => $this->compiler->compile($template, $variables, true, $vendor),
        ];
    }

    /**
     * 打印时按场景解析启用模板；未命中时返回 null，调用方回落到小票机自带模板。
     *
     * 解析优先级：门店指定 > 代理指定 > 场景绑定的默认模板（校区匹配或全站）。
     * 其中门店/代理指定模板通过 print_type 匹配场景并在 store_ids/dealer_ids 中命中目标；
     * 默认模板来自 bindings 配置，作为未被定向覆盖时的兜底。
     *
     * @param  array<string, string>  $variables
     */
    public function compiledForScene(
        string $scene,
        array $variables,
        ?int $campusId = null,
        ?int $storeId = null,
        ?int $dealerId = null,
        ?string $vendor = null,
    ): ?string {
        try {
            $config = $this->storedConfig();
        } catch (Throwable) {
            return null;
        }

        $enabled = collect($config['templates'])->filter(fn (array $template): bool => $template['status'] === 'enabled');

        // 1. 门店指定：同步到该门店的模板直接生效
        if ($storeId !== null) {
            $storeTemplate = $enabled->first(
                fn (array $template): bool => $template['print_type'] === $scene
                    && in_array($storeId, $template['store_ids'] ?? [], true),
            );
            if ($storeTemplate !== null) {
                return $this->compiler->compile($storeTemplate, $variables, false, $vendor);
            }
        }

        // 2. 代理指定
        if ($dealerId !== null) {
            $dealerTemplate = $enabled->first(
                fn (array $template): bool => $template['print_type'] === $scene
                    && in_array($dealerId, $template['dealer_ids'] ?? [], true),
            );
            if ($dealerTemplate !== null) {
                return $this->compiler->compile($dealerTemplate, $variables, false, $vendor);
            }
        }

        // 3. 场景绑定的默认模板（校区匹配或全站）
        $defaultId = $config['bindings'][$scene]['receipt'] ?? null;
        if ($defaultId !== null) {
            $default = $enabled->first(fn (array $template): bool => $template['id'] === $defaultId);
            if ($default !== null && ($default['campus_id'] === null || ($campusId !== null && $default['campus_id'] === $campusId))) {
                return $this->compiler->compile($default, $variables, false, $vendor);
            }
        }

        return null;
    }

    /** @return array<string, string> */
    public function sampleVariables(?string $scene = null): array
    {
        if ($scene === 'mobile_store') {
            return [
                'order_no' => 'ST20260101120000ABCDEF',
                'store_name' => '示例线上零食店',
                'store_tags' => '零食饮料/宿舍配送',
                'store_phone' => '13800001234',
                'store_address' => '示例校区商业街 1 号',
                'campus_name' => '示例校区',
                'order_type' => '线上配送',
                'fulfillment_mode' => '配送到手',
                'pickup_code' => 'A023',
                'created_at' => now()->format('Y-m-d H:i'),
                'paid_at' => now()->format('Y-m-d H:i'),
                'expected_at' => now()->addMinutes(30)->format('H:i').' 前',
                'buyer_name' => '张同学',
                'buyer_phone' => '13800001234',
                'delivery_address' => '学生公寓 3 号楼 412',
                'items_text' => "示例商品（大包） x1 ￥9.90\n示例商品（加料） x2 ￥6.00",
                'item_count' => '3',
                'goods_amount' => '15.90',
                'shipping_amount' => '2.00',
                'package_fee_amount' => '1.00',
                'packing_fee_amount' => '0.50',
                'discount_amount' => '1.00',
                'payable_amount' => '18.90',
                'paid_amount' => '18.90',
                'payment_method' => '微信支付',
                'remark' => '放宿舍门口',
                'distribution_code' => 'PROMO2026',
                'store_qr_link' => 'https://h5.example.com/#/pages-store/store-home?id=STORE001',
                'product_qr_link' => 'https://h5.example.com/#/pages-store/product?id=PROD001',
                'distribution_qr_link' => 'https://h5.example.com/#/pages/distribution/apply?code=PROMO2026',
                'qrcode' => 'ST20260101120000ABCDEF',
                'divider' => '--------------------------------',
                'blank' => ' ',
            ];
        }

        if ($scene === 'store_order') {
            return [
                'order_no' => 'ST20260101120000ABCDEF',
                'store_name' => '示例门店',
                'store_tags' => '餐饮/快餐',
                'store_phone' => '13800001234',
                'store_address' => '示例校区商业街 1 号',
                'order_type' => '配送到校',
                'fulfillment_mode' => '配送到校',
                'pickup_code' => 'A023',
                'expected_at' => now()->addMinutes(30)->format('H:i').' 前',
                'buyer_name' => '张同学',
                'buyer_phone' => '13800001234',
                'delivery_address' => '学生公寓 3 号楼 412',
                'items_text' => "示例商品（大杯） x1 ￥9.90\n示例商品（加料） x2 ￥6.00",
                'item_count' => '3',
                'goods_amount' => '15.90',
                'shipping_amount' => '2.00',
                'package_fee_amount' => '1.00',
                'packing_fee_amount' => '0.50',
                'discount_amount' => '1.00',
                'payable_amount' => '18.90',
                'paid_amount' => '18.90',
                'payment_method' => '微信支付',
                'remark' => '少辣，谢谢',
                'created_at' => now()->format('Y-m-d H:i'),
                'paid_at' => now()->format('Y-m-d H:i'),
                'distribution_code' => 'PROMO2026',
                'store_qr_link' => 'https://h5.example.com/#/pages-store/store-home?id=STORE001',
                'product_qr_link' => 'https://h5.example.com/#/pages-store/product?id=PROD001',
                'distribution_qr_link' => 'https://h5.example.com/#/pages/distribution/apply?code=PROMO2026',
                'campus_name' => '示例校区',
                'qrcode' => 'ST20260101120000ABCDEF',
                'divider' => '--------------------------------',
                'blank' => ' ',
            ];
        }

        if ($scene === 'dealer_order') {
            return [
                'order_no' => 'DP20260101120000ABCDEF',
                'dealer_name' => '示例经销商',
                'dealer_account' => 'dealer_demo',
                'dealer_level' => '省级',
                'recipient_name' => '李老板',
                'recipient_phone' => '13800001234',
                'shipping_address' => '示例市示例区示例路 1 号仓库',
                'items_text' => "示例商品（大杯） x10 ￥9.90\n示例商品（加料） x20 ￥6.00",
                'item_count' => '30',
                'retail_amount' => '159.00',
                'purchase_amount' => '143.10',
                'remark' => '整箱发货',
                'payment_reference' => 'BANK202601010001',
                'paid_at' => now()->format('Y-m-d H:i'),
                'carrier_name' => '顺丰速运',
                'tracking_no' => 'SF1234567890',
                'shipped_at' => now()->format('Y-m-d H:i'),
                'qrcode' => 'DP20260101120000ABCDEF',
                'divider' => '--------------------------------',
                'blank' => ' ',
            ];
        }

        return [
            'order_no' => 'EP20260101120000ABCDEF',
            'pickup_site' => '菜鸟驿站（东门）',
            'pickup_code' => '8-2-3021',
            'package_info' => '纸箱小件',
            'package_count' => '1',
            'deliver_building' => '学生公寓 3 号楼',
            'deliver_address' => '3-412',
            'contact_name' => '张同学',
            'contact_phone' => '13800001234',
            'reward' => '5.00',
            'expected_at' => '18:00 前',
            'remark' => '轻拿轻放',
            'created_at' => now()->format('Y-m-d H:i'),
            'campus_name' => '示例校区',
            'product_name' => '示例商品',
            'quantity' => '1',
            'amount' => '9.90',
            'distribution_code' => 'D20260101',
        ];
    }

    /** @return array<string, mixed> */
    private function normalize(mixed $value): array
    {
        $config = ['schema_version' => 1, 'templates' => [], 'bindings' => $this->emptyBindings()];
        if (! is_array($value) || array_is_list($value)) {
            return $config;
        }
        if (is_int($value['schema_version'] ?? null) && $value['schema_version'] > 0) {
            $config['schema_version'] = $value['schema_version'];
        }
        $templates = $value['templates'] ?? null;
        if (is_array($templates) && array_is_list($templates)) {
            $config['templates'] = array_values(array_filter(
                array_map(function ($template) {
                    if (! is_array($template) || array_is_list($template)) {
                        return null;
                    }
                    if (! is_string($template['id'] ?? null) || ! is_string($template['name'] ?? null) || ! is_array($template['blocks'] ?? null) || ! array_is_list($template['blocks'])) {
                        return null;
                    }

                    return [
                        'id' => (string) $template['id'],
                        'name' => (string) $template['name'],
                        'campus_id' => ($template['campus_id'] ?? null) === null ? null : (int) $template['campus_id'],
                        'paper_width' => (int) ($template['paper_width'] ?? 58),
                        'print_type' => (string) ($template['print_type'] ?? 'express_pickup'),
                        'status' => (string) ($template['status'] ?? 'enabled'),
                        'blocks' => $template['blocks'],
                        'store_ids' => $this->normalizeIdList($template['store_ids'] ?? null),
                        'dealer_ids' => $this->normalizeIdList($template['dealer_ids'] ?? null),
                        'created_at' => (string) ($template['created_at'] ?? ''),
                        'updated_at' => (string) ($template['updated_at'] ?? ''),
                    ];
                }, $templates),
                fn ($template) => $template !== null,
            ));
        }
        $bindings = is_array($value['bindings'] ?? null) && ! array_is_list($value['bindings']) ? $value['bindings'] : [];

        $config['bindings'] = $this->normalizeBindings($bindings, array_column($config['templates'], 'id'));

        return $config;
    }

    /**
     * @param  array<string, mixed>  $bindings
     * @param  array<int, string>  $templateIds
     * @return array<string, array<string, string|null>>
     */
    private function normalizeBindings(array $bindings, array $templateIds): array
    {
        $normalized = $this->emptyBindings();
        foreach (array_keys(self::SCENES) as $scene) {
            $sceneValue = $bindings[$scene] ?? null;
            if (! is_array($sceneValue) || array_is_list($sceneValue)) {
                continue;
            }
            foreach (array_keys(self::SLOTS) as $slot) {
                $templateId = $sceneValue[$slot] ?? null;
                $normalized[$scene][$slot] = is_string($templateId) && in_array($templateId, $templateIds, true)
                    ? $templateId
                    : null;
            }
        }

        return $normalized;
    }

    /** @return array<string, array<string, string|null>> */
    private function emptyBindings(): array
    {
        $bindings = [];
        foreach (array_keys(self::SCENES) as $scene) {
            $bindings[$scene] = [];
            foreach (array_keys(self::SLOTS) as $slot) {
                $bindings[$scene][$slot] = null;
            }
        }

        return $bindings;
    }

    /** @return array<string, mixed> */
    private function storedConfig(): array
    {
        return $this->normalize($this->settings->read(self::SETTING_KEY)['value']);
    }

    /** @return array<string, mixed>|null */
    private function find(array $config, string $id): ?array
    {
        $index = $this->indexOf($config, $id);

        return $index === null ? null : $config['templates'][$index];
    }

    private function indexOf(array $config, string $id): ?int
    {
        foreach ($config['templates'] as $index => $template) {
            if (($template['id'] ?? null) === $id) {
                return (int) $index;
            }
        }

        return null;
    }

    /**
     * @param  array<int, mixed>  $blocks
     * @return array<string, mixed>
     */
    private function normalizeBlocks(mixed $blocks): array
    {
        if (! is_array($blocks) || ! array_is_list($blocks)) {
            return [];
        }
        $normalized = [];
        foreach (array_slice($blocks, 0, 40) as $index => $block) {
            if (! is_array($block)) {
                continue;
            }
            $type = (string) ($block['type'] ?? 'text');
            if (! isset(ReceiptTemplateCompiler::BLOCK_TYPES[$type])) {
                continue;
            }
            $id = $block['id'] ?? null;
            if (! is_string($id) || ! preg_match('/^[A-Za-z0-9_-]{1,64}$/', $id)) {
                $id = 'blk-'.($index + 1).'-'.substr(md5(uniqid('', true)), 0, 6);
            }
            $props = is_array($block['props'] ?? null) ? $block['props'] : [];
            $normalized[] = [
                'id' => $id,
                'type' => $type,
                'props' => [
                    'content' => is_string($props['content'] ?? null) ? mb_substr($props['content'], 0, 500) : '',
                    'align' => in_array($props['align'] ?? 'left', ['left', 'center', 'right'], true) ? $props['align'] : 'left',
                    'font_size' => is_int($props['font_size'] ?? null) ? max(0, min(2, $props['font_size'])) : 0,
                    'bold' => is_int($props['bold'] ?? null) ? max(0, min(2, $props['bold'])) : 0,
                ],
            ];
        }

        return $normalized;
    }

    /**
     * @return array<int, int>
     */
    private function normalizeIdList(mixed $ids): array
    {
        if (! is_array($ids) || ! array_is_list($ids)) {
            return [];
        }

        return array_values(array_unique(array_filter(
            array_map(fn ($id): int => (int) $id, $ids),
            fn (int $id): bool => $id > 0,
        )));
    }

    private function notFound(): never
    {
        throw new SettingException('RECEIPT_TEMPLATE_NOT_FOUND', '小票模板不存在或已被删除。', 404);
    }

    private function persist(array $config, AdminUser $actor, string $reason): void
    {
        $this->settings->saveDraft(self::SETTING_KEY, [
            'schema_version' => $config['schema_version'],
            'templates' => $config['templates'],
            'bindings' => $config['bindings'],
        ], $reason, $actor);
        $this->settings->publish(self::SETTING_KEY, $actor);
    }
}
