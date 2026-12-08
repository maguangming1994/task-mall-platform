<?php

namespace Tests\Feature\ChainStore;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Auth\Models\UserDevice;
use App\Modules\Auth\Models\UserSession;
use App\Modules\Auth\Services\AccessTokenService;
use App\Modules\Campus\Models\Campus;
use App\Modules\Store\Models\CateringCompany;
use App\Modules\Store\Models\ChainBrand;
use App\Modules\Store\Models\Store;
use App\Modules\Store\Models\StoreCloneLog;
use App\Modules\Store\Models\StoreInventory;
use App\Modules\Store\Models\StoreProduct;
use App\Modules\Store\Models\StoreProductSku;
use App\Modules\Store\Models\StoreSettlement;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ChainStoreManagementTest extends TestCase
{
    use RefreshDatabase;

    private Campus $campusA;

    private Campus $campusB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->campusA = Campus::query()->firstOrFail();
        $this->campusB = Campus::query()->create([
            'code' => 'CHAIN-CAMPUS-B', 'name' => '连锁第二校区', 'catalog_type' => 'manual',
            'status' => 'active', 'isolation_mode' => 'legacy',
        ]);
    }

    public function test_chain_brand_clone_creates_independent_store_with_draft_products_and_zero_stock(): void
    {
        [, $ownerToken] = $this->loginAndConsent('13900138001', $this->campusA);
        [$storeId, $skuId] = $this->createActiveStore($ownerToken, 'chain-ops-1');
        [, $token] = $this->admin('operations_admin', 'chain-ops-1');

        $source = Store::query()->where('public_id', $storeId)->firstOrFail();
        $sourceSku = StoreProductSku::query()->where('public_id', $skuId)->firstOrFail();
        $sourceInventory = StoreInventory::query()->where('store_product_sku_id', $sourceSku->id)->firstOrFail();

        $brandId = $this->withToken($token)->postJson('/api/v1/admin/chain-brands', [
            'name' => '校园轻食连锁', 'template_store_id' => $storeId, 'commission_rate_bps' => 800,
        ])->assertOk()->json('data.id');

        $this->withToken($token)->postJson("/api/v1/admin/chain-brands/{$brandId}/clone", [
            'target_campus_id' => $this->campusB->public_id,
            'new_store_name' => '轻食连锁·二店',
        ])->assertOk()->assertJsonPath('data.campus.name', '连锁第二校区');

        $brand = ChainBrand::query()->where('public_id', $brandId)->firstOrFail();
        $brandStores = Store::query()->where('chain_brand_id', $brand->id)->get();
        $this->assertCount(2, $brandStores);

        $cloned = $brandStores->firstWhere('id', '!=', $source->id);
        $this->assertNotNull($cloned);
        $this->assertSame('轻食连锁·二店', $cloned->name);
        $this->assertSame((int) $this->campusB->id, (int) $cloned->campus_id);
        $this->assertSame('open', $cloned->business_status);

        // 商品被复制但状态为草稿、销量归零、校区为目标校区
        $clonedProduct = StoreProduct::query()->where('store_id', $cloned->id)->firstOrFail();
        $this->assertSame(StoreProduct::STATUS_DRAFT, $clonedProduct->status);
        $this->assertSame(0, (int) $clonedProduct->sold_count);
        $this->assertSame((int) $this->campusB->id, (int) $clonedProduct->campus_id);
        $this->assertSame(1, StoreProduct::query()->where('store_id', $source->id)->count());

        // SKU 复制且价格一致；新库存为 0，源店库存不受影响
        $clonedSku = StoreProductSku::query()->where('store_product_id', $clonedProduct->id)->firstOrFail();
        $this->assertSame((int) $sourceSku->cash_amount, (int) $clonedSku->cash_amount);
        $clonedInventory = StoreInventory::query()->where('store_product_sku_id', $clonedSku->id)
            ->where('campus_id', $this->campusB->id)->firstOrFail();
        $this->assertSame(0, (int) $clonedInventory->on_hand_quantity);
        $this->assertSame(10, (int) StoreInventory::query()->find($sourceInventory->id)->on_hand_quantity);

        // 克隆审计日志留痕
        $this->assertDatabaseHas('store_clone_logs', [
            'chain_brand_id' => $brand->id,
            'source_store_id' => $source->id,
            'target_store_id' => $cloned->id,
            'target_campus_id' => $this->campusB->id,
            'status' => StoreCloneLog::STATUS_SUCCESS,
        ]);
    }

    public function test_clone_validations(): void
    {
        [, $ownerToken] = $this->loginAndConsent('13900138002', $this->campusA);
        [$storeId] = $this->createActiveStore($ownerToken, 'chain-ops-2');
        [, $token] = $this->admin('operations_admin', 'chain-ops-2');

        // 没有模板门店
        $brandId = $this->withToken($token)->postJson('/api/v1/admin/chain-brands', [
            'name' => '无模板品牌',
        ])->assertOk()->json('data.id');
        $this->withToken($token)->postJson("/api/v1/admin/chain-brands/{$brandId}/clone", [
            'target_campus_id' => $this->campusB->public_id, 'new_store_name' => 'x',
        ])->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');

        // 名称为空
        $brandId = $this->withToken($token)->postJson('/api/v1/admin/chain-brands', [
            'name' => '有模板品牌', 'template_store_id' => $storeId,
        ])->assertOk()->json('data.id');
        $this->withToken($token)->postJson("/api/v1/admin/chain-brands/{$brandId}/clone", [
            'target_campus_id' => $this->campusB->public_id, 'new_store_name' => '   ',
        ])->assertUnprocessable();

        // 品牌停用
        $brand = ChainBrand::query()->where('public_id', $brandId)->firstOrFail();
        $this->withToken($token)->putJson("/api/v1/admin/chain-brands/{$brandId}", [
            'status' => ChainBrand::STATUS_SUSPENDED,
        ])->assertOk();
        $this->withToken($token)->postJson("/api/v1/admin/chain-brands/{$brandId}/clone", [
            'target_campus_id' => $this->campusB->public_id, 'new_store_name' => 'x',
        ])->assertUnprocessable();

        // 目标校区不存在
        $brand->update(['status' => ChainBrand::STATUS_ACTIVE]);
        $this->withToken($token)->postJson("/api/v1/admin/chain-brands/{$brandId}/clone", [
            'target_campus_id' => 'not-exist', 'new_store_name' => 'x',
        ])->assertUnprocessable();
    }

    public function test_catering_company_assign_and_remove_validates_same_campus(): void
    {
        [, $ownerToken] = $this->loginAndConsent('13900138003', $this->campusA);
        [$storeId] = $this->createActiveStore($ownerToken, 'chain-ops-3');
        [, $token] = $this->admin('operations_admin', 'chain-ops-3');

        $companyAId = $this->withToken($token)->postJson('/api/v1/admin/catering-companies', [
            'name' => 'A 食堂餐饮公司', 'campus_id' => $this->campusA->public_id,
        ])->assertOk()->json('data.id');
        $companyBId = $this->withToken($token)->postJson('/api/v1/admin/catering-companies', [
            'name' => 'B 食堂餐饮公司', 'campus_id' => $this->campusB->public_id,
        ])->assertOk()->json('data.id');

        // 门店在 A 校区，归到 B 校区公司 → 拒绝
        $this->withToken($token)->postJson("/api/v1/admin/catering-companies/{$companyBId}/stores", [
            'store_id' => $storeId,
        ])->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');

        // 归到同校区公司 → 成功
        $this->withToken($token)->postJson("/api/v1/admin/catering-companies/{$companyAId}/stores", [
            'store_id' => $storeId,
        ])->assertOk();
        $store = Store::query()->where('public_id', $storeId)->firstOrFail();
        $companyA = CateringCompany::query()->where('public_id', $companyAId)->firstOrFail();
        $this->assertSame((int) $companyA->id, (int) $store->catering_company_id);

        // 已归属其他公司 → 拒绝
        $this->withToken($token)->postJson("/api/v1/admin/catering-companies/{$companyBId}/stores", [
            'store_id' => $storeId,
        ])->assertUnprocessable();

        // 移出
        $this->withToken($token)->deleteJson("/api/v1/admin/catering-companies/{$companyAId}/stores/{$storeId}")
            ->assertOk();
        $this->assertNull(Store::query()->where('public_id', $storeId)->value('catering_company_id'));

        // 再次移出（已不属于）→ 拒绝
        $this->withToken($token)->deleteJson("/api/v1/admin/catering-companies/{$companyAId}/stores/{$storeId}")
            ->assertUnprocessable();
    }

    public function test_chain_brand_settlements_aggregate_across_campuses(): void
    {
        [, $ownerToken] = $this->loginAndConsent('13900138004', $this->campusA);
        [$storeId] = $this->createActiveStore($ownerToken, 'chain-ops-4');
        [$admin, $token] = $this->admin('operations_admin', 'chain-ops-4');

        $brandId = $this->withToken($token)->postJson('/api/v1/admin/chain-brands', [
            'name' => '聚合品牌', 'template_store_id' => $storeId,
        ])->assertOk()->json('data.id');
        $this->withToken($token)->postJson("/api/v1/admin/chain-brands/{$brandId}/clone", [
            'target_campus_id' => $this->campusB->public_id, 'new_store_name' => '聚合二店',
        ])->assertOk();

        $brand = ChainBrand::query()->where('public_id', $brandId)->firstOrFail();
        $storeA = Store::query()->where('chain_brand_id', $brand->id)->where('campus_id', $this->campusA->id)->firstOrFail();
        $storeB = Store::query()->where('chain_brand_id', $brand->id)->where('campus_id', $this->campusB->id)->firstOrFail();

        StoreSettlement::create([
            'store_id' => $storeA->id, 'campus_id' => $this->campusA->id, 'batch_no' => 'S-A',
            'period_start' => now()->subDays(7)->toDateString(), 'period_end' => now()->toDateString(),
            'gross_amount' => 10000, 'net_amount' => 9000, 'commission_amount' => 1000, 'item_count' => 2,
            'status' => 'pending', 'created_by_admin_id' => $admin->id,
        ]);
        StoreSettlement::create([
            'store_id' => $storeB->id, 'campus_id' => $this->campusB->id, 'batch_no' => 'S-B',
            'period_start' => now()->subDays(7)->toDateString(), 'period_end' => now()->toDateString(),
            'gross_amount' => 5000, 'net_amount' => 4500, 'commission_amount' => 500, 'distribution_amount' => 200,
            'item_count' => 1, 'status' => 'confirmed', 'created_by_admin_id' => $admin->id,
        ]);

        $response = $this->withToken($token)->getJson("/api/v1/admin/chain-brands/{$brandId}/settlements")
            ->assertOk();
        $response->assertJsonPath('data.summary.gross_amount', 15000)
            ->assertJsonPath('data.summary.net_amount', 13500)
            ->assertJsonPath('data.summary.commission_amount', 1500)
            ->assertJsonPath('data.summary.distribution_amount', 200)
            ->assertJsonPath('data.summary.item_count', 3)
            ->assertJsonPath('data.summary.settlement_count', 2)
            ->assertJsonPath('data.summary.pending_count', 1)
            ->assertJsonPath('data.summary.confirmed_count', 1)
            ->assertJsonPath('data.pagination.total', 2);

        $breakdown = $response->json('data.campus_breakdown');
        $this->assertCount(2, $breakdown);
        $byCampus = collect($breakdown)->keyBy('dimension_id');
        $this->assertSame(10000, (int) $byCampus[(int) $this->campusA->id]['gross_amount']);
        $this->assertSame(5000, (int) $byCampus[(int) $this->campusB->id]['gross_amount']);

        // 导出可正常下载
        $this->withToken($token)->getJson("/api/v1/admin/chain-brands/{$brandId}/settlements/export")
            ->assertOk();
    }

    public function test_permissions_boundaries(): void
    {
        [, $ownerToken] = $this->loginAndConsent('13900138005', $this->campusA);
        [$storeId] = $this->createActiveStore($ownerToken, 'chain-ops-5');
        [, $opsToken] = $this->admin('operations_admin', 'chain-ops-5');
        [, $financeToken] = $this->admin('finance', 'chain-finance-5');
        [, $reviewerToken] = $this->admin('community_reviewer', 'chain-reviewer-5');

        $brandId = $this->withToken($opsToken)->postJson('/api/v1/admin/chain-brands', [
            'name' => '权限品牌', 'template_store_id' => $storeId,
        ])->assertOk()->json('data.id');

        // finance 只有查看与结算，不能新建 / 克隆
        $this->withToken($financeToken)->getJson('/api/v1/admin/chain-brands')->assertOk();
        $this->withToken($financeToken)->getJson("/api/v1/admin/chain-brands/{$brandId}/settlements")->assertOk();
        $this->withToken($financeToken)->postJson('/api/v1/admin/chain-brands', ['name' => '越权'])->assertForbidden();
        $this->withToken($financeToken)->postJson("/api/v1/admin/chain-brands/{$brandId}/clone", [
            'target_campus_id' => $this->campusB->public_id, 'new_store_name' => '越权店',
        ])->assertForbidden();

        // 无任何连锁权限的角色完全不可见
        $this->withToken($reviewerToken)->getJson('/api/v1/admin/chain-brands')->assertForbidden();
        $this->withToken($reviewerToken)->getJson('/api/v1/admin/catering-companies')->assertForbidden();
    }

    /** @return array{0:string,1:string} 门店 public_id、SKU public_id */
    private function createActiveStore(string $ownerToken, string $opsAccount): array
    {
        $storeId = $this->withToken($ownerToken)->postJson('/api/v1/me/stores', [
            'name' => '连锁测试店', 'contact_phone' => '13900138000', 'address' => '东区生活广场 1 号',
        ])->assertCreated()->json('data.id');
        [, $operationsToken] = $this->admin('operations_admin', $opsAccount.'-review');
        $this->withToken($operationsToken)->postJson("/api/v1/admin/stores/{$storeId}/review", [
            'action' => 'approve', 'commission_rate_bps' => 800,
        ])->assertOk();
        $managerToken = $this->withToken($ownerToken)->postJson("/api/v1/me/stores/{$storeId}/manager-session")
            ->assertCreated()->json('data.access_token');
        $product = $this->withToken($managerToken)->postJson('/api/v1/store-manager/products', [
            'name' => '校园帆布袋', 'status' => 'on_sale',
            'skus' => [['name' => '米白标准款', 'cash_amount' => 2990, 'fulfillment_type' => 'logistics', 'stock_quantity' => 10]],
        ])->assertCreated();

        return [$storeId, $product->json('data.skus.0.id')];
    }

    private function loginAndConsent(string $phone, Campus $campus): array
    {
        $user = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'nickname' => '连锁用户'.$phone,
            'phone' => $phone,
            'phone_hash' => hash('sha256', $phone),
            'phone_verified_at' => now(),
            'campus_id' => $campus->id,
            'status' => 'active',
        ]);
        $device = UserDevice::query()->create([
            'user_id' => $user->id,
            'device_fingerprint_hash' => hash('sha256', 'chain-device-'.$phone),
            'client_platform' => 'h5-browser',
            'last_active_at' => now(),
        ]);
        $session = UserSession::query()->create([
            'user_id' => $user->id,
            'user_device_id' => $device->id,
            'refresh_token_hash' => hash('sha256', 'chain-refresh-'.$phone),
            'issued_at' => now(),
            'expires_at' => now()->addDay(),
        ]);
        $token = app(AccessTokenService::class)->issue($user, $session)['token'];
        foreach ($this->withToken($token)->getJson('/api/v1/me/legal-consents/pending?scope=account')->json('data') as $index => $document) {
            $this->withToken($token)->withHeaders([
                'Idempotency-Key' => 'chain-consent-'.$phone.'-'.$index,
                'X-Client-Platform' => 'h5-browser',
            ])->postJson('/api/v1/me/legal-consents', [
                'legal_document_version_id' => $document['id'], 'action' => 'accept', 'acknowledge_service_restriction' => false,
            ])->assertCreated();
        }

        return [$user, $token];
    }

    private function admin(string $roleCode, string $account): array
    {
        $admin = AdminUser::query()->create([
            'account' => $account, 'display_name' => $account,
            'password' => 'AdminPassword12345!', 'status' => 'active',
        ]);
        $admin->roles()->attach(Role::query()->where('code', $roleCode)->value('id'));
        $token = $this->postJson('/api/v1/admin/auth/login', [
            'account' => $account, 'password' => 'AdminPassword12345!',
        ])->assertOk()->json('data.access_token');

        return [$admin, $token];
    }
}
