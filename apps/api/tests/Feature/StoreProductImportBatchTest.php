<?php

namespace Tests\Feature;

use App\Common\Support\XlsxSpreadsheet;
use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Auth\Models\UserDevice;
use App\Modules\Auth\Models\UserSession;
use App\Modules\Auth\Services\AccessTokenService;
use App\Modules\Campus\Models\Campus;
use App\Modules\Store\Models\StoreProduct;
use App\Modules\Store\Services\StoreProductImportService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\TestCase;

class StoreProductImportBatchTest extends TestCase
{
    use RefreshDatabase;

    private Campus $campus;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->campus = Campus::query()->firstOrFail();
    }

    public function test_store_manager_can_delete_off_shelf_product_but_not_on_sale(): void
    {
        [$owner, $ownerToken] = $this->loginAndConsent('13800138502');
        $storeId = $this->withToken($ownerToken)->postJson('/api/v1/me/stores', [
            'name' => '删除测试店', 'contact_phone' => '13800138502', 'address' => '东区二食堂旁',
        ])->assertCreated()->json('data.id');
        [, $operationsToken] = $this->admin('operations_admin', 'store-delete-operations');
        $this->withToken($operationsToken)->postJson("/api/v1/admin/stores/{$storeId}/review", [
            'action' => 'approve', 'commission_rate_bps' => 800,
        ])->assertOk();
        $managerToken = $this->withToken($ownerToken)->postJson("/api/v1/me/stores/{$storeId}/manager-session")
            ->assertCreated()->json('data.access_token');

        $draft = $this->withToken($managerToken)->postJson('/api/v1/store-manager/products', [
            'name' => '待删除草稿商品',
            'status' => 'draft',
            'skus' => [[
                'name' => '默认规格', 'fulfillment_type' => 'no_logistics',
                'cash_amount' => 1000, 'stock_quantity' => 5,
            ]],
        ])->assertCreated()->json('data.id');

        $this->withToken($managerToken)->deleteJson("/api/v1/store-manager/products/{$draft}")
            ->assertOk()
            ->assertJsonPath('data.deleted', true);
        $this->assertSoftDeleted('store_products', ['public_id' => $draft]);

        $deleted = StoreProduct::query()->withTrashed()->where('public_id', $draft)->firstOrFail();
        $this->assertSame(['inactive'], $deleted->skus()->pluck('status')->unique()->values()->all());

        $onSale = $this->withToken($managerToken)->postJson('/api/v1/store-manager/products', [
            'name' => '在售商品',
            'status' => 'on_sale',
            'skus' => [[
                'name' => '默认规格', 'fulfillment_type' => 'no_logistics',
                'cash_amount' => 1200, 'stock_quantity' => 5,
            ]],
        ])->assertCreated()->json('data.id');

        $this->withToken($managerToken)->deleteJson("/api/v1/store-manager/products/{$onSale}")
            ->assertStatus(422)
            ->assertJsonPath('code', 'PRODUCT_STILL_ON_SALE');
        $this->assertDatabaseHas('store_products', ['public_id' => $onSale]);
    }

    public function test_store_manager_imports_products_from_xlsx_and_runs_batch_updates(): void
    {
        [$owner, $ownerToken] = $this->loginAndConsent('13800138501');
        $storeId = $this->withToken($ownerToken)->postJson('/api/v1/me/stores', [
            'name' => '奶茶测试店', 'contact_phone' => '13800138501', 'address' => '东区一食堂旁',
        ])->assertCreated()->json('data.id');
        [, $operationsToken] = $this->admin('operations_admin', 'store-import-operations');
        $this->withToken($operationsToken)->postJson("/api/v1/admin/stores/{$storeId}/review", [
            'action' => 'approve', 'commission_rate_bps' => 800,
        ])->assertOk();
        $managerToken = $this->withToken($ownerToken)->postJson("/api/v1/me/stores/{$storeId}/manager-session")
            ->assertCreated()->json('data.access_token');

        $file = $this->spreadsheet([
            [
                '测试奶茶', '新品尝鲜', '杯', '17', '0', '热销,新品', '20', '0',
                'https://example.com/tea.jpg', '10', '测试奶茶详情',
                "规格名称:规格\n选项名称:中杯|店内价格:17|外卖价格:17\n选项名称:大杯|店内价格:22|外卖价格:22",
                "属性名称:温度|选择:单选|最少选择:1|最多选择:1\n选项名称:标准冰|店内价格:0\n选项名称:去冰|店内价格:0",
                'TEA001', '3', '17', '测试奶茶卖点', '20', '15', '8',
                "加料名称:加料|选择:多选|最少选择:0|最多选择:0\n选项名称:加珍珠|店内价格:2",
                '500', '0', '是',
            ],
            [
                '测试果茶', '新品尝鲜', '杯', '', '0', '新品', '-1', '0',
                '', '0', '测试果茶详情', '',
                '', 'TEA002', '3', '19', '', '', '', '',
                '', '', '', '否',
            ],
        ]);

        $imported = $this->withToken($managerToken)
            ->post('/api/v1/store-manager/products/import', ['file' => $file, 'publish' => '1'], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('data.created_count', 2)->assertJsonPath('data.failed_count', 0);
        $productIds = collect($imported->json('data.items'))->pluck('id')->all();

        $this->assertDatabaseCount('store_products', 2);
        $this->assertDatabaseHas('store_products', [
            'name' => '测试奶茶', 'unit' => '杯', 'external_code' => 'TEA001', 'is_hot' => true, 'status' => 'on_sale',
        ]);
        $first = StoreProduct::query()->where('name', '测试奶茶')->with('skus')->firstOrFail();
        $this->assertSame(['热销', '新品'], $first->tags);
        $this->assertSame('温度', $first->attributes[0]['name']);
        $this->assertSame('加料', $first->toppings[0]['name']);
        $this->assertCount(2, $first->skus);
        $this->assertSame(['中杯', '大杯'], $first->skus->pluck('name')->all());
        $this->assertSame([1700, 2200], $first->skus->pluck('cash_amount')->all());
        $this->assertDatabaseHas('store_inventories', ['store_product_sku_id' => $first->skus[0]->id, 'on_hand_quantity' => 20]);

        $second = StoreProduct::query()->where('name', '测试果茶')->with('skus')->firstOrFail();
        $this->assertSame('默认规格', $second->skus[0]->name);
        $this->assertSame(1900, (int) $second->skus[0]->cash_amount);

        $this->withToken($managerToken)->postJson('/api/v1/store-manager/products/batch', [
            'product_ids' => $productIds,
            'operation' => 'add_toppings',
            'group' => [
                'name' => '加料', 'selection' => 'multi', 'min' => 0, 'max' => 3,
                'options' => [['name' => '加布丁', 'cash_amount' => 300]],
            ],
        ])->assertOk()->assertJsonPath('data.updated_count', 2);

        $first->refresh();
        $this->assertCount(1, $first->toppings);
        $this->assertSame('加布丁', $first->toppings[0]['options'][0]['name']);

        $this->withToken($managerToken)->postJson('/api/v1/store-manager/products/batch', [
            'product_ids' => $productIds,
            'operation' => 'add_attributes',
            'group' => [
                'name' => '辣度', 'selection' => 'single', 'min' => 1, 'max' => 1,
                'options' => [['name' => '不辣', 'cash_amount' => 0], ['name' => '微辣', 'cash_amount' => 0]],
            ],
        ])->assertOk()->assertJsonPath('data.updated_count', 2);

        $this->withToken($managerToken)->postJson('/api/v1/store-manager/products/batch', [
            'product_ids' => $productIds,
            'operation' => 'update_price',
            'price_mode' => 'delta', 'price_direction' => 'increase', 'price_value' => 300,
        ])->assertOk()->assertJsonPath('data.updated_sku_count', 3);

        $first->refresh()->load('skus');
        $this->assertSame([2000, 2500], $first->skus->pluck('cash_amount')->all());
        $second->refresh()->load('skus');
        $this->assertSame(2200, (int) $second->skus[0]->cash_amount);

        $this->withToken($operationsToken)->postJson('/api/v1/admin/store-products/batch', [
            'store_id' => $storeId,
            'product_ids' => $productIds,
            'operation' => 'update_price',
            'price_mode' => 'percent', 'price_direction' => 'decrease', 'price_value' => 10,
        ])->assertOk()->assertJsonPath('data.updated_sku_count', 3);
    }

    public function test_import_updates_existing_product_matched_by_external_code(): void
    {
        [$owner, $ownerToken] = $this->loginAndConsent('13800138502');
        $storeId = $this->withToken($ownerToken)->postJson('/api/v1/me/stores', [
            'name' => '导入更新测试店', 'contact_phone' => '13800138502', 'address' => '东区二食堂旁',
        ])->assertCreated()->json('data.id');
        [, $operationsToken] = $this->admin('operations_admin', 'store-import-update-operations');
        $this->withToken($operationsToken)->postJson("/api/v1/admin/stores/{$storeId}/review", [
            'action' => 'approve', 'commission_rate_bps' => 800,
        ])->assertOk();
        $managerToken = $this->withToken($ownerToken)->postJson("/api/v1/me/stores/{$storeId}/manager-session")
            ->assertCreated()->json('data.access_token');

        $firstRow = [
            '测试奶茶', '新品尝鲜', '杯', '17', '0', '热销,新品', '20', '0',
            '', '10', '测试奶茶详情',
            "规格名称:规格\n选项名称:中杯|店内价格:17\n选项名称:大杯|店内价格:22",
            "属性名称:温度|选择:单选|最少选择:1|最多选择:1\n选项名称:标准冰|店内价格:0",
            'TEA100', '3', '17', '', '', '', '',
            "加料名称:加料|选择:多选|最少选择:0|最多选择:0\n选项名称:加珍珠|店内价格:2",
            '', '', '否',
        ];
        $this->withToken($managerToken)
            ->post('/api/v1/store-manager/products/import', ['file' => $this->spreadsheet([$firstRow]), 'publish' => '1'], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('data.created_count', 1)->assertJsonPath('data.updated_count', 0);

        $secondRow = [
            '测试奶茶升级版', '新品尝鲜', '杯', '19', '2.00', '热销', '30', '0',
            '', '10', '升级详情',
            "规格名称:规格\n选项名称:中杯|店内价格:19\n选项名称:超大杯|店内价格:24",
            "属性名称:冰量|选择:单选|最少选择:1|最多选择:1\n选项名称:正常冰|店内价格:0",
            'TEA100', '3', '19', '', '', '15', '', '', '', '', '是',
        ];
        $this->withToken($managerToken)
            ->post('/api/v1/store-manager/products/import', ['file' => $this->spreadsheet([$secondRow]), 'publish' => '1'], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('data.created_count', 0)->assertJsonPath('data.updated_count', 1);

        $this->assertDatabaseCount('store_products', 1);
        $product = StoreProduct::query()->where('external_code', 'TEA100')->with('skus')->firstOrFail();
        $this->assertSame('测试奶茶升级版', $product->name);
        $this->assertSame('杯', $product->unit);
        $this->assertSame(200, (int) $product->package_fee_amount);
        $this->assertSame(1500, (int) $product->member_price_amount);
        $this->assertSame('冰量', $product->attributes[0]['name']);
        $this->assertSame('加料', $product->toppings[0]['name']);

        $activeSkus = $product->skus->where('status', 'active')->sortBy('sort_order')->values();
        $this->assertSame(['中杯', '超大杯'], $activeSkus->pluck('name')->all());
        $this->assertSame([1900, 2400], $activeSkus->pluck('cash_amount')->map(fn ($amount) => (int) $amount)->all());
        $this->assertSame('inactive', $product->skus->firstWhere('name', '大杯')?->status);
        $this->assertDatabaseHas('store_inventories', ['store_product_sku_id' => $activeSkus[0]->id, 'on_hand_quantity' => 30]);

        // 规格列留空时保留原多规格与价格，只更新商品级字段
        $thirdRow = [
            '测试奶茶再次改名', '', '', '19', '', '', '', '',
            '', '', '', '', '', 'TEA100', '', '', '', '', '', '', '', '', '',
        ];
        $this->withToken($managerToken)
            ->post('/api/v1/store-manager/products/import', ['file' => $this->spreadsheet([$thirdRow]), 'publish' => '1'], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('data.created_count', 0)->assertJsonPath('data.updated_count', 1);

        $product->refresh()->load('skus');
        $this->assertSame('测试奶茶再次改名', $product->name);
        $this->assertSame('杯', $product->unit);
        $keptSkus = $product->skus->where('status', 'active')->sortBy('sort_order')->values();
        $this->assertSame(['中杯', '超大杯'], $keptSkus->pluck('name')->all());
        $this->assertSame([1900, 2400], $keptSkus->pluck('cash_amount')->map(fn ($amount) => (int) $amount)->all());
        $this->assertDatabaseHas('store_inventories', ['store_product_sku_id' => $keptSkus[0]->id, 'on_hand_quantity' => 30]);
    }

    public function test_store_manager_imports_products_from_csv(): void
    {
        [$owner, $ownerToken] = $this->loginAndConsent('13800138504');
        $storeId = $this->withToken($ownerToken)->postJson('/api/v1/me/stores', [
            'name' => 'CSV 果茶店', 'contact_phone' => '13800138504', 'address' => '东区二食堂旁',
        ])->assertCreated()->json('data.id');
        [, $operationsToken] = $this->admin('operations_admin', 'store-csv-operations');
        $this->withToken($operationsToken)->postJson("/api/v1/admin/stores/{$storeId}/review", [
            'action' => 'approve', 'commission_rate_bps' => 800,
        ])->assertOk();
        $managerToken = $this->withToken($ownerToken)->postJson("/api/v1/me/stores/{$storeId}/manager-session")
            ->assertCreated()->json('data.access_token');

        $template = $this->withToken($managerToken)->get('/api/v1/store-manager/products/import-template?format=csv')->assertOk();
        $this->assertStringContainsString('text/csv', (string) $template->headers->get('content-type'));
        $this->assertStringContainsString('商品名称', $template->getContent());

        $csv = "\xEF\xBB\xBF".implode(',', StoreProductImportService::HEADERS)."\r\n"
            .'"CSV果茶","新品尝鲜","杯","9","0","新品","10","0","","0","CSV 导入详情","","","CSV001","3","9","","","","","","","","否"'."\r\n";
        $file = UploadedFile::fake()->createWithContent('products.csv', $csv);

        $this->withToken($managerToken)
            ->post('/api/v1/store-manager/products/import', ['file' => $file, 'publish' => '1'], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('data.created_count', 1)->assertJsonPath('data.failed_count', 0);

        $product = StoreProduct::query()->where('external_code', 'CSV001')->with('skus')->firstOrFail();
        $this->assertSame('CSV果茶', $product->name);
        $this->assertSame(900, (int) $product->skus[0]->cash_amount);
    }

    /** @param array<int,array<int,string>> $rows */
    private function spreadsheet(array $rows): UploadedFile
    {
        $content = XlsxSpreadsheet::write([
            ['name' => '商品导入', 'rows' => [StoreProductImportService::HEADERS, ...$rows]],
        ]);
        $path = tempnam(sys_get_temp_dir(), 'store-product-test-');
        file_put_contents($path, $content);

        return new UploadedFile($path, 'products.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function loginAndConsent(string $phone): array
    {
        $user = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'nickname' => '门店用户'.$phone,
            'phone' => $phone,
            'phone_hash' => hash('sha256', $phone),
            'phone_verified_at' => now(),
            'campus_id' => $this->campus->id,
            'status' => 'active',
        ]);
        $device = UserDevice::query()->create([
            'user_id' => $user->id,
            'device_fingerprint_hash' => hash('sha256', 'store-import-device-'.$phone),
            'client_platform' => 'h5-browser',
            'last_active_at' => now(),
        ]);
        $session = UserSession::query()->create([
            'user_id' => $user->id,
            'user_device_id' => $device->id,
            'refresh_token_hash' => hash('sha256', 'store-import-refresh-'.$phone),
            'issued_at' => now(),
            'expires_at' => now()->addDay(),
        ]);
        $token = app(AccessTokenService::class)->issue($user, $session)['token'];
        foreach ($this->withToken($token)->getJson('/api/v1/me/legal-consents/pending?scope=account')->json('data') as $index => $document) {
            $this->withToken($token)->withHeaders(['Idempotency-Key' => 'store-import-consent-'.$phone.'-'.$index, 'X-Client-Platform' => 'h5-browser'])->postJson('/api/v1/me/legal-consents', ['legal_document_version_id' => $document['id'], 'action' => 'accept', 'acknowledge_service_restriction' => false])->assertCreated();
        }

        return [$user, $token];
    }

    private function admin(string $roleCode, string $account): array
    {
        $admin = AdminUser::query()->create([
            'account' => $account, 'display_name' => $account, 'password' => 'AdminPassword12345!', 'status' => 'active',
        ]);
        $admin->roles()->attach(Role::query()->where('code', $roleCode)->value('id'));
        $token = $this->postJson('/api/v1/admin/auth/login', ['account' => $account, 'password' => 'AdminPassword12345!'])
            ->assertOk()->json('data.access_token');

        return [$admin, $token];
    }
}
