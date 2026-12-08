<?php

namespace App\Console\Commands;

use App\Modules\Yunlaba\Services\YunlabaClient;
use Illuminate\Console\Command;

class YunlabaVerifyCallback extends Command
{
    protected $signature = 'yunlaba:verify-callback {file : 云喇叭真实回调报文 JSON 文件路径}';

    protected $description = '用当前 app_secret 校验真实回调节奏的验签口径（只输出字段与命中口径，不打印密钥）。';

    public function handle(YunlabaClient $client): int
    {
        $path = (string) $this->argument('file');
        if (! is_file($path) || ! is_readable($path)) {
            $this->error('回调报文文件不存在或不可读：'.$path);

            return self::FAILURE;
        }

        try {
            $payload = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable $exception) {
            $this->error('回调报文不是合法 JSON：'.$exception->getMessage());

            return self::FAILURE;
        }
        if (! is_array($payload)) {
            $this->error('回调报文顶层必须是 JSON 对象。');

            return self::FAILURE;
        }

        $result = $client->callbackSignatureValidation($payload);
        $this->line('顶层字段：'.implode(', ', array_keys($payload)));
        $this->line('body 类型：'.get_debug_type($payload['body'] ?? null));
        $this->line('sign    ：'.(trim((string) ($payload['sign'] ?? '')) !== '' ? '已携带' : '未携带'));

        if ($result['valid']) {
            $label = $result['scheme'] === 'documented' ? 'body/cmd/source/timestamp/version 五字段' : '全部字段';
            $this->info('签名有效，命中口径：'.$label);

            return self::SUCCESS;
        }

        $this->error('签名无效：五字段口径与全字段口径均不匹配，请核对该回调来源或 app_secret。');

        return self::FAILURE;
    }
}
