<?php

namespace App\Modules\Robot\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Robot\Models\RobotWechatBotConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminRobotBotConfigController extends Controller
{
    public function index(): JsonResponse
    {
        $items = RobotWechatBotConfig::query()
            ->orderByDesc('is_default')
            ->orderByDesc('updated_at')
            ->get()
            ->map(fn (RobotWechatBotConfig $config): array => $this->present($config))
            ->values()
            ->all();

        return ApiResponse::success(['items' => $items]);
    }

    public function store(Request $request, AuditLogger $audit): JsonResponse
    {
        $data = $this->validatePayload($request);
        /** @var AdminUser|null $admin */
        $admin = $request->user();
        $config = DB::transaction(function () use ($data, $admin): RobotWechatBotConfig {
            if (($data['is_default'] ?? false) === true) {
                RobotWechatBotConfig::query()->where('is_default', true)->update(['is_default' => false]);
            }

            return RobotWechatBotConfig::query()->create([
                'name' => $data['name'],
                'device_id' => $data['device_id'],
                'device_name' => $data['device_name'] ?? null,
                'wxid' => $data['wxid'],
                'account_name' => $data['account_name'] ?? null,
                'account_type' => $data['account_type'] ?? null,
                'settings' => $data['settings'] ?? [],
                'is_default' => (bool) ($data['is_default'] ?? false),
                'created_by_admin_id' => $admin?->id,
                'updated_by_admin_id' => $admin?->id,
            ]);
        });

        $audit->record($admin, 'robot.bot.config.create', 'robot_wechat_bot_config', $config->public_id, null, $this->present($config), '保存微信机器人配置。');

        return ApiResponse::success($this->present($config), 201);
    }

    public function update(Request $request, RobotWechatBotConfig $botConfig, AuditLogger $audit): JsonResponse
    {
        $data = $this->validatePayload($request, $botConfig);
        /** @var AdminUser|null $admin */
        $admin = $request->user();
        $before = $this->present($botConfig);
        DB::transaction(function () use ($data, $botConfig, $admin): void {
            if (($data['is_default'] ?? false) === true) {
                RobotWechatBotConfig::query()
                    ->whereKeyNot($botConfig->id)
                    ->where('is_default', true)
                    ->update(['is_default' => false]);
            }

            $botConfig->fill([
                'name' => $data['name'],
                'device_id' => $data['device_id'],
                'device_name' => $data['device_name'] ?? null,
                'wxid' => $data['wxid'],
                'account_name' => $data['account_name'] ?? null,
                'account_type' => $data['account_type'] ?? null,
                'settings' => $data['settings'] ?? $botConfig->settings ?? [],
                'is_default' => (bool) ($data['is_default'] ?? false),
                'updated_by_admin_id' => $admin?->id,
            ])->save();
        });

        $audit->record($admin, 'robot.bot.config.update', 'robot_wechat_bot_config', $botConfig->public_id, $before, $this->present($botConfig->refresh()), '更新微信机器人配置。');

        return ApiResponse::success($this->present($botConfig->refresh()));
    }

    public function destroy(Request $request, RobotWechatBotConfig $botConfig, AuditLogger $audit): JsonResponse
    {
        $publicId = $botConfig->public_id;
        $before = $this->present($botConfig);
        // 软删后释放名称占用，允许再次创建同名配置。
        $botConfig->forceFill(['name' => $botConfig->name.' ·已删除-'.$publicId])->save();
        $botConfig->delete();
        /** @var AdminUser|null $admin */
        $admin = $request->user();
        $audit->record($admin, 'robot.bot.config.delete', 'robot_wechat_bot_config', $publicId, $before, null, '删除微信机器人配置。');

        return ApiResponse::success(['deleted' => true]);
    }

    /** @return array<string, mixed> */
    private function validatePayload(Request $request, ?RobotWechatBotConfig $config = null): array
    {
        $data = $request->validate([
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('robot_wechat_bot_configs', 'name')
                    ->whereNull('deleted_at')
                    ->ignore($config?->id),
            ],
            'device_id' => ['required', 'string', 'max:191'],
            'device_name' => ['sometimes', 'nullable', 'string', 'max:191'],
            'wxid' => ['required', 'string', 'max:191'],
            'account_name' => ['sometimes', 'nullable', 'string', 'max:191'],
            'account_type' => ['sometimes', 'nullable', 'string', 'max:32'],
            'settings' => ['sometimes', 'array'],
            'settings.private_message' => ['sometimes', 'array'],
            'settings.private_message.msg_type' => ['sometimes', Rule::in(['text', 'image', 'link'])],
            'settings.private_message.message' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'settings.private_message.image' => ['sometimes', 'nullable', 'string', 'max:2048'],
            'settings.private_message.link' => ['sometimes', 'array'],
            'is_default' => ['sometimes', 'boolean'],
        ]);

        // validated() 会剔除未声明校验规则的扩展字段（如 broadcast），这里保留完整 settings。
        if ($request->has('settings')) {
            $data['settings'] = $request->input('settings', []);
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function present(RobotWechatBotConfig $config): array
    {
        return [
            'id' => $config->public_id,
            'name' => $config->name,
            'device_id' => $config->device_id,
            'device_name' => $config->device_name,
            'wxid' => $config->wxid,
            'account_name' => $config->account_name,
            'account_type' => $config->account_type,
            'settings' => $config->settings ?? [],
            'is_default' => $config->is_default,
            'updated_at' => $config->updated_at?->toIso8601String(),
        ];
    }
}
