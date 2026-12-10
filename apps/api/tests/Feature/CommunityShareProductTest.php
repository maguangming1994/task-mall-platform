<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Auth\Models\UserDevice;
use App\Modules\Auth\Models\UserSession;
use App\Modules\Auth\Services\AccessTokenService;
use App\Modules\Community\Models\CommunityPost;
use App\Modules\Community\Services\CommunityContentService;
use App\Modules\Community\Services\CommunityShareableProductService;
use App\Modules\Order\Models\CheckoutPreview;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\OrderBatch;
use App\Modules\Order\Models\OrderItem;
use App\Modules\Store\Models\Store;
use App\Modules\Store\Models\StoreMember;
use App\Modules\Store\Models\StoreProduct;
use App\Modules\Store\Models\StoreProductSku;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CommunityShareProductTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function makeStore(string $name, User $owner): Store
    {
        return Store::query()->create([
            'owner_user_id' => $owner->id,
            'name' => $name,
            'contact_phone' => '13800000000',
        ]);
    }

    private function makeProduct(Store $store, string $name, int $price = 1290, string $status = StoreProduct::STATUS_ON_SALE): StoreProduct
    {
        $creator = User::factory()->create(['status' => 'active']);
        $product = StoreProduct::query()->create([
            'store_id' => $store->id,
            'created_by_user_id' => $creator->id,
            'name' => $name,
            'cover_url' => 'https://cdn.example.test/'.$name.'.png',
            'status' => $status,
            'original_price_amount' => $price,
        ]);
        StoreProductSku::query()->create([
            'store_product_id' => $product->id,
            'name' => '默认规格',
            'cash_amount' => $price,
        ]);

        return $product;
    }

    private function grantGlobalAdmin(User $user): void
    {
        $admin = AdminUser::query()->create([
            'account' => 'admin-'.$user->id,
            'display_name' => '平台管理员',
            'password' => 'AdminPassword12345!',
            'user_id' => $user->id,
            'status' => 'active',
        ]);
        $role = Role::query()->firstOrCreate(
            ['code' => 'super_admin'],
            ['name' => '超级管理员', 'scope' => Role::SCOPE_GLOBAL]
        );
        $admin->roles()->attach($role->id);
    }

    private function grantStoreManager(User $user, Store $store): void
    {
        StoreMember::query()->create([
            'store_id' => $store->id,
            'user_id' => $user->id,
            'role' => StoreMember::ROLE_MANAGER,
            'status' => 'active',
        ]);
    }

    private function recordPurchase(User $buyer, StoreProduct $product): void
    {
        $preview = CheckoutPreview::query()->create([
            'user_id' => $buyer->id,
            'token_hash' => hash('sha256', 'preview-'.$buyer->id.'-'.$product->id),
            'request_hash' => hash('sha256', 'request-'.$buyer->id.'-'.$product->id),
            'request_snapshot' => [],
            'pricing_snapshot' => [],
            'expires_at' => now()->addDay(),
        ]);
        $batch = OrderBatch::query()->create([
            'user_id' => $buyer->id,
            'batch_no' => 'BATCH'.uniqid(),
            'client_platform' => 'wechat_mini',
            'capability_version' => 1,
            'idempotency_key_hash' => hash('sha256', 'batch-'.$buyer->id.'-'.$product->id.'-'.uniqid()),
            'checkout_preview_id' => $preview->id,
            'items_cash_amount' => 0,
            'items_points' => 0,
            'cash_discount_amount' => 0,
            'points_discount' => 0,
            'shipping_amount' => 0,
            'payable_cash_amount' => 0,
            'payable_points' => 0,
        ]);
        $order = Order::query()->create([
            'order_batch_id' => $batch->id,
            'order_no' => 'ORDER'.uniqid(),
            'user_id' => $buyer->id,
            'fulfillment_type' => 'logistics',
            'status' => 'paid',
            'cash_payment_method' => 'wallet',
            'items_cash_amount' => 0,
            'items_points' => 0,
            'cash_discount_amount' => 0,
            'points_discount' => 0,
            'shipping_amount' => 0,
            'payable_cash_amount' => 0,
            'payable_points' => 0,
        ]);
        $sku = $product->skus()->first();
        OrderItem::query()->create([
            'order_id' => $order->id,
            'product_sku_id' => null,
            'store_sku_id' => $sku->id,
            'product_public_id' => $product->public_id,
            'sku_public_id' => $sku->public_id,
            'product_name' => $product->name,
            'sku_name' => '默认规格',
            'specs_snapshot' => [],
            'purchase_mode' => 'cash',
            'fulfillment_type' => 'logistics',
            'quantity' => 1,
            'unit_cash_amount' => 0,
            'unit_points' => 0,
            'cash_subtotal' => 0,
            'points_subtotal' => 0,
            'purchase_limit_snapshot' => [],
            'store_id' => $product->store_id,
        ]);
    }

    private function publish(array $data): CommunityPost
    {
        $author = User::factory()->create(['status' => 'active']);
        $this->bindTestCampus($author);
        $reviewer = AdminUser::query()->create(['account' => 'share-reviewer', 'display_name' => '审核员', 'password' => 'AdminPassword12345!']);
        $post = app(CommunityContentService::class)->createPost($author, $data, 'share-post-'.uniqid());

        return app(CommunityContentService::class)->reviewPost($reviewer, $post, ['decision' => 'approve', 'note' => '通过。']);
    }

    public function test_shareable_scope_converges_by_identity(): void
    {
        $owner = User::factory()->create(['status' => 'active']);
        $storeA = $this->makeStore('A 店', $owner);
        $storeB = $this->makeStore('B 店', $owner);
        $pA1 = $this->makeProduct($storeA, 'A 店商品 1');
        $pA2 = $this->makeProduct($storeA, 'A 店商品 2');
        $pB1 = $this->makeProduct($storeB, 'B 店商品 1');
        $draft = $this->makeProduct($storeA, '草稿商品', 100, StoreProduct::STATUS_DRAFT);

        $shareable = app(CommunityShareableProductService::class);

        // 平台管理员：全部在售
        $admin = User::factory()->create(['status' => 'active']);
        $this->grantGlobalAdmin($admin);
        $this->assertEqualsCanonicalizing(
            [$pA1->public_id, $pA2->public_id, $pB1->public_id],
            $shareable->scopeForUser($admin)->pluck('public_id')->all()
        );

        // 店长：全部在售（可推荐任意门店商品，不再限本店）
        $manager = User::factory()->create(['status' => 'active']);
        $this->grantStoreManager($manager, $storeA);
        $this->assertEqualsCanonicalizing(
            [$pA1->public_id, $pA2->public_id, $pB1->public_id],
            $shareable->scopeForUser($manager)->pluck('public_id')->all()
        );

        // 普通用户（有购买记录）：全部在售
        $buyer = User::factory()->create(['status' => 'active']);
        $this->recordPurchase($buyer, $pB1);
        $this->assertEqualsCanonicalizing(
            [$pA1->public_id, $pA2->public_id, $pB1->public_id],
            $shareable->scopeForUser($buyer)->pluck('public_id')->all()
        );

        // 无购买记录的普通用户：同样全部在售
        $stranger = User::factory()->create(['status' => 'active']);
        $this->assertEqualsCanonicalizing(
            [$pA1->public_id, $pA2->public_id, $pB1->public_id],
            $shareable->scopeForUser($stranger)->pluck('public_id')->all()
        );

        // 草稿/下架商品不出现在任何范围
        $this->assertNotContains($draft->public_id, $shareable->scopeForUser($admin)->pluck('public_id')->all());
        $this->assertNotContains($draft->public_id, $shareable->scopeForUser($stranger)->pluck('public_id')->all());
    }

    public function test_post_can_attach_product_and_persist_snapshot(): void
    {
        $owner = User::factory()->create(['status' => 'active']);
        $store = $this->makeStore('奶茶店', $owner);
        $product = $this->makeProduct($store, '招牌珍珠奶茶', 1290);

        $manager = User::factory()->create(['status' => 'active']);
        $this->bindTestCampus($manager);
        $this->grantStoreManager($manager, $store);

        $shareable = app(CommunityShareableProductService::class);
        $snapshot = $shareable->resolveForUser($manager, $product->public_id);
        $this->assertNotNull($snapshot);

        $data = [
            'title' => '招牌奶茶真的绝了',
            'content' => '这是一段用于验证社区帖子挂载店铺商品的正文内容，长度满足发布要求。',
            'category_code' => 'experience',
        ] + $snapshot;

        $post = $this->publish($data);
        $post->refresh();

        $this->assertSame($product->id, $post->store_product_id);
        $this->assertSame('招牌珍珠奶茶', $post->product_name);
        $this->assertSame(1290, $post->product_price_amount);
        $this->assertSame($store->id, $post->product_store_id);
        $this->assertSame('奶茶店', $post->product_store_name);

        $this->getJson("/api/v1/community/posts/{$post->public_id}")
            ->assertOk()
            ->assertJsonPath('data.product.id', $product->public_id)
            ->assertJsonPath('data.product.name', '招牌珍珠奶茶')
            ->assertJsonPath('data.product.price_amount', 1290)
            ->assertJsonPath('data.product.store_name', '奶茶店')
            ->assertJsonPath('data.product.available', true);
    }

    public function test_out_of_scope_or_unavailable_product_is_rejected(): void
    {
        // 新逻辑下所有在售商品都可挂，"越权"概念已消失；本测试覆盖"已下架商品不可挂"的拒绝场景。
        $owner = User::factory()->create(['status' => 'active']);
        $storeA = $this->makeStore('A 店', $owner);
        $offShelf = $this->makeProduct($storeA, '已下架商品', 100, StoreProduct::STATUS_OFF_SHELF);

        $user = User::factory()->create(['status' => 'active']);
        $shareable = app(CommunityShareableProductService::class);

        // 已下架商品不在可选范围，挂载时被拒
        $this->expectException(ValidationException::class);
        $shareable->resolveForUser($user, $offShelf->public_id);
    }

    public function test_off_shelf_product_is_rejected_when_attaching(): void
    {
        $owner = User::factory()->create(['status' => 'active']);
        $store = $this->makeStore('店', $owner);
        $offShelf = $this->makeProduct($store, '已下架商品', 100, StoreProduct::STATUS_OFF_SHELF);

        $manager = User::factory()->create(['status' => 'active']);
        $this->grantStoreManager($manager, $store);

        $this->expectException(ValidationException::class);
        app(CommunityShareableProductService::class)->resolveForUser($manager, $offShelf->public_id);
    }

    public function test_nonexistent_product_is_rejected(): void
    {
        $owner = User::factory()->create(['status' => 'active']);
        $store = $this->makeStore('店', $owner);
        $manager = User::factory()->create(['status' => 'active']);
        $this->grantStoreManager($manager, $store);

        $this->expectException(ValidationException::class);
        app(CommunityShareableProductService::class)->resolveForUser($manager, '01HZZZZZZZZZZZZZZZZZZZZZZZZZ');
    }

    public function test_product_becomes_unavailable_after_off_shelf_but_snapshot_kept(): void
    {
        $owner = User::factory()->create(['status' => 'active']);
        $store = $this->makeStore('奶茶店', $owner);
        $product = $this->makeProduct($store, '招牌奶茶', 1290);

        $manager = User::factory()->create(['status' => 'active']);
        $this->bindTestCampus($manager);
        $this->grantStoreManager($manager, $store);

        $snapshot = app(CommunityShareableProductService::class)->resolveForUser($manager, $product->public_id);
        $post = $this->publish([
            'title' => '好喝的奶茶',
            'content' => '这是一段用于验证商品下架后帖子仍展示快照的正文内容。',
            'category_code' => 'experience',
        ] + $snapshot);

        $this->getJson("/api/v1/community/posts/{$post->public_id}")
            ->assertOk()
            ->assertJsonPath('data.product.available', true);

        $product->update(['status' => StoreProduct::STATUS_OFF_SHELF]);

        $this->getJson("/api/v1/community/posts/{$post->public_id}")
            ->assertOk()
            ->assertJsonPath('data.product.available', false)
            ->assertJsonPath('data.product.name', '招牌奶茶')
            ->assertJsonPath('data.product.price_amount', 1290);
    }

    public function test_post_without_product_has_null_product(): void
    {
        $post = $this->publish([
            'title' => '没有商品的帖子',
            'content' => '这是一段用于验证未挂载商品时 product 字段为空的正文内容。',
            'category_code' => 'guide',
        ]);

        $this->assertNull($post->store_product_id);
        $this->getJson("/api/v1/community/posts/{$post->public_id}")
            ->assertOk()
            ->assertJsonPath('data.product', null);
    }

    public function test_shareable_products_endpoint_returns_scoped_list_for_authenticated_user(): void
    {
        $owner = User::factory()->create(['status' => 'active']);
        $store = $this->makeStore('店', $owner);
        $this->makeProduct($store, '可分享商品');

        $manager = User::factory()->create(['status' => 'active']);
        $this->grantStoreManager($manager, $store);
        $token = $this->userToken($manager);
        $this->acceptCommunityConsents($token);

        $this->withToken($token)
            ->getJson('/api/v1/community/shareable-products?page=1&page_size=20')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.name', '可分享商品')
            ->assertJsonPath('data.items.0.price_amount', 1290);
    }

    private function acceptCommunityConsents(string $token): void
    {
        $pending = $this->withToken($token)
            ->getJson('/api/v1/me/legal-consents/pending?scope=community', ['X-Client-Platform' => 'h5-browser'])
            ->assertOk()
            ->json('data');
        foreach ($pending as $index => $document) {
            $this->withToken($token)
                ->withHeaders(['Idempotency-Key' => "share-consent-{$index}", 'X-Client-Platform' => 'h5-browser'])
                ->postJson('/api/v1/me/legal-consents', [
                    'legal_document_version_id' => $document['id'],
                    'action' => 'accept',
                    'acknowledge_service_restriction' => false,
                ])->assertCreated();
        }
    }

    private function userToken(User $user): string
    {
        $device = UserDevice::query()->create([
            'user_id' => $user->id,
            'device_fingerprint_hash' => hash('sha256', 'community-share-device-'.$user->id),
            'client_platform' => 'web_h5',
            'last_active_at' => now(),
        ]);
        $session = UserSession::query()->create([
            'user_id' => $user->id,
            'user_device_id' => $device->id,
            'refresh_token_hash' => hash('sha256', 'community-share-refresh-'.$user->id),
            'issued_at' => now(),
            'expires_at' => now()->addDay(),
        ]);

        return app(AccessTokenService::class)->issue($user, $session)['token'];
    }
}
