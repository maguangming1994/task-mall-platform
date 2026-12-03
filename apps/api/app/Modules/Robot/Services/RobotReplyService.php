<?php

namespace App\Modules\Robot\Services;

use App\Modules\Robot\Models\RobotAssistant;
use App\Modules\Robot\Models\RobotForwardConfig;
use App\Modules\Robot\Models\RobotMomentConfig;
use App\Modules\Robot\Models\RobotOrderBot;
use App\Modules\Robot\Models\RobotReplyLog;
use App\Modules\Robot\Models\RobotReplyRule;
use App\Modules\Robot\Models\RobotWechatBotConfig;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use Throwable;

class RobotReplyService
{
    public function __construct(private readonly XpRobotClient $client) {}

    /** @return array<string, mixed> */
    public function presentRule(RobotReplyRule $rule): array
    {
        return [
            'id' => $rule->public_id,
            'name' => $rule->name,
            'enabled' => $rule->enabled,
            'account_wxid' => $rule->account_wxid,
            'match_type' => $rule->match_type,
            'keyword' => $rule->keyword,
            'reply_content' => $rule->reply_content,
            'priority' => $rule->priority,
            'is_fallback' => $rule->is_fallback,
            'created_at' => $rule->created_at?->toIso8601String(),
            'updated_at' => $rule->updated_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public function presentLog(RobotReplyLog $log): array
    {
        return [
            'id' => $log->public_id,
            'msg_id' => $log->msg_id,
            'rule_id' => $log->rule?->public_id,
            'rule_name' => $log->rule?->name,
            'account_wxid' => $log->account_wxid,
            'device_id' => $log->device_id,
            'talker' => $log->talker,
            'sender' => $log->sender,
            'incoming' => $log->incoming,
            'reply' => $log->reply,
            'status' => $log->status,
            'error_message' => $log->error_message,
            'replied_at' => $log->replied_at?->toIso8601String(),
            'created_at' => $log->created_at?->toIso8601String(),
        ];
    }

    /**
     * 处理 XP 入站消息：仅处理个人微信私聊，按关键词或兜底规则自动回复。
     *
     * @param  array<string, mixed>  $payload
     * @return array{status: string, matched: bool}
     */
    public function handleInbound(array $payload): array
    {
        $event = (string) ($payload['event'] ?? $payload['Event'] ?? '');
        if ($event !== '' && strtoupper($event) !== 'CHAT_MESSAGE') {
            return ['status' => 'ignored_event', 'matched' => false];
        }

        $data = $payload['data'] ?? $payload;
        if (! is_array($data)) {
            return ['status' => 'ignored_payload', 'matched' => false];
        }
        $kind = (string) ($data['kind'] ?? '');
        if ($kind !== '' && $kind !== 'inbound_message') {
            return ['status' => 'ignored_kind', 'matched' => false];
        }

        $msgId = trim((string) ($data['msg_id'] ?? ''));
        $accountWxid = trim((string) ($data['wxid'] ?? $data['account_wxid'] ?? $data['account'] ?? ''));
        $deviceId = trim((string) ($data['device_id'] ?? $data['deviceId'] ?? $data['device'] ?? ''));
        $talker = trim((string) ($data['talker'] ?? $data['from'] ?? ''));
        $sender = trim((string) ($data['sender'] ?? ''));
        $content = trim((string) ($data['content'] ?? ''));
        if ($accountWxid === '' || $talker === '' || $content === '') {
            return ['status' => 'ignored_incomplete', 'matched' => false];
        }
        if (! $this->isConfiguredRobotAccount($accountWxid, $deviceId)) {
            // 只处理已配置机器人账号/目标发来的事件，避免伪造 wxid 触发私信。
            return ['status' => 'unauthorized_account', 'matched' => false];
        }
        if (str_ends_with($talker, '@chatroom')) {
            // 当前只对私聊做自动回复，避免在群里误触发。
            return ['status' => 'ignored_group', 'matched' => false];
        }

        $rule = $this->matchRule($accountWxid, $content);
        if ($rule === null) {
            return ['status' => 'no_rule', 'matched' => false];
        }

        // 先原子占用处理权：唯一键冲突说明该消息已被其他回调处理，直接返回避免重复私信。
        $dedupeKey = $this->dedupeKey($accountWxid, $deviceId, $msgId, $talker, $content);
        try {
            $log = RobotReplyLog::query()->create([
                'msg_id' => $msgId !== '' ? $msgId : null,
                'dedupe_key' => $dedupeKey,
                'device_id' => $deviceId !== '' ? $deviceId : null,
                'rule_id' => $rule->id,
                'account_wxid' => $accountWxid,
                'talker' => $talker,
                'sender' => $sender !== '' ? $sender : null,
                'incoming' => mb_substr($content, 0, 2000),
                'reply' => $rule->reply_content,
                'status' => 'processing',
                'error_message' => null,
                'replied_at' => null,
            ]);
        } catch (QueryException $exception) {
            $alreadyHandled = RobotReplyLog::query()->where('dedupe_key', $dedupeKey)->exists()
                || ($msgId !== '' && RobotReplyLog::query()->where('msg_id', $msgId)->exists());
            if ($alreadyHandled) {
                return ['status' => 'duplicate', 'matched' => false];
            }
            throw $exception;
        }

        $status = 'success';
        $error = null;
        try {
            $this->client->sendPrivateText($deviceId !== '' ? $deviceId : null, $accountWxid, $talker, $rule->reply_content);
        } catch (Throwable $exception) {
            $status = 'failed';
            $error = mb_substr($exception->getMessage(), 0, 500);
        }

        $log->forceFill([
            'status' => $status,
            'error_message' => $error,
            'replied_at' => now(),
        ])->save();

        return ['status' => $status, 'matched' => true];
    }

    /** 生成幂等指纹：优先 account_wxid + msg_id，缺失 msg_id 时用账号/设备/会话/内容。 */
    private function dedupeKey(string $accountWxid, string $deviceId, string $msgId, string $talker, string $content): string
    {
        if ($msgId !== '') {
            return hash('sha256', 'msg|'.$accountWxid.'|'.$msgId);
        }

        return hash('sha256', 'fp|'.$accountWxid.'|'.$deviceId.'|'.$talker.'|'.$content);
    }

    /** 判断事件中的账号与设备是否属于已配置的机器人账号或发圈/转发/订单目标。 */
    private function isConfiguredRobotAccount(string $accountWxid, string $deviceId): bool
    {
        if ($accountWxid === '') {
            return false;
        }
        // 部分 XP 事件不带 device_id：此时按账号匹配，避免合法回调被整体拒绝。
        if (RobotWechatBotConfig::query()
            ->where('wxid', $accountWxid)
            ->when($deviceId !== '', fn ($query) => $query->where('device_id', $deviceId))
            ->exists()) {
            return true;
        }

        foreach (RobotAssistant::query()->get() as $assistant) {
            foreach ((array) ($assistant->robot_bindings ?? []) as $binding) {
                if ((string) ($binding['wxid'] ?? '') === $accountWxid && (string) ($binding['device_id'] ?? '') === $deviceId) {
                    return true;
                }
            }
        }

        $sources = [
            [RobotMomentConfig::query()->get(), 'moment_targets'],
            [RobotForwardConfig::query()->get(), 'robot_targets'],
            [RobotOrderBot::query()->get(), 'robot_targets'],
        ];
        foreach ($sources as [$records, $field]) {
            foreach ($records as $record) {
                foreach ((array) ($record->{$field} ?? []) as $target) {
                    if ((string) ($target['wxid'] ?? '') === $accountWxid && (string) ($target['device_id'] ?? '') === $deviceId) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    private function matchRule(string $accountWxid, string $content): ?RobotReplyRule
    {
        $rules = RobotReplyRule::query()
            ->where('enabled', true)
            ->where(function ($query) use ($accountWxid): void {
                $query->whereNull('account_wxid')->orWhere('account_wxid', $accountWxid);
            })
            ->orderByDesc('priority')
            ->orderBy('id')
            ->get();

        $content = mb_strtolower($content);
        foreach ($rules as $rule) {
            if ($rule->is_fallback) {
                continue;
            }
            $keyword = mb_strtolower(trim((string) $rule->keyword));
            if ($keyword === '') {
                continue;
            }
            $hit = $rule->match_type === 'exact'
                ? $content === $keyword
                : Str::contains($content, $keyword);
            if ($hit) {
                return $rule;
            }
        }

        return $rules->firstWhere('is_fallback', true);
    }
}
