<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Community\Models\CommunityContentSecuritySetting;
use App\Modules\Community\Models\CommunityPost;
use App\Modules\Community\Models\UserFollow;
use App\Modules\Community\Services\CommunityContentService;
use App\Modules\Operations\Models\FeatureFlag;
use App\Modules\Settings\Models\SystemSettingDefinition;
use App\Modules\Settings\Models\SystemSettingVersion;
use App\Modules\Upload\Models\UploadedFile;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CommunityPostApiFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        FeatureFlag::query()->where('code', 'module_follow')->update(['mode' => 'enabled', 'rollout_percentage' => 100]);
        Storage::fake('s3');
    }

    public function test_categories_filtered_pagination_detail_and_published_media_are_real_api_capabilities(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $admin = AdminUser::query()->create(['account' => 'community-api-reviewer', 'display_name' => '社区审核员', 'password' => 'AdminPassword12345!']);
        $file = $this->cleanCommunityImage($user, 'community-guide.png');
        $service = app(CommunityContentService::class);
        $guide = $service->createPost($user, [
            'title' => '这是一篇实用攻略帖子',
            'content' => '这是一段包含清晰步骤与结果的实用攻略正文，用于验证分类和图片展示。',
            'category_code' => 'guide',
            'image_file_ids' => [$file->public_id],
        ], 'community-api-guide-post');
        $experience = $service->createPost($user, [
            'title' => '这是一篇经验分享帖子',
            'content' => '这是一段满足长度要求的经验分享正文，用于验证分类筛选不会混入其他内容。',
            'category_code' => 'experience',
        ], 'community-api-experience-post');
        $service->reviewPost($admin, $guide, ['decision' => 'approve', 'note' => '攻略审核通过。']);
        $service->reviewPost($admin, $experience, ['decision' => 'approve', 'note' => '经验审核通过。']);

        $this->getJson('/api/v1/community/categories')
            ->assertOk()
            ->assertJsonFragment(['code' => 'guide', 'label' => '实用攻略'])
            ->assertJsonPath('data.publishing_rules.post.title.min_length', 5)
            ->assertJsonPath('data.publishing_rules.post.title.max_length', 60)
            ->assertJsonPath('data.publishing_rules.post.content.min_length', 20)
            ->assertJsonPath('data.publishing_rules.post.content.max_length', 5000)
            ->assertJsonPath('data.publishing_rules.comment.min_length', 2)
            ->assertJsonPath('data.publishing_rules.comment.max_length', 500)
            ->assertJsonPath('data.post_reward_points', 10);
        $this->getJson('/api/v1/community/posts?category=guide&page=1&page_size=1')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.id', $guide->public_id)
            ->assertJsonPath('data.items.0.category_label', '实用攻略')
            ->assertJsonPath('data.items.0.attachments.0.file_id', $file->public_id);
        $this->getJson('/api/v1/community/posts?category=unsupported')->assertUnprocessable();
        $this->getJson("/api/v1/community/posts/{$guide->public_id}")
            ->assertOk()
            ->assertJsonPath('data.title', '这是一篇实用攻略帖子');
        $this->get("/api/v1/community/media/{$file->public_id}")
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_published_post_attachments_prefer_the_public_cdn_url(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $admin = AdminUser::query()->create(['account' => 'community-cdn-reviewer', 'display_name' => '社区审核员', 'password' => 'AdminPassword12345!']);
        $file = $this->cleanCommunityImage($user, 'community-cdn.png');
        $file->update(['public_url' => 'https://cdn.example.test/media/community/community-cdn.png']);

        $service = app(CommunityContentService::class);
        $post = $service->createPost($user, [
            'title' => '这是一篇使用 CDN 图片的帖子',
            'content' => '这是一段用于验证帖子图片直接使用公共桶 CDN 地址的正文内容。',
            'category_code' => 'guide',
            'image_file_ids' => [$file->public_id],
        ], 'community-cdn-post');
        $service->reviewPost($admin, $post, ['decision' => 'approve', 'note' => '审核通过。']);

        $this->getJson("/api/v1/community/posts/{$post->public_id}")
            ->assertOk()
            ->assertJsonPath('data.attachments.0.url', 'https://cdn.example.test/media/community/community-cdn.png');
        $this->get("/api/v1/community/media/{$file->public_id}")
            ->assertRedirect('https://cdn.example.test/media/community/community-cdn.png');
    }

    public function test_expired_login_state_does_not_block_guest_reading_published_post(): void
    {
        $author = User::factory()->create(['status' => 'active']);
        $post = CommunityPost::query()->create([
            'user_id' => $author->id,
            'title' => '过期登录态下仍可浏览的帖子',
            'content' => '这是一段用于验证游客浏览不受本地过期登录态影响的帖子正文。',
            'category_code' => 'experience',
            'status' => 'published',
            'current_version_no' => 1,
            'published_version_no' => 1,
            'idempotency_key_hash' => hash('sha256', 'expired-login-guest-read'),
            'published_at' => now(),
        ]);

        $this->withToken('expired-or-invalid-token')
            ->getJson("/api/v1/community/posts/{$post->public_id}")
            ->assertOk()
            ->assertJsonPath('data.title', '过期登录态下仍可浏览的帖子')
            ->assertJsonPath('data.liked_by_me', false);
    }

    public function test_categories_publishing_rules_follow_the_latest_published_settings(): void
    {
        $this->publishSetting('community.post_title_min_length', 3);
        $this->publishSetting('community.post_title_max_length', 80);
        $this->publishSetting('community.post_content_min_length', 10);
        $this->publishSetting('community.post_content_max_length', 6000);
        $this->publishSetting('community.comment_min_length', 1);
        $this->publishSetting('community.comment_max_length', 800);

        $this->getJson('/api/v1/community/categories')
            ->assertOk()
            ->assertJsonPath('data.publishing_rules.post.title.min_length', 3)
            ->assertJsonPath('data.publishing_rules.post.title.max_length', 80)
            ->assertJsonPath('data.publishing_rules.post.content.min_length', 10)
            ->assertJsonPath('data.publishing_rules.post.content.max_length', 6000)
            ->assertJsonPath('data.publishing_rules.comment.min_length', 1)
            ->assertJsonPath('data.publishing_rules.comment.max_length', 800);
    }

    public function test_categories_post_reward_points_follow_the_latest_published_settings(): void
    {
        $this->publishPostRewardPoints(8);

        $this->getJson('/api/v1/community/categories')
            ->assertOk()
            ->assertJsonPath('data.post_reward_points', 8);
    }

    public function test_post_review_grants_the_latest_published_reward_amount(): void
    {
        $this->publishPostRewardPoints(8);
        $user = User::factory()->create(['status' => 'active']);
        $admin = AdminUser::query()->create(['account' => 'community-custom-reward-reviewer', 'display_name' => '积分审核员', 'password' => 'AdminPassword12345!']);
        $service = app(CommunityContentService::class);
        $post = $service->createPost($user, [
            'title' => '验证自定义发帖奖励',
            'content' => '这是一段用于验证最新发帖积分配置会真实入账的社区正文。',
        ], 'community-custom-reward-post');

        $published = $service->reviewPost($admin, $post, ['decision' => 'approve', 'note' => '内容符合社区规范。']);

        $this->assertTrue($published->reward_granted);
        $this->assertSame(8, $user->assetAccount()->firstOrFail()->points_available);
        $this->assertDatabaseCount('point_transactions', 1);
    }

    public function test_zero_post_reward_disables_points_grant(): void
    {
        $this->publishPostRewardPoints(0);
        $user = User::factory()->create(['status' => 'active']);
        $admin = AdminUser::query()->create(['account' => 'community-zero-reward-reviewer', 'display_name' => '积分审核员', 'password' => 'AdminPassword12345!']);
        $service = app(CommunityContentService::class);
        $post = $service->createPost($user, [
            'title' => '验证关闭发帖奖励',
            'content' => '这是一段用于验证发帖奖励配置为零时不产生积分交易的社区正文。',
        ], 'community-zero-reward-post');

        $service->reviewPost($admin, $post, ['decision' => 'approve', 'note' => '内容符合社区规范。']);

        $this->getJson('/api/v1/community/categories')->assertOk()->assertJsonPath('data.post_reward_points', 0);
        $this->assertDatabaseCount('point_transactions', 0);
    }

    public function test_emoji_post_and_comment_complete_the_authenticated_http_flow(): void
    {
        // 本用例验证表情经 HTTP 全链路存储与展示，显式关闭外审避免评论被 fail-closed 转人工审核。
        CommunityContentSecuritySetting::query()->updateOrCreate(['name' => 'default'], ['enabled' => false]);
        [$token] = $this->phoneLoginWithCommunityConsent('13800138120');
        $admin = AdminUser::query()->create(['account' => 'community-http-emoji-reviewer', 'display_name' => '表情接口审核员', 'password' => 'AdminPassword12345!']);
        $title = '校园表情发布 😀';
        $content = '今天完成了校园任务 😀 ❤️ 👍🏽 👨‍👩‍👧‍👦 🇨🇳，来和大家分享这份快乐。';

        $created = $this->withToken($token)->withHeaders(['Idempotency-Key' => 'community-http-emoji-post'])
            ->postJson('/api/v1/community/posts', [
                'title' => $title,
                'content' => $content,
                'category_code' => 'experience',
            ])
            ->assertCreated()
            ->assertJsonPath('data.title', $title)
            ->assertJsonPath('data.content', $content);

        $postId = $created->json('data.id');
        $post = CommunityPost::query()->where('public_id', $postId)->firstOrFail();
        app(CommunityContentService::class)->reviewPost($admin, $post, ['decision' => 'approve', 'note' => '表情接口内容审核通过。']);

        $commentContent = '收到啦 😀 👍🏽';
        $comment = $this->withToken($token)->withHeaders(['Idempotency-Key' => 'community-http-emoji-comment'])
            ->postJson("/api/v1/community/posts/{$postId}/comments", ['content' => $commentContent])
            ->assertCreated()
            ->assertJsonPath('data.content', $commentContent);

        $this->withToken($token)->withHeaders(['Idempotency-Key' => 'community-http-emoji-comment'])
            ->postJson("/api/v1/community/posts/{$postId}/comments", ['content' => $commentContent])
            ->assertCreated()
            ->assertJsonPath('data.id', $comment->json('data.id'));

        $this->getJson("/api/v1/community/posts/{$postId}")
            ->assertOk()
            ->assertJsonPath('data.title', $title)
            ->assertJsonPath('data.content', $content);
        $this->getJson("/api/v1/community/posts/{$postId}/comments")
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.content', $commentContent);
    }

    public function test_owner_projection_edit_retry_delete_and_pending_version_guard_are_enforced(): void
    {
        [$token, $user] = $this->phoneLoginWithCommunityConsent('13800138121');
        [$otherToken] = $this->phoneLoginWithCommunityConsent('13800138122');
        $admin = AdminUser::query()->create(['account' => 'community-owner-reviewer', 'display_name' => '社区审核员', 'password' => 'AdminPassword12345!']);
        $service = app(CommunityContentService::class);
        $post = $service->createPost($user, [
            'title' => '等待审核的本人帖子',
            'content' => '这是一段用于验证我的帖子审核状态和本人操作权限的完整正文内容。',
            'category_code' => 'question',
        ], 'community-owner-post');

        $this->withToken($token)->getJson('/api/v1/community/my-posts')
            ->assertOk()
            ->assertJsonPath('data.items.0.latest_version.review_status', 'pending')
            ->assertJsonPath('data.items.0.can_edit', false)
            ->assertJsonPath('data.items.0.can_delete', true);
        $this->getJson("/api/v1/community/posts/{$post->public_id}")->assertNotFound();

        $post = $service->reviewPost($admin, $post, ['decision' => 'approve', 'note' => '首版审核通过。']);
        $payload = [
            'title' => '修改后等待审核的帖子',
            'content' => '修改后的正文同样满足字数要求，并应立即出现在本人视图的最新版本中。',
            'category_code' => 'showcase',
            'image_file_ids' => [],
        ];
        $this->withToken($otherToken)->putJson("/api/v1/community/posts/{$post->public_id}", $payload)->assertNotFound();
        $edited = $this->withToken($token)->putJson("/api/v1/community/posts/{$post->public_id}", $payload)
            ->assertOk()
            ->assertJsonPath('data.title', '等待审核的本人帖子')
            ->assertJsonPath('data.latest_version.title', '修改后等待审核的帖子')
            ->assertJsonPath('data.latest_version.review_status', 'pending')
            ->assertJsonPath('data.can_edit', false);
        $this->withToken($token)->putJson("/api/v1/community/posts/{$post->public_id}", $payload)
            ->assertUnprocessable();

        $service->reviewPost($admin, $post->fresh(), ['decision' => 'reject', 'reason_code' => 'quality', 'note' => '请补充可验证的结果说明。']);
        $this->withToken($token)->getJson('/api/v1/community/my-posts')
            ->assertOk()
            ->assertJsonPath('data.items.0.latest_version.review_status', 'rejected')
            ->assertJsonPath('data.items.0.latest_version.review_note', '请补充可验证的结果说明。')
            ->assertJsonPath('data.items.0.can_edit', true);
        $this->withToken($token)->deleteJson("/api/v1/community/posts/{$post->public_id}")
            ->assertOk()
            ->assertJsonPath('data.deleted', true);
        $this->getJson("/api/v1/community/posts/{$post->public_id}")->assertNotFound();
        $this->assertTrue((bool) $edited->json('data.latest_version'));
    }

    public function test_location_coordinates_and_visibility_are_saved_and_cleared_through_the_api(): void
    {
        CommunityContentSecuritySetting::query()->updateOrCreate(['name' => 'default'], ['enabled' => false]);
        [$token, $user] = $this->phoneLoginWithCommunityConsent('13800138123');
        $admin = AdminUser::query()->create(['account' => 'community-location-reviewer', 'display_name' => '位置审核员', 'password' => 'AdminPassword12345!']);

        $created = $this->withToken($token)->withHeaders(['Idempotency-Key' => 'community-location-post'])
            ->postJson('/api/v1/community/posts', [
                'title' => '地图选点位置保存测试',
                'content' => '这是一段用于验证地图选点经纬度与可见范围能够真实保存的完整帖子正文。',
                'category_code' => 'experience',
                'location_name' => '图书馆三楼研讨区',
                'location_latitude' => 30.1234567,
                'location_longitude' => 120.7654321,
                'visibility' => 'public',
            ])
            ->assertCreated()
            ->assertJsonPath('data.location_name', '图书馆三楼研讨区')
            ->assertJsonPath('data.visibility', 'public')
            ->assertJsonPath('data.location_latitude', 30.1234567)
            ->assertJsonPath('data.location_longitude', 120.7654321);

        $post = CommunityPost::query()->where('public_id', $created->json('data.id'))->firstOrFail();
        app(CommunityContentService::class)->reviewPost($admin, $post, ['decision' => 'approve', 'note' => '位置字段测试审核通过。']);

        $this->withToken($token)->putJson("/api/v1/community/posts/{$post->public_id}", [
            'title' => '修改位置与可见范围测试',
            'content' => '这是一段用于验证编辑时可以清除位置并切换为关注者可见的完整帖子正文。',
            'category_code' => 'experience',
            'location_name' => null,
            'location_latitude' => null,
            'location_longitude' => null,
            'visibility' => 'followers',
            'image_file_ids' => [],
        ])
            ->assertOk()
            ->assertJsonPath('data.location_name', null)
            ->assertJsonPath('data.location_latitude', null)
            ->assertJsonPath('data.location_longitude', null)
            ->assertJsonPath('data.visibility', 'followers');

        $this->assertDatabaseHas('community_posts', [
            'id' => $post->id,
            'visibility' => 'followers',
            'location_name' => null,
            'location_latitude' => null,
            'location_longitude' => null,
        ]);
        $this->withToken($token)->withHeaders(['Idempotency-Key' => 'community-invalid-visibility'])
            ->postJson('/api/v1/community/posts', [
                'title' => '无效可见范围测试',
                'content' => '这是一段用于验证非法可见范围会被接口拒绝的完整帖子正文内容。',
                'visibility' => 'private',
            ])->assertUnprocessable();
        $this->withToken($token)->withHeaders(['Idempotency-Key' => 'community-invalid-coordinates'])
            ->postJson('/api/v1/community/posts', [
                'title' => '缺失经度参数测试',
                'content' => '这是一段用于验证经纬度必须成对提交的完整帖子正文内容。',
                'location_latitude' => 30.1,
            ])->assertUnprocessable();
    }

    public function test_followers_only_post_is_enforced_across_feed_detail_comments_engagement_and_media(): void
    {
        CommunityContentSecuritySetting::query()->updateOrCreate(['name' => 'default'], ['enabled' => false]);
        [$authorToken, $author] = $this->phoneLoginWithCommunityConsent('13800138124');
        [$followerToken, $follower] = $this->phoneLoginWithCommunityConsent('13800138125');
        [$otherToken] = $this->phoneLoginWithCommunityConsent('13800138126');
        $admin = AdminUser::query()->create(['account' => 'community-followers-reviewer', 'display_name' => '关注可见审核员', 'password' => 'AdminPassword12345!']);
        $file = $this->cleanCommunityImage($author, 'community-followers.png');
        $service = app(CommunityContentService::class);
        $post = $service->createPost($author, [
            'title' => '仅关注者可见的帖子',
            'content' => '这是一段用于验证关注者可见范围覆盖列表详情评论互动与图片的完整正文。',
            'category_code' => 'experience',
            'visibility' => 'followers',
            'image_file_ids' => [$file->public_id],
        ], 'community-followers-only-post');
        $post->forceFill(['campus_id' => $author->campus_id])->save();
        $service->reviewPost($admin, $post, ['decision' => 'approve', 'note' => '关注可见测试审核通过。']);
        UserFollow::query()->create(['follower_id' => $follower->id, 'following_id' => $author->id]);

        $this->getJson('/api/v1/community/posts')->assertOk()->assertJsonPath('data.pagination.total', 0);
        $this->getJson("/api/v1/community/posts/{$post->public_id}")->assertNotFound();
        $this->getJson("/api/v1/community/posts/{$post->public_id}/comments")->assertNotFound();
        $this->get("/api/v1/community/media/{$file->public_id}")->assertNotFound();
        $this->withToken($otherToken)->getJson('/api/v1/community/posts')->assertOk()->assertJsonPath('data.pagination.total', 0);
        $this->withToken($otherToken)->getJson("/api/v1/community/posts/{$post->public_id}")->assertNotFound();
        $this->withToken($otherToken)->getJson("/api/v1/community/posts/{$post->public_id}/comments")->assertNotFound();
        $this->withToken($otherToken)->postJson("/api/v1/community/posts/{$post->public_id}/like")->assertNotFound();
        $this->withToken($otherToken)->postJson("/api/v1/community/posts/{$post->public_id}/favorite")->assertNotFound();
        $this->withToken($otherToken)->withHeaders(['Idempotency-Key' => 'community-followers-other-comment'])
            ->postJson("/api/v1/community/posts/{$post->public_id}/comments", ['content' => '不应允许评论'])->assertNotFound();

        $this->withToken($authorToken)->getJson("/api/v1/community/posts/{$post->public_id}")->assertOk();
        $this->withToken($followerToken)->getJson('/api/v1/community/posts')
            ->assertOk()->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.items.0.id', $post->public_id);
        $detail = $this->withToken($followerToken)->getJson("/api/v1/community/posts/{$post->public_id}")
            ->assertOk()->assertJsonPath('data.visibility', 'followers');
        $signedMediaUrl = $detail->json('data.attachments.0.url');
        $this->assertIsString($signedMediaUrl);
        $this->assertStringContainsString('signature=', $signedMediaUrl);
        $this->get($signedMediaUrl)->assertOk();
        $this->withToken($followerToken)->getJson("/api/v1/community/posts/{$post->public_id}/comments")->assertOk();
        $this->withToken($followerToken)->postJson("/api/v1/community/posts/{$post->public_id}/like")
            ->assertOk()->assertJsonPath('data.liked_by_me', true);
        $this->withToken($followerToken)->postJson("/api/v1/community/posts/{$post->public_id}/favorite")
            ->assertOk()->assertJsonPath('data.favorited_by_me', true);
        $this->withToken($followerToken)->withHeaders(['Idempotency-Key' => 'community-followers-comment'])
            ->postJson("/api/v1/community/posts/{$post->public_id}/comments", ['content' => '关注者可以评论'])
            ->assertCreated();

        UserFollow::query()->where('follower_id', $follower->id)->where('following_id', $author->id)->delete();
        $this->withToken($followerToken)->getJson("/api/v1/community/posts/{$post->public_id}")->assertNotFound();
    }

    public function test_disabled_follow_module_blocks_social_writes_following_feed_and_historical_follower_content(): void
    {
        CommunityContentSecuritySetting::query()->updateOrCreate(['name' => 'default'], ['enabled' => false]);
        [$authorToken, $author] = $this->phoneLoginWithCommunityConsent('13800138129');
        [$followerToken, $follower] = $this->phoneLoginWithCommunityConsent('13800138130');
        $admin = AdminUser::query()->create(['account' => 'community-follow-gate-reviewer', 'display_name' => '关注开关审核员', 'password' => 'AdminPassword12345!']);
        $service = app(CommunityContentService::class);
        $publicPost = $service->createPost($author, [
            'title' => '关注关闭后仍公开',
            'content' => '这是一段用于验证关注开关不会影响公开帖子正常阅读的完整正文。',
            'visibility' => 'public',
        ], 'community-follow-gate-public');
        $followersPost = $service->createPost($author, [
            'title' => '关注关闭后不再开放',
            'content' => '这是一段用于验证历史关注关系不能绕过功能开关的完整正文。',
            'visibility' => 'followers',
        ], 'community-follow-gate-followers');
        foreach ([$publicPost, $followersPost] as $post) {
            $post->forceFill(['campus_id' => $author->campus_id])->save();
            $service->reviewPost($admin, $post, ['decision' => 'approve', 'note' => '关注开关测试审核通过。']);
        }
        UserFollow::query()->create(['follower_id' => $follower->id, 'following_id' => $author->id]);
        FeatureFlag::query()->where('code', 'module_follow')->update([
            'mode' => 'disabled',
            'rollout_percentage' => 0,
            'platform_modes' => ['wechat-mini' => 'inherit', 'h5' => 'inherit'],
        ]);
        $headers = ['X-Client-Platform' => 'wechat-mini', 'X-Device-Id' => 'community-follow-gate'];

        $this->withToken($followerToken)->withHeaders($headers)->getJson('/api/v1/community/social/stats')
            ->assertForbidden()->assertJsonPath('code', 'MODULE_DISABLED')->assertJsonPath('details.module', 'module_follow');
        $this->withToken($followerToken)->postJson("/api/v1/community/users/{$author->public_id}/follow")
            ->assertForbidden()->assertJsonPath('code', 'MODULE_DISABLED');
        $this->withToken($followerToken)->getJson('/api/v1/community/posts?feed=following')
            ->assertForbidden()->assertJsonPath('code', 'MODULE_DISABLED');
        $this->withToken($followerToken)->withHeaders(['Idempotency-Key' => 'community-follow-gate-create'])
            ->postJson('/api/v1/community/posts', [
                'title' => '关闭后不能发关注帖',
                'content' => '这是一段用于验证关闭关注后不能新增关注者可见帖子的完整正文。',
                'visibility' => 'followers',
            ])->assertForbidden()->assertJsonPath('code', 'MODULE_DISABLED');

        $this->withToken($followerToken)->getJson("/api/v1/community/posts/{$followersPost->public_id}")->assertNotFound();
        $this->withToken($followerToken)->getJson("/api/v1/community/posts/{$followersPost->public_id}/comments")->assertNotFound();
        $this->withToken($followerToken)->postJson("/api/v1/community/posts/{$followersPost->public_id}/like")->assertNotFound();
        $this->withToken($followerToken)->getJson('/api/v1/community/posts')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.id', $publicPost->public_id)
            ->assertJsonPath('data.items.0.author.is_followed', false);
        $this->withToken($followerToken)->getJson("/api/v1/community/posts/{$publicPost->public_id}")
            ->assertOk()->assertJsonPath('data.author.is_followed', false);
        $this->withToken($authorToken)->getJson("/api/v1/community/posts/{$followersPost->public_id}")->assertOk();
        $this->withToken($authorToken)->putJson("/api/v1/community/posts/{$followersPost->public_id}", [
            'title' => '关闭后仍不能保持关注可见',
            'content' => '这是一段用于验证编辑历史关注帖时不能绕过功能开关的完整正文。',
        ])->assertForbidden()->assertJsonPath('code', 'MODULE_DISABLED');
        $this->withToken($authorToken)->putJson("/api/v1/community/posts/{$followersPost->public_id}", [
            'title' => '关闭后可以改为公开',
            'content' => '这是一段用于验证作者可以主动把历史关注帖改为公开可见的完整正文。',
            'visibility' => 'public',
        ])->assertOk()->assertJsonPath('data.visibility', 'public');
    }

    public function test_anonymous_post_hides_author_from_readers_but_not_from_the_author(): void
    {
        CommunityContentSecuritySetting::query()->updateOrCreate(['name' => 'default'], ['enabled' => false]);
        [$authorToken, $author] = $this->phoneLoginWithCommunityConsent('13800138127');
        [$otherToken] = $this->phoneLoginWithCommunityConsent('13800138128');
        $author->forceFill(['nickname' => '匿名背后的真实作者'])->save();
        $admin = AdminUser::query()->create(['account' => 'community-anonymous-reviewer', 'display_name' => '匿名审核员', 'password' => 'AdminPassword12345!']);
        $service = app(CommunityContentService::class);
        $post = $service->createPost($author, [
            'title' => '匿名发布作者脱敏测试',
            'content' => '这是一段用于验证匿名帖子对普通读者隐藏作者身份且本人仍可查看的完整正文。',
            'category_code' => 'experience',
            'visibility' => 'anonymous',
        ], 'community-anonymous-post');
        $post->forceFill(['campus_id' => $author->campus_id])->save();
        $service->reviewPost($admin, $post, ['decision' => 'approve', 'note' => '匿名测试审核通过。']);

        foreach ([null, $otherToken] as $viewerToken) {
            $request = $viewerToken === null ? $this : $this->withToken($viewerToken);
            $request->getJson("/api/v1/community/posts/{$post->public_id}")
                ->assertOk()
                ->assertJsonPath('data.visibility', 'anonymous')
                ->assertJsonPath('data.author.id', null)
                ->assertJsonPath('data.author.nickname', '匿名用户')
                ->assertJsonPath('data.author.avatar_url', null)
                ->assertJsonPath('data.author.campus_name', null)
                ->assertJsonPath('data.author.verified', false)
                ->assertJsonPath('data.author.is_followed', false)
                ->assertJsonPath('data.author.is_self', false);
        }

        $this->withToken($authorToken)->getJson("/api/v1/community/posts/{$post->public_id}")
            ->assertOk()
            ->assertJsonPath('data.author.id', $author->public_id)
            ->assertJsonPath('data.author.nickname', '匿名背后的真实作者')
            ->assertJsonPath('data.author.is_self', true);
        $this->withToken($authorToken)->getJson('/api/v1/community/my-posts')
            ->assertOk()
            ->assertJsonPath('data.items.0.author.id', $author->public_id)
            ->assertJsonPath('data.items.0.visibility', 'anonymous');
    }

    public function test_external_video_url_is_versioned_validated_and_returned_after_review(): void
    {
        CommunityContentSecuritySetting::query()->updateOrCreate(['name' => 'default'], ['enabled' => false]);
        [$token, $user] = $this->phoneLoginWithCommunityConsent('13800138140');
        $admin = AdminUser::query()->create(['account' => 'community-external-video-reviewer', 'display_name' => '视频审核员', 'password' => 'AdminPassword12345!']);
        $url = 'https://media.example.test/campus/showcase.mp4';
        $created = $this->withToken($token)->withHeaders(['Idempotency-Key' => 'community-external-video-post'])
            ->postJson('/api/v1/community/posts', [
                'title' => '校园活动视频案例',
                'content' => '这是一段用于验证社区外部视频直链保存与版本回显的完整正文内容。',
                'category_code' => 'showcase',
                'external_video_url' => $url,
            ])
            ->assertCreated()
            ->assertJsonPath('data.latest_version.external_video_url', $url);
        $post = CommunityPost::query()->where('public_id', $created->json('data.id'))->firstOrFail();
        $this->assertSame($user->id, $post->user_id);
        app(CommunityContentService::class)->reviewPost($admin, $post, ['decision' => 'approve', 'note' => '视频链接审核通过。']);

        $this->getJson("/api/v1/community/posts/{$post->public_id}")
            ->assertOk()
            ->assertJsonPath('data.external_video_url', $url);
        $this->withToken($token)->getJson('/api/v1/community/my-posts')
            ->assertOk()
            ->assertJsonPath('data.items.0.latest_version.external_video_url', $url);

        $updatedUrl = 'https://media.example.test/campus/showcase-v2.webm';
        $this->withToken($token)->putJson("/api/v1/community/posts/{$post->public_id}", [
            'title' => '校园活动视频案例更新',
            'content' => '修改后的正文继续满足长度要求，并验证外部视频直链随新版本一起保存。',
            'category_code' => 'showcase',
            'external_video_url' => $updatedUrl,
            'image_file_ids' => [],
        ])->assertOk()->assertJsonPath('data.latest_version.external_video_url', $updatedUrl);

        $this->withToken($token)->postJson('/api/v1/community/posts', [
            'title' => '非法视频链接测试',
            'content' => '这是一段用于验证非法视频地址不会被社区帖子接口接受的完整正文内容。',
            'external_video_url' => 'javascript:alert(1)',
        ])->assertUnprocessable();
        $this->withToken($token)->postJson('/api/v1/community/posts', [
            'title' => '重复视频来源测试',
            'content' => '这是一段用于验证上传视频与外部视频直链不能同时提交的完整正文内容。',
            'external_video_url' => $url,
            'video_file_id' => str_repeat('a', 26),
        ])->assertUnprocessable();
    }

    public function test_published_uploaded_video_supports_single_range_responses(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $admin = AdminUser::query()->create(['account' => 'community-range-reviewer', 'display_name' => '视频审核员', 'password' => 'AdminPassword12345!']);
        $file = $this->cleanCommunityVideo($user, 'community-range.mp4');
        $post = app(CommunityContentService::class)->createPost($user, [
            'title' => '私有视频分段播放',
            'content' => '这是一段用于验证社区私有视频分段响应和访问权限的完整正文内容。',
            'category_code' => 'showcase',
            'video_file_id' => $file->public_id,
        ], 'community-range-video-post');
        app(CommunityContentService::class)->reviewPost($admin, $post, ['decision' => 'approve', 'note' => '视频审核通过。']);

        $response = $this->get("/api/v1/community/media/{$file->public_id}", ['Range' => 'bytes=2-5']);
        $response->assertStatus(206)
            ->assertHeader('Content-Type', 'video/mp4')
            ->assertHeader('Content-Range', 'bytes 2-5/16')
            ->assertHeader('Content-Length', '4')
            ->assertHeader('Accept-Ranges', 'bytes');
        $this->assertSame('2345', $response->streamedContent());

        $this->get("/api/v1/community/media/{$file->public_id}", ['Range' => 'bytes=99-120'])
            ->assertStatus(416)
            ->assertHeader('Content-Range', 'bytes */16');
    }

    private function cleanCommunityVideo(User $user, string $name): UploadedFile
    {
        $path = 'quarantine/community/'.$name;
        $bytes = '0123456789abcdef';
        Storage::disk('s3')->put($path, $bytes);

        return UploadedFile::query()->create([
            'owner_user_id' => $user->id,
            'purpose' => 'community',
            'original_name' => $name,
            'extension' => 'mp4',
            'declared_mime' => 'video/mp4',
            'detected_mime' => 'video/mp4',
            'declared_size' => strlen($bytes),
            'actual_size' => strlen($bytes),
            'sha256' => hash('sha256', $bytes),
            'disk' => 's3',
            'quarantine_path' => $path,
            'status' => 'clean',
            'idempotency_key_hash' => hash('sha256', 'community-file-'.$name),
            'ticket_expires_at' => now()->addHour(),
            'uploaded_at' => now(),
            'scanned_at' => now(),
        ]);
    }

    private function cleanCommunityImage(User $user, string $name): UploadedFile
    {
        $path = 'quarantine/community/'.$name;
        $bytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        Storage::disk('s3')->put($path, $bytes);

        return UploadedFile::query()->create([
            'owner_user_id' => $user->id,
            'purpose' => 'community',
            'original_name' => $name,
            'extension' => 'png',
            'declared_mime' => 'image/png',
            'detected_mime' => 'image/png',
            'declared_size' => strlen($bytes),
            'actual_size' => strlen($bytes),
            'sha256' => hash('sha256', $bytes),
            'disk' => 's3',
            'quarantine_path' => $path,
            'status' => 'clean',
            'idempotency_key_hash' => hash('sha256', 'community-file-'.$name),
            'ticket_expires_at' => now()->addHour(),
            'uploaded_at' => now(),
            'scanned_at' => now(),
        ]);
    }

    private function publishPostRewardPoints(int $points): void
    {
        $definition = SystemSettingDefinition::query()->where('setting_key', 'points.source_reward_amounts')->firstOrFail();
        SystemSettingVersion::query()->create([
            'setting_definition_id' => $definition->id,
            'version' => 1,
            'value' => ['sign_in' => 5, 'post' => $points, 'comment' => 2, 'profile' => 100, 'referral' => 500],
            'source' => 'publish',
            'reason' => '验证发帖奖励读取并执行最新配置。',
            'published_at' => now(),
        ]);
        Cache::forget('system-setting:active:points.source_reward_amounts');
        Cache::forget('system-setting:last-good:points.source_reward_amounts');
    }

    private function publishSetting(string $key, int $value): void
    {
        $definition = SystemSettingDefinition::query()->where('setting_key', $key)->firstOrFail();
        SystemSettingVersion::query()->create([
            'setting_definition_id' => $definition->id,
            'version' => 1,
            'value' => $value,
            'source' => 'publish',
            'reason' => '验证社区发布规则公开接口。',
            'published_at' => now(),
        ]);
        Cache::forget('system-setting:active:'.$key);
        Cache::forget('system-setting:last-good:'.$key);
    }

    /** @return array{0:string,1:User} */
    private function phoneLoginWithCommunityConsent(string $phone): array
    {
        $headers = ['X-Client-Platform' => 'h5-browser', 'X-Device-Id' => 'community-'.$phone];
        $this->postJson('/api/v1/auth/phone/verification-codes', ['phone' => $phone, 'purpose' => 'login'], $headers)->assertAccepted();
        $login = $this->postJson('/api/v1/auth/phone/login', ['phone' => $phone, 'verification_code' => '246810'], $headers)->assertOk();
        $token = $login->json('data.access_token');
        $user = User::query()->where('public_id', $login->json('data.user.id'))->firstOrFail();
        $this->bindTestCampus($user);
        foreach ($this->withToken($token)->getJson('/api/v1/me/legal-consents/pending?scope=community')->assertOk()->json('data') as $index => $document) {
            $this->withToken($token)->withHeaders(['Idempotency-Key' => "community-consent-{$phone}-{$index}", 'X-Client-Platform' => 'h5-browser'])
                ->postJson('/api/v1/me/legal-consents', ['legal_document_version_id' => $document['id'], 'action' => 'accept', 'acknowledge_service_restriction' => false])
                ->assertCreated();
        }

        return [$token, $user];
    }
}
