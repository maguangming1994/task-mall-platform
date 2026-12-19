<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Circle\Models\Circle;
use App\Modules\Circle\Models\CircleMember;
use App\Modules\Community\Models\CommunityContentSecuritySetting;
use App\Modules\Community\Models\CommunityPost;
use App\Modules\Community\Services\CommunityContentService;
use App\Modules\Material\Models\Material;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SystemSettingDefinitionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 圈子消息扇出 + 成员治理：禁言、批量移出、公告未读明细与一键提醒。
 */
class CircleFanoutAndGovernanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // 多个手机号登录会撞上验证码频控，测试内关闭限流中间件。
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->seed(DatabaseSeeder::class);
    }

    public function test_post_approval_fans_out_to_circle_members_except_author(): void
    {
        $circle = $this->createCircle('GOV2026', '成员治理测试圈');
        [$ownerToken, $owner] = $this->phoneLoginWithCommunityConsent('13800139801');
        [$memberToken, $member] = $this->phoneLoginWithCommunityConsent('13800139802');
        $this->addMember($circle, $owner, CircleMember::ROLE_OWNER);
        $this->withToken($memberToken)->postJson('/api/v1/circles/join-by-code', ['code' => 'GOV2026'])->assertOk();

        $post = app(CommunityContentService::class)->createPost($owner, [
            'title' => '圈内扇出测试动态',
            'content' => '这是一段用于验证圈子动态审核通过后向成员扇出站内通知的正文内容。',
            'category_code' => 'experience',
            'circle_id' => $circle->id,
        ], 'circle-fanout-post');

        $adminToken = $this->adminToken();
        $this->withToken($adminToken)
            ->postJson("/api/v1/admin/community/posts/{$post->public_id}/review", [
                'decision' => 'approve',
                'note' => '圈子动态审核通过。',
            ])->assertOk();

        // 圈成员收到新动态通知，作者本人不重复接收
        $this->assertDatabaseHas('notification_business_events', [
            'user_id' => $member->id,
            'scene_code' => 'circle_post_published',
        ]);
        $this->assertDatabaseMissing('notification_business_events', [
            'user_id' => $owner->id,
            'scene_code' => 'circle_post_published',
        ]);

        // 非圈成员不会收到该圈通知
        [$outsiderToken, $outsider] = $this->phoneLoginWithCommunityConsent('13800139803');
        $this->assertDatabaseMissing('notification_business_events', [
            'user_id' => $outsider->id,
            'scene_code' => 'circle_post_published',
        ]);
        $this->assertNotSame($memberToken, $outsiderToken);
    }

    public function test_muted_member_cannot_post_or_comment_until_unmuted(): void
    {
        $circle = $this->createCircle('GOVMUTE2026', '禁言治理测试圈');
        [$ownerToken, $owner] = $this->phoneLoginWithCommunityConsent('13800139811');
        [$adminToken, $admin] = $this->phoneLoginWithCommunityConsent('13800139812');
        [$memberToken, $member] = $this->phoneLoginWithCommunityConsent('13800139813');
        $this->addMember($circle, $owner, CircleMember::ROLE_OWNER);
        $this->addMember($circle, $admin, CircleMember::ROLE_ADMIN);
        $this->addMember($circle, $member, CircleMember::ROLE_MEMBER);

        // 管理员可以禁言普通成员
        $this->withToken($adminToken)
            ->putJson("/api/v1/circles/{$circle->public_id}/members/{$member->public_id}/mute", [
                'hours' => 24,
                'reason' => '刷屏',
            ])->assertOk()
            ->assertJsonPath('data.is_muted', true)
            ->assertJsonPath('data.mute_reason', '刷屏');

        // 后台圈子成员列表可看到禁言状态与到期时间
        $platformAdminToken = $this->adminToken('circle-gov-mute-admin');
        $adminMembers = $this->withToken($platformAdminToken)
            ->getJson("/api/v1/admin/circles/{$circle->public_id}/members?status=active&page_size=50")
            ->assertOk();
        $mutedRow = collect($adminMembers->json('data.items'))->firstWhere('user_id', $member->public_id);
        $this->assertNotNull($mutedRow);
        $this->assertNotNull($mutedRow['muted_until']);
        $this->assertSame('刷屏', $mutedRow['mute_reason']);
        $this->assertSame(1, $adminMembers->json('data.stats.muted'));

        // 圈主台成员列表可按禁言状态筛选
        $manageMuted = $this->withToken($ownerToken)
            ->getJson("/api/v1/circles/{$circle->public_id}/manage?member_muted=1&member_page_size=50")
            ->assertOk();
        $this->assertTrue(collect($manageMuted->json('data.members'))->contains(fn ($item) => $item['user_id'] === $member->public_id));
        $manageNormal = $this->withToken($ownerToken)
            ->getJson("/api/v1/circles/{$circle->public_id}/manage?member_muted=0&member_page_size=50")
            ->assertOk();
        $this->assertFalse(collect($manageNormal->json('data.members'))->contains(fn ($item) => $item['user_id'] === $member->public_id));

        // 禁言期间不能发布圈内动态
        $this->withToken($memberToken)->withHeaders(['Idempotency-Key' => 'circle-muted-post'])
            ->postJson('/api/v1/community/posts', [
                'title' => '被禁言后尝试发帖',
                'content' => '这是一段被禁言后尝试发布圈内动态的正文内容，应当被拦截。',
                'category_code' => 'experience',
                'circle_id' => $circle->public_id,
            ])->assertForbidden()->assertJsonPath('code', 'CIRCLE_MUTED');

        // 禁言期间也不能在圈内评论
        $service = app(CommunityContentService::class);
        $post = $service->createPost($owner, [
            'title' => '禁言校验用动态',
            'content' => '这是一段用于验证被禁言成员不能评论的圈内动态正文。',
            'category_code' => 'experience',
            'circle_id' => $circle->id,
        ], 'circle-mute-comment-post');
        CommunityPost::query()->whereKey($post->id)->update([
            'status' => 'published',
            'published_at' => now(),
            'published_version_no' => 1,
        ]);
        $this->withToken($memberToken)->withHeaders(['Idempotency-Key' => 'circle-muted-comment'])
            ->postJson("/api/v1/circles/{$circle->public_id}/posts/{$post->public_id}/comments", [
                'content' => '被禁言后尝试评论的测试内容。',
            ])->assertForbidden()->assertJsonPath('code', 'CIRCLE_MUTED');

        // 管理员之间不能互相禁言
        [$admin2Token, $admin2] = $this->phoneLoginWithCommunityConsent('13800139814');
        $this->addMember($circle, $admin2, CircleMember::ROLE_ADMIN);
        $this->assertNotSame($adminToken, $admin2Token);
        $this->withToken($adminToken)
            ->putJson("/api/v1/circles/{$circle->public_id}/members/{$admin2->public_id}/mute", ['hours' => 24])
            ->assertForbidden()->assertJsonPath('code', 'CIRCLE_ADMIN_CANNOT_MUTE_MANAGER');

        // 解除禁言后恢复发言
        $this->withToken($adminToken)
            ->putJson("/api/v1/circles/{$circle->public_id}/members/{$member->public_id}/mute", ['unmute' => true])
            ->assertOk()
            ->assertJsonPath('data.is_muted', false);
        $this->withToken($memberToken)->withHeaders(['Idempotency-Key' => 'circle-unmuted-comment'])
            ->postJson("/api/v1/circles/{$circle->public_id}/posts/{$post->public_id}/comments", [
                'content' => '解除禁言后可以正常评论圈内动态了。',
            ])->assertCreated();

        // 后台也可直接禁言 / 解禁，规则与圈主台一致
        $this->withToken($platformAdminToken)
            ->putJson("/api/v1/admin/circles/{$circle->public_id}/members/{$member->public_id}/mute", [
                'hours' => 48,
                'reason' => '后台复核禁言',
            ])->assertOk()->assertJsonPath('data.is_muted', true);
        // 治理日志补全动作标签并支持按动作筛选
        $logs = $this->withToken($platformAdminToken)
            ->getJson("/api/v1/admin/circle-moderation-logs?circle_id={$circle->public_id}&action=member_muted")
            ->assertOk();
        $this->assertSame('禁言成员', $logs->json('data.items.0.action_label'));
        $this->withToken($platformAdminToken)
            ->putJson("/api/v1/admin/circles/{$circle->public_id}/members/{$member->public_id}/mute", ['unmute' => true])
            ->assertOk()->assertJsonPath('data.is_muted', false);
        // 圈主不能被后台禁言
        $this->withToken($platformAdminToken)
            ->putJson("/api/v1/admin/circles/{$circle->public_id}/members/{$owner->public_id}/mute", ['hours' => 24])
            ->assertStatus(422)->assertJsonPath('code', 'CIRCLE_OWNER_CANNOT_BE_MUTED');

        // 禁言 / 解禁结果都会通知被操作成员本人
        $this->assertSame(2, DB::table('notification_business_events')
            ->where('user_id', $member->id)->where('scene_code', 'circle_member_muted')->count());
        $this->assertSame(2, DB::table('notification_business_events')
            ->where('user_id', $member->id)->where('scene_code', 'circle_member_unmuted')->count());
        $muteEvent = DB::table('notification_business_events')
            ->where('user_id', $member->id)->where('scene_code', 'circle_member_muted')->latest('id')->first();
        $this->assertSame($circle->public_id, data_get(json_decode((string) $muteEvent->data, true), 'circle_id'));
        $governanceList = $this->withToken($memberToken)->getJson('/api/v1/notifications?category=circle&page_size=50')->assertOk();
        $this->assertTrue(collect($governanceList->json('data.items'))->contains(fn ($item) => $item['scene_code'] === 'circle_member_muted'));

        // 禁言到期后自动恢复：无需人工解禁即可发言，圈首页也不再提示禁言
        CircleMember::query()
            ->where('circle_id', $circle->id)
            ->where('user_id', $member->id)
            ->update(['muted_until' => now()->subMinute(), 'mute_reason' => '已到期']);
        $this->withToken($memberToken)->withHeaders(['Idempotency-Key' => 'circle-expired-comment'])
            ->postJson("/api/v1/circles/{$circle->public_id}/posts/{$post->public_id}/comments", [
                'content' => '禁言到期后可以自动恢复发言。',
            ])->assertCreated();
        $this->withToken($memberToken)
            ->getJson("/api/v1/circles/{$circle->public_id}/home")
            ->assertOk()->assertJsonPath('data.my_membership.muted_until', null);

        // 后台成员列表支持按禁言状态筛选
        $this->withToken($platformAdminToken)
            ->getJson("/api/v1/admin/circles/{$circle->public_id}/members?muted=1&page_size=50")
            ->assertOk()->assertJsonPath('data.pagination.total', 0);
        $this->withToken($platformAdminToken)
            ->getJson("/api/v1/admin/circles/{$circle->public_id}/members?muted=0&page_size=50")
            ->assertOk()->assertJsonPath('data.pagination.total', 4);
    }

    public function test_announcement_reads_remind_and_batch_remove(): void
    {
        $circle = $this->createCircle('GOVREMIND2026', '公告提醒测试圈');
        [$ownerToken, $owner] = $this->phoneLoginWithCommunityConsent('13800139821');
        [$adminToken, $admin] = $this->phoneLoginWithCommunityConsent('13800139822');
        [$memberToken, $member] = $this->phoneLoginWithCommunityConsent('13800139823');
        [, $member2] = $this->phoneLoginWithCommunityConsent('13800139824');
        $this->addMember($circle, $owner, CircleMember::ROLE_OWNER);
        $this->addMember($circle, $admin, CircleMember::ROLE_ADMIN);
        $this->addMember($circle, $member, CircleMember::ROLE_MEMBER);
        $this->addMember($circle, $member2, CircleMember::ROLE_MEMBER);

        $this->withToken($ownerToken)
            ->putJson("/api/v1/circles/{$circle->public_id}/announcement", ['announcement' => '本周六晚八点线上答疑，记得准时参加。'])
            ->assertOk();
        $this->withToken($ownerToken)
            ->putJson("/api/v1/circles/{$circle->public_id}/announcement", ['announcement' => '调整时间', 'notify' => false])
            ->assertOk();
        $this->assertSame(1, DB::table('notification_business_events')
            ->where('user_id', $member->id)->where('scene_code', 'circle_announcement_updated')->count());
        // member 已读公告，其余成员仍未读
        $this->withToken($memberToken)
            ->postJson("/api/v1/circles/{$circle->public_id}/announcements/read")
            ->assertOk();

        $reads = $this->withToken($ownerToken)
            ->getJson("/api/v1/circles/{$circle->public_id}/announcement-reads?page=1&page_size=20")
            ->assertOk();
        $this->assertGreaterThanOrEqual(1, $reads->json('data.unread_count'));
        $unreadUserIds = collect($reads->json('data.items'))->pluck('user_id');
        $this->assertTrue($unreadUserIds->contains($member2->public_id));
        $this->assertFalse($unreadUserIds->contains($member->public_id));

        $this->withToken($ownerToken)
            ->getJson("/api/v1/circles/{$circle->public_id}/announcement-reads?status=read")
            ->assertOk()->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.user_id', $member->public_id);

        // 一键提醒：只提醒未读成员，已读成员与操作者不打扰
        $this->withToken($ownerToken)
            ->postJson("/api/v1/circles/{$circle->public_id}/announcements/remind")
            ->assertOk();
        $this->assertDatabaseHas('notification_business_events', [
            'user_id' => $member2->id,
            'scene_code' => 'circle_announcement_reminded',
        ]);
        $this->assertDatabaseMissing('notification_business_events', [
            'user_id' => $member->id,
            'scene_code' => 'circle_announcement_reminded',
        ]);
        $this->assertDatabaseMissing('notification_business_events', [
            'user_id' => $owner->id,
            'scene_code' => 'circle_announcement_reminded',
        ]);

        // 普通成员不能查看未读明细，也不能发起提醒
        $this->withToken($memberToken)
            ->getJson("/api/v1/circles/{$circle->public_id}/announcement-reads")
            ->assertForbidden()->assertJsonPath('code', 'CIRCLE_MANAGER_ONLY');
        $this->withToken($memberToken)
            ->postJson("/api/v1/circles/{$circle->public_id}/announcements/remind")
            ->assertForbidden()->assertJsonPath('code', 'CIRCLE_MANAGER_ONLY');

        // 管理员可批量移出普通成员
        $this->withToken($adminToken)
            ->postJson("/api/v1/circles/{$circle->public_id}/members/batch-remove", [
                'user_ids' => [$member->public_id, $member2->public_id],
            ])->assertOk()->assertJsonPath('data.removed_count', 2);
        foreach ([$member, $member2] as $removed) {
            $this->assertSame(
                CircleMember::STATUS_QUIT,
                CircleMember::query()->where('circle_id', $circle->id)->where('user_id', $removed->id)->value('status'),
            );
            // 被移出的成员会收到移出通知
            $this->assertDatabaseHas('notification_business_events', [
                'user_id' => $removed->id,
                'scene_code' => 'circle_member_removed',
            ]);
        }

        // 管理员不能批量移出其他管理员
        [, $admin2] = $this->phoneLoginWithCommunityConsent('13800139825');
        $this->addMember($circle, $admin2, CircleMember::ROLE_ADMIN);
        $this->withToken($adminToken)
            ->postJson("/api/v1/circles/{$circle->public_id}/members/batch-remove", [
                'user_ids' => [$admin2->public_id],
            ])->assertForbidden()->assertJsonPath('code', 'CIRCLE_ADMIN_CANNOT_REMOVE_MANAGER');
    }

    public function test_circle_task_and_material_publish_fan_out(): void
    {
        $circle = $this->createCircle('FANOUT2026', '内容扇出测试圈');
        $adminToken = $this->adminToken('circle-fanout-admin');
        [$memberToken, $member] = $this->phoneLoginWithCommunityConsent('13800139831');
        $this->withToken($memberToken)->postJson('/api/v1/circles/join-by-code', ['code' => 'FANOUT2026'])->assertOk();

        // 圈内任务发布后成员收到新任务通知
        $pool = $this->withToken($adminToken)->withHeaders(['Idempotency-Key' => 'circle-fanout-pool-create'])
            ->postJson('/api/v1/admin/reward-budget-pools', [
                'name' => '圈内扇出积分池', 'asset_type' => 'points', 'total_amount' => 1000, 'reason' => '圈内扇出测试预算。',
            ])->assertCreated()->json('data');
        $taskId = $this->withToken($adminToken)->withHeaders(['Idempotency-Key' => 'circle-fanout-task-create'])
            ->postJson('/api/v1/admin/tasks', $this->taskPayload($pool['id'], $circle->public_id))
            ->assertCreated()->json('data.id');
        $this->withToken($adminToken)->withHeaders(['Idempotency-Key' => 'circle-fanout-task-publish'])
            ->postJson("/api/v1/admin/tasks/{$taskId}/status", ['action' => 'publish', 'reason' => '圈内任务发布。'])
            ->assertOk()->assertJsonPath('data.status', 'published');
        $this->assertDatabaseHas('notification_business_events', [
            'user_id' => $member->id,
            'scene_code' => 'circle_task_published',
        ]);

        // 圈内资料审核通过后成员收到新资料通知，上传者本人不重复接收
        [$uploaderToken, $uploader] = $this->phoneLoginWithCommunityConsent('13800139832');
        $this->assertNotSame($memberToken, $uploaderToken);
        $material = Material::query()->create([
            'campus_id' => null,
            'circle_id' => $circle->id,
            'uploader_user_id' => $uploader->id,
            'uploader_name' => $uploader->nickname,
            'title' => '圈内资料扇出测试',
            'netdisk_type' => 'quark',
            'share_url' => 'https://pan.quark.cn/s/circle-fanout-material',
            'file_type' => 'pdf',
            'source' => 'user',
            'status' => 'pending',
        ]);
        $this->withToken($adminToken)
            ->postJson("/api/v1/admin/materials/{$material->public_id}/review", ['decision' => 'approve'])
            ->assertOk();
        $this->assertDatabaseHas('notification_business_events', [
            'user_id' => $member->id,
            'scene_code' => 'circle_material_published',
        ]);
        $this->assertDatabaseMissing('notification_business_events', [
            'user_id' => $uploader->id,
            'scene_code' => 'circle_material_published',
        ]);
    }

    public function test_circle_comment_notifies_post_author_only(): void
    {
        $this->seedCommunitySettings();
        $circle = $this->createCircle('GOVCOMMENT2026', '圈内评论通知测试圈');
        [$ownerToken, $owner] = $this->phoneLoginWithCommunityConsent('13800139841');
        [$memberToken, $member] = $this->phoneLoginWithCommunityConsent('13800139842');
        $this->addMember($circle, $owner, CircleMember::ROLE_OWNER);
        $this->withToken($memberToken)->postJson('/api/v1/circles/join-by-code', ['code' => 'GOVCOMMENT2026'])->assertOk();

        $post = app(CommunityContentService::class)->createPost($owner, [
            'title' => '圈内评论通知测试动态',
            'content' => '这是一段用于验证圈内评论通知动态作者的正文内容。',
            'category_code' => 'experience',
            'circle_id' => $circle->id,
        ], 'circle-comment-fanout-post');
        CommunityPost::query()->whereKey($post->id)->update([
            'status' => 'published',
            'published_at' => now(),
            'published_version_no' => 1,
        ]);

        $eventCount = fn (): int => DB::table('notification_business_events')
            ->where('user_id', $owner->id)
            ->where('scene_code', 'community_post_commented')
            ->count();

        // 圈内评论：作者收到社区评论通知，评论者本人不接收
        $this->withToken($memberToken)->withHeaders(['Idempotency-Key' => 'circle-comment-fanout-1'])
            ->postJson("/api/v1/circles/{$circle->public_id}/posts/{$post->public_id}/comments", [
                'content' => '圈内评论通知测试内容。',
            ])->assertCreated();
        $this->assertSame(1, $eventCount());
        $this->assertDatabaseMissing('notification_business_events', [
            'user_id' => $member->id,
            'scene_code' => 'community_post_commented',
        ]);
        // 通知事件带圈子上下文，评论才能归入对应圈子的“圈子消息”
        $commentEvent = DB::table('notification_business_events')
            ->where('user_id', $owner->id)
            ->where('scene_code', 'community_post_commented')
            ->first();
        $this->assertSame($circle->public_id, data_get(json_decode((string) $commentEvent->data, true), 'circle_id'));
        $summary = $this->withToken($ownerToken)->getJson("/api/v1/circles/{$circle->public_id}/notification-summary")->assertOk();
        $this->assertGreaterThanOrEqual(1, $summary->json('data.unread_count'));

        // 作者自己评论自己的动态不重复通知
        $this->withToken($ownerToken)->withHeaders(['Idempotency-Key' => 'circle-comment-fanout-2'])
            ->postJson("/api/v1/circles/{$circle->public_id}/posts/{$post->public_id}/comments", [
                'content' => '作者自己对动态补充说明。',
            ])->assertCreated();
        $this->assertSame(1, $eventCount());

        // 从社区详情页评论圈内动态，同样通知作者且不会额外产生圈子专属重复通知
        $this->withToken($memberToken)->withHeaders(['Idempotency-Key' => 'circle-comment-fanout-3'])
            ->postJson("/api/v1/community/posts/{$post->public_id}/comments", [
                'content' => '从社区详情页评论圈内动态的测试内容。',
            ])->assertCreated();
        $this->assertSame(2, $eventCount());
        $this->assertDatabaseMissing('notification_business_events', ['scene_code' => 'circle_post_commented']);

        // 圈子分类消息列表与未读数都能看到这条评论通知
        $list = $this->withToken($ownerToken)->getJson('/api/v1/notifications?category=circle&page_size=20')->assertOk();
        $this->assertTrue(collect($list->json('data.items'))->contains(fn ($item) => $item['scene_code'] === 'community_post_commented'));
        $this->assertGreaterThanOrEqual(2, $list->json('data.category_unread_counts.circle'));

        // 圈子分类一键已读同时清掉带圈子上下文的评论通知
        $this->withToken($ownerToken)->postJson('/api/v1/notifications/read-all', ['category' => 'circle'])->assertOk();
        $summaryAfter = $this->withToken($ownerToken)->getJson("/api/v1/circles/{$circle->public_id}/notification-summary")->assertOk();
        $this->assertSame(0, $summaryAfter->json('data.unread_count'));
    }

    public function test_circle_reply_notifies_parent_comment_author(): void
    {
        $this->seedCommunitySettings();
        $circle = $this->createCircle('GOVREPLY2026', '圈内回复通知测试圈');
        [$ownerToken, $owner] = $this->phoneLoginWithCommunityConsent('13800139851');
        [$memberToken, $member] = $this->phoneLoginWithCommunityConsent('13800139852');
        $this->addMember($circle, $owner, CircleMember::ROLE_OWNER);
        $this->withToken($memberToken)->postJson('/api/v1/circles/join-by-code', ['code' => 'GOVREPLY2026'])->assertOk();

        $post = app(CommunityContentService::class)->createPost($owner, [
            'title' => '圈内回复通知测试动态',
            'content' => '这是一段用于验证楼中楼回复通知的正文内容。',
            'category_code' => 'experience',
            'circle_id' => $circle->id,
        ], 'circle-reply-fanout-post');
        CommunityPost::query()->whereKey($post->id)->update([
            'status' => 'published',
            'published_at' => now(),
            'published_version_no' => 1,
        ]);

        $replyCount = fn (int $userId): int => DB::table('notification_business_events')
            ->where('user_id', $userId)
            ->where('scene_code', 'community_comment_replied')
            ->count();

        // 成员的评论：动态作者收到评论通知
        $memberComment = $this->withToken($memberToken)->withHeaders(['Idempotency-Key' => 'circle-reply-fanout-1'])
            ->postJson("/api/v1/circles/{$circle->public_id}/posts/{$post->public_id}/comments", [
                'content' => '这是成员的第一条评论。',
            ])->assertCreated();
        $parentCommentId = $memberComment->json('data.id');
        $this->assertSame(0, $replyCount($member->id));

        // 回复成员评论：成员收到楼中楼回复通知，且带圈子上下文
        $this->withToken($ownerToken)->withHeaders(['Idempotency-Key' => 'circle-reply-fanout-2'])
            ->postJson("/api/v1/circles/{$circle->public_id}/posts/{$post->public_id}/comments", [
                'content' => '圈主回复了成员的评论。',
                'parent_comment_id' => $parentCommentId,
            ])->assertCreated();
        $this->assertSame(1, $replyCount($member->id));
        $replyEvent = DB::table('notification_business_events')
            ->where('user_id', $member->id)
            ->where('scene_code', 'community_comment_replied')
            ->first();
        $this->assertSame($circle->public_id, data_get(json_decode((string) $replyEvent->data, true), 'circle_id'));
        // 圈子消息入口能统计到这条回复
        $summary = $this->withToken($memberToken)->getJson("/api/v1/circles/{$circle->public_id}/notification-summary")->assertOk();
        $this->assertGreaterThanOrEqual(1, $summary->json('data.unread_count'));
        // 圈主是动态作者，只收到动态评论通知，不再额外收到回复通知
        $this->assertSame(0, $replyCount($owner->id));

        // 自己回复自己的评论不通知
        $this->withToken($memberToken)->withHeaders(['Idempotency-Key' => 'circle-reply-fanout-3'])
            ->postJson("/api/v1/circles/{$circle->public_id}/posts/{$post->public_id}/comments", [
                'content' => '成员补充回复自己的评论。',
                'parent_comment_id' => $parentCommentId,
            ])->assertCreated();
        $this->assertSame(1, $replyCount($member->id));
    }

    /** 评论自动发布依赖社区设置，先灌入默认值并清掉可能残留的空缓存。 */
    private function seedCommunitySettings(): void
    {
        $this->seed(SystemSettingDefinitionSeeder::class);
        // 关闭外审，避免无微信身份的评论被 fail-closed 转人工审核而拿不到自动发布通知。
        CommunityContentSecuritySetting::query()->updateOrCreate(['name' => 'default'], ['enabled' => false]);
        foreach ([
            'community.comment_review_mode',
            'community.comment_min_length',
            'community.comment_max_length',
            'community.comment_reward_min_length',
        ] as $key) {
            Cache::forget('system-setting:active:'.$key);
        }
    }

    public function test_member_role_change_and_removal_notify_affected_member(): void
    {
        $circle = $this->createCircle('GOVROLE2026', '成员身份通知测试圈');
        [$ownerToken, $owner] = $this->phoneLoginWithCommunityConsent('13800139861');
        [$memberToken, $member] = $this->phoneLoginWithCommunityConsent('13800139862');
        $this->addMember($circle, $owner, CircleMember::ROLE_OWNER);
        $this->withToken($memberToken)->postJson('/api/v1/circles/join-by-code', ['code' => 'GOVROLE2026'])->assertOk();

        // 任命管理员：被任命成员收到身份变更通知
        $this->withToken($ownerToken)
            ->putJson("/api/v1/circles/{$circle->public_id}/members/{$member->public_id}/role", ['role' => 'admin'])
            ->assertOk()->assertJsonPath('data.role', 'admin');
        $roleEvent = DB::table('notification_business_events')
            ->where('user_id', $member->id)->where('scene_code', 'circle_member_role_changed')->latest('id')->first();
        $this->assertNotNull($roleEvent);
        $this->assertSame('管理员', data_get(json_decode((string) $roleEvent->variables, true), 'role_name'));

        // 重复保存相同角色不重复通知
        $before = DB::table('notification_business_events')
            ->where('user_id', $member->id)->where('scene_code', 'circle_member_role_changed')->count();
        $this->withToken($ownerToken)
            ->putJson("/api/v1/circles/{$circle->public_id}/members/{$member->public_id}/role", ['role' => 'admin'])
            ->assertOk();
        $this->assertSame($before, DB::table('notification_business_events')
            ->where('user_id', $member->id)->where('scene_code', 'circle_member_role_changed')->count());

        // 移出圈子：被移出成员收到通知
        $this->withToken($ownerToken)
            ->deleteJson("/api/v1/circles/{$circle->public_id}/members/{$member->public_id}")
            ->assertOk();
        $this->assertDatabaseHas('notification_business_events', [
            'user_id' => $member->id,
            'scene_code' => 'circle_member_removed',
        ]);
    }

    public function test_post_pin_and_feature_notify_author(): void
    {
        $circle = $this->createCircle('GOVHIGHLIGHT2026', '动态置顶加精通知测试圈');
        [$ownerToken, $owner] = $this->phoneLoginWithCommunityConsent('13800139871');
        [$memberToken, $member] = $this->phoneLoginWithCommunityConsent('13800139872');
        $this->addMember($circle, $owner, CircleMember::ROLE_OWNER);
        $this->withToken($memberToken)->postJson('/api/v1/circles/join-by-code', ['code' => 'GOVHIGHLIGHT2026'])->assertOk();

        $service = app(CommunityContentService::class);
        $post = $service->createPost($member, [
            'title' => '被置顶加精的圈内动态',
            'content' => '这是一段用于验证置顶与加精会通知作者的圈内动态正文。',
            'category_code' => 'experience',
            'circle_id' => $circle->id,
        ], 'circle-highlight-notify-post');
        CommunityPost::query()->whereKey($post->id)->update([
            'status' => 'published',
            'published_at' => now(),
            'published_version_no' => 1,
        ]);

        $sceneCount = fn (string $scene, int $userId): int => DB::table('notification_business_events')
            ->where('user_id', $userId)->where('scene_code', $scene)->count();

        // 置顶 → 作者收到通知
        $this->withToken($ownerToken)
            ->putJson("/api/v1/circles/{$circle->public_id}/posts/{$post->public_id}/highlight", ['pinned' => true])
            ->assertOk();
        $this->assertSame(1, $sceneCount('circle_post_pinned', $member->id));
        $this->assertSame(0, $sceneCount('circle_post_pinned', $owner->id));
        $pinnedEvent = DB::table('notification_business_events')
            ->where('user_id', $member->id)->where('scene_code', 'circle_post_pinned')->first();
        $this->assertSame($circle->public_id, data_get(json_decode((string) $pinnedEvent->data, true), 'circle_id'));

        // 重复延长置顶不重复通知
        $this->withToken($ownerToken)
            ->putJson("/api/v1/circles/{$circle->public_id}/posts/{$post->public_id}/highlight", ['pinned' => true, 'pinned_days' => 3])
            ->assertOk();
        $this->assertSame(1, $sceneCount('circle_post_pinned', $member->id));

        // 取消置顶 → 作者收到通知
        $this->withToken($ownerToken)
            ->putJson("/api/v1/circles/{$circle->public_id}/posts/{$post->public_id}/highlight", ['pinned' => false])
            ->assertOk();
        $this->assertSame(1, $sceneCount('circle_post_unpinned', $member->id));

        // 取消后重新置顶仍会再次通知
        $this->withToken($ownerToken)
            ->putJson("/api/v1/circles/{$circle->public_id}/posts/{$post->public_id}/highlight", ['pinned' => true])
            ->assertOk();
        $this->assertSame(2, $sceneCount('circle_post_pinned', $member->id));

        // 加精 / 取消精华同样通知作者
        $this->withToken($ownerToken)
            ->putJson("/api/v1/circles/{$circle->public_id}/posts/{$post->public_id}/highlight", ['featured' => true])
            ->assertOk();
        $this->assertSame(1, $sceneCount('circle_post_featured', $member->id));
        $this->withToken($ownerToken)
            ->putJson("/api/v1/circles/{$circle->public_id}/posts/{$post->public_id}/highlight", ['featured' => false])
            ->assertOk();
        $this->assertSame(1, $sceneCount('circle_post_unfeatured', $member->id));

        // 作者自己置顶自己的动态不通知
        $ownPost = $service->createPost($owner, [
            'title' => '圈主自己的圈内动态',
            'content' => '这是一段圈主自己发布并自行置顶的圈内动态正文。',
            'category_code' => 'experience',
            'circle_id' => $circle->id,
        ], 'circle-highlight-own-post');
        CommunityPost::query()->whereKey($ownPost->id)->update([
            'status' => 'published',
            'published_at' => now(),
            'published_version_no' => 1,
        ]);
        $this->withToken($ownerToken)
            ->putJson("/api/v1/circles/{$circle->public_id}/posts/{$ownPost->public_id}/highlight", ['pinned' => true])
            ->assertOk();
        $this->assertSame(0, $sceneCount('circle_post_pinned', $owner->id));
    }

    private function createCircle(string $code, string $name): Circle
    {
        return Circle::query()->create([
            'campus_id' => null,
            'access_mode' => Circle::ACCESS_CODE,
            'join_code' => $code,
            'name' => $name,
            'description' => '验证圈内扇出与成员治理。',
            'category' => 'study',
            'is_published' => true,
        ]);
    }

    private function addMember(Circle $circle, User $user, string $role): CircleMember
    {
        return CircleMember::query()->create([
            'circle_id' => $circle->id,
            'user_id' => $user->id,
            'role' => $role,
            'status' => CircleMember::STATUS_ACTIVE,
            'joined_via' => CircleMember::JOINED_VIA_CODE,
            'joined_at' => now(),
        ]);
    }

    /** @return array<string, mixed> */
    private function taskPayload(string $poolId, string $circleId): array
    {
        return [
            'visibility' => 'public', 'category' => 'campaign', 'task_type' => 'one_time',
            'participation_mode' => 'claim_and_submit', 'verification_mode' => 'manual',
            'title' => '圈子扇出打卡任务', 'description' => '在圈内提交真实完成材料。',
            'circle_id' => $circleId,
            'rewards' => [['type' => 'points', 'points' => 10]],
            'reward_budgets' => [['reward_sequence' => 1, 'budget_pool_id' => $poolId]],
            'reward_quota_total' => 3, 'completion_window_hours' => 24, 'submission_limit' => 3,
            'review_deadline_hours' => 48, 'appeal_deadline_days' => 7, 'appeal_limit' => 1,
            'claim_starts_at' => now()->subMinute()->toIso8601String(),
            'claim_ends_at' => now()->addDays(5)->toIso8601String(),
            'submit_ends_at' => now()->addDays(7)->toIso8601String(),
            'rules' => [],
        ];
    }

    private function adminToken(string $account = 'circle-gov-admin'): string
    {
        $this->seed(RbacSeeder::class);
        $this->seed(SystemSettingDefinitionSeeder::class);
        $admin = AdminUser::query()->create(['account' => $account, 'display_name' => $account, 'password' => 'AdminPassword12345!']);
        $admin->roles()->attach(Role::query()->where('code', 'super_admin')->value('id'));
        $token = $this->postJson('/api/v1/admin/auth/login', ['account' => $account, 'password' => 'AdminPassword12345!'])
            ->assertOk()->json('data.access_token');
        $this->withToken($token)->postJson('/api/v1/admin/auth/verify', ['password' => 'AdminPassword12345!'])->assertOk();

        return $token;
    }

    /** @return array{0: string, 1: User} */
    private function phoneLoginWithCommunityConsent(string $phone): array
    {
        $headers = ['X-Client-Platform' => 'h5-browser', 'X-Device-Id' => 'circle-gov-'.$phone];
        $this->postJson('/api/v1/auth/phone/verification-codes', ['phone' => $phone, 'purpose' => 'login'], $headers)->assertAccepted();
        $login = $this->postJson('/api/v1/auth/phone/login', ['phone' => $phone, 'verification_code' => '246810'], $headers)->assertOk();
        $token = $login->json('data.access_token');
        $user = User::query()->where('public_id', $login->json('data.user.id'))->firstOrFail();
        $this->bindTestCampus($user);
        foreach ($this->withToken($token)->getJson('/api/v1/me/legal-consents/pending?scope=community')->assertOk()->json('data') as $index => $document) {
            $this->withToken($token)->withHeaders(['Idempotency-Key' => "circle-gov-consent-{$phone}-{$index}", 'X-Client-Platform' => 'h5-browser'])
                ->postJson('/api/v1/me/legal-consents', ['legal_document_version_id' => $document['id'], 'action' => 'accept', 'acknowledge_service_restriction' => false])
                ->assertCreated();
        }

        return [$token, $user];
    }
}
