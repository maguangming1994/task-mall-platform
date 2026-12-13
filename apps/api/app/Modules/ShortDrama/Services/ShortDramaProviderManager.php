<?php

namespace App\Modules\ShortDrama\Services;

use App\Modules\AiLab\Services\Providers\ProviderFactory;
use App\Modules\AiLab\Services\Providers\VideoProviderContract;
use App\Modules\ShortDrama\Models\ShortDramaJob;
use App\Modules\ShortDrama\Models\ShortDramaProvider;
use Closure;

class ShortDramaProviderManager
{
    private const CONFIG_KEYS = [
        'base_url', 'api_key', 'submit_path', 'task_path', 'timeout_seconds', 'poll_timeout_seconds',
    ];

    public function __construct(private readonly ProviderFactory $providers) {}

    public function selectForSubmit(int $tenantId): ?ShortDramaProvider
    {
        $tenantProvider = $this->activeVideoQuery()->where('tenant_id', $tenantId)->first();
        if ($tenantProvider !== null) {
            return $tenantProvider;
        }

        return $this->activeVideoQuery()->whereNull('tenant_id')->first();
    }

    public function forJob(ShortDramaJob $job): ?ShortDramaProvider
    {
        $publicId = $job->payload['provider_public_id'] ?? null;
        if (! is_string($publicId) || $publicId === '') {
            return null;
        }

        return ShortDramaProvider::query()->where('public_id', $publicId)->first();
    }

    /**
     * @param  Closure(VideoProviderContract, array<string, mixed>): mixed  $callback
     */
    public function run(?ShortDramaProvider $configuration, Closure $callback): mixed
    {
        $original = config('services.ai_lab.providers.video', []);
        $effective = array_merge(
            $original,
            array_intersect_key($configuration?->config ?? [], array_flip(self::CONFIG_KEYS)),
        );
        if ($configuration !== null) {
            $effective['model'] = $configuration->model;
        }
        config(['services.ai_lab.providers.video' => $effective]);

        try {
            return $callback($this->providers->video(), $effective);
        } finally {
            config(['services.ai_lab.providers.video' => $original]);
        }
    }

    public function cancel(ShortDramaJob $job): void
    {
        if ($job->provider_task_id === null) {
            return;
        }

        try {
            $this->run($this->forJob($job), function (VideoProviderContract $provider) use ($job): void {
                if ($provider->configured()) {
                    $provider->cancel($job->provider_task_id);
                }
            });
        } catch (\Throwable) {
            // 本地终态和退款已经落库，远端取消仅作 best-effort。
        }
    }

    private function activeVideoQuery()
    {
        return ShortDramaProvider::query()
            ->where('capability', 'video')
            ->where('driver', 'dashscope')
            ->where('status', 'active')
            ->orderByDesc('priority')
            ->orderBy('id');
    }
}
