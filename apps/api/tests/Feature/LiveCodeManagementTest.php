<?php

namespace Tests\Feature;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LiveCodeManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_admin_can_manage_live_code_and_public_page_returns_content(): void
    {
        [, $token] = $this->admin('operations_admin', 'live-code-admin');

        $created = $this->withToken($token)->postJson('/api/v1/admin/live-codes', [
            'title' => '新生群二维码',
            'qr_image_url' => 'https://cdn.example.com/qr/new-student.png',
            'status' => 'active',
        ])->assertCreated()
            ->assertJsonPath('data.live_code.title', '新生群二维码')
            ->json('data.live_code');

        $this->withToken($token)->getJson('/api/v1/admin/live-codes')
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $created['id']);

        $this->getJson('/api/v1/live-codes/'.$created['id'])
            ->assertOk()
            ->assertJsonPath('data.title', '新生群二维码')
            ->assertJsonPath('data.qr_image_url', 'https://cdn.example.com/qr/new-student.png')
            ->assertJsonPath('data.scan_count', 1);

        $this->withToken($token)->putJson('/api/v1/admin/live-codes/'.$created['id'], ['status' => 'disabled'])
            ->assertOk()
            ->assertJsonPath('data.live_code.status', 'disabled');

        $this->getJson('/api/v1/live-codes/'.$created['id'])->assertNotFound();

        $this->withToken($token)->putJson('/api/v1/admin/live-codes/'.$created['id'], [
            'title' => '新生群二维码（二期）',
            'status' => 'active',
        ])->assertOk()
            ->assertJsonPath('data.live_code.title', '新生群二维码（二期）')
            ->assertJsonPath('data.live_code.qr_image_url', 'https://cdn.example.com/qr/new-student.png');

        $this->withToken($token)->deleteJson('/api/v1/admin/live-codes/'.$created['id'])->assertOk();
        $this->assertDatabaseMissing('live_codes', ['public_id' => $created['id']]);
    }

    public function test_mini_program_code_is_generated_for_live_code_page(): void
    {
        config()->set('wechat_auth.driver', 'wechat');
        config()->set('wechat_auth.mini.app_id', 'wx-live-code');
        config()->set('wechat_auth.mini.app_secret', 'live-code-secret');

        $png = "\x89PNG\r\n\x1a\nLIVE-CODE";
        Http::fake([
            'https://api.weixin.qq.com/cgi-bin/token*' => Http::response(['access_token' => 'token-live', 'expires_in' => 7200]),
            'https://api.weixin.qq.com/wxa/getwxacodeunlimit*' => Http::response($png, 200, ['Content-Type' => 'image/png']),
        ]);

        [, $token] = $this->admin('operations_admin', 'live-code-mini');
        $created = $this->withToken($token)->postJson('/api/v1/admin/live-codes', [
            'title' => '活码小程序码',
            'qr_image_url' => 'https://cdn.example.com/qr/mini.png',
        ])->assertCreated()->json('data.live_code');

        $this->get('/api/v1/live-codes/'.$created['id'].'/minicode')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertContent($png);

        Http::assertSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'https://api.weixin.qq.com/wxa/getwxacodeunlimit')
            && $request['scene'] === $created['id']
            && $request['page'] === 'pages/live-code/index'
            && $request['check_path'] === false);
    }

    private function admin(string $roleCode, string $account): array
    {
        $admin = AdminUser::query()->create([
            'account' => $account,
            'display_name' => $account,
            'password' => 'AdminPassword12345!',
            'status' => 'active',
        ]);
        $admin->roles()->attach(Role::query()->where('code', $roleCode)->value('id'));
        $token = $this->postJson('/api/v1/admin/auth/login', [
            'account' => $account,
            'password' => 'AdminPassword12345!',
        ])->assertOk()->json('data.access_token');

        return [$admin, $token];
    }
}
