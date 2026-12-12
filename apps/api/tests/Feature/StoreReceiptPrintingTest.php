<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Campus\Models\Campus;
use App\Modules\Distribution\Models\DistributionDistributor;
use App\Modules\ExpressPickup\Support\ReceiptTemplateRenderer;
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

    public function test_store_synced_receipt_template_overrides_printer_template(): void
    {
        Http::fake([
            'https://api.feieyun.cn/Api/Open/' => Http::response(['ret' => 0, 'msg' => 'ok', 'data' => 'ok']),
        ]);
        [, $token] = $this->admin('super_admin', 'store-template-admin');

        $this->withToken($token)->postJson('/api/v1/admin/decoration/receipt-templates', [
            'name' => '门店专属小票',
            'paper_width' => 58,
            'print_type' => 'store_order',
            'status' => 'enabled',
            'store_ids' => [$this->store->id],
            'blocks' => [[
                'id' => 'b1',
                'type' => 'text',
                'props' => ['content' => '门店专属内容 ${order_no}', 'align' => 'left', 'font_size' => 0, 'bold' => 0],
            ]],
        ])->assertCreated();

        $order = $this->order([$this->store->id]);
        $job = app(StoreReceiptPrintService::class)->printOrder($order);

        $this->assertNotNull($job);
        $this->assertSame('printed', $job->status);
        $this->assertStringContainsString('门店专属内容', $job->content);
        $this->assertStringContainsString($order->order_no, $job->content);
        $this->assertStringNotContainsString('实付：', $job->content);
    }

    public function test_delivery_order_prefers_mobile_store_template_then_falls_back(): void
    {
        Http::fake([
            'https://api.feieyun.cn/Api/Open/' => Http::response(['ret' => 0, 'msg' => 'ok', 'data' => 'ok']),
        ]);
        [, $token] = $this->admin('super_admin', 'store-mobile-template-admin');

        // 门店资料使用真实字段，验证小票参数不是样例值。
        $this->store->forceFill([
            'tags' => ['零食饮料', '宿舍配送'],
            'address' => '示例校区商业街 9 号',
            'contact_phone' => '13800009999',
        ])->save();

        // 门店订单模板作为兜底
        $this->withToken($token)->postJson('/api/v1/admin/decoration/receipt-templates', [
            'name' => '门店订单兜底小票',
            'paper_width' => 58,
            'print_type' => 'store_order',
            'status' => 'enabled',
            'store_ids' => [$this->store->id],
            'blocks' => [['id' => 'b1', 'type' => 'text', 'props' => ['content' => '门店兜底 ${order_no}', 'align' => 'left', 'font_size' => 0, 'bold' => 0]]],
        ])->assertCreated();

        // 移动门店模板：逐个声明参数各占一行，确保每个变量都能取到真实值。
        $mobileKeys = array_values(array_diff(
            array_keys(ReceiptTemplateRenderer::MOBILE_STORE_VARIABLES),
            ['divider', 'blank'],
        ));
        $mobileTemplateId = $this->withToken($token)->postJson('/api/v1/admin/decoration/receipt-templates', [
            'name' => '移动门店小票',
            'paper_width' => 58,
            'print_type' => 'mobile_store',
            'status' => 'enabled',
            'store_ids' => [$this->store->id],
            'blocks' => array_map(
                fn (int $index, string $key): array => [
                    'id' => 'v'.($index + 1),
                    'type' => 'text',
                    'props' => ['content' => $key.'=${'.$key.'}', 'align' => 'left', 'font_size' => 0, 'bold' => 0],
                ],
                array_keys($mobileKeys),
                $mobileKeys,
            ),
        ])->assertCreated()->json('data.template.id');

        // 配送到手的线上商城订单属于移动门店业务
        $order = $this->order([$this->store->id]);
        $order->forceFill([
            'remark' => '放宿舍门口',
            'fulfill_by' => now()->addMinutes(30),
            'pickup_code' => null,
        ])->save();
        $order = $order->fresh(['items.store', 'user']);
        $job = app(StoreReceiptPrintService::class)->printOrder($order);

        $this->assertNotNull($job);
        $this->assertSame('printed', $job->status);
        $this->assertStringNotContainsString('门店兜底', $job->content);

        $lines = collect(explode("\n", $job->content))->mapWithKeys(function (string $line): array {
            $parts = explode('=', $line, 2);

            return count($parts) === 2 ? [trim($parts[0]) => trim($parts[1])] : [];
        })->all();

        $this->assertSame($this->store->name, $lines['store_name'] ?? null);
        $this->assertSame('零食饮料/宿舍配送', $lines['store_tags'] ?? null);
        $this->assertSame('示例校区商业街 9 号', $lines['store_address'] ?? null);
        $this->assertSame('13800009999', $lines['store_phone'] ?? null);
        $this->assertSame('配送到手', $lines['fulfillment_mode'] ?? null);
        $this->assertSame($order->order_no, $lines['order_no'] ?? null);
        $this->assertSame('10.00', $lines['payable_amount'] ?? null);
        $this->assertSame('放宿舍门口', $lines['remark'] ?? null);
        $this->assertSame($order->user?->nickname, $lines['buyer_name'] ?? null);
        $this->assertStringContainsString('学生公寓 1 号', (string) ($lines['delivery_address'] ?? ''));
        $this->assertNotSame('', (string) ($lines['expected_at'] ?? ''));
        $this->assertArrayHasKey('pickup_code', $lines, '配送单的取货号参数应存在（可为空）。');

        // 每个声明的参数都必须真实填充，不能出现样例值或空占位。
        // 取货号仅自提单有值、推广码与分销邀请链接仅分销订单有值，其余参数必须取到真实值。
        $optional = ['pickup_code', 'distribution_code', 'distribution_qr_link'];
        foreach ($mobileKeys as $key) {
            $this->assertArrayHasKey($key, $lines, "移动门店参数 {$key} 未输出。");
            if (! in_array($key, $optional, true)) {
                $this->assertNotSame('', $lines[$key], "移动门店参数 {$key} 没有取到真实值。");
            }
        }
        foreach (['示例线上零食店', '张同学', '学生公寓 3 号楼 412', '13500001111'] as $sample) {
            $this->assertStringNotContainsString($sample, $job->content, "小票不应出现样例值：{$sample}");
        }

        // 停用移动门店模板后回退到门店订单模板
        $this->withToken($token)->postJson("/api/v1/admin/decoration/receipt-templates/{$mobileTemplateId}/toggle")
            ->assertOk()
            ->assertJsonPath('data.template.status', 'disabled');
        StorePrinterPrintJob::query()->delete();

        $fallback = app(StoreReceiptPrintService::class)->printOrder($order->fresh('items'));
        $this->assertNotNull($fallback);
        $this->assertStringContainsString('门店兜底', $fallback->content);
    }

    public function test_receipt_distribution_code_uses_order_snapshot_promotion_code(): void
    {
        Http::fake([
            'https://api.feieyun.cn/Api/Open/' => Http::response(['ret' => 0, 'msg' => 'ok', 'data' => 'ok']),
        ]);
        [, $token] = $this->admin('super_admin', 'store-promo-admin');

        $this->withToken($token)->postJson('/api/v1/admin/decoration/receipt-templates', [
            'name' => '门店推广码小票',
            'paper_width' => 58,
            'print_type' => 'store_order',
            'status' => 'enabled',
            'store_ids' => [$this->store->id],
            'blocks' => [[
                'id' => 'b1',
                'type' => 'distribution_code',
                'props' => ['content' => '推广码：${distribution_code}', 'align' => 'left', 'font_size' => 0, 'bold' => 0],
            ]],
        ])->assertCreated();

        // 1) 快照自带邀请码：直接打印下单时固化的推广码
        $order = $this->order([$this->store->id]);
        $order->items->each(fn (OrderItem $item) => $item->forceFill([
            'distribution_snapshot' => ['l1_user_id' => 0, 'l1_invite_code' => 'SNAP8888'],
        ])->save());
        $job = app(StoreReceiptPrintService::class)->printOrder($order->fresh(['items.store']));
        $this->assertNotNull($job);
        $this->assertSame('printed', $job->status);
        $this->assertStringContainsString('推广码：SNAP8888', $job->content);

        // 2) 历史订单快照只有分享人 ID：按分享人实时补查推广码
        StorePrinterPrintJob::query()->delete();
        $sharer = $this->user();
        DistributionDistributor::query()->create([
            'user_id' => $sharer->id,
            'campus_id' => $this->campus->id,
            'invite_code' => 'LIVE6666',
            'level_code' => 'D1',
            'status' => DistributionDistributor::STATUS_ACTIVE,
            'approved_at' => now(),
        ]);
        $legacy = $this->order([$this->store->id]);
        $legacy->items->each(fn (OrderItem $item) => $item->forceFill([
            'distribution_snapshot' => ['l1_user_id' => $sharer->id],
        ])->save());
        $legacyJob = app(StoreReceiptPrintService::class)->printOrder($legacy->fresh(['items.store']));
        $this->assertNotNull($legacyJob);
        $this->assertStringContainsString('推广码：LIVE6666', $legacyJob->content);

        // 3) 没有分销快照的普通订单：不输出任何推广码内容
        StorePrinterPrintJob::query()->delete();
        $plain = $this->order([$this->store->id]);
        $plainJob = app(StoreReceiptPrintService::class)->printOrder($plain->fresh(['items.store']));
        $this->assertNotNull($plainJob);
        $this->assertStringNotContainsString('SNAP8888', $plainJob->content);
        $this->assertStringNotContainsString('LIVE6666', $plainJob->content);
    }

    public function test_receipt_qr_blocks_print_scannable_store_and_product_links(): void
    {
        Http::fake([
            'https://api.feieyun.cn/Api/Open/' => Http::response(['ret' => 0, 'msg' => 'ok', 'data' => 'ok']),
        ]);
        [, $token] = $this->admin('super_admin', 'store-qr-admin');

        $this->withToken($token)->postJson('/api/v1/admin/decoration/receipt-templates', [
            'name' => '门店二维码小票',
            'paper_width' => 58,
            'print_type' => 'store_order',
            'status' => 'enabled',
            'store_ids' => [$this->store->id],
            'blocks' => [
                ['id' => 'b1', 'type' => 'text', 'props' => ['content' => '扫码进店 / 查看商品', 'align' => 'center', 'font_size' => 0, 'bold' => 0]],
                ['id' => 'b2', 'type' => 'qr_code', 'props' => ['content' => '${store_qr_link}', 'align' => 'center', 'font_size' => 0, 'bold' => 0]],
                ['id' => 'b3', 'type' => 'qr_code', 'props' => ['content' => '${product_qr_link}', 'align' => 'center', 'font_size' => 0, 'bold' => 0]],
                ['id' => 'b4', 'type' => 'qr_code', 'props' => ['content' => '${distribution_qr_link}', 'align' => 'center', 'font_size' => 0, 'bold' => 0]],
            ],
        ])->assertCreated();

        $order = $this->order([$this->store->id]);
        $job = app(StoreReceiptPrintService::class)->printOrder($order->fresh(['items.store']));

        $this->assertNotNull($job);
        $this->assertSame('printed', $job->status);
        $h5Base = rtrim((string) config('app.user_h5_url'), '/');
        // 门店码：指向该门店的用户端 H5 落地页
        $this->assertStringContainsString(
            '<QR>'.$h5Base.'/#/pages-store/store-home?id='.$this->store->public_id.'</QR>',
            $job->content,
        );
        // 商品码：指向订单首个商品的详情页
        $this->assertStringContainsString(
            '<QR>'.$h5Base.'/#/pages-store/product?id='.$order->items->first()->product_public_id.'</QR>',
            $job->content,
        );
        // 无分销关系时不出空二维码
        $this->assertStringNotContainsString('<QR></QR>', $job->content);
        $this->assertSame(2, substr_count($job->content, '<QR>'));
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
