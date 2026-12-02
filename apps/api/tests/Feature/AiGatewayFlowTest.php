<?php

namespace Tests\Feature;

use App\Modules\Ai\Exceptions\AiCallFailedException;
use App\Modules\Ai\Exceptions\AiNotConfiguredException;
use App\Modules\Ai\Exceptions\AiQuotaExceededException;
use App\Modules\Ai\Models\AiCallLog;
use App\Modules\Ai\Services\AiGateway;
use App\Modules\Ai\Support\AiScene;
use App\Modules\Settings\Models\SystemSettingDefinition;
use App\Modules\Settings\Models\SystemSettingVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiGatewayFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.ai.enabled' => null,
            'services.ai.providers.primary' => ['base_url' => '', 'api_key' => '', 'model' => ''],
            'services.ai.providers.fallback' => ['base_url' => '', 'api_key' => '', 'model' => ''],
            'services.robot_ai' => ['base_url' => '', 'api_key' => '', 'model' => ''],
            'services.ai.content_moderation.auto_pass' => false,
        ]);
    }

    public function test_gateway_is_disabled_and_sends_nothing_without_configuration(): void
    {
        Http::fake();
        $gateway = app(AiGateway::class);

        $this->assertFalse($gateway->enabled());
        $this->assertFalse($gateway->enabled(AiScene::ROBOT_POST_GENERATE));

        try {
            $gateway->text(AiScene::ROBOT_POST_GENERATE, [['role' => 'user', 'content' => '测试']]);
            $this->fail('未配置时必须抛出 AiNotConfiguredException。');
        } catch (AiNotConfiguredException) {
            Http::assertNothingSent();
        }

        $this->assertDatabaseCount('ai_call_logs', 0);
    }

    public function test_text_call_is_recorded_with_tokens_and_cost(): void
    {
        $this->configureProvider();
        Http::fake([
            'https://ai.test/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => '生成结果']]],
                'usage' => ['prompt_tokens' => 120, 'completion_tokens' => 30],
            ]),
        ]);

        $content = app(AiGateway::class)->text(AiScene::ROBOT_POST_GENERATE, [['role' => 'user', 'content' => '写一条帖子']], [
            'subject_type' => 'robot_post_bot',
            'subject_id' => 'bot-1',
            'prompt_version' => 'test-v1',
        ]);

        $this->assertSame('生成结果', $content);
        $log = AiCallLog::query()->firstOrFail();
        $this->assertSame(AiScene::ROBOT_POST_GENERATE, $log->scene);
        $this->assertSame('primary', $log->provider);
        $this->assertSame('success', $log->status);
        $this->assertSame(120, $log->prompt_tokens);
        $this->assertSame(30, $log->completion_tokens);
        $this->assertGreaterThan(0, $log->cost_micros);
        $this->assertSame('test-v1', $log->prompt_version);
        $this->assertSame(64, strlen((string) $log->input_hash));
    }

    public function test_falls_back_to_secondary_provider_when_primary_fails(): void
    {
        $this->configureProvider();
        config()->set('services.ai.providers.fallback', [
            'base_url' => 'https://ai-fallback.test/v1',
            'api_key' => 'fallback-key',
            'model' => 'fallback-model',
        ]);
        Http::fake([
            'https://ai.test/v1/chat/completions' => Http::response(['error' => 'upstream'], 502),
            'https://ai-fallback.test/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => '备用结果']]],
            ]),
        ]);

        $content = app(AiGateway::class)->text(AiScene::ROBOT_POST_GENERATE, [['role' => 'user', 'content' => '测试']]);

        $this->assertSame('备用结果', $content);
        $logs = AiCallLog::query()->orderBy('id')->get();
        $this->assertCount(2, $logs);
        $this->assertSame(['primary', 'fallback'], $logs->pluck('provider')->all());
        $this->assertSame(['failed', 'success'], $logs->pluck('status')->all());
        $this->assertSame('http_502', $logs[0]->error_code);
    }

    public function test_unparsable_json_output_raises_call_failure(): void
    {
        $this->configureProvider();
        Http::fake([
            'https://ai.test/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => '抱歉，我无法完成']]],
            ]),
        ]);

        $this->expectException(AiCallFailedException::class);

        app(AiGateway::class)->json(AiScene::ROBOT_POST_GENERATE, [['role' => 'user', 'content' => '测试']]);
    }

    public function test_quota_exceeded_blocks_call_before_sending_http(): void
    {
        $this->configureProvider();
        config()->set('services.ai.scenes.robot_post_generate.daily_calls', 1);
        AiCallLog::query()->create([
            'scene' => AiScene::ROBOT_POST_GENERATE,
            'provider' => 'primary',
            'model' => 'demo-model',
            'status' => 'success',
            'created_at' => now(),
        ]);
        Http::fake();

        $this->expectException(AiQuotaExceededException::class);
        try {
            app(AiGateway::class)->text(AiScene::ROBOT_POST_GENERATE, [['role' => 'user', 'content' => '测试']]);
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_published_admin_setting_overrides_scene_daily_quota(): void
    {
        $this->configureProvider();
        config()->set('services.ai.scenes.robot_post_generate.daily_calls', 100);

        $definition = SystemSettingDefinition::query()->firstOrCreate(
            ['setting_key' => 'ai.scene.robot_post_generate.daily_calls'],
            [
                'group_code' => 'ai',
                'name' => '机器人发帖 AI 每日调用上限',
                'description' => '',
                'value_type' => 'integer',
                'unit' => '次',
                'options' => null,
                'validation_rules' => ['min' => 0, 'max' => 1000000],
                'default_value' => 100,
                'risk_level' => 'normal',
                'enabled' => true,
            ],
        );
        SystemSettingVersion::query()->create([
            'setting_definition_id' => $definition->id,
            'version' => 1,
            'value' => 1,
            'source' => 'publish',
            'reason' => '测试后台热更新额度',
            'published_at' => now(),
        ]);
        AiCallLog::query()->create([
            'scene' => AiScene::ROBOT_POST_GENERATE,
            'provider' => 'primary',
            'model' => 'demo-model',
            'status' => 'success',
            'created_at' => now(),
        ]);
        Http::fake();

        $this->expectException(AiQuotaExceededException::class);
        try {
            app(AiGateway::class)->text(AiScene::ROBOT_POST_GENERATE, [['role' => 'user', 'content' => '测试']]);
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_scene_switch_disables_only_that_scene(): void
    {
        $this->configureProvider();
        config()->set('services.ai.scenes.content_moderation.enabled', false);
        $gateway = app(AiGateway::class);

        $this->assertTrue($gateway->enabled(AiScene::ROBOT_POST_GENERATE));
        $this->assertFalse($gateway->enabled(AiScene::CONTENT_MODERATION));
    }

    private function configureProvider(): void
    {
        config()->set('services.ai.providers.primary', [
            'base_url' => 'https://ai.test/v1',
            'api_key' => 'ai-secret',
            'model' => 'demo-model',
        ]);
    }
}
