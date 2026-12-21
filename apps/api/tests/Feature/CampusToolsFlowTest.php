<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Campus\Models\Campus;
use App\Modules\Carpool\Models\CarpoolSignup;
use App\Modules\Carpool\Models\CarpoolTrip;
use App\Modules\ExpressPickup\Models\ExpressPickupRunner;
use App\Modules\Notification\Models\Notification;
use App\Modules\Operations\Models\FeatureFlag;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class CampusToolsFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_campus_calendar_is_published_per_campus_and_week_meta_is_returned(): void
    {
        $adminToken = $this->adminToken('calendar-admin');
        $campus = $this->seedCampus();
        [$userToken] = $this->phoneLogin('13800139001');

        $created = $this->withToken($adminToken)->postJson('/api/v1/admin/campus-calendar', [
            'campus_id' => $campus->id,
            'title' => '期末考试周',
            'type' => 'exam',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(5)->toDateString(),
            'semester' => '2026 秋季学期',
            'week_no' => 16,
            'location' => '教学楼 A 区',
            'is_published' => true,
            'sort_order' => 10,
        ])->assertCreated()->assertJsonPath('data.event.title', '期末考试周');
        $eventId = $created->json('data.event.id');

        $this->withToken($adminToken)->postJson('/api/v1/admin/campus-calendar', [
            'campus_id' => null,
            'title' => '开学季',
            'type' => 'semester',
            'start_date' => now()->subDays(3)->toDateString(),
            'semester' => '2026 秋季学期',
            'is_published' => true,
        ])->assertCreated();

        $this->withToken($userToken)->getJson('/api/v1/campus-calendar?month='.now()->format('Y-m'))
            ->assertOk()
            ->assertJsonPath('data.items.0.title', '开学季')
            ->assertJsonPath('data.items.1.title', '期末考试周')
            ->assertJsonPath('data.meta.current_week', 1)
            ->assertJsonPath('data.meta.semester', '2026 秋季学期');

        $this->withHeaders(['Authorization' => ''])->getJson('/api/v1/campus-calendar?month='.now()->format('Y-m'))
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.title', '开学季');

        $this->withToken($adminToken)->putJson("/api/v1/admin/campus-calendar/{$eventId}", ['is_published' => false])
            ->assertOk()->assertJsonPath('data.event.is_published', false);

        $this->withToken($userToken)->getJson('/api/v1/campus-calendar?month='.now()->format('Y-m'))
            ->assertOk()
            ->assertJsonCount(1, 'data.items');
    }

    public function test_calendar_reminders_are_personal_rescheduled_and_sent_once(): void
    {
        $this->travelTo(now()->startOfDay()->setTime(14, 0));
        $campus = $this->seedCampus();
        [$token, $user] = $this->phoneLogin('13800139081');
        [$other] = $this->phoneLogin('13800139082');
        $admin = $this->adminToken('calendar-reminder-admin');
        $id = $this->withToken($admin)->postJson('/api/v1/admin/campus-calendar', [
            'campus_id' => $campus->id, 'title' => '校园迎新晚会', 'type' => 'activity',
            'start_date' => today()->toDateString(), 'is_published' => true,
        ])->assertCreated()->json('data.event.id');
        $path = '/api/v1/campus-calendar/'.$id;
        $adminPath = '/api/v1/admin/campus-calendar/'.$id;
        $this->withHeaders(['Authorization' => ''])->getJson($path)->assertNotFound();
        $this->withToken($token)->putJson($path.'/reminder', ['minutes' => 15])->assertUnprocessable();
        $this->withToken($admin)->putJson($adminPath, ['start_time' => '15:00'])->assertOk();
        $this->withToken($token)->getJson($path)->assertOk()->assertJsonPath('data.event.start_time', '15:00');
        $this->putJson($path.'/reminder', ['minutes' => 17])->assertUnprocessable();
        $this->putJson($path.'/reminder', ['minutes' => 30])->assertOk();
        $this->getJson($path)->assertJsonPath('data.reminder_minutes', 30);
        $this->withToken($other)->getJson($path)->assertJsonPath('data.reminder_minutes', 0);
        $this->withToken($token)->putJson($path.'/reminder', ['minutes' => 0])->assertOk();
        $this->assertDatabaseCount('campus_calendar_reminders', 0);
        $this->putJson($path.'/reminder', ['minutes' => 15])->assertOk();
        $this->putJson($path.'/reminder', ['minutes' => 30])->assertOk();
        $this->assertDatabaseCount('campus_calendar_reminders', 1);
        $this->withToken($admin)->putJson($adminPath, ['start_time' => '15:10'])->assertOk();
        $this->travel(31)->minutes();
        $this->artisan('calendar:send-reminders')->assertSuccessful();
        $this->assertDatabaseCount('campus_calendar_reminders', 1);
        $this->travel(9)->minutes();
        $this->artisan('calendar:send-reminders')->assertSuccessful();
        $this->artisan('calendar:send-reminders')->assertSuccessful();
        $this->assertDatabaseCount('campus_calendar_reminders', 0);
        $this->assertSame(1, Notification::query()
            ->where('user_id', $user->id)->where('scene_code', 'campus_calendar_reminder')->count());
    }

    public function test_calendar_rejects_elapsed_reminders_and_clears_unpublished_events(): void
    {
        $this->travelTo(now()->startOfDay()->setTime(23, 10));
        $this->seedCampus();
        [$token] = $this->phoneLogin('13800139083');
        $admin = $this->adminToken('calendar-unpublish-admin');
        $id = $this->withToken($admin)->postJson('/api/v1/admin/campus-calendar', [
            'title' => '跨日活动', 'type' => 'activity',
            'start_date' => today()->addDay()->toDateString(), 'start_time' => '00:20',
            'is_published' => true,
        ])->assertCreated()->json('data.event.id');
        $path = '/api/v1/campus-calendar/'.$id;
        $this->withHeaders(['Authorization' => ''])->putJson($path.'/reminder', ['minutes' => 60])->assertUnauthorized();
        $this->withToken($token)->putJson($path.'/reminder', ['minutes' => 60])->assertOk();
        $this->travel(11)->minutes();
        $this->putJson($path.'/reminder', ['minutes' => 60])->assertUnprocessable();
        $this->putJson($path.'/reminder', ['minutes' => 30])->assertOk();
        $this->withToken($admin)->putJson('/api/v1/admin/campus-calendar/'.$id, ['is_published' => false])->assertOk();
        $this->assertDatabaseCount('campus_calendar_reminders', 0);
        $this->withToken($token)->getJson($path)->assertNotFound();
        $this->putJson($path.'/reminder', ['minutes' => 15])->assertNotFound();
    }

    public function test_carpool_publish_join_full_leave_and_admin_close_flow(): void
    {
        [$creatorToken] = $this->phoneLogin('13800139002');
        [$joinerToken] = $this->phoneLogin('13800139003');
        [$thirdToken] = $this->phoneLogin('13800139004');
        $adminToken = $this->adminToken('carpool-admin');

        $tripId = $this->withToken($creatorToken)->postJson('/api/v1/carpool/trips', [
            'origin' => '东校区南门',
            'destination' => '高铁站',
            'depart_at' => now()->addDay()->toIso8601String(),
            'seats_total' => 2,
            'price_per_person' => 15.5,
            'vehicle_type' => '轿车',
            'contact_note' => '提前十分钟集合',
        ])->assertCreated()
            ->assertJsonPath('data.seats_taken', 1)
            ->assertJsonPath('data.joined_by_me', true)
            ->assertJsonPath('data.is_mine', true)
            ->json('data.id');

        $this->withToken($joinerToken)->getJson('/api/v1/carpool/trips?date='.now()->addDay()->toDateString())
            ->assertOk()->assertJsonPath('data.items.0.id', $tripId)
            ->assertJsonPath('data.items.0.joined_by_me', false);

        $this->withToken($joinerToken)->postJson("/api/v1/carpool/trips/{$tripId}/join")
            ->assertOk()->assertJsonPath('data.seats_taken', 2)
            ->assertJsonPath('data.status', 'full')
            ->assertJsonPath('data.joined_by_me', true);

        $this->withToken($joinerToken)->postJson("/api/v1/carpool/trips/{$tripId}/join")
            ->assertOk()->assertJsonPath('data.seats_taken', 2);

        $this->withToken($thirdToken)->postJson("/api/v1/carpool/trips/{$tripId}/join")
            ->assertUnprocessable()->assertJsonPath('details.errors.trip.0', '座位已满，无法报名。');

        $this->withToken($joinerToken)->deleteJson("/api/v1/carpool/trips/{$tripId}/join")
            ->assertOk()->assertJsonPath('data.seats_taken', 1)
            ->assertJsonPath('data.status', 'open');

        $this->withToken($joinerToken)->postJson("/api/v1/carpool/trips/{$tripId}/cancel")
            ->assertForbidden();

        $this->withToken($adminToken)->getJson('/api/v1/admin/carpool/trips')
            ->assertOk()->assertJsonPath('data.items.0.id', $tripId);

        $close = "/api/v1/admin/carpool/trips/{$tripId}/close";
        $this->withToken($adminToken)->postJson($close, ['reason' => ' '])->assertUnprocessable();
        $this->withToken($adminToken)->postJson($close, ['reason' => '异常', 'expected_seats' => 2])->assertUnprocessable();
        $this->withToken($adminToken)->postJson($close, ['reason' => '车主临时有事', 'expected_status' => 'open', 'expected_seats' => 1])
            ->assertOk()->assertJsonPath('data.status', 'closed');
        $this->withToken($adminToken)->postJson($close, ['reason' => '重复'])->assertUnprocessable();
        $this->assertDatabaseHas('operation_logs', ['action' => 'carpool.trip.close', 'reason' => '车主临时有事']);

        $this->withToken($thirdToken)->postJson("/api/v1/carpool/trips/{$tripId}/join")
            ->assertUnprocessable()->assertJsonPath('details.errors.trip.0', '该行程已结束，无法报名。');
    }

    public function test_carpool_share_link_privacy_and_cancelled_state(): void
    {
        [$creatorToken] = $this->phoneLogin('13800139031');
        [$joinerToken] = $this->phoneLogin('13800139032');
        [$visitorToken] = $this->phoneLogin('13800139033');

        $tripId = $this->withToken($creatorToken)->postJson('/api/v1/carpool/trips', [
            'origin' => '东校区南门',
            'destination' => '高铁站',
            'depart_at' => now()->addDay()->toIso8601String(),
            'seats_total' => 3,
            'price_per_person' => 12,
            'vehicle_type' => '轿车',
            'contact_note' => '提前十分钟集合',
        ])->assertCreated()->json('data.id');

        // 分享链接回跳：游客打开同一行程（带本校区头），只能看到行程本身，成员与集合方式隐藏。
        $campus = Campus::query()->where('code', 'test-campus')->firstOrFail();
        $this->flushHeaders();
        $this->withHeaders(['X-Campus-Id' => $campus->public_id])
            ->getJson('/api/v1/carpool/trips/'.$tripId)
            ->assertOk()
            ->assertJsonPath('data.id', $tripId)
            ->assertJsonPath('data.contact_note', null)
            ->assertJsonCount(0, 'data.participants')
            ->assertJsonPath('data.can_join', true);

        // 已登录但未报名：同样不返回成员和联系方式。
        $this->withToken($visitorToken)->getJson('/api/v1/carpool/trips/'.$tripId)
            ->assertOk()
            ->assertJsonPath('data.contact_note', null)
            ->assertJsonCount(0, 'data.participants');

        $this->withToken($joinerToken)->postJson("/api/v1/carpool/trips/{$tripId}/join")
            ->assertOk()
            ->assertJsonPath('data.joined_by_me', true)
            ->assertJsonPath('data.seats_taken', 2);

        $this->withToken($joinerToken)->getJson('/api/v1/carpool/trips/'.$tripId)
            ->assertOk()
            ->assertJsonPath('data.contact_note', '提前十分钟集合')
            ->assertJsonCount(2, 'data.participants');

        // 备注只对发起人本人和该成员可见。
        $tripDatabaseId = CarpoolTrip::query()->where('public_id', $tripId)->value('id');
        $signups = CarpoolSignup::query()->where('trip_id', $tripDatabaseId)->orderBy('id')->get();
        $signups[0]->update(['remark' => '带一把伞']);
        $signups[1]->update(['remark' => '东门等']);

        $this->withToken($joinerToken)->getJson('/api/v1/carpool/trips/'.$tripId)
            ->assertOk()
            ->assertJsonPath('data.participants.0.remark', null)
            ->assertJsonPath('data.participants.1.remark', '东门等');

        $this->withToken($creatorToken)->getJson('/api/v1/carpool/trips/'.$tripId)
            ->assertOk()
            ->assertJsonPath('data.participants.0.remark', '带一把伞')
            ->assertJsonPath('data.participants.1.remark', '东门等');

        // 发起人取消后，已报名成员仍能看到取消状态与成员信息，游客只看到已取消。
        $this->withToken($creatorToken)->postJson("/api/v1/carpool/trips/{$tripId}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->flushHeaders();
        $this->withHeaders(['X-Campus-Id' => $campus->public_id])
            ->getJson('/api/v1/carpool/trips/'.$tripId)
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.contact_note', null)
            ->assertJsonCount(0, 'data.participants');

        $this->withToken($joinerToken)->getJson('/api/v1/carpool/trips/'.$tripId)
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.contact_note', '提前十分钟集合')
            ->assertJsonCount(2, 'data.participants');

        $this->withToken($visitorToken)->postJson("/api/v1/carpool/trips/{$tripId}/join")
            ->assertUnprocessable()
            ->assertJsonPath('details.errors.trip.0', '该行程已结束，无法报名。');
    }

    #[TestWith(['completed'])]
    #[TestWith(['closed'])]
    #[TestWith(['cancelled'])]
    public function test_finished_trips_cannot_be_reopened_by_stale_actions(string $status): void
    {
        [$owner] = $this->phoneLogin('13800139056');
        [$passenger] = $this->phoneLogin('13800139057');
        $tripId = $this->withToken($owner)->postJson('/api/v1/carpool/trips', [
            'origin' => '东校区', 'destination' => '车站', 'depart_at' => now()->addDay()->toIso8601String(),
            'seats_total' => 2, 'vehicle_type' => '轿车',
        ])->assertCreated()->json('data.id');
        $path = '/api/v1/carpool/trips/'.$tripId;
        $this->withToken($passenger)->postJson($path.'/join')->assertOk();
        $trip = CarpoolTrip::where('public_id', $tripId)->firstOrFail();
        $trip->update(['status' => $status]);
        $this->withToken($passenger)->deleteJson($path.'/join')->assertUnprocessable();
        $response = $this->withToken($owner)->postJson($path.'/cancel');
        $status === 'cancelled' ? $response->assertOk() : $response->assertUnprocessable();
        $this->assertSame($status, $trip->fresh()->status);
        $this->assertSame(2, $trip->joinedSignups()->count());
    }

    public function test_carpool_guest_detail_is_isolated_by_request_campus(): void
    {
        [$creatorToken] = $this->phoneLogin('13800139051');
        $campus = Campus::query()->where('code', 'test-campus')->firstOrFail();

        $tripId = $this->withToken($creatorToken)->postJson('/api/v1/carpool/trips', [
            'origin' => '东校区南门',
            'destination' => '高铁站',
            'depart_at' => now()->addDay()->toIso8601String(),
            'seats_total' => 3,
            'price_per_person' => 12,
        ])->assertCreated()->json('data.id');

        // 同校区游客可以打开分享链接。
        $this->flushHeaders();
        $this->withHeaders(['X-Campus-Id' => $campus->public_id])
            ->getJson('/api/v1/carpool/trips/'.$tripId)
            ->assertOk()
            ->assertJsonPath('data.id', $tripId);

        // 异校区游客按不存在处理，避免分享链接跨校区泄露行程。
        $other = Campus::query()->create([
            'code' => 'carpool-other-campus',
            'name' => '拼车第二校区',
            'status' => 'active',
            'catalog_type' => 'manual',
            'catalog_status' => 'manual',
        ]);
        $this->flushHeaders();
        $this->withHeaders(['X-Campus-Id' => $other->public_id])
            ->getJson('/api/v1/carpool/trips/'.$tripId)
            ->assertNotFound();

        // 缺少校区上下文同样不可见。
        $this->flushHeaders();
        $this->getJson('/api/v1/carpool/trips/'.$tripId)->assertNotFound();

        // 已登录用户仍按自身绑定校区访问，不受游客规则影响。
        $this->withToken($creatorToken)->getJson('/api/v1/carpool/trips/'.$tripId)->assertOk();
    }

    public function test_circle_list_join_leave_and_members(): void
    {
        [$userToken, $user] = $this->phoneLogin('13800139005');
        $adminToken = $this->adminToken('circle-admin');
        $campus = $this->seedCampus();

        $circleId = $this->withToken($adminToken)->postJson('/api/v1/admin/circles', [
            'campus_id' => $campus->id,
            'name' => '考研自习圈',
            'description' => '每天打卡，共享自习室信息。',
            'category' => 'study',
            'is_published' => true,
            'sort_order' => 20,
        ])->assertCreated()->assertJsonPath('data.circle.name', '考研自习圈')->json('data.circle.id');

        $this->withToken($userToken)->getJson('/api/v1/circles')
            ->assertOk()->assertJsonPath('data.items.0.id', $circleId)
            ->assertJsonPath('data.items.0.joined_by_me', false);

        $this->withToken($userToken)->postJson("/api/v1/circles/{$circleId}/join")
            ->assertOk()->assertJsonPath('data.joined_by_me', true)
            ->assertJsonPath('data.member_count', 1);

        $this->withToken($userToken)->postJson("/api/v1/circles/{$circleId}/join")
            ->assertOk()->assertJsonPath('data.member_count', 1);

        $this->withToken($userToken)->getJson("/api/v1/circles/{$circleId}/members")
            ->assertOk()->assertJsonPath('data.items.0.nickname', $user->nickname)
            ->assertJsonPath('data.pagination.total', 1);

        $this->withToken($adminToken)->getJson('/api/v1/admin/circles')
            ->assertOk()->assertJsonPath('data.items.0.member_count', 1);

        $this->withToken($userToken)->deleteJson("/api/v1/circles/{$circleId}/join")
            ->assertOk()->assertJsonPath('data.joined_by_me', false)
            ->assertJsonPath('data.member_count', 0);

        $this->withToken($userToken)->getJson('/api/v1/circles?scope=joined')
            ->assertOk()->assertJsonCount(0, 'data.items');
    }

    public function test_rider_application_submit_reject_resubmit_and_approve_flow(): void
    {
        [$userToken, $riderUser] = $this->phoneLogin('13800139006');
        $adminToken = $this->adminToken('rider-admin');

        $this->withToken($userToken)->getJson('/api/v1/me/rider-application')
            ->assertOk()->assertJsonPath('data.application', null)
            ->assertJsonPath('data.can_take_orders', false);

        $payload = [
            'real_name' => '王同学',
            'phone' => '13800139006',
            'student_no' => '2026010101',
            'id_card_no' => '110101200401011234',
            'id_card_front_url' => 'https://cdn.example.com/id-front.jpg',
            'id_card_back_url' => 'https://cdn.example.com/id-back.jpg',
            'student_card_url' => 'https://cdn.example.com/student-card.jpg',
        ];

        $this->withToken($userToken)->postJson('/api/v1/me/rider-application', $payload)
            ->assertCreated()->assertJsonPath('data.application.status', 'pending')
            ->assertJsonPath('data.application.id_card_no', '1101**********1234');

        $this->withToken($userToken)->postJson('/api/v1/me/rider-application', $payload)
            ->assertUnprocessable()->assertJsonPath('details.errors.application.0', '申请正在审核中，请耐心等待。');

        $applicationId = $this->withToken($adminToken)->getJson('/api/v1/admin/rider-applications?status=pending')
            ->assertOk()->assertJsonPath('data.counts.pending', 1)
            ->assertJsonPath('data.items.0.student_no', '2026010101')
            ->json('data.items.0.id');

        $this->withToken($adminToken)->postJson("/api/v1/admin/rider-applications/{$applicationId}/review", [
            'decision' => 'reject',
        ])->assertUnprocessable();

        $this->withToken($adminToken)->postJson("/api/v1/admin/rider-applications/{$applicationId}/review", [
            'decision' => 'reject',
            'note' => '学生证照片不清晰，请重新上传。',
        ])->assertOk()->assertJsonPath('data.application.status', 'rejected');

        $this->withToken($userToken)->postJson('/api/v1/me/rider-application', $payload)
            ->assertCreated()->assertJsonPath('data.application.status', 'pending');

        $this->withToken($adminToken)->postJson("/api/v1/admin/rider-applications/{$applicationId}/review", [
            'decision' => 'approve',
            'note' => '资料齐全，审核通过。',
        ])->assertOk()->assertJsonPath('data.application.status', 'approved');

        $this->withToken($userToken)->getJson('/api/v1/me/rider-application')
            ->assertOk()->assertJsonPath('data.application.status', 'approved')
            ->assertJsonPath('data.can_take_orders', true);

        $runner = ExpressPickupRunner::query()->where('user_id', $riderUser->id)->first();
        $this->assertNotNull($runner);
        $this->assertSame('active', $runner->status);
        $campusId = $riderUser->campus_id;
        $this->assertEquals($campusId, $runner->campus_id);
        $check = function (?string $status, bool $other = false) use ($userToken): void {
            $this->withToken($userToken)->getJson('/api/v1/me/rider-application')->assertOk()
                ->assertJsonPath('data.can_take_orders', $status === 'active')
                ->assertJsonPath('data.other_campus', $other)
                ->assertJsonPath('data.runner_status', $status);
            $profile = $this->getJson('/api/v1/express-pickup/runners/me')->assertOk();
            $this->assertSame($status, $profile->json('data.runner.status'));
            $this->getJson('/api/v1/express-pickup/runner/orders')->assertStatus($status === 'active' ? 200 : 422);
        };
        $check('active');
        $review = "/api/v1/admin/rider-applications/$applicationId/review";
        $runnerReview = "/api/v1/admin/express-pickup/runners/{$runner->public_id}/review";
        $this->withToken($adminToken)->postJson($runnerReview, ['status' => 'suspended', 'reason' => '待复核'])->assertOk();
        $check('suspended');
        $this->withToken($adminToken)->postJson($review, ['decision' => 'approve'])->assertUnprocessable();
        $check('suspended');
        $this->withToken($adminToken)->postJson($runnerReview, ['status' => 'active'])->assertOk();
        $check('active');
        $other = Campus::create(['code' => 'second-campus', 'name' => '第二校区', 'status' => 'active',
            'catalog_type' => 'manual', 'catalog_status' => 'manual']);
        $riderUser->forceFill(['campus_id' => $other->id])->save();
        $check(null, true);
        $riderUser->forceFill(['campus_id' => $campusId])->save();
        $check('active');
        $this->withToken($adminToken)->postJson($review, ['decision' => 'reject', 'note' => '撤销认证'])->assertOk();
        $check('rejected');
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
    private function phoneLogin(string $phone): array
    {
        $headers = ['X-Client-Platform' => 'h5-browser', 'X-Device-Id' => 'campus-tools-'.$phone];
        $this->postJson('/api/v1/auth/phone/verification-codes', ['phone' => $phone, 'purpose' => 'login'], $headers)->assertAccepted();
        $login = $this->postJson('/api/v1/auth/phone/login', ['phone' => $phone, 'verification_code' => '246810'], $headers)->assertOk();
        $user = User::query()->where('public_id', $login->json('data.user.id'))->firstOrFail();
        $this->bindTestCampus($user);

        return [$login->json('data.access_token'), $user];
    }

    public function test_new_campus_modules_can_be_switched_off_independently(): void
    {
        $this->seedCampus();
        [$token] = $this->phoneLogin('13800139011');

        $modules = [
            'module_carpool' => '/api/v1/carpool/trips',
            'module_circle' => '/api/v1/circles',
            'module_campus_calendar' => '/api/v1/campus-calendar',
            'module_rider' => '/api/v1/me/rider-application',
        ];

        foreach ($modules as $code => $url) {
            FeatureFlag::query()->where('code', $code)->update([
                'mode' => 'disabled',
                'rollout_percentage' => 0,
                'platform_modes' => ['h5' => 'inherit', 'wechat-mini' => 'inherit'],
            ]);

            $this->withToken($token)->getJson($url)
                ->assertForbidden()
                ->assertJsonPath('code', 'MODULE_DISABLED')
                ->assertJsonPath('details.module', $code);

            FeatureFlag::query()->where('code', $code)->update([
                'mode' => 'enabled',
                'rollout_percentage' => 100,
                'platform_modes' => ['h5' => 'inherit', 'wechat-mini' => 'inherit'],
            ]);

            $this->withToken($token)->getJson($url)->assertOk();
        }
    }
}
