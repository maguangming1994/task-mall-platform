<?php

namespace App\Modules\CampusAgent\Services;

use App\Modules\CampusAgent\Models\CampusAgentPost;
use App\Modules\Robot\Models\RobotMomentConfig;
use App\Modules\Robot\Services\RobotMessageService;
use Illuminate\Validation\ValidationException;

class CampusAgentMomentService
{
    public function __construct(private readonly RobotMessageService $messages) {}

    /**
     * 使用平台统一配置的机器人账号，把代理帖子发布到朋友圈。
     *
     * @return array<string, mixed>
     */
    public function share(CampusAgentPost $post, string $idempotencyKey): array
    {
        $config = RobotMomentConfig::query()
            ->where('enabled', true)
            ->where('agent_share_default', true)
            ->orderBy('id')
            ->first();
        if ($config === null) {
            throw ValidationException::withMessages(['moment' => ['平台尚未配置代理发圈账号，请联系管理员。']]);
        }

        $target = collect($config->moment_targets ?? [])
            ->first(fn (array $target): bool => trim((string) ($target['device_id'] ?? '')) !== ''
                && trim((string) ($target['wxid'] ?? '')) !== '');
        if (! is_array($target)) {
            throw ValidationException::withMessages(['moment' => ['代理发圈账号未配置有效的设备与微信号。']]);
        }

        $images = $this->images($post, $config);
        if ($images === []) {
            throw ValidationException::withMessages(['images' => ['XP 当前要求朋友圈至少带 1 张图片，请先给帖子添加图片或联系管理员配置默认配图。']]);
        }

        $author = $post->author;
        if ($author === null) {
            throw ValidationException::withMessages(['post' => ['帖子作者不存在，无法发圈。']]);
        }

        $record = $this->messages->send($author, [
            'device_id' => trim((string) $target['device_id']),
            'wxid' => trim((string) $target['wxid']),
            'channel' => 'moment',
            'group_id' => 'moment',
            'group_name' => '朋友圈',
            'msg_type' => 'moment',
            'message' => mb_substr(trim($post->title."\n\n".$post->content), 0, 5000),
            'payload' => ['images' => $images],
        ], $idempotencyKey, [
            'trigger_type' => 'AGENT_MOMENT',
            'agent_post_public_id' => $post->public_id,
        ]);

        $status = $this->classify((string) $record->status);
        $snsId = trim((string) ($record->payload['sns_id'] ?? ''));
        $attributes = [
            'moment_status' => $status,
            'moment_sns_id' => $snsId !== '' ? $snsId : null,
            'moment_error' => in_array($status, ['shared', 'submitted'], true) ? null : $record->error_message,
        ];
        // 异步 SUBMITTED 只代表已提交，不能视为已发圈；只有明确成功状态才记录发圈时间。
        if ($status === 'shared') {
            $attributes['moment_shared_at'] = now();
        }
        $post->forceFill($attributes)->save();

        return [
            'public_id' => $post->public_id,
            'moment_status' => $status,
            'moment_shared_at' => optional($post->moment_shared_at)->toIso8601String(),
            'moment_sns_id' => $post->moment_sns_id,
            'moment_error' => $post->moment_error,
            'message_request' => $this->messages->present($record),
        ];
    }

    /**
     * 帖子图片优先；帖子没有图片时用朋友圈配置里的默认配图兜底。
     *
     * @return array<int, string>
     */
    private function images(CampusAgentPost $post, RobotMomentConfig $config): array
    {
        $source = trim((string) ($config->template_config['image_source'] ?? 'all')) === 'first' ? 'first' : 'all';
        $base = rtrim((string) config('app.url'), '/');
        $images = array_map(
            fn (string $fileId): string => $base.'/api/v1/campus-agent/posts/'.$post->public_id.'/images/'.$fileId,
            array_values((array) ($post->images ?? [])),
        );
        if ($images !== []) {
            return $source === 'first' ? [$images[0]] : array_slice($images, 0, 9);
        }

        $fixed = collect((array) ($config->template_config['images'] ?? []))
            ->map(fn (mixed $url): string => trim((string) $url))
            ->filter(fn (string $url): bool => $url !== '')
            ->unique()
            ->take(9)
            ->values()
            ->all();

        return $source === 'first' ? array_slice($fixed, 0, 1) : $fixed;
    }

    private function classify(string $status): string
    {
        $status = strtoupper(trim($status));
        if (in_array($status, ['SUBMIT_FAILED', 'FAILED', 'FAIL', 'ERROR', 'CANCELED', 'SKIPPED'], true)) {
            return 'failed';
        }
        // XP 朋友圈返回 SUBMITTED/INITIATED 仅表示已受理，需等待微信确认，不能直接算已发圈。
        if (in_array($status, ['SUBMITTED', 'INITIATED', 'QUEUED', 'PROCESSING', 'PENDING', 'ACCEPTED'], true)) {
            return 'submitted';
        }
        if (in_array($status, ['SUCCESS', 'SUCCEEDED', 'SENT', 'DELIVERED', 'PUBLISHED', 'SHARED', 'DONE', 'COMPLETED'], true)) {
            return 'shared';
        }

        return 'unknown';
    }
}
