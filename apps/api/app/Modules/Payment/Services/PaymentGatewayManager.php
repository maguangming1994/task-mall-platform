<?php

namespace App\Modules\Payment\Services;

use App\Modules\Payment\Contracts\PaymentGateway;
use App\Modules\Payment\Contracts\WechatPaymentGateway;
use App\Modules\Saobei\Contracts\SaobeiPayGateway;

class PaymentGatewayManager
{
    public function __construct(
        private readonly WechatPaymentGateway $wechat,
        private readonly SaobeiPayGateway $saobei,
    ) {}

    public function for(string $channel): PaymentGateway
    {
        return $channel === 'saobei' ? $this->saobei : $this->wechat;
    }
}
