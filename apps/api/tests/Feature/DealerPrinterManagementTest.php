<?php

namespace Tests\Feature;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Campus\Models\DealerPrinter;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DealerPrinterManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        Http::fake([
            'https://api.feieyun.cn/Api/Open/' => Http::response(['ret' => 0, 'msg' => 'ok', 'data' => '在线，工作状态正常。']),
        ]);
    }

    public function test_dealer_printer_crud_preview_test_and_secret_never_echoed(): void
    {
        $token = $this->login($this->admin('operations_admin', 'dealer-printer-admin'));

        $response = $this->withToken($token)->postJson('/api/v1/admin/dealer-printers', [
            'name' => '仓库发货小票机',
            'vendor' => 'feie',
            'sn' => 'DEALER-SN-1001',
            'username' => 'feie-user',
            'secret' => 'feie-dealer-ukey',
            'paper_width' => 58,
            'template' => "经销商：\${dealer_name}\n订单：\${order_no}\n\${items_text}\n运单号：\${tracking_no}",
            'status' => 'enabled',
            'is_default' => true,
        ])->assertCreated()
            ->assertJsonPath('data.vendor_label', '飞鹅')
            ->assertJsonPath('data.secret_configured', true)
            ->assertJsonPath('data.is_default', true);

        $this->assertStringNotContainsString('feie-dealer-ukey', $response->getContent());
        $printerId = $response->json('data.id');
        $raw = DB::table('dealer_printers')->where('public_id', $printerId)->value('secret_encrypted');
        $this->assertNotSame('feie-dealer-ukey', $raw);

        $list = $this->withToken($token)->getJson('/api/v1/admin/dealer-printers')->assertOk()->json('data');
        $this->assertCount(1, $list['items']);
        $this->assertSame('feie', $list['vendors'][0]['code']);
        $this->assertNotEmpty($list['variables']);

        $preview = $this->withToken($token)->postJson('/api/v1/admin/dealer-printers/preview', [
            'paper_width' => 80,
            'template' => "经销商：\${dealer_name}\n订单：\${order_no}\n\${items_text}",
        ])->assertOk()->json('data.content');
        $this->assertStringContainsString('示例经销商', $preview);
        $this->assertStringContainsString('DP20260101120000ABCDEF', $preview);
        $this->assertStringContainsString('示例商品', $preview);

        $this->withToken($token)->postJson("/api/v1/admin/dealer-printers/{$printerId}/test")
            ->assertOk()->assertJsonPath('data.ok', true);
        $this->assertSame('success', DealerPrinter::query()->where('public_id', $printerId)->value('last_test_status'));

        $this->withToken($token)->putJson("/api/v1/admin/dealer-printers/{$printerId}", [
            'name' => '仓库发货小票机（新）',
            'vendor' => 'feie',
            'sn' => 'DEALER-SN-1001',
            'username' => 'feie-user',
            'paper_width' => 80,
            'status' => 'disabled',
            'is_default' => true,
        ])->assertOk()
            ->assertJsonPath('data.name', '仓库发货小票机（新）')
            ->assertJsonPath('data.status', 'disabled')
            ->assertJsonPath('data.secret_configured', true);

        $this->withToken($token)->deleteJson("/api/v1/admin/dealer-printers/{$printerId}")->assertOk();
        $this->assertSame(0, DealerPrinter::query()->count());

        $this->assertSame(1, DB::table('operation_logs')->where('action', 'dealer.printer.create')->count());
        $this->assertSame(1, DB::table('operation_logs')->where('action', 'dealer.printer.delete')->count());
    }

    public function test_only_one_default_dealer_printer(): void
    {
        $token = $this->login($this->admin('operations_admin', 'dealer-printer-default'));

        $first = $this->withToken($token)->postJson('/api/v1/admin/dealer-printers', [
            'name' => '默认一号', 'vendor' => 'feie', 'sn' => 'DEALER-SN-2001', 'paper_width' => 58, 'is_default' => true,
        ])->assertCreated()->json('data.id');
        $second = $this->withToken($token)->postJson('/api/v1/admin/dealer-printers', [
            'name' => '默认二号', 'vendor' => 'feie', 'sn' => 'DEALER-SN-2002', 'paper_width' => 58, 'is_default' => true,
        ])->assertCreated()->json('data.id');

        $this->assertFalse((bool) DealerPrinter::query()->where('public_id', $first)->value('is_default'));
        $this->assertTrue((bool) DealerPrinter::query()->where('public_id', $second)->value('is_default'));
    }

    public function test_write_requires_dealer_printer_permission(): void
    {
        $token = $this->login($this->admin('auditor', 'dealer-printer-auditor'));

        $this->withToken($token)->getJson('/api/v1/admin/dealer-printers')->assertForbidden();
        $this->withToken($token)->postJson('/api/v1/admin/dealer-printers', [
            'name' => '无权限', 'vendor' => 'feie', 'sn' => 'DEALER-SN-3001',
        ])->assertForbidden();
    }

    private function admin(string $roleCode, string $account): AdminUser
    {
        $admin = AdminUser::query()->create([
            'account' => $account,
            'display_name' => $account,
            'password' => 'AdminPassword12345!',
            'status' => 'active',
        ]);
        $admin->roles()->attach(Role::query()->where('code', $roleCode)->value('id'));

        return $admin;
    }

    private function login(AdminUser $admin): string
    {
        return $this->postJson('/api/v1/admin/auth/login', [
            'account' => $admin->account,
            'password' => 'AdminPassword12345!',
        ])->assertOk()->json('data.access_token');
    }
}
