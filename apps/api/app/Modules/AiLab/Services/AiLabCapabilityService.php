<?php

namespace App\Modules\AiLab\Services;

use App\Modules\Ai\Services\AiGateway;
use App\Modules\Ai\Support\AiScene;
use App\Modules\AiLab\Exceptions\AiLabException;
use App\Modules\AiLab\Services\Providers\ProviderFactory;
use App\Modules\AiLab\Support\AiLabCapability;
use App\Modules\AiLab\Support\AiLabErrorCode;
use Throwable;

class AiLabCapabilityService
{
    public function __construct(
        private readonly AiGateway $gateway,
        private readonly ProviderFactory $providers,
    ) {}

    public function enabled(string $capability): bool
    {
        return (bool) config("services.ai_lab.capabilities.{$capability}.enabled", false);
    }

    public function configured(string $capability): bool
    {
        return match ($capability) {
            AiLabCapability::COPY => $this->textConfigured(),
            AiLabCapability::IMAGE => $this->providers->image()->configured(),
            AiLabCapability::VIDEO => $this->providers->video()->configured(),
            default => false,
        };
    }

    /** @return array{code: string, label: string, status: string, enabled: bool, configured: bool, reason: ?string} */
    public function status(string $capability): array
    {
        $enabled = $this->enabled($capability);
        $configured = $enabled && $this->configured($capability);

        return [
            'code' => $capability,
            'label' => AiLabCapability::label($capability),
            'enabled' => $enabled,
            'configured' => $configured,
            'status' => ! $enabled ? 'disabled' : ($configured ? 'ready' : 'not_configured'),
            'reason' => ! $enabled
                ? '该能力已在后台关闭。'
                : ($configured ? null : $this->missingReason($capability)),
        ];
    }

    public function assertReady(string $capability): void
    {
        $status = $this->status($capability);

        if ($status['status'] === 'disabled') {
            throw new AiLabException(
                AiLabErrorCode::CAPABILITY_DISABLED,
                $status['reason'] ?? '该能力已关闭。',
                403,
            );
        }

        if (! $status['configured']) {
            throw new AiLabException(
                AiLabErrorCode::NOT_CONFIGURED,
                $status['reason'] ?? 'AI 服务尚未配置。',
                503,
            );
        }
    }

    private function textConfigured(): bool
    {
        try {
            return $this->gateway->enabled(AiScene::AI_LAB_COPY);
        } catch (Throwable) {
            return false;
        }
    }

    private function missingReason(string $capability): string
    {
        return match ($capability) {
            AiLabCapability::COPY => '未配置 AI 文案服务（AI_API_KEY / AI_BASE_URL / AI_MODEL）。',
            AiLabCapability::IMAGE => '未配置 AI 图片服务（AI_LAB_IMAGE_API_KEY / AI_LAB_IMAGE_MODEL）。',
            AiLabCapability::VIDEO => '未配置 AI 视频服务（AI_LAB_VIDEO_API_KEY / AI_LAB_VIDEO_MODEL）。',
            default => '服务未配置。',
        };
    }
}
