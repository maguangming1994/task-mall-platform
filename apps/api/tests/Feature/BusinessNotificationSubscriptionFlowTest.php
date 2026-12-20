<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Auth\Models\UserIdentity;
use App\Modules\Community\Models\CommunityPost;
use App\Modules\Community\Models\CommunityPostVersion;
use App\Modules\Notification\Models\Notification;
use App\Modules\Notification\Models\NotificationBusinessEvent;
use App\Modules\Notification\Models\WechatSubscriptionGrant;
use App\Modules\Notification\Services\NotificationBusinessEventService;
use App\Modules\Notification\Services\NotificationSceneConfigService;
use App\Modules\Notification\Services\NotificationSceneRegistry;
use App\Modules\Notification\Services\NotificationService;
use App\Modules\Notification\Services\WechatSubscriptionGrantService;
use App\Modules\Operations\Models\FeatureFlag;
use App\Modules\Task\Models\Task;
use App\Modules\Task\Models\TaskClaim;
use App\Modules\Task\Models\TaskVersion;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class BusinessNotificationSubscriptionFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        FeatureFlag::query()->where('code', 'external_notifications')->update(['mode' => 'enabled', 'rollout_percentage' => 100]);
    }

    public function test_business_scene_uses_published_template_is_idempotent_and_rolls_back_with_business_transaction(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $admin = AdminUser::query()->create(['account' => 'notification-template-owner', 'display_name' => '通知管理员', 'password' => 'AdminPassword12345!']);
        $task = Task::query()->create([
            'created_by_admin_id' => $admin->id,
            'status' => 'published',
            'current_version_no' => 1,
            'published_version_no' => 1,
            'idempotency_key_hash' => hash('sha256', 'notification-scene-task'),
            'published_at' => now(),
        ]);
        $version = TaskVersion::query()->create([
            'task_id' => $task->id,
            'version_no' => 1,
            'status' => 'published',
            'change_type' => 'initial',
            'changed_fields' => [],
            'content' => [],
            'created_by_admin_id' => $admin->id,
            'published_at' => now(),
        ]);
        $claim = TaskClaim::withoutEvents(fn () => TaskClaim::query()->create([
            'public_id' => (string) Str::ulid(),
            'task_id' => $task->id,
            'task_version_id' => $version->id,
            'user_id' => $user->id,
            'enrollment_source' => 'manual',
            'cycle_key' => 'notification-scene-cycle',
            'task_snapshot' => [],
            'status' => 'claimed',
            'slot_status' => 'reserved',
            'completion_deadline_at' => now()->addDay(),
            'claim_idempotency_key_hash' => hash('sha256', 'notification-scene-claim'),
        ]));
        $notifications = app(NotificationService::class);
        $notifications->saveTemplate($admin, [
            'scene_code' => 'task_claimed',
            'channel' => 'in_app',
            'subject' => '已领取：{{task_title}}',
            'body' => '请在 {{deadline}} 前处理，领取编号 {{task_claim_id}}。',
            'allowed_variables' => ['task_title', 'deadline', 'task_claim_id'],
            'provider_template_id' => null,
            'publish' => true,
        ]);
        $events = app(NotificationBusinessEventService::class);
        $variables = ['task_title' => '校园拍摄', 'deadline' => '2026-08-30 18:00', 'task_claim_id' => $claim->public_id];

        $first = $events->record($user, 'task_claimed', $variables, 'task-claim:'.$claim->public_id, ['task_claim_id' => $claim->public_id]);
        $same = $events->record($user, 'task_claimed', $variables, 'task-claim:'.$claim->public_id, ['task_claim_id' => $claim->public_id]);
        $this->assertSame($first->public_id, $same->public_id);
        $this->assertDatabaseCount('notification_business_events', 1);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $user->id,
            'scene_code' => 'task_claimed',
            'title' => '已领取：校园拍摄',
            'body' => '请在 2026-08-30 18:00 前处理，领取编号 '.$claim->public_id.'。',
        ]);

        try {
            DB::transaction(function () use ($events, $user, $variables): void {
                $events->record($user, 'task_claimed', $variables, 'task-claim:ROLLBACK', ['task_claim_id' => 'ROLLBACK']);
                throw new RuntimeException('rollback');
            });
        } catch (RuntimeException) {
            // Expected rollback verifies that the outbox event shares the business transaction.
        }
        $this->assertDatabaseCount('notification_business_events', 1);
        $this->assertDatabaseCount('notifications', 1);
        $claim->updateQuietly(['status' => 'reviewing']);
        $events->record($user, 'task_review_started', $variables, 'review:valid', ['task_claim_id' => $claim->public_id]);
        $this->assertDatabaseHas('notifications', ['user_id' => $user->id, 'scene_code' => 'task_review_started']);
        $claim->updateQuietly(['status' => 'approved']);
        $events->record($user, 'task_review_started', $variables, 'review:stale', ['task_claim_id' => $claim->public_id]);
        $this->assertDatabaseCount('notifications', 2);
    }

    public function test_business_retries_preserve_recipient_and_navigation_ids(): void
    {
        $events = app(NotificationBusinessEventService::class);
        $users = User::factory()->count(2)->create(['status' => 'active']);
        $scenes = ['task_submission_received', 'task_revision_required', 'task_completed',
            'task_reward_delivered', 'task_reward_failed', 'order_refunded', 'order_partially_refunded'];
        foreach ($scenes as $index => $scene) {
            $user = $users[$index % 2];
            $data = str_starts_with($scene, 'order_')
                ? ['order_id' => (string) Str::ulid(), 'refund_id' => (string) Str::ulid()]
                : ['task_claim_id' => (string) Str::ulid()];
            $variables = ['task_title' => '校园任务', 'order_no' => 'ORD-1',
                'reward_summary' => '10积分', 'refund_summary' => '5元', 'review_note' => '请补交'];
            $first = $events->record($user, $scene, $variables, 'retry:'.$scene, $data);
            $retry = $events->record($user, $scene, $variables, 'retry:'.$scene, $data);
            $this->assertSame($first->id, $retry->id);
            $this->assertSame('processed', $first->fresh()->status, $scene);
            $this->assertFalse($events->process($first->id));
            $row = Notification::where('scene_code', $scene)->sole();
            $this->assertSame($user->id, $row->user_id);
            foreach ($data as $key => $id) {
                $this->assertSame($id, $row->data[$key]);
            }
        }
        $this->assertDatabaseCount('notifications', count($scenes));
    }

    public function test_post_version_statuses_are_observed_after_commit_without_duplicate_hard_coded_notifications(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $post = CommunityPost::query()->create([
            'user_id' => $user->id,
            'title' => '校园互助帖',
            'content' => '正文',
            'category_code' => 'help',
            'status' => 'pending_review',
            'idempotency_key_hash' => hash('sha256', 'post-observer'),
        ]);
        $version = CommunityPostVersion::query()->create([
            'community_post_id' => $post->id,
            'version_no' => 1,
            'title' => $post->title,
            'content' => $post->content,
            'category_code' => 'help',
            'review_status' => 'pending',
            'rule_snapshot' => [],
        ]);
        $this->assertDatabaseHas('notifications', ['user_id' => $user->id, 'scene_code' => 'post_review_pending']);

        $version->update(['review_status' => 'rejected', 'review_note' => '请补充活动时间。', 'reviewed_at' => now()]);
        $this->assertDatabaseHas('notifications', ['user_id' => $user->id, 'scene_code' => 'post_review_rejected']);
        $this->assertDatabaseCount('notifications', 2);
    }

    public function test_auto_approved_post_version_uses_publish_scene_without_consuming_review_subscription(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $post = CommunityPost::query()->create([
            'user_id' => $user->id,
            'title' => '自动发布帖子',
            'content' => '满足自动发布规则的内容。',
            'category_code' => 'help',
            'status' => 'published',
            'idempotency_key_hash' => hash('sha256', 'post-auto-published'),
        ]);
        CommunityPostVersion::query()->create([
            'community_post_id' => $post->id,
            'version_no' => 1,
            'title' => $post->title,
            'content' => $post->content,
            'category_code' => 'help',
            'review_status' => 'approved',
            'rule_snapshot' => ['auto_publish' => true],
        ]);

        $this->assertDatabaseHas('notifications', ['user_id' => $user->id, 'scene_code' => 'post_published']);
        $this->assertDatabaseMissing('notifications', ['user_id' => $user->id, 'scene_code' => 'post_review_approved']);
        // 发布成功属于「自己操作自己」，只发站内信，不创建微信渠道投递，也不消耗订阅授权。
        $this->assertDatabaseMissing('notification_deliveries', ['channel' => 'wechat_mini']);
        $this->assertDatabaseHas('notification_deliveries', ['channel' => 'in_app', 'status' => 'sent']);
        $this->assertDatabaseCount('wechat_subscription_grants', 0);
    }

    public function test_community_interaction_scenes_are_configurable_for_wechat_channels(): void
    {
        $registry = app(NotificationSceneRegistry::class);

        foreach (['community_post_commented', 'community_comment_replied'] as $sceneCode) {
            $this->assertTrue($registry->has($sceneCode));
            $scene = $registry->get($sceneCode);
            $this->assertSame('community', $scene['domain']);
            $this->assertContains('wechat_mini', $scene['default_channels']);
            $this->assertContains('wechat_oa', $scene['default_channels']);
            $this->assertContains('comment_author', $scene['allowed_variables']);
            $this->assertContains('comment_excerpt', $scene['allowed_variables']);
            $this->assertSame('pages/community-detail/index?id={{post_id}}', $scene['deep_link']);
        }
    }

    public function test_post_publish_scene_is_in_app_only_while_review_approved_supports_wechat_channels(): void
    {
        $registry = app(NotificationSceneRegistry::class);

        $this->assertSame(['in_app'], $registry->get('post_published')['default_channels']);

        $reviewApproved = $registry->get('post_review_approved');
        $this->assertContains('wechat_mini', $reviewApproved['default_channels']);
        $this->assertContains('wechat_oa', $reviewApproved['default_channels']);
    }

    public function test_comment_publish_scene_is_in_app_only_while_review_approved_supports_wechat_channels(): void
    {
        $registry = app(NotificationSceneRegistry::class);

        $this->assertSame(['in_app'], $registry->get('comment_published')['default_channels']);

        $reviewApproved = $registry->get('comment_review_approved');
        $this->assertSame('community', $reviewApproved['domain']);
        $this->assertContains('wechat_mini', $reviewApproved['default_channels']);
        $this->assertContains('wechat_oa', $reviewApproved['default_channels']);
        $this->assertContains('comment_excerpt', $reviewApproved['allowed_variables']);
        $this->assertSame('pages/community-detail/index?id={{post_id}}', $reviewApproved['deep_link']);
    }

    public function test_post_review_approved_oa_template_is_listed_and_delivered(): void
    {
        config()->set('wechat_auth.driver', 'wechat');
        config()->set('wechat_auth.official_account.app_id', 'wxoa1234567890abcd');
        config()->set('wechat_auth.official_account.app_secret', 'test-oa-secret');
        config()->set('app.url', 'https://rwsc.example.cn');
        Cache::clear();
        Http::fake([
            'api.weixin.qq.com/cgi-bin/token*' => Http::response(['access_token' => 'oa-access-token', 'expires_in' => 7200]),
            'api.weixin.qq.com/cgi-bin/message/subscribe/bizsend*' => Http::response(['errcode' => 0, 'errmsg' => 'ok', 'msgid' => 'oa-message-002']),
        ]);
        $user = User::factory()->create(['status' => 'active']);
        UserIdentity::query()->create([
            'user_id' => $user->id,
            'provider' => 'wechat_oa',
            'provider_user_id' => hash('sha256', 'oa-openid-002'),
            'provider_user_value' => 'oa-openid-002',
            'metadata' => ['app_id_hash' => hash('sha256', 'wxoa1234567890abcd')],
        ]);
        $admin = AdminUser::query()->create(['account' => 'oa-post-template-owner', 'display_name' => '公众号帖子模板管理员', 'password' => 'AdminPassword12345!']);
        $notifications = app(NotificationService::class);
        $notifications->preference($user)->update(['wechat_enabled' => true, 'quiet_hours_start' => '00:00', 'quiet_hours_end' => '00:00']);
        $notifications->saveTemplate($admin, [
            'scene_code' => 'post_review_approved',
            'channel' => 'wechat_oa',
            'subject' => '帖子审核通过',
            'body' => '{"thing1":"{{post_title}}","phrase2":"{{status_text}}"}',
            'allowed_variables' => ['post_title', 'status_text'],
            'provider_template_id' => 'OA_POST_REVIEW_APPROVED',
            'publish' => true,
        ]);

        // 公众号 H5 订阅页读取的模板列表必须包含刚发布的模板。
        $templates = app(NotificationSceneConfigService::class)->wechatOfficialAccountTemplates();
        $this->assertTrue(collect($templates)->contains(fn (array $template): bool => $template['template_id'] === 'OA_POST_REVIEW_APPROVED'
            && in_array('post_review_approved', $template['scenes'], true)));

        $post = CommunityPost::query()->create([
            'user_id' => $user->id,
            'title' => '需要审核的帖子',
            'content' => '等待管理员审核。',
            'category_code' => 'help',
            'status' => 'pending_review',
            'idempotency_key_hash' => hash('sha256', 'post-oa-review-approved'),
        ]);
        $version = CommunityPostVersion::query()->create([
            'community_post_id' => $post->id,
            'version_no' => 1,
            'title' => $post->title,
            'content' => $post->content,
            'category_code' => 'help',
            'review_status' => 'pending',
            'rule_snapshot' => [],
        ]);
        $version->update(['review_status' => 'approved', 'reviewed_at' => now()]);

        $this->assertDatabaseHas('notifications', ['user_id' => $user->id, 'scene_code' => 'post_review_approved']);
        $this->assertDatabaseHas('notification_deliveries', ['channel' => 'wechat_oa', 'status' => 'pending']);
        $this->assertSame(1, $notifications->deliverPending());
        $this->assertDatabaseHas('notification_deliveries', [
            'channel' => 'wechat_oa',
            'status' => 'sent',
            'provider_message_id' => 'oa-message-002',
        ]);

        $sent = Http::recorded(fn (Request $request): bool => str_starts_with($request->url(), 'https://api.weixin.qq.com/cgi-bin/message/subscribe/bizsend'))->first();
        $this->assertNotNull($sent);
        /** @var Request $messageRequest */
        $messageRequest = $sent[0];
        $this->assertSame('oa-openid-002', $messageRequest['touser']);
        $this->assertSame('OA_POST_REVIEW_APPROVED', $messageRequest['template_id']);
        $this->assertStringContainsString('/pages/community-detail/index?id=', $messageRequest['url']);
    }

    public function test_wechat_subscription_grant_is_reserved_once_and_delivery_calls_official_api_with_frozen_template_payload(): void
    {
        config()->set('wechat_auth.driver', 'wechat');
        config()->set('wechat_auth.mini.app_id', 'wx1234567890abcdef');
        config()->set('wechat_auth.mini.app_secret', 'test-mini-secret');
        Cache::clear();
        Http::fake([
            'api.weixin.qq.com/cgi-bin/token*' => Http::response(['access_token' => 'mini-access-token', 'expires_in' => 7200]),
            'api.weixin.qq.com/cgi-bin/message/subscribe/send*' => Http::response(['errcode' => 0, 'errmsg' => 'ok', 'msgid' => 'wechat-message-001']),
        ]);
        $user = User::factory()->create(['status' => 'active']);
        $appIdHash = hash('sha256', 'wx1234567890abcdef');
        $identity = UserIdentity::query()->create([
            'user_id' => $user->id,
            'provider' => 'wechat_mini',
            'provider_user_id' => hash('sha256', 'mini-openid-001'),
            'provider_user_value' => 'mini-openid-001',
            'metadata' => ['app_id_hash' => $appIdHash],
        ]);
        WechatSubscriptionGrant::query()->create([
            'user_id' => $user->id,
            'user_identity_id' => $identity->id,
            'provider_app_id_hash' => $appIdHash,
            'provider_template_id' => 'TASK_STATUS_TEMPLATE',
            'status' => 'accepted',
            'available_count' => 1,
            'last_requested_at' => now(),
            'last_accepted_at' => now(),
        ]);
        UserIdentity::query()->create([
            'user_id' => $user->id,
            'provider' => 'wechat_mini',
            'provider_user_id' => hash('sha256', 'mini-openid-002'),
            'provider_user_value' => 'mini-openid-002',
            'metadata' => ['app_id_hash' => $appIdHash],
        ]);
        $admin = AdminUser::query()->create(['account' => 'wechat-template-owner', 'display_name' => '微信模板管理员', 'password' => 'AdminPassword12345!']);
        $notifications = app(NotificationService::class);
        $notifications->preference($user)->update(['wechat_enabled' => true, 'quiet_hours_start' => '00:00', 'quiet_hours_end' => '00:00']);
        $notifications->saveTemplate($admin, [
            'scene_code' => 'task_completed',
            'channel' => 'wechat_mini',
            'subject' => '任务状态更新',
            'body' => '{"thing1":"{{task_title}}","phrase2":"{{status_text}}","time3":"{{occurred_at}}"}',
            'allowed_variables' => ['task_title', 'status_text', 'occurred_at'],
            'provider_template_id' => 'TASK_STATUS_TEMPLATE',
            'publish' => true,
        ]);

        $longTitle = 'Library "volunteer" briefing room';
        app(NotificationBusinessEventService::class)->record($user, 'task_completed', [
            'task_title' => $longTitle,
            'status_text' => '审核通过',
            'task_claim_id' => 'CLAIM-WECHAT-1',
            'task_id' => 'TASK-WECHAT-1',
            'occurred_at' => '2026-08-24 12:00',
        ], 'task:CLAIM-WECHAT-1:completed', ['task_claim_id' => 'CLAIM-WECHAT-1']);

        $this->assertDatabaseHas('wechat_subscription_grants', ['user_id' => $user->id, 'provider_template_id' => 'TASK_STATUS_TEMPLATE', 'status' => 'consumed', 'available_count' => 0]);
        $this->assertDatabaseHas('notification_deliveries', ['channel' => 'wechat_mini', 'status' => 'pending']);
        $this->assertSame(1, $notifications->deliverPending());
        $this->assertDatabaseHas('notification_deliveries', ['channel' => 'wechat_mini', 'status' => 'sent', 'provider_message_id' => 'wechat-message-001']);
        $sent = Http::recorded(fn (Request $request): bool => str_starts_with($request->url(), 'https://api.weixin.qq.com/cgi-bin/message/subscribe/send'))->first();
        $this->assertNotNull($sent);
        /** @var Request $messageRequest */
        $messageRequest = $sent[0];
        $this->assertStringContainsString('access_token=mini-access-token', $messageRequest->url());
        $this->assertSame('mini-openid-001', $messageRequest['touser']);
        $this->assertSame('TASK_STATUS_TEMPLATE', $messageRequest['template_id']);
        $this->assertSame('pages/task-claim/index?id=CLAIM-WECHAT-1', $messageRequest['page']);
        $this->assertSame(rtrim(mb_substr($longTitle, 0, 20)), $messageRequest['data']['thing1']['value']);
        $this->assertSame('审核通过', $messageRequest['data']['phrase2']['value']);
    }

    public function test_official_account_subscription_delivery_uses_oa_openid_and_absolute_url(): void
    {
        config()->set('wechat_auth.driver', 'wechat');
        config()->set('wechat_auth.official_account.app_id', 'wxoa1234567890abcd');
        config()->set('wechat_auth.official_account.app_secret', 'test-oa-secret');
        config()->set('app.url', 'https://rwsc.example.cn');
        Cache::clear();
        Http::fake([
            'api.weixin.qq.com/cgi-bin/token*' => Http::response(['access_token' => 'oa-access-token', 'expires_in' => 7200]),
            'api.weixin.qq.com/cgi-bin/message/subscribe/bizsend*' => Http::response(['errcode' => 0, 'errmsg' => 'ok', 'msgid' => 'oa-message-001']),
        ]);
        $user = User::factory()->create(['status' => 'active']);
        UserIdentity::query()->create([
            'user_id' => $user->id,
            'provider' => 'wechat_oa',
            'provider_user_id' => hash('sha256', 'oa-openid-001'),
            'provider_user_value' => 'oa-openid-001',
            'metadata' => ['app_id_hash' => hash('sha256', 'wxoa1234567890abcd')],
        ]);
        $admin = AdminUser::query()->create(['account' => 'oa-template-owner', 'display_name' => '公众号模板管理员', 'password' => 'AdminPassword12345!']);
        $notifications = app(NotificationService::class);
        $notifications->preference($user)->update(['wechat_enabled' => true, 'quiet_hours_start' => '00:00', 'quiet_hours_end' => '00:00']);
        $notifications->saveTemplate($admin, [
            'scene_code' => 'task_completed',
            'channel' => 'wechat_oa',
            'subject' => '任务状态更新',
            'body' => '{"thing1":"{{task_title}}","phrase2":"{{status_text}}"}',
            'allowed_variables' => ['task_title', 'status_text'],
            'provider_template_id' => 'OA_TASK_TEMPLATE',
            'publish' => true,
        ]);
        app(NotificationSceneConfigService::class)->configuration('task_completed')
            ->update(['channels' => ['in_app', 'wechat_oa']]);

        app(NotificationBusinessEventService::class)->record($user, 'task_completed', [
            'task_title' => '公众号任务提醒',
            'status_text' => '审核通过',
            'task_claim_id' => 'CLAIM-OA-1',
            'task_id' => 'TASK-OA-1',
            'occurred_at' => '2026-11-18 10:00',
        ], 'task:CLAIM-OA-1:completed', ['task_claim_id' => 'CLAIM-OA-1']);

        $this->assertDatabaseHas('notification_deliveries', ['channel' => 'wechat_oa', 'status' => 'pending']);
        $this->assertSame(1, $notifications->deliverPending());
        $this->assertDatabaseHas('notification_deliveries', [
            'channel' => 'wechat_oa',
            'status' => 'sent',
            'provider_message_id' => 'oa-message-001',
        ]);

        $sent = Http::recorded(fn (Request $request): bool => str_starts_with($request->url(), 'https://api.weixin.qq.com/cgi-bin/message/subscribe/bizsend'))->first();
        $this->assertNotNull($sent);
        /** @var Request $messageRequest */
        $messageRequest = $sent[0];
        $this->assertStringContainsString('access_token=oa-access-token', $messageRequest->url());
        $this->assertSame('oa-openid-001', $messageRequest['touser']);
        $this->assertSame('OA_TASK_TEMPLATE', $messageRequest['template_id']);
        $this->assertSame('https://rwsc.example.cn/#/pages/task-claim/index?id=CLAIM-OA-1', $messageRequest['url']);
        $this->assertSame('公众号任务提醒', $messageRequest['data']['thing1']['value']);
    }

    public function test_wechat_subscription_result_is_idempotent_and_rejection_keeps_existing_grant(): void
    {
        config()->set('wechat_auth.mini.app_id', 'wxsubscriptiontest001');
        $appIdHash = hash('sha256', 'wxsubscriptiontest001');
        $user = User::factory()->create(['status' => 'active']);
        $identity = UserIdentity::query()->create([
            'user_id' => $user->id,
            'provider' => 'wechat_mini',
            'provider_user_id' => hash('sha256', 'mini-openid-grant'),
            'provider_user_value' => 'mini-openid-grant',
            'metadata' => ['app_id_hash' => $appIdHash],
        ]);
        $admin = AdminUser::query()->create(['account' => 'grant-template-owner', 'display_name' => '授权模板管理员', 'password' => 'AdminPassword12345!']);
        app(NotificationService::class)->saveTemplate($admin, [
            'scene_code' => 'task_completed',
            'channel' => 'wechat_mini',
            'subject' => '任务状态更新',
            'body' => '{"thing1":"{{task_title}}"}',
            'allowed_variables' => ['task_title'],
            'provider_template_id' => 'TASK_GRANT_TEMPLATE',
            'publish' => true,
        ]);
        $service = app(WechatSubscriptionGrantService::class);
        $accepted = [['template_id' => 'TASK_GRANT_TEMPLATE', 'status' => 'accept']];

        $service->record($identity, $accepted, 'wechat-request-idempotent-001');
        $service->record($identity, $accepted, 'wechat-request-idempotent-001');
        $service->record($identity, [['template_id' => 'TASK_GRANT_TEMPLATE', 'status' => 'reject']], 'wechat-request-reject-002');

        $this->assertDatabaseHas('wechat_subscription_grants', [
            'user_identity_id' => $identity->id,
            'provider_app_id_hash' => $appIdHash,
            'provider_template_id' => 'TASK_GRANT_TEMPLATE',
            'status' => 'accepted',
            'available_count' => 1,
        ]);
        $this->assertDatabaseCount('wechat_subscription_requests', 2);
    }

    public function test_community_comments_are_aggregated_into_one_wechat_delivery_within_window(): void
    {
        config()->set('wechat_auth.driver', 'wechat');
        config()->set('wechat_auth.mini.app_id', 'wx1234567890abcdef');
        config()->set('wechat_auth.mini.app_secret', 'test-mini-secret');
        Cache::clear();
        Http::fake([
            'api.weixin.qq.com/cgi-bin/token*' => Http::response(['access_token' => 'mini-access-token', 'expires_in' => 7200]),
            'api.weixin.qq.com/cgi-bin/message/subscribe/send*' => Http::response(['errcode' => 0, 'errmsg' => 'ok', 'msgid' => 'wechat-message-aggregate']),
        ]);
        $user = User::factory()->create(['status' => 'active']);
        $appIdHash = hash('sha256', 'wx1234567890abcdef');
        $identity = UserIdentity::query()->create([
            'user_id' => $user->id,
            'provider' => 'wechat_mini',
            'provider_user_id' => hash('sha256', 'mini-openid-aggregate'),
            'provider_user_value' => 'mini-openid-aggregate',
            'metadata' => ['app_id_hash' => $appIdHash],
        ]);
        WechatSubscriptionGrant::query()->create([
            'user_id' => $user->id,
            'user_identity_id' => $identity->id,
            'provider_app_id_hash' => $appIdHash,
            'provider_template_id' => 'COMMUNITY_COMMENT_TEMPLATE',
            'status' => 'accepted',
            'available_count' => 5,
            'last_requested_at' => now(),
            'last_accepted_at' => now(),
        ]);
        $admin = AdminUser::query()->create(['account' => 'aggregate-template-owner', 'display_name' => '聚合模板管理员', 'password' => 'AdminPassword12345!']);
        $notifications = app(NotificationService::class);
        $notifications->preference($user)->update(['wechat_enabled' => true, 'quiet_hours_start' => '00:00', 'quiet_hours_end' => '00:00']);
        $notifications->saveTemplate($admin, [
            'scene_code' => 'community_post_commented',
            'channel' => 'wechat_mini',
            'subject' => '帖子收到新评论',
            'body' => '{"thing1":"{{post_title}}","thing2":"{{comment_author}}","thing3":"{{comment_excerpt}}"}',
            'allowed_variables' => ['post_title', 'comment_author', 'comment_excerpt'],
            'provider_template_id' => 'COMMUNITY_COMMENT_TEMPLATE',
            'publish' => true,
        ]);
        app(NotificationSceneConfigService::class)->configuration('community_post_commented')
            ->update(['channels' => ['in_app', 'wechat_mini']]);
        $events = app(NotificationBusinessEventService::class);

        $events->record($user, 'community_post_commented', [
            'post_title' => '校园互助', 'comment_author' => '张三', 'comment_excerpt' => '第一条评论', 'post_id' => 'POST-1',
        ], 'community-comment:C1:post:'.$user->public_id, ['post_id' => 'POST-1', 'comment_id' => 'C1']);

        $this->assertDatabaseHas('notification_deliveries', ['channel' => 'wechat_mini', 'status' => 'scheduled']);
        $this->assertDatabaseHas('wechat_subscription_grants', ['user_id' => $user->id, 'available_count' => 4]);

        $events->record($user, 'community_post_commented', [
            'post_title' => '校园互助', 'comment_author' => '李四', 'comment_excerpt' => '第二条评论', 'post_id' => 'POST-1',
        ], 'community-comment:C2:post:'.$user->public_id, ['post_id' => 'POST-1', 'comment_id' => 'C2']);

        // 窗口期内的第二条评论并入同一条通知与投递，不再消耗授权。
        $this->assertSame(1, DB::table('notifications')->where('scene_code', 'community_post_commented')->count());
        $this->assertSame(1, DB::table('notification_deliveries')->where('channel', 'wechat_mini')->count());
        $this->assertDatabaseHas('wechat_subscription_grants', ['user_id' => $user->id, 'available_count' => 4]);
        $notification = DB::table('notifications')->where('scene_code', 'community_post_commented')->first();
        $this->assertStringContainsString('2 条新评论', $notification->body);
        $payload = json_decode((string) DB::table('notification_deliveries')->where('channel', 'wechat_mini')->value('payload_snapshot'), true);
        $this->assertSame(2, $payload['aggregate_count']);
        $this->assertStringContainsString('等 2 人', $payload['variables']['comment_author']);

        // 聚合窗口内不立即发送，窗口结束后才投递合并内容。
        $this->assertSame(0, $notifications->deliverPending());
        $this->travel(11)->minutes();
        $this->assertSame(1, $notifications->deliverPending());
        $sent = Http::recorded(fn (Request $request): bool => str_starts_with($request->url(), 'https://api.weixin.qq.com/cgi-bin/message/subscribe/send'))->first();
        $this->assertNotNull($sent);
        /** @var Request $messageRequest */
        $messageRequest = $sent[0];
        $this->assertStringContainsString('等 2 人', $messageRequest['data']['thing2']['value']);

        // 窗口结束后的新评论开启新的聚合，再次消耗一次授权。
        $events->record($user, 'community_post_commented', [
            'post_title' => '校园互助', 'comment_author' => '王五', 'comment_excerpt' => '窗口后的评论', 'post_id' => 'POST-1',
        ], 'community-comment:C3:post:'.$user->public_id, ['post_id' => 'POST-1', 'comment_id' => 'C3']);
        $this->assertSame(2, DB::table('notifications')->where('scene_code', 'community_post_commented')->count());
        $this->assertDatabaseHas('wechat_subscription_grants', ['user_id' => $user->id, 'available_count' => 3]);
    }

    public function test_business_event_stops_retrying_after_five_attempts(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $event = NotificationBusinessEvent::query()->create([
            'user_id' => $user->id,
            'scene_code' => 'task_claimed',
            'event_key_hash' => hash('sha256', 'exhausted-business-event'),
            'variables' => [],
            'data' => [],
            'status' => 'failed',
            'attempt_count' => 5,
        ]);
        $service = app(NotificationBusinessEventService::class);

        $this->assertSame(0, $service->processPending());
        $this->assertFalse($service->process($event->id));
        $this->assertDatabaseHas('notification_business_events', [
            'id' => $event->id,
            'status' => 'failed',
            'attempt_count' => 5,
        ]);
    }
}
