<?php

namespace App\Modules\Task\Services;

use App\Modules\Robot\Models\RobotXpCredential;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * 阿里云盘「个人账号授权」管理。
 *
 * 背景：阿里云盘已关闭未登录的下载接口，个人开发者申请也暂停，
 * 因此在企业 OAuth 审核通过前，允许用管理员自己的账号登录态做中转下载。
 * 凭证加密存库（robot_xp_credentials.provider = alipan_personal），界面只显示掩码。
 *
 * 注意：access_token 有效期有限；只有同时配置了 client_id / client_secret
 * （例如后续官方应用审核通过）才支持自动刷新，否则过期后需要重新授权。
 */
class AliyunDriveAccountService
{
    public const PROVIDER = 'alipan_personal';

    /** 手动粘贴 token 时的校验接口（2026-12 抓包实测）。 */
    private const USER_INFO_URL = 'https://user.aliyundrive.com/v2/user/get';

    private const REFRESH_PATH = '/oauth/access_token';

    /** @return array{connected:bool,nickname:?string,user_id:?string,drive_id:?string,access_token_preview:?string,expires_at:?string,expired:bool,can_refresh:bool} */
    public function snapshot(): array
    {
        $stored = $this->stored();

        return [
            'connected' => ($stored['access_token'] ?? '') !== '',
            'nickname' => $stored['nickname'] ?? null,
            'user_id' => $stored['user_id'] ?? null,
            'drive_id' => $stored['drive_id'] ?? null,
            'access_token_preview' => $this->mask((string) ($stored['access_token'] ?? '')),
            'expires_at' => $stored['expires_at'] ?? null,
            'expired' => $this->expired(),
            'seconds_remaining' => $this->secondsRemaining(),
            'needs_reauth' => ($stored['access_token'] ?? '') !== '' && $this->expired(),
            'can_refresh' => ($stored['refresh_token'] ?? '') !== '' && ($stored['client_id'] ?? '') !== '' && ($stored['client_secret'] ?? '') !== '',
        ];
    }

    /**
     * 绑定账号：先用 token 请求用户信息，验证有效并拿到 drive_id，再落库。
     *
     * @param  array{access_token:string,refresh_token?:string,client_id?:string,client_secret?:string,expires_in?:int}  $input
     */
    public function connect(array $input): array
    {
        $accessToken = trim((string) ($input['access_token'] ?? ''));
        if ($accessToken === '') {
            throw ValidationException::withMessages(['access_token' => ['请粘贴登录后的 access_token。']]);
        }

        // 授权向导换 token 时响应里已带昵称/drive_id，直接复用，避免多调一次不稳定的用户接口。
        $profile = $input['profile'] ?? $this->fetchProfile($accessToken);
        $expiresIn = max(300, (int) ($input['expires_in'] ?? 7200));

        $record = $this->record() ?? new RobotXpCredential(['provider' => self::PROVIDER]);
        $record->api_key = json_encode([
            'access_token' => $accessToken,
            'refresh_token' => trim((string) ($input['refresh_token'] ?? '')),
            'client_id' => trim((string) ($input['client_id'] ?? '')),
            'client_secret' => trim((string) ($input['client_secret'] ?? '')),
            'expires_at' => now()->addSeconds($expiresIn)->toIso8601String(),
            'nickname' => $profile['nickname'],
            'user_id' => $profile['user_id'],
            'drive_id' => $profile['drive_id'],
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $record->save();

        return $this->snapshot();
    }

    public function disconnect(): void
    {
        $this->record()?->delete();
    }

    /** 给下载流程使用的有效 token；过期且可刷新时自动刷新。 */
    public function accessToken(): ?string
    {
        $stored = $this->stored();
        if (($stored['access_token'] ?? '') === '') {
            return null;
        }
        if (! $this->expired()) {
            return $stored['access_token'];
        }
        if (! $this->snapshot()['can_refresh']) {
            throw ValidationException::withMessages(['source_url' => ['网盘账号授权已过期，请到后台重新粘贴 token；素材也可以改用 ZIP 或批量上传。']]);
        }

        return $this->refresh($stored);
    }

    public function driveId(): ?string
    {
        return $this->stored()['drive_id'] ?? null;
    }

    public function connected(): bool
    {
        return ($this->stored()['access_token'] ?? '') !== '';
    }

    /** @return array{nickname:?string,user_id:?string,drive_id:?string} */
    private function fetchProfile(string $accessToken): array
    {
        try {
            $response = Http::withToken($accessToken)->acceptJson()->connectTimeout(5)->timeout(15)
                ->post(self::USER_INFO_URL, []);
        } catch (Throwable $exception) {
            throw ValidationException::withMessages(['access_token' => ['无法连接阿里云盘：'.mb_substr($exception->getMessage(), 0, 120)]]);
        }
        if (! $response->successful()) {
            throw ValidationException::withMessages(['access_token' => ['token 校验失败（HTTP '.$response->status().'）。请改用上方「扫码 / 登录授权」，它会自动完成校验。']]);
        }

        return [
            'nickname' => $response->json('nick_name') ?? $response->json('name'),
            'user_id' => $response->json('user_id'),
            'drive_id' => $response->json('default_drive_id') ?? $response->json('drive_id'),
        ];
    }

    /** @param array<string,mixed> $stored */
    private function refresh(array $stored): string
    {
        // refresh_token 是一次性的（阿里云盘 OAuth）：刷完拿到的新 refresh_token 必须立刻落库，
        // 丢了就回不到过期前的状态，用户得重新扫码。HTTP 异常 / DB save 失败都要兜住。
        $response = null;
        try {
            $response = Http::asForm()->acceptJson()->connectTimeout(5)->timeout(15)
                ->post(AliyunDriveShareClient::API_BASE.self::REFRESH_PATH, [
                    'grant_type' => 'refresh_token',
                    'client_id' => $stored['client_id'],
                    'client_secret' => $stored['client_secret'],
                    'refresh_token' => $stored['refresh_token'],
                ]);
        } catch (Throwable $exception) {
            throw ValidationException::withMessages(['source_url' => [
                '网盘授权刷新时网络异常（'.mb_substr($exception->getMessage(), 0, 100).'），请稍后重试。若持续出现请改用 ZIP 或批量上传。',
            ]]);
        }
        $token = trim((string) ($response->json('access_token') ?? ''));
        if (! $response->successful() || $token === '') {
            throw ValidationException::withMessages(['source_url' => ['网盘授权刷新失败（HTTP '.$response->status().'），请重新绑定账号，或改用 ZIP / 批量上传。']]);
        }

        $newRefreshToken = $response->json('refresh_token') ?? $stored['refresh_token'];
        $newExpiresAt = now()->addSeconds((int) ($response->json('expires_in') ?? 7200))->toIso8601String();
        $payload = json_encode([
            ...$stored,
            'access_token' => $token,
            'refresh_token' => $newRefreshToken,
            'expires_at' => $newExpiresAt,
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        // DB 断链兜底：阿里云盘 refresh_token 是一次性的，丢了用户就要重新扫码。
        // 先落库，失败则重试一次；再失败就把新 token 临时进 Cache 900 秒，
        // 让当前请求至少能用；后台运维稍后排查 DB。
        try {
            $record = $this->record();
            $record->api_key = $payload;
            $record->save();
        } catch (Throwable $e) {
            try {
                // 重试一次，给数据库 1s 恢复时间
                usleep(1_000_000);
                $this->record()->update(['api_key' => $payload]);
            } catch (Throwable $e2) {
                Cache::put('alipan.token_refresh_fallback', $payload, 900);
                // 日志，不要静默吞掉
                report(new \RuntimeException('阿里云盘 refresh_token 落库失败，临时进 Cache 兜底。', 0, $e2));
            }
        }

        return $token;
    }

    private function expired(): bool
    {
        $expiresAt = $this->stored()['expires_at'] ?? null;
        if (! is_string($expiresAt) || $expiresAt === '') {
            return false;
        }

        // 提前 5 分钟视为过期，避免下载中途失效。
        return now()->greaterThanOrEqualTo(now()->parse($expiresAt)->subMinutes(5));
    }

    private function secondsRemaining(): int
    {
        $expiresAt = $this->stored()['expires_at'] ?? null;
        if (! is_string($expiresAt) || $expiresAt === '') {
            return 0;
        }

        return max(0, (int) now()->diffInSeconds(now()->parse($expiresAt), false));
    }

    /** @return array<string,mixed> */
    private function stored(): array
    {
        $value = $this->record()?->api_key;
        if (! filled($value)) {
            return [];
        }
        $decoded = json_decode((string) $value, true);

        return is_array($decoded) ? $decoded : [];
    }

    private function record(): ?RobotXpCredential
    {
        return RobotXpCredential::query()->where('provider', self::PROVIDER)->first();
    }

    private function mask(string $value): ?string
    {
        if ($value === '') {
            return null;
        }

        return strlen($value) <= 8 ? '****' : substr($value, 0, 4).str_repeat('*', 8).substr($value, -4);
    }
}
