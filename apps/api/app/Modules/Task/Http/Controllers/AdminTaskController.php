<?php

namespace App\Modules\Task\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Robot\Services\RobotForwardDispatchService;
use App\Modules\Settings\Exceptions\SettingException;
use App\Modules\Settings\Services\SystemSettingService;
use App\Modules\Talent\Services\TalentDictionaryService;
use App\Modules\Task\Models\Task;
use App\Modules\Task\Models\TaskVersion;
use App\Modules\Task\Services\AccountBatchService;
use App\Modules\Task\Services\DispatchAudience;
use App\Modules\Task\Services\TaskDataBatchService;
use App\Modules\Task\Services\TaskDefinitionService;
use App\Modules\Task\Services\TaskMaterialBatchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminTaskController extends Controller
{
    public function index(Request $request, TaskDefinitionService $tasks): JsonResponse
    {
        $items = Task::query()->latest('id')->get()->map(fn (Task $task) => $tasks->present($task));

        return ApiResponse::success(['items' => $items, 'pagination' => ['page' => 1, 'page_size' => $items->count(), 'total' => $items->count()]]);
    }

    public function publishApprovals(TaskDefinitionService $tasks): JsonResponse
    {
        $items = Task::query()
            ->whereHas('publishApprovals')
            ->latest('id')
            ->get()
            ->map(fn (Task $task) => $tasks->present($task))
            ->filter(fn (array $item) => $item['publish_approval'] !== null)
            ->values();

        return ApiResponse::success(['items' => $items, 'pagination' => ['page' => 1, 'page_size' => $items->count(), 'total' => $items->count()]]);
    }

    public function show(Task $task, TaskDefinitionService $tasks): JsonResponse
    {
        return ApiResponse::success($tasks->present($task));
    }

    public function forward(Request $request, Task $task, RobotForwardDispatchService $dispatch, AuditLogger $audit): JsonResponse
    {
        /** @var AdminUser $admin */
        $admin = $request->user();
        $result = $dispatch->forwardTask($admin, $task);
        $audit->record($admin, 'task.forward', 'task', $task->public_id, null, $result, '管理员手动转发任务到机器人目标群。');

        return ApiResponse::success($result, 200, '任务转发已提交，请根据消息状态确认最终投递结果。');
    }

    public function store(Request $request, TaskDefinitionService $tasks, AuditLogger $audit, SystemSettingService $settings, TaskDataBatchService $batches, TalentDictionaryService $dictionary, TaskMaterialBatchService $materials): JsonResponse
    {
        $content = $this->definition($request, $settings, $batches, $dictionary, $materials);
        $this->ensurePlatformWideAllowed($request, $content);
        /** @var AdminUser $admin */ $admin = $request->user();
        if (($content['dispatch_mode'] ?? null) === 'public') {
            unset($content['dispatch_mode']);
        }
        $task = $tasks->create($admin, $content, $this->key($request));
        $presented = $tasks->present($task);
        $audit->record($admin, 'task.create_draft', 'task', $task->public_id, null, $presented);

        return ApiResponse::success($presented, 201);
    }

    public function update(Request $request, Task $task, TaskDefinitionService $tasks, AuditLogger $audit, SystemSettingService $settings, TaskDataBatchService $batches, TalentDictionaryService $dictionary, TaskMaterialBatchService $materials): JsonResponse
    {
        $content = $this->definition($request, $settings, $batches, $dictionary, $materials, $task);
        $this->ensurePlatformWideAllowed($request, $content, $task);
        $version = $request->validate(['version' => ['required', 'integer', 'min:1']])['version'];
        /** @var AdminUser $admin */ $admin = $request->user();
        $before = $tasks->present($task);
        $after = $tasks->present($tasks->update($admin, $task, $content, $version));
        $audit->record($admin, 'task.create_version', 'task', $task->public_id, $before, $after);

        return ApiResponse::success($after);
    }

    public function versions(Task $task, TaskDefinitionService $tasks): JsonResponse
    {
        return ApiResponse::success($tasks->versionSummaries($task));
    }

    public function rollback(Request $request, Task $task, int $versionNo, TaskDefinitionService $tasks, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500'], 'current_version' => ['required', 'integer', 'min:1']]);
        /** @var AdminUser $admin */ $admin = $request->user();
        $result = $tasks->rollback($admin, $task, $versionNo, $data['current_version']);
        $audit->record($admin, 'task.rollback_version', 'task', $task->public_id, null, $tasks->present($result), $data['reason']);

        return ApiResponse::success($tasks->present($result), 201);
    }

    public function status(Request $request, Task $task, TaskDefinitionService $tasks, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:publish,pause,resume,close,archive'], 'reason' => ['required', 'string', 'min:1', 'max:500'],
            'existing_claim_policy' => ['sometimes', 'nullable', 'in:continue,terminate_without_compensation,terminate_with_compensation'],
        ]);
        /** @var AdminUser $admin */ $admin = $request->user();
        $before = $tasks->present($task);
        $changed = $data['action'] === 'publish'
            ? $tasks->publish($admin, $task, $data['reason'], $this->key($request))
            : $tasks->transition($admin, $task, $data['action'], $data['reason'], $this->key($request), $data['existing_claim_policy'] ?? null);
        $after = $tasks->present($changed);
        $audit->record($admin, 'task.'.$data['action'], 'task', $task->public_id, $before, $after, $data['reason']);

        return ApiResponse::success($after);
    }

    public function reviewPublishApproval(Request $request, Task $task, TaskDefinitionService $tasks, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'note' => ['required', 'string', 'min:1', 'max:500'],
        ]);
        /** @var AdminUser $admin */ $admin = $request->user();
        $before = $tasks->present($task);
        $changed = $tasks->reviewPublishApproval($admin, $task, $data['decision'], $data['note'], $this->key($request));
        $after = $tasks->present($changed);
        $audit->record($admin, 'task.publish_approval.'.$data['decision'], 'task', $task->public_id, $before, $after, $data['note']);

        return ApiResponse::success($after);
    }

    /** @return array<string,mixed> */
    private function definition(Request $request, SystemSettingService $settings, TaskDataBatchService $batches, TalentDictionaryService $dictionary, TaskMaterialBatchService $materials, ?Task $task = null): array
    {
        $data = $request->validate([
            'business_scenario' => ['sometimes', 'in:platform_task,user_bounty,growth_challenge,referral_milestone'],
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
            'rewards.*.points' => ['sometimes', 'integer', 'min:1'], 'rewards.*.balance_amount' => ['sometimes', 'integer', 'min:1'],
            'rewards.*.coupon_template_id' => ['sometimes', 'string', 'size:26'],
            'rewards.*.quantity' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'reward_budgets' => ['required', 'array', 'min:1'], 'reward_budgets.*.reward_sequence' => ['required', 'integer', 'min:1'],
            'reward_budgets.*.budget_pool_id' => ['required', 'string', 'size:26'], 'reward_quota_total' => ['required', 'integer', 'min:1'],
            'reward_quota_per_cycle' => ['sometimes', 'nullable', 'integer', 'min:1'], 'completion_window_hours' => ['sometimes', 'integer', 'min:1'],
            ...AccountBatchService::rules(), 'submission_limit' => ['sometimes', 'integer', 'min:1'], 'review_deadline_hours' => ['sometimes', 'integer', 'min:1'],
            'appeal_deadline_days' => ['sometimes', 'integer', 'min:1'], 'appeal_limit' => ['sometimes', 'integer', 'min:0'],
            'virtual_view_count' => ['sometimes', 'integer', 'min:0', 'max:100000000'],
            'public_data_verification' => ['sometimes', 'array'],
            'public_data_verification.enabled' => ['sometimes', 'boolean'],
            'public_data_verification.relative_threshold_percent' => ['sometimes', 'numeric', 'min:0', 'max:1000'],
            'public_data_verification.absolute_threshold' => ['sometimes', 'integer', 'min:0', 'max:100000000'],
            'attachment_rules' => ['sometimes', 'array'],
            'steps' => ['sometimes', 'array', 'max:20'], 'steps.*.id' => ['required', 'string', 'max:40'], 'steps.*.title' => ['required', 'string', 'max:100'],
            'steps.*.description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'steps.*.kind' => ['sometimes', 'in:instruction,link,qr_code,copy_text,image_guide,verification_image,form_input,confirmation'],
            'steps.*.input_type' => ['required', 'in:none,text,image,text_image,link'],
            'steps.*.required' => ['required', 'boolean'], 'steps.*.link_url' => ['sometimes', 'nullable', app()->environment('production') ? 'url:https' : 'url:http,https', 'max:2048'],
            'steps.*.copy_text' => ['sometimes', 'nullable', 'string', 'max:5000'], 'steps.*.example_image_url' => ['sometimes', 'nullable', app()->environment('production') ? 'url:https' : 'url:http,https', 'max:2048'],
            'steps.*.example_video_url' => ['sometimes', 'nullable', app()->environment('production') ? 'url:https' : 'url:http,https', 'max:2048'],
            'steps.*.button_text' => ['sometimes', 'nullable', 'string', 'max:20'], 'steps.*.placeholder' => ['sometimes', 'nullable', 'string', 'max:120'],
            'steps.*.min_files' => ['sometimes', 'integer', 'min:1', 'max:9'], 'steps.*.max_files' => ['sometimes', 'integer', 'min:1', 'max:9'],
            'claim_starts_at' => ['required', 'date'], 'claim_ends_at' => ['required', 'date'],
            'submit_ends_at' => ['required', 'date'], 'rules' => ['sometimes', 'array'],
            'data_batch_id' => ['sometimes', 'nullable', 'string', 'size:26'],
            // 任务素材组：按槽位配对的图片组，领取时一人一组且互不重复。
            'material_batch_id' => ['sometimes', 'nullable', 'string', 'size:26'],
            'material_release_policy' => ['sometimes', 'nullable', 'in:usage_based,always_release,always_void'],
            // 圈内任务：绑定后只在对应圈子的任务列表中展示，留空为普通任务。
            'circle_id' => ['sometimes', 'nullable', 'string', 'size:26', Rule::exists('circles', 'public_id')],
            // 平台投放任务：strict 隔离校区也可跨校展示，仅超级管理员可设置。
            'is_platform_wide' => ['sometimes', 'boolean'],
            // 达人专属任务：仅拥有达人身份的用户可见、可领取。
            'dispatch_strategy' => ['exclude_unless:dispatch_mode,assigned', 'sometimes', 'in:user,talent,filter,group,random,smart'],
            'dispatch_accept' => ['exclude_unless:dispatch_mode,assigned', 'sometimes', 'in:direct,race,confirm'],
            'dispatch_mode' => ['sometimes', 'in:public,assigned'],
            'assignee_ids' => ['exclude_unless:dispatch_mode,assigned', 'required', 'array', 'min:1', 'max:200'],
            'assignee_ids.*' => ['string', 'ulid', 'distinct:ignore_case'],
            'talent_only' => ['sometimes', 'boolean'],
            'talent_category_code' => ['sometimes', 'nullable', 'string', 'max:24', Rule::in($dictionary->taskCategoryCodes())],
            'min_level_code' => ['sometimes', 'nullable', 'string', 'max:24', Rule::in($dictionary->levelCodes())],
            // 发布人昵称在接单前强制隐藏，可用模糊代称替代（如「某知名奶茶」）。
            'publisher_alias' => ['sometimes', 'nullable', 'string', 'max:40'],
            // 素材包是否在接单前隐藏由任务主决定，默认不隐藏。
            'hide_material_pack_before_claim' => ['sometimes', 'boolean'],
        ]);

        if (($data['dispatch_mode'] ?? null) === 'assigned') {
            if (($data['dispatch_strategy'] ?? '') === 'talent') {
                $data['talent_only'] = true;
            }
            $ids = array_map('strtoupper', array_values($data['assignee_ids']));
            $active = User::query()->whereIn('public_id', $ids)->where('status', 'active')->pluck('public_id')->all();
            if (array_diff($ids, $active)) {
                throw ValidationException::withMessages(['assignee_ids' => ['指定用户不存在或已停用，请核对用户 UID。']]);
            }
            sort($ids);
            $data['assignee_ids'] = $ids;
        }
        $content = [
            ...$data,
            'business_scenario' => $data['business_scenario'] ?? 'platform_task',
            'project_name' => $data['project_name'] ?? null,
            'cover_image_url' => $data['cover_image_url'] ?? null,
            'supported_devices' => $data['supported_devices'] ?? ['android', 'ios'],
            'tags' => $data['tags'] ?? [],
            'completion_window_hours' => $data['completion_window_hours'] ?? $this->integerSetting($settings, 'tasks.default_completion_window_hours', 24),
            'account_batch' => AccountBatchService::config($data), 'submission_limit' => $data['submission_limit'] ?? $this->integerSetting($settings, 'tasks.default_submission_limit', 3),
            'review_deadline_hours' => $data['review_deadline_hours'] ?? $this->integerSetting($settings, 'tasks.default_review_hours', 48),
            'appeal_deadline_days' => $data['appeal_deadline_days'] ?? $this->integerSetting($settings, 'tasks.default_appeal_days', 7),
            'appeal_limit' => $data['appeal_limit'] ?? $this->integerSetting($settings, 'tasks.default_appeal_limit', 1),
            'virtual_view_count' => $data['virtual_view_count'] ?? 0,
            'public_data_verification' => [
                'enabled' => (bool) ($data['public_data_verification']['enabled'] ?? false),
                'relative_threshold_percent' => (float) ($data['public_data_verification']['relative_threshold_percent'] ?? 20),
                'absolute_threshold' => (int) ($data['public_data_verification']['absolute_threshold'] ?? 10),
            ],
            'progress_target' => $data['progress_target'] ?? 1,
            'progress_event_type' => $data['progress_event_type'] ?? null,
            'rules' => $data['rules'] ?? [],
            'steps' => AccountBatchService::steps($data),
            'is_platform_wide' => (bool) ($data['is_platform_wide'] ?? false),
            'talent_only' => (bool) ($data['talent_only'] ?? false),
            'talent_category_code' => ! empty($data['talent_only']) ? ($data['talent_category_code'] ?? null) : null,
            'min_level_code' => ! empty($data['talent_only']) ? ($data['min_level_code'] ?? null) : null,
            'publisher_alias' => filled($data['publisher_alias'] ?? null) ? trim((string) $data['publisher_alias']) : null,
            'hide_material_pack_before_claim' => (bool) ($data['hide_material_pack_before_claim'] ?? false),
        ];
        // 归属圈子只在请求显式携带时写入，否则沿用任务已有关联，避免清理式保存把它改成 null。
        if (array_key_exists('circle_id', $data)) {
            $content['circle_id'] = filled($data['circle_id']) ? $data['circle_id'] : null;
        } else {
            unset($content['circle_id']);
        }
        unset($content['data_batch_id'], $content['material_batch_id'], $content['material_release_policy']);
        if (! empty($data['data_batch_id'])) {
            // 批次在发布时锁定，编辑已发布任务若沿用原批次，直接复用版本快照，避免被「不能重复使用」拦下。
            $content['data_batch'] = $this->reusableBatch($task, 'data_batch', $data['data_batch_id'])
                ?? $batches->reference($data['data_batch_id']);
        }
        if (! empty($data['material_batch_id'])) {
            $content['material_batch'] = $this->reusableBatch($task, 'material_batch', $data['material_batch_id'])
                ?? $materials->reference($data['material_batch_id']);
            if (! empty($data['material_release_policy'])) {
                $content['material_batch']['release_policy'] = $data['material_release_policy'];
            }
        }

        DispatchAudience::validate($content);

        return $content;
    }

    /**
     * 复用当前任务版本里已绑定的批次快照。
     *
     * 数据批次与素材组在发布时锁定，再次读取会被「不能重复使用」拦截；
     * 编辑已发布任务时只要选中的还是同一个批次，就应该沿用原快照而不是强制换新批次。
     *
     * @return array<string,mixed>|null
     */
    private function reusableBatch(?Task $task, string $key, string $publicId): ?array
    {
        if ($task === null) {
            return null;
        }
        $content = TaskVersion::query()
            ->where('task_id', $task->id)
            ->where('version_no', $task->current_version_no)
            ->value('content');
        $existing = is_array($content) ? ($content[$key] ?? null) : null;

        return is_array($existing) && ($existing['id'] ?? null) === $publicId ? $existing : null;
    }

    private function integerSetting(SystemSettingService $settings, string $key, int $legacyFallback): int
    {
        try {
            return (int) $settings->read($key)['value'];
        } catch (SettingException) {
            return $legacyFallback;
        }
    }

    /** @param array<string,mixed> $content */
    private function ensurePlatformWideAllowed(Request $request, array $content, ?Task $task = null): void
    {
        $requested = (bool) ($content['is_platform_wide'] ?? false);
        if ($task !== null && $requested === (bool) $task->is_platform_wide) {
            return;
        }
        if ($task === null && ! $requested) {
            return;
        }
        /** @var AdminUser|null $admin */
        $admin = $request->user();
        abort_unless($admin?->roles()->where('code', 'super_admin')->exists(), 403, '仅超级管理员可调整平台投放范围。');
    }

    private function key(Request $request): string
    {
        $key = (string) $request->header('Idempotency-Key');
        abort_unless(strlen($key) >= 12 && strlen($key) <= 128, 422, 'Idempotency-Key is required.');

        return $key;
    }
}
