<?php

namespace Tests\Feature\Talent;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Permission;
use App\Modules\Admin\Models\Role;
use App\Modules\Auth\Models\UserDevice;
use App\Modules\Auth\Models\UserSession;
use App\Modules\Auth\Services\AccessTokenService;
use App\Modules\Auth\Services\PhoneVerificationService;
use App\Modules\Campus\Models\Campus;
use App\Modules\Identity\Models\UserIdentityVerification;
use App\Modules\Operations\Models\FeatureFlag;
use App\Modules\Talent\Models\TalentApplication;
use App\Modules\Talent\Models\TalentLevel;
use App\Modules\Talent\Models\TalentPlatform;
use App\Modules\Talent\Models\TalentProfile;
use App\Modules\Talent\Models\TalentProfileChangeRequest;
use App\Modules\Talent\Models\TalentTaskCategory;
use App\Modules\Talent\Models\TalentType;
use App\Modules\Talent\Services\TalentApplicationService;
use App\Modules\Talent\Services\TalentLevelService;
use App\Modules\Talent\Services\TalentProfileChangeService;
use App\Modules\Talent\Services\TalentSelfService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * 达人模块治理加固回归：审核并发状态保护、等级重算不回退、
 * 资料变更待审去重 / 手机变更验证码 / 审核通知、全局配置写入的平台级授权。
 */
class TalentGovernanceHardeningTest extends TestCase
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

    public function test_approved_application_cannot_be_overwritten_by_stale_review(): void
    {
        [$user, $userToken] = $this->makeUser('13900007001', true);
        [$admin, $adminToken] = $this->loginAdmin('talent-review-guard-admin');

        $applicationId = $this->withToken($userToken)->postJson('/api/v1/me/talent/applications', $this->payload('guard'))
            ->assertCreated()
            ->json('data.application.id');

        // 审核前先持有一份快照，模拟并发审核中第二个请求读到的过期状态。
        $stale = TalentApplication::query()->where('public_id', $applicationId)->firstOrFail();

        $this->withToken($adminToken)->postJson("/api/v1/admin/talent/applications/{$applicationId}/review", [
            'decision' => 'approve',
        ])->assertOk()->assertJsonPath('data.application.status', 'approved');

        try {
            app(TalentApplicationService::class)->review($admin, $stale, 'reject', '并发驳回覆盖');
            $this->fail('已审核的申请不应被过期状态再次审核。');
        } catch (ValidationException $exception) {
            $this->assertSame('该申请已处理。', $exception->errors()['application'][0] ?? null);
        }

        $application = TalentApplication::query()->where('public_id', $applicationId)->firstOrFail();
        $this->assertSame(TalentApplication::STATUS_APPROVED, $application->status);
        $this->assertNull($application->review_remark);
        $this->assertSame(1, TalentProfile::query()->where('user_id', $user->id)->count());
    }

    public function test_rejected_application_cannot_be_reopened_by_stale_approve(): void
    {
        [$user, $userToken] = $this->makeUser('13900007002', true);
        [$admin, $adminToken] = $this->loginAdmin('talent-review-stale-admin');

        $applicationId = $this->withToken($userToken)->postJson('/api/v1/me/talent/applications', $this->payload('stale'))
            ->assertCreated()
            ->json('data.application.id');
        $stale = TalentApplication::query()->where('public_id', $applicationId)->firstOrFail();

        $this->withToken($adminToken)->postJson("/api/v1/admin/talent/applications/{$applicationId}/review", [
            'decision' => 'reject',
            'remark' => '账号资料不完整',
        ])->assertOk()->assertJsonPath('data.application.status', 'rejected');

        try {
            app(TalentApplicationService::class)->review($admin, $stale, 'approve');
            $this->fail('已驳回的申请不应被过期状态再次审核。');
        } catch (ValidationException $exception) {
            $this->assertSame('该申请已处理。', $exception->errors()['application'][0] ?? null);
        }

        $application = TalentApplication::query()->where('public_id', $applicationId)->firstOrFail();
        $this->assertSame(TalentApplication::STATUS_REJECTED, $application->status);
        $this->assertSame('账号资料不完整', $application->review_remark);
        $this->assertSame(0, TalentProfile::query()->where('user_id', $user->id)->count());
    }

    public function test_reconcile_keeps_reached_level_records_real_score_and_is_idempotent(): void
    {
        $user = $this->makeUser('13900007003', false)[0];
        $profile = TalentProfile::query()->create([
            'user_id' => $user->id,
            'campus_id' => $this->campus->id,
            'source' => 'application',
            'display_name' => '重算测试达人',
            'gender' => 'unknown',
            'primary_platform_code' => 'douyin',
            'status' => TalentProfile::STATUS_ACTIVE,
            'level_code' => 'L4',
            'growth_score' => 3500,
            'accepted_task_count' => 3,
            'total_play_count' => 50000,
            'total_view_count' => 20000,
        ]);

        $levels = app(TalentLevelService::class);
        $levels->reconcile($profile);
        $profile->refresh();

        // 聚合口径下没有已通过任务：等级保留已达成的 L4，积分记录真实值 0。
        $this->assertSame('L4', $profile->level_code);
        $this->assertSame(0, (int) $profile->growth_score);
        $this->assertSame(0, (int) $profile->accepted_task_count);
        $this->assertNull($profile->level_updated_at);
        $this->assertDatabaseCount('talent_growth_logs', 0);

        // 批量重算可重复执行，结果稳定（幂等）。
        $first = $levels->reconcileAll();
        $second = $levels->reconcileAll();
        $this->assertSame(1, $first);
        $this->assertSame($first, $second);
        $profile->refresh();
        $this->assertSame('L4', $profile->level_code);
        $this->assertSame(0, (int) $profile->growth_score);
    }

    public function test_profile_change_submit_prevents_duplicate_pending_requests(): void
    {
        $user = $this->makeUser('13900007004', false)[0];
        $profile = $this->talentProfile($user, '13900007004');

        $self = app(TalentSelfService::class);
        $first = $self->updateProfile($user, ['display_name' => '第一次改名']);
        $this->assertNotNull($first['change_request']);

        try {
            $self->updateProfile($user, ['display_name' => '第二次改名']);
            $this->fail('同一达人不应存在多条待复核记录。');
        } catch (ValidationException $exception) {
            $this->assertSame('你已有资料变更正在复核，请等待审核结果后再提交。', $exception->errors()['profile'][0] ?? null);
        }

        $this->assertSame(1, TalentProfileChangeRequest::query()
            ->where('talent_profile_id', $profile->id)
            ->where('status', TalentProfileChangeRequest::STATUS_PENDING)
            ->count());

        // 与原值一致的字段不生成复核单，也不受待审记录影响。
        $this->assertNull($self->updateProfile($user, ['display_name' => '原昵称'])['change_request']);
    }

    public function test_phone_change_requires_verification_code_before_review(): void
    {
        [$user, $userToken] = $this->makeUser('13900007005', true);
        [, $adminToken] = $this->loginAdmin('talent-phone-change-admin');

        $applicationId = $this->withToken($userToken)->postJson('/api/v1/me/talent/applications', $this->payload('phone'))
            ->assertCreated()
            ->json('data.application.id');
        $this->withToken($adminToken)->postJson("/api/v1/admin/talent/applications/{$applicationId}/review", [
            'decision' => 'approve',
        ])->assertOk();

        // 未带验证码直接改手机号：拒绝，且不产生待复核记录。
        $this->withToken($userToken)->putJson('/api/v1/me/talent/profile', ['phone' => '13900007006'])
            ->assertStatus(422)
            ->assertJsonPath('details.errors.phone_verification_code.0', '手机验证码无效或已过期，请重新获取。');
        $this->assertSame(0, TalentProfileChangeRequest::query()->count());

        // 验证码错误：同样拒绝。
        app(PhoneVerificationService::class)->issue('13900007006', TalentProfileChangeService::PHONE_CHANGE_SCENE);
        $this->withToken($userToken)->putJson('/api/v1/me/talent/profile', [
            'phone' => '13900007006',
            'phone_verification_code' => '000000',
        ])->assertStatus(422);
        $this->assertSame(0, TalentProfileChangeRequest::query()->count());

        // 正确验证码：转入待复核，主档手机号在复核通过前不变。
        $response = $this->withToken($userToken)->putJson('/api/v1/me/talent/profile', [
            'phone' => '13900007006',
            'phone_verification_code' => (string) config('auth_tokens.phone_verification.development_code'),
        ])->assertOk()
            ->assertJsonPath('data.change_request.status', 'pending');

        $this->assertSame('1'.str_repeat('*', 9).'6', $response->json('data.change_request.changes.phone'));
        $this->assertSame('13900001999', TalentProfile::query()->where('user_id', $user->id)->firstOrFail()->phone_encrypted);
    }

    public function test_profile_change_review_notifies_user_and_history_is_queryable(): void
    {
        $user = $this->makeUser('13900007007', false)[0];
        $profile = $this->talentProfile($user, '13900007007');
        [$admin] = $this->loginAdmin('talent-change-notify-admin');

        $service = app(TalentProfileChangeService::class);

        $approved = $service->submit($user, $profile, ['display_name' => '通知昵称']);
        $this->assertNotNull($approved);
        $service->review($admin, $approved, true, null);

        $this->assertSame('通知昵称', $profile->fresh()->display_name);
        $this->assertDatabaseHas('notifications', [
            'scene_code' => 'talent_profile_change_approved',
            'user_id' => $user->id,
        ]);

        $rejected = $service->submit($user, $profile->fresh(), ['intro' => '新的简介']);
        $this->assertNotNull($rejected);
        $service->review($admin, $rejected, false, '简介包含联系方式');

        $this->assertSame('原昵称简介', $profile->fresh()->intro);
        $this->assertDatabaseHas('notifications', [
            'scene_code' => 'talent_profile_change_rejected',
            'user_id' => $user->id,
        ]);

        // 默认只返回待复核；传 null 可查询最近一次历史记录。
        $this->assertNull($service->pendingFor($user));
        $history = $service->pendingFor($user, null);
        $this->assertNotNull($history);
        $this->assertSame('rejected', $history['status']);
        $this->assertSame('简介包含联系方式', $history['review_note']);
    }

    public function test_user_can_query_own_profile_change_history(): void
    {
        [$user, $token] = $this->makeUser('13900007008', false);
        $profile = $this->talentProfile($user, '13900007008');
        [$admin] = $this->loginAdmin('talent-change-history-admin');

        $service = app(TalentProfileChangeService::class);
        $request = $service->submit($user, $profile, ['intro' => '新的简介']);
        $this->assertNotNull($request);
        $service->review($admin, $request, false, '简介包含联系方式');

        // 用户侧必须能查到复核结论与驳回原因，而不是只能看到「待复核」。
        $this->withToken($token)
            ->getJson('/api/v1/me/talent/profile-change-requests')
            ->assertOk()
            ->assertJsonPath('data.latest.status', 'rejected')
            ->assertJsonPath('data.latest.review_note', '简介包含联系方式')
            ->assertJsonCount(1, 'data.items');
    }

    public function test_campus_scope_admin_cannot_write_global_talent_configuration(): void
    {
        [$admin, $token] = $this->loginAdmin('talent-global-config-agent', $this->campusScopedConfigRole());

        $this->withToken($token)->withHeader('X-Campus-Id', $this->campus->public_id)
            ->postJson('/api/v1/admin/talent/levels', [
                'code' => 'L6', 'name' => '测试等级', 'min_growth_score' => 9000,
            ])->assertStatus(403)->assertJsonPath('code', 'PLATFORM_ADMIN_REQUIRED');

        $level = TalentLevel::query()->where('code', 'L5')->firstOrFail();
        $this->withToken($token)->withHeader('X-Campus-Id', $this->campus->public_id)
            ->putJson('/api/v1/admin/talent/levels/'.$level->id, [
                'code' => 'L5', 'name' => '头部达人', 'min_growth_score' => 5200,
            ])->assertStatus(403)->assertJsonPath('code', 'PLATFORM_ADMIN_REQUIRED');

        $this->withToken($token)->withHeader('X-Campus-Id', $this->campus->public_id)
            ->postJson('/api/v1/admin/talent/levels/recalculate')
            ->assertStatus(403)->assertJsonPath('code', 'PLATFORM_ADMIN_REQUIRED');

        $this->withToken($token)->withHeader('X-Campus-Id', $this->campus->public_id)
            ->postJson('/api/v1/admin/talent/task-categories', [
                'code' => 'vlog2', 'name' => 'Vlog 类', 'sort' => 9,
            ])->assertStatus(403)->assertJsonPath('code', 'PLATFORM_ADMIN_REQUIRED');

        $category = TalentTaskCategory::query()->where('code', 'fun')->firstOrFail();
        $this->withToken($token)->withHeader('X-Campus-Id', $this->campus->public_id)
            ->putJson('/api/v1/admin/talent/task-categories/'.$category->id, [
                'code' => 'fun', 'name' => '趣味类', 'sort' => 99,
            ])->assertStatus(403)->assertJsonPath('code', 'PLATFORM_ADMIN_REQUIRED');

        $this->withToken($token)->withHeader('X-Campus-Id', $this->campus->public_id)
            ->putJson('/api/v1/admin/talent/task-categories/sort', [
                'items' => [['id' => $category->id, 'sort' => 99]],
            ])->assertStatus(403)->assertJsonPath('code', 'PLATFORM_ADMIN_REQUIRED');

        // 平台管理员仍可写入全局配置。
        [, $platformToken] = $this->loginAdmin('talent-global-config-admin');
        $this->withToken($platformToken)->postJson('/api/v1/admin/talent/levels', [
            'code' => 'L6', 'name' => '测试等级', 'min_growth_score' => 9000,
        ])->assertCreated()->assertJsonPath('data.level.code', 'L6');

        $this->assertSame('L5', $level->fresh()->code);
        $this->assertSame(0, TalentTaskCategory::query()->where('code', 'vlog2')->count());
        // 未被写入的全局配置保持原值
        $this->assertSame(5000, (int) $level->fresh()->min_growth_score);
        $this->assertSame(1, $category->fresh()->sort);
    }

    /**
     * 平台分类字典：后台可增改排序，停用后即时从达人入驻可选平台中移除。
     */
    public function test_platform_dictionary_manage_and_publish_to_talent_meta(): void
    {
        [, $token] = $this->loginAdmin('talent-platform-dict-admin');

        $codes = array_column($this->withToken($token)->getJson('/api/v1/admin/talent/platforms')->assertOk()->json('data.items'), 'code');
        $this->assertContains('xiaohongshu', $codes);

        $created = $this->withToken($token)->postJson('/api/v1/admin/talent/platforms', [
            'code' => 'tieba', 'name' => '贴吧', 'sort' => 11, 'enabled' => true,
        ])->assertCreated()->assertJsonPath('data.platform.code', 'tieba');
        $platformId = $created->json('data.platform.id');

        // 编码被历史申请引用，更新时忽略传入值。
        $this->withToken($token)->putJson("/api/v1/admin/talent/platforms/{$platformId}", [
            'code' => 'tieba_new', 'name' => '百度贴吧', 'sort' => 3, 'enabled' => true,
        ])->assertOk()
            ->assertJsonPath('data.platform.code', 'tieba')
            ->assertJsonPath('data.platform.name', '百度贴吧');

        [$user, $userToken] = $this->makeUser('13900007088', true);
        $userCodes = array_column($this->withToken($userToken)->getJson('/api/v1/me/talent/meta')->assertOk()->json('data.platforms'), 'code');
        $this->assertContains('tieba', $userCodes);

        // 停用后入驻表单不再可选，重新启用后恢复。
        $this->withToken($token)->putJson("/api/v1/admin/talent/platforms/{$platformId}", [
            'code' => 'tieba', 'name' => '百度贴吧', 'sort' => 3, 'enabled' => false,
        ])->assertOk()->assertJsonPath('data.platform.enabled', false);
        $this->assertNotContains('tieba', array_column(
            $this->withToken($userToken)->getJson('/api/v1/me/talent/meta')->assertOk()->json('data.platforms'), 'code'
        ));

        $this->withToken($token)->putJson('/api/v1/admin/talent/platforms/sort', [
            'items' => [['id' => $platformId, 'sort' => 1]],
        ])->assertOk();
        $this->assertSame(1, (int) TalentPlatform::query()->whereKey($platformId)->value('sort'));
    }

    /**
     * 平台字典是全局配置：校区级角色即使持有 talent.manage 也不能改，但可读。
     */
    public function test_platform_dictionary_write_requires_platform_admin(): void
    {
        $role = $this->campusScopedConfigRole();
        [, $token] = $this->loginAdmin('talent-platform-campus-admin', $role);

        $this->withToken($token)->getJson('/api/v1/admin/talent/platforms')->assertOk();

        $this->withToken($token)->withHeader('X-Campus-Id', $this->campus->public_id)
            ->postJson('/api/v1/admin/talent/platforms', ['code' => 'tieba2', 'name' => '贴吧2'])
            ->assertStatus(403)->assertJsonPath('code', 'PLATFORM_ADMIN_REQUIRED');

        $platform = TalentPlatform::query()->where('code', 'xiaohongshu')->firstOrFail();
        $this->withToken($token)->withHeader('X-Campus-Id', $this->campus->public_id)
            ->putJson('/api/v1/admin/talent/platforms/'.$platform->id, ['code' => 'xiaohongshu', 'name' => '小红书改'])
            ->assertStatus(403)->assertJsonPath('code', 'PLATFORM_ADMIN_REQUIRED');

        $this->assertSame(0, TalentPlatform::query()->where('code', 'tieba2')->count());
        $this->assertSame('小红书', $platform->fresh()->name);
    }

    public function test_type_dictionary_manage_and_publish_to_talent_meta(): void
    {
        [, $token] = $this->loginAdmin('talent-type-dict-admin');

        $codes = array_column($this->withToken($token)->getJson('/api/v1/admin/talent/types')->assertOk()->json('data.items'), 'code');
        $this->assertContains('beauty', $codes);

        $created = $this->withToken($token)->postJson('/api/v1/admin/talent/types', [
            'code' => 'outdoor', 'name' => '户外露营', 'sort' => 22, 'enabled' => true,
        ])->assertCreated()->assertJsonPath('data.type.code', 'outdoor');
        $typeId = $created->json('data.type.id');

        // 类型编码已写入历史入驻申请，更新时忽略传入值。
        $this->withToken($token)->putJson("/api/v1/admin/talent/types/{$typeId}", [
            'code' => 'outdoor_new', 'name' => '户外运动', 'sort' => 2, 'enabled' => true,
        ])->assertOk()
            ->assertJsonPath('data.type.code', 'outdoor')
            ->assertJsonPath('data.type.name', '户外运动');

        [$user, $userToken] = $this->makeUser('13900007089', true);
        $userCodes = array_column($this->withToken($userToken)->getJson('/api/v1/me/talent/meta')->assertOk()->json('data.types'), 'code');
        $this->assertContains('outdoor', $userCodes);

        // 停用后入驻表单不再可选，已入驻历史的类型数据仍保留。
        $this->withToken($token)->putJson("/api/v1/admin/talent/types/{$typeId}", [
            'code' => 'outdoor', 'name' => '户外运动', 'sort' => 2, 'enabled' => false,
        ])->assertOk()->assertJsonPath('data.type.enabled', false);
        $this->assertNotContains('outdoor', array_column(
            $this->withToken($userToken)->getJson('/api/v1/me/talent/meta')->assertOk()->json('data.types'), 'code'
        ));

        $this->withToken($token)->putJson('/api/v1/admin/talent/types/sort', [
            'items' => [['id' => $typeId, 'sort' => 1]],
        ])->assertOk();
        $this->assertSame(1, (int) TalentType::query()->whereKey($typeId)->value('sort'));
    }

    /**
     * 类型字典同样是全局配置：校区级角色即使持有 talent.manage 也不能改，但可读。
     */
    public function test_type_dictionary_write_requires_platform_admin(): void
    {
        $role = $this->campusScopedConfigRole();
        [, $token] = $this->loginAdmin('talent-type-campus-admin', $role);

        $this->withToken($token)->getJson('/api/v1/admin/talent/types')->assertOk();

        $this->withToken($token)->withHeader('X-Campus-Id', $this->campus->public_id)
            ->postJson('/api/v1/admin/talent/types', ['code' => 'outdoor2', 'name' => '户外2'])
            ->assertStatus(403)->assertJsonPath('code', 'PLATFORM_ADMIN_REQUIRED');

        $type = TalentType::query()->where('code', 'beauty')->firstOrFail();
        $this->withToken($token)->withHeader('X-Campus-Id', $this->campus->public_id)
            ->putJson('/api/v1/admin/talent/types/'.$type->id, ['code' => 'beauty', 'name' => '美妆改'])
            ->assertStatus(403)->assertJsonPath('code', 'PLATFORM_ADMIN_REQUIRED');

        $this->assertSame(0, TalentType::query()->where('code', 'outdoor2')->count());
        $this->assertSame('美妆护肤', $type->fresh()->name);
    }

    /**
     * 校区级角色但持有 talent.manage 权限，验证拦截来自控制器平台级校验而非权限点缺失。
     */
    private function campusScopedConfigRole(): Role
    {
        $role = Role::query()->create([
            'code' => 'talent_campus_config_editor',
            'name' => '达人校区配置测试',
            'description' => '测试用：校区范围但拥有达人管理权限',
            'system_role' => false,
            'scope' => Role::SCOPE_CAMPUS,
        ]);
        $role->permissions()->attach(
            Permission::query()->whereIn('code', ['talent.view', 'talent.manage'])->pluck('id')->all()
        );

        return $role;
    }

    private function talentProfile(User $user, string $phone): TalentProfile
    {
        return TalentProfile::query()->create([
            'user_id' => $user->id,
            'campus_id' => $this->campus->id,
            'source' => 'application',
            'display_name' => '原昵称',
            'gender' => 'unknown',
            'primary_platform_code' => 'douyin',
            'phone_encrypted' => $phone,
            'intro' => '原昵称简介',
            'status' => TalentProfile::STATUS_ACTIVE,
            'level_code' => 'L1',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(string $key): array
    {
        $phone = '13900001999';
        app(PhoneVerificationService::class)->issue($phone, 'talent_apply');

        return [
            'primary_platform_code' => 'xiaohongshu',
            'nickname' => '达人小张',
            'gender' => 'female',
            'talent_types' => ['beauty'],
            'wechat' => 'zhang_talent_'.$key,
            'phone' => $phone,
            'phone_verification_code' => (string) config('auth_tokens.phone_verification.development_code'),
            'intro' => '校园美妆博主',
            'accounts' => [[
                'platform_code' => 'xiaohongshu',
                'account_id' => 'xh-'.$key,
                'follower_count' => 12000,
            ]],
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
                'identity_number_hash' => hash('sha256', 'talent-governance-identity-'.$phone),
                'verified_at' => now(),
            ]);
        }

        $device = UserDevice::query()->create([
            'user_id' => $user->id,
            'device_fingerprint_hash' => hash('sha256', 'talent-governance-device-'.$phone),
            'client_platform' => 'h5-browser',
            'last_active_at' => now(),
        ]);
        $session = UserSession::query()->create([
            'user_id' => $user->id,
            'user_device_id' => $device->id,
            'refresh_token_hash' => hash('sha256', 'talent-governance-refresh-'.$phone),
            'issued_at' => now(),
            'expires_at' => now()->addDay(),
        ]);

        return [$user, app(AccessTokenService::class)->issue($user, $session)['token']];
    }

    /**
     * @return array{0: AdminUser, 1: string}
     */
    private function loginAdmin(string $account, ?Role $role = null): array
    {
        $admin = AdminUser::query()->create([
            'account' => $account,
            'display_name' => $account,
            'password' => 'StrongPassword123!',
            'status' => 'active',
        ]);
        $admin->roles()->attach($role?->id ?? Role::query()->where('code', 'super_admin')->value('id'));
        if ($role !== null && $role->scope !== Role::SCOPE_GLOBAL) {
            // 校区/区域角色需要绑定管理范围，避免被校区作用域中间件提前拦截。
            $admin->campuses()->attach($this->campus->id, ['is_primary' => true]);
        }

        $login = $this->postJson('/api/v1/admin/auth/login', [
            'account' => $account,
            'password' => 'StrongPassword123!',
        ])->assertOk();

        return [$admin, $login->json('data.access_token')];
    }
}
