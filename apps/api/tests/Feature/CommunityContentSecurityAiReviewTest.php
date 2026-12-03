<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Ai\Models\AiCallLog;
use App\Modules\Community\Models\CommunityContentSecurityLog;
use App\Modules\Community\Services\AliyunContentSecurityClient;
use App\Modules\Community\Services\CommunityContentSecurityService;
use App\Modules\Community\Services\CommunityContentSecuritySettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** 阿里云判定 review 后，AI 语义复核的行为：默认只加严，失败一律保持人工审核。 */
class CommunityContentSecurityAiReviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.green.access_key_id' => null, 'services.green.access_key_secret' => null]);
        $this->configureAliyun();
        $this->resetAiConfig();
    }

    public function test_ai_safe_review_passes_only_when_auto_pass_enabled(): void
    {
        config()->set('services.ai.content_moderation.auto_pass', true);
        $this->configureAi();
        $this->fakeAi('safe');

        $result = $this->scan('low');

        $this->assertSame(CommunityContentSecurityService::PASS, $result['verdict']);
        $this->assertSame(['sdk-label', 'ai:safe'], $this->logRiskLabels());
        $this->assertSame(1, AiCallLog::query()->where('scene', 'content_moderation')->count());
    }

    public function test_ai_safe_verdict_keeps_manual_review_by_default(): void
    {
        $this->configureAi();
        $this->fakeAi('safe');

        $result = $this->scan();

        $this->assertSame(CommunityContentSecurityService::REVIEW, $result['verdict']);
        $this->assertSame(['sdk-label', 'ai:safe'], $this->logRiskLabels());
    }

    public function test_ai_risky_verdict_keeps_manual_review(): void
    {
        config()->set('services.ai.content_moderation.auto_pass', true);
        $this->configureAi();
        $this->fakeAi('risky');

        $result = $this->scan();

        $this->assertSame(CommunityContentSecurityService::REVIEW, $result['verdict']);
        $this->assertSame(['sdk-label', 'ai:risky'], $this->logRiskLabels());
    }

    public function test_ai_failure_keeps_manual_review_instead_of_passing(): void
    {
        config()->set('services.ai.content_moderation.auto_pass', true);
        $this->configureAi();
        Http::fake(['https://ai.test/v1/chat/completions' => Http::response(['error' => 'boom'], 500)]);

        $result = $this->scan();

        $this->assertSame(CommunityContentSecurityService::REVIEW, $result['verdict']);
        $this->assertSame(['sdk-label'], $this->logRiskLabels());
        $this->assertSame(1, AiCallLog::query()->where('status', 'failed')->count());
    }

    public function test_unconfigured_ai_skips_review_without_any_http_call(): void
    {
        Http::fake();

        $result = $this->scan();

        $this->assertSame(CommunityContentSecurityService::REVIEW, $result['verdict']);
        Http::assertNothingSent();
        $this->assertDatabaseCount('ai_call_logs', 0);
    }

    /** @return array<string,mixed> */
    private function scan(string $riskLevel = 'medium'): array
    {
        $client = $this->createMock(AliyunContentSecurityClient::class);
        $client->method('scan')->willReturn([
            'verdict' => CommunityContentSecurityService::REVIEW,
            'risk_level' => $riskLevel,
            'risk_labels' => ['sdk-label'],
            'request_id' => 'sdk-request-id',
            'response_time_ms' => 12,
        ]);
        $this->app->instance(AliyunContentSecurityClient::class, $client);

        $user = User::factory()->create(['status' => 'active']);

        return app(CommunityContentSecurityService::class)->scanText($user, '这是一段被判定为需要人工复审的校园社区内容。', 3);
    }

    private function fakeAi(string $label): void
    {
        Http::fake([
            'https://ai.test/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => json_encode(['label' => $label, 'reason' => '测试判定'], JSON_UNESCAPED_UNICODE)]]],
                'usage' => ['prompt_tokens' => 80, 'completion_tokens' => 12],
            ]),
        ]);
    }

    /** @return list<string> */
    private function logRiskLabels(): array
    {
        $log = CommunityContentSecurityLog::query()->latest('id')->firstOrFail();

        return array_values((array) $log->risk_labels);
    }

    private function configureAliyun(): void
    {
        app(CommunityContentSecuritySettingsService::class)->update([
            'provider' => 'aliyun',
            'enabled' => true,
            'region' => 'cn-shanghai',
            'endpoint' => 'green-cip.cn-shanghai.aliyuncs.com',
            'service' => 'ugc_moderation_byllm',
            'access_key_id' => 'test-access-key-id',
            'access_key_secret' => 'test-access-key-secret',
        ]);
    }

    private function configureAi(): void
    {
        config()->set('services.ai.providers.primary', [
            'base_url' => 'https://ai.test/v1',
            'api_key' => 'ai-secret',
            'model' => 'demo-model',
        ]);
        // 内容审核场景默认关闭，测试显式开启才能覆盖 AI 复核逻辑。
        config()->set('services.ai.scenes.content_moderation.enabled', true);
    }

    private function resetAiConfig(): void
    {
        config([
            'services.ai.enabled' => null,
            'services.ai.providers.primary' => ['base_url' => '', 'api_key' => '', 'model' => ''],
            'services.ai.providers.fallback' => ['base_url' => '', 'api_key' => '', 'model' => ''],
            'services.robot_ai' => ['base_url' => '', 'api_key' => '', 'model' => ''],
            'services.ai.content_moderation.auto_pass' => false,
        ]);
    }
}
