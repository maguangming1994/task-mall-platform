<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Campus\Models\Campus;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\OrderItem;
use App\Modules\Store\Models\Store;
use App\Modules\Store\Models\StorePrinter;
use App\Modules\Store\Models\StorePrinterPrintJob;
use App\Modules\Store\Services\StoreReceiptPrintService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StoreReceiptPrintingTest extends TestCase
{
    use RefreshDatabase;

    private Campus $campus;

    private Store $store;

    private StorePrinter $printer;

    private int $userSeq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->campus = Campus::query()->firstOrFail();
        $this->store = $this->store('小票打印门店');
        $this->printer = $this->printer($this->store, 'STORE-PRINT-SN-1');
    }

    public function test_single_store_order_prints_once_and_is_idempotent(): void
    {
        Http::fake([
            'https://api.feieyun.cn/Api/Open/' => Http::response(['ret' => 0, 'msg' => 'ok', 'data' => 'ok']),
        ]);
        $order = $this->order([$this->store->id]);
        $service = app(StoreReceiptPrintService::class);

        $job = $service->printOrder($order);

        $this->assertNotNull($job);
        $this->assertSame('printed', $job->status);
        $this->assertStringContainsString('小票打印门店', $job->content);
        $this->assertStringContainsString($order->order_no, $job->content);
        Http::assertSentCount(1);

        $again = $service->printOrder($order->fresh('items'));

        $this->assertSame($job->id, $again?->id);
        Http::assertSentCount(1);
        $this->assertSame(1, StorePrinterPrintJob::query()->count());
    }

    public function test_multi_store_and_mixed_orders_are_skipped(): void
    {
        $secondStore = $this->store('第二门店');
        $this->printer($secondStore, 'STORE-PRINT-SN-2');
        $service = app(StoreReceiptPrintService::class);

        $multi = $this->order([$this->store->id, $secondStore->id]);
        $this->assertNull($service->printOrder($multi));
        $this->assertSame('multi_store', $service->eligibility($multi)['reason']);

        $mixed = $this->order([$this->store->id], true);
        $this->assertNull($service->printOrder($mixed));
        $this->assertSame('mixed_items', $service->eligibility($mixed)['reason']);

        $this->assertSame(0, StorePrinterPrintJob::query()->count());
    }

    public function test_unconfigured_store_is_skipped_for_auto_and_rejected_for_manual(): void
    {
        $store = $this->store('未配置打印机门店');
        $order = $this->order([$store->id]);
        $service = app(StoreReceiptPrintService::class);

        $this->assertNull($service->printOrder($order));
        $this->assertSame('no_printer', $service->eligibility($order)['reason']);

        $this->expectException(ValidationException::class);
        $service->printOrder($order, null, 'manual');
    }

    public function test_failed_print_is_recorded_and_can_be_retried(): void
    {
        $order = $this->order([$this->store->id]);
        $service = app(StoreReceiptPrintService::class);

        Http::fakeSequence('https://api.feieyun.cn/Api/Open/')
            ->push(['ret' => 1, 'msg' => '打印机离线', 'data' => ''], 200)
            ->push(['ret' => 0, 'msg' => 'ok', 'data' => 'ok'], 200);
        $caught = null;
        try {
            $service->printOrder($order);
        } catch (\Throwable $exception) {
            $caught = $exception;
        }

        $job = StorePrinterPrintJob::query()->where('business_id', $order->public_id)->first();
        $this->assertNotNull($job, '应创建当前订单的打印任务。');
        Http::assertSent(fn ($request, $response): bool => $response->json('ret') === 1);
        $this->assertSame('failed', $job->status);
        $this->assertNotNull($caught, '打印失败应抛出异常。');
        $this->assertStringContainsString('打印机离线', $caught->getMessage());
        $this->assertSame(1, $job->attempts);
        $this->assertStringContainsString('打印机离线', (string) $job->error_message);

        $this->assertSame(1, $service->retryFailed());

        $job->refresh();
        $this->assertSame('printed', $job->status);
        $this->assertSame(2, $job->attempts);
    }

    public function test_admin_can_print_store_order_and_reprint_job(): void
    {
        Http::fake([
            'https://api.feieyun.cn/Api/Open/' => Http::response(['ret' => 0, 'msg' => 'ok', 'data' => 'ok']),
        ]);
        [, $token] = $this->admin('operations_admin', 'store-print-admin');
        $order = $this->order([$this->store->id]);

        $response = $this->withToken($token)
            ->postJson("/api/v1/admin/store-orders/{$order->public_id}/print")
            ->assertOk()
            ->assertJsonPath('data.status', 'printed');

        $jobId = $response->json('data.id');
        $this->assertSame(1, StorePrinterPrintJob::query()->count());

        $this->withToken($token)
            ->postJson("/api/v1/admin/store-printer-jobs/{$jobId}/reprint")
            ->assertOk()
            ->assertJsonPath('data.status', 'printed');
        $this->assertSame(2, StorePrinterPrintJob::query()->count());

        $list = $this->withToken($token)
            ->getJson('/api/v1/admin/store-orders?store_id='.$this->store->public_id)
            ->assertOk()
            ->json('data.items');
        $this->assertSame('printed', $list[0]['print']['status']);
        $this->assertTrue($list[0]['print']['eligible']);
    }

    public function test_admin_cannot_print_multi_store_order(): void
    {
        [, $token] = $this->admin('operations_admin', 'store-print-multi');
        $secondStore = $this->store('多门店二号');
        $this->printer($secondStore, 'STORE-PRINT-SN-3');
        $order = $this->order([$this->store->id, $secondStore->id]);

        $this->withToken($token)
            ->postJson("/api/v1/admin/store-orders/{$order->public_id}/print")
            ->assertStatus(422);
        $this->assertSame(0, StorePrinterPrintJob::query()->count());
    }

    private function store(string $name): Store
    {
        return Store::query()->create([
            'owner_user_id' => $this->user()->id,
            'campus_id' => $this->campus->id,
            'name' => $name,
            'contact_phone' => '13800008000',
            'status' => Store::STATUS_ACTIVE,
            'commission_rate_bps' => 800,
        ]);
    }

    private function printer(Store $store, string $sn): StorePrinter
    {
        $printer = new StorePrinter([
            'store_id' => $store->id,
            'campus_id' => $store->campus_id,
            'name' => $store->name.'小票机',
            'vendor' => StorePrinter::VENDOR_FEIE,
            'sn' => $sn,
            'username' => 'feie-user',
            'paper_width' => 58,
            'template' => "门店：\${store_name}\n订单：\${order_no}\n\${items_text}\n实付：\${payable_amount}",
            'is_default' => true,
            'status' => 'enabled',
        ]);
        $printer->setSecret('feie-store-ukey');
        $printer->save();

        return $printer;
    }

    private function order(array $storeIds, bool $withMixedItem = false): Order
    {
        $user = $this->user();
        $amount = 1000 * count($storeIds);
        $key = (string) Str::ulid();
        $previewId = DB::table('checkout_previews')->insertGetId([
            'public_id' => $key,
            'user_id' => $user->id,
            'token_hash' => hash('sha256', 'token-'.$key),
            'request_hash' => hash('sha256', 'request-'.$key),
            'request_snapshot' => '{}',
            'pricing_snapshot' => '{}',
            'expires_at' => now()->addHour(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $batchId = DB::table('order_batches')->insertGetId([
            'public_id' => (string) Str::ulid(),
            'batch_no' => 'STB'.$key,
            'user_id' => $user->id,
            'client_platform' => 'h5-browser',
            'capability_version' => 1,
            'status' => 'paid',
            'idempotency_key_hash' => hash('sha256', 'batch-'.$key),
            'checkout_preview_id' => $previewId,
            'items_cash_amount' => $amount,
            'items_points' => 0,
            'cash_discount_amount' => 0,
            'points_discount' => 0,
            'shipping_amount' => 0,
            'payable_cash_amount' => $amount,
            'payable_points' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $order = Order::query()->create([
            'campus_id' => $this->campus->id,
            'order_no' => 'ST'.Str::ulid(),
            'order_batch_id' => $batchId,
            'user_id' => $user->id,
            'fulfillment_type' => 'delivery',
            'status' => 'pending_fulfillment',
            'cash_payment_method' => 'wallet',
            'address_snapshot' => ['province' => '广东省', 'city' => '广州市', 'district' => '天河区', 'detail' => '学生公寓 1 号'],
            'remark' => '测试备注',
            'store_fulfillment_mode' => 'delivery',
            'items_cash_amount' => $amount,
            'items_points' => 0,
            'package_fee_amount' => 0,
            'packing_fee_amount' => 0,
            'cash_discount_amount' => 0,
            'fee_discount_amount' => 0,
            'points_discount' => 0,
            'shipping_amount' => 0,
            'payable_cash_amount' => $amount,
            'payable_points' => 0,
            'paid_wallet_amount' => $amount,
            'paid_at' => now(),
        ]);

        foreach ($storeIds as $storeId) {
            $this->item($order, (int) $storeId);
        }
        if ($withMixedItem) {
            $this->item($order, null);
        }

        return $order->fresh(['items.store']);
    }

    private function item(Order $order, ?int $storeId): OrderItem
    {
        $store = $storeId === null ? null : Store::query()->find($storeId);

        return OrderItem::query()->create([
            'order_id' => $order->id,
            'product_public_id' => (string) Str::ulid(),
            'sku_public_id' => (string) Str::ulid(),
            'store_id' => $storeId,
            'store_sku_id' => null,
            'store_name' => $store?->name,
            'product_name' => $storeId === null ? '普通商品' : '门店测试商品',
            'sku_name' => '标准',
            'specs_snapshot' => [],
            'options_snapshot' => [],
            'purchase_mode' => 'cash',
            'fulfillment_type' => 'delivery',
            'quantity' => 1,
            'unit_cash_amount' => 1000,
            'unit_points' => 0,
            'cash_subtotal' => 1000,
            'points_subtotal' => 0,
            'paid_cash_amount' => 1000,
            'packing_fee_amount' => 0,
            'purchase_limit_snapshot' => [],
            'distribution_snapshot' => [],
        ]);
    }

    private function user(): User
    {
        $this->userSeq++;
        $phone = '138'.str_pad((string) (10000000 + $this->userSeq), 8, '0', STR_PAD_LEFT);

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
