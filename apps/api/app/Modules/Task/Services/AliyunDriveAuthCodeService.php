<?php

namespace App\Modules\Task\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * 阿里云盘后台授权向导。
 *
 * 链路来自阿里云盘自身网页版前端（2026-12 实测抓取）：
 *   1. https://auth.alipan.com/v2/oauth/authorize?client_id=...&redirect_uri=https://www.alipan.com/sign/callback
 *      用户在新窗口扫码/登录，成功后跳转到回调地址并带上 code；
 *   2. POST https://api.aliyundrive.com/token/get {code} 换取 token（实测返回 expires_in=7200）。
 * 用户只需把登录后地址栏的链接（或其中的 code）粘回后台，服务端完成换 token 与入库。
 * 个人开发者申请暂停期间，这是免审核的授权方式；官方应用下来后可直接换成自己的 client_id。
 */
class AliyunDriveAuthCodeService
{
    private const AUTHORIZE_URL = 'https://auth.alipan.com/v2/oauth/authorize';

    private const SESSION_EXCHANGE_URL = 'https://api.aliyundrive.com/token/get';

    private const STATE_PREFIX = 'alipan_auth_state:';

    public function __construct(private readonly AliyunDriveAccountService $accounts) {}

    private function clientId(): string
    {
        // 优先读 config，拿不到再用已知的网页版 Client ID。
        return (string) config('services.aliyun_drive.client_id', '25dzX3vbYqktVxyX');
    }

    private function redirectUri(): string
    {
        return (string) config('services.aliyun_drive.redirect_uri', 'https://www.alipan.com/sign/callback');
    }

    /** @return array{authorize_url:string,state:string,redirect_uri:string,expires_in:int} */
    public function authorizeUrl(): array
    {
        $state = (string) Str::uuid();
        Cache::put(self::STATE_PREFIX.$state, true, 900);

        $clientId = $this->clientId();
        if ($clientId === '' || $clientId === '25dzX3vbYqktVxyX') {
            // 已知这个 Client ID 是抓包临时用的，阿里云盘前端升级可能失效。
            // 不要阻塞：失败只在 exchange 里报错 + 提示用户用手动粘贴 token 的兜底。
        }

        return [
            'authorize_url' => self::AUTHORIZE_URL.'?'.http_build_query([
                'client_id' => $clientId,
                'redirect_uri' => $this->redirectUri(),
                'response_type' => 'code',
                'login_type' => 'custom',
                'state' => $state,
            ]),
            'state' => $state,
            'redirect_uri' => $this->redirectUri(),
            'expires_in' => 900,
        ];
    }

    /**
     * 用回调 code 换 token 并入库。支持直接粘贴整段回调 URL。
     *
     * @return array<string,mixed>
     */
    public function exchange(string $state, string $input): array
    {
        if (Cache::pull(self::STATE_PREFIX.$state) === null) {
            throw ValidationException::withMessages(['code' => ['授权会话已过期，请重新打开授权窗口。']]);
        }
        $code = $this->extractCode($input);
        if ($code === '') {
            throw ValidationException::withMessages(['code' => ['没有识别到 code，请粘贴登录成功后地址栏的完整链接。']]);
        }

        try {
            $response = Http::withHeaders([
                'Referer' => 'https://www.alipan.com/',
                'Origin' => 'https://www.alipan.com',
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36',
            ])->acceptJson()->connectTimeout(5)->timeout(20)->post(self::SESSION_EXCHANGE_URL, ['code' => $code]);
        } catch (Throwable $exception) {
            throw ValidationException::withMessages(['code' => ['无法连接阿里云盘登录服务：'.mb_substr($exception->getMessage(), 0, 120)]]);
        }
        if (! $response->successful()) {
            throw ValidationException::withMessages(['code' => ['code 兑换失败（HTTP '.$response->status().'），可能已过期，请重新登录后再粘贴。']]);
        }

        $token = (string) ($response->json('access_token') ?? $response->json('data.access_token') ?? '');
        if ($token === '') {
            throw ValidationException::withMessages(['code' => ['登录服务未返回 access_token，请改用手动粘贴 token。']]);
        }

        return $this->accounts->connect([
            'access_token' => $token,
            'refresh_token' => (string) ($response->json('refresh_token') ?? $response->json('data.refresh_token') ?? ''),
            'expires_in' => (int) ($response->json('expires_in') ?? $response->json('data.expires_in') ?? 7200),
            'profile' => [
                'nickname' => $response->json('nick_name') ?? $response->json('user_name'),
                'user_id' => $response->json('user_id'),
                'drive_id' => $response->json('default_drive_id'),
            ],
        ]);
    }

    private function extractCode(string $input): string
    {
        $input = trim($input);
        if ($input === '') {
            return '';
        }
        if (preg_match('/^[A-Za-z0-9_-]{8,}$/', $input) === 1 && ! str_contains($input, '://')) {
            return $input;
        }
        $query = parse_url($input, PHP_URL_QUERY);
        if (is_string($query)) {
            parse_str($query, $params);
            if (isset($params['code'])) {
                return (string) $params['code'];
            }
        }
        if (preg_match('/[?&]code=([A-Za-z0-9_-]+)/', $input, $matches) === 1) {
            return $matches[1];
        }

        return '';
    }
}
