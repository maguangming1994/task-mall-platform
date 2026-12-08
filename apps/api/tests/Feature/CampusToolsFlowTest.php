<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Campus\Models\Campus;
use App\Modules\ExpressPickup\Models\ExpressPickupRunner;
use App\Modules\Operations\Models\FeatureFlag;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

        $this->withToken($adminToken)->postJson("/api/v1/admin/carpool/trips/{$tripId}/close", ['reason' => '车主临时有事'])
            ->assertOk()->assertJsonPath('data.status', 'closed');

        $this->withToken($thirdToken)->postJson("/api/v1/carpool/trips/{$tripId}/join")
            ->assertUnprocessable()->assertJsonPath('details.errors.trip.0', '该行程已结束，无法报名。');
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
