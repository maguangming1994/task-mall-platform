<?php

namespace Tests\Feature;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Campus\Models\Campus;
use App\Modules\Product\Models\ProductVersion;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductCatalogFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_creates_idempotent_spu_sku_with_all_three_purchase_modes(): void
    {
        $token = $this->adminToken();
        $category = $this->category($token);
        $headers = ['Idempotency-Key' => 'product-create-three-modes-001'];
        $created = $this->withToken($token)->withHeaders($headers)->postJson('/api/v1/admin/products', $this->product($category))
            ->assertCreated()->assertJsonPath('data.status', 'draft')->assertJsonCount(1, 'data.skus')->assertJsonCount(3, 'data.skus.0.purchase_options');
        $this->withToken($token)->withHeaders($headers)->postJson('/api/v1/admin/products', $this->product($category))
            ->assertCreated()->assertJsonPath('data.id', $created->json('data.id'));

        $this->assertDatabaseCount('products', 1);
        $this->assertDatabaseCount('product_skus', 1);
        $this->assertDatabaseCount('sku_purchase_options', 3);
        $this->assertDatabaseCount('product_versions', 1);
        $this->assertDatabaseHas('sku_purchase_options', ['purchase_mode' => 'cash', 'cash_amount' => 1990, 'points' => 0]);
        $this->assertDatabaseHas('sku_purchase_options', ['purchase_mode' => 'points', 'cash_amount' => 0, 'points' => 2600]);
        $this->assertDatabaseHas('sku_purchase_options', ['purchase_mode' => 'cash_points', 'cash_amount' => 990, 'points' => 1200]);
    }

    public function test_platform_product_list_and_category_count_are_consistent_across_legacy_campuses(): void
    {
        $token = $this->adminToken('product-campus-root');
        $category = $this->category($token, 'campus-goods');
        $campusA = Campus::query()->create(['code' => 'product-campus-a', 'name' => '商品校区 A', 'status' => 'active', 'isolation_mode' => 'legacy']);
        $campusB = Campus::query()->create(['code' => 'product-campus-b', 'name' => '商品校区 B', 'status' => 'active', 'isolation_mode' => 'legacy']);
        $created = $this->withToken($token)->withHeaders([
            'Idempotency-Key' => 'product-campus-create-001',
            'X-Campus-Id' => $campusB->public_id,
        ])->postJson('/api/v1/admin/products', $this->product($category, 'CAMPUS-GOODS-001'))
            ->assertCreated()->json('data');

        $this->withToken($token)->withHeader('X-Campus-Id', $campusA->public_id)->getJson('/api/v1/admin/products')
            ->assertOk()->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.id', $created['id']);
        $this->withToken($token)->withHeader('X-Campus-Id', $campusA->public_id)->getJson('/api/v1/admin/product-categories')
            ->assertOk()->assertJsonPath('data.items.0.id', $category)->assertJsonPath('data.items.0.product_count', 1);
    }

    public function test_price_rules_and_unique_modes_are_fail_closed(): void
    {
        $token = $this->adminToken('product-invalid-root');
        $category = $this->category($token, 'invalid-goods');
        $payload = $this->product($category, 'INVALID-001');
        $payload['skus'][0]['purchase_options'][0]['points'] = 1;
        $this->withToken($token)->withHeaders(['Idempotency-Key' => 'invalid-product-price-001'])->postJson('/api/v1/admin/products', $payload)
            ->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');
        $this->assertDatabaseCount('products', 0);

        $payload = $this->product($category, 'INVALID-002');
        $payload['skus'][0]['purchase_options'][1]['purchase_mode'] = 'cash';
        $payload['skus'][0]['purchase_options'][1]['cash_amount'] = 100;
        $payload['skus'][0]['purchase_options'][1]['points'] = 0;
        $this->withToken($token)->withHeaders(['Idempotency-Key' => 'duplicate-product-mode-01'])->postJson('/api/v1/admin/products', $payload)
            ->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');
        $this->assertDatabaseCount('products', 0);
    }

    public function test_only_on_sale_products_are_public_and_every_client_sees_identical_prices(): void
    {
        $token = $this->adminToken('product-publish-root');
        $category = $this->category($token, 'public-goods');
        $shippingTemplate = $this->shippingTemplate($token);
        $created = $this->createProduct($token, $category, 'PUBLIC-001', 'public-product-create-01', $shippingTemplate);
        $id = $created['id'];
        $this->flushHeaders();
        $this->getJson('/api/v1/products')->assertOk()->assertJsonCount(0, 'data.items');

        $headers = ['Idempotency-Key' => 'product-publish-action-001'];
        $this->withToken($token)->withHeaders($headers)->postJson("/api/v1/admin/products/{$id}/status", ['action' => 'publish', 'reason' => '商品资料和三种价格已复核。'])
            ->assertOk()->assertJsonPath('data.status', 'on_sale');
        $this->withToken($token)->withHeaders($headers)->postJson("/api/v1/admin/products/{$id}/status", ['action' => 'publish', 'reason' => '重复发布请求。'])
            ->assertOk()->assertJsonPath('data.status', 'on_sale');

        $this->flushHeaders();
        $this->getJson('/api/v1/products?sort=hot')->assertOk()->assertJsonCount(0, 'data.items');
        $mini = $this->withHeader('X-Client-Platform', 'wechat_mini')->getJson("/api/v1/products/{$id}")->assertOk()->json('data.skus.0.purchase_options');
        $inside = $this->withHeader('X-Client-Platform', 'wechat_h5')->getJson("/api/v1/products/{$id}")->assertOk()->json('data.skus.0.purchase_options');
        $outside = $this->withHeader('X-Client-Platform', 'web_h5')->getJson("/api/v1/products/{$id}")->assertOk()->json('data.skus.0.purchase_options');
        $this->assertSame($mini, $inside);
        $this->assertSame($mini, $outside);
        $this->assertDatabaseCount('product_status_changes', 1);

        $this->withToken($token)->withHeaders(['Idempotency-Key' => 'product-off-shelf-000001'])->postJson("/api/v1/admin/products/{$id}/status", ['action' => 'off_shelf', 'reason' => '运营主动下架。'])
            ->assertOk()->assertJsonPath('data.status', 'off_shelf');
        $this->flushHeaders();
        $this->getJson("/api/v1/products/{$id}")->assertNotFound();
        $this->withToken($token)->getJson("/api/v1/admin/products/{$id}")->assertOk()->assertJsonPath('data.status', 'off_shelf');
    }

    public function test_purchase_option_uses_optimistic_lock_and_cannot_disable_the_last_mode(): void
    {
        $token = $this->adminToken('product-option-root');
        $category = $this->category($token, 'option-goods');
        $created = $this->createProduct($token, $category, 'OPTION-001', 'option-product-create-01');
        $productId = $created['id'];
        $skuId = $created['skus'][0]['id'];

        $this->withToken($token)->putJson("/api/v1/admin/products/{$productId}/skus/{$skuId}/purchase-options/cash", [
            'cash_amount' => 2090, 'points' => 0, 'enabled' => true, 'version' => 1,
        ])->assertOk()->assertJsonPath('data.skus.0.purchase_options.0.cash_amount', 2090)->assertJsonPath('data.skus.0.purchase_options.0.version', 2);
        $this->withToken($token)->putJson("/api/v1/admin/products/{$productId}/skus/{$skuId}/purchase-options/cash", [
            'cash_amount' => 2190, 'points' => 0, 'enabled' => true, 'version' => 1,
        ])->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');

        foreach (['cash', 'points'] as $mode) {
            $option = collect($this->withToken($token)->getJson("/api/v1/admin/products/{$productId}")->json('data.skus.0.purchase_options'))->firstWhere('purchase_mode', $mode);
            $this->withToken($token)->putJson("/api/v1/admin/products/{$productId}/skus/{$skuId}/purchase-options/{$mode}", [
                'cash_amount' => $option['cash_amount'], 'points' => $option['points'], 'enabled' => false, 'version' => $option['version'],
            ])->assertOk();
        }
        $last = collect($this->withToken($token)->getJson("/api/v1/admin/products/{$productId}")->json('data.skus.0.purchase_options'))->firstWhere('purchase_mode', 'cash_points');
        $this->withToken($token)->putJson("/api/v1/admin/products/{$productId}/skus/{$skuId}/purchase-options/cash_points", [
            'cash_amount' => $last['cash_amount'], 'points' => $last['points'], 'enabled' => false, 'version' => $last['version'],
        ])->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');
        $this->assertDatabaseHas('sku_purchase_options', ['purchase_mode' => 'cash_points', 'enabled' => true]);
    }

    public function test_product_update_creates_append_only_version_and_checks_lock(): void
    {
        $token = $this->adminToken('product-version-root');
        $category = $this->category($token, 'version-goods');
        $created = $this->createProduct($token, $category, 'VERSION-001', 'version-product-create-1');
        $payload = $this->product($category, 'VERSION-002');
        $payload['name'] = '更新后的积分礼品';
        $payload['version'] = 1;
        $this->withToken($token)->putJson('/api/v1/admin/products/'.$created['id'], $payload)
            ->assertOk()->assertJsonPath('data.name', '更新后的积分礼品')->assertJsonPath('data.version', 2)->assertJsonPath('data.definition_version', 2);
        $this->withToken($token)->putJson('/api/v1/admin/products/'.$created['id'], $payload)
            ->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');
        $this->assertDatabaseCount('product_versions', 2);

        $version = ProductVersion::query()->firstOrFail();
        $this->expectException(\LogicException::class);
        $version->update(['changed_fields' => ['tampered']]);
    }

    public function test_categories_support_crud_sort_status_and_public_product_filtering(): void
    {
        $token = $this->adminToken('product-category-root');
        $daily = $this->category($token, 'daily-products');
        $digital = $this->withToken($token)->postJson('/api/v1/admin/product-categories', [
            'name' => '数字权益', 'slug' => 'digital-products', 'status' => 'active', 'sort_order' => 20,
        ])->assertCreated()->json('data.id');
        $unused = $this->withToken($token)->postJson('/api/v1/admin/product-categories', [
            'name' => '待删除分类', 'slug' => 'unused-products', 'status' => 'inactive', 'sort_order' => 99,
        ])->assertCreated()->json('data.id');

        $this->withToken($token)->putJson('/api/v1/admin/product-categories/'.$daily, [
            'parent_id' => null, 'name' => '生活补给', 'slug' => 'daily-products', 'status' => 'active', 'sort_order' => 10,
        ])->assertOk()->assertJsonPath('data.name', '生活补给')->assertJsonPath('data.sort_order', 10);
        $this->withToken($token)->getJson('/api/v1/admin/product-categories')->assertOk()
            ->assertJsonCount(3, 'data.items')->assertJsonPath('data.items.0.id', $daily);

        $template = $this->shippingTemplate($token);
        $dailyProduct = $this->createProduct($token, $daily, 'CATEGORY-DAILY-001', 'category-daily-product-01', $template);
        $digitalProduct = $this->createProduct($token, $digital, 'CATEGORY-DIGITAL-001', 'category-digital-product-1', $template);
        foreach ([$dailyProduct, $digitalProduct] as $index => $product) {
            $this->withToken($token)->withHeaders(['Idempotency-Key' => 'category-product-publish-'.$index])
                ->postJson('/api/v1/admin/products/'.$product['id'].'/status', ['action' => 'publish', 'reason' => '分类与商品资料已复核。'])
                ->assertOk();
        }

        $this->flushHeaders();
        $this->getJson('/api/v1/product-categories')->assertOk()->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.id', $daily)->assertJsonPath('data.items.0.product_count', 1);
        $this->getJson('/api/v1/products?category_id='.$daily)->assertOk()->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $dailyProduct['id'])->assertJsonPath('data.items.0.category.name', '生活补给');

        $this->withToken($token)->putJson('/api/v1/admin/product-categories/'.$daily, [
            'parent_id' => null, 'name' => '生活补给', 'slug' => 'daily-products', 'status' => 'inactive', 'sort_order' => 10,
        ])->assertOk()->assertJsonPath('data.status', 'inactive');
        $this->flushHeaders();
        $this->getJson('/api/v1/products?category_id='.$daily)->assertOk()->assertJsonCount(0, 'data.items');
        $this->getJson('/api/v1/products/'.$dailyProduct['id'])->assertNotFound();
        $this->withToken($token)->deleteJson('/api/v1/admin/product-categories/'.$daily)->assertUnprocessable();
        $this->withToken($token)->deleteJson('/api/v1/admin/product-categories/'.$unused)->assertNoContent();
        $this->assertDatabaseMissing('product_categories', ['public_id' => $unused]);
    }

    public function test_on_sale_product_update_rechecks_purchasable_definition_and_rolls_back(): void
    {
        $token = $this->adminToken('product-on-sale-editor');
        $category = $this->category($token, 'on-sale-editor');
        $template = $this->shippingTemplate($token);
        $created = $this->createProduct($token, $category, 'ON-SALE-EDITOR-001', 'on-sale-editor-create', $template);
        $this->withToken($token)->withHeaders(['Idempotency-Key' => 'on-sale-editor-publish'])
            ->postJson('/api/v1/admin/products/'.$created['id'].'/status', ['action' => 'publish', 'reason' => '商品资料已复核。'])
            ->assertOk();
        $detail = $this->withToken($token)->getJson('/api/v1/admin/products/'.$created['id'])->assertOk()->json('data');

        $withoutActiveSku = $this->product($category, 'ON-SALE-EDITOR-001', $template);
        $withoutActiveSku['version'] = $detail['version'];
        $withoutActiveSku['skus'][0]['status'] = 'inactive';
        $this->withToken($token)->putJson('/api/v1/admin/products/'.$created['id'], $withoutActiveSku)
            ->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');
        $this->withToken($token)->getJson('/api/v1/admin/products/'.$created['id'])
            ->assertOk()->assertJsonPath('data.status', 'on_sale')->assertJsonPath('data.skus.0.status', 'active')
            ->assertJsonPath('data.version', $detail['version']);

        $withoutPurchaseOption = $this->product($category, 'ON-SALE-EDITOR-001', $template);
        $withoutPurchaseOption['version'] = $detail['version'];
        foreach ($withoutPurchaseOption['skus'][0]['purchase_options'] as &$option) {
            $option['enabled'] = false;
        }
        unset($option);
        $this->withToken($token)->putJson('/api/v1/admin/products/'.$created['id'], $withoutPurchaseOption)
            ->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');
        $this->withToken($token)->getJson('/api/v1/admin/products/'.$created['id'])
            ->assertOk()->assertJsonPath('data.skus.0.purchase_options.0.enabled', true)
            ->assertJsonPath('data.version', $detail['version']);
    }

    private function category(string $token, string $slug = 'daily-goods'): string
    {
        return $this->withToken($token)->postJson('/api/v1/admin/product-categories', ['name' => '日用好物', 'slug' => $slug])
            ->assertCreated()->json('data.id');
    }

    private function createProduct(string $token, string $categoryId, string $skuCode, string $key, ?string $shippingTemplateId = null): array
    {
        return $this->withToken($token)->withHeaders(['Idempotency-Key' => $key])->postJson('/api/v1/admin/products', $this->product($categoryId, $skuCode, $shippingTemplateId))
            ->assertCreated()->json('data');
    }

    private function product(string $categoryId, string $skuCode = 'GIFT-001', ?string $shippingTemplateId = null): array
    {
        return [
            'category_id' => $categoryId, 'name' => '积分商城保温杯', 'subtitle' => '三种方式任选', 'description' => '统一价格、统一货品资料。',
            'skus' => [[
                'sku_code' => $skuCode, 'name' => '白色 450ml', 'specs' => ['颜色' => '白色', '容量' => '450ml'], 'fulfillment_type' => 'logistics', 'shipping_template_id' => $shippingTemplateId,
                'purchase_options' => [
                    ['purchase_mode' => 'cash', 'cash_amount' => 1990, 'points' => 0, 'enabled' => true],
                    ['purchase_mode' => 'points', 'cash_amount' => 0, 'points' => 2600, 'enabled' => true],
                    ['purchase_mode' => 'cash_points', 'cash_amount' => 990, 'points' => 1200, 'enabled' => true],
                ],
            ]],
        ];
    }

    private function shippingTemplate(string $token): string
    {
        return $this->withToken($token)->withHeaders(['Idempotency-Key' => 'product-test-shipping-001'])->postJson('/api/v1/admin/shipping-templates', [
            'name' => '全国固定运费', 'charge_type' => 'fixed', 'fixed_amount' => 600,
            'regions' => [['region_codes' => ['*'], 'deliverable' => true, 'remote_surcharge_amount' => 0]],
            'free_rules' => [], 'enabled' => true,
        ])->assertCreated()->json('data.id');
    }

    private function adminToken(string $account = 'product-root'): string
    {
        $this->seed(RbacSeeder::class);
        $admin = AdminUser::query()->create(['account' => $account, 'display_name' => $account, 'password' => 'AdminPassword12345!']);
        $admin->roles()->attach(Role::query()->where('code', 'super_admin')->value('id'));

        return $this->postJson('/api/v1/admin/auth/login', ['account' => $account, 'password' => 'AdminPassword12345!'])->assertOk()->json('data.access_token');
    }
}
