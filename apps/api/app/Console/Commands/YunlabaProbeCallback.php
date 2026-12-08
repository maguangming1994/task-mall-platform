<?php

namespace App\Console\Commands;

use App\Modules\Yunlaba\Models\YunlabaDelivery;
use App\Modules\Yunlaba\Services\YunlabaSettingsService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * 构造一条「真实骑手」风格的签名回调请求，打到本系统回调接口，
 * 用于在云喇叭真实推送缺失时验证验签、订单匹配与状态推进逻辑。
 */
class YunlabaProbeCallback extends Command
{
    protected $signature = 'yunlaba:probe-callback
        {delivery : 配送单 ID 或外部订单号}
        {--status=1 : 配送状态（1收餐入箱 2配送中 3已送达 4商家出餐 5骑手到店取餐）}
        {--rider=王师傅 : 骑手姓名}
        {--phone=13912345678 : 骑手电话}';

    protected $description = '用模拟真实骑手数据构造签名回调，验证云喇叭回调接口逻辑';

    public function handle(YunlabaSettingsService $settings): int
    {
        $delivery = $this->resolveDelivery((string) $this->argument('delivery'));
        if ($delivery === null) {
            $this->error('未找到对应配送单。');

            return self::FAILURE;
        }

        $effective = $settings->effective();
        $secret = (string) $effective['app_secret'];
        if ($secret === '') {
            $this->error('云喇叭 app_secret 未配置。');

            return self::FAILURE;
        }

        $orderId = (string) ($delivery->external_order_id ?: $delivery->external_order_no);
        $body = json_encode([
            'orderId' => $orderId,
            'logisticsStatus' => (int) $this->option('status'),
            'courierName' => (string) $this->option('rider'),
            'courierPhone' => (string) $this->option('phone'),
            'latitude' => (float) ($delivery->rider_latitude ?? 45.776138),
            'longitude' => (float) ($delivery->rider_longitude ?? 131.0320008),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        $params = [
            'body' => $body,
            'cmd' => 'order.DeliveryStateSync',
            'source' => (string) $effective['source'],
            'timestamp' => (string) time(),
            'version' => 'v1.0',
        ];
        ksort($params);
        $canonical = implode('&', array_map(
            static fn (string $key, string $value): string => $key.'='.$value,
            array_keys($params),
            array_values($params),
        ));
        $params['sign'] = strtoupper(md5($canonical.$secret));

        $response = Http::asForm()
            ->acceptJson()
            ->timeout(15)
            ->post(rtrim((string) config('app.url'), '/').'/api/v1/yunlaba/callback', $params);

        $this->line('order_id: '.$orderId);
        $this->line('HTTP '.$response->status());
        $this->line($response->body());

        return $response->successful() ? self::SUCCESS : self::FAILURE;
    }

    private function resolveDelivery(string $key): ?YunlabaDelivery
    {
        $query = YunlabaDelivery::query();
        $delivery = ctype_digit($key) ? (clone $query)->find((int) $key) : null;

        return $delivery
            ?? $query->where('external_order_id', $key)->orWhere('external_order_no', $key)->first();
    }
}
