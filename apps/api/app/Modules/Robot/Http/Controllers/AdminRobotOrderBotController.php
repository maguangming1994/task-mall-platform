<?php

namespace App\Modules\Robot\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Campus\Models\Campus;
use App\Modules\Robot\Http\Controllers\Concerns\RestrictsRobotCampusAccess;
use App\Modules\Robot\Models\RobotMessageRequest;
use App\Modules\Robot\Models\RobotOrderBot;
use App\Modules\Robot\Services\RobotMessageService;
use App\Modules\Robot\Services\RobotOrderBotService;
use App\Modules\Store\Models\Store;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class AdminRobotOrderBotController extends Controller
{
    use RestrictsRobotCampusAccess;

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'nullable', 'string', 'max:191'],
            'enabled' => ['sometimes', 'boolean'],
            'source_type' => ['sometimes', 'nullable', Rule::in([RobotOrderBot::SOURCE_INTERNAL, RobotOrderBot::SOURCE_EXTERNAL])],
        ]);

        $bots = RobotOrderBot::query()
            ->when(filled($data['name'] ?? null), fn ($query) => $query->where('name', 'like', '%'.trim((string) $data['name']).'%'))
            ->when(array_key_exists('enabled', $data), fn ($query) => $query->where('enabled', (bool) $data['enabled']))
            ->when(filled($data['source_type'] ?? null), fn ($query) => $query->where('source_type', $data['source_type']))
            ->when($this->isCampusAgent($request), fn ($query) => $query->whereIn('campus_id', $this->agentCampusIds($request)))
            ->latest('id')
            ->limit(100)
            ->get();

        $campuses = Campus::query()
            ->whereIn('id', $bots->pluck('campus_id')->filter()->unique())
            ->get(['id', 'public_id', 'name'])
            ->keyBy('id');

        return ApiResponse::success([
            'items' => $bots->map(fn (RobotOrderBot $bot): array => $this->present($bot, $campuses))->values(),
        ]);
    }

    public function show(Request $request, RobotOrderBot $orderBot): JsonResponse
    {
        $this->guardAccess($request, $orderBot);

        return ApiResponse::success($this->present($orderBot));
    }

    /** 机器人推送记录（按时间倒序，最多 50 条）。 */
    public function messages(Request $request, RobotOrderBot $orderBot, RobotMessageService $messages): JsonResponse
    {
        $this->guardAccess($request, $orderBot);

        $items = RobotMessageRequest::query()
            ->where('order_bot_id', $orderBot->id)
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(fn (RobotMessageRequest $record): array => $messages->present($record))
            ->values();

        return ApiResponse::success(['items' => $items]);
    }

    public function store(Request $request, RobotOrderBotService $service, AuditLogger $audit): JsonResponse
    {
        /** @var AdminUser $admin */
        $admin = $request->user();
        $data = $this->validatePayload($request);
        $this->guardCampus($request, $data['campus_id'] ?? null);

        $bot = RobotOrderBot::query()->create([
            ...$this->attributes($data, null),
            'created_by_admin_id' => $admin->id,
            'updated_by_admin_id' => $admin->id,
        ]);

        // 外部机器人默认「从最新订单开始」，避免历史订单刷屏；从最早开始时保持游标 0
        if ($bot->source_type === RobotOrderBot::SOURCE_EXTERNAL && ($data['start_from'] ?? 'latest') === 'latest') {
            try {
                $service->initializeCursor($bot);
            } catch (Throwable $e) {
                $bot->forceFill(['last_error' => mb_substr('初始游标定位失败：'.$e->getMessage(), 0, 500)])->save();
            }
        }

        $presented = $this->present($bot->fresh());
        $audit->record($admin, 'robot.order_bot.create', 'robot_order_bot', $bot->public_id, null, $presented, '管理员新增订单机器人。');

        return ApiResponse::success($presented, 201, '订单机器人已创建。');
    }

    /** 复制机器人：保留外部库连接密码、查询、门店范围、模板与推送群，副本默认停用。 */
    public function duplicate(Request $request, RobotOrderBot $orderBot, AuditLogger $audit): JsonResponse
    {
        $this->guardAccess($request, $orderBot);
        $data = $request->validate([
            'name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'enabled' => ['sometimes', 'boolean'],
        ]);
        /** @var AdminUser $admin */
        $admin = $request->user();

        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            $name = $this->copyName($orderBot->name);
        }

        $targets = collect($orderBot->robot_targets ?? [])
            ->map(function (array $target): array {
                $target['target_id'] = (string) Str::uuid();

                return $target;
            })
            ->values()
            ->all();

        $copy = RobotOrderBot::query()->create([
            'name' => $name,
            'description' => $orderBot->description,
            'enabled' => (bool) ($data['enabled'] ?? false),
            'campus_id' => $orderBot->campus_id,
            'source_type' => $orderBot->source_type,
            'robot_targets' => $targets,
            'template_config' => $orderBot->template_config ?? [],
            'external_connection' => $orderBot->external_connection,
            'external_query' => $orderBot->external_query,
            'external_table' => $orderBot->external_table,
            'external_scope' => $orderBot->external_scope,
            'internal_scope' => $orderBot->internal_scope,
            // 副本一律从增量模式启动，并沿用源游标，避免重推历史订单。
            'sync_mode' => RobotOrderBot::SYNC_INCREMENTAL,
            'sync_interval_seconds' => $orderBot->sync_interval_seconds,
            // 沿用源机器人游标，避免副本首次启动时把历史订单全部推送一遍。
            'last_order_id' => (int) $orderBot->last_order_id,
            'dispatched_total' => 0,
            'last_synced_at' => null,
            'last_error' => null,
            'created_by_admin_id' => $admin->id,
            'updated_by_admin_id' => $admin->id,
        ]);

        $presented = $this->present($copy->fresh());
        $audit->record(
            $admin,
            'robot.order_bot.duplicate',
            'robot_order_bot',
            $copy->public_id,
            $this->present($orderBot),
            $presented,
            '管理员复制订单机器人，源机器人：'.$orderBot->public_id.'。',
        );

        return ApiResponse::success($presented, 201, '订单机器人已复制，副本默认停用，请确认推送群后再启用。');
    }

    private function copyName(string $sourceName): string
    {
        $suffix = ' · 副本';
        $base = mb_substr($sourceName, 0, max(1, 100 - mb_strlen($suffix)));
        $name = $base.$suffix;
        $index = 2;
        while (RobotOrderBot::query()->where('name', $name)->exists() && $index <= 99) {
            $tail = $suffix.' '.$index;
            $name = mb_substr($sourceName, 0, max(1, 100 - mb_strlen($tail))).$tail;
            $index++;
        }

        return $name;
    }

    public function update(Request $request, RobotOrderBot $orderBot, AuditLogger $audit): JsonResponse
    {
        $this->guardAccess($request, $orderBot);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $data = $this->validatePayload($request);
        $this->guardCampus($request, $data['campus_id'] ?? null);

        $before = $this->present($orderBot);
        $orderBot->fill($this->attributes($data, $orderBot));
        $orderBot->updated_by_admin_id = $admin->id;
        $orderBot->save();
        $presented = $this->present($orderBot->fresh());
        $audit->record($admin, 'robot.order_bot.update', 'robot_order_bot', $orderBot->public_id, $before, $presented, '管理员编辑订单机器人。');

        return ApiResponse::success($presented, 200, '订单机器人已保存。');
    }

    public function destroy(Request $request, RobotOrderBot $orderBot, AuditLogger $audit): JsonResponse
    {
        $this->guardAccess($request, $orderBot);
        $before = $this->present($orderBot);
        $orderBot->delete();
        $audit->record($request->user(), 'robot.order_bot.delete', 'robot_order_bot', $orderBot->public_id, $before, null, '管理员删除订单机器人。');

        return ApiResponse::success(['id' => $orderBot->public_id], 200, '订单机器人已删除。');
    }

    public function status(Request $request, RobotOrderBot $orderBot, AuditLogger $audit): JsonResponse
    {
        $this->guardAccess($request, $orderBot);
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $before = $this->present($orderBot);
        $orderBot->forceFill(['enabled' => (bool) $data['enabled'], 'updated_by_admin_id' => $admin->id])->save();
        $presented = $this->present($orderBot->fresh());
        $audit->record($admin, 'robot.order_bot.status', 'robot_order_bot', $orderBot->public_id, $before, $presented, '管理员调整订单机器人启停状态。');

        return ApiResponse::success($presented, 200, $orderBot->enabled ? '订单机器人已启用。' : '订单机器人已停用。');
    }

    public function test(
        Request $request,
        RobotOrderBot $orderBot,
        RobotOrderBotService $service,
        AuditLogger $audit,
    ): JsonResponse {
        $this->guardAccess($request, $orderBot);
        $data = $request->validate([
            'target_id' => ['sometimes', 'nullable', 'string', 'max:64'],
            'group_id' => ['required', 'string', 'max:191'],
        ]);

        $presented = $service->test($orderBot, (string) ($data['target_id'] ?? ''), $data['group_id']);
        $audit->record($request->user(), 'robot.order_bot.test', 'robot_order_bot', $orderBot->public_id, null, $presented, '管理员测试订单机器人。');

        return ApiResponse::success($presented, 201, '测试消息已提交，请根据消息状态确认最终投递结果。');
    }

    public function testConnection(Request $request, RobotOrderBotService $service): JsonResponse
    {
        $data = $request->validate([
            'bot_id' => ['sometimes', 'nullable', 'string', 'max:26'],
            'external' => ['required', 'array'],
            'external.driver' => ['sometimes', Rule::in(['mysql', 'pgsql'])],
            'external.host' => ['required', 'string', 'max:191'],
            'external.port' => ['sometimes', 'nullable', 'integer', 'between:1,65535'],
            'external.database' => ['required', 'string', 'max:191'],
            'external.username' => ['required', 'string', 'max:191'],
            'external.password' => ['sometimes', 'nullable', 'string', 'max:191'],
        ]);

        $connection = $this->resolveExternalConnection($request, $data['external'], $data['bot_id'] ?? null);

        $result = $service->testConnection($connection);

        return ApiResponse::success($result, 200, $result['ok'] ? '连接成功。' : '连接失败。');
    }

    /** 店铺范围级联选项：平台 → 代理区域 → 门店。 */
    public function scopeOptions(Request $request, RobotOrderBotService $service): JsonResponse
    {
        $data = $request->validate([
            'bot_id' => ['sometimes', 'nullable', 'string', 'max:26'],
            'external' => ['required', 'array'],
            'external.driver' => ['sometimes', Rule::in(['mysql', 'pgsql'])],
            'external.host' => ['required', 'string', 'max:191'],
            'external.port' => ['sometimes', 'nullable', 'integer', 'between:1,65535'],
            'external.database' => ['required', 'string', 'max:191'],
            'external.username' => ['required', 'string', 'max:191'],
            'external.password' => ['sometimes', 'nullable', 'string', 'max:191'],
            'level' => ['required', Rule::in(['platform', 'agent', 'store'])],
            'uniacid' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'agent_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ]);

        $connection = $this->resolveExternalConnection($request, $data['external'], $data['bot_id'] ?? null);

        $items = $service->externalScopeOptions(
            $connection,
            (string) $data['level'],
            filled($data['uniacid'] ?? null) ? (int) $data['uniacid'] : null,
            filled($data['agent_id'] ?? null) ? (int) $data['agent_id'] : null,
        );

        return ApiResponse::success(['items' => $items]);
    }

    /**
     * 统一解析外部库连接：只有驱动/主机/端口/库名/用户名与已保存连接完全一致时才复用密码，
     * 避免把已保存密码发往任意 host 造成凭据外泄。
     *
     * @param  array<string, mixed>  $connection
     * @return array<string, mixed>
     */
    private function resolveExternalConnection(Request $request, array $connection, ?string $botPublicId): array
    {
        $driver = (string) ($connection['driver'] ?? 'mysql');
        $port = (int) ($connection['port'] ?? ($driver === 'pgsql' ? 5432 : 3306));
        $connection['driver'] = $driver;
        $connection['port'] = $port;
        $connection['host'] = trim((string) ($connection['host'] ?? ''));
        $connection['database'] = trim((string) ($connection['database'] ?? ''));
        $connection['username'] = trim((string) ($connection['username'] ?? ''));

        if (filled($connection['password'] ?? null)) {
            return $connection;
        }

        $bot = null;
        if (filled($botPublicId)) {
            $bot = RobotOrderBot::query()->where('public_id', $botPublicId)->first();
            if ($bot !== null) {
                $this->guardAccess($request, $bot);
            }
        }

        if ($bot !== null) {
            $saved = $bot->external_connection ?? [];
            $savedDriver = (string) ($saved['driver'] ?? 'mysql');
            $savedPort = (int) ($saved['port'] ?? ($savedDriver === 'pgsql' ? 5432 : 3306));
            $same = $driver === $savedDriver
                && $connection['host'] === trim((string) ($saved['host'] ?? ''))
                && $port === $savedPort
                && $connection['database'] === trim((string) ($saved['database'] ?? ''))
                && $connection['username'] === trim((string) ($saved['username'] ?? ''));
            if ($same) {
                $connection['password'] = (string) (($saved['password'] ?? '') ?: '');

                return $connection;
            }
        }

        throw ValidationException::withMessages(['external.password' => '连接信息已变更，请重新输入外部数据库密码。']);
    }

    /** @return array<string, mixed> */
    private function validatePayload(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:191'],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'enabled' => ['required', 'boolean'],
            'campus_id' => ['sometimes', 'nullable', 'string', 'max:26'],
            'source_type' => ['required', Rule::in([RobotOrderBot::SOURCE_INTERNAL, RobotOrderBot::SOURCE_EXTERNAL])],
            'robot_targets' => ['required', 'array', 'min:1', 'max:20'],
            'robot_targets.*.target_id' => ['sometimes', 'nullable', 'string', 'max:64'],
            'robot_targets.*.device_id' => ['required', 'string', 'max:191'],
            'robot_targets.*.device_name' => ['sometimes', 'nullable', 'string', 'max:191'],
            'robot_targets.*.wxid' => ['required', 'string', 'max:191'],
            'robot_targets.*.account_name' => ['sometimes', 'nullable', 'string', 'max:191'],
            'robot_targets.*.groups' => ['required', 'array', 'min:1', 'max:100'],
            'robot_targets.*.groups.*.group_id' => ['required', 'string', 'max:191'],
            'robot_targets.*.groups.*.group_name' => ['sometimes', 'nullable', 'string', 'max:191'],
            'template_config' => ['required', 'array'],
            'template_config.template' => ['required', 'string', 'min:1', 'max:2000'],
            'template_config.footer' => ['sometimes', 'nullable', 'string', 'max:300'],
            'template_config.amount_unit' => ['sometimes', Rule::in(['yuan', 'cents'])],
            'external' => ['sometimes', 'nullable', 'array'],
            'external.driver' => ['sometimes', Rule::in(['mysql', 'pgsql'])],
            'external.host' => ['sometimes', 'nullable', 'string', 'max:191'],
            'external.port' => ['sometimes', 'nullable', 'integer', 'between:1,65535'],
            'external.database' => ['sometimes', 'nullable', 'string', 'max:191'],
            'external.username' => ['sometimes', 'nullable', 'string', 'max:191'],
            'external.password' => ['sometimes', 'nullable', 'string', 'max:191'],
            'external_query' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'external_table' => ['sometimes', 'nullable', 'string', 'max:191'],
            'external_scope' => ['sometimes', 'nullable', 'array'],
            'external_scope.uniacid' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'external_scope.agent_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'external_scope.store_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'external_scope.store_ids' => ['sometimes', 'nullable', 'array'],
            'external_scope.store_ids.*' => ['integer', 'min:1'],
            'internal_scope' => ['sometimes', 'nullable', 'array'],
            'internal_scope.store_ids' => ['sometimes', 'nullable', 'array'],
            'internal_scope.store_ids.*' => ['string', 'max:26'],
            'sync_mode' => ['sometimes', Rule::in([RobotOrderBot::SYNC_INCREMENTAL, RobotOrderBot::SYNC_FULL])],
            'sync_interval_seconds' => ['sometimes', 'integer', 'min:10', 'max:3600'],
            'start_from' => ['sometimes', Rule::in(['latest', 'earliest'])],
        ]);

        if ($data['source_type'] === RobotOrderBot::SOURCE_EXTERNAL) {
            $external = $data['external'] ?? [];
            if (blank($external['host'] ?? null) || blank($external['database'] ?? null) || blank($external['username'] ?? null)) {
                throw ValidationException::withMessages(['external' => '外部数据库的主机、库名和用户名必须填写。']);
            }
            $query = trim((string) ($data['external_query'] ?? ''));
            if ($query === '') {
                throw ValidationException::withMessages(['external_query' => '外部订单查询语句必须填写。']);
            }
            if (strpos($query, ':last_id') === false) {
                throw ValidationException::withMessages(['external_query' => '查询语句必须包含 :last_id 占位符，用于增量拉取新订单。']);
            }
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function attributes(array $data, ?RobotOrderBot $existing): array
    {
        $campusId = null;
        if (filled($data['campus_id'] ?? null)) {
            $campusId = Campus::query()->where('public_id', $data['campus_id'])->where('status', 'active')->value('id');
            if ($campusId === null) {
                throw ValidationException::withMessages(['campus_id' => '所选学校不存在或已停用，请重新选择。']);
            }
        }

        $attributes = [
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'enabled' => (bool) $data['enabled'],
            'campus_id' => $campusId,
            'source_type' => $data['source_type'],
            'robot_targets' => collect($data['robot_targets'])->map(function (array $target): array {
                if (blank($target['target_id'] ?? null)) {
                    $target['target_id'] = (string) Str::uuid();
                }

                return $target;
            })->values()->all(),
            'template_config' => $data['template_config'],
            'sync_mode' => $data['sync_mode'] ?? RobotOrderBot::SYNC_INCREMENTAL,
            'sync_interval_seconds' => (int) ($data['sync_interval_seconds'] ?? 60),
        ];

        if ($data['source_type'] === RobotOrderBot::SOURCE_EXTERNAL) {
            $external = $data['external'] ?? [];
            $password = (string) ($external['password'] ?? '');
            if ($password === '' && $existing !== null) {
                $password = (string) (($existing->external_connection['password'] ?? '') ?: '');
            }
            $attributes['external_connection'] = [
                'driver' => $external['driver'] ?? 'mysql',
                'host' => (string) ($external['host'] ?? ''),
                'port' => (int) ($external['port'] ?? 3306),
                'database' => (string) ($external['database'] ?? ''),
                'username' => (string) ($external['username'] ?? ''),
                'password' => $password,
            ];
            $attributes['external_query'] = trim((string) ($data['external_query'] ?? ''));
            $attributes['external_table'] = $data['external_table'] ?? null;
            $scope = $data['external_scope'] ?? null;
            $storeIds = is_array($scope) ? array_values(array_unique(array_filter(array_map(
                fn ($value): int => (int) $value,
                (array) ($scope['store_ids'] ?? []),
            ), fn (int $value): bool => $value > 0))) : [];
            if ($storeIds === [] && is_array($scope) && (int) ($scope['store_id'] ?? 0) > 0) {
                $storeIds = [(int) $scope['store_id']];
            }
            $attributes['external_scope'] = $storeIds !== [] ? [
                'uniacid' => (int) ($scope['uniacid'] ?? 0) ?: null,
                'agent_id' => (int) ($scope['agent_id'] ?? 0) ?: null,
                'store_ids' => $storeIds,
            ] : null;
        } else {
            $attributes['external_connection'] = null;
            $attributes['external_query'] = null;
            $attributes['external_table'] = null;
            $attributes['external_scope'] = null;
            $attributes['internal_scope'] = $this->internalScope($data, $campusId);
        }

        return $attributes;
    }

    /**
     * 本系统门店范围：接收门店 public_id 列表，落库为本系统门店主键；未选门店表示接收所选学校全部订单。
     *
     * @return array{store_ids: array<int, int>}|null
     */
    private function internalScope(array $data, ?int $campusId): ?array
    {
        $scope = $data['internal_scope'] ?? null;
        $publicIds = is_array($scope) ? array_values(array_unique(array_filter(
            array_map(fn ($value): string => trim((string) $value), (array) ($scope['store_ids'] ?? [])),
            fn (string $value): bool => $value !== '',
        ))) : [];
        if ($publicIds === []) {
            return null;
        }

        $query = Store::query()->whereIn('public_id', $publicIds);
        if ($campusId !== null) {
            $query->where('campus_id', $campusId);
        }
        $storeIds = $query->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();
        if (count($storeIds) !== count($publicIds)) {
            throw ValidationException::withMessages([
                'internal_scope.store_ids' => '部分门店不存在、已关闭或不属于所选学校，请重新选择。',
            ]);
        }

        return ['store_ids' => $storeIds];
    }

    /** @return array<string, mixed> */
    private function present(RobotOrderBot $bot, $campuses = null): array
    {
        $campus = $campuses !== null
            ? ($bot->campus_id ? $campuses->get($bot->campus_id) : null)
            : ($bot->campus_id ? Campus::query()->find($bot->campus_id, ['id', 'public_id', 'name']) : null);
        $connection = $bot->external_connection ?? [];
        $internalIds = (array) ($bot->internal_scope['store_ids'] ?? []);
        $internalScope = $internalIds !== [] ? ['store_ids' => array_map('intval', $internalIds)] : null;
        $internalStores = $internalIds === [] ? [] : Store::query()
            ->whereIn('id', $internalIds)
            ->get(['public_id', 'name'])
            ->map(fn (Store $store): array => ['id' => $store->public_id, 'name' => $store->name])
            ->values()
            ->all();

        return [
            'id' => $bot->public_id,
            'name' => $bot->name,
            'description' => $bot->description,
            'enabled' => (bool) $bot->enabled,
            'campus_id' => $campus?->public_id,
            'campus_name' => $campus?->name,
            'source_type' => $bot->source_type,
            'robot_targets' => $bot->robot_targets ?? [],
            'template_config' => $bot->template_config ?? [],
            'external' => [
                'driver' => $connection['driver'] ?? 'mysql',
                'host' => $connection['host'] ?? '',
                'port' => (int) ($connection['port'] ?? 3306),
                'database' => $connection['database'] ?? '',
                'username' => $connection['username'] ?? '',
                'password_configured' => filled($connection['password'] ?? null),
                'query' => $bot->external_query,
                'table' => $bot->external_table,
                'scope' => $bot->external_scope,
            ],
            'internal_scope' => $internalScope,
            'internal_stores' => $internalStores,
            'last_order_id' => (int) $bot->last_order_id,
            'dispatched_total' => (int) $bot->dispatched_total,
            'sync_mode' => $bot->sync_mode,
            'sync_interval_seconds' => (int) $bot->sync_interval_seconds,
            'last_synced_at' => $bot->last_synced_at?->toIso8601String(),
            'last_error' => $bot->last_error,
            'created_at' => $bot->created_at?->toIso8601String(),
            'updated_at' => $bot->updated_at?->toIso8601String(),
        ];
    }

    private function guardAccess(Request $request, RobotOrderBot $bot): void
    {
        if (! $this->isCampusAgent($request)) {
            return;
        }
        abort_unless(
            $bot->campus_id !== null && $this->agentCampusIds($request)->contains((int) $bot->campus_id),
            403,
            '无权操作其他学校的订单机器人。'
        );
    }

    private function guardCampus(Request $request, ?string $campusPublicId): void
    {
        if (! $this->isCampusAgent($request)) {
            return;
        }
        if (blank($campusPublicId)) {
            throw ValidationException::withMessages(['campus_id' => '学校代理必须选择自己负责的学校。']);
        }
        $campusId = Campus::query()->where('public_id', $campusPublicId)->value('id');
        if ($campusId === null || ! $this->agentCampusIds($request)->contains((int) $campusId)) {
            throw ValidationException::withMessages(['campus_id' => '学校代理只能配置自己负责学校的订单机器人。']);
        }
    }
}
