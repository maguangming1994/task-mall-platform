<?php

namespace Tests\Feature;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Campus\Models\DealerPrinter;
use App\Modules\Campus\Models\DealerPrinterPrintJob;
use App\Modules\Campus\Models\DealerPurchaseOrder;
use App\Modules\Campus\Services\DealerReceiptPrintService;
use App\Modules\Product\Models\Product;
use App\Modules\Product\Models\ProductCategory;
use App\Modules\Product\Models\ProductSku;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SystemSettingDefinitionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DealerReceiptPrintingTest extends TestCase
{
    use RefreshDatabase;

    private AdminUser $dealer;

    private ProductSku $sku;

    private DealerPrinter $printer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->dealer = $this->admin('region_agent', 'dealer-print-dealer');
        $this->sku = $this->sku();
        $this->printer = $this->printer('DEALER-PRINT-SN-1', true);
    }

    public function test_paid_order_prints_once_and_auto_is_idempotent(): void
    {
        Http::fake([
            'https://api.feieyun.cn/Api/Open/' => Http::response(['ret' => 0, 'msg' => 'ok', 'data' => 'ok']),
        ]);
        $order = $this->order('paid');
        $service = app(DealerReceiptPrintService::class);

        $job = $service->printOrder($order);

        $this->assertNotNull($job);
        $this->assertSame('printed', $job->status);
        $this->assertStringContainsString($this->dealer->display_name, $job->content);
        $this->assertStringContainsString($order->order_no, $job->content);
        Http::assertSentCount(1);

        $again = $service->printOrder($order->fresh('items'));

        $this->assertSame($job->id, $again?->id);
        Http::assertSentCount(1);
        $this->assertSame(1, DealerPrinterPrintJob::query()->count());
    }

    public function test_failed_print_is_recorded_and_can_be_retried(): void
    {
        Http::fakeSequence('https://api.feieyun.cn/Api/Open/')
            ->push(['ret' => 1, 'msg' => '打印机离线', 'data' => ''], 200)
            ->push(['ret' => 0, 'msg' => 'ok', 'data' => 'ok'], 200);
        $order = $this->order('paid');
        $service = app(DealerReceiptPrintService::class);

        $caught = null;
        try {
            $service->printOrder($order);
        } catch (\Throwable $exception) {
            $caught = $exception;
        }

        $job = DealerPrinterPrintJob::query()->where('business_id', $order->public_id)->first();
        $this->assertNotNull($job);
        $this->assertSame('failed', $job->status);
        $this->assertNotNull($caught);
        $this->assertStringContainsString('打印机离线', $caught->getMessage());
        $this->assertStringContainsString('打印机离线', (string) $job->error_message);

        $this->assertSame(1, $service->retryFailed());

        $job->refresh();
        $this->assertSame('printed', $job->status);
        $this->assertSame(2, $job->attempts);
    }

    public function test_admin_can_print_and_reprint_dealer_order(): void
    {
        Http::fake([
            'https://api.feieyun.cn/Api/Open/' => Http::response(['ret' => 0, 'msg' => 'ok', 'data' => 'ok']),
        ]);
        $admin = $this->admin('operations_admin', 'dealer-print-admin');
        $token = $this->login($admin);
        $order = $this->order('paid');

        $response = $this->withToken($token)
            ->postJson("/api/v1/admin/dealer-orders/{$order->public_id}/print")
            ->assertOk()
            ->assertJsonPath('data.status', 'printed');
        $jobId = $response->json('data.id');
        $this->assertSame(1, DealerPrinterPrintJob::query()->count());

        $this->withToken($token)
            ->postJson("/api/v1/admin/dealer-printer-jobs/{$jobId}/reprint")
            ->assertOk()
            ->assertJsonPath('data.status', 'printed');
        $this->assertSame(2, DealerPrinterPrintJob::query()->count());
    }

    public function test_manual_print_without_enabled_printer_is_rejected(): void
    {
        $this->printer->update(['status' => 'disabled']);
        $order = $this->order('paid');

        $this->expectException(ValidationException::class);
        app(DealerReceiptPrintService::class)->printOrder($order, 'manual');
    }

    public function test_dealer_synced_receipt_template_overrides_printer_template(): void
    {
        Http::fake([
            'https://api.feieyun.cn/Api/Open/' => Http::response(['ret' => 0, 'msg' => 'ok', 'data' => 'ok']),
        ]);
        $this->seed(SystemSettingDefinitionSeeder::class);
        $token = $this->login($this->admin('super_admin', 'dealer-template-admin'));

        $this->withToken($token)->postJson('/api/v1/admin/decoration/receipt-templates', [
            'name' => '代理专属小票',
            'paper_width' => 58,
            'print_type' => 'dealer_order',
            'status' => 'enabled',
            'dealer_ids' => [$this->dealer->id],
            'blocks' => [[
                'id' => 'b1',
                'type' => 'text',
                'props' => ['content' => '代理专属内容 ${order_no}', 'align' => 'left', 'font_size' => 0, 'bold' => 0],
            ]],
        ])->assertCreated();

        $order = $this->order('paid');
        $job = app(DealerReceiptPrintService::class)->printOrder($order);

        $this->assertNotNull($job);
        $this->assertSame('printed', $job->status);
        $this->assertStringContainsString('代理专属内容', $job->content);
        $this->assertStringContainsString($order->order_no, $job->content);
        $this->assertStringNotContainsString('运单号：', $job->content);
    }

    private function order(string $status): DealerPurchaseOrder
    {
        $order = DealerPurchaseOrder::query()->create([
            'order_no' => 'DP'.Str::ulid(),
            'dealer_admin_user_id' => $this->dealer->id,
            'status' => $status,
            'dealer_level' => 'province',
            'discount_bps' => 9000,
            'retail_amount' => 1000,
            'purchase_amount' => 900,
            'recipient_name' => '李老板',
            'recipient_phone' => '13800001234',
            'shipping_address' => '江西省南昌市红谷滩区测试路 1 号',
            'remark' => '自动化测试',
            'idempotency_key_hash' => hash('sha256', (string) Str::ulid()),
            'paid_at' => now(),
            'carrier_code' => 'SF',
            'carrier_name' => '顺丰速运',
            'tracking_no' => 'SF1234567890',
            'shipped_at' => now(),
        ]);
        $order->items()->create([
            'product_sku_id' => $this->sku->id,
            'product_public_id' => (string) Str::ulid(),
            'sku_public_id' => $this->sku->public_id,
            'product_name' => '经销商测试商品',
            'sku_name' => '默认规格',
            'specs_snapshot' => ['规格' => '默认'],
            'dealer_level' => 'province',
            'discount_bps' => 9000,
            'retail_unit_amount' => 1000,
            'purchase_unit_amount' => 900,
            'quantity' => 1,
            'retail_subtotal' => 1000,
            'purchase_subtotal' => 900,
        ]);

        return $order->fresh(['items', 'dealer']);
    }

    private function sku(): ProductSku
    {
        $root = AdminUser::query()->firstOrCreate(['account' => 'dealer-print-root'], [
            'display_name' => '商品测试管理员', 'password' => 'AdminPassword12345!', 'status' => 'active',
        ]);
        $category = ProductCategory::query()->create(['name' => '经销商打印分类', 'slug' => 'dealer-print-category']);
        $product = Product::query()->create([
            'product_category_id' => $category->id,
            'product_type' => 'dealer',
            'name' => '经销商测试商品',
            'description' => '<p>经销商打印测试</p>',
            'status' => 'on_sale',
            'idempotency_key_hash' => hash('sha256', 'dealer-print-product'),
            'created_by_admin_id' => $root->id,
        ]);

        return ProductSku::query()->create([
            'product_id' => $product->id,
            'sku_code' => 'DEALER-PRINT-SKU',
            'name' => '默认规格',
            'specs' => ['规格' => '默认'],
            'fulfillment_type' => 'no_logistics',
        ]);
    }

    private function printer(string $sn, bool $default): DealerPrinter
    {
        $printer = new DealerPrinter([
            'name' => '仓库发货小票机',
            'vendor' => DealerPrinter::VENDOR_FEIE,
            'sn' => $sn,
            'username' => 'feie-user',
            'paper_width' => 58,
            'template' => "经销商：\${dealer_name}\n订单：\${order_no}\n\${items_text}\n运单号：\${tracking_no}",
            'is_default' => $default,
            'status' => 'enabled',
        ]);
        $printer->setSecret('feie-dealer-ukey');
        $printer->save();

        return $printer;
    }

    private function admin(string $roleCode, string $account): AdminUser
    {
        $admin = AdminUser::query()->firstOrCreate(['account' => $account], [
            'display_name' => $account,
            'password' => 'AdminPassword12345!',
            'status' => 'active',
        ]);
        $admin->roles()->syncWithoutDetaching([Role::query()->where('code', $roleCode)->value('id')]);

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
