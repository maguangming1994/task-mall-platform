<?php

namespace Tests\Feature;

use App\Modules\Robot\Models\RobotXpCredential;
use App\Modules\Task\Services\AliyunDriveAuthCodeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AliyunDriveAuthCodeFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_callback_code_is_exchanged_for_token_and_stored(): void
    {
        Http::fake([
            'api.aliyundrive.com/token/get' => Http::response([
                'access_token' => 'wizard-access-token', 'refresh_token' => 'wizard-refresh', 'expires_in' => 7200,
                'nick_name' => '授权小号', 'user_id' => 'u-7', 'default_drive_id' => 'drive-7',
            ]),
        ]);

        $auth = app(AliyunDriveAuthCodeService::class);
        $link = $auth->authorizeUrl();
        $this->assertStringContainsString('client_id=', $link['authorize_url']);
        $this->assertStringContainsString('state='.$link['state'], $link['authorize_url']);

        // 用户粘贴整段回调 URL，服务端应能自行取出 code。
        $account = $auth->exchange($link['state'], 'https://www.alipan.com/sign/callback?code=login-code-123&state='.$link['state']);

        $this->assertTrue($account['connected']);
        $this->assertSame('授权小号', $account['nickname']);
        $this->assertSame('wizard-access-token', $this->storedToken());
        Http::assertSent(fn ($request): bool => str_contains($request->url(), 'api.aliyundrive.com/token/get')
            && $request['code'] === 'login-code-123');
    }

    public function test_state_cannot_be_replayed(): void
    {
        Http::fake([
            'api.aliyundrive.com/token/get' => Http::response(['access_token' => 't-1', 'default_drive_id' => 'drive-1']),
        ]);

        $auth = app(AliyunDriveAuthCodeService::class);
        $link = $auth->authorizeUrl();
        $auth->exchange($link['state'], 'login-code-123');

        $this->expectException(ValidationException::class);
        $auth->exchange($link['state'], 'login-code-123');
    }

    private function storedToken(): string
    {
        $record = RobotXpCredential::query()->where('provider', 'alipan_personal')->firstOrFail();
        $decoded = json_decode((string) $record->api_key, true);

        return (string) ($decoded['access_token'] ?? '');
    }
}
