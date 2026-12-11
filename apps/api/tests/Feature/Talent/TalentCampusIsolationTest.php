<?php

namespace Tests\Feature\Talent;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Auth\Models\UserDevice;
use App\Modules\Auth\Models\UserSession;
use App\Modules\Auth\Services\AccessTokenService;
use App\Modules\Auth\Services\PhoneVerificationService;
use App\Modules\Campus\Models\Campus;
use App\Modules\Identity\Models\UserIdentityVerification;
use App\Modules\Operations\Models\FeatureFlag;
use App\Modules\Talent\Models\TalentGrowthLog;
use App\Modules\Talent\Models\TalentProfile;
use App\Modules\Talent\Models\TalentProfileChangeRequest;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Str;
use Tests\TestCase;

class TalentCampusIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Campus $campusA;

    private Campus $campusB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->seed(DatabaseSeeder::class);
        FeatureFlag::query()->updateOrCreate(
            ['code' => 'module_talent'],
            ['mode' => 'enabled', 'rollout_percentage' => 100],
        );
        $this->campusA = Campus::query()->firstOrFail();
        $this->campusB = Campus::query()->create(['code' => 'talent-campus-b', 'name' => '达人隔离测试校', 'status' => 'active']);
    }

    public function test_campus_agent_cannot_see_or_review_other_campus_talent(): void
    {
        [, $userToken] = $this->makeUser('13900003001', $this->campusA);
        $applicationId = $this->withToken($userToken)->postJson('/api/v1/me/talent/applications', $this->payload())
            ->assertCreated()
            ->json('data.application.id');

        $agent = AdminUser::query()->create([
            'account' => 'talent-campus-agent',
            'display_name' => '达人校区代理',
            'password' => 'StrongPassword123!',
            'status' => 'active',
        ]);
        $agent->roles()->attach(Role::query()->where('code', 'campus_agent')->value('id'));
        $agent->campuses()->attach($this->campusB->id, ['is_primary' => true]);
        $token = $this->postJson('/api/v1/admin/auth/login', [
            'account' => 'talent-campus-agent',
            'password' => 'StrongPassword123!',
        ])->assertOk()->json('data.access_token');

        $this->withToken($token)
            ->withHeader('X-Campus-Id', $this->campusB->public_id)
            ->getJson('/api/v1/admin/talent/applications?status=pending')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 0);

        $this->withToken($token)
            ->withHeader('X-Campus-Id', $this->campusA->public_id)
            ->postJson("/api/v1/admin/talent/applications/{$applicationId}/review", ['decision' => 'approve'])
            ->assertStatus(403);
    }

    public function test_campus_talent_level_stats_and_growth_logs_do_not_leak_other_campus(): void
    {
        $user = User::factory()->create(['campus_id' => $this->campusA->id, 'status' => 'active']);
        $profile = TalentProfile::query()->create([
            'user_id' => $user->id,
            'campus_id' => $this->campusA->id,
            'display_name' => 'A 校达人',
            'primary_platform_code' => 'xiaohongshu',
            'status' => 'active',
            'level_code' => 'L4',
            'level_updated_at' => now(),
        ]);
        TalentGrowthLog::query()->create([
            'talent_profile_id' => $profile->id,
            'source_type' => 'manual',
            'source_id' => 1,
            'score_delta' => 100,
            'growth_score_after' => 100,
            'level_code_after' => 'L4',
            'remark' => '跨校区统计测试',
        ]);

        $agent = AdminUser::query()->create([
            'account' => 'talent-stats-campus-agent',
            'display_name' => '达人统计校区代理',
            'password' => 'StrongPassword123!',
            'status' => 'active',
        ]);
        $agent->roles()->attach(Role::query()->where('code', 'campus_agent')->value('id'));
        $agent->campuses()->attach($this->campusB->id, ['is_primary' => true]);
        $token = $this->postJson('/api/v1/admin/auth/login', [
            'account' => 'talent-stats-campus-agent',
            'password' => 'StrongPassword123!',
        ])->assertOk()->json('data.access_token');

        $this->withToken($token)
            ->withHeader('X-Campus-Id', $this->campusB->public_id)
            ->getJson('/api/v1/admin/talent/levels')
            ->assertOk()
            ->assertJsonPath('data.stats.total', 0)
            ->assertJsonPath('data.stats.level_4_plus', 0)
            ->assertJsonPath('data.stats.upgraded_this_month', 0);

        $this->withToken($token)
            ->withHeader('X-Campus-Id', $this->campusB->public_id)
            ->getJson('/api/v1/admin/talent/growth-logs')
            ->assertOk()
            ->assertJsonCount(0, 'data.items');
    }

    public function test_campus_agent_cannot_review_other_campus_profile_change(): void
    {
        $user = User::factory()->create(['campus_id' => $this->campusA->id, 'status' => 'active']);
        $profile = TalentProfile::query()->create([
            'user_id' => $user->id,
            'campus_id' => $this->campusA->id,
            'display_name' => 'A 校达人',
            'primary_platform_code' => 'xiaohongshu',
            'status' => 'active',
            'level_code' => 'L1',
        ]);
        $change = TalentProfileChangeRequest::query()->create([
            'talent_profile_id' => $profile->id,
            'user_id' => $user->id,
            'campus_id' => $this->campusA->id,
            'status' => TalentProfileChangeRequest::STATUS_PENDING,
            'changes' => ['display_name' => '改名后的达人'],
            'reason' => '测试跨校区审核',
        ]);

        $agent = AdminUser::query()->create([
            'account' => 'talent-change-campus-agent',
            'display_name' => '资料变更校区代理',
            'password' => 'StrongPassword123!',
            'status' => 'active',
        ]);
        $agent->roles()->attach(Role::query()->where('code', 'campus_agent')->value('id'));
        $agent->campuses()->attach($this->campusB->id, ['is_primary' => true]);
        $token = $this->postJson('/api/v1/admin/auth/login', [
            'account' => 'talent-change-campus-agent',
            'password' => 'StrongPassword123!',
        ])->assertOk()->json('data.access_token');

        $this->withToken($token)
            ->withHeader('X-Campus-Id', $this->campusB->public_id)
            ->postJson('/api/v1/admin/talent/profile-change-requests/'.$change->public_id.'/review', [
                'decision' => 'approve',
            ])
            ->assertStatus(403);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        $phone = '13900003999';
        app(PhoneVerificationService::class)->issue($phone, 'talent_apply');

        return [
            'primary_platform_code' => 'xiaohongshu',
            'nickname' => '校区达人',
            'gender' => 'female',
            'talent_types' => ['campus_life'],
            'wechat' => 'campus_talent',
            'phone' => $phone,
            'phone_verification_code' => (string) config('auth_tokens.phone_verification.development_code'),
            'accounts' => [[
                'platform_code' => 'xiaohongshu',
                'account_id' => 'xh-campus-001',
                'follower_count' => 1000,
            ]],
        ];
    }

    /**
     * @return array{0: User, 1: string}
     */
    private function makeUser(string $phone, Campus $campus): array
    {
        $user = new User;
        $user->forceFill([
            'public_id' => (string) Str::ulid(),
            'nickname' => '校区达人测试',
            'phone' => $phone,
            'phone_hash' => hash('sha256', $phone),
            'phone_verified_at' => now(),
            'campus_id' => $campus->id,
            'status' => 'active',
            'grade_year' => 2025,
            'major' => '网络与新媒体',
        ])->save();

        UserIdentityVerification::query()->create([
            'user_id' => $user->id,
            'provider' => 'aliyun',
            'status' => 'verified',
            'real_name_masked' => '张**',
            'identity_number_masked' => '330***********1234',
            'identity_number_hash' => hash('sha256', 'talent-campus-identity-'.$phone),
            'verified_at' => now(),
        ]);

        $device = UserDevice::query()->create([
            'user_id' => $user->id,
            'device_fingerprint_hash' => hash('sha256', 'talent-campus-device-'.$phone),
            'client_platform' => 'h5-browser',
            'last_active_at' => now(),
        ]);
        $session = UserSession::query()->create([
            'user_id' => $user->id,
            'user_device_id' => $device->id,
            'refresh_token_hash' => hash('sha256', 'talent-campus-refresh-'.$phone),
            'issued_at' => now(),
            'expires_at' => now()->addDay(),
        ]);

        return [$user, app(AccessTokenService::class)->issue($user, $session)['token']];
    }
}
