<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Campus\Models\Campus;
use App\Modules\Circle\Models\Circle;
use App\Modules\Community\Models\CommunityPost;
use App\Modules\Community\Services\CommunityContentService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CirclePostFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_membership_is_required_to_publish_and_circle_feed_is_scoped(): void
    {
        $campus = $this->seedCampus();
        [$memberToken, $member] = $this->phoneLoginWithCommunityConsent('13800139201');
        [$otherToken, $other] = $this->phoneLoginWithCommunityConsent('13800139202');
        $circle = Circle::query()->create([
            'campus_id' => $campus->id,
            'name' => '考研自习圈',
            'description' => '一起自习、互相监督',
            'category' => 'study',
            'is_published' => true,
        ]);
        $otherCircle = Circle::query()->create([
            'campus_id' => $campus->id,
            'name' => '篮球搭子圈',
            'category' => 'sports',
            'is_published' => true,
        ]);

        $this->withToken($memberToken)->withHeaders(['Idempotency-Key' => 'circle-post-non-member'])
            ->postJson('/api/v1/community/posts', [
                'title' => '还没加入就发帖',
                'content' => '这是一段用于验证非圈子成员不能向圈子发布动态的正文内容。',
                'category_code' => 'experience',
                'circle_id' => $circle->public_id,
            ])->assertForbidden()->assertJsonPath('code', 'CIRCLE_MEMBERSHIP_REQUIRED');

        $this->withToken($memberToken)->postJson("/api/v1/circles/{$circle->public_id}/join")
            ->assertOk()
            ->assertJsonPath('data.can_post', true)
            ->assertJsonPath('data.post_count', 0);

        $created = $this->withToken($memberToken)->withHeaders(['Idempotency-Key' => 'circle-post-member'])
            ->postJson('/api/v1/community/posts', [
                'title' => '图书馆三楼自习打卡',
                'content' => '今天在图书馆三楼自习了一整天，欢迎同圈同学一起组队复习。',
                'category_code' => 'experience',
                'circle_id' => $circle->public_id,
            ])->assertCreated();
        $postId = $created->json('data.id');
        $post = CommunityPost::query()->where('public_id', $postId)->firstOrFail();
        $this->assertSame($circle->id, $post->circle_id);

        $admin = AdminUser::query()->create(['account' => 'circle-post-reviewer', 'display_name' => '圈子审核员', 'password' => 'AdminPassword12345!']);
        app(CommunityContentService::class)->reviewPost($admin, $post, ['decision' => 'approve', 'note' => '圈子动态审核通过。']);

        $this->withToken($otherToken)->postJson("/api/v1/circles/{$otherCircle->public_id}/join")->assertOk();
        $otherPost = app(CommunityContentService::class)->createPost($other, [
            'title' => '周末篮球约起',
            'content' => '周六下午三点在体育馆集合，欢迎同圈同学一起来打篮球。',
            'category_code' => 'experience',
            'circle_id' => $otherCircle->id,
        ], 'circle-post-other-member');
        app(CommunityContentService::class)->reviewPost($admin, $otherPost, ['decision' => 'approve', 'note' => '圈子动态审核通过。']);

        $this->withToken($otherToken)->getJson("/api/v1/community/posts?circle_id={$circle->public_id}")
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.id', $postId)
            ->assertJsonPath('data.items.0.circle.id', $circle->public_id)
            ->assertJsonPath('data.items.0.circle.name', '考研自习圈');

        $this->withToken($memberToken)->getJson("/api/v1/community/posts?circle_id={$otherCircle->public_id}")
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.id', $otherPost->public_id);

        $this->withToken($memberToken)->getJson("/api/v1/circles/{$circle->public_id}")
            ->assertOk()
            ->assertJsonPath('data.post_count', 1)
            ->assertJsonPath('data.can_post', true);

        $this->withToken($memberToken)->deleteJson("/api/v1/circles/{$circle->public_id}/join")->assertOk();

        $this->withToken($memberToken)->withHeaders(['Idempotency-Key' => 'circle-post-after-leave'])
            ->postJson('/api/v1/community/posts', [
                'title' => '退出后再次发帖',
                'content' => '这是一段用于验证退出圈子后不能继续向圈子发布动态的正文内容。',
                'category_code' => 'experience',
                'circle_id' => $circle->public_id,
            ])->assertForbidden()->assertJsonPath('code', 'CIRCLE_MEMBERSHIP_REQUIRED');
    }

    public function test_circle_feed_hides_unpublished_posts_and_admin_can_filter_by_circle(): void
    {
        $campus = $this->seedCampus();
        [$userToken, $user] = $this->phoneLoginWithCommunityConsent('13800139203');
        $circle = Circle::query()->create([
            'campus_id' => $campus->id,
            'name' => '摄影同好圈',
            'category' => 'life',
            'is_published' => true,
        ]);
        $service = app(CommunityContentService::class);
        $published = $service->createPost($user, [
            'title' => '校园秋景拍摄分享',
            'content' => '分享一组今天在校园里拍到的秋景照片，欢迎同圈同学交流构图。',
            'category_code' => 'showcase',
            'circle_id' => $circle->id,
        ], 'circle-post-published');
        $admin = AdminUser::query()->create(['account' => 'circle-feed-reviewer', 'display_name' => '圈子审核员', 'password' => 'AdminPassword12345!']);
        $service->reviewPost($admin, $published, ['decision' => 'approve', 'note' => '圈子动态审核通过。']);

        $pending = $service->createPost($user, [
            'title' => '待审核的圈子动态',
            'content' => '这是一段尚未通过审核的圈子动态正文，不应该出现在公开动态列表中。',
            'category_code' => 'showcase',
            'circle_id' => $circle->id,
        ], 'circle-post-pending');
        CommunityPost::query()->whereKey($pending->id)->update(['status' => 'pending_review', 'published_at' => null]);

        $this->withToken($userToken)->getJson("/api/v1/community/posts?circle_id={$circle->public_id}")
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.id', $published->public_id);

        $adminToken = $this->adminToken('circle-feed-admin');
        $this->withToken($adminToken)->getJson('/api/v1/admin/circles')
            ->assertOk()
            ->assertJsonFragment(['id' => $circle->public_id, 'post_count' => 1]);

        $this->withToken($adminToken)->getJson("/api/v1/admin/community/posts?circle_id={$circle->public_id}")
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 2)
            ->assertJsonPath('data.items.0.circle.name', '摄影同好圈');
    }

    public function test_circle_owner_can_pin_and_feature_posts_and_feed_sorts_them(): void
    {
        $campus = $this->seedCampus();
        [$ownerToken, $owner] = $this->phoneLoginWithCommunityConsent('13800139204');
        [$memberToken, $member] = $this->phoneLoginWithCommunityConsent('13800139205');
        $circle = Circle::query()->create([
            'campus_id' => $campus->id,
            'name' => '社团活动圈',
            'category' => 'general',
            'is_published' => true,
        ]);
        $this->withToken($ownerToken)->postJson("/api/v1/circles/{$circle->public_id}/join")->assertOk();
        $this->withToken($memberToken)->postJson("/api/v1/circles/{$circle->public_id}/join")->assertOk();

        $adminToken = $this->adminToken('circle-highlight-admin');
        $this->withToken($adminToken)
            ->putJson("/api/v1/admin/circles/{$circle->public_id}/members/{$owner->public_id}/role", ['role' => 'owner'])
            ->assertOk()
            ->assertJsonPath('data.role', 'owner');
        $this->withToken($ownerToken)->getJson("/api/v1/circles/{$circle->public_id}")
            ->assertOk()
            ->assertJsonPath('data.my_role', 'owner');

        $service = app(CommunityContentService::class);
        $reviewer = AdminUser::query()->create(['account' => 'circle-highlight-reviewer', 'display_name' => '圈子审核员', 'password' => 'AdminPassword12345!']);
        $posts = [];
        foreach (['第一条普通动态', '第二条普通动态', '第三条普通动态'] as $index => $title) {
            $post = $service->createPost($owner, [
                'title' => $title,
                'content' => "这是用于验证圈子置顶与精华排序的第 {$index} 条动态正文内容。",
                'category_code' => 'experience',
                'circle_id' => $circle->id,
            ], 'circle-highlight-'.$index);
            $service->reviewPost($reviewer, $post, ['decision' => 'approve', 'note' => '圈子动态审核通过。']);
            CommunityPost::query()->whereKey($post->id)->update(['published_at' => now()->subMinutes(10 - $index)]);
            $posts[] = $post->fresh();
        }
        [$oldest, $middle, $newest] = $posts;

        $this->withToken($memberToken)
            ->putJson("/api/v1/circles/{$circle->public_id}/posts/{$oldest->public_id}/highlight", ['pinned' => true])
            ->assertForbidden()
            ->assertJsonPath('code', 'CIRCLE_MANAGER_ONLY');

        $this->withToken($ownerToken)
            ->putJson("/api/v1/circles/{$circle->public_id}/posts/{$oldest->public_id}/highlight", ['pinned' => true])
            ->assertOk()
            ->assertJsonPath('data.is_pinned', true);
        $this->withToken($ownerToken)
            ->putJson("/api/v1/circles/{$circle->public_id}/posts/{$middle->public_id}/highlight", ['featured' => true])
            ->assertOk()
            ->assertJsonPath('data.is_featured', true);

        $this->withToken($ownerToken)->getJson("/api/v1/community/posts?circle_id={$circle->public_id}")
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 3)
            ->assertJsonPath('data.items.0.id', $oldest->public_id)
            ->assertJsonPath('data.items.0.is_pinned', true)
            ->assertJsonPath('data.items.1.id', $middle->public_id)
            ->assertJsonPath('data.items.1.is_featured', true)
            ->assertJsonPath('data.items.2.id', $newest->public_id);

        $this->withToken($adminToken)
            ->putJson("/api/v1/admin/circles/{$circle->public_id}/posts/{$newest->public_id}/highlight", ['pinned' => true])
            ->assertOk()
            ->assertJsonPath('data.is_pinned', true);

        $this->withToken($adminToken)
            ->putJson("/api/v1/admin/circles/{$circle->public_id}/members/{$member->public_id}/role", ['role' => 'owner'])
            ->assertOk();
        $members = $this->withToken($adminToken)->getJson("/api/v1/admin/circles/{$circle->public_id}/members")
            ->assertOk()->json('data.items');
        $owners = collect($members)->where('role', 'owner');
        $this->assertCount(1, $owners);
        $this->assertSame($member->public_id, $owners->first()['user_id']);
    }

    public function test_circle_members_can_like_and_unlike_posts_inside_circle_shell(): void
    {
        $campus = $this->seedCampus();
        [$ownerToken, $owner] = $this->phoneLoginWithCommunityConsent('13800139206');
        [$memberToken, $member] = $this->phoneLoginWithCommunityConsent('13800139207');
        [$outsiderToken] = $this->phoneLoginWithCommunityConsent('13800139208');
        $circle = Circle::query()->create([
            'campus_id' => $campus->id,
            'name' => '摄影打卡圈',
            'category' => 'life',
            'is_published' => true,
        ]);
        $this->withToken($ownerToken)->postJson("/api/v1/circles/{$circle->public_id}/join")->assertOk();
        $this->withToken($memberToken)->postJson("/api/v1/circles/{$circle->public_id}/join")->assertOk();

        $service = app(CommunityContentService::class);
        $reviewer = AdminUser::query()->create(['account' => 'circle-like-reviewer', 'display_name' => '圈子审核员', 'password' => 'AdminPassword12345!']);
        $post = $service->createPost($owner, [
            'title' => '今日校园光影',
            'content' => '分享一张今天在操场拍到的夕阳照片，欢迎圈内同学交流。',
            'category_code' => 'showcase',
            'circle_id' => $circle->id,
        ], 'circle-like-post');
        $service->reviewPost($reviewer, $post, ['decision' => 'approve', 'note' => '圈子动态审核通过。']);

        $this->withToken($memberToken)->postJson("/api/v1/circles/{$circle->public_id}/posts/{$post->public_id}/like")
            ->assertOk()
            ->assertJsonPath('data.like_count', 1)
            ->assertJsonPath('data.liked_by_me', true);
        // 重复点赞保持幂等
        $this->withToken($memberToken)->postJson("/api/v1/circles/{$circle->public_id}/posts/{$post->public_id}/like")
            ->assertOk()
            ->assertJsonPath('data.like_count', 1);

        $this->withToken($memberToken)->getJson("/api/v1/circles/{$circle->public_id}/posts")
            ->assertOk()
            ->assertJsonPath('data.items.0.liked_by_me', true)
            ->assertJsonPath('data.items.0.like_count', 1);

        $this->withToken($memberToken)->deleteJson("/api/v1/circles/{$circle->public_id}/posts/{$post->public_id}/like")
            ->assertOk()
            ->assertJsonPath('data.like_count', 0)
            ->assertJsonPath('data.liked_by_me', false);

        // 非圈成员不能点赞
        $this->withToken($outsiderToken)->postJson("/api/v1/circles/{$circle->public_id}/posts/{$post->public_id}/like")
            ->assertForbidden()
            ->assertJsonPath('code', 'CIRCLE_MEMBERSHIP_REQUIRED');

        // 圈内评论闭环：成员可直接评论并读取评论列表
        $comment = $this->withToken($memberToken)
            ->withHeaders(['Idempotency-Key' => 'circle-comment-'.$post->public_id])
            ->postJson("/api/v1/circles/{$circle->public_id}/posts/{$post->public_id}/comments", [
                'content' => '这张照片的光影很好看，学习了。',
            ])->assertCreated();
        $commentStatus = $comment->json('data.status');
        $this->withToken($memberToken)->getJson("/api/v1/circles/{$circle->public_id}/posts/{$post->public_id}/comments")
            ->assertOk()
            ->assertJsonPath('data.pagination.total', $commentStatus === 'published' ? 1 : 0);
        $this->withToken($outsiderToken)->postJson("/api/v1/circles/{$circle->public_id}/posts/{$post->public_id}/comments", [
            'content' => '非圈成员尝试评论。',
        ])->assertForbidden()->assertJsonPath('code', 'CIRCLE_MEMBERSHIP_REQUIRED');

        // 我的审核中动态可在圈内看到状态
        $pending = $service->createPost($member, [
            'title' => '待审核的圈内动态',
            'content' => '这是一段等待审核的圈内动态正文，用于验证作者能看到审核状态。',
            'category_code' => 'experience',
            'circle_id' => $circle->id,
        ], 'circle-my-pending');
        $this->withToken($memberToken)->getJson("/api/v1/circles/{$circle->public_id}/my-posts")
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $pending->public_id)
            ->assertJsonPath('data.items.0.status', 'pending_review');
        $this->withToken($ownerToken)->getJson("/api/v1/circles/{$circle->public_id}/my-posts")
            ->assertOk()
            ->assertJsonPath('data.count', 0);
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
        $headers = ['X-Client-Platform' => 'h5-browser', 'X-Device-Id' => 'circle-'.$phone];
        $this->postJson('/api/v1/auth/phone/verification-codes', ['phone' => $phone, 'purpose' => 'login'], $headers)->assertAccepted();
        $login = $this->postJson('/api/v1/auth/phone/login', ['phone' => $phone, 'verification_code' => '246810'], $headers)->assertOk();
        $token = $login->json('data.access_token');
        $user = User::query()->where('public_id', $login->json('data.user.id'))->firstOrFail();
        $this->bindTestCampus($user);
        foreach ($this->withToken($token)->getJson('/api/v1/me/legal-consents/pending?scope=community')->assertOk()->json('data') as $index => $document) {
            $this->withToken($token)->withHeaders(['Idempotency-Key' => "circle-consent-{$phone}-{$index}", 'X-Client-Platform' => 'h5-browser'])
                ->postJson('/api/v1/me/legal-consents', ['legal_document_version_id' => $document['id'], 'action' => 'accept', 'acknowledge_service_restriction' => false])
                ->assertCreated();
        }

        return [$token, $user];
    }
}
