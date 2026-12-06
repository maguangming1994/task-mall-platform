<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Campus\Models\Campus;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SystemSettingDefinitionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CampusBackfillAndPlatformTaskTest extends TestCase
{
    use RefreshDatabase;

    private bool $rbacSeeded = false;

    public function test_super_admin_can_create_and_update_platform_wide_task(): void
    {
        $token = $this->tokenFor('platform-task-root', 'super_admin');
        $created = $this->withToken($token)->withHeaders(['Idempotency-Key' => 'platform-task-create-0001'])
            ->postJson('/api/v1/admin/tasks', $this->taskPayload(['is_platform_wide' => true]))
            ->assertCreated()
            ->assertJsonPath('data.is_platform_wide', true);
        $taskId = $created->json('data.id');
        $this->assertDatabaseHas('tasks', ['public_id' => $taskId, 'is_platform_wide' => true]);

        $updated = $this->withToken($token)->putJson("/api/v1/admin/tasks/{$taskId}", [
            ...$this->taskPayload(['is_platform_wide' => false]),
            'version' => $created->json('data.version'),
        ])->assertOk()->assertJsonPath('data.is_platform_wide', false);
        $this->assertDatabaseHas('tasks', ['public_id' => $taskId, 'is_platform_wide' => false]);

        $this->withToken($token)->putJson("/api/v1/admin/tasks/{$taskId}", [
            ...$this->taskPayload(['is_platform_wide' => true]),
            'version' => $updated->json('data.version'),
        ])->assertOk()->assertJsonPath('data.is_platform_wide', true);
    }

    public function test_non_super_admin_cannot_enable_platform_wide(): void
    {
        $this->seedRbac();
        $token = $this->tokenFor('platform-task-operator', 'platform_admin');

        $this->withToken($token)->withHeaders(['Idempotency-Key' => 'platform-task-denied-0001'])
            ->postJson('/api/v1/admin/tasks', $this->taskPayload(['is_platform_wide' => true]))
            ->assertForbidden();

        $this->withToken($token)->withHeaders(['Idempotency-Key' => 'platform-task-local-0001'])
            ->postJson('/api/v1/admin/tasks', $this->taskPayload(['is_platform_wide' => false]))
            ->assertCreated()
            ->assertJsonPath('data.is_platform_wide', false);
    }

    public function test_backfill_report_endpoints_return_latest_report_and_validation(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('backfill/20261206-103000-test-report.json', json_encode([
            'meta' => ['batch' => '20261206-103000-test', 'dry_run' => true, 'generated_at' => '2026-12-06T10:30:00+08:00', 'only' => 'users'],
            'users' => ['total_null' => 120, 'inferred' => 95, 'to_default' => 25],
            'ugc' => ['posts_null' => 40, 'items_null' => 12, 'activities_null' => 0, 'backfilled' => 49, 'conflicts' => 3],
            'tasks' => ['total_null' => 25, 'platform_wide' => 5, 'campus_backfill' => 18, 'to_draft' => 2],
            'redundant' => ['second_hand_orders' => 4, 'chat_conversations' => 2],
            'validation' => ['passed' => false, 'failures' => ['community_posts 仍有 40 条 campus_id 为 NULL']],
        ], JSON_UNESCAPED_UNICODE));
        Storage::disk('local')->put('backfill/20261206-103000-test-rollback.json', '[]');

        $token = $this->tokenFor('backfill-report-root', 'super_admin');

        $this->withToken($token)->getJson('/api/v1/admin/campus-backfill/reports')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.batch', '20261206-103000-test')
            ->assertJsonPath('data.items.0.dry_run', true)
            ->assertJsonPath('data.items.0.rollback_available', true)
            ->assertJsonPath('data.items.0.users.total_null', 120)
            ->assertJsonPath('data.items.0.validation.passed', false);

        $this->withToken($token)->getJson('/api/v1/admin/campus-backfill/reports/20261206-103000-test')
            ->assertOk()
            ->assertJsonPath('data.tasks.platform_wide', 5)
            ->assertJsonPath('data.ugc.conflicts', 3)
            ->assertJsonPath('data.validation.failures.0', 'community_posts 仍有 40 条 campus_id 为 NULL');

        $this->withToken($token)->getJson('/api/v1/admin/campus-backfill/reports/not-exists')
            ->assertNotFound();
    }

    public function test_backfill_command_writes_report_meta(): void
    {
        Storage::fake('local');
        Campus::query()->create([
            'public_id' => 'default-campus',
            'code' => 'DEFAULT',
            'name' => '默认学校',
            'catalog_type' => 'manual',
            'catalog_status' => 'listed',
            'status' => 'active',
        ]);
        User::factory()->count(2)->create(['campus_id' => null]);

        $this->artisan('campus:backfill', ['--dry-run' => true, '--only' => 'users', '--batch' => 'test-batch-001']);

        $path = 'backfill/test-batch-001-report.json';
        Storage::disk('local')->assertExists($path);
        $report = json_decode((string) Storage::disk('local')->get($path), true);
        $this->assertSame('test-batch-001', $report['meta']['batch']);
        $this->assertTrue($report['meta']['dry_run']);
        $this->assertSame(2, $report['users']['total_null']);
        Storage::disk('local')->assertMissing('backfill/test-batch-001-rollback.json');
    }

    private function seedRbac(): void
    {
        if ($this->rbacSeeded) {
            return;
        }
        $this->seed(RbacSeeder::class);
        $this->seed(SystemSettingDefinitionSeeder::class);
        $this->rbacSeeded = true;
    }

    private function tokenFor(string $account, string $roleCode): string
    {
        $this->seedRbac();
        if (AdminUser::query()->where('account', $account)->doesntExist()) {
            $admin = AdminUser::query()->create(['account' => $account, 'display_name' => $account, 'password' => 'AdminPassword12345!']);
            $admin->roles()->attach(Role::query()->where('code', $roleCode)->value('id'));
        }

        return $this->postJson('/api/v1/admin/auth/login', ['account' => $account, 'password' => 'AdminPassword12345!'])
            ->assertOk()
            ->json('data.access_token');
    }

    /** @return array<string,mixed> */
    private function taskPayload(array $overrides = []): array
    {
        return array_merge([
            'visibility' => 'public', 'category' => 'campaign', 'task_type' => 'one_time',
            'participation_mode' => 'claim_and_submit', 'verification_mode' => 'manual',
            'title' => '平台投放校验任务', 'description' => '用于验证平台投放开关。', 'tags' => [],
            'rewards' => [['type' => 'points', 'points' => 10]],
            'reward_budgets' => [['reward_sequence' => 1, 'budget_pool_id' => str_repeat('a', 26)]],
            'reward_quota_total' => 5, 'completion_window_hours' => 24, 'submission_limit' => 3,
            'review_deadline_hours' => 48, 'appeal_deadline_days' => 7, 'appeal_limit' => 1,
            'claim_starts_at' => now()->subMinute()->toIso8601String(),
            'claim_ends_at' => now()->addDays(2)->toIso8601String(),
            'submit_ends_at' => now()->addDays(3)->toIso8601String(),
            'steps' => [], 'rules' => [],
        ], $overrides);
    }
}
