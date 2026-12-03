<?php

namespace App\Modules\Robot\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Campus\Models\Campus;
use App\Modules\Community\Models\CommunityPost;
use App\Modules\Robot\Exceptions\XpRobotException;
use App\Modules\Robot\Http\Controllers\Concerns\RestrictsRobotCampusAccess;
use App\Modules\Robot\Models\RobotMessageRequest;
use App\Modules\Robot\Models\RobotMomentConfig;
use App\Modules\Robot\Models\RobotMomentLog;
use App\Modules\Robot\Services\RobotForwardConfigService;
use App\Modules\Robot\Services\RobotForwardContentService;
use App\Modules\Robot\Services\RobotMessageService;
use App\Modules\Robot\Services\RobotMomentConfigService;
use App\Modules\Robot\Services\XpRobotClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminRobotMomentController extends Controller
{
    use RestrictsRobotCampusAccess;

    public function filterOptions(Request $request): JsonResponse
    {
        $data = $request->validate([
            'campus_id' => ['sometimes', 'nullable', 'string', 'max:26'],
        ]);
        $campusId = $data['campus_id'] ?? null;
        $campus = $campusId ? Campus::query()->where('public_id', $campusId)->where('status', 'active')->first() : null;
        if ($campusId && $campus === null) {
            throw ValidationException::withMessages(['campus_id' => '所选学校不存在或已停用，请重新选择。']);
        }
        $schoolsQuery = Campus::query()->where('status', 'active');
        if ($this->isCampusAgent($request)) {
            $schoolsQuery->whereIn('id', $this->agentCampusIds($request));
        }
        $schools = $schoolsQuery->orderBy('sort_order')->orderBy('name')
            ->get(['public_id', 'name', 'province', 'city'])
            ->map(fn (Campus $item): array => [
                'id' => $item->public_id,
                'name' => $item->name,
                'province' => $item->province,
                'city' => $item->city,
            ])->values();

        return ApiResponse::success([
            'schools' => $schools,
            'categories' => $campus === null ? [] : collect(CommunityPost::CATEGORIES)
                ->map(fn (string $name, string $code): array => ['code' => $code, 'name' => $name])->values(),
            'task_categories' => collect(RobotForwardContentService::TASK_CATEGORIES)
                ->map(fn (string $name, string $code): array => ['code' => $code, 'name' => $name])->values(),
        ]);
    }

    public function index(Request $request, RobotMomentConfigService $service): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'nullable', 'string', 'max:191'],
            'enabled' => ['sometimes', 'boolean'],
        ]);
        $items = RobotMomentConfig::query()
            ->when(filled($data['name'] ?? null), fn ($query) => $query->where('name', 'like', '%'.trim((string) $data['name']).'%'))
            ->when(array_key_exists('enabled', $data), fn ($query) => $query->where('enabled', (bool) $data['enabled']))
            // 学校/区域代理只能看到自己负责学校的配置，全站（无校区）配置不可见。
            ->when($this->isCampusAgent($request), fn ($query) => $query->whereIn('filter_rules->campus_id', $this->agentCampusPublicIds($request)))
            ->latest('id')
            ->limit(100)
            ->get()
            ->map(fn (RobotMomentConfig $config): array => $service->present($config))
            ->values();

        return ApiResponse::success(['items' => $items]);
    }

    public function show(Request $request, RobotMomentConfig $moment, RobotMomentConfigService $service): JsonResponse
    {
        $this->guardMomentAccess($request, $moment);

        return ApiResponse::success($service->present($moment));
    }

    public function store(Request $request, RobotMomentConfigService $service, AuditLogger $audit): JsonResponse
    {
        /** @var AdminUser $admin */
        $admin = $request->user();
        $data = $service->normalize($this->validateConfig($request));
        $this->guardAgentShareDefault($request, $data);
        $config = RobotMomentConfig::query()->create([
            ...$data,
            'created_by_admin_id' => $admin->id,
            'updated_by_admin_id' => $admin->id,
        ]);
        if ($config->agent_share_default) {
            // 代理发圈只使用一个平台账号配置，避免多个默认配置产生歧义。
            RobotMomentConfig::query()->whereKeyNot($config->id)->where('agent_share_default', true)
                ->update(['agent_share_default' => false]);
        }
        $presented = $service->present($config);
        $audit->record($admin, 'robot.moment.create', 'robot_moment_config', $config->public_id, null, $presented, '管理员新增朋友圈转发配置。');

        return ApiResponse::success($presented, 201, '朋友圈转发配置已创建。');
    }

    public function update(Request $request, RobotMomentConfig $moment, RobotMomentConfigService $service, AuditLogger $audit): JsonResponse
    {
        $this->guardMomentAccess($request, $moment);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $before = $service->present($moment);
        $data = $service->normalize($this->validateConfig($request));
        if (! $request->has('agent_share_default')) {
            $data['agent_share_default'] = $moment->agent_share_default;
        }
        $this->guardAgentShareDefault($request, $data, $request->has('agent_share_default'));
        // 切换内容类型后旧游标不可复用，避免跳过或错发内容。
        if (($moment->filter_rules['content_type'] ?? 'community_post') !== ($data['filter_rules']['content_type'] ?? 'community_post')) {
            $data['last_forwarded_post_id'] = 0;
            $data['last_dispatch_at'] = null;
        }
        $moment->fill($data);
        $moment->updated_by_admin_id = $admin->id;
        $moment->save();
        if ($moment->agent_share_default) {
            RobotMomentConfig::query()->whereKeyNot($moment->id)->where('agent_share_default', true)
                ->update(['agent_share_default' => false]);
        }
        $presented = $service->present($moment->fresh());
        $audit->record($admin, 'robot.moment.update', 'robot_moment_config', $moment->public_id, $before, $presented, '管理员编辑朋友圈转发配置。');

        return ApiResponse::success($presented, 200, '朋友圈转发配置已保存。');
    }

    /** 复制朋友圈转发配置：沿用筛选、模板与发布账号，副本默认停用并重置转发游标。 */
    public function duplicate(Request $request, RobotMomentConfig $moment, RobotMomentConfigService $service, AuditLogger $audit): JsonResponse
    {
        $this->guardMomentAccess($request, $moment);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $data = $request->validate([
            'name' => ['sometimes', 'nullable', 'string', 'max:191'],
        ]);
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            $name = $this->copyName($moment->name);
        }

        $targets = collect($moment->moment_targets ?? [])
            ->map(function (array $target): array {
                $target['target_id'] = strtolower((string) Str::ulid());

                return $target;
            })
            ->values()
            ->all();

        $copy = RobotMomentConfig::query()->create([
            'name' => $name,
            'description' => $moment->description,
            'enabled' => false,
            'filter_rules' => $moment->filter_rules ?? [],
            'template_config' => $moment->template_config ?? [],
            'moment_targets' => $targets,
            'last_forwarded_post_id' => 0,
            'last_forwarded_at' => null,
            'last_dispatch_at' => null,
            'created_by_admin_id' => $admin->id,
            'updated_by_admin_id' => $admin->id,
        ]);

        $presented = $service->present($copy->fresh());
        $audit->record(
            $admin,
            'robot.moment.duplicate',
            'robot_moment_config',
            $copy->public_id,
            $service->present($moment),
            $presented,
            '管理员复制朋友圈转发配置，源配置：'.$moment->public_id.'。',
        );

        return ApiResponse::success($presented, 201, '朋友圈转发配置已复制，副本默认停用。');
    }

    private function copyName(string $sourceName): string
    {
        $suffix = ' · 副本';
        $base = mb_substr($sourceName, 0, max(1, 191 - mb_strlen($suffix)));
        $name = $base.$suffix;
        $index = 2;
        while (RobotMomentConfig::query()->where('name', $name)->exists() && $index <= 99) {
            $tail = $suffix.' '.$index;
            $name = mb_substr($sourceName, 0, max(1, 191 - mb_strlen($tail))).$tail;
            $index++;
        }

        return $name;
    }

    public function destroy(Request $request, RobotMomentConfig $moment, RobotMomentConfigService $service, AuditLogger $audit): JsonResponse
    {
        $this->guardMomentAccess($request, $moment);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $before = $service->present($moment);
        $moment->delete();
        $audit->record($admin, 'robot.moment.delete', 'robot_moment_config', $moment->public_id, $before, null, '管理员删除朋友圈转发配置。');

        return ApiResponse::success(['id' => $moment->public_id], 200, '朋友圈转发配置已删除。');
    }

    public function status(Request $request, RobotMomentConfig $moment, RobotMomentConfigService $service, AuditLogger $audit): JsonResponse
    {
        $this->guardMomentAccess($request, $moment);
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $before = $service->present($moment);
        $moment->forceFill(['enabled' => (bool) $data['enabled'], 'updated_by_admin_id' => $admin->id])->save();
        $presented = $service->present($moment->fresh());
        $audit->record($admin, 'robot.moment.status', 'robot_moment_config', $moment->public_id, $before, $presented, '管理员调整朋友圈转发配置启停状态。');

        return ApiResponse::success($presented, 200, $moment->enabled ? '朋友圈转发配置已启用。' : '朋友圈转发配置已停用。');
    }

    public function preview(Request $request, RobotForwardConfigService $forward, RobotMomentConfigService $moments): JsonResponse
    {
        $data = $request->validate([
            'filter_rules' => ['required', 'array'],
            'filter_rules.content_type' => ['sometimes', 'nullable', Rule::in(RobotForwardConfigService::CONTENT_TYPES)],
            'template_config' => ['required', 'array'],
            'template_config.template' => ['required', 'string', 'min:1', 'max:5000'],
            'template_config.image_limit' => ['sometimes', 'integer', 'min:0', 'max:9'],
            'template_config.image_source' => ['sometimes', 'nullable', Rule::in(['all', 'first'])],
            'template_config.images' => ['sometimes', 'array', 'max:9'],
            'template_config.images.*' => ['string', 'max:2048', 'distinct'],
            'post_count' => ['sometimes', 'integer', 'min:1', 'max:10'],
        ]);
        $filterInput = $data['filter_rules'];
        if ($this->isCampusAgent($request)) {
            $filterInput = $this->agentPreviewFilter($request, $filterInput);
        }
        $filter = $forward->normalizeFilter($filterInput);
        $template = [
            ...$forward->normalizeTemplate($data['template_config']),
            'image_limit' => (int) ($data['template_config']['image_limit'] ?? 9),
            'images' => array_values((array) ($data['template_config']['images'] ?? [])),
        ];
        $items = $forward->sampleContent($filter, (int) ($data['post_count'] ?? 1));

        return ApiResponse::success([
            'message' => $moments->renderPreview($filter, $template, $items),
            'images' => $moments->momentImages($items, $template),
            'content_count' => $items->count(),
        ]);
    }

    public function test(
        Request $request,
        RobotMomentConfig $moment,
        RobotMomentConfigService $service,
        RobotForwardConfigService $forward,
        RobotMessageService $messages,
        AuditLogger $audit,
    ): JsonResponse {
        $this->guardMomentAccess($request, $moment);
        $data = $request->validate([
            'target_id' => ['required', 'string', 'max:64'],
            'post_count' => ['sometimes', 'integer', 'min:1', 'max:10'],
        ]);
        $target = collect($moment->moment_targets ?? [])->firstWhere('target_id', $data['target_id']);
        if (! is_array($target)) {
            throw ValidationException::withMessages(['target_id' => '目标账号不属于当前朋友圈配置。']);
        }
        $key = (string) $request->header('Idempotency-Key');
        if (strlen($key) < 12 || strlen($key) > 200) {
            throw ValidationException::withMessages(['idempotency_key' => 'Idempotency-Key 长度必须为 12 至 200 个字符。']);
        }

        $items = $forward->sampleContent($moment->filter_rules ?? [], (int) ($data['post_count'] ?? 1));
        $message = $service->render($moment, $items);
        $images = $service->momentImages($items, $moment->template_config ?? []);
        if ($images === []) {
            throw ValidationException::withMessages(['post_count' => '所选内容没有可用配图，XP 朋友圈要求至少 1 张图片，请换一条带封面的内容或调整配图设置后再测试。']);
        }
        $this->assertPublicImageUrls($images);

        /** @var AdminUser $admin */
        $admin = $request->user();
        $existing = RobotMessageRequest::query()
            ->where('created_by_admin_id', $admin->id)
            ->where('idempotency_key_hash', hash('sha256', $key))
            ->first();
        $record = $messages->send($admin, [
            'channel' => 'moment',
            'device_id' => (string) $target['device_id'],
            'wxid' => (string) $target['wxid'],
            'group_id' => 'moment',
            'group_name' => '朋友圈',
            'msg_type' => 'moment',
            'message' => $message,
            'payload' => ['images' => $images],
        ], $key, ['trigger_type' => 'CONFIG_TEST']);
        $presented = $messages->present($record);
        if ($existing === null) {
            $audit->record($admin, 'robot.moment.test', 'robot_moment_config', $moment->public_id, null, $presented, '管理员测试朋友圈转发配置。');
        }

        return ApiResponse::success($presented, 201, '测试朋友圈已提交，请在微信中确认发布结果。');
    }

    public function send(Request $request, RobotMessageService $messages, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'device_id' => ['required', 'string', 'max:191'],
            'wxid' => ['required', 'string', 'max:191'],
            'text' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'images' => ['sometimes', 'array', 'max:9'],
            'images.*' => ['string', 'max:2048', 'distinct'],
            'scheduled_at' => ['sometimes', 'nullable', 'date', 'after:now'],
        ]);
        $text = trim((string) ($data['text'] ?? ''));
        $images = array_values(array_filter(array_map('trim', $data['images'] ?? [])));
        foreach ($images as $index => $url) {
            if (! preg_match('#^https?://#i', $url)) {
                throw ValidationException::withMessages(["images.$index" => '朋友圈图片必须是 http(s) 开头的公网 URL。']);
            }
        }
        $this->assertPublicImageUrls($images);
        if ($images === []) {
            throw ValidationException::withMessages(['images' => 'XP 当前要求朋友圈至少带 1 张图片，请上传图片后再发布。']);
        }
        $key = (string) $request->header('Idempotency-Key');
        if (strlen($key) < 12 || strlen($key) > 200) {
            throw ValidationException::withMessages(['idempotency_key' => 'Idempotency-Key 长度必须为 12 至 200 个字符。']);
        }

        /** @var AdminUser $admin */
        $admin = $request->user();
        $existing = RobotMessageRequest::query()
            ->where('created_by_admin_id', $admin->id)
            ->where('idempotency_key_hash', hash('sha256', $key))
            ->first();
        $payload = [
            'channel' => 'moment',
            'device_id' => $data['device_id'],
            'wxid' => $data['wxid'],
            'group_id' => 'moment',
            'group_name' => '朋友圈',
            'msg_type' => 'moment',
            'message' => $text,
            'payload' => ['images' => $images],
            'scheduled_at' => $data['scheduled_at'] ?? null,
        ];
        $record = filled($data['scheduled_at'] ?? null)
            ? $messages->schedule($admin, $payload, $key)
            : $messages->send($admin, $payload, $key);
        $presented = $messages->present($record);
        if ($existing === null) {
            $audit->record(
                $admin,
                filled($data['scheduled_at'] ?? null) ? 'robot.moment.schedule' : 'robot.moment.send',
                'robot_message',
                $record->public_id,
                null,
                $presented,
                filled($data['scheduled_at'] ?? null) ? '管理员创建朋友圈定时发布计划。' : '管理员手动发布朋友圈。',
            );
        }

        return ApiResponse::success($presented, 201, filled($data['scheduled_at'] ?? null)
            ? '朋友圈定时发布计划已保存。'
            : '朋友圈发布请求已提交，请在微信中确认。');
    }

    public function sent(Request $request, XpRobotClient $client): JsonResponse
    {
        $data = $request->validate([
            'device_id' => ['required', 'string', 'max:191'],
            'wxid' => ['required', 'string', 'max:191'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'offset' => ['sometimes', 'integer', 'min:0'],
        ]);
        $this->guardMomentTarget($request, $data['device_id'], $data['wxid']);
        try {
            $result = $client->momentsMine(
                $data['device_id'],
                $data['wxid'],
                (int) ($data['limit'] ?? 20),
                (int) ($data['offset'] ?? 0),
            );
        } catch (XpRobotException $exception) {
            return $this->xpFailure($exception);
        }

        return ApiResponse::success([
            'items' => array_values((array) ($result['moments'] ?? [])),
            'count' => (int) ($result['count'] ?? 0),
        ]);
    }

    public function destroySent(Request $request, XpRobotClient $client, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'device_id' => ['required', 'string', 'max:191'],
            'wxid' => ['required', 'string', 'max:191'],
            'sns_id' => ['required', 'string', 'max:191'],
        ]);
        try {
            $result = $client->deleteMoment($data['device_id'], $data['wxid'], $data['sns_id']);
        } catch (XpRobotException $exception) {
            return $this->xpFailure($exception);
        }
        /** @var AdminUser $admin */
        $admin = $request->user();
        $audit->record($admin, 'robot.moment.delete_sent', 'robot_moment', $data['sns_id'], null, $result, '管理员删除已发布的朋友圈。');

        return ApiResponse::success($result, 200, '朋友圈删除请求已提交，请在微信中确认。');
    }

    public function logs(Request $request, RobotMomentConfigService $service): JsonResponse
    {
        $data = $request->validate([
            'config_id' => ['sometimes', 'nullable', 'string', 'max:26'],
            'status' => ['sometimes', 'nullable', 'string', 'max:32'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:200'],
        ]);
        $configId = $data['config_id'] ?? null;
        $logs = RobotMomentLog::query()
            ->with('config')
            ->when(filled($configId), function ($query) use ($configId, $request): void {
                $config = RobotMomentConfig::query()->where('public_id', $configId)->first();
                if ($config !== null) {
                    $this->guardMomentAccess($request, $config);
                }
                $query->where('moment_config_id', $config?->id ?? 0);
            })
            // 代理仅能查看自己学校配置产生的记录，全站配置日志不可见。
            ->when($this->isCampusAgent($request), fn ($query) => $query->whereHas(
                'config',
                fn ($configQuery) => $configQuery->whereIn('filter_rules->campus_id', $this->agentCampusPublicIds($request)),
            ))
            ->when(filled($data['status'] ?? null), fn ($query) => $query->where('status', $data['status']))
            ->latest('id')
            ->limit((int) ($data['limit'] ?? 100))
            ->get();

        return ApiResponse::success([
            'items' => $logs->map(fn (RobotMomentLog $log): array => [
                'id' => $log->public_id,
                'config_id' => $log->config?->public_id,
                'config_name' => $log->config?->name,
                'content_type' => $log->content_type,
                'content_id' => $log->content_id,
                'device_id' => $log->device_id,
                'wxid' => $log->wxid,
                'status' => $log->status,
                'sns_id' => $log->sns_id,
                'error_message' => $log->error_message,
                'manual' => $log->manual,
                'forwarded_at' => $log->forwarded_at?->toIso8601String(),
            ])->values(),
        ]);
    }

    /** @return array<string, mixed> */
    private function validateConfig(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:191'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'enabled' => ['required', 'boolean'],
            'agent_share_default' => ['sometimes', 'boolean'],
            'filter_rules' => ['required', 'array'],
            'filter_rules.platforms' => ['sometimes', 'array', 'max:50'],
            'filter_rules.platforms.*' => ['string', 'max:100', 'distinct'],
            'filter_rules.campus_id' => ['sometimes', 'nullable', 'string', 'max:26'],
            'filter_rules.content_type' => ['sometimes', 'nullable', 'string', Rule::in(RobotForwardConfigService::CONTENT_TYPES)],
            'filter_rules.campus_name' => ['sometimes', 'nullable', 'string', 'max:191'],
            'filter_rules.categories' => ['sometimes', 'array', 'max:50'],
            'filter_rules.categories.*.code' => ['required', 'string', 'max:100', 'distinct', Rule::in(array_merge(array_keys(CommunityPost::CATEGORIES), array_keys(RobotForwardContentService::TASK_CATEGORIES)))],
            'filter_rules.categories.*.name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'filter_rules.post_statuses' => ['sometimes', 'array', 'min:1', 'max:5'],
            'filter_rules.post_statuses.*' => ['required', 'string', Rule::in(RobotForwardConfigService::POST_STATUSES)],
            'filter_rules.task_statuses' => ['sometimes', 'array', 'max:10'],
            'filter_rules.task_statuses.*' => ['required', 'string', Rule::in(RobotForwardConfigService::TASK_STATUSES)],
            'filter_rules.aggregate_interval' => ['required', 'integer', 'min:1', 'max:1440'],
            'filter_rules.min_messages' => ['required', 'integer', 'min:1', 'max:1000'],
            'filter_rules.max_messages' => ['required', 'integer', 'min:1', 'max:1000'],
            'filter_rules.quiet_start' => ['sometimes', 'nullable', 'date_format:H:i'],
            'filter_rules.quiet_end' => ['sometimes', 'nullable', 'date_format:H:i'],
            'filter_rules.active_weekdays' => ['required', 'array', 'min:1', 'max:7'],
            'filter_rules.active_weekdays.*' => ['integer', 'between:1,7', 'distinct'],
            'template_config' => ['required', 'array'],
            'template_config.template' => ['required', 'string', 'min:1', 'max:5000'],
            'template_config.footer' => ['sometimes', 'nullable', 'string', 'max:500'],
            'template_config.keywords' => ['sometimes', 'array', 'max:100'],
            'template_config.keywords.*' => ['string', 'max:100', 'distinct'],
            'template_config.content_max_length' => ['required', 'integer', 'min:0', 'max:5000'],
            'template_config.link_format' => ['sometimes', 'nullable', Rule::in(RobotForwardConfigService::LINK_FORMATS)],
            'template_config.image_limit' => ['sometimes', 'integer', 'min:0', 'max:9'],
            'template_config.image_source' => ['sometimes', 'nullable', Rule::in(['all', 'first'])],
            'template_config.images' => ['sometimes', 'array', 'max:9'],
            'template_config.images.*' => ['string', 'max:2048', 'distinct'],
            'moment_targets' => ['required', 'array', 'min:1', 'max:20'],
            'moment_targets.*.target_id' => ['sometimes', 'nullable', 'string', 'max:64'],
            'moment_targets.*.device_id' => ['required', 'string', 'max:191'],
            'moment_targets.*.device_name' => ['sometimes', 'nullable', 'string', 'max:191'],
            'moment_targets.*.wxid' => ['required', 'string', 'max:191', 'distinct'],
            'moment_targets.*.account_name' => ['sometimes', 'nullable', 'string', 'max:191'],
        ]);
        if ((int) $data['filter_rules']['min_messages'] > (int) $data['filter_rules']['max_messages']) {
            throw ValidationException::withMessages(['filter_rules' => '最少消息数不能大于最多消息数。']);
        }
        $campusId = $data['filter_rules']['campus_id'] ?? null;
        $campus = $campusId ? Campus::query()->where('public_id', $campusId)->where('status', 'active')->first() : null;
        if ($campusId && $campus === null) {
            throw ValidationException::withMessages(['filter_rules.campus_id' => '所选学校不存在或已停用，请重新选择。']);
        }
        if ($this->isCampusAgent($request) && ($campus === null || ! $this->agentCampusIds($request)->contains($campus->id))) {
            throw ValidationException::withMessages(['filter_rules.campus_id' => '学校代理只能配置自己负责学校的转发任务。']);
        }
        if ($campus === null && count($data['filter_rules']['categories'] ?? []) > 0) {
            throw ValidationException::withMessages(['filter_rules.categories' => '请先选择学校，再选择该学校论坛的分类。']);
        }
        $data['filter_rules']['campus_name'] = $campus?->name;
        $contentType = ($data['filter_rules']['content_type'] ?? 'community_post') === 'task' ? 'task' : 'community_post';
        $allowedCategoryCodes = $contentType === 'task'
            ? array_keys(RobotForwardContentService::TASK_CATEGORIES)
            : array_keys(CommunityPost::CATEGORIES);
        foreach (($data['filter_rules']['categories'] ?? []) as $idx => $category) {
            if (! in_array((string) ($category['code'] ?? ''), $allowedCategoryCodes, true)) {
                throw ValidationException::withMessages(["filter_rules.categories.$idx.code" => '所选分类与内容类型不匹配，请重新选择。']);
            }
        }
        $data['filter_rules']['content_type'] = $contentType;

        $configuredImages = array_values(array_filter(array_map(
            fn ($url) => trim((string) $url),
            (array) ($data['template_config']['images'] ?? []),
        )));
        foreach ($configuredImages as $index => $url) {
            if (! preg_match('#^https?://#i', $url)) {
                throw ValidationException::withMessages(["template_config.images.$index" => '朋友圈图片必须是 http(s) 开头的公网 URL。']);
            }
        }
        $this->assertPublicImageUrls($configuredImages);
        $data['template_config']['images'] = $configuredImages;

        return $data;
    }

    /** @return array<int, string> 代理覆盖学校的 public_id 列表 */
    private function agentCampusPublicIds(Request $request): array
    {
        return Campus::query()
            ->whereIn('id', $this->agentCampusIds($request))
            ->pluck('public_id')
            ->all();
    }

    /** 朋友圈配置越权防护：代理只能操作自己学校范围内的配置，全站配置一律拒绝。 */
    private function guardMomentAccess(Request $request, RobotMomentConfig $config): void
    {
        if (! $this->isCampusAgent($request)) {
            return;
        }
        $campusId = (string) ($config->filter_rules['campus_id'] ?? '');
        abort_if(
            $campusId === '' || ! in_array($campusId, $this->agentCampusPublicIds($request), true),
            403,
            '无权操作其他学校的转发配置。'
        );
    }

    /**
     * 代理禁止把配置设为代理默认发圈账号，只有平台角色可以设置。
     *
     * @param  array<string, mixed>  $data
     */
    private function guardAgentShareDefault(Request $request, array &$data, bool $explicit = true): void
    {
        if (! $this->isCampusAgent($request)) {
            return;
        }
        if ($explicit && (bool) ($data['agent_share_default'] ?? false)) {
            throw ValidationException::withMessages(['agent_share_default' => '学校代理不能将配置设为代理默认发圈账号。']);
        }
        $data['agent_share_default'] = false;
    }

    /**
     * 代理预览只能使用自己范围内的校区与已发布内容，禁止预览待审/驳回/隐藏内容。
     *
     * @param  array<string, mixed>  $filter
     * @return array<string, mixed>
     */
    private function agentPreviewFilter(Request $request, array $filter): array
    {
        $campusIds = $this->agentCampusIds($request);
        $campusPublicId = trim((string) ($filter['campus_id'] ?? ''));
        if ($campusPublicId === '') {
            if ($campusIds->count() === 1) {
                $campusPublicId = (string) Campus::query()->whereKey($campusIds->first())->value('public_id');
            }
            if ($campusPublicId === '') {
                throw ValidationException::withMessages([
                    'filter_rules.campus_id' => '请选择自己负责的学校后再预览；负责多所学校时必须显式指定校区。',
                ]);
            }
            $filter['campus_id'] = $campusPublicId;
        } else {
            $campus = Campus::query()->where('public_id', $campusPublicId)->first();
            if ($campus === null || ! $campusIds->contains((int) $campus->id)) {
                throw ValidationException::withMessages(['filter_rules.campus_id' => '只能预览自己负责学校的内容。']);
            }
        }

        $contentType = ($filter['content_type'] ?? 'community_post') === 'task' ? 'task' : 'community_post';
        $statusKey = $contentType === 'task' ? 'task_statuses' : 'post_statuses';
        $statuses = array_values(array_unique(array_map(
            fn ($status): string => (string) $status,
            (array) ($filter[$statusKey] ?? ['published']),
        )));
        if ($statuses !== ['published']) {
            throw ValidationException::withMessages(['filter_rules.'.$statusKey => '学校代理只能预览已发布内容。']);
        }
        $filter[$statusKey] = ['published'];

        return $filter;
    }

    /** 代理只能查看/操作自己学校配置里已绑定的发圈账号。 */
    private function guardMomentTarget(Request $request, string $deviceId, string $wxid): void
    {
        if (! $this->isCampusAgent($request)) {
            return;
        }
        $configs = RobotMomentConfig::query()
            ->whereIn('filter_rules->campus_id', $this->agentCampusPublicIds($request))
            ->get(['moment_targets']);
        foreach ($configs as $config) {
            foreach ((array) ($config->moment_targets ?? []) as $target) {
                if ((string) ($target['device_id'] ?? '') === $deviceId && (string) ($target['wxid'] ?? '') === $wxid) {
                    return;
                }
            }
        }
        abort(403, '无权操作其他学校的发圈账号。');
    }

    private function xpFailure(XpRobotException $exception): JsonResponse
    {
        return ApiResponse::error(
            $exception->indeterminate() ? 'XP_ROBOT_UNAVAILABLE' : 'XP_ROBOT_REQUEST_FAILED',
            $exception->getMessage(),
            $exception->indeterminate() ? 503 : 422,
        );
    }

    /** @param array<int, string> $images */
    private function assertPublicImageUrls(array $images): void
    {
        foreach ($images as $index => $url) {
            $host = strtolower((string) parse_url($url, PHP_URL_HOST));
            if ($host === '') {
                continue;
            }
            $isLoopback = in_array($host, ['localhost', '127.0.0.1', '::1'], true);
            $isPrivateIp = filter_var($host, FILTER_VALIDATE_IP) !== false
                && filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
            if ($isLoopback || $isPrivateIp) {
                throw ValidationException::withMessages([
                    "images.$index" => '图片地址必须是 XP 能访问的公网地址，不能使用 localhost 或内网 IP。',
                ]);
            }
        }
    }
}
