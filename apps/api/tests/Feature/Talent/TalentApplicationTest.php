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
use App\Modules\Talent\Models\TalentAccount;
use App\Modules\Talent\Models\TalentProfile;
use App\Modules\Talent\Services\TalentLevelService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Str;
use Tests\TestCase;

class TalentApplicationTest extends TestCase
{
    use RefreshDatabase;

    private Campus $campus;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->seed(DatabaseSeeder::class);
        FeatureFlag::query()->updateOrCreate(
            ['code' => 'module_talent'],
            ['mode' => 'enabled', 'rollout_percentage' => 100],
        );
        $this->campus = Campus::query()->firstOrFail();
    }

    public function test_application_requires_verified_identity(): void
    {
        [$user, $token] = $this->makeUser('13900001001', false);

        $this->withToken($token)->postJson('/api/v1/me/talent/applications', $this->payload())
            ->assertStatus(422)
            ->assertJsonPath('details.errors.real_name.0', '请先完成实名认证后再申请。');
    }

    public function test_apply_approve_generates_profile_and_talent_identity(): void
    {
        [$user, $token] = $this->makeUser('13900001002', true);
        [, $adminToken] = $this->loginAdmin();

        $created = $this->withToken($token)->postJson('/api/v1/me/talent/applications', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.application.status', 'pending')
            ->assertJsonPath('data.application.phone_verified', true)
            ->assertJsonPath('data.application.accounts.0.account_id', 'xh-001');

        $applicationId = $created->json('data.application.id');

        // 待审核期间不可重复申请
        $this->withToken($token)->postJson('/api/v1/me/talent/applications', $this->payload())
            ->assertStatus(422);

        $this->withToken($adminToken)->getJson('/api/v1/admin/talent/applications?status=pending')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1);

        $this->withToken($adminToken)->postJson("/api/v1/admin/talent/applications/{$applicationId}/review", [
            'decision' => 'approve',
        ])->assertOk()->assertJsonPath('data.application.status', 'approved');

        $profile = TalentProfile::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame(TalentProfile::STATUS_ACTIVE, $profile->status);
        $this->assertSame('达人小张', $profile->display_name);
        $this->assertSame(2, $profile->accounts()->count());
        $this->assertSame(2, $profile->types()->count());
        $this->assertSame(1, TalentAccount::query()->where('account_fingerprint', hash('sha256', 'xiaohongshu|xh-001'))->count());

        // F2 回归：审核通过后主档必须初始化有效等级，否则任务大厅 min_level 门槛判定失败。
        $levels = app(TalentLevelService::class);
        $this->assertNotNull($profile->level_code);
        $this->assertSame($levels->resolveLevelCode(0), $profile->level_code);
        $this->assertSame(0, (int) $profile->growth_score);
        $this->assertTrue($levels->levelAtLeast($profile->level_code, 'L1'));

        $this->assertTrue($user->fresh()->is_talent);
        $this->assertNotNull($user->fresh()->talent_approved_at);

        $this->withToken($token)->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.is_talent', true);

        $this->withToken($adminToken)->getJson('/api/v1/admin/talent/report')
            ->assertOk()
            ->assertJsonPath('data.total_profiles', 1)
            ->assertJsonPath('data.active_profiles', 1);

        $export = $this->withToken($adminToken)->get('/api/v1/admin/talent/profiles/export');
        $export->assertOk();
        $this->assertStringContainsString('达人昵称', $export->streamedContent());
    }

    public function test_reject_requires_remark_and_allows_resubmit(): void
    {
        [, $token] = $this->makeUser('13900001003', true);
        [, $adminToken] = $this->loginAdmin();

        $applicationId = $this->withToken($token)->postJson('/api/v1/me/talent/applications', $this->payload())
            ->assertCreated()
            ->json('data.application.id');

        $this->withToken($adminToken)->postJson("/api/v1/admin/talent/applications/{$applicationId}/review", [
            'decision' => 'reject',
        ])->assertStatus(422);

        $this->withToken($adminToken)->postJson("/api/v1/admin/talent/applications/{$applicationId}/review", [
            'decision' => 'reject',
            'remark' => '账号资料不完整',
        ])->assertOk()->assertJsonPath('data.application.status', 'rejected');

        // 驳回后可重新提交同一批账号
        $this->withToken($token)->postJson('/api/v1/me/talent/applications', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.application.status', 'pending');
    }

    public function test_duplicate_platform_account_is_blocked(): void
    {
        [, $firstToken] = $this->makeUser('13900001004', true);
        [, $secondToken] = $this->makeUser('13900001005', true);

        $this->withToken($firstToken)->postJson('/api/v1/me/talent/applications', $this->payload())
            ->assertCreated();

        $this->withToken($secondToken)->postJson('/api/v1/me/talent/applications', $this->payload())
            ->assertStatus(422)
            ->assertJsonPath('details.errors.accounts.0', '该平台账号已在其他申请中，请勿重复提交。');
    }

    public function test_application_rejects_invalid_phone_verification_code(): void
    {
        [, $token] = $this->makeUser('13900001008', true);

        $payload = $this->payload();
        $payload['phone_verification_code'] = '000000';

        $this->withToken($token)->postJson('/api/v1/me/talent/applications', $payload)
            ->assertStatus(422)
            ->assertJsonPath('details.errors.phone_verification_code.0', '手机验证码无效或已过期，请重新获取。');
        $this->assertDatabaseCount('talent_applications', 0);
    }

    public function test_invalid_dictionary_code_is_rejected(): void
    {
        [, $token] = $this->makeUser('13900001006', true);

        $payload = $this->payload();
        $payload['primary_platform_code'] = 'unknown_platform';

        $this->withToken($token)->postJson('/api/v1/me/talent/applications', $payload)
            ->assertStatus(422);
    }

    public function test_talent_can_update_profile_and_self_manage_accounts(): void
    {
        [, $token] = $this->makeUser('13900001007', true);
        [, $adminToken] = $this->loginAdmin();

        $applicationId = $this->withToken($token)->postJson('/api/v1/me/talent/applications', $this->payload())
            ->assertCreated()->json('data.application.id');
        $this->withToken($adminToken)->postJson("/api/v1/admin/talent/applications/{$applicationId}/review", ['decision' => 'approve'])
            ->assertOk();

        $change = $this->withToken($token)->putJson('/api/v1/me/talent/profile', [
            'display_name' => '更新后的达人昵称',
            'wechat' => 'new_wechat_id',
            'intro' => '更新后的简介',
        ])->assertOk()
            ->assertJsonPath('data.profile.display_name', '达人小张')
            ->json('data.change_request');
        $this->assertNotNull($change);

        // 关键字段复核通过前不生效。
        $this->withToken($token)->getJson('/api/v1/me/talent/center')
            ->assertOk()
            ->assertJsonPath('data.profile.display_name', '达人小张');

        $this->withToken($adminToken)->postJson('/api/v1/admin/talent/profile-change-requests/'.$change['id'].'/review', [
            'decision' => 'approve',
        ])->assertOk();

        $center = $this->withToken($token)->getJson('/api/v1/me/talent/center')
            ->assertOk()
            ->assertJsonPath('data.profile.display_name', '更新后的达人昵称')
            ->assertJsonPath('data.profile.wechat', 'new_wechat_id');

        $this->withToken($token)->postJson('/api/v1/me/talent/accounts', [
            'platform_code' => 'douyin',
            'account_id' => 'dy-new-001',
            'account_nickname' => '新抖音号',
            'follower_count' => 5000,
        ])->assertCreated()->assertJsonCount(3, 'data.center.profile.accounts');

        $this->withToken($token)->postJson('/api/v1/me/talent/accounts', [
            'platform_code' => 'douyin',
            'account_id' => 'dy-new-001',
        ])->assertStatus(422);

        $accounts = $this->withToken($token)->getJson('/api/v1/me/talent/center')
            ->json('data.profile.accounts');
        $newAccount = collect($accounts)->firstWhere('account_id', 'dy-new-001');
        $oldPrimary = collect($accounts)->firstWhere('account_id', 'xh-001');

        $this->withToken($token)->putJson('/api/v1/me/talent/accounts/'.$newAccount['id'], ['is_primary' => true])
            ->assertOk()
            ->assertJsonPath('data.center.profile.primary_platform_name', '抖音');

        // 原主营账号降级后可删除，粉丝汇总同步扣减
        $this->withToken($token)->deleteJson('/api/v1/me/talent/accounts/'.$oldPrimary['id'])
            ->assertOk()
            ->assertJsonCount(2, 'data.center.profile.accounts');

        $latestAccounts = $this->withToken($token)->getJson('/api/v1/me/talent/center')
            ->json('data.profile.accounts');
        $primary = collect($latestAccounts)->firstWhere('is_primary', true);

        $this->withToken($token)->deleteJson('/api/v1/me/talent/accounts/'.$primary['id'])
            ->assertStatus(422);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        $phone = '13900001999';
        // 入驻手机号必须先通过短信验证码校验，测试环境使用固定开发验证码。
        app(PhoneVerificationService::class)->issue($phone, 'talent_apply');

        return [
            'primary_platform_code' => 'xiaohongshu',
            'nickname' => '达人小张',
            'gender' => 'female',
            'talent_types' => ['beauty', 'campus_life'],
            'wechat' => 'zhang_talent',
            'phone' => $phone,
            'phone_verification_code' => (string) config('auth_tokens.phone_verification.development_code'),
            'intro' => '校园美妆博主',
            'materials' => ['https://example.com/material-1.jpg'],
            'accounts' => [
                [
                    'platform_code' => 'xiaohongshu',
                    'account_nickname' => '小张同学',
                    'account_id' => 'xh-001',
                    'homepage_url' => 'https://www.xiaohongshu.com/user/profile/xh-001',
                    'follower_count' => 12000,
                    'like_count' => 56000,
                    'collect_count' => 8000,
                ],
                [
                    'platform_code' => 'douyin',
                    'account_nickname' => '小张同学',
                    'account_id' => 'dy-001',
                    'homepage_url' => 'https://www.douyin.com/user/dy-001',
                    'follower_count' => 30000,
                    'like_count' => 90000,
                    'collect_count' => 15000,
                ],
            ],
        ];
    }

    /**
     * @return array{0: User, 1: string}
     */
    private function makeUser(string $phone, bool $verified): array
    {
        $user = new User;
        $user->forceFill([
            'public_id' => (string) Str::ulid(),
            'nickname' => '达人测试'.$phone,
            'phone' => $phone,
            'phone_hash' => hash('sha256', $phone),
            'phone_verified_at' => now(),
            'campus_id' => $this->campus->id,
            'status' => 'active',
            'grade_year' => 2025,
            'major' => '网络与新媒体',
        ])->save();

        if ($verified) {
            UserIdentityVerification::query()->create([
                'user_id' => $user->id,
                'provider' => 'aliyun',
                'status' => 'verified',
                'real_name_masked' => '张**',
                'identity_number_masked' => '330***********1234',
                'identity_number_hash' => hash('sha256', 'talent-identity-'.$phone),
                'verified_at' => now(),
            ]);
        }

        $device = UserDevice::query()->create([
            'user_id' => $user->id,
            'device_fingerprint_hash' => hash('sha256', 'talent-device-'.$phone),
            'client_platform' => 'h5-browser',
            'last_active_at' => now(),
        ]);
        $session = UserSession::query()->create([
            'user_id' => $user->id,
            'user_device_id' => $device->id,
            'refresh_token_hash' => hash('sha256', 'talent-refresh-'.$phone),
            'issued_at' => now(),
            'expires_at' => now()->addDay(),
        ]);

        return [$user, app(AccessTokenService::class)->issue($user, $session)['token']];
    }

    private function loginAdmin(): array
    {
        $admin = AdminUser::query()->create([
            'account' => 'talent-admin-test',
            'display_name' => '达人测试管理员',
            'password' => 'StrongPassword123!',
            'status' => 'active',
        ]);
        $admin->roles()->attach(Role::query()->where('code', 'super_admin')->value('id'));

        $login = $this->postJson('/api/v1/admin/auth/login', [
            'account' => 'talent-admin-test',
            'password' => 'StrongPassword123!',
        ])->assertOk();

        return [$admin, $login->json('data.access_token')];
    }
}
