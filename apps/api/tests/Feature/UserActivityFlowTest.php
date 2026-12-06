<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Product\Models\Product;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class UserActivityFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_browse_history_and_favorites_are_split_by_type_and_scoped_per_user(): void
    {
        [$user, $token] = $this->loginAndConsent('13800138501');
        [$other, $otherToken] = $this->loginAndConsent('13800138502');
        $admin = AdminUser::query()->create(['account' => 'activity-admin', 'display_name' => '活动测试', 'password' => 'AdminPassword12345!']);
        $productA = $this->product($admin, 'ACTIVITY-A');
        $productB = $this->product($admin, 'ACTIVITY-B');
        $post = $this->communityPost($user, 'ACTIVITY-POST');
        $secondHand = $this->secondHandItem($user, 'ACTIVITY-SH');

        $this->withToken($token)->postJson('/api/v1/me/browse-history', ['target_type' => 'product', 'target_id' => $productA->public_id])->assertOk();
        $this->withToken($token)->postJson('/api/v1/me/browse-history', ['target_type' => 'product', 'target_id' => $productB->public_id])->assertOk();
        $this->withToken($token)->postJson('/api/v1/me/browse-history', ['target_type' => 'post', 'target_id' => $post])->assertOk();
        $this->withToken($token)->postJson('/api/v1/me/browse-history', ['target_type' => 'second_hand', 'target_id' => $secondHand])->assertOk();
        // 重复浏览只更新最近时间，不产生重复记录。
        $this->withToken($token)->postJson('/api/v1/me/browse-history', ['target_type' => 'product', 'target_id' => $productA->public_id])->assertOk();

        $history = $this->withToken($token)->getJson('/api/v1/me/browse-history?type=product')
            ->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.pagination.total', 2);
        $historyIds = collect($history->json('data.items'))->pluck('id')->all();
        $this->assertContains($productA->public_id, $historyIds);
        $this->assertContains($productB->public_id, $historyIds);
        $this->withToken($token)->getJson('/api/v1/me/browse-history?type=post')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $post)
            ->assertJsonPath('data.items.0.title', '活动测试帖子');
        $this->withToken($token)->getJson('/api/v1/me/browse-history?type=second_hand')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $secondHand)
            ->assertJsonPath('data.items.0.title', '活动测试闲置');

        $this->withToken($token)->postJson('/api/v1/products/'.$productA->public_id.'/favorite')->assertOk()->assertJsonPath('data.favorited', true);
        $this->withToken($token)->postJson('/api/v1/second-hand/items/'.$secondHand.'/favorite')
            ->assertOk()
            ->assertJsonPath('data.favorited', true)
            ->assertJsonPath('data.favorite_count', 1);
        DB::table('community_post_favorites')->insert([
            'community_post_id' => DB::table('community_posts')->where('public_id', $post)->value('id'),
            'user_id' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withToken($token)->getJson('/api/v1/me/favorites?type=product')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $productA->public_id);
        $this->withToken($token)->getJson('/api/v1/me/favorites?type=post')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $post);
        $this->withToken($token)->getJson('/api/v1/me/favorites?type=second_hand')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $secondHand)
            ->assertJsonPath('data.items.0.title', '活动测试闲置');

        $this->withToken($token)->getJson('/api/v1/me/center-stats')
            ->assertOk()
            ->assertJsonPath('data.favorites.product', 1)
            ->assertJsonPath('data.favorites.second_hand', 1)
            ->assertJsonPath('data.favorites.post', 1)
            ->assertJsonPath('data.history.product', 2)
            ->assertJsonPath('data.history.second_hand', 1)
            ->assertJsonPath('data.history.post', 1);

        $this->withToken($otherToken)->getJson('/api/v1/me/center-stats')
            ->assertOk()
            ->assertJsonPath('data.favorites.product', 0)
            ->assertJsonPath('data.favorites.second_hand', 0)
            ->assertJsonPath('data.favorites.post', 0)
            ->assertJsonPath('data.history.product', 0)
            ->assertJsonPath('data.history.second_hand', 0)
            ->assertJsonPath('data.history.post', 0);

        $this->withToken($token)->deleteJson('/api/v1/products/'.$productA->public_id.'/favorite')->assertOk()->assertJsonPath('data.favorited', false);
        $this->withToken($token)->getJson('/api/v1/me/favorites?type=product')->assertOk()->assertJsonCount(0, 'data.items');
        $this->withToken($token)->deleteJson('/api/v1/second-hand/items/'.$secondHand.'/favorite')
            ->assertOk()
            ->assertJsonPath('data.favorited', false)
            ->assertJsonPath('data.favorite_count', 0);
    }

    private function product(AdminUser $admin, string $suffix): Product
    {
        return Product::query()->create([
            'name' => '活动测试商品 '.$suffix,
            'subtitle' => '用于收藏与足迹测试',
            'description' => '',
            'gallery_images' => [],
            'status' => 'on_sale',
            'idempotency_key_hash' => hash('sha256', 'activity-product-'.$suffix),
            'created_by_admin_id' => $admin->id,
            'published_at' => now(),
        ]);
    }

    private function communityPost(User $author, string $suffix): string
    {
        $publicId = (string) Str::ulid();
        DB::table('community_posts')->insert([
            'public_id' => $publicId,
            'user_id' => $author->id,
            'title' => '活动测试帖子',
            'content' => '这是一条用于浏览足迹和收藏测试的帖子内容。',
            'category_code' => 'experience',
            'visibility' => 'public',
            'status' => 'published',
            'current_version_no' => 1,
            'published_version_no' => 1,
            'favorite_count' => 0,
            'idempotency_key_hash' => hash('sha256', 'activity-post-'.$suffix),
            'published_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $publicId;
    }

    private function secondHandItem(User $seller, string $suffix): string
    {
        $publicId = (string) Str::ulid();
        DB::table('second_hand_items')->insert([
            'public_id' => $publicId,
            'seller_user_id' => $seller->id,
            'title' => '活动测试闲置',
            'price' => 1999,
            'condition' => 'like_new',
            'trade_type' => 'meetup',
            'status' => 'on_sale',
            'idempotency_key_hash' => hash('sha256', 'activity-sh-'.$suffix),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $publicId;
    }

    /** @return array{User, string} */
    private function loginAndConsent(string $phone): array
    {
        $headers = ['X-Client-Platform' => 'h5-browser', 'X-Device-Id' => 'user-activity-'.$phone];
        $this->postJson('/api/v1/auth/phone/verification-codes', ['phone' => $phone, 'purpose' => 'login'], $headers)->assertAccepted();
        $login = $this->postJson('/api/v1/auth/phone/login', ['phone' => $phone, 'verification_code' => '246810'], $headers)->assertOk();
        $token = $login->json('data.access_token');
        foreach ($this->withToken($token)->getJson('/api/v1/me/legal-consents/pending?scope=account')->json('data') as $index => $document) {
            $this->withToken($token)->withHeaders(['Idempotency-Key' => 'user-activity-consent-'.$phone.'-'.$index, 'X-Client-Platform' => 'h5-browser'])->postJson('/api/v1/me/legal-consents', ['legal_document_version_id' => $document['id'], 'action' => 'accept', 'acknowledge_service_restriction' => false])->assertCreated();
        }

        return [User::query()->where('public_id', $login->json('data.user.id'))->firstOrFail(), $token];
    }
}
