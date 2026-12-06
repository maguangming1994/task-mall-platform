<?php

namespace App\Console\Commands;

use App\Modules\Yunlaba\DTO\DeliveryOrderData;
use App\Modules\Yunlaba\DTO\StoreMappingData;
use App\Modules\Yunlaba\Models\YunlabaStoreMapping;
use App\Modules\Yunlaba\Services\YunlabaClient;
use App\Modules\Yunlaba\Services\YunlabaPayloadFactory;
use App\Modules\Yunlaba\Services\YunlabaSettingsService;
use Illuminate\Console\Command;
use Throwable;

class YunlabaHealthCheck extends Command
{
    protected $signature = 'yunlaba:health-check {--shop= : 已授权的云喇叭 shopId，提供时额外干跑 order.create}';

    protected $description = '云喇叭真实链路连通性检查（shop.bind.msg / order.create），输出脱敏，不打印密钥。';

    public function handle(YunlabaSettingsService $settings, YunlabaClient $client, YunlabaPayloadFactory $payloads): int
    {
        $snapshot = $settings->snapshot();
        $this->info('云喇叭配置状态：');
        $this->line('  enabled   : '.($snapshot['enabled'] ? 'true' : 'false'));
        $this->line('  ready     : '.($snapshot['ready'] ? 'true' : 'false'));
        $this->line('  source    : '.$snapshot['source']);
        $this->line('  app_id    : '.$snapshot['app_id']);
        $this->line('  base_url  : '.$snapshot['base_url']);
        $this->line('  secret    : '.($snapshot['app_secret']['masked'] ?? '未配置'));
        $this->line('  callback  : '.$snapshot['callback_url']);

        if (! $snapshot['ready']) {
            $this->error('云喇叭凭据不完整，无法进行连通性检查。请在后台面板或 .env 配置 source / app_id / app_secret。');

            return self::FAILURE;
        }

        $shopId = trim((string) $this->option('shop'));
        $ok = true;

        // 1. shop.bind.msg：验证端点可达 + 签名正确 + 报文可解析
        try {
            $probeShop = $shopId !== '' ? $shopId : 'health-check-'.bin2hex(random_bytes(4));
            $response = $client->bindStore($payloads->storeMapping(new StoreMappingData(
                (string) $snapshot['source'],
                $probeShop,
                $probeShop,
                YunlabaStoreMapping::KIND_STORE,
                'health-check',
                '健康检查门店',
                '健康检查地址',
                '13800000000',
            )));
            $this->info('shop.bind.msg 调用成功：shop_id='.$client->externalShopId($response, $probeShop));
        } catch (Throwable $e) {
            $this->error('shop.bind.msg 调用失败：'.$e->getMessage());
            $ok = false;
        }

        // 2. 提供 --shop 时干跑 order.create，并立即取消以避免遗留测试单
        if ($shopId !== '') {
            $orderId = (string) time();
            $orderNo = 'HEALTH-'.date('YmdHis').'-'.random_int(1000, 9999);
            try {
                $createResponse = $client->createOrder($payloads->create(new DeliveryOrderData(
                    'store_order',
                    $orderNo,
                    $orderId,
                    $shopId,
                    '健康检查门店',
                    '健康检查地址',
                    '13800000000',
                    '测试收件人',
                    '13900000000',
                    '健康检查收件地址',
                    [['name' => '健康检查商品', 'quantity' => 1]],
                    1,
                    null,
                    '健康检查测试单',
                )));
                $externalNo = $client->externalOrderNo($createResponse, $orderId);
                $this->info('order.create 调用成功：order_id='.$externalNo);
                try {
                    $client->cancelOrder($payloads->cancel($orderId, '健康检查测试单，立即取消。', $shopId));
                    $this->info('order.cancel.push 已调用，测试单已清理。');
                } catch (Throwable $e) {
                    $this->warn('order.create 成功但清理取消失败：'.$e->getMessage().'（请在云喇叭后台手动取消 '.$externalNo.'）');
                }
            } catch (Throwable $e) {
                $this->error('order.create 调用失败：'.$e->getMessage());
                $ok = false;
            }
        } else {
            $this->line('未提供 --shop，跳过 order.create 干跑。');
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
