<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Circle\Models\Circle;
use App\Modules\Task\Models\Task;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SystemSettingDefinitionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 后台任务挂圈：圈内任务只在对应圈子壳内可见、可领取，不进入学校任务大厅。
 */
class CircleTaskBindingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_admin_can_bind_task_to_circle_and_only_circle_members_can_access(): void
    {
        $circle = $this->createCodeCircle('TASKCIRCLE2026');
        $adminToken = $this->adminToken();
        $pool = $this->withToken($adminToken)->withHeaders(['Idempotency-Key' => 'circle-task-pool-create-01'])
            ->postJson('/api/v1/admin/reward-budget-pools', [
                'name' => '圈内任务积分池', 'asset_type' => 'points', 'total_amount' => 1000, 'reason' => '圈内任务测试预算。',
            ])->assertCreated()->json('data');

        $payload = $this->taskPayload($pool['id'], $circle->public_id);
        $created = $this->withToken($adminToken)->withHeaders(['Idempotency-Key' => 'circle-task-create-0001'])
            ->postJson('/api/v1/admin/tasks', $payload)
            ->assertCreated()
            ->assertJsonPath('data.circle_id', $circle->public_id)
            ->assertJsonPath('data.circle.name', '圈子任务测试圈');
        $taskId = $created->json('data.id');
        $this->assertSame($circle->id, Task::query()->where('public_id', $taskId)->value('circle_id'));

        $this->withToken($adminToken)->withHeaders(['Idempotency-Key' => 'circle-task-publish-0001'])
            ->postJson("/api/v1/admin/tasks/{$taskId}/status", ['action' => 'publish', 'reason' => '圈内任务发布。'])
            ->assertOk()
            ->assertJsonPath('data.status', 'published');

        [$memberToken] = $this->phoneLoginWithConsent('13800139601');
        $this->withToken($memberToken)->postJson('/api/v1/circles/join-by-code', ['code' => 'TASKCIRCLE2026'])->assertOk();
        [$outsiderToken] = $this->phoneLoginWithConsent('13800139602');

        // 圈成员在圈子壳内能看到任务
        $this->withToken($memberToken)
            ->withHeaders(['X-Circle-Id' => $circle->public_id])
            ->getJson("/api/v1/circles/{$circle->public_id}/tasks")
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $taskId);

        // 学校任务大厅不混入圈内任务
        $hallIds = collect($this->withToken($memberToken)->getJson('/api/v1/tasks')->assertOk()->json('data.items'))->pluck('id');
        $this->assertFalse($hallIds->contains($taskId), '圈内任务不应进入学校任务大厅');

        // 非成员即使带圈子头也看不到详情，也领不到任务
        $this->withToken($outsiderToken)
            ->withHeaders(['X-Circle-Id' => $circle->public_id])
            ->getJson("/api/v1/tasks/{$taskId}")
            ->assertNotFound();
        $this->withToken($outsiderToken)
            ->withHeaders(['X-Circle-Id' => $circle->public_id, 'Idempotency-Key' => 'circle-task-outsider-claim'])
            ->postJson("/api/v1/tasks/{$taskId}/claims")
            ->assertStatus(403);

        // 成员不带圈子上下文时也不能从学校入口打开圈内任务
        $this->withToken($memberToken)->withHeaders(['X-Circle-Id' => ''])
            ->getJson("/api/v1/tasks/{$taskId}")->assertNotFound();

        $this->withToken($memberToken)
            ->withHeaders(['X-Circle-Id' => $circle->public_id])
            ->getJson("/api/v1/tasks/{$taskId}")
            ->assertOk()
            ->assertJsonPath('data.id', $taskId);

        $claimId = $this->withToken($memberToken)
            ->withHeaders(['X-Circle-Id' => $circle->public_id, 'X-Entry-Channel' => 'circle', 'Idempotency-Key' => 'circle-task-member-claim'])
            ->postJson("/api/v1/tasks/{$taskId}/claims")
            ->assertCreated()->json('data.id');

        $this->withToken($memberToken)->getJson("/api/v1/circles/{$circle->public_id}/tasks")
            ->assertOk()->assertJsonPath('data.items.0.my_claim_id', $claimId);

        $this->withToken($memberToken)
            ->withHeaders(['Idempotency-Key' => 'circle-task-incomplete-evidence'])
            ->postJson("/api/v1/task-claims/{$claimId}/submissions", [
                'content' => ['public_data' => ['url' => 'https://example.org/study']],
            ])->assertUnprocessable()->assertJsonStructure(['details' => ['errors' => ['content.public_data.screenshot_file_id']]]);

        $this->withToken($memberToken)
            ->withHeaders(['Idempotency-Key' => 'circle-task-member-submit'])
            ->postJson("/api/v1/task-claims/{$claimId}/submissions", [
                'text' => '已完成英语阅读并整理三道错题。', 'fields' => [], 'file_ids' => [],
            ])->assertCreated();
        $this->withToken($memberToken)->getJson("/api/v1/task-claims/{$claimId}/submissions")
            ->assertOk()->assertJsonCount(1, 'data.items');
    }

    public function test_update_without_circle_id_keeps_existing_circle_binding(): void
    {
        $circle = $this->createCodeCircle('TASKKEEPCIRCLE');
        $adminToken = $this->adminToken('circle-keep-admin');
        $pool = $this->withToken($adminToken)->withHeaders(['Idempotency-Key' => 'circle-keep-pool-01'])
            ->postJson('/api/v1/admin/reward-budget-pools', [
                'name' => '圈内任务保留积分池', 'asset_type' => 'points', 'total_amount' => 1000, 'reason' => '圈内任务绑定保留测试。',
            ])->assertCreated()->json('data');

        $taskId = $this->withToken($adminToken)->withHeaders(['Idempotency-Key' => 'circle-keep-task-01'])
            ->postJson('/api/v1/admin/tasks', $this->taskPayload($pool['id'], $circle->public_id))
            ->assertCreated()->json('data.id');
        $this->withToken($adminToken)->withHeaders(['Idempotency-Key' => 'circle-keep-publish-01'])
            ->postJson("/api/v1/admin/tasks/{$taskId}/status", ['action' => 'publish', 'reason' => '圈内任务发布。'])
            ->assertOk();

        // 不带 circle_id 的保存（例如其他页面改标题）不应清空已有关联。
        $payload = $this->taskPayload($pool['id'], $circle->public_id);
        unset($payload['circle_id']);
        $payload['title'] = '圈子专属打卡任务（改标题）';
        $version = (int) Task::query()->where('public_id', $taskId)->value('lock_version');
        $this->withToken($adminToken)
            ->putJson("/api/v1/admin/tasks/{$taskId}", [...$payload, 'version' => $version])
            ->assertOk()
            ->assertJsonPath('data.status', 'published');

        $this->assertSame($circle->id, Task::query()->where('public_id', $taskId)->value('circle_id'), '未携带 circle_id 的保存不应清空归属圈子');

        [$memberToken] = $this->phoneLoginWithConsent('13800139611');
        $this->withToken($memberToken)->postJson('/api/v1/circles/join-by-code', ['code' => 'TASKKEEPCIRCLE'])->assertOk();
        $this->withToken($memberToken)
            ->withHeaders(['X-Circle-Id' => $circle->public_id])
            ->getJson("/api/v1/circles/{$circle->public_id}/tasks")
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $taskId);
    }

    private function createCodeCircle(string $code): Circle
    {
        return Circle::query()->create([
            'campus_id' => null,
            'access_mode' => Circle::ACCESS_CODE,
            'join_code' => $code,
            'name' => '圈子任务测试圈',
            'description' => '验证圈内任务可见性与领取。',
            'category' => 'study',
            'is_published' => true,
        ]);
    }

    /** @return array<string, mixed> */
    private function taskPayload(string $poolId, string $circleId): array
    {
        return [
            'visibility' => 'public', 'category' => 'campaign', 'task_type' => 'one_time',
            'participation_mode' => 'claim_and_submit', 'verification_mode' => 'manual',
            'title' => '圈子专属打卡任务', 'description' => '在圈内提交真实完成材料。',
            'circle_id' => $circleId,
            'rewards' => [['type' => 'points', 'points' => 10]],
            'reward_budgets' => [['reward_sequence' => 1, 'budget_pool_id' => $poolId]],
            'reward_quota_total' => 3, 'completion_window_hours' => 24, 'submission_limit' => 3,
            'review_deadline_hours' => 48, 'appeal_deadline_days' => 7, 'appeal_limit' => 1,
            'claim_starts_at' => now()->subMinute()->toIso8601String(),
            'claim_ends_at' => now()->addDays(5)->toIso8601String(),
            'submit_ends_at' => now()->addDays(7)->toIso8601String(),
            'rules' => [],
        ];
    }

    private function adminToken(string $account = 'circle-task-admin'): string
    {
        $this->seed(RbacSeeder::class);
        $this->seed(SystemSettingDefinitionSeeder::class);
        $admin = AdminUser::query()->create(['account' => $account, 'display_name' => $account, 'password' => 'AdminPassword12345!']);
        $admin->roles()->attach(Role::query()->where('code', 'super_admin')->value('id'));

        return $this->postJson('/api/v1/admin/auth/login', ['account' => $account, 'password' => 'AdminPassword12345!'])
            ->assertOk()->json('data.access_token');
    }

    /**
     * 登录并完成账号 + 任务范围法务同意，但不绑定校区。
     *
     * @return array{0: string, 1: User}
     */
    private function phoneLoginWithConsent(string $phone): array
    {
        $headers = ['X-Client-Platform' => 'h5-browser', 'X-Device-Id' => 'circle-task-'.$phone];
        $this->postJson('/api/v1/auth/phone/verification-codes', ['phone' => $phone, 'purpose' => 'login'], $headers)->assertAccepted();
        $login = $this->postJson('/api/v1/auth/phone/login', ['phone' => $phone, 'verification_code' => '246810'], $headers)->assertOk();
        $token = $login->json('data.access_token');

        foreach (['account', 'task'] as $scope) {
            $pending = $this->withToken($token)->getJson('/api/v1/me/legal-consents/pending?scope='.$scope)->json('data');
            foreach ($pending as $index => $document) {
                $this->withToken($token)->withHeaders([
                    'Idempotency-Key' => 'circle-task-consent-'.$phone.'-'.$scope.'-'.$index,
                    'X-Client-Platform' => 'h5-browser',
                ])->postJson('/api/v1/me/legal-consents', [
                    'legal_document_version_id' => $document['id'],
                    'action' => 'accept',
                    'acknowledge_service_restriction' => false,
                ])->assertCreated();
            }
        }

        $user = User::query()->where('public_id', $login->json('data.user.id'))->firstOrFail();

        return [$token, $user];
    }
}
