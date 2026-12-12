<?php

namespace App\Modules\ExpressPickup\Support;

/**
 * 把小票装修组件编译成打印机可识别的文本标记。
 *
 * 各厂商的标签并不通用：飞鹅加粗是 <BOLD>、放大是 <B>；商鹏加粗是 <B>、放大是 <L1>。
 * 因此按打印机厂商选择标签，避免勾了「加粗」却打成放大。
 */
class ReceiptTemplateCompiler
{
    /**
     * 各厂商的排版标签；未单列的厂商回退飞鹅口径。
     *
     * @var array<string, array{center: array{string, string}, bold: array{string, string}, large: array{string, string}, qr: array{string, string}}>
     */
    private const TAGS = [
        'feie' => [
            'center' => ['<C>', '</C>'],
            'bold' => ['<BOLD>', '</BOLD>'],
            'large' => ['<B>', '</B>'],
            'qr' => ['<QR>', '</QR>'],
        ],
        'shangpeng' => [
            'center' => ['<C>', '</C>'],
            'bold' => ['<B>', '</B>'],
            'large' => ['<L1>', '</L1>'],
            'qr' => ['<QRCODE>', '</QRCODE>'],
        ],
    ];

    public const BLOCK_TYPES = [
        'text' => '文本信息',
        'product_header' => '商品表头',
        'product_item' => '商品信息',
        'qr_code' => '二维码',
        'distribution_code' => '分销码',
        'divider' => '分隔线',
        'blank' => '空行',
    ];

    private const EXTRA_VARIABLES = [
        'product_name' => '商品名称',
        'quantity' => '商品数量',
        'amount' => '商品金额',
        'distribution_code' => '分销码',
    ];

    private const DEFAULT_CONTENT = [
        'product_header' => '商品名称        数量    金额',
        // 商品明细由打印服务合并成多行文本，直接复用 items_text 才能拿到真实商品。
        'product_item' => '${items_text}',
        'distribution_code' => '推广码：${distribution_code}',
    ];

    /** @return array<string, string> */
    public function variables(): array
    {
        return [...ReceiptTemplateRenderer::VARIABLES, ...self::EXTRA_VARIABLES];
    }

    /**
     * 按打印场景返回变量面板口径：跑腿、移动门店、经销商各用各的参数。
     * 仅列打印链路真实会填充的参数，避免出现永远为空的占位符。
     *
     * @return array<string, string>
     */
    public function variablesForScene(?string $scene): array
    {
        return ReceiptTemplateRenderer::VARIABLES_BY_SCENE[$scene ?? 'express_pickup']
            ?? ReceiptTemplateRenderer::EXPRESS_VARIABLES;
    }

    /**
     * 各打印场景的默认排版；新建模板或切换打印类型时可一键载入。
     *
     * @return array<int, array{id: string, type: string, props: array{content: string, align: string, font_size: int, bold: int}}>
     */
    public function starterBlocks(?string $scene): array
    {
        $text = static fn (string $content, string $align = 'left', int $bold = 0, int $size = 0): array => [
            'type' => 'text',
            'props' => ['content' => $content, 'align' => $align, 'font_size' => $size, 'bold' => $bold],
        ];
        $simple = static fn (string $type): array => [
            'type' => $type,
            'props' => ['content' => '', 'align' => 'left', 'font_size' => 0, 'bold' => 0],
        ];

        $blocks = match ($scene) {
            'express_pickup' => [
                $text('快递代取', 'center', 1, 1),
                $simple('divider'),
                $text('取件点：${pickup_site}'),
                $text('取件码：${pickup_code}'),
                $text('包裹：${package_info} × ${package_count}'),
                $text('送达：${deliver_building} ${deliver_address}'),
                $text('联系：${contact_name} ${contact_phone}'),
                $text('跑腿费：￥${reward}'),
                $text('期望送达：${expected_at}'),
                $simple('divider'),
                $text('订单号：${order_no}'),
                ['type' => 'qr_code', 'props' => ['content' => '${order_no}', 'align' => 'center', 'font_size' => 0, 'bold' => 0]],
            ],
            'dealer_order' => [
                $text('经销商发货单', 'center', 1, 1),
                $simple('divider'),
                $text('经销商：${dealer_name}（${dealer_level}）'),
                $text('进货单号：${order_no}'),
                $text('收货：${recipient_name} ${recipient_phone}'),
                $text('地址：${shipping_address}'),
                $simple('divider'),
                $text('${items_text}'),
                $simple('divider'),
                $text('件数：${item_count}'),
                $text('进货金额：￥${purchase_amount}', 'left', 1),
                $text('物流：${carrier_name} ${tracking_no}'),
                $text('备注：${remark}'),
                $simple('divider'),
                ['type' => 'qr_code', 'props' => ['content' => '${qrcode}', 'align' => 'center', 'font_size' => 0, 'bold' => 0]],
            ],
            'mobile_store' => [
                $text('${store_name}', 'center', 1, 1),
                $text('${store_tags} · ${fulfillment_mode}', 'center'),
                $simple('divider'),
                $text('订单号：${order_no}'),
                $text('下单时间：${created_at}'),
                $text('收货：${buyer_name} ${buyer_phone}'),
                $text('地址：${delivery_address}'),
                $text('预计送达：${expected_at}'),
                $simple('divider'),
                $text('${items_text}'),
                $simple('divider'),
                $text('商品金额：￥${goods_amount}'),
                $text('配送费：￥${shipping_amount}'),
                $text('打包费：￥${package_fee_amount}'),
                $text('优惠：-￥${discount_amount}'),
                $text('实付：￥${payable_amount}', 'left', 1),
                $text('支付方式：${payment_method}'),
                $text('备注：${remark}'),
                $simple('divider'),
                $text('扫码进店', 'center'),
                ['type' => 'qr_code', 'props' => ['content' => '${store_qr_link}', 'align' => 'center', 'font_size' => 0, 'bold' => 0]],
            ],
            default => [
                $text('${store_name}', 'center', 1, 1),
                $simple('divider'),
                $text('订单号：${order_no}'),
                $text('下单时间：${created_at}'),
                $text('类型：${order_type}'),
                $text('顾客：${buyer_name} ${buyer_phone}'),
                $text('地址：${delivery_address}'),
                $simple('divider'),
                $text('${items_text}'),
                $simple('divider'),
                $text('商品金额：￥${goods_amount}'),
                $text('配送费：￥${shipping_amount}'),
                $text('优惠：-￥${discount_amount}'),
                $text('实付：￥${payable_amount}', 'left', 1),
                $text('备注：${remark}'),
                $simple('divider'),
                $text('扫码进店', 'center'),
                ['type' => 'qr_code', 'props' => ['content' => '${store_qr_link}', 'align' => 'center', 'font_size' => 0, 'bold' => 0]],
            ],
        };

        return array_map(
            static fn (array $block, int $index): array => ['id' => 'starter-'.($index + 1)] + $block,
            $blocks,
            array_keys($blocks),
        );
    }

    /**
     * @param  array<string, mixed>  $template
     * @param  array<string, string>  $variables
     */
    public function compile(array $template, array $variables = [], bool $plain = false, ?string $vendor = null): string
    {
        $tags = $this->tags($vendor);
        $width = ((int) ($template['paper_width'] ?? 58)) === 80 ? 48 : 32;
        // 与 ReceiptTemplateRenderer::render 保持一致：分隔线/空行变量在文本里也能生效。
        $variables = array_merge([
            'divider' => str_repeat('-', $width),
            'blank' => ' ',
        ], $variables);
        $blocks = is_array($template['blocks'] ?? null) ? $template['blocks'] : [];
        $lines = [];
        foreach ($blocks as $block) {
            if (! is_array($block)) {
                continue;
            }
            $type = (string) ($block['type'] ?? 'text');
            $props = is_array($block['props'] ?? null) ? $block['props'] : [];
            if ($type === 'divider') {
                $lines[] = str_repeat('-', $width);

                continue;
            }
            if ($type === 'blank') {
                $lines[] = '';

                continue;
            }
            if ($type === 'qr_code') {
                $value = trim($this->substitute($this->content($props, '${order_no}'), $variables));
                // 参数为空时不打印空二维码，避免扫不出来的残缺码。
                if ($value === '') {
                    continue;
                }
                $lines[] = $plain
                    ? $value
                    : $tags['center'][0].$tags['qr'][0].$this->stripTags($value).$tags['qr'][1].$tags['center'][1];

                continue;
            }
            $content = $this->substitute($this->content($props, self::DEFAULT_CONTENT[$type] ?? ''), $variables);
            foreach (preg_split('/\r\n|\r|\n/', $content) ?: [''] as $line) {
                $lines[] = $this->formatLine($line, $props, $width, $plain, $tags);
            }
        }

        $lines = array_map(
            static fn (string $line): string => mb_strlen($line) > 200 ? mb_substr($line, 0, 200) : $line,
            $lines,
        );

        return mb_substr(implode("\n", $lines), 0, 2000);
    }

    /** @param  array<string, mixed>  $props */
    private function content(array $props, string $default): string
    {
        $content = $props['content'] ?? null;
        if (! is_string($content) || trim($content) === '') {
            return $default;
        }

        return $content;
    }

    /**
     * @param  array<string, mixed>  $props
     * @param  array{center: array{string, string}, bold: array{string, string}, large: array{string, string}, qr: array{string, string}}  $tags
     */
    private function formatLine(string $line, array $props, int $width, bool $plain, array $tags): string
    {
        $align = in_array($props['align'] ?? 'left', ['left', 'center', 'right'], true) ? $props['align'] : 'left';
        $bold = (int) ($props['bold'] ?? 0) > 0;
        $large = (int) ($props['font_size'] ?? 0) > 0;

        if ($plain) {
            $padding = $align === 'center'
                ? max(0, intdiv(max(0, $width - mb_strlen($line)), 2))
                : max(0, $width - mb_strlen($line));

            return in_array($align, ['center', 'right'], true) ? str_repeat(' ', $padding).$line : $line;
        }

        // 加粗与字号是两个独立能力：加粗用厂商的 BOLD 标签，字号用放大标签。
        $inner = $line;
        if ($bold) {
            $inner = $tags['bold'][0].$inner.$tags['bold'][1];
        }
        if ($large) {
            $inner = $tags['large'][0].$inner.$tags['large'][1];
        }
        if ($align === 'center') {
            return $tags['center'][0].$inner.$tags['center'][1];
        }
        if ($align === 'right') {
            return str_repeat(' ', max(0, $width - mb_strlen($line))).$inner;
        }

        return $inner;
    }

    /**
     * @return array{center: array{string, string}, bold: array{string, string}, large: array{string, string}, qr: array{string, string}}
     */
    private function tags(?string $vendor): array
    {
        return self::TAGS[$vendor ?? ''] ?? self::TAGS['feie'];
    }

    /** @param  array<string, string>  $variables */
    private function substitute(string $text, array $variables): string
    {
        return (string) preg_replace_callback(
            '/\$\{([a-z0-9_]+)\}/i',
            static fn (array $matches): string => (string) ($variables[$matches[1]] ?? ''),
            $text,
        );
    }

    private function stripTags(string $value): string
    {
        return str_replace(['<', '>'], '', $value);
    }
}
