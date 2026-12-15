<?php

namespace App\Modules\Robot\Services;

use App\Modules\Robot\Exceptions\XpRobotException;
use App\Modules\Robot\Models\RobotXpCredential;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class XpRobotSettingsService
{
    private const PROVIDER = 'xp';

    /**
     * 返回明文凭据供超级管理员核对并复制到本地环境。
     * 仅供 AdminSecretRevealController 调用，禁止进入普通快照与审计载荷。
     *
     * @return array<string, array{value: ?string, source: string}>
     */
    public function revealSecrets(): array
    {
        $record = $this->record();
        $stored = $this->storedApiKey($record);
        $environment = $this->nullableString(config('services.xp.api_key'));
        $inboundToken = $this->nullableString($record?->inbound_token);

        return [
            'api_key' => [
                'value' => filled($stored) ? $stored : $environment,
                'source' => filled($stored) ? 'backend' : (filled($environment) ? 'env' : 'none'),
            ],
            'base_url' => ['value' => rtrim((string) config('services.xp.base_url'), '/'), 'source' => 'configuration'],
            'inbound_token' => ['value' => $inboundToken, 'source' => filled($inboundToken) ? 'backend' : 'none'],
        ];
    }

    /** @return array<string, mixed> */
    public function snapshot(): array
    {
        $record = $this->record();
        $stored = $this->storedApiKey($record);
        $environment = $this->nullableString(config('services.xp.api_key'));
        $apiKey = filled($stored) ? $stored : $environment;

        return [
            'configured' => filled($apiKey),
            'masked' => $this->mask($apiKey),
            'source' => filled($stored) ? 'backend' : (filled($environment) ? 'env' : 'none'),
            'base_url' => rtrim((string) config('services.xp.base_url'), '/'),
            'last_tested_at' => $record?->last_tested_at?->toIso8601String(),
            'last_test_status' => $record?->last_test_status,
            'last_test_message' => $record?->last_test_message,
        ];
    }

    public function apiKey(): string
    {
        $stored = $this->storedApiKey($this->record());
        $apiKey = filled($stored) ? $stored : $this->nullableString(config('services.xp.api_key'));
        if (! filled($apiKey)) {
            throw ValidationException::withMessages([
                'api_key' => '请先配置 XP API Key，或通过 XP_API_KEY 环境变量提供。',
            ]);
        }

        return $apiKey;
    }

    /** 读取或首次生成 XP 入站 Webhook 校验令牌。 */
    public function inboundToken(): string
    {
        $record = $this->record() ?? new RobotXpCredential(['provider' => self::PROVIDER]);
        $token = $this->nullableString($record->inbound_token);
        if ($token === null) {
            $token = bin2hex(random_bytes(24));
            $record->inbound_token = $token;
            $record->save();
        }

        return $token;
    }

    public function inboundTokenMatches(string $token): bool
    {
        $stored = $this->nullableString($this->record()?->inbound_token);

        return $stored !== null && $token !== '' && hash_equals($stored, $token);
    }

    /** @return array<string, mixed> */
    public function regenerateInboundToken(): array
    {
        $record = $this->record() ?? new RobotXpCredential(['provider' => self::PROVIDER]);
        $record->inbound_token = bin2hex(random_bytes(24));
        $record->save();
        $token = (string) $record->inbound_token;

        return [
            'url' => rtrim((string) config('app.url'), '/').'/api/v1/robot/xp/inbound?token='.$token,
            'token' => $token,
            'notice' => '旧令牌立即失效，请同步更新 XP 控制台的回调地址。',
        ];
    }

    /** @return array<string, mixed> */
    public function update(?string $apiKey, bool $clear): array
    {
        $record = $this->record() ?? new RobotXpCredential(['provider' => self::PROVIDER]);
        if ($clear) {
            $record->api_key = null;
        } elseif (filled($apiKey)) {
            $record->api_key = trim((string) $apiKey);
        }
        $record->last_tested_at = null;
        $record->last_test_status = null;
        $record->last_test_message = null;
        $record->save();

        return $this->snapshot();
    }

    /** @return array{accepted:bool,tested_at:string,message:string,device_count:int,online_count:int} */
    public function test(XpRobotClient $client): array
    {
        try {
            $devices = $client->devices();
        } catch (XpRobotException $exception) {
            $message = 'XP 连接测试失败，请检查 API Key、服务地址和网络状态。';
            $this->recordTest('failed', $message);
            throw $exception;
        }

        $message = 'XP 连接成功，设备列表读取正常。';
        $this->recordTest('success', $message);

        return [
            'accepted' => true,
            'tested_at' => now()->toIso8601String(),
            'message' => $message,
            'device_count' => $devices['total'],
            'online_count' => $devices['online_count'],
        ];
    }

    private function record(): ?RobotXpCredential
    {
        return RobotXpCredential::query()->where('provider', self::PROVIDER)->first();
    }

    private function storedApiKey(?RobotXpCredential $record): ?string
    {
        if ($record === null) {
            return null;
        }
        try {
            return $this->nullableString($record->api_key);
        } catch (Throwable $exception) {
            throw new RuntimeException('The stored XP credential is unavailable.', 0, $exception);
        }
    }

    private function recordTest(string $status, string $message): void
    {
        $record = $this->record() ?? new RobotXpCredential(['provider' => self::PROVIDER]);
        $record->forceFill([
            'last_tested_at' => now(),
            'last_test_status' => $status,
            'last_test_message' => $message,
        ])->save();
    }

    private function nullableString(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function mask(?string $value): ?string
    {
        if (! filled($value)) {
            return null;
        }

        return strlen($value) <= 4 ? '****' : str_repeat('*', max(4, strlen($value) - 4)).substr($value, -4);
    }
}
