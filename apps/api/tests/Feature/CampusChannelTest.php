<?php

namespace Tests\Feature;

use App\Modules\Admin\Models\AdminSession;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Audit\Models\OperationLog;
use App\Modules\Campus\Models\Campus;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class CampusChannelTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN = '/api/v1/admin/campus-channels';

    private const PREVIEW = '/api/v1/campus-channel/preview';

    private function login(string $role = 'super_admin'): void
    {
        $this->seed(RbacSeeder::class);
        $password = Str::random(22).'9!';
        $admin = AdminUser::create(['account' => 'channel-test', 'display_name' => 'test', 'password' => $password, 'status' => 'active']);
        $admin->roles()->attach(Role::where('code', $role)->firstOrFail()->id);
        $token = $this->postJson('/api/v1/admin/auth/login', ['account' => $admin->account, 'password' => $password])
            ->assertOk()->json('data.access_token');
        $this->withToken($token);
    }

    private function payload(string $action, int $version, bool $enabled): array
    {
        return compact('action', 'version', 'enabled') + ['reason' => '双校验证', 'request_key' => (string) Str::uuid()];
    }

    public function test_migration_and_legacy_capabilities(): void
    {
        $migration = require database_path('migrations/2026_12_22_235900_create_campus_channel_tables.php');
        $migration->down();
        foreach (['campus_channels', 'campus_channel_events', 'campus_channel_settings'] as $table) {
            $this->assertFalse(Schema::hasTable($table));
        }
        $headers = ['X-Client-Platform' => 'wechat-mini', 'X-Device-Id' => 'channel-device'];
        $url = '/api/v1/client-capabilities';
        $base = $this->getJson($url, $headers)->assertOk()->json('data');
        $migration->up();
        $after = $this->getJson($url, $headers + ['X-App-Id' => 'wx1111111111111111'])->assertOk()
            ->assertJsonPath('data.campus_channel.enabled', false)->json('data');
        foreach (['campus_id', 'campus_required', 'feature_flags', 'payment_scenes', 'campus_channel'] as $field) {
            $this->assertSame($base[$field], $after[$field]);
        }
        $this->getJson(self::PREVIEW)->assertStatus(503);
    }

    public function test_only_super_admin_can_manage(): void
    {
        $this->login('platform_admin');
        $this->getJson(self::ADMIN)->assertForbidden();
        $this->postJson(self::ADMIN, $this->payload('switch', 1, true))->assertForbidden();
        $this->assertFalse((bool) DB::table('campus_channel_settings')->value('enabled'));
    }

    public function test_switch_verification_replay_and_conflict(): void
    {
        $this->login();
        $input = $this->payload('switch', 1, true);
        $this->postJson(self::ADMIN, $input)->assertOk()->assertJsonPath('data.version', 2);
        $this->postJson(self::ADMIN, $input)->assertOk();
        $this->postJson(self::ADMIN, array_replace($input, ['enabled' => false]))->assertConflict();
        $this->postJson(self::ADMIN, $this->payload('switch', 1, false))->assertConflict();
        $this->assertSame(1, OperationLog::where('action', 'campus_channel.switch')->count());
        AdminSession::query()->update(['verified_at' => null]);
        $this->postJson(self::ADMIN, $this->payload('switch', 2, false))->assertForbidden()
            ->assertJsonPath('code', 'ADMIN_RECENT_VERIFICATION_REQUIRED');
    }

    public function test_two_campuses_do_not_share_config_or_secrets(): void
    {
        $this->login();
        $secret = Str::random(32);
        foreach ([1, 2] as $i) {
            $school = Campus::create(['code' => 'channel-'.$i, 'name' => '学校'.$i, 'status' => 'active']);
            $app = 'wx'.str_repeat((string) $i, 16);
            $schoolIds[$i] = $school->public_id;
            $heads[$i] = ['X-App-Id' => $app];
            $input = $this->payload('create', $i, false) + ['campus_id' => $school->public_id,
                'name' => '品牌'.$i, 'appid' => $app, 'secret' => $secret];
            $this->postJson(self::ADMIN, $input)->assertOk();
        }
        $this->assertSame($secret, Crypt::decryptString(DB::table('campus_channels')->value('secret_ciphertext')));
        $this->assertStringNotContainsString($secret, OperationLog::all()->toJson());
        $response = $this->getJson(self::ADMIN)->assertOk()->assertJsonCount(2, 'data.channels');
        $this->assertStringNotContainsString('secret', $response->content());
        $id = $response->json('data.channels.0.id');
        $this->postJson(self::ADMIN, array_replace($input, $this->payload('create', 3, false)))->assertConflict();
        $this->postJson(self::ADMIN, $this->payload('update', 3, true) + ['id' => $id, 'name' => '品牌1'])->assertUnprocessable();
        $this->postJson(self::ADMIN, $this->payload('switch', 3, true))->assertOk();
        $this->getJson(self::PREVIEW)->assertBadRequest();
        $this->getJson(self::PREVIEW, ['X-App-Id' => 'wxaaaaaaaaaaaaaaaa'])->assertNotFound();
        foreach ([1, 2] as $i) {
            $row = $response->json('data.channels.'.($i - 1));
            $this->getJson(self::PREVIEW, $heads[$i])->assertStatus(503);
            $this->postJson(self::ADMIN, $this->payload('update', 3 + $i, true) + ['id' => $row['id'], 'name' => '品牌'.$i])->assertOk();
            $this->getJson(self::PREVIEW, $heads[$i])->assertOk()->assertJsonPath('data.name', '品牌'.$i)
                ->assertJsonPath('data.campus_id', $schoolIds[$i]);
        }
        $this->getJson(self::PREVIEW, $heads[1] + ['X-Campus-Id' => $schoolIds[2]])->assertForbidden();
        $this->postJson(self::ADMIN, $this->payload('update', 6, false) + ['id' => $id, 'name' => '品牌1'])->assertOk();
        $this->getJson(self::PREVIEW, $heads[1])->assertStatus(503);
        $this->getJson(self::PREVIEW, $heads[2])->assertOk();
        $this->postJson(self::ADMIN, $this->payload('switch', 7, false))->assertOk();
        $this->getJson(self::PREVIEW, $heads[2])->assertStatus(503);
    }

    public function test_configuration_failure_fails_closed_without_touching_legacy_capabilities(): void
    {
        $migration = require database_path('migrations/2026_12_22_235900_create_campus_channel_tables.php');
        $migration->down();
        $legacy = $this->getJson('/api/v1/client-capabilities', [
            'X-Client-Platform' => 'wechat-mini',
            'X-Device-Id' => 'channel-fail-closed',
            'X-App-Id' => 'wx1111111111111111',
        ])->assertOk()->json('data');
        $this->getJson(self::PREVIEW, ['X-App-Id' => 'wx1111111111111111'])->assertStatus(503);
        $this->assertArrayNotHasKey('secret', $legacy);
        $migration->up();
        $this->assertFalse((bool) DB::table('campus_channel_settings')->value('enabled'));
    }
}
