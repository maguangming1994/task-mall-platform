<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Campus\Models\Campus;
use App\Modules\Store\Models\Store;
use App\Modules\Store\Models\StorePrinter;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminStorePrinterManagementTest extends TestCase
{
    use RefreshDatabase;

    private Campus $campus;

    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->campus = Campus::query()->firstOrFail();
        $owner = $this->user('13800007001');
        $this->store = Store::query()->create([
            'owner_user_id' => $owner->id,
            'campus_id' => $this->campus->id,
            'name' => '小票测试门店',
            'contact_phone' => '13800007001',
            'status' => Store::STATUS_ACTIVE,
            'commission_rate_bps' => 800,
        ]);
        Http::fake([
            'https://api.feieyun.cn/Api/Open/' => Http::response(['ret' => 0, 'msg' => 'ok', 'data' => '在线，工作状态正常。']),
        ]);
    }

    public function test_store_printer_crud_preview_test_and_secret_never_echoed(): void
    {
        [, $token] = $this->admin('operations_admin', 'store-printer-admin');

        $response = $this->withToken($token)->postJson('/api/v1/admin/store-printers', [
            'store_id' => $this->store->public_id,
            'name' => '前台小票机',
            'vendor' => 'feie',
            'sn' => 'STORE-SN-1001',
            'username' => 'feie-user',
            'secret' => 'feie-store-ukey',
            'paper_width' => 58,
            'template' => "门店：\${store_name}\n订单：\${order_no}\n\${items_text}",
            'status' => 'enabled',
            'is_default' => true,
        ])->assertCreated()
            ->assertJsonPath('data.store.id', $this->store->public_id)
            ->assertJsonPath('data.vendor_label', '飞鹅')
            ->assertJsonPath('data.secret_configured', true)
            ->assertJsonPath('data.is_default', true);

        $this->assertStringNotContainsString('feie-store-ukey', $response->getContent());
        $printerId = $response->json('data.id');
        $raw = DB::table('store_printers')->where('public_id', $printerId)->value('secret_encrypted');
        $this->assertNotSame('feie-store-ukey', $raw);

        $list = $this->withToken($token)->getJson('/api/v1/admin/store-printers?store_id='.$this->store->public_id)
            ->assertOk()->json('data');
        $this->assertCount(1, $list['items']);
        $this->assertSame('feie', $list['vendors'][0]['code']);

        $preview = $this->withToken($token)->postJson('/api/v1/admin/store-printers/preview', [
            'store_id' => $this->store->public_id,
            'paper_width' => 80,
            'template' => "门店：\${store_name}\n订单：\${order_no}\n\${items_text}\n实付：\${payable_amount}",
        ])->assertOk()->json('data.content');
        $this->assertStringContainsString('小票测试门店', $preview);
        $this->assertStringContainsString('ST20260101120000ABCDEF', $preview);
        $this->assertStringContainsString('示例商品', $preview);

        $this->withToken($token)->postJson("/api/v1/admin/store-printers/{$printerId}/test")
            ->assertOk()->assertJsonPath('data.ok', true);
        $this->assertSame('success', StorePrinter::query()->where('public_id', $printerId)->value('last_test_status'));

        $this->withToken($token)->putJson("/api/v1/admin/store-printers/{$printerId}", [
            'name' => '前台小票机（新）',
            'vendor' => 'feie',
            'sn' => 'STORE-SN-1001',
            'username' => 'feie-user',
            'paper_width' => 80,
            'status' => 'disabled',
            'is_default' => true,
        ])->assertOk()
            ->assertJsonPath('data.name', '前台小票机（新）')
            ->assertJsonPath('data.status', 'disabled')
            ->assertJsonPath('data.secret_configured', true);

        $this->withToken($token)->deleteJson("/api/v1/admin/store-printers/{$printerId}")->assertOk();
        $this->assertSame(0, StorePrinter::query()->count());

        $this->assertSame(1, DB::table('operation_logs')->where('action', 'store.printer.create')->count());
        $this->assertSame(1, DB::table('operation_logs')->where('action', 'store.printer.delete')->count());
    }

    public function test_only_one_default_printer_per_store(): void
    {
        [, $token] = $this->admin('operations_admin', 'store-printer-default');

        $first = $this->withToken($token)->postJson('/api/v1/admin/store-printers', [
            'store_id' => $this->store->public_id,
            'name' => '默认一号',
            'vendor' => 'feie',
            'sn' => 'STORE-SN-2001',
            'paper_width' => 58,
            'is_default' => true,
        ])->assertCreated()->json('data.id');

        $second = $this->withToken($token)->postJson('/api/v1/admin/store-printers', [
            'store_id' => $this->store->public_id,
            'name' => '默认二号',
            'vendor' => 'feie',
            'sn' => 'STORE-SN-2002',
            'paper_width' => 58,
            'is_default' => true,
        ])->assertCreated()->json('data.id');

        $this->assertFalse((bool) StorePrinter::query()->where('public_id', $first)->value('is_default'));
        $this->assertTrue((bool) StorePrinter::query()->where('public_id', $second)->value('is_default'));
    }

    public function test_write_requires_printer_permission(): void
    {
        [, $token] = $this->admin('auditor', 'store-printer-auditor');

        $this->withToken($token)->getJson('/api/v1/admin/store-printers')->assertOk();
        $this->withToken($token)->postJson('/api/v1/admin/store-printers', [
            'store_id' => $this->store->public_id,
            'name' => '无权限',
            'vendor' => 'feie',
            'sn' => 'STORE-SN-3001',
        ])->assertForbidden();
    }

    private function user(string $phone): User
    {
        return User::query()->create([
            'public_id' => (string) Str::ulid(),
            'nickname' => '用户'.$phone,
            'phone' => $phone,
            'phone_hash' => hash('sha256', $phone),
            'phone_verified_at' => now(),
            'campus_id' => $this->campus->id,
            'status' => 'active',
        ]);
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
