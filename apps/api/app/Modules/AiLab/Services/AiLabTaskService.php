<?php

namespace App\Modules\AiLab\Services;

use App\Modules\Ai\Exceptions\AiCallFailedException;
use App\Modules\Ai\Exceptions\AiNotConfiguredException;
use App\Modules\Ai\Exceptions\AiQuotaExceededException;
use App\Modules\Ai\Models\AiCallLog;
use App\Modules\Ai\Services\AiGateway;
use App\Modules\Ai\Support\AiScene;
use App\Modules\AiLab\Exceptions\AiLabException;
use App\Modules\AiLab\Jobs\SubmitAiLabTaskJob;
use App\Modules\AiLab\Models\AiLabTask;
use App\Modules\AiLab\Models\AiLabTaskEvent;
use App\Modules\AiLab\Services\Providers\ProviderFactory;
use App\Modules\AiLab\Support\AiLabCapability;
use App\Modules\AiLab\Support\AiLabErrorCode;
use App\Modules\AiLab\Support\AiLabReviewStatus;
use App\Modules\AiLab\Support\AiLabTaskStatus;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Throwable;

class AiLabTaskService
{
    public function __construct(
        private readonly AiLabCapabilityService $capabilities,
        private readonly AiLabTemplateService $templates,
        private readonly AiLabBillingService $billing,
        private readonly AiLabPromptBuilder $prompts,
        private readonly AiLabCostService $costs,
        private readonly AiLabReviewService $reviews,
        private readonly AiGateway $gateway,
        private readonly ProviderFactory $providers,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public function create(
        string $scopeType,
        int $scopeId,
        ?int $ownerUserId,
        ?int $storeId,
        ?int $storeProductId,
        string $capability,
        array $input,
        ?string $idempotencyKey = null,
        ?int $parentTaskId = null,
        bool $consumeQuota = true,
        string $source = 'merchant',
    ): AiLabTask {
        $this->capabilities->assertReady($capability);

        $template = $this->templates->findFor(
            $capability,
            isset($input['template_id']) ? (int) $input['template_id'] : null,
            $input['template_code'] ?? null,
        );

        $input = $this->normalizeInput($capability, $input);
        if (in_array($capability, [AiLabCapability::IMAGE, AiLabCapability::VIDEO], true)) {
            $input['negative_prompt'] = $template->negative_prompt;
        }
        $topic = (string) $input['topic'];
        $variables = [
            'topic' => $topic,
            'keywords' => (string) ($input['keywords'] ?? ''),
            'tone' => (string) ($input['tone'] ?? ''),
        ];
        $prompt = $this->prompts->render($template->prompt_template, $variables);
        $this->prompts->assertSafeInput($prompt);

        $requestHash = hash('sha256', json_encode([
            'capability' => $capability,
            'template' => $template->public_id,
            'template_version' => $template->version,
            'input' => $input,
        ], JSON_UNESCAPED_UNICODE) ?: '');

        $keyHash = $idempotencyKey !== null && $idempotencyKey !== ''
            ? hash('sha256', $idempotencyKey)
            : null;

        if ($keyHash !== null) {
            $existing = AiLabTask::query()
                ->where('scope_type', $scopeType)
                ->where('scope_id', $scopeId)
                ->where('capability', $capability)
                ->where('idempotency_key_hash', $keyHash)
                ->first();

            if ($existing !== null) {
                if (! hash_equals($existing->request_hash, $requestHash)) {
                    throw new AiLabException(AiLabErrorCode::IDEMPOTENCY_CONFLICT, '相同幂等键对应了不同的请求内容。', 409);
                }

                return $existing;
            }
        }

        $this->assertActiveLimit($scopeType, $scopeId, $capability);

        $billing = $consumeQuota
            ? $this->billing->resolve($scopeType, $scopeId, $capability, $input)
            : ['mode' => 'admin_free', 'quota_units' => 0, 'credit_units' => 0, 'price_units' => 0];

        $maxActiveCost = $this->costs->estimate($capability, $input);
        $provider = $capability === AiLabCapability::COPY ? 'gateway' : 'dashscope';
        $providerModel = match ($capability) {
            AiLabCapability::COPY => (string) config('services.ai.provider', 'openai-compatible'),
            AiLabCapability::IMAGE => $this->providers->image()->model(),
            AiLabCapability::VIDEO => $this->providers->video()->model(),
            default => null,
        };

        $task = DB::transaction(function () use (
            $scopeType, $scopeId, $ownerUserId, $storeId, $storeProductId, $parentTaskId,
            $capability, $input, $requestHash, $keyHash, $template, $prompt, $maxActiveCost,
            $provider, $providerModel, $consumeQuota, $source, $billing
        ): AiLabTask {
            $task = AiLabTask::query()->create([
                'scope_type' => $scopeType,
                'scope_id' => $scopeId,
                'owner_user_id' => $ownerUserId,
                'store_id' => $storeId,
                'store_product_id' => $storeProductId,
                'parent_task_id' => $parentTaskId,
                'capability' => $capability,
                'stage' => $capability === AiLabCapability::VIDEO ? 'preview' : null,
                'status' => AiLabTaskStatus::QUEUED,
                'progress' => 0,
                'title' => mb_substr($capability === AiLabCapability::COPY ? (string) $input['topic'] : AiLabCapability::label($capability).' · '.(string) $input['topic'], 0, 60),
                'input_payload' => $input,
                'request_hash' => $requestHash,
                'idempotency_key_hash' => $keyHash,
                'template_id' => $template->id,
                'template_version' => $template->version,
                'prompt_snapshot' => $prompt,
                'provider' => $provider,
                'provider_model' => $providerModel,
                'review_status' => AiLabReviewStatus::NONE,
                'ai_generated' => true,
                'quota_units' => $billing['quota_units'],
                'billing_mode' => $billing['mode'],
                'credit_units' => $billing['credit_units'],
                'billing_snapshot' => [
                    'price_units' => $billing['price_units'],
                    'priced_at' => now()->toIso8601String(),
                ],
                'estimated_cost_micros' => $maxActiveCost,
                'deadline_at' => $capability === AiLabCapability::IMAGE
                    ? now()->addSeconds((int) config('services.ai_lab.providers.image.poll_timeout_seconds', 300))
                    : ($capability === AiLabCapability::VIDEO
                        ? now()->addSeconds((int) config('services.ai_lab.providers.video.poll_timeout_seconds', 900))
                        : null),
            ]);

            if ($consumeQuota) {
                $this->billing->reserve(
                    $scopeType,
                    $scopeId,
                    $capability,
                    (string) $billing['mode'],
                    (int) $billing['quota_units'],
                    (int) $billing['credit_units'],
                    $task->public_id,
                );
            }

            $this->event($task, null, AiLabTaskStatus::QUEUED, $source, '任务已创建');

            return $task;
        });

        if ($capability === AiLabCapability::COPY) {
            return $this->runCopy($task, $source);
        }

        SubmitAiLabTaskJob::dispatch($task->id)->onQueue('ai-lab');

        return $task->fresh();
    }

    /** @param array<string, mixed> $filters */
    public function listForScope(string $scopeType, int $scopeId, array $filters, int $perPage = 20): LengthAwarePaginator
    {
        $query = AiLabTask::query()
            ->where('scope_type', $scopeType)
            ->where('scope_id', $scopeId);

        $this->applyFilters($query, $filters);

        return $query->orderByDesc('id')->paginate(min(50, max(1, $perPage)));
    }

    /** @param array<string, mixed> $filters */
    public function listForAdmin(array $filters, int $perPage = 20): LengthAwarePaginator
    {
        $query = AiLabTask::query();
        $this->applyFilters($query, $filters);

        if (! empty($filters['store_id'])) {
            $query->where('store_id', (int) $filters['store_id']);
        }
        if (! empty($filters['owner_user_id'])) {
            $query->where('owner_user_id', (int) $filters['owner_user_id']);
        }

        return $query->orderByDesc('id')->paginate(min(100, max(1, $perPage)));
    }

    public function findForScope(string $publicId, string $scopeType, int $scopeId): AiLabTask
    {
        $task = AiLabTask::query()
            ->where('public_id', $publicId)
            ->where('scope_type', $scopeType)
            ->where('scope_id', $scopeId)
            ->first();

        if ($task === null) {
            throw new AiLabException(AiLabErrorCode::TASK_NOT_FOUND, '任务不存在或无权访问。', 404);
        }

        return $task;
    }

    public function findForAdmin(string $publicId): AiLabTask
    {
        $task = AiLabTask::query()->where('public_id', $publicId)->first();
        if ($task === null) {
            throw new AiLabException(AiLabErrorCode::TASK_NOT_FOUND, '任务不存在。', 404);
        }

        return $task;
    }

    public function cancel(AiLabTask $task, string $source = 'merchant'): AiLabTask
    {
        if (! in_array($task->status, AiLabTaskStatus::active(), true)) {
            throw new AiLabException(AiLabErrorCode::TASK_STATE_INVALID, '当前任务状态不可取消。', 409);
        }
        if (in_array($task->capability, [AiLabCapability::COPY], true)) {
            throw new AiLabException(AiLabErrorCode::TASK_STATE_INVALID, '文案任务为同步执行，无法取消。', 409);
        }

        if ($task->provider_task_id !== null && $task->capability === AiLabCapability::VIDEO) {
            try {
                $this->providers->video()->cancel($task->provider_task_id);
            } catch (Throwable) {
                // 上游取消失败不阻断本地取消。
            }
        }

        $from = $task->status;
        $task->status = AiLabTaskStatus::CANCELED;
        $task->progress = 0;
        $task->finished_at = now();
        $task->save();

        $this->billing->refundTask($task, 'cancel');
        $this->event($task, $from, AiLabTaskStatus::CANCELED, $source, '任务已取消，额度已退回');

        return $task->fresh();
    }

    public function regenerate(AiLabTask $task, ?string $idempotencyKey = null): AiLabTask
    {
        if (! AiLabTaskStatus::isTerminal($task->status)) {
            throw new AiLabException(AiLabErrorCode::TASK_STATE_INVALID, '任务尚未结束，不能重新生成。', 409);
        }

        $rootId = $task->parent_task_id ?? $task->id;
        $used = AiLabTask::query()->where('parent_task_id', $rootId)->count();
        $max = (int) config('services.ai_lab.limits.max_regenerate', 2);
        if ($used >= $max) {
            throw new AiLabException(AiLabErrorCode::TASK_STATE_INVALID, "同一任务最多重新生成 {$max} 次。", 409);
        }

        return $this->create(
            $task->scope_type,
            $task->scope_id,
            $task->owner_user_id,
            $task->store_id,
            $task->store_product_id,
            $task->capability,
            $task->input_payload ?? [],
            $idempotencyKey,
            $rootId,
            true,
            'merchant',
        );
    }

    public function retryByAdmin(AiLabTask $task, int $adminId): AiLabTask
    {
        return $this->create(
            $task->scope_type,
            $task->scope_id,
            $task->owner_user_id,
            $task->store_id,
            $task->store_product_id,
            $task->capability,
            $task->input_payload ?? [],
            null,
            $task->id,
            false,
            'admin',
        );
    }

    public function markFailed(AiLabTask $task, string $code, string $message, string $source = 'job', bool $refund = true): void
    {
        $from = $task->status;
        $task->status = AiLabTaskStatus::FAILED;
        $task->error_code = $code;
        $task->error_message = mb_substr($message, 0, 500);
        $task->finished_at = now();
        $task->save();

        if ($refund && ($task->quota_units > 0 || $task->credit_units > 0)) {
            $this->billing->refundTask($task, 'failed');
        }

        $this->event($task, $from, AiLabTaskStatus::FAILED, $source, $message);
    }

    public function event(AiLabTask $task, ?string $from, string $to, string $source, string $message, ?array $payload = null): void
    {
        AiLabTaskEvent::query()->create([
            'task_id' => $task->id,
            'from_status' => $from,
            'to_status' => $to,
            'source' => $source,
            'message' => $message,
            'payload' => $payload,
            'created_at' => now(),
        ]);
    }

    private function runCopy(AiLabTask $task, string $source): AiLabTask
    {
        $from = $task->status;
        $task->status = AiLabTaskStatus::RUNNING;
        $task->progress = 30;
        $task->submitted_at = now();
        $task->save();
        $this->event($task, $from, AiLabTaskStatus::RUNNING, $source, '文案生成中');

        try {
            $result = $this->gateway->textWithUsage(AiScene::AI_LAB_COPY, [
                ['role' => 'system', 'content' => '你是校园生活平台的文案助手。只输出可直接使用的中文文案，不使用绝对化用语，不添加联系方式。'],
                ['role' => 'user', 'content' => (string) $task->prompt_snapshot],
            ], [
                'scope' => $task->scope_type,
                'scope_id' => $task->scope_id,
                'user_id' => $task->owner_user_id,
            ]);
        } catch (AiNotConfiguredException $exception) {
            $this->markFailed($task, AiLabErrorCode::NOT_CONFIGURED, 'AI 文案服务尚未配置。', 'system');
            throw new AiLabException(AiLabErrorCode::NOT_CONFIGURED, 'AI 文案服务尚未配置。', 503, null, $exception);
        } catch (AiQuotaExceededException $exception) {
            $this->markFailed($task, AiLabErrorCode::PROVIDER_FAILED, 'AI 文案今日调用额度已用完，请稍后再试。', 'system');
            throw new AiLabException(AiLabErrorCode::PROVIDER_FAILED, 'AI 文案今日调用额度已用完，请稍后再试。', 429, null, $exception);
        } catch (AiCallFailedException $exception) {
            $this->markFailed($task, AiLabErrorCode::PROVIDER_FAILED, $exception->getMessage() ?: '文案生成失败，请稍后重试。');
            throw new AiLabException(AiLabErrorCode::PROVIDER_FAILED, '文案生成失败，请稍后重试。', 502, null, $exception);
        } catch (Throwable $exception) {
            $this->markFailed($task, AiLabErrorCode::PROVIDER_FAILED, '文案生成失败，请稍后重试。');
            throw new AiLabException(AiLabErrorCode::PROVIDER_FAILED, '文案生成失败，请稍后重试。', 502, null, $exception);
        }

        $content = trim((string) ($result['content'] ?? ''));
        if ($content === '') {
            $this->markFailed($task, AiLabErrorCode::PROVIDER_FAILED, '文案服务返回为空。');
            throw new AiLabException(AiLabErrorCode::PROVIDER_FAILED, '文案服务返回为空。', 502);
        }

        $hits = $this->prompts->scan($content);
        $reviewStatus = $hits === [] ? AiLabReviewStatus::APPROVED : AiLabReviewStatus::REJECTED;
        $costMicros = (int) (AiCallLog::query()->where('call_id', $result['call_id'] ?? '')->value('cost_micros') ?? 0);

        $task->status = AiLabTaskStatus::SUCCEEDED;
        $task->progress = 100;
        $task->result_payload = [
            'type' => 'copy',
            'content' => mb_substr($content, 0, 5000),
            'disclosure' => '内容由 AI 生成，请核对后使用。',
            'call_id' => $result['call_id'] ?? null,
            'usage' => [
                'prompt_tokens' => $result['prompt_tokens'] ?? 0,
                'completion_tokens' => $result['completion_tokens'] ?? 0,
            ],
        ];
        $task->actual_cost_micros = $costMicros;
        $task->finished_at = now();
        $task->save();

        if ($task->quota_units > 0 || $task->credit_units > 0) {
            $this->billing->consumeTask($task, $costMicros);
        }
        $this->reviews->createForTask($task, null, $reviewStatus, $hits);
        $this->event($task, AiLabTaskStatus::RUNNING, AiLabTaskStatus::SUCCEEDED, 'system', '文案生成完成');

        return $task->fresh();
    }

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function normalizeInput(string $capability, array $input): array
    {
        $topic = trim((string) ($input['topic'] ?? ''));
        if ($topic === '') {
            throw new AiLabException(AiLabErrorCode::INVALID_INPUT, '请填写主题。', 422);
        }

        $normalized = [
            'topic' => mb_substr($topic, 0, 100),
            'keywords' => mb_substr(trim((string) ($input['keywords'] ?? '')), 0, 300),
            'tone' => mb_substr(trim((string) ($input['tone'] ?? '')), 0, 20),
            'template_code' => isset($input['template_code']) ? (string) $input['template_code'] : null,
        ];

        if ($capability === AiLabCapability::IMAGE) {
            $normalized['size'] = (string) ($input['size'] ?? '720*1280');
        }

        if ($capability === AiLabCapability::VIDEO) {
            $model = $this->providers->video()->model();
            $allowedDurations = str_contains($model, '2.5') ? [5, 10] : [5, 10, 15];
            $duration = (int) ($input['duration'] ?? 10);
            if (! in_array($duration, $allowedDurations, true)) {
                throw new AiLabException(AiLabErrorCode::INVALID_INPUT, '该视频模型仅支持 '.implode('/', $allowedDurations).' 秒。', 422);
            }
            $resolution = (string) ($input['resolution'] ?? '480P');
            if (! in_array($resolution, ['480P', '720P', '1080P'], true)) {
                throw new AiLabException(AiLabErrorCode::INVALID_INPUT, '不支持的视频分辨率。', 422);
            }
            if (! str_contains($model, '2.5') && $resolution === '480P') {
                throw new AiLabException(AiLabErrorCode::INVALID_INPUT, '该视频模型不支持 480P，请选择 720P 或 1080P。', 422);
            }

            $imagePayload = (string) ($input['image_payload'] ?? $input['image_url'] ?? '');
            if ($imagePayload === '') {
                throw new AiLabException(AiLabErrorCode::INVALID_INPUT, '请先选择一张菜品或商品首帧图。', 422);
            }
            if (! str_starts_with($imagePayload, 'data:image/') && ! preg_match('#^https?://#i', $imagePayload)) {
                throw new AiLabException(AiLabErrorCode::INVALID_INPUT, '首帧图必须是图片 URL 或 Base64 图片。', 422);
            }

            $normalized['resolution'] = $resolution;
            $normalized['duration'] = $duration;
            $normalized['image_payload'] = $imagePayload;
            $normalized['store_product_id'] = isset($input['store_product_id']) ? (int) $input['store_product_id'] : null;
        }

        return $normalized;
    }

    private function assertActiveLimit(string $scopeType, int $scopeId, string $capability): void
    {
        $limit = (int) config("services.ai_lab.limits.max_active.{$capability}", 1);
        $active = AiLabTask::query()
            ->where('scope_type', $scopeType)
            ->where('scope_id', $scopeId)
            ->where('capability', $capability)
            ->whereIn('status', AiLabTaskStatus::active())
            ->count();

        if ($active >= $limit) {
            throw new AiLabException(AiLabErrorCode::ACTIVE_TASK_EXISTS, '已有进行中的任务，请等待完成后再试。', 409);
        }
    }

    /** @param Builder<AiLabTask> $query
     * @param  array<string, mixed>  $filters
     */
    private function applyFilters($query, array $filters): void
    {
        if (! empty($filters['capability'])) {
            $query->where('capability', (string) $filters['capability']);
        }
        if (! empty($filters['status'])) {
            $query->where('status', (string) $filters['status']);
        }
        if (! empty($filters['review_status'])) {
            $query->where('review_status', (string) $filters['review_status']);
        }
        if (! empty($filters['scope_type'])) {
            $query->where('scope_type', (string) $filters['scope_type']);
        }
        if (! empty($filters['date_from'])) {
            $query->whereDate('created_at', '>=', (string) $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('created_at', '<=', (string) $filters['date_to']);
        }
        if (! empty($filters['keyword'])) {
            $keyword = '%'.str_replace(['%', '_'], ['\%', '\_'], (string) $filters['keyword']).'%';
            $query->where('title', 'like', $keyword);
        }
    }
}
