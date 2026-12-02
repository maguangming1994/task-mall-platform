<?php

namespace App\Modules\Robot\Services;

use App\Modules\Robot\Models\RobotReplyLog;
use App\Modules\Robot\Models\RobotReplyRule;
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
        $deviceId = trim((string) ($data['device_id'] ?? ''));
        $talker = trim((string) ($data['talker'] ?? $data['from'] ?? ''));
        $sender = trim((string) ($data['sender'] ?? ''));
        $content = trim((string) ($data['content'] ?? ''));
        if ($accountWxid === '' || $talker === '' || $content === '') {
            return ['status' => 'ignored_incomplete', 'matched' => false];
        }
        if (str_ends_with($talker, '@chatroom')) {
            // 当前只对私聊做自动回复，避免在群里误触发。
            return ['status' => 'ignored_group', 'matched' => false];
        }
        if ($msgId !== '' && RobotReplyLog::query()->where('msg_id', $msgId)->exists()) {
            return ['status' => 'duplicate', 'matched' => false];
        }

        $rule = $this->matchRule($accountWxid, $content);
        if ($rule === null) {
            return ['status' => 'no_rule', 'matched' => false];
        }

        $status = 'success';
        $error = null;
        try {
            $this->client->sendPrivateText($deviceId !== '' ? $deviceId : null, $accountWxid, $talker, $rule->reply_content);
        } catch (Throwable $exception) {
            $status = 'failed';
            $error = mb_substr($exception->getMessage(), 0, 500);
        }

        try {
            RobotReplyLog::query()->create([
                'msg_id' => $msgId !== '' ? $msgId : null,
                'rule_id' => $rule->id,
                'account_wxid' => $accountWxid,
                'talker' => $talker,
                'sender' => $sender !== '' ? $sender : null,
                'incoming' => mb_substr($content, 0, 2000),
                'reply' => $rule->reply_content,
                'status' => $status,
                'error_message' => $error,
                'replied_at' => now(),
            ]);
        } catch (QueryException) {
            // 并发重复回调由 msg_id 唯一索引兜底。
            return ['status' => 'duplicate', 'matched' => true];
        }

        return ['status' => $status, 'matched' => true];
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
