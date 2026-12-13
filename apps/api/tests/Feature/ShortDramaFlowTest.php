<?php

namespace Tests\Feature;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Permission;
use App\Modules\Admin\Models\Role;
use App\Modules\ShortDrama\Jobs\PollShortDramaJob;
use App\Modules\ShortDrama\Jobs\SubmitShortDramaJob;
use App\Modules\ShortDrama\Models\ShortDramaLedger;
use App\Modules\ShortDrama\Models\ShortDramaProject;
use App\Modules\ShortDrama\Models\ShortDramaTenant;
use App\Modules\ShortDrama\Services\ShortDramaProjectService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ShortDramaFlowTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'ShortDramaPassword123!';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        Queue::fake();
    }

    public function test_tenant_project_hold_and_queue_are_persisted(): void
    {
        $token = $this->adminToken('operations_admin');
        $tenantResponse = $this->withToken($token)->postJson('/api/v1/admin/short-drama/tenants', [
            'name' => '华东短剧代理',
            'type' => 'agent',
            'credit_balance' => 1000,
            'monthly_quota' => 2000,
            'revenue_share' => 12.5,
            'region' => '华东',
        ])->assertCreated()->assertJsonPath('code', 'OK');
        $tenantId = $tenantResponse->json('data.id');
        $this->assertSame(26, strlen($tenantId));

        $response = $this->withToken($token)->postJson('/api/v1/admin/short-drama/projects', [
            'tenant_id' => $tenantId,
            'title' => '校园逆转',
            'story' => '第一集完整故事，主角发现被调换的录取通知书。',
            'episodes' => 2,
            'episode_duration' => 45,
            'ratio' => '9:16',
            'style' => '现实主义',
        ])->assertCreated()
            ->assertJsonPath('data.status', 'queued')
            ->assertJsonPath('data.estimated_credits', 480)
            ->assertJsonPath('data.progress', 0);

        $projectId = $response->json('data.id');
        $tenant = ShortDramaTenant::query()->where('public_id', $tenantId)->firstOrFail();
        $this->assertSame(520, $tenant->credit_balance);
        $this->assertSame(480, $tenant->monthly_used);
        $this->assertDatabaseHas('short_drama_ledgers', [
            'project_id' => ShortDramaProject::query()->where('public_id', $projectId)->value('id'),
            'type' => 'hold',
            'status' => 'held',
            'credits' => 480,
        ]);
        $this->assertDatabaseHas('short_drama_jobs', [
            'project_id' => ShortDramaProject::query()->where('public_id', $projectId)->value('id'),
            'stage' => 'video',
            'status' => 'queued',
        ]);
        Queue::assertPushed(SubmitShortDramaJob::class);

        $this->withToken($token)->getJson('/api/v1/admin/short-drama/projects/'.$projectId)
            ->assertOk()
            ->assertJsonPath('data.id', $projectId)
            ->assertJsonCount(1, 'data.jobs');
        $this->withToken($token)->getJson('/api/v1/admin/short-drama/dashboard')
            ->assertOk()
            ->assertJsonPath('data.projects.total', 1)
            ->assertJsonPath('data.credits.held', 480);
    }

    public function test_admin_console_payload_contains_display_names_stats_and_billing_summary(): void
    {
        $token = $this->adminToken('operations_admin');
        $tenant = $this->tenant(1000, 2000);
        $project = $this->createProject($token, $tenant);

        $this->withToken($token)->getJson('/api/v1/admin/short-drama/dashboard')
            ->assertOk()
            ->assertJsonPath('data.project_count', 1)
            ->assertJsonPath('data.processing_project_count', 1)
            ->assertJsonPath('data.tenant_count', 1)
            ->assertJsonPath('data.recent_projects.0.tenant_name', '测试短剧租户')
            ->assertJsonCount(1, 'data.recent_projects');

        $this->withToken($token)->getJson('/api/v1/admin/short-drama/tenants')
            ->assertOk()
            ->assertJsonPath('data.items.0.project_count', 1);
        $this->withToken($token)->getJson('/api/v1/admin/short-drama/projects')
            ->assertOk()
            ->assertJsonPath('data.items.0.tenant_name', '测试短剧租户');
        $this->withToken($token)->getJson('/api/v1/admin/short-drama/jobs')
            ->assertOk()
            ->assertJsonPath('data.items.0.project_title', '真实生成测试')
            ->assertJsonPath('data.items.0.tenant_name', '测试短剧租户');
        $this->withToken($token)->getJson('/api/v1/admin/short-drama/ledger')
            ->assertOk()
            ->assertJsonPath('data.items.0.project_title', '真实生成测试')
            ->assertJsonPath('data.items.0.tenant_name', '测试短剧租户')
            ->assertJsonPath('data.summary.pending_credits', 280)
            ->assertJsonPath('data.summary.total_consumed_credits', 0);

        $this->assertSame(720, $tenant->fresh()->credit_balance);
        $this->assertNotNull($project->fresh());
    }

    public function test_insufficient_balance_creates_no_project_or_hold(): void
    {
        $token = $this->adminToken('operations_admin');
        $tenant = $this->tenant(100, 1000);

        $this->withToken($token)->postJson('/api/v1/admin/short-drama/projects', [
            'tenant_id' => $tenant->public_id,
            'title' => '余额不足项目',
            'story' => '完整故事内容。',
            'episodes' => 1,
        ])->assertStatus(422)->assertJsonPath('code', 'INSUFFICIENT_CREDITS');

        $this->assertSame(100, $tenant->fresh()->credit_balance);
        $this->assertSame(0, $tenant->fresh()->monthly_used);
        $this->assertDatabaseCount('short_drama_projects', 0);
        $this->assertDatabaseCount('short_drama_jobs', 0);
        $this->assertDatabaseCount('short_drama_ledgers', 0);
        Queue::assertNothingPushed();
    }

    public function test_real_provider_submit_and_poll_enter_review_then_library(): void
    {
        config([
            'services.ai_lab.providers.video.base_url' => 'https://short-drama-video.test',
            'services.ai_lab.providers.video.api_key' => 'sk-test',
            'services.ai_lab.providers.video.model' => 'wan2.5-i2v-preview',
        ]);
        Http::fake(function ($request) {
            if ($request->method() === 'POST') {
                return Http::response([
                    'request_id' => 'req-short-1',
                    'output' => ['task_id' => 'provider-task-1', 'task_status' => 'PENDING'],
                ]);
            }

            return Http::response([
                'request_id' => 'req-short-2',
                'output' => [
                    'task_id' => 'provider-task-1',
                    'task_status' => 'SUCCEEDED',
                    'video_url' => 'https://cdn.test/real-short-drama.mp4',
                ],
            ]);
        });

        $token = $this->adminToken('operations_admin');
        $tenant = $this->tenant(1000, 2000);
        $story = '完整故事：第一集雨中相遇，第二集揭开身份，第三集共同完成救赎。';
        $project = $this->createProject($token, $tenant, ['story' => $story, 'episodes' => 1]);
        $job = $project->jobs()->firstOrFail();

        (new SubmitShortDramaJob($job->id))->handle(app(ShortDramaProjectService::class));
        $this->assertSame('running', $job->fresh()->status);
        $this->assertSame('provider-task-1', $job->fresh()->provider_task_id);
        Queue::assertPushed(PollShortDramaJob::class);

        (new PollShortDramaJob($job->id))->handle(app(ShortDramaProjectService::class));
        $project->refresh();
        $this->assertSame('pending_review', $project->status);
        $this->assertSame('https://cdn.test/real-short-drama.mp4', $project->output_url);
        $this->assertSame(280, $project->actual_credits);
        $this->assertSame('succeeded', $job->fresh()->status);
        $this->assertSame('settled', ShortDramaLedger::query()->where('job_id', $job->id)->where('type', 'hold')->value('status'));
        $this->assertDatabaseHas('short_drama_ledgers', ['job_id' => $job->id, 'type' => 'settle', 'credits' => 280]);
        $this->assertDatabaseHas('short_drama_reviews', ['project_id' => $project->id, 'status' => 'pending', 'target_type' => 'film']);

        Http::assertSent(function ($request) use ($story): bool {
            return $request->method() === 'POST'
                && $request['model'] === 'wan2.5-i2v-preview'
                && str_contains($request['input']['prompt'], $story)
                && str_contains($request['input']['prompt'], '"episodes":1')
                && $request['parameters']['duration'] === 60;
        });

        $this->withToken($token)->getJson('/api/v1/admin/short-drama/reviews')
            ->assertOk()
            ->assertJsonPath('data.items.0.project_title', '真实生成测试')
            ->assertJsonPath('data.items.0.tenant_name', '测试短剧租户');

        $this->withToken($token)->postJson('/api/v1/admin/short-drama/projects/'.$project->public_id.'/review', [
            'decision' => 'approved',
            'risk_level' => 'low',
            'note' => '画面与故事一致。',
        ])->assertOk()->assertJsonPath('data.status', 'completed');

        $this->withToken($token)->getJson('/api/v1/admin/short-drama/library')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $project->public_id)
            ->assertJsonPath('data.items.0.output_url', 'https://cdn.test/real-short-drama.mp4');
    }

    public function test_provider_failure_refunds_and_retry_creates_a_new_hold_and_job(): void
    {
        config([
            'services.ai_lab.providers.video.base_url' => 'https://short-drama-video.test',
            'services.ai_lab.providers.video.api_key' => 'sk-test',
            'services.ai_lab.providers.video.model' => 'wan2.5-i2v-preview',
        ]);
        Http::fake(['https://short-drama-video.test/*' => Http::response(['message' => 'provider unavailable'], 502)]);
        $token = $this->adminToken('operations_admin');
        $tenant = $this->tenant(1000, 2000);
        $project = $this->createProject($token, $tenant);
        $job = $project->jobs()->firstOrFail();

        (new SubmitShortDramaJob($job->id))->handle(app(ShortDramaProjectService::class));

        $this->assertSame('failed', $project->fresh()->status);
        $this->assertSame('failed', $job->fresh()->status);
        $this->assertSame(1000, $tenant->fresh()->credit_balance);
        $this->assertSame(0, $tenant->fresh()->monthly_used);
        $this->assertSame('refunded', ShortDramaLedger::query()->where('job_id', $job->id)->where('type', 'hold')->value('status'));
        $this->assertDatabaseHas('short_drama_ledgers', ['job_id' => $job->id, 'type' => 'refund', 'credits' => 280]);
        $this->assertSame(0, $project->fresh()->actual_credits);
        $this->assertNull($project->fresh()->output_url);

        $response = $this->withToken($token)->postJson('/api/v1/admin/short-drama/projects/'.$project->public_id.'/retry')
            ->assertCreated()->assertJsonPath('data.status', 'queued');
        $this->assertSame(720, $tenant->fresh()->credit_balance);
        $this->assertSame(280, $tenant->fresh()->monthly_used);
        $this->assertSame(2, $project->jobs()->count());
        $this->assertDatabaseHas('short_drama_jobs', ['project_id' => $project->id, 'attempt' => 2, 'status' => 'queued']);
        $this->assertCount(2, $response->json('data.jobs'));
    }

    public function test_unconfigured_provider_fails_and_refunds_instead_of_faking_success(): void
    {
        config(['services.ai_lab.providers.video.api_key' => '']);
        Http::fake();
        $token = $this->adminToken('operations_admin');
        $tenant = $this->tenant(500, 1000);
        $project = $this->createProject($token, $tenant);
        $job = $project->jobs()->firstOrFail();

        (new SubmitShortDramaJob($job->id))->handle(app(ShortDramaProjectService::class));

        $this->assertSame('failed', $project->fresh()->status);
        $this->assertSame('failed', $job->fresh()->status);
        $this->assertSame(500, $tenant->fresh()->credit_balance);
        $this->assertSame(0, $tenant->fresh()->monthly_used);
        $this->assertDatabaseHas('short_drama_ledgers', ['job_id' => $job->id, 'type' => 'refund', 'credits' => 280]);
        Http::assertNothingSent();
    }

    public function test_view_permission_does_not_grant_tenant_or_project_writes(): void
    {
        $role = Role::query()->create([
            'code' => 'short_drama_viewer_test',
            'name' => '短剧只读测试',
            'scope' => Role::SCOPE_GLOBAL,
            'system_role' => false,
        ]);
        $role->permissions()->attach(Permission::query()->where('code', 'short_drama.view')->value('id'));
        $token = $this->adminToken($role->code);

        $this->withToken($token)->getJson('/api/v1/admin/short-drama/dashboard')->assertOk();
        $this->withToken($token)->getJson('/api/v1/admin/short-drama/reviews')->assertOk();
        $this->withToken($token)->postJson('/api/v1/admin/short-drama/tenants', [
            'name' => '越权租户', 'type' => 'tenant',
        ])->assertForbidden()->assertJsonPath('code', 'ADMIN_PERMISSION_DENIED');
        $this->withToken($token)->postJson('/api/v1/admin/short-drama/projects', [
            'tenant_id' => '01ARZ3NDEKTSV4RRFFQ69G5FAV',
            'title' => '越权项目',
            'story' => '不应写入。',
            'episodes' => 1,
        ])->assertForbidden()->assertJsonPath('code', 'ADMIN_PERMISSION_DENIED');
        $this->assertDatabaseCount('short_drama_projects', 0);

        $this->withHeaders(['Authorization' => ''])->getJson('/api/v1/admin/short-drama/dashboard')
            ->assertUnauthorized()->assertJsonPath('code', 'ADMIN_AUTH_REQUIRED');
    }

    public function test_source_file_is_private_supplement_and_does_not_replace_story_validation(): void
    {
        Storage::fake('local');
        $token = $this->adminToken('operations_admin');
        $tenant = $this->tenant(1000, 1000);

        $response = $this->withToken($token)->post('/api/v1/admin/short-drama/source-files', [
            'file' => UploadedFile::fake()->createWithContent('supplement.txt', '仅作补充材料'),
        ])->assertCreated()->assertJsonPath('code', 'OK');
        Storage::disk('local')->assertExists($response->json('data.source_path'));

        $this->withToken($token)->postJson('/api/v1/admin/short-drama/projects', [
            'tenant_id' => $tenant->public_id,
            'title' => '缺少故事',
            'source_path' => $response->json('data.source_path'),
            'source_name' => 'supplement.txt',
            'episodes' => 1,
        ])->assertStatus(422)->assertJsonPath('code', 'VALIDATION_FAILED');
        $this->assertDatabaseCount('short_drama_projects', 0);

        $this->withToken($token)->postJson('/api/v1/admin/short-drama/projects', [
            'tenant_id' => $tenant->public_id,
            'title' => '带补充材料项目',
            'story' => '完整故事正文，补充材料仅用于制作参考。',
            'source_path' => $response->json('data.source_path'),
            'source_name' => $response->json('data.source_name'),
            'episodes' => 1,
        ])->assertCreated()
            ->assertJsonPath('data.source_name', 'supplement.txt')
            ->assertJsonPath('data.source_path', $response->json('data.source_path'));
        $this->assertDatabaseCount('short_drama_projects', 1);
    }

    private function tenant(int $balance, int $quota): ShortDramaTenant
    {
        return ShortDramaTenant::query()->create([
            'name' => '测试短剧租户',
            'type' => 'tenant',
            'status' => 'active',
            'credit_balance' => $balance,
            'monthly_quota' => $quota,
            'monthly_used' => 0,
            'revenue_share' => 0,
        ]);
    }

    private function createProject(string $token, ShortDramaTenant $tenant, array $overrides = []): ShortDramaProject
    {
        $response = $this->withToken($token)->postJson('/api/v1/admin/short-drama/projects', array_merge([
            'tenant_id' => $tenant->public_id,
            'title' => '真实生成测试',
            'story' => '完整故事内容，包含开端、冲突与结局。',
            'episodes' => 1,
            'episode_duration' => 60,
        ], $overrides))->assertCreated();

        return ShortDramaProject::query()->with('jobs')->where('public_id', $response->json('data.id'))->firstOrFail();
    }

    private function adminToken(string $roleCode): string
    {
        $account = 'short-drama-'.strtolower(str_replace('_', '-', $roleCode));
        $admin = AdminUser::query()->create([
            'account' => $account,
            'display_name' => '短剧测试管理员',
            'password' => self::PASSWORD,
            'status' => 'active',
        ]);
        $admin->roles()->attach(Role::query()->where('code', $roleCode)->value('id'));

        return $this->postJson('/api/v1/admin/auth/login', [
            'account' => $account,
            'password' => self::PASSWORD,
        ])->assertOk()->json('data.access_token');
    }
}
