<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Circle\Models\Circle;
use App\Modules\Circle\Models\CircleMember;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/**
 * 圈主台：圈主可在圈子壳内维护公告、任命管理员与移出成员。
 */
class CircleOwnerManageTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_updates_announcement_promotes_and_removes_members(): void
    {
        $this->seed(DatabaseSeeder::class);
        [$ownerToken, $owner] = $this->phoneLogin('13800139701');
        [$memberToken, $member] = $this->phoneLogin('13800139702');

        $circle = $this->createCircle($owner);
        CircleMember::query()->create([
            'circle_id' => $circle->id,
            'user_id' => $owner->id,
            'role' => CircleMember::ROLE_OWNER,
            'status' => CircleMember::STATUS_ACTIVE,
            'joined_via' => CircleMember::JOINED_VIA_CODE,
            'joined_at' => now(),
        ]);
        $this->withToken($memberToken)->postJson('/api/v1/circles/join-by-code', ['code' => 'OWNER2026'])->assertOk();

        // 圈主可生成口令分享二维码；普通成员不能拿到入圈口令
        $shareLink = $this->withToken($ownerToken)
            ->getJson("/api/v1/share/qrcode?type=circle&id={$circle->public_id}")
            ->assertOk()
            ->json('data.link');
        $this->assertIsString($shareLink);
        $this->assertStringContainsString('code=OWNER2026', $shareLink);
        $this->withToken($memberToken)
            ->getJson("/api/v1/share/qrcode?type=circle&id={$circle->public_id}")
            ->assertStatus(404)
            ->assertJsonPath('code', 'SHARE_TARGET_NOT_FOUND');

        // 圈主更新公告
        $this->withToken($ownerToken)->putJson("/api/v1/circles/{$circle->public_id}/announcement", [
            'announcement' => '本周六晚八点线上答疑，记得准时参加。',
        ])->assertOk()->assertJsonPath('data.announcement', '本周六晚八点线上答疑，记得准时参加。');
        $this->assertSame('本周六晚八点线上答疑，记得准时参加。', $circle->fresh()->announcement);

        // 公告更新后给圈内成员发送站内通知（圈主本人不重复接收）
        $this->assertDatabaseHas('notification_business_events', [
            'user_id' => $member->id,
            'scene_code' => 'circle_announcement_updated',
        ]);
        $this->assertDatabaseMissing('notification_business_events', [
            'user_id' => $owner->id,
            'scene_code' => 'circle_announcement_updated',
        ]);

        // 圈主任命管理员
        $this->withToken($ownerToken)->putJson(
            "/api/v1/circles/{$circle->public_id}/members/{$member->public_id}/role",
            ['role' => CircleMember::ROLE_ADMIN],
        )->assertOk()->assertJsonPath('data.role', CircleMember::ROLE_ADMIN);
        $this->assertSame(
            CircleMember::ROLE_ADMIN,
            CircleMember::query()->where('circle_id', $circle->id)->where('user_id', $member->id)->value('role'),
        );

        // 圈主任命管理员后，管理员也可生成口令分享二维码
        $this->withToken($memberToken)
            ->getJson("/api/v1/share/qrcode?type=circle&id={$circle->public_id}")
            ->assertOk();

        // 管理员可以发布公告
        $this->withToken($memberToken)->putJson("/api/v1/circles/{$circle->public_id}/announcement", [
            'announcement' => '管理员更新的公告。',
        ])->assertOk()->assertJsonPath('data.announcement', '管理员更新的公告。');

        // 圈主移出管理员
        $this->withToken($ownerToken)->deleteJson("/api/v1/circles/{$circle->public_id}/members/{$member->public_id}")
            ->assertOk()->assertJsonPath('data.removed', true);
        $this->assertSame(
            CircleMember::STATUS_QUIT,
            CircleMember::query()->where('circle_id', $circle->id)->where('user_id', $member->id)->value('status'),
        );
    }

    public function test_owner_can_search_members_and_transfer_ownership(): void
    {
        $this->seed(DatabaseSeeder::class);
        [$ownerToken, $owner] = $this->phoneLogin('13800139711');
        [, $admin] = $this->phoneLogin('13800139712');
        [$memberToken, $member] = $this->phoneLogin('13800139713');

        $circle = $this->createCircle($owner);
        foreach ([
            [$owner, CircleMember::ROLE_OWNER],
            [$admin, CircleMember::ROLE_ADMIN],
            [$member, CircleMember::ROLE_MEMBER],
        ] as [$user, $role]) {
            CircleMember::query()->create([
                'circle_id' => $circle->id,
                'user_id' => $user->id,
                'role' => $role,
                'status' => CircleMember::STATUS_ACTIVE,
                'joined_via' => CircleMember::JOINED_VIA_CODE,
                'joined_at' => now(),
            ]);
        }

        // 成员搜索：按昵称命中单个成员
        $keyword = urlencode((string) $admin->nickname);
        $this->withToken($ownerToken)
            ->getJson("/api/v1/circles/{$circle->public_id}/manage?member_keyword={$keyword}&member_page=1&member_page_size=10")
            ->assertOk()
            ->assertJsonPath('data.member_pagination.total', 1)
            ->assertJsonPath('data.members.0.user_id', $admin->public_id);

        $circle->activeMembers()->update(['last_active_at' => now()->subDays(8)]);
        $circle->activeMembers()->where('user_id', $admin->id)->update(['last_active_at' => now()]);
        $this->withToken($ownerToken)
            ->getJson("/api/v1/circles/{$circle->public_id}/manage?overview=1&recent_only=1")
            ->assertOk()
            ->assertJsonPath('data.overview.recent_count', 1)
            ->assertJsonPath('data.overview.recent.0.user_id', $admin->public_id)
            ->assertJsonPath('data.member_pagination.total', 1)
            ->assertJsonPath('data.members.0.user_id', $admin->public_id);

        // 成员分页：每页 2 条，第一页仍有更多
        $this->withToken($ownerToken)
            ->getJson("/api/v1/circles/{$circle->public_id}/manage?member_page=1&member_page_size=2")
            ->assertOk()
            ->assertJsonCount(2, 'data.members')
            ->assertJsonPath('data.member_pagination.has_more', true);

        // 圈主转让：目标成员成为圈主，原圈主降为普通成员
        $this->withToken($ownerToken)->putJson(
            "/api/v1/circles/{$circle->public_id}/members/{$member->public_id}/role",
            ['role' => CircleMember::ROLE_OWNER],
        )->assertOk()->assertJsonPath('data.role', CircleMember::ROLE_OWNER);
        $this->assertSame($member->id, $circle->fresh()->owner_user_id);
        $this->assertSame(
            CircleMember::ROLE_MEMBER,
            CircleMember::query()->where('circle_id', $circle->id)->where('user_id', $owner->id)->value('role'),
        );

        // 原圈主失去管理权限，新圈主可以继续管理
        $this->withToken($ownerToken)->putJson("/api/v1/circles/{$circle->public_id}/announcement", [
            'announcement' => '原圈主尝试修改公告。',
        ])->assertStatus(403)->assertJsonPath('code', 'CIRCLE_MANAGER_ONLY');
        $this->withToken($memberToken)->putJson("/api/v1/circles/{$circle->public_id}/announcement", [
            'announcement' => '新圈主公告。',
        ])->assertOk()->assertJsonPath('data.announcement', '新圈主公告。');
    }

    public function test_owner_updates_circle_settings_and_resets_join_code_usage(): void
    {
        $this->seed(DatabaseSeeder::class);
        [$ownerToken, $owner] = $this->phoneLogin('13800139721');
        [$memberToken] = $this->phoneLogin('13800139722');

        $circle = $this->createCircle($owner);
        CircleMember::query()->create([
            'circle_id' => $circle->id,
            'user_id' => $owner->id,
            'role' => CircleMember::ROLE_OWNER,
            'status' => CircleMember::STATUS_ACTIVE,
            'joined_via' => CircleMember::JOINED_VIA_CODE,
            'joined_at' => now(),
        ]);
        $this->withToken($memberToken)->postJson('/api/v1/circles/join-by-code', ['code' => 'OWNER2026'])->assertOk();
        $this->assertSame(1, $circle->fresh()->code_used_count);

        // 圈主修改名称、简介、分类与口令，口令更新后已用次数归零
        $this->withToken($ownerToken)->putJson("/api/v1/circles/{$circle->public_id}/settings", [
            'name' => '改版后的圈子',
            'description' => '新的圈子简介。',
            'category' => 'tech',
            'join_code' => 'newcode2026',
            'code_max_uses' => 50,
        ])->assertOk()
            ->assertJsonPath('data.circle.name', '改版后的圈子')
            ->assertJsonPath('data.circle.join_code', 'NEWCODE2026')
            ->assertJsonPath('data.circle.remaining_uses', 50);

        $updated = $circle->fresh();
        $this->assertSame('改版后的圈子', $updated->name);
        $this->assertSame('tech', $updated->category);
        $this->assertSame('NEWCODE2026', $updated->join_code);
        $this->assertSame(0, $updated->code_used_count);

        // 普通成员不能修改圈子设置
        $this->withToken($memberToken)->putJson("/api/v1/circles/{$circle->public_id}/settings", [
            'name' => '成员尝试改名',
        ])->assertStatus(403)->assertJsonPath('code', 'CIRCLE_OWNER_ONLY');

        // 无效封面文件被拒绝
        $this->withToken($ownerToken)->putJson("/api/v1/circles/{$circle->public_id}/settings", [
            'cover_file_id' => 'not-a-real-cover-file',
        ])->assertStatus(422)->assertJsonPath('code', 'CIRCLE_COVER_INVALID');
    }

    public function test_announcement_history_and_unread_state(): void
    {
        $this->seed(DatabaseSeeder::class);
        [$ownerToken, $owner] = $this->phoneLogin('13800139731');
        [$memberToken] = $this->phoneLogin('13800139732');

        $circle = $this->createCircle($owner);
        CircleMember::query()->create([
            'circle_id' => $circle->id,
            'user_id' => $owner->id,
            'role' => CircleMember::ROLE_OWNER,
            'status' => CircleMember::STATUS_ACTIVE,
            'joined_via' => CircleMember::JOINED_VIA_CODE,
            'joined_at' => now(),
        ]);
        $this->withToken($memberToken)->postJson('/api/v1/circles/join-by-code', ['code' => 'OWNER2026'])->assertOk();

        $this->withToken($ownerToken)->putJson("/api/v1/circles/{$circle->public_id}/announcement", [
            'announcement' => '第一版公告。',
        ])->assertOk();
        $this->withToken($ownerToken)->putJson("/api/v1/circles/{$circle->public_id}/announcement", [
            'announcement' => '第二版公告。',
        ])->assertOk();

        // 成员首页提示有未读公告
        $this->withToken($memberToken)->getJson("/api/v1/circles/{$circle->public_id}/home")
            ->assertOk()
            ->assertJsonPath('data.announcement_unread', true);

        // 历史按时间倒序保留两次公告
        $this->withToken($memberToken)->getJson("/api/v1/circles/{$circle->public_id}/announcements")
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 2)
            ->assertJsonPath('data.items.0.content', '第二版公告。')
            ->assertJsonPath('data.unread', true);

        // 圈子消息聚合：本圈未读通知可统计
        $summary = $this->withToken($memberToken)->getJson("/api/v1/circles/{$circle->public_id}/notification-summary")
            ->assertOk();
        $this->assertGreaterThanOrEqual(1, $summary->json('data.unread_count'));

        // 标记已读后首页不再提示
        $this->withToken($memberToken)->postJson("/api/v1/circles/{$circle->public_id}/announcements/read")
            ->assertOk()
            ->assertJsonPath('data.unread', false);
        $this->withToken($memberToken)->getJson("/api/v1/circles/{$circle->public_id}/home")
            ->assertOk()
            ->assertJsonPath('data.announcement_unread', false);

        // 清空公告不产生新历史，也不再提示未读
        $this->withToken($ownerToken)->putJson("/api/v1/circles/{$circle->public_id}/announcement", [
            'announcement' => null,
        ])->assertOk()->assertJsonPath('data.announcement', null);
        $this->withToken($memberToken)->getJson("/api/v1/circles/{$circle->public_id}/home")
            ->assertOk()
            ->assertJsonPath('data.announcement_unread', false);
        $this->assertDatabaseCount('circle_announcements', 2);
    }

    public function test_admin_can_manage_announcement_and_regular_members_only(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->seed(DatabaseSeeder::class);
        [$ownerToken, $owner] = $this->phoneLogin('13800139741');
        [$adminToken, $admin] = $this->phoneLogin('13800139742');
        [$memberToken, $member] = $this->phoneLogin('13800139743');

        $circle = $this->createCircle($owner);
        foreach ([
            [$owner, CircleMember::ROLE_OWNER],
            [$admin, CircleMember::ROLE_ADMIN],
            [$member, CircleMember::ROLE_MEMBER],
        ] as [$user, $role]) {
            CircleMember::query()->create([
                'circle_id' => $circle->id,
                'user_id' => $user->id,
                'role' => $role,
                'status' => CircleMember::STATUS_ACTIVE,
                'joined_via' => CircleMember::JOINED_VIA_CODE,
                'joined_at' => now(),
            ]);
        }

        // 管理员可发布公告
        $this->withToken($adminToken)->putJson("/api/v1/circles/{$circle->public_id}/announcement", [
            'announcement' => '管理员发布的公告。',
        ])->assertOk()->assertJsonPath('data.announcement', '管理员发布的公告。');

        // 管理员不能任命角色、不能改设置、不能移除其他管理员
        $this->withToken($adminToken)->putJson("/api/v1/circles/{$circle->public_id}/members/{$member->public_id}/role", [
            'role' => CircleMember::ROLE_ADMIN,
        ])->assertStatus(403)->assertJsonPath('code', 'CIRCLE_OWNER_ONLY');
        $this->withToken($adminToken)->putJson("/api/v1/circles/{$circle->public_id}/settings", [
            'name' => '管理员尝试改名',
        ])->assertStatus(403)->assertJsonPath('code', 'CIRCLE_OWNER_ONLY');

        // 管理员可以移出普通成员
        $this->withToken($adminToken)->deleteJson("/api/v1/circles/{$circle->public_id}/members/{$member->public_id}")
            ->assertOk()->assertJsonPath('data.removed', true);
        $this->assertSame(
            CircleMember::STATUS_QUIT,
            CircleMember::query()->where('circle_id', $circle->id)->where('user_id', $member->id)->value('status'),
        );
    }

    public function test_owner_reviews_reapplications_and_notifies_users(): void
    {
        $this->seed(DatabaseSeeder::class);
        [$ownerToken, $owner] = $this->phoneLogin('13800139701');
        [$memberToken, $member] = $this->phoneLogin('13800139702');

        $circle = $this->createCircle($owner);
        CircleMember::query()->create([
            'circle_id' => $circle->id,
            'user_id' => $owner->id,
            'role' => CircleMember::ROLE_OWNER,
            'status' => CircleMember::STATUS_ACTIVE,
            'joined_via' => CircleMember::JOINED_VIA_CODE,
            'joined_at' => now(),
        ]);
        $base = '/api/v1/circles/'.$circle->public_id;
        $this->withToken($ownerToken)->putJson($base.'/settings', ['access_mode' => 'review'])->assertOk();
        $this->withToken($memberToken)->getJson($base.'/applications')->assertForbidden();
        foreach (['rejected', 'approved'] as $decision) {
            for ($i = 0; $i < 2; $i++) {
                $this->withToken($memberToken)->postJson($base.'/join')->assertOk()
                    ->assertJsonPath('data.joined_by_me', false)->assertJsonPath('data.application_status', 'pending');
            }
            $id = $this->withToken($ownerToken)->getJson($base.'/applications')->assertOk()
                ->assertJsonCount(1, 'data.items')->json('data.items.0.id');
            $url = $base.'/applications/'.$id;
            $input = ['decision' => $decision, 'reason' => '请补充资料'];
            $this->withToken($memberToken)->postJson($url, $input)->assertForbidden();
            $this->withToken($ownerToken)->postJson($url, $input)->assertOk();
            $this->withToken($ownerToken)->postJson($url, $input)->assertStatus(409);
            $this->assertDatabaseHas('notifications', ['user_id' => $member->id, 'scene_code' => 'circle_join_'.$decision]);
            $this->assertSame($decision === 'approved' ? 2 : 1, $circle->activeMembers()->count());
        }
        $this->assertDatabaseHas('notifications', ['user_id' => $owner->id, 'scene_code' => 'circle_join_pending']);
        $this->assertSame(2, $circle->fresh()->member_count);
        $this->withToken($memberToken)->deleteJson($base.'/join')->assertOk();
        $this->withToken($memberToken)->postJson($base.'/join')->assertJsonPath('data.application_status', 'pending');
        $this->withToken($ownerToken)->putJson($base.'/settings', ['access_mode' => 'campus'])->assertOk();
        $this->assertDatabaseHas('circle_join_requests', ['circle_id' => $circle->id, 'status' => 'cancelled']);
        $this->withToken($memberToken)->postJson($base.'/join')->assertOk()->assertJsonPath('data.joined_by_me', true);
        $this->withToken($ownerToken)->putJson($base.'/settings', ['access_mode' => 'code'])->assertStatus(422);
        $this->withToken($ownerToken)->putJson($base.'/settings', ['access_mode' => 'code', 'join_code' => 'FRESH'])->assertOk();
    }

    private function createCircle(User $owner): Circle
    {
        return Circle::query()->create([
            'campus_id' => null,
            'access_mode' => Circle::ACCESS_CODE,
            'join_code' => 'OWNER2026',
            'owner_user_id' => $owner->id,
            'name' => '圈主管理测试圈',
            'description' => '验证圈主台管理能力。',
            'category' => 'study',
            'is_published' => true,
        ]);
    }

    /** @return array{0: string, 1: User} */
    private function phoneLogin(string $phone): array
    {
        $headers = ['X-Client-Platform' => 'h5-browser', 'X-Device-Id' => 'circle-owner-'.$phone];
        $this->postJson('/api/v1/auth/phone/verification-codes', ['phone' => $phone, 'purpose' => 'login'], $headers)->assertAccepted();
        $login = $this->postJson('/api/v1/auth/phone/login', ['phone' => $phone, 'verification_code' => '246810'], $headers)->assertOk();
        $user = User::query()->where('public_id', $login->json('data.user.id'))->firstOrFail();

        return [$login->json('data.access_token'), $user];
    }
}
