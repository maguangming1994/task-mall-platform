<?php

namespace App\Modules\Payment\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentCashierSetting extends Model
{
    protected $fillable = ['brand_name', 'payment_description', 'footer_tip'];

    public static function current(): self
    {
        return self::query()->firstOrCreate([], [
            'brand_name' => '任务商城',
            'payment_description' => '请选择支付方式并完成付款',
            'footer_tip' => '支付结果以订单状态为准',
        ]);
    }
}
