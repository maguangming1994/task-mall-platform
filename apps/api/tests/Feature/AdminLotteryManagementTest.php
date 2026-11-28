<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Growth\Models\LotteryActivityConfig;
use App\Modules\Growth\Models\LotteryPrize;
use App\Modules\Growth\Models\LotteryRecord;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminLotteryManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_admin_can_create_update_toggle_and_delete_prizes(): void
    {
        $token = $this->adminToken('lottery-ops', 'super_admin');

        $this->withToken($token)->getJson('/api/v1/admin/lottery/prizes')
            ->assertOk()->assertJsonCount(0, 'data.items');

        $created = $this->withToken($token)->postJson('/api/v1/admin/lottery/prizes', [
            'name' => '50 积分', 'prize_type' => 'points', 'points_amount' => 50,
            'weight' => 10, 'sort' => 1, 'is_enabled' => true,
        ])->assertCreated()->assertJsonPath('data.prize_type', 'points');

        $this->withToken($token)->getJson('/api/v1/admin/lottery/prizes')
            ->assertOk()->assertJsonCount(1, 'data.items');

        $prizeId = $created->json('data.public_id');
        $this->withToken($token)->putJson("/api/v1/admin/lottery/prizes/{$prizeId}", [
            'name' => '100 积分', 'prize_type' => 'points', 'points_amount' => 100,
            'weight' => 5, 'sort' => 1, 'is_enabled' => true,
        ])->assertOk()->assertJsonPath('data.name', '100 积分');

        // 停用前必须至少保留一个启用奖项：先新增第二个，再停用/启用第一个
        $second = $this->withToken($token)->postJson('/api/v1/admin/lottery/prizes', [
            'name' => '谢谢参与', 'prize_type' => 'none', 'weight' => 1, 'sort' => 2, 'is_enabled' => true,
        ])->assertCreated();
        $secondId = $second->json('data.public_id');

        $this->withToken($token)->patchJson("/api/v1/admin/lottery/prizes/{$prizeId}/toggle", ['is_enabled' => false])
            ->assertOk()->assertJsonPath('data.is_enabled', false);
        $this->withToken($token)->patchJson("/api/v1/admin/lottery/prizes/{$prizeId}/toggle", ['is_enabled' => true])
            ->assertOk()->assertJsonPath('data.is_enabled', true);

        $this->withToken($token)->deleteJson("/api/v1/admin/lottery/prizes/{$secondId}")->assertOk();
        $this->withToken($token)->getJson('/api/v1/admin/lottery/prizes')
            ->assertOk()->assertJsonCount(1, 'data.items');
    }

    public function test_prize_validation_rejects_invalid_definitions(): void
    {
        $token = $this->adminToken('lottery-validate', 'super_admin');

        // 积分类未给面值
        $this->withToken($token)->postJson('/api/v1/admin/lottery/prizes', [
            'name' => '积分', 'prize_type' => 'points', 'weight' => 1, 'is_enabled' => true,
        ])->assertStatus(422);

        // 券类未关联模板
        $this->withToken($token)->postJson('/api/v1/admin/lottery/prizes', [
            'name' => '券', 'prize_type' => 'coupon', 'weight' => 1, 'is_enabled' => true,
        ])->assertStatus(422);

        // 先建一个启用奖项，再尝试停用最后一个 → 422
        $this->withToken($token)->postJson('/api/v1/admin/lottery/prizes', [
            'name' => '积分', 'prize_type' => 'points', 'points_amount' => 10,
            'weight' => 1, 'is_enabled' => true,
        ])->assertCreated();
        $only = LotteryPrize::query()->first();
        $this->withToken($token)->patchJson("/api/v1/admin/lottery/prizes/{$only->public_id}/toggle", ['is_enabled' => false])
            ->assertStatus(422);
    }

    public function test_activity_config_update_hot_reloads_on_user_endpoint(): void
    {
        $token = $this->adminToken('lottery-config', 'super_admin');

        $this->withToken($token)->putJson('/api/v1/admin/lottery/config', [
            'daily_free_times' => 7, 'point_cost_per_spin' => 88, 'rule_text' => '活动规则',
        ])->assertOk()
            ->assertJsonPath('data.daily_free_times', 7)
            ->assertJsonPath('data.point_cost_per_spin', 88);

        // 用户端 show 接口立即读到新值（无缓存）
        $this->enableLottery();
        $userToken = $this->userLoginAndConsent();
        $this->withToken($userToken)->getJson('/api/v1/growth/lottery')
            ->assertOk()
            ->assertJsonPath('data.daily_free_times', 7)
            ->assertJsonPath('data.point_cost_per_spin', 88)
            ->assertJsonPath('data.user_state.free_remaining', 7);
    }

    public function test_admin_can_list_records_and_ship_physical_prize(): void
    {
        $token = $this->adminToken('lottery-ship', 'super_admin');

        $user = User::query()->create(['phone' => '18800000077', 'nickname' => '实物用户']);
        $prize = LotteryPrize::query()->create([
            'name' => '周边', 'prize_type' => 'physical', 'weight' => 1, 'is_enabled' => true,
        ]);
        $record = LotteryRecord::query()->create([
            'user_id' => $user->id,
            'prize_id' => $prize->id,
            'prize_snapshot' => ['name' => '周边', 'prize_type' => 'physical'],
            'prize_type' => 'physical',
            'cost_type' => 'free',
            'status' => LotteryRecord::STATUS_PENDING_SHIPMENT,
            'reward_event_key' => 'ship-test-1',
            'shipping_address' => ['recipient' => '张三', 'phone' => '13800000000', 'region' => '北京', 'detail' => '中关村'],
        ]);

        $this->withToken($token)->getJson('/api/v1/admin/lottery/records')
            ->assertOk()->assertJsonCount(1, 'data.data');

        $this->withToken($token)->postJson("/api/v1/admin/lottery/records/{$record->public_id}/ship", [
            'logistics_company' => '顺丰速运', 'tracking_no' => 'SF1234567890',
        ])->assertOk()
            ->assertJsonPath('data.status', LotteryRecord::STATUS_SHIPPED)
            ->assertJsonPath('data.logistics_company', '顺丰速运');

        $this->assertDatabaseHas('operation_logs', [
            'action' => 'lottery.record.ship',
            'subject_id' => $record->public_id,
        ]);

        // 非待发货状态不可重复发货
        $this->withToken($token)->postJson("/api/v1/admin/lottery/records/{$record->public_id}/ship", [
            'logistics_company' => '其他', 'tracking_no' => 'OTHER',
        ])->assertStatus(422);
    }

    public function test_admin_without_operations_permission_is_forbidden(): void
    {
        $reviewerToken = $this->adminToken('lottery-reviewer', 'task_reviewer');

        $this->withToken($reviewerToken)->getJson('/api/v1/admin/lottery/prizes')->assertForbidden();
        $this->withToken($reviewerToken)->getJson('/api/v1/admin/lottery/config')->assertForbidden();
        $this->withToken($reviewerToken)->getJson('/api/v1/admin/lottery/records')->assertForbidden();
    }

    /* ---------------- helpers ---------------- */

    private function adminToken(string $account, string $role): string
    {
        $admin = AdminUser::query()->create([
            'account' => $account,
            'display_name' => $account,
            'password' => 'AdminPassword12345!',
        ]);
        $admin->roles()->attach(Role::query()->where('code', $role)->value('id'));

        return $this->postJson('/api/v1/admin/auth/login', [
            'account' => $account,
            'password' => 'AdminPassword12345!',
        ])->assertOk()->json('data.access_token');
    }

    private function enableLottery(): void
    {
        \App\Modules\Operations\Models\FeatureFlag::query()->where('code', 'module_lottery')->update([
            'mode' => 'enabled', 'rollout_percentage' => 100,
            'platform_modes' => ['h5' => 'enabled', 'wechat-mini' => 'enabled'],
        ]);
        \Illuminate\Support\Facades\Cache::flush();
    }

    private function userLoginAndConsent(): string
    {
        $headers = ['X-Client-Platform' => 'h5-browser', 'X-Device-Id' => 'lottery-admin-18800000001'];
        $this->postJson('/api/v1/auth/phone/verification-codes', ['phone' => '18800000001', 'purpose' => 'login'], $headers)
            ->assertAccepted();
        $token = $this->postJson('/api/v1/auth/phone/login', [
            'phone' => '18800000001', 'verification_code' => '246810',
        ], $headers)->assertOk()->json('data.access_token');

        foreach ($this->withToken($token)->getJson('/api/v1/me/legal-consents/pending?scope=account')->json('data') as $index => $document) {
            $this->withToken($token)
                ->withHeaders(['Idempotency-Key' => 'lottery-admin-consent-'.$index, 'X-Client-Platform' => 'h5-browser'])
                ->postJson('/api/v1/me/legal-consents', [
                    'legal_document_version_id' => $document['id'],
                    'action' => 'accept',
                    'acknowledge_service_restriction' => false,
                ])->assertCreated();
        }

        return $token;
    }
}
