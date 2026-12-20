<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Auth\Models\UserDevice;
use App\Modules\Auth\Models\UserSession;
use App\Modules\Auth\Services\AccessTokenService;
use App\Modules\Operations\Models\FeatureFlag;
use App\Modules\Talent\Models\TalentApplication;
use App\Modules\Talent\Models\TalentProfile;
use App\Modules\Talent\Services\TalentApplicationService;
use App\Modules\Talent\Services\TalentProfileChangeService;
use App\Modules\Talent\Services\TalentQueryService;
use App\Modules\Talent\Services\TalentSelfService;
use App\Modules\Task\Services\TaskClaimService;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SystemSettingDefinitionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TalentLifecycleGovernanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_mcn_publisher_application_requires_organization_and_records_type_after_approval(): void
    {
        $user = $this->user();
        $token = $this->userToken($user);
        FeatureFlag::query()->where('code', 'module_talent')->update(['mode' => 'enabled', 'rollout_percentage' => 100]);

        $this->withToken($token)->withHeaders(['Idempotency-Key' => 'mcn-missing-org-0001'])
            ->postJson('/api/v1/me/talent-publisher/applications', ['applicant_type' => 'mcn'])
            ->assertStatus(422);

        $created = $this->withToken($token)->withHeaders(['Idempotency-Key' => 'mcn-valid-org-0001'])
            ->postJson('/api/v1/me/talent-publisher/applications', [
                'applicant_type' => 'mcn',
                'organization_name' => '某某 MCN',
                'organization_code' => '91350200MA2Y1234XK',
                'contact_name' => '张三',
                'contact_phone' => '13800001111',
                'reason' => '机构达人任务投放。',
            ])
            ->assertCreated()
            ->assertJsonPath('data.applicant_type', 'mcn');

        $adminToken = $this->adminToken('talent-publisher-admin');
        $this->withToken($adminToken)
            ->postJson('/api/v1/admin/talent-publisher-applications/'.$created->json('data.id').'/review', ['decision' => 'approve'])
            ->assertOk()
            ->assertJsonPath('data.applicant_type', 'mcn')
            ->assertJsonPath('data.applicant_type_label', 'MCN 机构');

        $user->refresh();
        $this->assertTrue($user->can_publish_talent_tasks);
        $this->assertSame('mcn', $user->talent_publisher_type);
        $this->assertSame('某某 MCN', $user->talent_publisher_org_name);
    }

    public function test_suspending_talent_syncs_user_flag_audit_and_notification(): void
    {
        $user = $this->user();
        $user->forceFill(['is_talent' => true])->save();
        $profile = $this->profile($user, TalentProfile::STATUS_ACTIVE);

        $adminToken = $this->adminToken('talent-status-admin');
        $this->withToken($adminToken)->postJson('/api/v1/admin/talent/profiles/'.$profile->public_id.'/status', [
            'status' => 'suspended', 'reason' => '发布违规内容。',
        ])->assertOk()->assertJsonPath('data.profile.status', 'suspended');

        $this->assertFalse($user->fresh()->is_talent);
        $this->assertDatabaseHas('operation_logs', [
            'action' => 'talent_profile.suspend',
            'subject_id' => $profile->public_id,
        ]);
        $this->assertDatabaseHas('notifications', [
            'scene_code' => 'talent_profile_suspended',
            'user_id' => $user->id,
        ]);

        $this->withToken($adminToken)->postJson('/api/v1/admin/talent/profiles/'.$profile->public_id.'/status', [
            'status' => 'active', 'reason' => '申诉通过。',
        ])->assertOk();

        $this->assertTrue($user->fresh()->is_talent);
        $this->assertDatabaseHas('operation_logs', [
            'action' => 'talent_profile.resume',
            'subject_id' => $profile->public_id,
        ]);
    }

    public function test_user_can_withdraw_pending_talent_application_only(): void
    {
        $user = $this->user();
        $application = TalentApplication::query()->create([
            'user_id' => $user->id,
            'status' => TalentApplication::STATUS_PENDING,
            'primary_platform_code' => 'douyin',
            'nickname' => '待审核达人',
            'gender' => 'unknown',
            'talent_types' => ['food'],
            'wechat_encrypted' => 'wx_withdraw_001',
            'wechat_hash' => hash('sha256', 'wx_withdraw_001'),
            'phone_encrypted' => '13800002222',
            'phone_hash' => hash('sha256', '13800002222'),
        ]);

        $service = app(TalentApplicationService::class);
        $withdrawn = $service->withdraw($user, $application);
        $this->assertSame(TalentApplication::STATUS_WITHDRAWN, $withdrawn->status);

        $this->expectException(ValidationException::class);
        $service->withdraw($user, $withdrawn->fresh());
    }

    public function test_critical_profile_change_requires_review_before_applying(): void
    {
        // 复核结果会向本人发送站内通知，通知偏好依赖系统配置定义。
        $this->seed(SystemSettingDefinitionSeeder::class);
        $user = $this->user();
        $profile = $this->profile($user, TalentProfile::STATUS_ACTIVE);

        $result = app(TalentSelfService::class)->updateProfile($user, ['display_name' => '新昵称']);
        $this->assertNotNull($result['change_request']);
        $this->assertSame('原昵称', $profile->fresh()->display_name);

        $admin = AdminUser::query()->create([
            'account' => 'talent-review-admin',
            'display_name' => '复核管理员',
            'password' => 'AdminPassword12345!',
        ]);
        app(TalentProfileChangeService::class)->review($admin, $result['change_request'], true, null);

        $this->assertSame('新昵称', $profile->fresh()->display_name);
    }

    public function test_talent_center_exposes_suspended_status_and_hides_management(): void
    {
        $user = $this->user();
        $user->forceFill(['is_talent' => true])->save();
        $this->profile($user, TalentProfile::STATUS_SUSPENDED);

        $center = app(TalentQueryService::class)->talentCenter($user);

        $this->assertSame('suspended', $center['talent_status']);
        $this->assertFalse($center['is_talent']);
        $this->assertFalse($center['can_manage']);
        $this->assertSame([], $center['exclusive_tasks']);
    }

    public function test_admin_reauthorization_and_terminated_history(): void
    {
        $user = $this->user();
        $profile = $this->profile($user, TalentProfile::STATUS_ACTIVE);
        $record = $profile->businessRecords()->create(['title' => 'History']);
        $profile->settlements()->create([
            'business_record_id' => $record->id, 'user_id' => $user->id, 'pricing_mode' => 'fixed',
            'settlement_no' => 'D14', 'amount_cents' => 1200, 'status' => 'credited', 'credited_at' => now(),
        ]);
        $token = $this->adminToken('lifecycle-admin');
        FeatureFlag::query()->updateOrCreate(['code' => 'module_talent'], [
            'mode' => 'enabled', 'platform_modes' => ['h5' => 'enabled'], 'rollout_percentage' => 100,
        ]);
        $url = '/api/v1/admin/talent/profiles/'.$profile->public_id.'/status';
        foreach (['renew' => 'active', 'invalidate' => 'authorization_invalid', 'reauthorize' => 'active', 'terminate' => 'terminated'] as $op => $state) {
            $this->withToken($token)->postJson($url, [
                'operation' => $op, 'reason' => 'verified', 'expires_at' => now()->addMonth()->format('Y-m-d H:i'),
            ])->assertOk()->assertJsonPath('data.profile.claim_status', $state);
            if ($op === 'invalidate') {
                $userToken = $this->userToken($user);
                for ($i = 0; $i < 2; $i++) {
                    $this->withToken($userToken)->postJson('/api/v1/me/talent/reauthorization')->assertOk()
                        ->assertJsonPath('data.profile.reauthorization_pending', true)
                        ->assertJsonPath('data.profile.claim_status', 'authorization_invalid');
                }
            } elseif ($op === 'reauthorize') {
                $this->assertNull($profile->fresh()->reauthorization_requested_at);
            }
            $this->assertDatabaseHas('operation_logs', ['action' => 'talent_profile.'.$op, 'subject_id' => $profile->public_id]);
        }
        $this->withToken($token)->postJson($url, ['operation' => 'reauthorize', 'reason' => 'repeat'])->assertStatus(422);
        $center = app(TalentQueryService::class)->talentCenter($user);
        $this->assertSame('History', $center['cooperations'][0]['title']);
        $this->assertSame(1200, $center['earnings']['total_credited_cents']);
        $this->assertSame('D14', $center['earnings']['items'][0]['settlement_no']);
    }

    private function user(): User
    {
        return User::factory()->create(['status' => 'active', 'phone_verified_at' => now()]);
    }

    public function test_claim_lifecycle_preserves_profile_and_blocks_new_claims(): void
    {
        $user = User::factory()->create(['is_talent' => true]);
        $profile = $this->profile($user, TalentProfile::STATUS_ACTIVE);
        $claims = app(TaskClaimService::class);
        $this->freezeSecond();
        $profile->forceFill(['certification_expires_at' => now()->addDay()])->save();
        $this->assertStringContainsString('将于', $profile->claimNotice());
        $this->assertTrue($claims->talentActive($user));
        foreach (['certification_expires_at', 'authorization_invalidated_at', 'cooperation_terminated_at'] as $field) {
            $profile->forceFill([$field => now()])->save();
            $this->assertNotNull($profile->claimNotice());
            $this->assertFalse($claims->talentActive($user));
            $this->assertSame(TalentProfile::STATUS_ACTIVE, $profile->fresh()->status);
            $profile->forceFill([$field => null])->save();
            $this->assertTrue($claims->talentActive($user));
        }
    }

    private function profile(User $user, string $status): TalentProfile
    {
        return TalentProfile::query()->create([
            'user_id' => $user->id,
            'source' => 'application',
            'display_name' => '原昵称',
            'gender' => 'unknown',
            'primary_platform_code' => 'douyin',
            'status' => $status,
        ]);
    }

    private function userToken(User $user): string
    {
        $device = UserDevice::query()->create([
            'user_id' => $user->id,
            'device_fingerprint_hash' => hash('sha256', 'talent-governance-device-'.$user->id),
            'client_platform' => 'h5-browser',
            'last_active_at' => now(),
        ]);
        $session = UserSession::query()->create([
            'user_id' => $user->id,
            'user_device_id' => $device->id,
            'refresh_token_hash' => hash('sha256', 'talent-governance-refresh-'.Str::ulid()),
            'issued_at' => now(),
            'expires_at' => now()->addDay(),
        ]);

        return app(AccessTokenService::class)->issue($user, $session)['token'];
    }

    private function adminToken(string $account): string
    {
        $this->seed(RbacSeeder::class);
        $this->seed(SystemSettingDefinitionSeeder::class);
        $admin = AdminUser::query()->create(['account' => $account, 'display_name' => $account, 'password' => 'AdminPassword12345!']);
        $admin->roles()->attach(Role::query()->where('code', 'super_admin')->value('id'));

        return $this->postJson('/api/v1/admin/auth/login', ['account' => $account, 'password' => 'AdminPassword12345!'])->assertOk()->json('data.access_token');
    }
}
