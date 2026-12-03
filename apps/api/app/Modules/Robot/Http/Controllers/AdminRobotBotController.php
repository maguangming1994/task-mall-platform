<?php

namespace App\Modules\Robot\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Robot\Exceptions\XpRobotException;
use App\Modules\Robot\Models\RobotMessageRequest;
use App\Modules\Robot\Models\RobotReplyLog;
use App\Modules\Robot\Models\RobotReplyRule;
use App\Modules\Robot\Services\RobotMessageService;
use App\Modules\Robot\Services\RobotReplyService;
use App\Modules\Robot\Services\XpRobotClient;
use App\Modules\Robot\Services\XpRobotSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminRobotBotController extends Controller
{
    public function friends(Request $request, XpRobotClient $client): JsonResponse
    {
        $data = $request->validate([
            'device_id' => ['required', 'string', 'max:191'],
            'wxid' => ['required', 'string', 'max:191'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:500'],
            'offset' => ['sometimes', 'integer', 'min:0'],
            'keyword' => ['sometimes', 'nullable', 'string', 'max:100'],
        ]);
        try {
            $result = $client->friends(
                $data['device_id'],
                $data['wxid'],
                (int) ($data['limit'] ?? 100),
                (int) ($data['offset'] ?? 0),
                $data['keyword'] ?? null,
            );
        } catch (XpRobotException $exception) {
            return $this->xpFailure($exception);
        }

        return ApiResponse::success([
            'items' => array_values((array) ($result['friends'] ?? [])),
            'count' => (int) ($result['count'] ?? 0),
            'has_more' => (bool) ($result['has_more'] ?? false),
        ]);
    }

    public function friendRequests(Request $request, XpRobotClient $client): JsonResponse
    {
        $data = $request->validate([
            'device_id' => ['required', 'string', 'max:191'],
            'wxid' => ['required', 'string', 'max:191'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'offset' => ['sometimes', 'integer', 'min:0'],
        ]);
        try {
            $result = $client->friendRequests(
                $data['device_id'],
                $data['wxid'],
                (int) ($data['limit'] ?? 20),
                (int) ($data['offset'] ?? 0),
            );
        } catch (XpRobotException $exception) {
            return $this->xpFailure($exception);
        }

        return ApiResponse::success([
            'items' => array_values((array) ($result['requests'] ?? [])),
            'count' => (int) ($result['count'] ?? 0),
        ]);
    }

    public function acceptFriend(Request $request, XpRobotClient $client, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'device_id' => ['required', 'string', 'max:191'],
            'wxid' => ['required', 'string', 'max:191'],
            'encrypt_talker' => ['required', 'string', 'max:191'],
        ]);
        try {
            $result = $client->acceptFriend($data['device_id'], $data['wxid'], $data['encrypt_talker']);
        } catch (XpRobotException $exception) {
            return $this->xpFailure($exception);
        }
        /** @var AdminUser $admin */
        $admin = $request->user();
        $audit->record($admin, 'robot.bot.friend.accept', 'robot_friend', $data['wxid'], null, $result, '管理员同意微信好友申请。');

        return ApiResponse::success($result, 200, '好友申请已提交处理。');
    }

    public function funnels(Request $request, XpRobotClient $client): JsonResponse
    {
        $data = $request->validate([
            'device_id' => ['required', 'string', 'max:191'],
            'wxid' => ['required', 'string', 'max:191'],
        ]);
        try {
            $result = $client->friendFunnels($data['device_id'], $data['wxid']);
        } catch (XpRobotException $exception) {
            return $this->xpFailure($exception);
        }

        return ApiResponse::success(['items' => $this->funnelItems($result)]);
    }

    public function storeFunnel(Request $request, XpRobotClient $client, AuditLogger $audit): JsonResponse
    {
        $data = $this->validateFunnel($request, true);
        try {
            $result = $client->createFriendFunnel($data);
        } catch (XpRobotException $exception) {
            return $this->xpFailure($exception);
        }
        /** @var AdminUser $admin */
        $admin = $request->user();
        $audit->record($admin, 'robot.bot.funnel.create', 'robot_friend_funnel', (string) ($data['wxid'] ?? ''), null, $data, '管理员新增好友自动接待规则。');

        return ApiResponse::success($result, 201, '好友自动接待规则已创建。');
    }

    public function updateFunnel(Request $request, XpRobotClient $client, AuditLogger $audit): JsonResponse
    {
        $data = $this->validateFunnel($request, false);
        if (empty($data['id'])) {
            throw ValidationException::withMessages(['id' => '缺少规则 ID。']);
        }
        try {
            $result = $client->updateFriendFunnel($data);
        } catch (XpRobotException $exception) {
            return $this->xpFailure($exception);
        }
        /** @var AdminUser $admin */
        $admin = $request->user();
        $audit->record($admin, 'robot.bot.funnel.update', 'robot_friend_funnel', (string) $data['id'], null, $data, '管理员编辑好友自动接待规则。');

        return ApiResponse::success($result, 200, '好友自动接待规则已保存。');
    }

    public function destroyFunnel(Request $request, XpRobotClient $client, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'id' => ['required', 'string', 'max:191'],
            'device_id' => ['required', 'string', 'max:191'],
            'wxid' => ['required', 'string', 'max:191'],
        ]);
        try {
            $result = $client->deleteFriendFunnel($data['id'], $data['device_id'], $data['wxid']);
        } catch (XpRobotException $exception) {
            return $this->xpFailure($exception);
        }
        /** @var AdminUser $admin */
        $admin = $request->user();
        $audit->record($admin, 'robot.bot.funnel.delete', 'robot_friend_funnel', $data['id'], null, null, '管理员删除好友自动接待规则。');

        return ApiResponse::success($result, 200, '好友自动接待规则已删除。');
    }

    public function funnelRuns(Request $request, XpRobotClient $client): JsonResponse
    {
        $data = $request->validate([
            'device_id' => ['required', 'string', 'max:191'],
            'wxid' => ['required', 'string', 'max:191'],
            'rule_id' => ['sometimes', 'nullable', 'string', 'max:191'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'offset' => ['sometimes', 'integer', 'min:0'],
        ]);
        try {
            $result = $client->friendFunnelRuns(
                $data['device_id'],
                $data['wxid'],
                $data['rule_id'] ?? null,
                (int) ($data['limit'] ?? 20),
                (int) ($data['offset'] ?? 0),
            );
        } catch (XpRobotException $exception) {
            return $this->xpFailure($exception);
        }

        return ApiResponse::success(['items' => array_values((array) ($result['runs'] ?? $result['items'] ?? []))]);
    }

    /** 群发助手：按选中顺序逐个投递到群或好友。 */
    public function broadcast(Request $request, RobotMessageService $messages, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'device_id' => ['required', 'string', 'max:191'],
            'wxid' => ['required', 'string', 'max:191'],
            'targets' => ['required', 'array', 'min:1', 'max:50'],
            'targets.*.target_type' => ['required', Rule::in(['group', 'friend'])],
            'targets.*.target_id' => ['required', 'string', 'max:191', 'distinct'],
            'targets.*.target_name' => ['sometimes', 'nullable', 'string', 'max:191'],
            'msg_type' => ['required', Rule::in(['text', 'image', 'link'])],
            'message' => ['required_if:msg_type,text,image', 'nullable', 'string', 'max:5000'],
            'link_url' => ['required_if:msg_type,link', 'nullable', 'string', 'max:2000'],
            'title' => ['required_if:msg_type,link', 'nullable', 'string', 'max:200'],
            'desc' => ['sometimes', 'nullable', 'string', 'max:500'],
            'image_url' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'scheduled_at' => ['sometimes', 'nullable', 'date', 'after:now'],
        ]);
        $key = (string) $request->header('Idempotency-Key');
        if (strlen($key) < 12 || strlen($key) > 200) {
            throw ValidationException::withMessages(['idempotency_key' => 'Idempotency-Key 长度必须为 12 至 200 个字符。']);
        }
        $isHttp = static fn (mixed $value): bool => is_string($value) && (bool) preg_match('#^https?://#i', $value);
        if ($data['msg_type'] === 'image' && ! $isHttp($data['message'] ?? null)) {
            throw ValidationException::withMessages(['message' => '图片消息必须是 http(s) 开头的公网 URL。']);
        }
        foreach (['link_url', 'image_url'] as $field) {
            if (filled($data[$field] ?? null) && ! $isHttp($data[$field])) {
                throw ValidationException::withMessages([$field => '必须是 http(s) 开头的 URL。']);
            }
        }

        $payload = $data['msg_type'] === 'link'
            ? array_filter([
                'link_url' => $data['link_url'] ?? null,
                'title' => $data['title'] ?? null,
                'desc' => $data['desc'] ?? null,
                'image_url' => $data['image_url'] ?? null,
            ], static fn (mixed $value): bool => filled($value))
            : null;

        /** @var AdminUser $admin */
        $admin = $request->user();
        $scheduled = filled($data['scheduled_at'] ?? null);
        $items = [];
        foreach (array_values($data['targets']) as $index => $target) {
            $targetKey = $key.'#'.$index;
            $existing = RobotMessageRequest::query()
                ->where('created_by_admin_id', $admin->id)
                ->where('idempotency_key_hash', hash('sha256', $targetKey))
                ->first();
            $item = [
                'channel' => $target['target_type'] === 'friend' ? 'private' : 'group',
                'device_id' => $data['device_id'],
                'wxid' => $data['wxid'],
                'group_id' => $target['target_id'],
                'group_name' => $target['target_name'] ?? null,
                'msg_type' => $data['msg_type'],
                'message' => in_array($data['msg_type'], ['text', 'image'], true) ? $data['message'] : null,
                'payload' => $payload,
                'scheduled_at' => $data['scheduled_at'] ?? null,
            ];
            $record = $scheduled
                ? $messages->schedule($admin, $item, $targetKey)
                : $messages->send($admin, $item, $targetKey);
            if ($existing === null) {
                $items[] = $messages->present($record);
            }
        }

        if ($items === []) {
            $hashes = collect(array_keys($data['targets']))->map(fn (int $index): string => hash('sha256', $key.'#'.$index))->all();
            $presented = RobotMessageRequest::query()->whereIn('idempotency_key_hash', $hashes)->get()
                ->map(fn (RobotMessageRequest $record): array => $messages->present($record))->values()->all();
        } else {
            $presented = $items;
        }
        $audit->record($admin, 'robot.bot.broadcast', 'robot_message', null, null, ['count' => count($presented)], '管理员使用群发助手发送消息。');

        return ApiResponse::success(['items' => $presented], 201, $scheduled ? '群发定时计划已保存。' : '群发消息已提交。');
    }

    public function webhook(Request $request, XpRobotSettingsService $settings): JsonResponse
    {
        // 平台级回调令牌不允许学校/区域代理查看，避免代理伪造入站事件发送私信。
        /** @var AdminUser|null $admin */
        $admin = $request->user();
        if ($admin instanceof AdminUser
            && ! $admin->roles()->where('code', 'super_admin')->exists()
            && $admin->roles()->whereIn('code', ['campus_agent', 'region_agent'])->exists()) {
            abort(403, '学校代理无权查看平台机器人 Webhook。');
        }

        $token = $settings->inboundToken();
        $url = rtrim((string) config('app.url'), '/').'/api/v1/robot/xp/inbound?token='.$token;

        return ApiResponse::success([
            'url' => $url,
            'token' => $token,
            'notice' => '在 XP 控制台订阅 CHAT_MESSAGE 事件，并把该地址填入回调地址；令牌泄露后请重新生成。',
        ]);
    }

    public function regenerateWebhook(Request $request, XpRobotSettingsService $settings, AuditLogger $audit): JsonResponse
    {
        $record = $settings->regenerateInboundToken();
        /** @var AdminUser $admin */
        $admin = $request->user();
        $audit->record($admin, 'robot.bot.webhook.regenerate', 'robot_xp', 'xp', null, null, '管理员重新生成 XP 入站 Webhook 令牌。');

        return ApiResponse::success($record, 200, 'Webhook 令牌已重新生成。');
    }

    public function replyRules(Request $request, RobotReplyService $service): JsonResponse
    {
        $data = $request->validate([
            'keyword' => ['sometimes', 'nullable', 'string', 'max:191'],
            'enabled' => ['sometimes', 'boolean'],
            'account_wxid' => ['sometimes', 'nullable', 'string', 'max:191'],
        ]);
        $rules = RobotReplyRule::query()
            ->when(filled($data['keyword'] ?? null), fn ($query) => $query->where('keyword', 'like', '%'.trim((string) $data['keyword']).'%'))
            ->when(array_key_exists('enabled', $data), fn ($query) => $query->where('enabled', (bool) $data['enabled']))
            ->when(filled($data['account_wxid'] ?? null), fn ($query) => $query->where('account_wxid', $data['account_wxid']))
            ->orderByDesc('priority')
            ->orderBy('id')
            ->limit(200)
            ->get();

        return ApiResponse::success(['items' => $rules->map(fn (RobotReplyRule $rule): array => $service->presentRule($rule))->values()]);
    }

    public function storeReplyRule(Request $request, RobotReplyService $service, AuditLogger $audit): JsonResponse
    {
        $data = $this->validateReplyRule($request);
        $rule = RobotReplyRule::query()->create($data);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $audit->record($admin, 'robot.reply_rule.create', 'robot_reply_rule', $rule->public_id, null, $service->presentRule($rule), '管理员新增关键词自动回复规则。');

        return ApiResponse::success($service->presentRule($rule), 201, '关键词回复规则已创建。');
    }

    public function updateReplyRule(Request $request, RobotReplyRule $replyRule, RobotReplyService $service, AuditLogger $audit): JsonResponse
    {
        $before = $service->presentRule($replyRule);
        $replyRule->fill($this->validateReplyRule($request))->save();
        /** @var AdminUser $admin */
        $admin = $request->user();
        $audit->record($admin, 'robot.reply_rule.update', 'robot_reply_rule', $replyRule->public_id, $before, $service->presentRule($replyRule->fresh()), '管理员编辑关键词自动回复规则。');

        return ApiResponse::success($service->presentRule($replyRule->fresh()), 200, '关键词回复规则已保存。');
    }

    public function destroyReplyRule(Request $request, RobotReplyRule $replyRule, RobotReplyService $service, AuditLogger $audit): JsonResponse
    {
        $before = $service->presentRule($replyRule);
        $replyRule->delete();
        /** @var AdminUser $admin */
        $admin = $request->user();
        $audit->record($admin, 'robot.reply_rule.delete', 'robot_reply_rule', $replyRule->public_id, $before, null, '管理员删除关键词自动回复规则。');

        return ApiResponse::success(['id' => $replyRule->public_id], 200, '关键词回复规则已删除。');
    }

    public function replyRuleStatus(Request $request, RobotReplyRule $replyRule, RobotReplyService $service, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        $before = $service->presentRule($replyRule);
        $replyRule->forceFill(['enabled' => (bool) $data['enabled']])->save();
        /** @var AdminUser $admin */
        $admin = $request->user();
        $audit->record($admin, 'robot.reply_rule.status', 'robot_reply_rule', $replyRule->public_id, $before, $service->presentRule($replyRule->fresh()), '管理员调整关键词回复规则启停状态。');

        return ApiResponse::success($service->presentRule($replyRule->fresh()), 200, $replyRule->enabled ? '规则已启用。' : '规则已停用。');
    }

    public function replyLogs(RobotReplyService $service): JsonResponse
    {
        $logs = RobotReplyLog::query()->with('rule')->latest('id')->limit(100)->get();

        return ApiResponse::success(['items' => $logs->map(fn (RobotReplyLog $log): array => $service->presentLog($log))->values()]);
    }

    /** @return array<string, mixed> */
    private function validateReplyRule(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:191'],
            'enabled' => ['required', 'boolean'],
            'account_wxid' => ['sometimes', 'nullable', 'string', 'max:191'],
            'match_type' => ['required', Rule::in(RobotReplyRule::MATCH_TYPES)],
            'keyword' => ['nullable', 'string', 'max:191'],
            'reply_content' => ['required', 'string', 'min:1', 'max:2000'],
            'priority' => ['sometimes', 'integer', 'min:0', 'max:1000'],
            'is_fallback' => ['sometimes', 'boolean'],
        ]);
        $isFallback = (bool) ($data['is_fallback'] ?? false);
        $keyword = trim((string) ($data['keyword'] ?? ''));
        if (! $isFallback && $keyword === '') {
            throw ValidationException::withMessages(['keyword' => '非兜底规则必须填写关键词。']);
        }

        return [
            'name' => trim((string) $data['name']),
            'enabled' => (bool) $data['enabled'],
            'account_wxid' => filled($data['account_wxid'] ?? null) ? trim((string) $data['account_wxid']) : null,
            'match_type' => $data['match_type'],
            'keyword' => $keyword,
            'reply_content' => trim((string) $data['reply_content']),
            'priority' => (int) ($data['priority'] ?? 0),
            'is_fallback' => $isFallback,
        ];
    }

    /** @param array<string, mixed> $result */
    private function funnelItems(array $result): array
    {
        if (array_is_list($result)) {
            return $result;
        }

        return array_values((array) ($result['rules'] ?? $result['items'] ?? $result['funnels'] ?? []));
    }

    /** @return array<string, mixed> */
    private function validateFunnel(Request $request, bool $creating): array
    {
        $rules = [
            'device_id' => [$creating ? 'required' : 'sometimes', 'string', 'max:191'],
            'wxid' => [$creating ? 'required' : 'sometimes', 'string', 'max:191'],
            'id' => [$creating ? 'sometimes' : 'required', 'nullable', 'string', 'max:191'],
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:191'],
            'enabled' => ['sometimes', 'boolean'],
            'auto_accept' => ['sometimes', 'boolean'],
            'accept_interval_seconds' => ['sometimes', 'integer', 'min:10', 'max:86400'],
            'max_accepts_per_day' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'welcome_enabled' => ['sometimes', 'boolean'],
            'welcome_msg_type' => ['sometimes', Rule::in(['text', 'image', 'link'])],
            'welcome_content' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'follow_up_enabled' => ['sometimes', 'boolean'],
            'follow_up_delay_seconds' => ['sometimes', 'integer', 'min:10', 'max:604800'],
            'follow_up_content' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
        $data = $request->validate($rules);
        $flagKeys = array_intersect(array_keys($data), ['auto_accept', 'welcome_enabled', 'follow_up_enabled']);
        if ($flagKeys !== []
            && ($data['auto_accept'] ?? false) === false
            && ($data['welcome_enabled'] ?? false) === false
            && ($data['follow_up_enabled'] ?? false) === false) {
            throw ValidationException::withMessages(['enabled' => '自动同意、欢迎语和延迟跟进至少启用一项。']);
        }
        if (($data['welcome_enabled'] ?? false) && ! filled($data['welcome_content'] ?? null)) {
            throw ValidationException::withMessages(['welcome_content' => '启用欢迎语时必须填写欢迎内容。']);
        }
        if (($data['follow_up_enabled'] ?? false) && ! filled($data['follow_up_content'] ?? null)) {
            throw ValidationException::withMessages(['follow_up_content' => '启用延迟跟进时必须填写跟进内容。']);
        }

        return $data;
    }

    private function xpFailure(XpRobotException $exception): JsonResponse
    {
        return ApiResponse::error(
            $exception->indeterminate() ? 'XP_ROBOT_UNAVAILABLE' : 'XP_ROBOT_REQUEST_FAILED',
            $exception->getMessage(),
            $exception->indeterminate() ? 503 : 422,
        );
    }
}
