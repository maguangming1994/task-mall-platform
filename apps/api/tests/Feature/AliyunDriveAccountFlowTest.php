<?php

namespace Tests\Feature;

use App\Modules\Task\Services\AliyunDriveAccountService;
use App\Modules\Task\Services\AliyunDriveShareClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AliyunDriveAccountFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_connect_validates_token_and_stores_it_encrypted(): void
    {
        Http::fake(['user.aliyundrive.com/v2/user/get' => Http::response([
            'nick_name' => '素材小号', 'user_id' => 'u-1', 'default_drive_id' => 'drive-1',
        ])]);

        $accounts = app(AliyunDriveAccountService::class);
        $snapshot = $accounts->connect(['access_token' => 'personal-access-token-123456', 'refresh_token' => 'r-1']);

        $this->assertTrue($snapshot['connected']);
        $this->assertSame('素材小号', $snapshot['nickname']);
        $this->assertSame('drive-1', $snapshot['drive_id']);
        $this->assertStringNotContainsString('personal-access-token-123456', json_encode($snapshot));
        $cipher = (string) DB::table('robot_xp_credentials')->where('provider', 'alipan_personal')->value('api_key');
        $this->assertStringNotContainsString('personal-access-token-123456', $cipher);

        $accounts->disconnect();
        $this->assertFalse($accounts->connected());
    }

    public function test_share_import_falls_back_to_authorized_account_transfer(): void
    {
        $this->bindAccount();
        Http::fake([
            'api.alipan.com/v2/share_link/get_share_token' => Http::response(['share_token' => 'share-token']),
            'api.alipan.com/adrive/v3/file/list' => Http::response(['items' => [
                ['file_id' => 'file-1', 'name' => '门头.jpg', 'type' => 'file', 'size' => 2048],
            ]]),
            // 匿名下载已关闭。
            'api.alipan.com/v2/file/get_share_link_download_url' => Http::response([], 410),
            // 2026-12 抓包实测：转存走 aliyundrive 主机的 v4/batch。
            'api.aliyundrive.com/adrive/v4/batch' => Http::response(['responses' => [['body' => ['file_id' => 'saved-1'], 'status' => 201]]]),
            'api.aliyundrive.com/v2/file/get_download_url' => Http::response(['url' => 'https://cdn.aliyundrive.com/real.jpg']),
            'api.aliyundrive.com/v2/recyclebin/trash' => Http::response([], 204),
            'cdn.aliyundrive.com/*' => Http::response('image-bytes', 200),
        ]);

        $files = app(AliyunDriveShareClient::class)->fetchImages('https://www.alipan.com/s/abcdef123456', null, 10);

        $this->assertCount(1, $files);
        $this->assertSame('门头.jpg', $files[0]['name']);
        // 客户端改为落临时文件后返回 path，避免大图常驻内存。
        $this->assertFileExists($files[0]['path']);
        $this->assertSame('image-bytes', file_get_contents($files[0]['path']));
        // 转存副本必须被清理，避免占用授权账号空间。
        Http::assertSent(fn ($request): bool => str_contains($request->url(), '/v2/recyclebin/trash')
            && $request['file_id'] === 'saved-1');
        // 回归保护：OSS 下载必须带 Referer，否则返回 400 AuthorizationArgumentError。
        Http::assertSent(fn ($request): bool => str_contains($request->url(), 'cdn.aliyundrive.com/real.jpg')
            && $request->hasHeader('Referer', 'https://www.alipan.com/'));
    }

    public function test_without_account_it_asks_for_binding_or_zip(): void
    {
        Http::fake([
            'api.alipan.com/v2/share_link/get_share_token' => Http::response(['share_token' => 'share-token']),
            'api.alipan.com/adrive/v3/file/list' => Http::response(['items' => [
                ['file_id' => 'file-1', 'name' => '门头.jpg', 'type' => 'file', 'size' => 2048],
            ]]),
            'api.alipan.com/v2/file/get_share_link_download_url' => Http::response([], 410),
        ]);

        try {
            app(AliyunDriveShareClient::class)->fetchImages('https://www.alipan.com/s/abcdef123456', null, 10);
            $this->fail('应当提示绑定网盘账号或改用 ZIP');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('网盘账号', json_encode($exception->errors(), JSON_UNESCAPED_UNICODE));
        }
    }

    private function bindAccount(): void
    {
        Http::fake(['user.aliyundrive.com/v2/user/get' => Http::response([
            'nick_name' => '素材小号', 'user_id' => 'u-1', 'default_drive_id' => 'drive-1',
        ])]);
        app(AliyunDriveAccountService::class)->connect(['access_token' => 'personal-access-token-123456']);
    }
}
