<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Task\Models\Task;
use App\Modules\Task\Models\TaskPublicDataCollectorSetting;
use App\Modules\Task\Models\TaskPublicDataEvidence;
use App\Modules\Task\Services\TaskClaimService;
use App\Modules\Task\Services\TaskPublicDataCollectorGuard;
use App\Modules\Task\Services\TaskPublicDataCollectorModeService;
use App\Modules\Task\Services\TaskPublicDataEvidenceService;
use App\Modules\Task\Services\TaskPublicScreenshotOcrService;
use App\Modules\Task\Services\TaskSubmissionService;
use App\Modules\Task\Services\XiaohongshuPublicDataCollector;
use App\Modules\Upload\Models\UploadedFile;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SystemSettingDefinitionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TaskPublicDataEvidenceTest extends TestCase
{
    use RefreshDatabase;

    private const NOTE_ID = '6b099b42000000002b037982';

    public function test_enabled_task_requires_url_and_screenshot_and_creates_evidence(): void
    {
        config()->set('services.task_public_data.collector.enabled', false);
        config()->set('services.task_public_data.ocr.enabled', false);
        $task = $this->publishedTask('public-data-submit');
        $user = User::factory()->create(['status' => 'active', 'phone_verified_at' => now()]);
        $claim = app(TaskClaimService::class)->claim($user, $task, 'public-data-claim');
        $this->assertTrue($claim->task_snapshot['public_data_verification']['enabled']);
        $screenshot = $this->cleanFile($user, 'public-data-shot');
        $service = app(TaskSubmissionService::class);

        try {
            $service->submit($user, $claim, ['text' => '缺少公开链接与截图', 'fields' => []], [$screenshot->public_id], 'public-data-missing');
            $this->fail('Expected public data validation error.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('public_data.url', $exception->errors());
            $this->assertArrayHasKey('public_data.screenshot_file_id', $exception->errors());
        }

        $submission = $service->submit($user, $claim, [
            'text' => '已发布小红书笔记。',
            'fields' => [],
            'public_data' => [
                'url' => 'https://www.xiaohongshu.com/explore/'.self::NOTE_ID.'?xsec_token=abc123&xsec_source=pc&utm_source=share',
                'screenshot_file_id' => $screenshot->public_id,
            ],
        ], [], 'public-data-valid');

        $evidence = TaskPublicDataEvidence::query()->where('task_submission_id', $submission->id)->firstOrFail();
        $this->assertStringContainsString(self::NOTE_ID, $evidence->original_url);
        $this->assertSame($screenshot->public_id, $evidence->screenshot_file_id);
        $this->assertSame(20.0, (float) $evidence->threshold_snapshot['relative_threshold_percent']);
        $this->assertSame(10, $evidence->threshold_snapshot['absolute_threshold']);
        $this->assertContains($screenshot->public_id, $submission->file_public_ids);
        $this->assertSame('unavailable', $evidence->link_status);
        $this->assertSame('unavailable', $evidence->ocr_status);
        $this->assertSame('unavailable', $evidence->source_state);
        $this->assertNotNull($evidence->compared_at);
    }

    public function test_comparison_counts_warnings_only_when_both_sources_have_the_metric(): void
    {
        $task = $this->publishedTask('public-data-compare');
        $user = User::factory()->create(['status' => 'active', 'phone_verified_at' => now()]);
        $claim = app(TaskClaimService::class)->claim($user, $task, 'public-data-compare-claim');
        $screenshot = $this->cleanFile($user, 'public-data-compare-shot');
        $submission = app(TaskSubmissionService::class)->submit($user, $claim, [
            'text' => '待比对公开数据。', 'fields' => [],
            'public_data' => [
                'url' => 'https://www.xiaohongshu.com/explore/'.self::NOTE_ID,
                'screenshot_file_id' => $screenshot->public_id,
            ],
        ], [], 'public-data-compare-submit');
        $evidence = TaskPublicDataEvidence::query()->where('task_submission_id', $submission->id)->firstOrFail();
        $service = app(TaskPublicDataEvidenceService::class);

        $evidence->update([
            'link_status' => 'succeeded',
            'link_metrics' => ['like' => 100, 'comment' => 10, 'collect' => 100, 'share' => 0],
            'ocr_status' => 'succeeded',
            'ocr_metrics' => ['like' => 150, 'comment' => 11, 'collect' => 120, 'share' => 50],
        ]);
        $compared = $service->compare($evidence->id);
        $this->assertSame('dual_source', $compared->source_state);
        $this->assertSame(2, $compared->warning_count);
        $this->assertTrue($compared->comparisons['like']['warning']);
        $this->assertSame(50, $compared->comparisons['like']['absolute_difference']);
        $this->assertSame(33.33, $compared->comparisons['like']['relative_difference_percent']);
        $this->assertFalse($compared->comparisons['comment']['warning']);
        $this->assertFalse($compared->comparisons['collect']['warning']);
        $this->assertTrue($compared->comparisons['share']['warning']);
        $this->assertSame('missing_source', $compared->comparisons['play']['status']);
        $this->assertNull($compared->comparisons['play']['absolute_difference']);

        $evidence->update(['ocr_status' => 'failed', 'ocr_metrics' => null]);
        $linkOnly = $service->compare($evidence->id);
        $this->assertSame('link_only', $linkOnly->source_state);
        $this->assertSame(0, $linkOnly->warning_count);
        $this->assertSame('missing_source', $linkOnly->comparisons['like']['status']);
    }

    public function test_collector_keeps_access_tokens_and_only_reports_public_metrics(): void
    {
        config()->set('services.task_public_data.collector.enabled', true);
        $html = '<script>window.__INITIAL_STATE__={"note":{"noteDetailMap":{"'.self::NOTE_ID.'":{"note":{"interactInfo":{"likedCount":"183","commentCount":"82","collectedCount":"78","sharedCount":"70"}}}}}};</script>';
        Http::fake(['*' => Http::response($html, 200)]);

        $result = app(XiaohongshuPublicDataCollector::class)->collect('https://www.xiaohongshu.com/explore/'.self::NOTE_ID.'?xsec_token=abc123&xsec_source=pc&utm_source=share');

        $this->assertSame(self::NOTE_ID, $result['note_id']);
        $this->assertSame('https://www.xiaohongshu.com/explore/'.self::NOTE_ID.'?xsec_token=abc123&xsec_source=pc', $result['normalized_url']);
        $this->assertSame(['like' => 183, 'comment' => 82, 'collect' => 78, 'share' => 70], $result['metrics']);
        $this->assertArrayNotHasKey('play', $result['metrics']);
        $this->assertArrayNotHasKey('view', $result['metrics']);
        $this->assertSame('183', $result['raw_metrics']['like']);
    }

    public function test_short_link_is_followed_manually_within_allowlist(): void
    {
        config()->set('services.task_public_data.collector.enabled', true);
        $target = 'https://www.xiaohongshu.com/explore/'.self::NOTE_ID.'?xsec_token=short-token&xsec_source=app_share';
        $html = '<script>window.__INITIAL_STATE__={"noteDetailMap":{"'.self::NOTE_ID.'":{"note":{"interactInfo":{"likedCount":"1.2万","commentCount":82}}}}};</script>';
        Http::fake([
            'https://xhslink.com/*' => Http::response('', 302, ['Location' => $target]),
            'https://www.xiaohongshu.com/*' => Http::response($html, 200),
        ]);

        $result = app(XiaohongshuPublicDataCollector::class)->collect('https://xhslink.com/o/1M9WGXNUkk2');

        $this->assertSame(self::NOTE_ID, $result['note_id']);
        $this->assertSame(12000, $result['metrics']['like']);
        $this->assertSame(82, $result['metrics']['comment']);
    }

    public function test_ocr_parses_structured_json_and_keeps_unknown_metrics_absent(): void
    {
        Storage::fake('local');
        $user = User::factory()->create(['status' => 'active', 'phone_verified_at' => now()]);
        config()->set('services.task_public_data.ocr', [
            'enabled' => true, 'base_url' => 'https://ocr.example.com/v1', 'api_key' => 'test-key',
            'model' => 'vision-test', 'timeout_seconds' => 10,
        ]);
        $file = UploadedFile::query()->create([
            'owner_user_id' => $user->id, 'purpose' => 'task_submission', 'original_name' => 'shot.png', 'extension' => 'png',
            'declared_mime' => 'image/png', 'detected_mime' => 'image/png', 'declared_size' => 10, 'actual_size' => 10,
            'sha256' => hash('sha256', 'ocr-shot'), 'disk' => 'local', 'quarantine_path' => 'tests/ocr-shot.png', 'status' => 'clean',
            'idempotency_key_hash' => hash('sha256', 'ocr-shot-key'), 'ticket_expires_at' => now()->addHour(), 'scanned_at' => now(),
        ]);
        Storage::disk('local')->put($file->quarantine_path, 'image-bytes');
        Http::fake(['https://ocr.example.com/v1/chat/completions' => Http::response([
            'choices' => [['message' => ['content' => '```json
{"ocr_text":"点赞 183 评论 82","metrics":{"like":"183","comment":"82","collect":null,"share":null,"play":null,"view":null}}
```']]],
        ], 200)]);

        $result = app(TaskPublicScreenshotOcrService::class)->recognize($file);

        $this->assertSame('点赞 183 评论 82', $result['text']);
        $this->assertSame(183, $result['metrics']['like']);
        $this->assertSame(82, $result['metrics']['comment']);
        $this->assertArrayNotHasKey('collect', $result['metrics']);
        $this->assertArrayNotHasKey('play', $result['metrics']);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/chat/completions') && str_contains((string) ($request['messages'][0]['content'][1]['image_url']['url'] ?? ''), 'data:image/png;base64,'));
    }

    public function test_open_circuit_skips_http_and_marks_link_failed(): void
    {
        Cache::flush();
        config()->set('services.task_public_data.collector.enabled', true);
        config()->set('services.task_public_data.collector.rate_limit_per_minute', 100);
        config()->set('services.task_public_data.collector.user_rate_limit_per_minute', 100);
        config()->set('services.task_public_data.collector.circuit_min_attempts', 1);
        config()->set('services.task_public_data.collector.circuit_failure_rate', 1.0);
        config()->set('services.task_public_data.collector.circuit_cooldown_seconds', 60);
        $guard = app(TaskPublicDataCollectorGuard::class);
        $guard->acquire(1);
        $guard->recordFailure();
        $this->assertTrue($guard->isOpen());
        Http::fake();

        $task = $this->publishedTask('public-data-circuit');
        $user = User::factory()->create(['status' => 'active', 'phone_verified_at' => now()]);
        $claim = app(TaskClaimService::class)->claim($user, $task, 'public-data-circuit-claim');
        $screenshot = $this->cleanFile($user, 'public-data-circuit-shot');
        $submission = app(TaskSubmissionService::class)->submit($user, $claim, [
            'text' => '熔断期间提交。', 'fields' => [],
            'public_data' => [
                'url' => 'https://www.xiaohongshu.com/explore/'.self::NOTE_ID,
                'screenshot_file_id' => $screenshot->public_id,
            ],
        ], [], 'public-data-circuit-submit');

        $evidence = TaskPublicDataEvidence::query()->where('task_submission_id', $submission->id)->firstOrFail();
        $this->assertSame('failed', $evidence->link_status);
        $this->assertStringContainsString('熔断', (string) $evidence->link_error);
        Http::assertNothingSent();
    }

    public function test_local_agent_mode_leases_pending_job_and_accepts_result(): void
    {
        Cache::flush();
        config()->set('services.task_public_data.collector.enabled', true);
        config()->set('services.task_public_data.ocr.enabled', false);
        config()->set('services.task_public_data.agent.token', 'agent-secret');
        TaskPublicDataCollectorSetting::query()->updateOrCreate(['id' => 1], ['collector_mode' => 'local_agent']);
        Http::fake();

        $task = $this->publishedTask('public-data-agent');
        $user = User::factory()->create(['status' => 'active', 'phone_verified_at' => now()]);
        $claim = app(TaskClaimService::class)->claim($user, $task, 'public-data-agent-claim');
        $screenshot = $this->cleanFile($user, 'public-data-agent-shot');
        $submission = app(TaskSubmissionService::class)->submit($user, $claim, [
            'text' => '本地 Agent 采集。', 'fields' => [],
            'public_data' => [
                'url' => 'https://www.xiaohongshu.com/explore/'.self::NOTE_ID,
                'screenshot_file_id' => $screenshot->public_id,
            ],
        ], [], 'public-data-agent-submit');
        $evidence = TaskPublicDataEvidence::query()->where('task_submission_id', $submission->id)->firstOrFail();
        $this->assertSame('pending', $evidence->link_status);
        Http::assertNothingSent();

        $this->postJson('/api/v1/public-data-agent/jobs/lease', ['agent_id' => 'office-pc-1'])->assertUnauthorized();
        $job = $this->withHeaders(['Authorization' => 'Bearer agent-secret'])
            ->postJson('/api/v1/public-data-agent/jobs/lease', ['agent_id' => 'office-pc-1', 'limit' => 5])
            ->assertOk()
            ->json('data.jobs.0');
        $this->assertSame($evidence->public_id, $job['id']);
        $this->assertSame($evidence->original_url, $job['original_url']);

        $this->withHeaders(['Authorization' => 'Bearer agent-secret'])
            ->postJson('/api/v1/public-data-agent/jobs/'.$job['id'].'/result', [
                'agent_id' => 'office-pc-1', 'lease_token' => $job['lease_token'], 'status' => 'succeeded',
                'normalized_url' => 'https://www.xiaohongshu.com/explore/'.self::NOTE_ID.'?xsec_token=agent',
                'note_id' => self::NOTE_ID, 'metrics' => ['like' => '183', 'comment' => 82],
                'raw_metrics' => ['like' => '183', 'comment' => 82],
            ])->assertOk()->assertJsonPath('data.link_status', 'succeeded');

        $evidence->refresh();
        $this->assertSame('succeeded', $evidence->link_status);
        $this->assertSame(183, $evidence->link_metrics['like']);
        $this->assertSame(82, $evidence->link_metrics['comment']);
        $this->assertSame('office-pc-1', $evidence->collector_agent_id);
        Http::assertNothingSent();
    }

    public function test_switching_back_to_server_dispatches_pending_local_jobs(): void
    {
        Cache::flush();
        config()->set('services.task_public_data.collector.enabled', true);
        config()->set('services.task_public_data.ocr.enabled', false);
        config()->set('services.task_public_data.collector.rate_limit_per_minute', 100);
        config()->set('services.task_public_data.collector.user_rate_limit_per_minute', 100);
        TaskPublicDataCollectorSetting::query()->updateOrCreate(['id' => 1], ['collector_mode' => 'local_agent']);

        $task = $this->publishedTask('public-data-switch');
        $user = User::factory()->create(['status' => 'active', 'phone_verified_at' => now()]);
        $claim = app(TaskClaimService::class)->claim($user, $task, 'public-data-switch-claim');
        $screenshot = $this->cleanFile($user, 'public-data-switch-shot');
        $submission = app(TaskSubmissionService::class)->submit($user, $claim, [
            'text' => '切换回线上采集。', 'fields' => [],
            'public_data' => [
                'url' => 'https://www.xiaohongshu.com/explore/'.self::NOTE_ID,
                'screenshot_file_id' => $screenshot->public_id,
            ],
        ], [], 'public-data-switch-submit');
        $evidence = TaskPublicDataEvidence::query()->where('task_submission_id', $submission->id)->firstOrFail();
        $this->assertSame('pending', $evidence->link_status);

        $html = '<script>window.__INITIAL_STATE__={"note":{"noteDetailMap":{"'.self::NOTE_ID.'":{"note":{"interactInfo":{"likedCount":"183","commentCount":"82"}}}}}};</script>';
        Http::fake(['*' => Http::response($html, 200)]);
        $admin = AdminUser::query()->firstOrFail();
        $result = app(TaskPublicDataCollectorModeService::class)->update('server', $admin);

        $this->assertSame(1, $result['dispatched']);
        $evidence->refresh();
        $this->assertSame('succeeded', $evidence->link_status);
        $this->assertSame(183, $evidence->link_metrics['like']);
    }

    public function test_admin_can_read_collector_mode_state(): void
    {
        [$token] = $this->admin('collector-mode-admin');

        $this->withToken($token)->getJson('/api/v1/admin/task-public-data-collector')
            ->assertOk()
            ->assertJsonPath('data.mode', 'server')
            ->assertJsonStructure(['data' => ['mode', 'server_enabled', 'agent_configured', 'stats' => ['pending', 'running', 'failed_24h']]]);
    }

    private function publishedTask(string $key): Task
    {
        [$token] = $this->admin($key.'-admin');
        $poolId = $this->withToken($token)->withHeaders(['Idempotency-Key' => $key.'-pool-key'])->postJson('/api/v1/admin/reward-budget-pools', [
            'name' => $key.'-pool', 'asset_type' => 'points', 'total_amount' => 10000, 'reason' => '初始化公开数据测试预算池。',
        ])->assertCreated()->json('data.id');
        $created = $this->withToken($token)->withHeaders(['Idempotency-Key' => $key.'-task-create'])->postJson('/api/v1/admin/tasks', [
            'visibility' => 'public', 'category' => 'campaign', 'task_type' => 'one_time', 'participation_mode' => 'claim_and_submit',
            'verification_mode' => 'manual', 'title' => '公开数据核验-'.$key, 'description' => '验证公开链接与截图双来源核验。',
            'rewards' => [['type' => 'points', 'points' => 10]],
            'reward_budgets' => [['reward_sequence' => 1, 'budget_pool_id' => $poolId]],
            'reward_quota_total' => 5, 'completion_window_hours' => 24, 'submission_limit' => 3,
            'review_deadline_hours' => 48, 'appeal_deadline_days' => 7, 'appeal_limit' => 1,
            'public_data_verification' => ['enabled' => true, 'relative_threshold_percent' => 20, 'absolute_threshold' => 10],
            'claim_starts_at' => now()->subMinute()->toIso8601String(), 'claim_ends_at' => now()->addDays(5)->toIso8601String(),
            'submit_ends_at' => now()->addDays(7)->toIso8601String(), 'steps' => [], 'rules' => [],
        ])->assertCreated();
        $this->withToken($token)->withHeaders(['Idempotency-Key' => $key.'-task-publish'])->postJson('/api/v1/admin/tasks/'.$created->json('data.id').'/status', [
            'action' => 'publish', 'reason' => '发布公开数据核验测试任务。',
        ])->assertOk();

        return Task::query()->where('public_id', $created->json('data.id'))->firstOrFail();
    }

    /** @return array{string,AdminUser} */
    private function admin(string $account): array
    {
        $this->seed(RbacSeeder::class);
        $this->seed(SystemSettingDefinitionSeeder::class);
        $admin = AdminUser::query()->create(['account' => $account, 'display_name' => $account, 'password' => 'AdminPassword12345!']);
        $admin->roles()->attach(Role::query()->where('code', 'super_admin')->value('id'));
        $token = $this->postJson('/api/v1/admin/auth/login', ['account' => $account, 'password' => 'AdminPassword12345!'])->assertOk()->json('data.access_token');

        return [$token, $admin];
    }

    private function cleanFile(User $user, string $key): UploadedFile
    {
        return UploadedFile::query()->create([
            'owner_user_id' => $user->id, 'purpose' => 'task_submission', 'original_name' => 'evidence.png', 'extension' => 'png',
            'declared_mime' => 'image/png', 'detected_mime' => 'image/png', 'declared_size' => 100, 'actual_size' => 100,
            'sha256' => hash('sha256', $key), 'disk' => 'local', 'quarantine_path' => 'tests/'.$key.'.png', 'status' => 'clean',
            'idempotency_key_hash' => hash('sha256', $key), 'ticket_expires_at' => now()->addHour(), 'scanned_at' => now(),
        ]);
    }
}
