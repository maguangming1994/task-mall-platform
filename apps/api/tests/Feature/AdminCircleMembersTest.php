<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Circle\Models\Circle;
use App\Modules\Circle\Models\CircleCheckin;
use App\Modules\Circle\Models\CircleMember;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SystemSettingDefinitionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 后台圈子用户列表：筛选、统计、角色调整与移出成员；圈子公告维护。
 */
class AdminCircleMembersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->seed(RbacSeeder::class);
    }

    public function test_admin_can_filter_members_change_role_and_remove_member(): void
    {
        $circle = $this->createCircle();
        $owner = $this->createMember($circle, '圈主同学', CircleMember::ROLE_OWNER, CircleMember::JOINED_VIA_INVITE, CircleMember::STATUS_ACTIVE);
        $this->createMember($circle, '管理员同学', CircleMember::ROLE_ADMIN, CircleMember::JOINED_VIA_BROWSE, CircleMember::STATUS_ACTIVE);
        $codeMember = $this->createMember($circle, '口令小明', CircleMember::ROLE_MEMBER, CircleMember::JOINED_VIA_CODE, CircleMember::STATUS_ACTIVE);
        $this->createMember($circle, '已退小红', CircleMember::ROLE_MEMBER, CircleMember::JOINED_VIA_CODE, CircleMember::STATUS_QUIT);

        [, $token] = $this->loginAdmin();

        // 关键词 + 角色 + 状态 + 来源组合筛选
        $filtered = $this->withToken($token)->getJson(
            '/api/v1/admin/circles/'.$circle->public_id.'/members?keyword=%E5%B0%8F%E6%98%8E&role=member&status=active&joined_via=code',
        )->assertOk()->json('data');
        $this->assertCount(1, $filtered['items']);
        $this->assertSame('口令小明', $filtered['items'][0]['nickname']);
        $this->assertSame(1, $filtered['pagination']['total']);
        $this->assertSame(3, $filtered['stats']['active']);
        $this->assertSame(1, $filtered['stats']['quit']);
        $this->assertSame(1, $filtered['stats']['owners']);
        $this->assertSame(1, $filtered['stats']['admins']);
        $this->assertSame(1, $filtered['stats']['via_code']);

        // 圈主不可被降级
        $this->withToken($token)->putJson(
            '/api/v1/admin/circles/'.$circle->public_id.'/members/'.$owner->public_id.'/role',
            ['role' => CircleMember::ROLE_MEMBER],
        )->assertStatus(422)->assertJsonPath('code', 'CIRCLE_OWNER_TRANSFER_REQUIRED');

        // 圈主不可被移出
        $this->withToken($token)->deleteJson(
            '/api/v1/admin/circles/'.$circle->public_id.'/members/'.$owner->public_id,
        )->assertStatus(422)->assertJsonPath('code', 'CIRCLE_OWNER_CANNOT_BE_REMOVED');

        // 移出普通成员：保留历史关系，更新在圈人数
        $this->withToken($token)->deleteJson(
            '/api/v1/admin/circles/'.$circle->public_id.'/members/'.$codeMember->public_id,
        )->assertOk()->assertJsonPath('data.removed', true);

        $this->assertSame(
            CircleMember::STATUS_QUIT,
            CircleMember::query()->where('circle_id', $circle->id)->where('user_id', $codeMember->id)->value('status'),
        );
        $this->assertSame(2, $circle->refresh()->member_count);
    }

    public function test_admin_can_maintain_circle_announcement(): void
    {
        $circle = $this->createCircle();
        $member = $this->createMember($circle, '公告成员', CircleMember::ROLE_MEMBER, CircleMember::JOINED_VIA_CODE, CircleMember::STATUS_ACTIVE);
        [, $token] = $this->loginAdmin();

        $this->withToken($token)->putJson('/api/v1/admin/circles/'.$circle->public_id, [
            'name' => $circle->name,
            'category' => $circle->category,
            'campus_id' => null,
            'access_mode' => Circle::ACCESS_CODE,
            'join_code' => (string) $circle->join_code,
            'is_published' => true,
            'announcement' => '本周六晚 8 点线上自习室，口令不变。',
        ])->assertOk()->assertJsonPath('data.circle.announcement', '本周六晚 8 点线上自习室，口令不变。');

        $this->assertSame('本周六晚 8 点线上自习室，口令不变。', $circle->refresh()->announcement);
        // 后台改公告同样通知圈成员，并带圈子上下文
        $this->assertDatabaseHas('notification_business_events', [
            'user_id' => $member->id,
            'scene_code' => 'circle_announcement_updated',
        ]);
        $event = DB::table('notification_business_events')
            ->where('user_id', $member->id)
            ->where('scene_code', 'circle_announcement_updated')
            ->first();
        $this->assertSame($circle->public_id, data_get(json_decode((string) $event->data, true), 'circle_id'));

        // 清空公告不打扰成员
        $this->withToken($token)->putJson('/api/v1/admin/circles/'.$circle->public_id, [
            'name' => $circle->name,
            'category' => $circle->category,
            'campus_id' => null,
            'access_mode' => Circle::ACCESS_CODE,
            'join_code' => (string) $circle->join_code,
            'is_published' => true,
            'announcement' => '',
        ])->assertOk();
        $this->assertSame(1, DB::table('notification_business_events')
            ->where('user_id', $member->id)
            ->where('scene_code', 'circle_announcement_updated')
            ->count());
    }

    public function test_admin_can_view_announcement_unread_detail_and_remind(): void
    {
        $circle = $this->createCircle();
        $circle->update(['announcement' => '本周六晚 8 点线上自习室，口令不变。', 'announcement_updated_at' => now()]);
        $owner = $this->createMember($circle, '圈主同学', CircleMember::ROLE_OWNER, CircleMember::JOINED_VIA_INVITE, CircleMember::STATUS_ACTIVE);
        CircleMember::query()
            ->where('circle_id', $circle->id)
            ->where('user_id', $owner->id)
            ->update(['announcement_read_at' => now()]);
        $unreadA = $this->createMember($circle, '未读甲', CircleMember::ROLE_MEMBER, CircleMember::JOINED_VIA_CODE, CircleMember::STATUS_ACTIVE);
        $unreadB = $this->createMember($circle, '未读乙', CircleMember::ROLE_MEMBER, CircleMember::JOINED_VIA_BROWSE, CircleMember::STATUS_ACTIVE);

        [, $token] = $this->loginAdmin();

        $reads = $this->withToken($token)
            ->getJson('/api/v1/admin/circles/'.$circle->public_id.'/announcement-reads')
            ->assertOk()->json('data');
        $this->assertTrue($reads['has_announcement']);
        $this->assertSame(3, $reads['total']);
        $this->assertSame(1, $reads['read_count']);
        $this->assertSame(2, $reads['unread_count']);
        $this->assertEqualsCanonicalizing(
            [$unreadA->public_id, $unreadB->public_id],
            array_column($reads['items'], 'user_id'),
        );

        // 一键提醒：只发给未读成员，重复提醒不会产生重复事件
        $this->withToken($token)
            ->postJson('/api/v1/admin/circles/'.$circle->public_id.'/announcements/remind')
            ->assertOk()->assertJsonPath('data.notified_count', 2);
        $this->assertSame(2, DB::table('notification_business_events')
            ->where('scene_code', 'circle_announcement_reminded')->count());
        $this->withToken($token)
            ->postJson('/api/v1/admin/circles/'.$circle->public_id.'/announcements/remind')
            ->assertOk();
        $this->assertSame(2, DB::table('notification_business_events')
            ->where('scene_code', 'circle_announcement_reminded')->count());

        // 清空公告后没有未读统计，也不能再提醒
        $circle->update(['announcement' => null, 'announcement_updated_at' => null]);
        $empty = $this->withToken($token)
            ->getJson('/api/v1/admin/circles/'.$circle->public_id.'/announcement-reads')
            ->assertOk()->json('data');
        $this->assertFalse($empty['has_announcement']);
        $this->assertSame(0, $empty['unread_count']);
        $this->assertCount(0, $empty['items']);
        $this->withToken($token)
            ->postJson('/api/v1/admin/circles/'.$circle->public_id.'/announcements/remind')
            ->assertStatus(422)->assertJsonPath('code', 'CIRCLE_ANNOUNCEMENT_EMPTY');
    }

    public function test_admin_checkin_report_filters_scopes_and_keeps_private_notes_private(): void
    {
        $this->seed(SystemSettingDefinitionSeeder::class);
        $circle = $this->createCircle();
        $other = Circle::create(['name' => '其他圈', 'category' => 'study', 'is_published' => true]);
        $member = $this->createMember($circle, '小明', 'member', 'code', 'active');
        $base = ['user_id' => $member->id, 'content' => '不公开的学习笔记', 'image_file_ids' => ['private-photo']];
        foreach ([$circle, $other] as $target) {
            CircleCheckin::create($base + ['circle_id' => $target->id, 'checkin_date' => today(), 'reward_points' => 15]);
        }
        CircleCheckin::create($base + ['circle_id' => $circle->id, 'checkin_date' => today()->subDay(), 'reward_points' => 0]);
        $url = '/api/v1/admin/circles/'.$circle->public_id.'/checkins';
        $this->getJson($url)->assertUnauthorized();
        [, $token] = $this->loginAdmin();
        $this->withToken($token)->getJson($url.'?page_size=1')->assertOk()
            ->assertJsonCount(1, 'data.items')->assertJsonPath('data.pagination.total', 2)
            ->assertJsonPath('data.stats.participants', 1)->assertJsonPath('data.stats.points', 15)
            ->assertJsonPath('data.items.0.content', null)->assertJsonMissingPath('data.items.0.image_file_ids')
            ->assertJsonPath('data.reward_points', 15);
        $day = today()->toDateString();
        $this->withToken($token)->getJson($url.'?keyword='.urlencode('小明').'&sync=private&reward=granted&start_date='.$day.'&end_date='.$day)
            ->assertOk()->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.items.0.checkin_date', $day);
        $this->withToken($token)->getJson($url.'?reward=none')->assertOk()
            ->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.stats.points', 0);
        $this->withToken($token)->getJson($url.'?sync=synced')->assertOk()->assertJsonPath('data.pagination.total', 0);
        $this->withToken($token)->getJson($url.'?start_date=2026-05-02&end_date=2026-05-01')->assertStatus(422);
    }

    private function createCircle(): Circle
    {
        return Circle::query()->create([
            'campus_id' => null,
            'access_mode' => Circle::ACCESS_CODE,
            'join_code' => 'ADMINLIST2026',
            'name' => '后台用户列表测试圈',
            'category' => 'study',
            'is_published' => true,
        ]);
    }

    private function createMember(
        Circle $circle,
        string $nickname,
        string $role,
        string $joinedVia,
        string $status,
    ): User {
        $user = User::query()->create(['nickname' => $nickname, 'status' => 'active']);
        CircleMember::query()->create([
            'circle_id' => $circle->id,
            'user_id' => $user->id,
            'role' => $role,
            'joined_via' => $joinedVia,
            'status' => $status,
            'joined_at' => now()->subDays(3),
            'last_active_at' => now()->subHours(2),
        ]);
        $circle->update(['member_count' => $circle->activeMembers()->count()]);

        return $user;
    }

    /**
     * @return array{0: AdminUser, 1: string}
     */
    private function loginAdmin(): array
    {
        $admin = AdminUser::query()->create([
            'account' => 'circle-members-admin',
            'display_name' => '圈子运营管理员',
            'password' => 'StrongPassword123!',
            'status' => 'active',
        ]);
        $admin->roles()->attach(Role::query()->where('code', 'super_admin')->value('id'));
        $login = $this->postJson('/api/v1/admin/auth/login', [
            'account' => 'circle-members-admin',
            'password' => 'StrongPassword123!',
        ])->assertOk();

        return [$admin, $login->json('data.access_token')];
    }
}
