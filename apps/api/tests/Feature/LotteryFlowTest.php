<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Assets\Models\CouponTemplate;
use App\Modules\Assets\Services\AssetLedgerService;
use App\Modules\Growth\Models\LotteryActivityConfig;
use App\Modules\Growth\Models\LotteryPrize;
use App\Modules\Growth\Models\LotteryRecord;
use App\Modules\Growth\Services\LotteryService;
use App\Modules\Operations\Models\FeatureFlag;
use Database\Seeders\LegalDocumentSeeder;
use Database\Seeders\ReleaseControlSeeder;
use Database\Seeders\SystemSettingDefinitionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class LotteryFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // 播种模块开关：module_lottery 默认关闭，门禁在无行时 fail-open，必须显式存在才能验证 403
        $this->seed(ReleaseControlSeeder::class);
        $this->seed(LegalDocumentSeeder::class);
        $this->seed(SystemSettingDefinitionSeeder::class);
    }

    public function test_module_disabled_returns_403_without_side_effects(): void
    {
        // 基类已播种 module_lottery 为 disabled（ReleaseControlSeeder），此处不开启
        [, $token] = $this->loginAndConsent();

        $this->withToken($token)->getJson('/api/v1/growth/lottery')
            ->assertStatus(403)->assertJsonPath('code', 'MODULE_DISABLED');

        $this->withToken($token)->postJson('/api/v1/growth/lottery/spin')
            ->assertStatus(403)->assertJsonPath('code', 'MODULE_DISABLED');

        $this->assertDatabaseCount('lottery_records', 0);
    }

    public function test_show_returns_config_and_user_state_when_enabled(): void
    {
        $this->enableLottery();
        [, $token] = $this->loginAndConsent();
        $this->createPrize(LotteryPrize::TYPE_POINTS, ['points_amount' => 50]);

        $this->withToken($token)->getJson('/api/v1/growth/lottery')
            ->assertOk()
            ->assertJsonPath('data.activity_status', 'active')
            ->assertJsonCount(1, 'data.prizes')
            ->assertJsonPath('data.user_state.free_remaining', 3);
    }

    public function test_draw_points_prize_debits_then_awards_points(): void
    {
        $this->enableLottery();
        [$user, $token] = $this->loginAndConsent();
        $this->setLotteryConfig(dailyFree: 0, costPerSpin: 20);
        $this->grantPoints($user, 100, 'seed-1');
        $this->createPrize(LotteryPrize::TYPE_POINTS, ['points_amount' => 50]);

        $this->withToken($token)->postJson('/api/v1/growth/lottery/spin')
            ->assertCreated()
            ->assertJsonPath('data.record.prize_type', 'points')
            ->assertJsonPath('data.record.status', 'issued')
            ->assertJsonPath('data.record.cost_type', 'points')
            ->assertJsonPath('data.record.cost_points', 20);

        // 100 - 20(消耗) + 50(中奖) = 130
        $this->assertSame(130, $this->ledger()->account($user)->points_available);
        $this->assertDatabaseCount('lottery_records', 1);
    }

    public function test_free_then_points_sequence_no_negative_or_duplicate(): void
    {
        $this->enableLottery();
        [$user, $token] = $this->loginAndConsent();
        $this->setLotteryConfig(dailyFree: 3, costPerSpin: 20);
        $this->grantPoints($user, 50, 'seed-2');
        // 用 NONE 奖项：只消耗不返还，积分只减不增，便于验证扣费序列
        $this->createPrize(LotteryPrize::TYPE_NONE);

        for ($i = 0; $i < 5; $i++) {
            $this->withToken($token)->postJson('/api/v1/growth/lottery/spin')->assertCreated();
        }
        // 前 3 次免费，第 4-5 次各扣 20 → 剩 10；第 6 次积分不足（10 < 20）
        $this->withToken($token)->postJson('/api/v1/growth/lottery/spin')->assertStatus(422);

        $freeCount = LotteryRecord::query()->where('cost_type', 'free')->count();
        $paidCount = LotteryRecord::query()->where('cost_type', 'points')->count();
        $this->assertSame(3, $freeCount);
        $this->assertSame(2, $paidCount);
        $this->assertSame(5, LotteryRecord::query()->count());
        // 50 - 20*2 = 10
        $this->assertSame(10, $this->ledger()->account($user)->points_available);
    }

    public function test_insufficient_points_returns_422_without_record(): void
    {
        $this->enableLottery();
        [, $token] = $this->loginAndConsent();
        $this->setLotteryConfig(dailyFree: 0, costPerSpin: 20);
        $this->createPrize(LotteryPrize::TYPE_POINTS, ['points_amount' => 50]);

        $this->withToken($token)->postJson('/api/v1/growth/lottery/spin')
            ->assertStatus(422);
        $this->assertDatabaseCount('lottery_records', 0);
    }

    public function test_none_prize_creates_record_without_asset_change(): void
    {
        $this->enableLottery();
        [$user, $token] = $this->loginAndConsent();
        $this->setLotteryConfig(dailyFree: 5, costPerSpin: 20);
        $this->createPrize(LotteryPrize::TYPE_NONE);

        $before = $this->ledger()->account($user)->points_available;
        $this->withToken($token)->postJson('/api/v1/growth/lottery/spin')
            ->assertCreated()
            ->assertJsonPath('data.record.prize_type', 'none')
            ->assertJsonPath('data.record.status', 'issued');
        $this->assertSame($before, $this->ledger()->account($user)->points_available);
    }

    public function test_coupon_prize_issues_user_coupon(): void
    {
        $this->enableLottery();
        [$user, $token] = $this->loginAndConsent();
        $this->setLotteryConfig(dailyFree: 5, costPerSpin: 20);
        $template = $this->createCouponTemplate();
        $this->createPrize(LotteryPrize::TYPE_COUPON, ['coupon_template_id' => $template->id]);

        $this->withToken($token)->postJson('/api/v1/growth/lottery/spin')
            ->assertCreated()
            ->assertJsonPath('data.record.prize_type', 'coupon')
            ->assertJsonPath('data.record.status', 'issued');

        $this->assertDatabaseHas('user_coupons', ['user_id' => $user->id, 'coupon_template_id' => $template->id]);
    }

    public function test_exhausted_coupon_records_failed_award_and_charges_only_one_spin(): void
    {
        $this->enableLottery();
        [$user, $token] = $this->loginAndConsent();
        $this->setLotteryConfig(dailyFree: 0, costPerSpin: 20);
        $this->grantPoints($user, 100, 'coupon-exhausted');
        $template = $this->createCouponTemplate();
        $this->createPrize(LotteryPrize::TYPE_COUPON, ['coupon_template_id' => $template->id]);
        $template->update(['issued_quantity' => $template->total_quantity]);

        $this->withToken($token)->postJson('/api/v1/growth/lottery/spin')
            ->assertCreated()
            ->assertJsonPath('data.record.status', LotteryRecord::STATUS_FAILED)
            ->assertJsonPath('data.record.cost_points', 20);

        $this->assertSame(80, $this->ledger()->account($user)->points_available);
        $this->assertDatabaseCount('lottery_records', 1);
        $this->assertDatabaseHas('lottery_records', ['user_id' => $user->id, 'status' => LotteryRecord::STATUS_FAILED]);
        $this->assertDatabaseMissing('user_coupons', ['user_id' => $user->id, 'coupon_template_id' => $template->id]);
    }

    public function test_physical_prize_address_and_confirm_state_machine(): void
    {
        $this->enableLottery();
        [$user, $token] = $this->loginAndConsent();
        $this->setLotteryConfig(dailyFree: 5, costPerSpin: 20);
        $this->createPrize(LotteryPrize::TYPE_PHYSICAL);

        $spin = $this->withToken($token)->postJson('/api/v1/growth/lottery/spin')
            ->assertCreated()
            ->assertJsonPath('data.record.status', LotteryRecord::STATUS_PENDING_ADDRESS);
        $recordId = $spin->json('data.record.public_id');

        // 未发货前确认收货应被拒绝
        $this->withToken($token)->postJson("/api/v1/growth/lottery/records/{$recordId}/confirm")
            ->assertStatus(422);

        // 提交收货地址 → 待发货
        $this->withToken($token)->postJson("/api/v1/growth/lottery/records/{$recordId}/address", [
            'recipient' => '张三', 'phone' => '13800000000', 'region' => '北京市 海淀区', 'detail' => '中关村大街 1 号',
        ])->assertOk()->assertJsonPath('data.status', LotteryRecord::STATUS_PENDING_SHIPMENT);

        // 非本人用户操作被拒绝
        [, $otherToken] = $this->loginAndConsent('18800000002');
        $this->withToken($otherToken)->postJson("/api/v1/growth/lottery/records/{$recordId}/address", [
            'recipient' => '李四', 'phone' => '13900000000', 'region' => 'x', 'detail' => 'x',
        ])->assertStatus(403);
    }

    public function test_weighted_distribution_matches_weights_deterministically(): void
    {
        $this->enableLottery();
        $user = User::query()->create([
            'phone' => '18800000100', 'nickname' => '权重测试',
        ]);
        $this->setLotteryConfig(dailyFree: 1000, costPerSpin: 20);
        $prizes = collect(range(0, 3))->map(fn ($i) => $this->createPrize(LotteryPrize::TYPE_NONE, ['name' => "P{$i}"]));

        $service = app(LotteryService::class);
        $counter = array_fill_keys($prizes->pluck('public_id')->all(), 0);
        $i = 0;
        $service->setRandomSource(function () use (&$i): float {
            return ($i++) / 1000;
        });

        for ($n = 0; $n < 1000; $n++) {
            $result = $service->draw($user);
            $counter[$result['record']->prize->public_id]++;
        }

        foreach ($counter as $count) {
            $this->assertSame(250, $count);
        }
    }

    public function test_client_supplied_prize_id_is_ignored_by_server(): void
    {
        $this->enableLottery();
        [, $token] = $this->loginAndConsent();
        $this->setLotteryConfig(dailyFree: 5, costPerSpin: 20);
        $prize = $this->createPrize(LotteryPrize::TYPE_POINTS, ['points_amount' => 50]);

        // 传入任意 prize_id（含不存在的），服务端不应据此决定结果
        $this->withToken($token)->postJson('/api/v1/growth/lottery/spin', ['prize_id' => $prize->public_id])
            ->assertCreated();
        $this->withToken($token)->postJson('/api/v1/growth/lottery/spin', ['prize_id' => 'not-exist'])
            ->assertCreated();
        $this->assertSame(2, LotteryRecord::query()->count());
    }

    public function test_spin_is_rate_limited_per_user(): void
    {
        $this->enableLottery();
        [, $token] = $this->loginAndConsent('18800000099');
        $this->setLotteryConfig(dailyFree: 1000, costPerSpin: 20);
        $this->createPrize(LotteryPrize::TYPE_NONE);

        $statuses = [];
        for ($i = 0; $i < 25; $i++) {
            $statuses[] = $this->withToken($token)->postJson('/api/v1/growth/lottery/spin')->status();
        }
        $this->assertContains(429, $statuses);
        $this->assertLessThanOrEqual(20, count(array_filter($statuses, fn ($s) => $s < 400)));
    }

    /* ---------------- helpers ---------------- */

    private function enableLottery(): void
    {
        FeatureFlag::query()->where('code', 'module_lottery')->update([
            'mode' => 'enabled',
            'rollout_percentage' => 100,
            'platform_modes' => ['h5' => 'enabled', 'wechat-mini' => 'enabled'],
        ]);
        Cache::flush();
    }

    private function setLotteryConfig(int $dailyFree, int $costPerSpin): void
    {
        LotteryActivityConfig::query()->whereKey(LotteryActivityConfig::SINGLETON_ID)->update([
            'daily_free_times' => $dailyFree,
            'point_cost_per_spin' => $costPerSpin,
        ]);
    }

    private function createPrize(string $type, array $extra = []): LotteryPrize
    {
        return LotteryPrize::query()->create(array_merge([
            'name' => '测试奖项',
            'prize_type' => $type,
            'weight' => 1,
            'sort' => 0,
            'is_enabled' => true,
        ], $extra));
    }

    private function createCouponTemplate(): CouponTemplate
    {
        $admin = AdminUser::query()->create([
            'account' => 'lottery-tpl-'.uniqid(),
            'display_name' => '抽奖券模板管理员',
            'password' => 'secret',
        ]);

        return CouponTemplate::query()->create([
            'name' => '测试优惠券',
            'cash_discount_cents' => 100,
            'points_discount' => 0,
            'minimum_cash_cents' => 0,
            'minimum_points' => 0,
            'valid_days' => 30,
            'total_quantity' => 100,
            'issued_quantity' => 0,
            'status' => 'active',
            'version' => 1,
            'created_by_admin_id' => $admin->id,
            'idempotency_key_hash' => hash('sha256', 'lottery-test-'.uniqid()),
        ]);
    }

    private function grantPoints(User $user, int $amount, string $eventKey): void
    {
        $this->ledger()->grantPoints($user, $amount, 'lottery', null, '测试积分', $eventKey);
    }

    private function ledger(): AssetLedgerService
    {
        return app(AssetLedgerService::class);
    }

    /**
     * @return array{0: User, 1: string}
     */
    private function loginAndConsent(string $phone = '18800000001'): array
    {
        $headers = ['X-Client-Platform' => 'h5-browser', 'X-Device-Id' => 'lottery-'.$phone];
        $this->postJson('/api/v1/auth/phone/verification-codes', ['phone' => $phone, 'purpose' => 'login'], $headers)
            ->assertAccepted();
        $login = $this->postJson('/api/v1/auth/phone/login', [
            'phone' => $phone, 'verification_code' => '246810',
        ], $headers)->assertOk();
        $token = $login->json('data.access_token');

        foreach ($this->withToken($token)->getJson('/api/v1/me/legal-consents/pending?scope=account')->json('data') as $index => $document) {
            $this->withToken($token)
                ->withHeaders(['Idempotency-Key' => 'lottery-consent-'.$phone.'-'.$index, 'X-Client-Platform' => 'h5-browser'])
                ->postJson('/api/v1/me/legal-consents', [
                    'legal_document_version_id' => $document['id'],
                    'action' => 'accept',
                    'acknowledge_service_restriction' => false,
                ])->assertCreated();
        }

        return [User::query()->where('public_id', $login->json('data.user.id'))->firstOrFail(), $token];
    }
}
