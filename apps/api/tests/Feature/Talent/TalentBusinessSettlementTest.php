<?php

namespace Tests\Feature\Talent;

use App\Models\User;
use App\Modules\Account\Models\UserAssetAccount;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Auth\Models\UserDevice;
use App\Modules\Auth\Models\UserSession;
use App\Modules\Auth\Services\AccessTokenService;
use App\Modules\Auth\Services\PhoneVerificationService;
use App\Modules\Campus\Models\Campus;
use App\Modules\Identity\Models\UserIdentityVerification;
use App\Modules\Operations\Models\FeatureFlag;
use App\Modules\Talent\Models\TalentProfile;
use App\Modules\Wallet\Models\UserBankCard;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Str;
use Tests\TestCase;

class TalentBusinessSettlementTest extends TestCase
{
    use RefreshDatabase;

    private Campus $campus;

    private User $talentUser;

    private string $talentToken;

    private string $adminToken;

    private TalentProfile $profile;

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

        [$this->talentUser, $this->talentToken] = $this->makeUser('13900002001', true);
        [, $this->adminToken] = $this->loginAdmin();

        $applicationId = $this->withToken($this->talentToken)
            ->postJson('/api/v1/me/talent/applications', $this->applicationPayload())
            ->assertCreated()
            ->json('data.application.id');

        $this->withToken($this->adminToken)
            ->postJson("/api/v1/admin/talent/applications/{$applicationId}/review", ['decision' => 'approve'])
            ->assertOk();

        $this->profile = TalentProfile::query()->where('user_id', $this->talentUser->id)->firstOrFail();

        UserBankCard::query()->create([
            'user_id' => $this->talentUser->id,
            'cardholder_name' => '张小明',
            'bank_name' => '招商银行',
            'card_tail' => '6789',
            'phone_masked' => '139****2001',
            'is_default' => true,
        ]);
    }

    public function test_fixed_settlement_credits_wallet_once(): void
    {
        $record = $this->createBusinessRecord([
            'title' => '小红书图文合作',
            'pricing_mode' => 'fixed',
            'price_cents' => 15000,
        ]);

        $settlement = $this->createSettlement($record['id']);
        $this->withToken($this->adminToken)
            ->postJson("/api/v1/admin/talent/settlements/{$settlement['id']}/confirm", ['action' => 'approve'])
            ->assertOk()
            ->assertJsonPath('data.settlement.status', 'approved');

        $this->withToken($this->adminToken)
            ->postJson("/api/v1/admin/talent/settlements/{$settlement['id']}/confirm", ['action' => 'credit'])
            ->assertOk()
            ->assertJsonPath('data.settlement.status', 'credited');

        $this->assertSame(15000, $this->walletCents());

        // 重复入账幂等，余额不变
        $this->withToken($this->adminToken)
            ->postJson("/api/v1/admin/talent/settlements/{$settlement['id']}/confirm", ['action' => 'credit'])
            ->assertOk();
        $this->assertSame(15000, $this->walletCents());
    }

    public function test_commission_settlement_uses_snapshot_amount(): void
    {
        $record = $this->createBusinessRecord([
            'title' => '抖音分成合作',
            'pricing_mode' => 'commission',
            'commission_rate_bps' => 2500,
            'settlement_basis_cents' => 10001,
        ]);

        $settlement = $this->createSettlement($record['id']);
        $this->assertSame(2500, $settlement['amount_cents']);

        $this->withToken($this->adminToken)
            ->postJson("/api/v1/admin/talent/settlements/{$settlement['id']}/confirm", ['action' => 'approve'])
            ->assertOk();
        $this->withToken($this->adminToken)
            ->postJson("/api/v1/admin/talent/settlements/{$settlement['id']}/confirm", ['action' => 'credit'])
            ->assertOk();

        $this->assertSame(2500, $this->walletCents());
    }

    public function test_settlement_blocked_without_real_name_or_default_card(): void
    {
        UserIdentityVerification::query()->where('user_id', $this->talentUser->id)->delete();
        $record = $this->createBusinessRecord([
            'title' => '未实名合作',
            'pricing_mode' => 'fixed',
            'price_cents' => 5000,
        ]);

        $this->withToken($this->adminToken)
            ->postJson('/api/v1/admin/talent/settlements', [
                'business_record_id' => $record['id'],
            ])->assertStatus(422);

        // 恢复实名但移除默认银行卡
        UserIdentityVerification::query()->create([
            'user_id' => $this->talentUser->id,
            'provider' => 'aliyun',
            'status' => 'verified',
            'real_name_masked' => '张**',
            'identity_number_masked' => '330***********1234',
            'identity_number_hash' => hash('sha256', 'talent-business-identity'),
            'verified_at' => now(),
        ]);
        UserBankCard::query()->where('user_id', $this->talentUser->id)->update(['is_default' => false]);

        $this->withToken($this->adminToken)
            ->postJson('/api/v1/admin/talent/settlements', [
                'business_record_id' => $record['id'],
            ])->assertStatus(422);
    }

    public function test_talent_center_hides_internal_business_fields(): void
    {
        $this->createBusinessRecord([
            'title' => '内部报价合作',
            'internal_remark' => '内部底价 800 元，勿外传',
            'bd_wechat' => 'bd_secret_wechat',
            'pricing_mode' => 'fixed',
            'price_cents' => 8800,
        ]);

        $response = $this->withToken($this->talentToken)->getJson('/api/v1/me/talent/center')
            ->assertOk()
            ->assertJsonPath('data.is_talent', true)
            ->assertJsonPath('data.cooperations.0.title', '内部报价合作');

        $response->assertJsonMissingPath('data.cooperations.0.internal_remark');
        $response->assertJsonMissingPath('data.cooperations.0.bd_wechat');
        $response->assertJsonMissingPath('data.cooperations.0.pricing_mode');
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function createBusinessRecord(array $overrides): array
    {
        return $this->withToken($this->adminToken)
            ->postJson('/api/v1/admin/talent/business-records', array_merge([
                'talent_profile_id' => $this->profile->public_id,
                'title' => '商务合作',
                'stage' => 'cooperating',
                'pricing_mode' => 'fixed',
                'price_cents' => 10000,
                'internal_remark' => '内部备注',
                'bd_wechat' => 'bd_wechat_demo',
            ], $overrides))
            ->assertCreated()
            ->json('data.record');
    }

    /**
     * @return array<string, mixed>
     */
    private function createSettlement(string $businessRecordId): array
    {
        return $this->withToken($this->adminToken)
            ->postJson('/api/v1/admin/talent/settlements', [
                'business_record_id' => $businessRecordId,
            ])
            ->assertCreated()
            ->json('data.settlement');
    }

    private function walletCents(): int
    {
        return (int) UserAssetAccount::query()->where('user_id', $this->talentUser->id)->value('wallet_available_cents');
    }

    /**
     * @return array<string, mixed>
     */
    private function applicationPayload(): array
    {
        $phone = '13900002999';
        app(PhoneVerificationService::class)->issue($phone, 'talent_apply');

        return [
            'primary_platform_code' => 'xiaohongshu',
            'nickname' => '达人小张',
            'gender' => 'female',
            'talent_types' => ['beauty'],
            'wechat' => 'zhang_talent',
            'phone' => $phone,
            'phone_verification_code' => (string) config('auth_tokens.phone_verification.development_code'),
            'intro' => '校园美妆博主',
            'accounts' => [
                [
                    'platform_code' => 'xiaohongshu',
                    'account_nickname' => '小张同学',
                    'account_id' => 'xh-biz-001',
                    'homepage_url' => 'https://www.xiaohongshu.com/user/profile/xh-biz-001',
                    'follower_count' => 12000,
                    'like_count' => 56000,
                    'collect_count' => 8000,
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
            'nickname' => '商务达人'.$phone,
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
                'identity_number_hash' => hash('sha256', 'talent-business-identity-'.$phone),
                'verified_at' => now(),
            ]);
        }

        $device = UserDevice::query()->create([
            'user_id' => $user->id,
            'device_fingerprint_hash' => hash('sha256', 'talent-biz-device-'.$phone),
            'client_platform' => 'h5-browser',
            'last_active_at' => now(),
        ]);
        $session = UserSession::query()->create([
            'user_id' => $user->id,
            'user_device_id' => $device->id,
            'refresh_token_hash' => hash('sha256', 'talent-biz-refresh-'.$phone),
            'issued_at' => now(),
            'expires_at' => now()->addDay(),
        ]);

        return [$user, app(AccessTokenService::class)->issue($user, $session)['token']];
    }

    private function loginAdmin(): array
    {
        $admin = AdminUser::query()->create([
            'account' => 'talent-business-admin',
            'display_name' => '达人商务管理员',
            'password' => 'StrongPassword123!',
            'status' => 'active',
        ]);
        $admin->roles()->attach(Role::query()->where('code', 'super_admin')->value('id'));

        $login = $this->postJson('/api/v1/admin/auth/login', [
            'account' => 'talent-business-admin',
            'password' => 'StrongPassword123!',
        ])->assertOk();

        return [$admin, $login->json('data.access_token')];
    }
}
