<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Admin\Services\AdminNavigationService;
use App\Modules\AiLab\Exceptions\AiLabException;
use App\Modules\AiLab\Jobs\SubmitAiLabTaskJob;
use App\Modules\AiLab\Models\AiLabQuota;
use App\Modules\AiLab\Models\AiLabUsageLedger;
use App\Modules\AiLab\Services\AiLabTaskService;
use App\Modules\AiLab\Services\Providers\ProviderFactory;
use App\Modules\AiLab\Support\AiLabErrorCode;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AiLabFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_unconfigured_capability_is_rejected_without_task_or_quota(): void
    {
        config([
            'services.ai.providers.primary' => ['base_url' => '', 'api_key' => '', 'model' => ''],
            'services.ai.providers.fallback' => ['base_url' => '', 'api_key' => '', 'model' => ''],
        ]);

        $user = User::factory()->create();

        try {
            app(AiLabTaskService::class)->create('user', $user->id, $user->id, null, null, 'copy', [
                'template_code' => 'store_product',
                'topic' => '招牌鸡腿煎蛋饭',
            ]);
            $this->fail('未配置时不应创建任务。');
        } catch (AiLabException $exception) {
            $this->assertSame(AiLabErrorCode::NOT_CONFIGURED, $exception->errorCode);
            $this->assertSame(503, $exception->status);
        }

        $this->assertDatabaseCount('ai_lab_tasks', 0);
        $this->assertDatabaseCount('ai_lab_quotas', 0);
    }

    public function test_copy_task_succeeds_and_records_quota_and_review(): void
    {
        config([
            'services.ai.providers.primary' => [
                'base_url' => 'https://ai.test',
                'api_key' => 'sk-test',
                'model' => 'test-chat',
            ],
            'services.ai.providers.fallback' => ['base_url' => '', 'api_key' => '', 'model' => ''],
            'services.ai.scenes.ai_lab_copy.daily_calls' => 1000,
        ]);
        Http::fake([
            'https://ai.test/*' => Http::response([
                'choices' => [['message' => ['content' => "刚出锅的鸡腿饭，酱香入味。\n煎蛋流心，一口满足。"]]],
                'usage' => ['prompt_tokens' => 30, 'completion_tokens' => 20],
            ], 200),
        ]);

        $user = User::factory()->create();
        $task = app(AiLabTaskService::class)->create('user', $user->id, $user->id, null, null, 'copy', [
            'template_code' => 'store_product',
            'topic' => '招牌鸡腿煎蛋饭',
        ]);

        $this->assertSame('succeeded', $task->status);
        $this->assertSame('approved', $task->review_status);
        $this->assertStringContainsString('鸡腿饭', (string) $task->result_payload['content']);
        $this->assertTrue($task->ai_generated);

        $quota = AiLabQuota::query()->where('scope_type', 'user')->where('scope_id', $user->id)->firstOrFail();
        $this->assertSame(1, $quota->used_units);
        $this->assertSame(0, $quota->reserved_units);

        $types = AiLabUsageLedger::query()->where('scope_id', $user->id)->pluck('type')->all();
        $this->assertContains('reserve', $types);
        $this->assertContains('consume', $types);
        $this->assertDatabaseHas('ai_call_logs', ['call_id' => $task->result_payload['call_id']]);
    }

    public function test_video_payload_matches_dashscope_contract(): void
    {
        config([
            'services.ai_lab.providers.video.base_url' => 'https://video.test',
            'services.ai_lab.providers.video.api_key' => 'sk-video',
            'services.ai_lab.providers.video.model' => 'wan2.5-i2v-preview',
        ]);
        Queue::fake();

        $user = User::factory()->create();
        $task = app(AiLabTaskService::class)->create('user', $user->id, $user->id, null, null, 'video', [
            'template_code' => 'dish_preview',
            'topic' => '招牌鸡腿煎蛋饭',
            'image_url' => 'https://img.test/dish.jpg',
            'resolution' => '480P',
            'duration' => 10,
        ]);

        $this->assertSame('queued', $task->status);
        $this->assertSame(1, (int) AiLabQuota::query()->where('scope_id', $user->id)->value('reserved_units'));

        Http::fake([
            'https://video.test/*' => Http::response([
                'request_id' => 'req-video-1',
                'output' => ['task_id' => 'vid-1', 'task_status' => 'PENDING'],
            ], 200),
        ]);

        (new SubmitAiLabTaskJob($task->id))->handle(app(AiLabTaskService::class), app(ProviderFactory::class));

        Http::assertSent(function ($request) {
            return $request->url() === 'https://video.test/api/v1/services/aigc/video-generation/video-synthesis'
                && $request->hasHeader('X-DashScope-Async', 'enable')
                && $request['model'] === 'wan2.5-i2v-preview'
                && $request['input']['img_url'] === 'https://img.test/dish.jpg'
                && $request['parameters']['resolution'] === '480P'
                && $request['parameters']['duration'] === 10
                && ! isset($request['parameters']['aspect_ratio']);
        });

        $this->assertSame('vid-1', $task->fresh()->provider_task_id);
    }

    public function test_admin_navigation_contains_ai_lab_entries(): void
    {
        $admin = AdminUser::query()->create([
            'account' => 'ai-lab-admin',
            'display_name' => 'AI Lab Admin',
            'password' => 'AdminPassword12345!',
            'status' => 'active',
        ]);
        $admin->roles()->attach(Role::query()->where('code', 'operations_admin')->value('id'));

        $navigation = app(AdminNavigationService::class)->for($admin);
        $codes = collect($navigation)->pluck('code')->all();

        $this->assertContains('ai_lab_tasks', $codes);
        $this->assertContains('ai_lab_templates', $codes);
        $this->assertContains('ai_lab_quotas', $codes);
        $this->assertContains('ai_lab_reviews', $codes);
    }
}
