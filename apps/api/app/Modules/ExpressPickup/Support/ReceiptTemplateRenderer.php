<?php

namespace App\Modules\ExpressPickup\Support;

class ReceiptTemplateRenderer
{
    /**
     * 可插入的小票变量（后台变量面板与渲染共用一份口径）。
     * 各业务类型另有独立的变量组，见 VARIABLES_BY_SCENE。
     *
     * @var array<string, string>
     */
    public const VARIABLES = [
        'order_no' => '订单号',
        'pickup_site' => '取件点',
        'pickup_code' => '取件码',
        'package_info' => '包裹描述',
        'package_count' => '包裹件数',
        'deliver_building' => '送达楼栋',
        'deliver_address' => '送达地址',
        'contact_name' => '联系人',
        'contact_phone' => '联系电话',
        'reward' => '跑腿费（元）',
        'expected_at' => '期望送达时间',
        'remark' => '备注',
        'created_at' => '下单时间',
        'campus_name' => '校区名称',
        'store_name' => '门店名称',
        'store_phone' => '门店电话',
        'store_address' => '门店地址',
        'order_type' => '订单类型',
        'buyer_name' => '顾客名称',
        'buyer_phone' => '顾客电话',
        'delivery_address' => '配送地址',
        'items_text' => '商品明细',
        'item_count' => '商品件数',
        'goods_amount' => '商品金额（元）',
        'shipping_amount' => '配送费（元）',
        'package_fee_amount' => '包装/打包费（元）',
        'packing_fee_amount' => '打包费（元）',
        'discount_amount' => '优惠金额（元）',
        'payable_amount' => '实付金额（元）',
        'paid_amount' => '已付金额（元）',
        'payment_method' => '支付方式',
        'paid_at' => '支付时间',
        'dealer_name' => '经销商名称',
        'dealer_account' => '经销商账号',
        'dealer_level' => '经销商等级',
        'recipient_name' => '收货人',
        'recipient_phone' => '收货电话',
        'shipping_address' => '收货地址',
        'retail_amount' => '零售合计（元）',
        'purchase_amount' => '进货金额（元）',
        'payment_reference' => '转账流水号',
        'carrier_name' => '物流公司',
        'tracking_no' => '运单号',
        'shipped_at' => '发货时间',
        'qrcode' => '订单二维码',
        'divider' => '分隔线',
        'blank' => '空行',
    ];

    /** 经销商小票变量面板只展示经销商发货场景可用的变量。 */
    public const DEALER_VARIABLES = [
        'order_no' => '进货单号',
        'dealer_name' => '经销商名称',
        'dealer_account' => '经销商账号',
        'dealer_level' => '经销商等级',
        'recipient_name' => '收货人',
        'recipient_phone' => '收货电话',
        'shipping_address' => '收货地址',
        'items_text' => '商品明细',
        'item_count' => '商品件数',
        'retail_amount' => '零售合计（元）',
        'purchase_amount' => '进货金额（元）',
        'remark' => '备注',
        'payment_reference' => '转账流水号',
        'paid_at' => '付款时间',
        'carrier_name' => '物流公司',
        'tracking_no' => '运单号',
        'shipped_at' => '发货时间',
        'qrcode' => '订单二维码',
        'divider' => '分隔线',
        'blank' => '空行',
    ];

    /** 门店小票变量面板只展示门店场景可用的变量。 */
    public const STORE_VARIABLES = [
        'order_no' => '订单号',
        'store_name' => '门店名称',
        'store_phone' => '门店电话',
        'store_address' => '门店地址',
        'order_type' => '订单类型',
        'campus_name' => '校区名称',
        'buyer_name' => '顾客名称',
        'buyer_phone' => '顾客电话',
        'delivery_address' => '配送地址',
        'items_text' => '商品明细',
        'item_count' => '商品件数',
        'goods_amount' => '商品金额（元）',
        'shipping_amount' => '配送费（元）',
        'package_fee_amount' => '包装/打包费（元）',
        'packing_fee_amount' => '打包费（元）',
        'discount_amount' => '优惠金额（元）',
        'payable_amount' => '实付金额（元）',
        'paid_amount' => '已付金额（元）',
        'payment_method' => '支付方式',
        'remark' => '备注',
        'created_at' => '下单时间',
        'paid_at' => '支付时间',
        'distribution_code' => '推广码',
        'store_qr_link' => '门店链接（二维码）',
        'product_qr_link' => '商品链接（二维码）',
        'distribution_qr_link' => '分销邀请链接（二维码）',
        'divider' => '分隔线',
        'blank' => '空行',
    ];

    /**
     * 跑腿（快递代取）小票变量面板口径。
     *
     * @var array<string, string>
     */
    public const EXPRESS_VARIABLES = [
        'order_no' => '订单号',
        'pickup_site' => '取件点',
        'pickup_code' => '取件码',
        'package_info' => '包裹描述',
        'package_count' => '包裹件数',
        'deliver_building' => '送达楼栋',
        'deliver_address' => '送达地址',
        'contact_name' => '联系人',
        'contact_phone' => '联系电话',
        'reward' => '跑腿费（元）',
        'delivery_fee' => '配送费（元）',
        'total' => '合计（元）',
        'expected_at' => '期望送达时间',
        'remark' => '备注',
        'created_at' => '下单时间',
        'campus_name' => '校区名称',
        'divider' => '分隔线',
        'blank' => '空行',
    ];

    /**
     * 移动门店（线上商城的线上外卖店、零食店等配送到手的店铺）小票变量面板口径。
     *
     * @var array<string, string>
     */
    public const MOBILE_STORE_VARIABLES = [
        'store_name' => '店铺名称',
        'store_tags' => '店铺品类',
        'store_phone' => '店铺电话',
        'store_address' => '店铺地址',
        'campus_name' => '校区名称',
        'order_no' => '订单号',
        'order_type' => '订单类型',
        'fulfillment_mode' => '履约方式',
        'pickup_code' => '取货号',
        'created_at' => '下单时间',
        'paid_at' => '支付时间',
        'expected_at' => '预计送达时间',
        'buyer_name' => '收货人',
        'buyer_phone' => '收货电话',
        'delivery_address' => '收货地址',
        'items_text' => '商品明细',
        'item_count' => '商品件数',
        'goods_amount' => '商品金额（元）',
        'shipping_amount' => '配送费（元）',
        'package_fee_amount' => '包装费（元）',
        'packing_fee_amount' => '打包费（元）',
        'discount_amount' => '优惠金额（元）',
        'payable_amount' => '实付金额（元）',
        'paid_amount' => '已付金额（元）',
        'payment_method' => '支付方式',
        'remark' => '备注',
        'distribution_code' => '推广码',
        'store_qr_link' => '门店链接（二维码）',
        'product_qr_link' => '商品链接（二维码）',
        'distribution_qr_link' => '分销邀请链接（二维码）',
        'divider' => '分隔线',
        'blank' => '空行',
    ];

    /** 各打印场景对应的变量面板口径；未单列的场景沿用门店订单变量。 */
    public const VARIABLES_BY_SCENE = [
        'express_pickup' => self::EXPRESS_VARIABLES,
        'mobile_store' => self::MOBILE_STORE_VARIABLES,
        'store_order' => self::STORE_VARIABLES,
        'delivery' => self::STORE_VARIABLES,
        'pickup' => self::STORE_VARIABLES,
        'dine_in' => self::STORE_VARIABLES,
        'wechat_reserve' => self::STORE_VARIABLES,
        'dealer_order' => self::DEALER_VARIABLES,
    ];

    /**
     * @param  array<string, string>  $variables
     */
    public function render(string $template, array $variables, int $paperWidth = 58): string
    {
        $width = $paperWidth === 80 ? 48 : 32;
        $variables = array_merge([
            'divider' => str_repeat('-', $width),
            'blank' => ' ',
        ], $variables);

        $content = (string) preg_replace_callback(
            '/\$\{([a-z0-9_]+)\}/i',
            static fn (array $matches): string => (string) ($variables[$matches[1]] ?? ''),
            $template,
        );

        $lines = preg_split('/\r\n|\r|\n/', $content) ?: [];
        $lines = array_map(static fn (string $line): string => mb_strlen($line) > 200 ? mb_substr($line, 0, 200) : $line, $lines);

        return mb_substr(implode("\n", $lines), 0, 2000);
    }
}
