<?php

namespace Tests\Feature;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Permission;
use App\Modules\Admin\Models\Role;
use App\Modules\Audit\Models\OperationLog;
use App\Modules\Auth\Models\SmsProviderCredential;
use App\Modules\Campus\Models\DealerPrinter;
use App\Modules\Media\Models\MediaStorageProvider;
use App\Modules\Payment\Models\WechatPaymentCredential;
use App\Modules\Robot\Models\RobotXpCredential;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SystemSettingDefinitionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminSecretRevealTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_reveal_saved_secrets_and_the_audit_log_never_contains_them(): void
    {
        $token = $this->adminToken();

        SmsProviderCredential::query()->create([
            'provider' => 'aliyun',
            'access_key_id' => 'AKID_BACKEND_VALUE',
            'access_key_secret' => 'SECRET_BACKEND_VALUE',
            'security_token' => 'TOKEN_BACKEND_VALUE',
        ]);
        WechatPaymentCredential::query()->create([
            'provider' => 'wechat_pay_v3',
            'api_v3_key' => '01234567890123456789012345678901',
        ]);
        MediaStorageProvider::query()->updateOrCreate([
            'provider' => 'tencent_cos',
        ], [
            'display_name' => '腾讯云 COS',
            'enabled' => true,
            'active' => true,
            'access_key' => 'COS_ACCESS_KEY_VALUE',
            'secret_key' => 'COS_SECRET_KEY_VALUE',
        ]);

        $this->withToken($token)->postJson('/api/v1/admin/settings/secrets/reveal', ['provider' => 'sms_aliyun'])
            ->assertOk()
            ->assertJsonPath('data.fields.access_key_id.value', 'AKID_BACKEND_VALUE')
            ->assertJsonPath('data.fields.access_key_secret.value', 'SECRET_BACKEND_VALUE')
            ->assertJsonPath('data.fields.security_token.value', 'TOKEN_BACKEND_VALUE');

        $this->withToken($token)->postJson('/api/v1/admin/settings/secrets/reveal', ['provider' => 'wechat_pay'])
            ->assertOk()
            ->assertJsonPath('data.fields.api_v3_key.value', '01234567890123456789012345678901');

        $this->withToken($token)->postJson('/api/v1/admin/settings/secrets/reveal', [
            'provider' => 'media_cos',
            'storage_provider' => 'tencent_cos',
        ])->assertOk()
            ->assertJsonPath('data.fields.access_key.value', 'COS_ACCESS_KEY_VALUE')
            ->assertJsonPath('data.fields.secret_key.value', 'COS_SECRET_KEY_VALUE');

        $logs = OperationLog::query()->where('action', 'settings.secrets.reveal')->get();
        $this->assertCount(3, $logs);
        $encoded = json_encode($logs->map(fn (OperationLog $log): array => [
            'before' => $log->before_value,
            'after' => $log->after_value,
        ])->all(), JSON_THROW_ON_ERROR);
        foreach (['AKID_BACKEND_VALUE', 'SECRET_BACKEND_VALUE', 'TOKEN_BACKEND_VALUE', '01234567890123456789012345678901', 'COS_SECRET_KEY_VALUE'] as $secret) {
            $this->assertStringNotContainsString($secret, $encoded);
        }

        // 普通设置接口保持掩码，不受明文回显影响。
        $snapshot = $this->withToken($token)->getJson('/api/v1/admin/sms/settings')->assertOk();
        $this->assertStringNotContainsString('AKID_BACKEND_VALUE', json_encode($snapshot->json(), JSON_THROW_ON_ERROR));
    }

    public function test_admin_with_settings_permission_but_without_super_admin_role_is_denied(): void
    {
        $token = $this->scopedAdminToken();

        $this->withToken($token)->postJson('/api/v1/admin/settings/secrets/reveal', ['provider' => 'sms_aliyun'])
            ->assertStatus(403)
            ->assertJsonPath('code', 'ADMIN_PERMISSION_DENIED');
    }

    public function test_media_and_agent_requests_validate_their_targets(): void
    {
        $token = $this->adminToken();

        $this->withToken($token)->postJson('/api/v1/admin/settings/secrets/reveal', ['provider' => 'media_cos'])
            ->assertStatus(422);

        $this->withToken($token)->postJson('/api/v1/admin/settings/secrets/reveal', [
            'provider' => 'agent_cos',
            'agent' => 'agent-not-exist',
        ])->assertNotFound();
    }

    public function test_xp_robot_and_dealer_printer_secrets_are_revealed_with_audit(): void
    {
        $token = $this->adminToken();

        RobotXpCredential::query()->create(['provider' => 'xp', 'api_key' => 'XP_API_KEY_VALUE']);
        $printer = new DealerPrinter([
            'name' => '前台小票机',
            'vendor' => DealerPrinter::VENDOR_FEIE,
            'sn' => 'SN-0001',
            'username' => 'print-user',
            'paper_width' => 58,
            'status' => 'enabled',
            'is_default' => true,
        ]);
        $printer->setSecret('PRINTER_SECRET_VALUE');
        $printer->save();

        $this->withToken($token)->postJson('/api/v1/admin/settings/secrets/reveal', ['provider' => 'xp_robot'])
            ->assertOk()
            ->assertJsonPath('data.fields.api_key.value', 'XP_API_KEY_VALUE');

        $this->withToken($token)->postJson('/api/v1/admin/dealer-printers/'.$printer->public_id.'/reveal', [])
            ->assertOk()
            ->assertJsonPath('data.fields.secret.value', 'PRINTER_SECRET_VALUE')
            ->assertJsonPath('data.fields.username.value', 'print-user');

        $list = $this->withToken($token)->getJson('/api/v1/admin/dealer-printers')->assertOk();
        $this->assertStringNotContainsString('PRINTER_SECRET_VALUE', json_encode($list->json(), JSON_THROW_ON_ERROR));

        $logs = OperationLog::query()->whereIn('action', ['settings.secrets.reveal', 'dealer.printer.reveal'])->get();
        $encoded = json_encode($logs->map(fn (OperationLog $log): array => [
            'before' => $log->before_value,
            'after' => $log->after_value,
        ])->all(), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('PRINTER_SECRET_VALUE', $encoded);
        $this->assertStringNotContainsString('XP_API_KEY_VALUE', $encoded);
    }

    private function adminToken(): string
    {
        $this->seed(RbacSeeder::class);
        $this->seed(SystemSettingDefinitionSeeder::class);
        $admin = AdminUser::query()->create([
            'account' => 'secret-root-'.uniqid(),
            'display_name' => 'Secret Root',
            'password' => 'AdminPassword12345!',
        ]);
        $admin->roles()->attach(Role::query()->where('code', 'super_admin')->value('id'));

        return $this->postJson('/api/v1/admin/auth/login', [
            'account' => $admin->account,
            'password' => 'AdminPassword12345!',
        ])->assertOk()->json('data.access_token');
    }

    private function scopedAdminToken(): string
    {
        $this->seed(RbacSeeder::class);
        $this->seed(SystemSettingDefinitionSeeder::class);
        $role = Role::query()->create([
            'code' => 'settings-only-'.uniqid(),
            'name' => '仅设置权限',
            'system_role' => false,
        ]);
        $role->permissions()->attach(Permission::query()->where('code', 'settings.manage')->value('id'));
        $admin = AdminUser::query()->create([
            'account' => 'secret-scoped-'.uniqid(),
            'display_name' => 'Secret Scoped',
            'password' => 'AdminPassword12345!',
        ]);
        $admin->roles()->attach($role->id);

        return $this->postJson('/api/v1/admin/auth/login', [
            'account' => $admin->account,
            'password' => 'AdminPassword12345!',
        ])->assertOk()->json('data.access_token');
    }
}
