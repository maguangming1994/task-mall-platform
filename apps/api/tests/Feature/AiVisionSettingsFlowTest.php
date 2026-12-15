<?php

namespace Tests\Feature;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Ai\Services\AiVisionSettingsService;
use App\Modules\Ai\Services\Providers\ProviderFactory;
use App\Modules\Task\Services\TaskMaterialAnalysisService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AiVisionSettingsFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // 用例必须与本机 .env 无关：显式清空所有 AI 环境配置，只验证后台配置的效果。
        config([
            'services.ai.vision' => ['base_url' => '', 'api_key' => '', 'model' => ''],
            'services.ai.providers.primary' => [],
            'services.ai.providers.fallback' => [],
            'services.ai.base_url' => '',
            'services.ai.api_key' => '',
            'services.ai.model' => '',
            'services.robot_ai' => [],
            'services.ai.scenes.material_classify.enabled' => false,
            'services.ai.scenes.material_classify.daily_calls' => 0,
        ]);
    }

    public function test_backend_settings_are_encrypted_masked_and_take_effect_immediately(): void
    {
        $settings = app(AiVisionSettingsService::class);
        // 环境变量与后台都没配置时，视觉链路为空。
        $this->assertSame([], app(ProviderFactory::class)->visionChain());

        $settings->update([
            'enabled' => true,
            'base_url' => 'https://ai-backend.test',
            'model' => 'qwen-vl-max',
            'api_key' => 'sk-backend-secret-key',
        ]);

        // 保存即生效，不需要清缓存或重启。
        $chain = app(ProviderFactory::class)->visionChain();
        $this->assertCount(1, $chain);
        $this->assertSame('qwen-vl-max', $this->providerModel($chain[0]));

        // 快照只给掩码，数据库里也是密文。
        $snapshot = $settings->snapshot();
        $this->assertTrue($snapshot['ready']);
        $this->assertSame('backend', $snapshot['api_key']['source']);
        $this->assertStringNotContainsString('sk-backend-secret-key', json_encode($snapshot));
        $cipher = (string) DB::table('robot_xp_credentials')->where('provider', 'ai_vision')->value('api_key');
        $this->assertStringNotContainsString('sk-backend-secret-key', $cipher);

        // 热更新：只改模型，密钥留空保留原值。
        $settings->update(['enabled' => true, 'base_url' => 'https://ai-backend.test', 'model' => 'qwen-vl-plus', 'api_key' => '']);
        $chain = app(ProviderFactory::class)->visionChain();
        $this->assertSame('qwen-vl-plus', $this->providerModel($chain[0]));
        $this->assertSame('sk-backend-secret-key', $settings->revealSecrets()['api_key']['value']);

        // 后台关闭后立即停用。
        $settings->update(['enabled' => false, 'base_url' => 'https://ai-backend.test', 'model' => 'qwen-vl-plus']);
        $this->assertSame([], app(ProviderFactory::class)->visionChain());
    }

    public function test_material_classification_uses_backend_settings_even_without_env(): void
    {
        $this->seed(RbacSeeder::class);
        $admin = $this->admin();
        // 不配置任何 AI 环境变量，只在后台保存视觉配置。
        app(AiVisionSettingsService::class)->update([
            'enabled' => true,
            'base_url' => 'https://ai-backend.test',
            'model' => 'qwen-vl-max',
            'api_key' => 'sk-backend-secret-key',
        ]);
        config(['services.ai.scenes.material_classify.daily_calls' => 0]);
        Http::fake(['https://ai-backend.test/*' => Http::response([
            'choices' => [['message' => ['content' => json_encode(['label' => '门头', 'confidence' => 0.92, 'reason' => '门店招牌'], JSON_UNESCAPED_UNICODE)]]],
            'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 5],
        ])]);

        $service = app(TaskMaterialAnalysisService::class);
        $result = $service->createFromUpload($admin, '后台配置验证', [UploadedFile::fake()->image('store.png', 64, 64)]);
        $job = $service->classifyNext($result['job'], $admin);

        $this->assertSame(1, $job->analyzed_images);
        $this->assertSame('门头', $job->images()->first()->label);
        Http::assertSent(fn ($request): bool => str_starts_with($request->url(), 'https://ai-backend.test/')
            && $request->hasHeader('Authorization', 'Bearer sk-backend-secret-key'));
    }

    public function test_enabling_requires_complete_configuration(): void
    {
        $this->expectException(ValidationException::class);
        app(AiVisionSettingsService::class)->update([
            'enabled' => true,
            'base_url' => 'https://ai-backend.test',
            'model' => 'qwen-vl-max',
            'api_key' => '',
        ]);
    }

    private function providerModel(object $provider): string
    {
        $property = new \ReflectionProperty($provider, 'model');
        $property->setAccessible(true);

        return (string) $property->getValue($provider);
    }

    private function admin(): AdminUser
    {
        $admin = AdminUser::query()->create(['account' => 'ai-vision-admin', 'display_name' => 'AI 配置管理员', 'password' => 'AdminPassword12345!']);
        $admin->roles()->attach(Role::query()->where('code', 'super_admin')->value('id'));

        return $admin;
    }
}
