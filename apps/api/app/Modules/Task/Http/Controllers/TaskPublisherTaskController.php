<?php

namespace App\Modules\Task\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Audit\Models\OperationLog;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Audit\Services\AuditPayloadRedactor;
use App\Modules\Settings\Exceptions\SettingException;
use App\Modules\Settings\Services\SystemSettingService;
use App\Modules\Talent\Services\TalentDictionaryService;
use App\Modules\Task\Models\RewardBudgetPool;
use App\Modules\Task\Models\Task;
use App\Modules\Task\Models\TaskMaterialBatch;
use App\Modules\Task\Models\TaskMaterialSet;
use App\Modules\Task\Models\TaskPublisher;
use App\Modules\Task\Models\TaskVersion;
use App\Modules\Task\Services\AccountBatchService;
use App\Modules\Task\Services\PublisherDepositService;
use App\Modules\Task\Services\RewardBudgetService;
use App\Modules\Task\Services\TaskDefinitionService;
use App\Modules\Task\Services\TaskMaterialBatchService;
use App\Modules\Task\Services\TaskPublishingPermissionService;
use App\Modules\Task\Services\TaskPublishOptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TaskPublisherTaskController extends Controller
{
    private function ownBatches(Request $request)
    {
        $owner = $this->publisher($request)->admin_user_id;
        abort_unless($owner, 403);

        return TaskMaterialBatch::query()
            ->where('created_by_admin_id', $owner)
            ->where('status', 'ready')->whereNull('locked_at')
            ->withCount(['sets as available_count' => fn ($query) => $query->where(
                'status', '!=', TaskMaterialSet::STATUS_INVALID
            )]);
    }

    public function materialBatches(Request $request): JsonResponse
    {
        return ApiResponse::success($this->ownBatches($request)->latest('id')->get()
            ->filter(fn ($batch) => $batch->available_count > 0)->values()
            ->map(fn ($batch) => ['id' => $batch->public_id, 'name' => $batch->name,
                'set_count' => $batch->available_count, 'release_policy' => $batch->release_policy]));
    }

    public function budgets(Request $request, RewardBudgetService $budgets): JsonResponse
    {
        $type = $request->validate(['asset_type' => ['sometimes', 'in:points,coupon,wallet_cash']])['asset_type'] ?? null;
        $query = RewardBudgetPool::query()->where('status', 'active');
        if ($type !== null) {
            $query->where('asset_type', $type);
        }

        return ApiResponse::success($query->orderBy('id')->get()->map(fn (RewardBudgetPool $pool) => $budgets->present($pool)));
    }

    public function options(TaskPublishOptionService $options): JsonResponse
    {
        return ApiResponse::success(['scenarios' => $options->scenarios(), 'tags' => $options->tags()]);
    }

    public function index(Request $request, TaskDefinitionService $tasks): JsonResponse
    {
        $publisher = $this->publisher($request);
        $items = Task::query()
            ->where('created_by_admin_id', $publisher->admin_user_id)
            ->where('status', '!=', 'archived')
            ->latest('id')
            ->get()
            ->map(fn (Task $task) => $tasks->present($task));

        return ApiResponse::success(['items' => $items, 'pagination' => ['page' => 1, 'page_size' => $items->count(), 'total' => $items->count()]]);
    }

    public function store(
        Request $request,
        TaskDefinitionService $tasks,
        SystemSettingService $settings,
        AuditLogger $audit,
        TaskPublishingPermissionService $permissions,
        TalentDictionaryService $dictionary,
        TaskPublishOptionService $publishOptions,
    ): JsonResponse {
        $publisher = $this->publisher($request);
        if (! $permissions->publisherCanPublish($publisher)) {
            return ApiResponse::error('PUBLISHER_PERMISSION_REVOKED', '发布权限已撤销。', 403);
        }
        $definition = $this->definition($request, $settings, $dictionary, $publishOptions);
        $guard = $this->guardTalentPublishing($publisher, (bool) ($definition['talent_only'] ?? false));
        if ($guard !== null) {
            return $guard;
        }
        $task = $tasks->create($publisher->adminUser, $definition, $this->key($request), 'user_frontend');
        $presented = $tasks->present($task);
        $audit->record($publisher->adminUser, 'task.create_draft', 'task', $task->public_id, null, $presented, '用户端发布管理员保存任务草稿。');

        return ApiResponse::success($presented, 201);
    }

    public function update(
        Request $request,
        Task $task,
        TaskDefinitionService $tasks,
        SystemSettingService $settings,
        AuditLogger $audit,
        TalentDictionaryService $dictionary,
        TaskPublishOptionService $publishOptions,
    ): JsonResponse {
        $publisher = $this->own($request, $task);
        $version = $request->validate(['version' => ['required', 'integer', 'min:1']])['version'];
        $definition = $this->definition($request, $settings, $dictionary, $publishOptions);
        $guard = $this->guardTalentPublishing($publisher, (bool) ($definition['talent_only'] ?? false));
        if ($guard !== null) {
            return $guard;
        }
        $before = $tasks->present($task);
        $changed = $tasks->update($publisher->adminUser, $task, $definition, $version);
        $after = $tasks->present($changed);
        $audit->record($publisher->adminUser, 'task.publisher_create_version', 'task', $task->public_id, $before, $after, '用户端发布管理员编辑任务并生成版本快照。');

        return ApiResponse::success($after);
    }

    public function show(Request $request, Task $task, TaskDefinitionService $tasks): JsonResponse
    {
        $this->own($request, $task);

        return ApiResponse::success($tasks->present($task));
    }

    public function batches(Request $request, Task $task, AccountBatchService $batches): JsonResponse
    {
        $this->own($request, $task);
        $data = $request->validate(['before' => ['sometimes', 'ulid']]);

        return ApiResponse::success($batches->progress($task->id, before: $data['before'] ?? null));
    }

    public function versions(Request $request, Task $task, TaskDefinitionService $tasks): JsonResponse
    {
        $this->own($request, $task);

        return ApiResponse::success($tasks->versionSummaries($task));
    }

    public function audit(Request $request, Task $task, AuditPayloadRedactor $redactor): JsonResponse
    {
        $this->own($request, $task);
        $items = OperationLog::query()
            ->with('adminUser:id,public_id,display_name')
            ->where('subject_type', 'task')
            ->where('subject_id', $task->public_id)
            ->latest('created_at')
            ->limit(100)
            ->get()
            ->map(fn (OperationLog $log): array => [
                'id' => $log->public_id,
                'action' => $log->action,
                'actor' => $log->adminUser?->display_name,
                'reason' => $log->reason,
                'before' => $redactor->redact($log->before_value),
                'after' => $redactor->redact($log->after_value),
                'created_at' => $log->created_at?->toIso8601String(),
            ])->values();

        return ApiResponse::success(['items' => $items]);
    }

    public function status(Request $request, Task $task, TaskDefinitionService $tasks, AuditLogger $audit, PublisherDepositService $deposits): JsonResponse
    {
        $publisher = $this->own($request, $task);
        $data = $request->validate([
            'action' => ['required', 'in:publish,pause,resume,close,archive'], 'reason' => ['required', 'string', 'min:1', 'max:500'],
            'existing_claim_policy' => ['sometimes', 'nullable', 'in:continue,terminate_without_compensation,terminate_with_compensation'],
        ]);
        $before = $tasks->present($task);
        $charge = false;
        if ($data['action'] === 'publish') {
            $talentTask = $this->isTalentTask($task);
            $guard = $this->guardTalentPublishing($publisher, $talentTask);
            if ($guard !== null) {
                return $guard;
            }
            if ($talentTask && $publisher->publisher_type === 'user') {
                $publisher->loadMissing('linkedUser');
                $deposits->holdForPublish($publisher->linkedUser, $task);
                $charge = true;
            }
        }
        try {
            $changed = $data['action'] === 'publish'
                ? $tasks->publish($publisher->adminUser, $task, $data['reason'], $this->key($request))
                : $tasks->transition($publisher->adminUser, $task, $data['action'], $data['reason'], $this->key($request), $data['existing_claim_policy'] ?? null);
        } catch (\Throwable $exception) {
            if ($charge) {
                $deposits->refundPublishFailure($task, '发布失败，自动退还达人任务发布服务费与保证金。');
            }
            throw $exception;
        }
        $after = $tasks->present($changed);
        $audit->record($publisher->adminUser, 'task.publisher_'.$data['action'], 'task', $task->public_id, $before, $after, $data['reason']);

        return ApiResponse::success($after);
    }

    private function isTalentTask(Task $task): bool
    {
        $version = TaskVersion::query()
            ->where('task_id', $task->id)
            ->where('version_no', $task->current_version_no)
            ->first();

        return (bool) ($version?->content['talent_only'] ?? false);
    }

    private function guardTalentPublishing(TaskPublisher $publisher, bool $talentOnly): ?JsonResponse
    {
        if ($publisher->publisher_type !== 'user') {
            return null;
        }
        $publisher->loadMissing('linkedUser');
        $user = $publisher->linkedUser;
        if ($user === null) {
            return ApiResponse::error('PUBLISHER_PERMISSION_DENIED', '发布主体未绑定用户。', 403);
        }
        if ($talentOnly && ! $user->can_publish_talent_tasks) {
            return ApiResponse::error('TALENT_PUBLISHER_PERMISSION_REQUIRED', '发布达人专属任务需先申请并开通达人任务发布权限。', 403);
        }
        if (! $talentOnly && $user->can_publish_talent_tasks && ! $user->can_publish_tasks) {
            return ApiResponse::error('TALENT_PUBLISHER_TALENT_ONLY', '达人任务发布人只能发布达人专属任务。', 422);
        }

        return null;
    }

    private function publisher(Request $request): TaskPublisher
    {
        /** @var TaskPublisher $publisher */ $publisher = $request->user();
        $publisher->loadMissing('adminUser');

        return $publisher;
    }

    private function own(Request $request, Task $task): TaskPublisher
    {
        $publisher = $this->publisher($request);
        abort_unless($task->created_by_admin_id === $publisher->admin_user_id, 404);

        return $publisher;
    }

    private function definition(
        Request $request,
        SystemSettingService $settings,
        TalentDictionaryService $dictionary,
        TaskPublishOptionService $publishOptions,
    ): array {
        $data = $request->validate([
            'business_scenario' => ['sometimes', Rule::in($publishOptions->scenarioCodes())],
            'project_name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'cover_image_url' => ['sometimes', 'nullable', app()->environment('production') ? 'url:https' : 'url:http,https', 'max:2048'],
            'supported_devices' => ['sometimes', 'array', 'min:1', 'max:2'],
            'supported_devices.*' => ['in:android,ios'],
            'visibility' => ['required', 'in:public,targeted_private'], 'category' => ['required', Task::CATEGORY_RULE],
            'task_type' => ['required', 'in:one_time,daily,weekly,monthly,milestone,repeatable'], 'participation_mode' => ['required', 'in:claim_and_submit,claim_and_auto_verify,auto_enroll'],
            'progress_target' => ['sometimes', 'integer', 'min:1'], 'progress_event_type' => ['sometimes', 'nullable', 'string', 'max:64'],
            'verification_mode' => ['required', 'in:manual,automatic'], 'title' => ['required', 'string', 'min:1', 'max:160'], 'description' => ['required', 'string', 'min:1', 'max:200000'],
            'tags' => ['sometimes', 'array', 'max:10'], 'tags.*' => ['string', 'min:1', 'max:30'],
            'rewards' => ['required', 'array', 'min:1'], 'rewards.*.type' => ['required', 'in:points,coupon,wallet_balance'],
            'rewards.*.points' => ['sometimes', 'integer', 'min:1'], 'rewards.*.balance_amount' => ['sometimes', 'integer', 'min:1'], 'rewards.*.coupon_template_id' => ['sometimes', 'string', 'size:26'],
            'rewards.*.quantity' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'reward_budgets' => ['required', 'array', 'min:1'], 'reward_budgets.*.reward_sequence' => ['required', 'integer', 'min:1'], 'reward_budgets.*.budget_pool_id' => ['required', 'string', 'size:26'],
            'reward_quota_total' => ['required', 'integer', 'min:1'], 'reward_quota_per_cycle' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'completion_window_hours' => ['sometimes', 'integer', 'min:1'], ...AccountBatchService::rules(), 'submission_limit' => ['sometimes', 'integer', 'min:1'], 'review_deadline_hours' => ['sometimes', 'integer', 'min:1'],
            'appeal_deadline_days' => ['sometimes', 'integer', 'min:1'], 'appeal_limit' => ['sometimes', 'integer', 'min:0'], 'attachment_rules' => ['sometimes', 'array'],
            'steps' => ['sometimes', 'array', 'max:20'], 'steps.*.id' => ['required', 'string', 'max:40'], 'steps.*.title' => ['required', 'string', 'max:100'],
            'steps.*.description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'steps.*.kind' => ['sometimes', 'in:instruction,link,qr_code,copy_text,image_guide,verification_image,form_input,confirmation'],
            'steps.*.input_type' => ['required', 'in:none,text,image,text_image,link'],
            'steps.*.required' => ['required', 'boolean'], 'steps.*.link_url' => ['sometimes', 'nullable', app()->environment('production') ? 'url:https' : 'url:http,https', 'max:2048'],
            'steps.*.copy_text' => ['sometimes', 'nullable', 'string', 'max:5000'], 'steps.*.example_image_url' => ['sometimes', 'nullable', app()->environment('production') ? 'url:https' : 'url:http,https', 'max:2048'],
            'steps.*.example_video_url' => ['sometimes', 'nullable', app()->environment('production') ? 'url:https' : 'url:http,https', 'max:2048'],
            'steps.*.button_text' => ['sometimes', 'nullable', 'string', 'max:20'], 'steps.*.placeholder' => ['sometimes', 'nullable', 'string', 'max:120'],
            'steps.*.min_files' => ['sometimes', 'integer', 'min:1', 'max:9'], 'steps.*.max_files' => ['sometimes', 'integer', 'min:1', 'max:9'],
            'claim_starts_at' => ['required', 'date'], 'claim_ends_at' => ['required', 'date'], 'submit_ends_at' => ['required', 'date'], 'rules' => ['sometimes', 'array'],
            'talent_only' => ['sometimes', 'boolean'],
            // 发布人昵称在接单前强制隐藏，可用模糊代称替代（如「某知名奶茶」）。
            'publisher_alias' => ['sometimes', 'nullable', 'string', 'max:40'],
            // 素材包是否在接单前隐藏由任务主决定，默认不隐藏。
            'material_batch_id' => ['sometimes', 'nullable', 'string', 'size:26'],
            'hide_material_pack_before_claim' => ['sometimes', 'boolean'],
            'talent_category_code' => ['sometimes', 'nullable', 'string', 'max:24', Rule::in($dictionary->taskCategoryCodes())],
            'min_level_code' => ['sometimes', 'nullable', 'string', 'max:24', Rule::in($dictionary->levelCodes())],
        ]);

        if (! empty($data['material_batch_id'])) {
            if (! $this->ownBatches($request)->where('public_id', $data['material_batch_id'])->exists()) {
                throw ValidationException::withMessages(['material_batch_id' => ['素材包不可用，请重新选择。']]);
            }
            $data['material_batch'] = app(TaskMaterialBatchService::class)
                ->reference($data['material_batch_id']);
            if ($data['reward_quota_total'] > $data['material_batch']['set_count']) {
                throw ValidationException::withMessages(['material_batch_id' => ['可用素材组数不足，请减少任务名额。']]);
            }
        }
        $batchRule = AccountBatchService::config($data);
        $steps = AccountBatchService::steps($data);
        unset($data['material_batch_id'], $data['batch_platform'], $data['batch_limit'], $data['batch_followers']);

        $businessScenario = $data['business_scenario'] ?? 'user_bounty';
        $talentOnly = (bool) ($data['talent_only'] ?? false) || $publishOptions->isTalentScenario($businessScenario);
        if ($talentOnly && blank($data['talent_category_code'] ?? null)) {
            throw ValidationException::withMessages(['talent_category_code' => ['达人任务必须选择达人任务类目。']]);
        }

        return [
            ...$data,
            'business_scenario' => $businessScenario,
            'project_name' => $data['project_name'] ?? null,
            'cover_image_url' => $data['cover_image_url'] ?? null,
            'supported_devices' => $data['supported_devices'] ?? ['android', 'ios'],
            'tags' => $data['tags'] ?? [],
            'completion_window_hours' => $data['completion_window_hours'] ?? $this->integerSetting($settings, 'tasks.default_completion_window_hours', 24),
            'account_batch' => $batchRule,
            'submission_limit' => $data['submission_limit'] ?? $this->integerSetting($settings, 'tasks.default_submission_limit', 3),
            'review_deadline_hours' => $data['review_deadline_hours'] ?? $this->integerSetting($settings, 'tasks.default_review_hours', 48),
            'appeal_deadline_days' => $data['appeal_deadline_days'] ?? $this->integerSetting($settings, 'tasks.default_appeal_days', 7),
            'appeal_limit' => $data['appeal_limit'] ?? $this->integerSetting($settings, 'tasks.default_appeal_limit', 1),
            'progress_target' => $data['progress_target'] ?? 1,
            'progress_event_type' => $data['progress_event_type'] ?? null,
            'rules' => $data['rules'] ?? [],
            'steps' => $steps,
            'talent_only' => $talentOnly,
            'talent_category_code' => $talentOnly ? ($data['talent_category_code'] ?? null) : null,
            'min_level_code' => $talentOnly ? ($data['min_level_code'] ?? null) : null,
            'publisher_alias' => filled($data['publisher_alias'] ?? null) ? trim((string) $data['publisher_alias']) : null,
            'hide_material_pack_before_claim' => (bool) ($data['hide_material_pack_before_claim'] ?? false),
        ];
    }

    private function integerSetting(SystemSettingService $settings, string $key, int $legacyFallback): int
    {
        try {
            return (int) $settings->read($key)['value'];
        } catch (SettingException) {
            return $legacyFallback;
        }
    }

    private function key(Request $request): string
    {
        $key = (string) $request->header('Idempotency-Key');
        abort_unless(strlen($key) >= 12 && strlen($key) <= 128, 422, 'Idempotency-Key is required.');

        return $key;
    }
}
