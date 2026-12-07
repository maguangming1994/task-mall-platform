<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Campus\Models\Campus;
use App\Modules\Circle\Models\Circle;
use App\Modules\Circle\Models\CircleModerationLog;
use App\Modules\Community\Models\CommunityPost;
use App\Modules\Community\Services\CommunityContentService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CirclePostEnhancementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_post_can_target_multiple_circles_and_feeds_filter_by_each_circle(): void
    {
        $campus = $this->seedCampus();
        [$userToken, $user] = $this->phoneLoginWithCommunityConsent('13800139301');
        [$circleA, $circleB, $circleC] = $this->circles($campus, ['多圈A', '多圈B', '未加入C']);

        foreach ([$circleA, $circleB] as $circle) {
            $this->withToken($userToken)->postJson("/api/v1/circles/{$circle->public_id}/join")->assertOk();
        }

        $this->withToken($userToken)->withHeaders(['Idempotency-Key' => 'multi-circle-non-member'])
            ->postJson('/api/v1/community/posts', [
                'title' => '包含未加入圈子的发帖',
                'content' => '这是一段用于验证多圈发帖时必须加入全部目标圈子的正文内容。',
                'category_code' => 'experience',
                'circle_ids' => [$circleA->public_id, $circleC->public_id],
            ])->assertForbidden()->assertJsonPath('code', 'CIRCLE_MEMBERSHIP_REQUIRED');

        $created = $this->withToken($userToken)->withHeaders(['Idempotency-Key' => 'multi-circle-publish'])
            ->postJson('/api/v1/community/posts', [
                'title' => '一帖同步两个圈子',
                'content' => '这条动态会同时展示在两个已加入的圈子中，用于验证多圈关联。',
                'category_code' => 'experience',
                'circle_ids' => [$circleA->public_id, $circleB->public_id],
            ])->assertCreated();
        $post = CommunityPost::query()->where('public_id', $created->json('data.id'))->firstOrFail();
        $this->assertCount(2, $created->json('data.circles'));
        $this->assertSame($circleA->id, $post->circle_id);
        $this->assertSame(2, $post->circles()->count());

        $reviewer = AdminUser::query()->create(['account' => 'multi-circle-reviewer', 'display_name' => '圈子审核员', 'password' => 'AdminPassword12345!']);
        app(CommunityContentService::class)->reviewPost($reviewer, $post, ['decision' => 'approve', 'note' => '圈子动态审核通过。']);

        foreach ([$circleA, $circleB] as $circle) {
            $this->withToken($userToken)->getJson("/api/v1/community/posts?circle_id={$circle->public_id}")
                ->assertOk()
                ->assertJsonPath('data.pagination.total', 1)
                ->assertJsonPath('data.items.0.id', $post->public_id)
                ->assertJsonCount(2, 'data.items.0.circles');
        }

        $adminToken = $this->adminToken('multi-circle-admin');
        $this->withToken($adminToken)->getJson("/api/v1/admin/community/posts?circle_id={$circleB->public_id}")
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.id', $post->public_id);
    }

    public function test_pin_expiry_and_pin_order_control_circle_feed_sorting(): void
    {
        $campus = $this->seedCampus();
        [$ownerToken, $owner] = $this->phoneLoginWithCommunityConsent('13800139302');
        [$circle] = $this->circles($campus, ['置顶排序圈']);
        $this->withToken($ownerToken)->postJson("/api/v1/circles/{$circle->public_id}/join")->assertOk();
        $adminToken = $this->adminToken('pin-order-admin');
        $this->withToken($adminToken)
            ->putJson("/api/v1/admin/circles/{$circle->public_id}/members/{$owner->public_id}/role", ['role' => 'owner'])
            ->assertOk();

        $service = app(CommunityContentService::class);
        $reviewer = AdminUser::query()->create(['account' => 'pin-order-reviewer', 'display_name' => '圈子审核员', 'password' => 'AdminPassword12345!']);
        $posts = [];
        foreach (['排序动态一', '排序动态二', '排序动态三'] as $index => $title) {
            $post = $service->createPost($owner, [
                'title' => $title,
                'content' => "用于验证置顶有效期与排序的第 {$index} 条动态正文内容。",
                'category_code' => 'experience',
                'circle_id' => $circle->id,
            ], 'pin-order-'.$index);
            $service->reviewPost($reviewer, $post, ['decision' => 'approve', 'note' => '圈子动态审核通过。']);
            CommunityPost::query()->whereKey($post->id)->update(['published_at' => now()->subMinutes(10 - $index)]);
            $posts[] = $post->fresh();
        }
        [$first, $second, $third] = $posts;

        $this->withToken($ownerToken)
            ->putJson("/api/v1/circles/{$circle->public_id}/posts/{$first->public_id}/highlight", ['pinned' => true, 'pinned_days' => 3])
            ->assertOk()
            ->assertJsonPath('data.is_pinned', true)
            ->assertJsonPath('data.circle_pin_order', 0);
        $this->withToken($ownerToken)
            ->putJson("/api/v1/circles/{$circle->public_id}/posts/{$second->public_id}/highlight", ['pinned' => true, 'pinned_days' => 0])
            ->assertOk()
            ->assertJsonPath('data.circle_pinned_until', null);

        $this->withToken($ownerToken)
            ->putJson("/api/v1/circles/{$circle->public_id}/posts/{$first->public_id}/highlight", ['pin_order' => 5])
            ->assertOk();
        $this->withToken($ownerToken)
            ->putJson("/api/v1/circles/{$circle->public_id}/posts/{$second->public_id}/highlight", ['pin_order' => 9])
            ->assertOk();

        $this->withToken($ownerToken)->getJson("/api/v1/community/posts?circle_id={$circle->public_id}")
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $second->public_id)
            ->assertJsonPath('data.items.1.id', $first->public_id)
            ->assertJsonPath('data.items.2.id', $third->public_id);

        CommunityPost::query()->whereKey($first->id)->update(['circle_pinned_until' => now()->subMinute()]);

        $feed = $this->withToken($ownerToken)->getJson("/api/v1/community/posts?circle_id={$circle->public_id}")
            ->assertOk()
            ->json('data.items');
        $this->assertSame($second->public_id, $feed[0]['id']);
        $this->assertTrue($feed[0]['is_pinned']);
        $expired = collect($feed)->firstWhere('id', $first->public_id);
        $this->assertFalse($expired['is_pinned']);

        $logs = CircleModerationLog::query()->where('action', 'pin_order')->get();
        $this->assertGreaterThanOrEqual(2, $logs->count());
    }

    public function test_auto_pin_command_pins_top_liked_post_and_writes_system_log(): void
    {
        config([
            'community.circle.auto_pin_enabled' => true,
            'community.circle.auto_pin_likes' => 2,
            'community.circle.auto_pin_window_days' => 7,
            'community.circle.auto_pin_days' => 3,
        ]);

        $campus = $this->seedCampus();
        [, $owner] = $this->phoneLoginWithCommunityConsent('13800139303');
        [$circle] = $this->circles($campus, ['自动置顶圈']);
        $service = app(CommunityContentService::class);
        $reviewer = AdminUser::query()->create(['account' => 'auto-pin-reviewer', 'display_name' => '圈子审核员', 'password' => 'AdminPassword12345!']);

        $low = $service->createPost($owner, [
            'title' => '低赞动态分享贴',
            'content' => '用于验证自动置顶阈值的低赞动态正文内容。',
            'category_code' => 'experience',
            'circle_id' => $circle->id,
        ], 'auto-pin-low');
        $high = $service->createPost($owner, [
            'title' => '高赞动态分享贴',
            'content' => '用于验证自动置顶选择最高赞动态的正文内容。',
            'category_code' => 'experience',
            'circle_id' => $circle->id,
        ], 'auto-pin-high');
        foreach ([[$low, 1], [$high, 5]] as [$post, $likes]) {
            $service->reviewPost($reviewer, $post, ['decision' => 'approve', 'note' => '圈子动态审核通过。']);
            CommunityPost::query()->whereKey($post->id)->update(['like_count' => $likes, 'published_at' => now()->subHour()]);
        }

        $this->artisan('community:auto-pin-circle-posts')->assertSuccessful();

        $pinned = $high->fresh();
        $this->assertNotNull($pinned->circle_pinned_at);
        $this->assertNotNull($pinned->circle_pinned_until);
        $this->assertNull($low->fresh()->circle_pinned_at);

        $log = CircleModerationLog::query()->where('action', 'pin')->where('actor_type', 'system')->first();
        $this->assertNotNull($log);
        $this->assertSame($pinned->id, $log->post_id);

        // 已有有效置顶时再次执行不会重复自动置顶。
        $this->artisan('community:auto-pin-circle-posts')->assertSuccessful();
        $this->assertSame(1, CircleModerationLog::query()->where('action', 'pin')->count());

        $adminToken = $this->adminToken('auto-pin-admin');
        $this->withToken($adminToken)->getJson('/api/v1/admin/circle-moderation-logs?action=pin&actor_type=system')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.post_id', $pinned->public_id)
            ->assertJsonPath('data.items.0.post_title', '高赞动态分享贴')
            ->assertJsonPath('data.items.0.circle_id', $circle->public_id);
    }

    public function test_moderation_logs_record_user_and_admin_actions(): void
    {
        $campus = $this->seedCampus();
        [$ownerToken, $owner] = $this->phoneLoginWithCommunityConsent('13800139304');
        [$circle] = $this->circles($campus, ['日志观察圈']);
        $this->withToken($ownerToken)->postJson("/api/v1/circles/{$circle->public_id}/join")->assertOk();
        $adminToken = $this->adminToken('moderation-log-admin');
        $this->withToken($adminToken)
            ->putJson("/api/v1/admin/circles/{$circle->public_id}/members/{$owner->public_id}/role", ['role' => 'owner'])
            ->assertOk();

        $service = app(CommunityContentService::class);
        $reviewer = AdminUser::query()->create(['account' => 'moderation-log-reviewer', 'display_name' => '圈子审核员', 'password' => 'AdminPassword12345!']);
        $post = $service->createPost($owner, [
            'title' => '日志记录动态',
            'content' => '用于验证圈主与管理员操作都会写入圈子操作日志的正文内容。',
            'category_code' => 'experience',
            'circle_id' => $circle->id,
        ], 'moderation-log-post');
        $service->reviewPost($reviewer, $post, ['decision' => 'approve', 'note' => '圈子动态审核通过。']);

        $this->withToken($ownerToken)
            ->putJson("/api/v1/circles/{$circle->public_id}/posts/{$post->public_id}/highlight", ['pinned' => true])
            ->assertOk();
        $this->withToken($adminToken)
            ->putJson("/api/v1/admin/circles/{$circle->public_id}/posts/{$post->public_id}/highlight", ['featured' => true])
            ->assertOk();

        $this->assertTrue(CircleModerationLog::query()->where('action', 'owner_assigned')->exists());

        $this->withToken($adminToken)->getJson('/api/v1/admin/circle-moderation-logs')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 3);

        $this->withToken($adminToken)->getJson('/api/v1/admin/circle-moderation-logs?actor_type=user')
            ->assertOk()
            ->assertJsonPath('data.items.0.action', 'pin')
            ->assertJsonPath('data.items.0.actor_type', 'user');

        $this->withToken($adminToken)->getJson("/api/v1/admin/circle-moderation-logs?circle_id={$circle->public_id}")
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 3);
    }

    private function seedCampus(): Campus
    {
        return Campus::query()->firstOrCreate(
            ['code' => 'test-campus'],
            [
                'name' => '测试大学',
                'status' => 'active',
                'catalog_type' => 'manual',
                'catalog_status' => 'manual',
            ],
        );
    }

    /**
     * @param  array<int, string>  $names
     * @return array<int, Circle>
     */
    private function circles(Campus $campus, array $names): array
    {
        return array_map(
            fn (string $name): Circle => Circle::query()->create([
                'campus_id' => $campus->id,
                'name' => $name,
                'category' => 'general',
                'is_published' => true,
            ]),
            $names,
        );
    }

    private function adminToken(string $account): string
    {
        $admin = AdminUser::query()->create(['account' => $account, 'display_name' => $account, 'password' => 'AdminPassword12345!']);
        $admin->roles()->attach(Role::query()->where('code', 'super_admin')->value('id'));

        $token = $this->postJson('/api/v1/admin/auth/login', ['account' => $account, 'password' => 'AdminPassword12345!'])
            ->assertOk()->json('data.access_token');
        $this->withToken($token)->postJson('/api/v1/admin/auth/verify', ['password' => 'AdminPassword12345!'])->assertOk();

        return $token;
    }

    /** @return array{0:string,1:User} */
    private function phoneLoginWithCommunityConsent(string $phone): array
    {
        $headers = ['X-Client-Platform' => 'h5-browser', 'X-Device-Id' => 'circle-enhance-'.$phone];
        $this->postJson('/api/v1/auth/phone/verification-codes', ['phone' => $phone, 'purpose' => 'login'], $headers)->assertAccepted();
        $login = $this->postJson('/api/v1/auth/phone/login', ['phone' => $phone, 'verification_code' => '246810'], $headers)->assertOk();
        $token = $login->json('data.access_token');
        $user = User::query()->where('public_id', $login->json('data.user.id'))->firstOrFail();
        $this->bindTestCampus($user);
        foreach ($this->withToken($token)->getJson('/api/v1/me/legal-consents/pending?scope=community')->assertOk()->json('data') as $index => $document) {
            $this->withToken($token)->withHeaders(['Idempotency-Key' => "circle-enhance-consent-{$phone}-{$index}", 'X-Client-Platform' => 'h5-browser'])
                ->postJson('/api/v1/me/legal-consents', ['legal_document_version_id' => $document['id'], 'action' => 'accept', 'acknowledge_service_restriction' => false])
                ->assertCreated();
        }

        return [$token, $user];
    }
}
