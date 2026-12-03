<?php

namespace App\Modules\Robot\Services;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Robot\Models\RobotMessageRequest;
use App\Modules\Robot\Models\RobotMomentConfig;
use App\Modules\Robot\Models\RobotMomentLog;
use App\Modules\Task\Models\Task;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Throwable;

class RobotMomentDispatchService
{
    public function __construct(
        private readonly RobotMomentConfigService $configs,
        private readonly RobotMessageService $messages,
        private readonly XpRobotSettingsService $settings,
    ) {}

    /**
     * 扫描启用中的朋友圈配置，把尚未转发的新内容聚合后发到目标个人微信号的朋友圈。
     *
     * @return array{dispatched: int, configs: int}
     */
    public function dispatchDue(?string $configPublicId = null, int $limit = 20): array
    {
        try {
            $this->settings->apiKey();
        } catch (Throwable) {
            return ['dispatched' => 0, 'configs' => 0];
        }

        $query = RobotMomentConfig::query()->where('enabled', true)->orderBy('id');
        if (is_string($configPublicId) && $configPublicId !== '') {
            $query->where('public_id', $configPublicId);
        }

        $dispatched = 0;
        $configs = 0;
        foreach ($query->limit(max(1, $limit))->get() as $config) {
            $dispatched += $this->dispatchConfig($config);
            $configs++;
        }

        return ['dispatched' => $dispatched, 'configs' => $configs];
    }

    private function dispatchConfig(RobotMomentConfig $config): int
    {
        $filter = $config->filter_rules ?? [];
        if (! $this->activeToday($filter) || $this->inQuietHours($filter) || ! $this->intervalElapsed($config, $filter)) {
            return 0;
        }

        $admin = $this->admin($config);
        if ($admin === null) {
            return 0;
        }

        $batch = $this->pendingItems($config, $filter);
        if ($batch === null || $batch->count() < max(1, (int) ($filter['min_messages'] ?? 1))) {
            return 0;
        }

        $targets = array_values(array_filter((array) ($config->moment_targets ?? []), 'is_array'));
        if ($targets === []) {
            return 0;
        }

        $message = $this->configs->render($config, $batch);
        $images = $this->configs->momentImages($batch, $config->template_config ?? []);
        if ($images === []) {
            // 无配图时 XP 会拒绝发圈：记录明确错误并保留游标，下轮重试。
            foreach ($targets as $target) {
                $this->logBatch($batch, $config, $target, null, '内容没有可用配图，XP 朋友圈要求至少 1 张图片，已跳过本次转发。');
            }
            $config->forceFill(['last_dispatch_at' => now()])->save();

            return 0;
        }

        $contentType = $batch->first() instanceof Task ? 'task' : 'community_post';
        $contentIds = $batch->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $lastId = (int) $batch->last()->id;
        $sent = 0;
        $allSucceeded = true;

        foreach ($targets as $target) {
            $wxid = trim((string) ($target['wxid'] ?? ''));
            $deviceId = trim((string) ($target['device_id'] ?? ''));
            if ($wxid === '' || $deviceId === '') {
                $allSucceeded = false;
                $this->logBatch($batch, $config, $target, null, '朋友圈目标账号未配置有效的设备与微信号。');

                continue;
            }
            if ($this->targetAlreadySucceeded($config, $target, $contentType, $contentIds)) {
                // 重试时跳过已成功目标，避免重复发圈。
                continue;
            }

            $key = sprintf('auto-moment:%s:%d:%s', $config->public_id, $lastId, $wxid);
            try {
                $record = RobotMessageRequest::query()->where('idempotency_key_hash', hash('sha256', $key))->first();
                if ($record === null) {
                    $record = $this->messages->send($admin, [
                        'channel' => 'moment',
                        'device_id' => $deviceId,
                        'wxid' => $wxid,
                        'group_id' => 'moment',
                        'group_name' => '朋友圈',
                        'msg_type' => 'moment',
                        'message' => $message,
                        'payload' => ['images' => $images],
                    ], $key, ['trigger_type' => 'AUTO_MOMENT']);
                } elseif ($this->shouldRetry($record)) {
                    // 上次明确失败的目标重新提交，成功目标已在上方跳过。
                    $record = $this->messages->dispatch($record);
                }

                $status = $this->classify($record);
                if ($status === 'success') {
                    $sent++;
                } else {
                    $allSucceeded = false;
                }
                $this->logBatch($batch, $config, $target, $record);
            } catch (Throwable $exception) {
                $allSucceeded = false;
                $this->logBatch($batch, $config, $target, null, $exception->getMessage());
            }
        }

        $attributes = ['last_dispatch_at' => now()];
        if ($allSucceeded) {
            // 只有整批所有目标都发送成功才推进游标，否则下轮重试同一批。
            $attributes['last_forwarded_post_id'] = $lastId;
            $attributes['last_forwarded_at'] = now();
        }
        $config->forceFill($attributes)->save();

        return $sent;
    }

    /** 该目标是否已经成功发过这一批内容。 @param array<string, mixed> $target @param array<int, int> $contentIds */
    private function targetAlreadySucceeded(RobotMomentConfig $config, array $target, string $contentType, array $contentIds): bool
    {
        if ($contentIds === []) {
            return false;
        }

        return RobotMomentLog::query()
            ->where('moment_config_id', $config->id)
            ->where('device_id', (string) ($target['device_id'] ?? ''))
            ->where('wxid', (string) ($target['wxid'] ?? ''))
            ->where('content_type', $contentType)
            ->whereIn('content_id', $contentIds)
            ->where('status', 'success')
            ->distinct()
            ->count('content_id') >= count($contentIds);
    }

    private function shouldRetry(RobotMessageRequest $record): bool
    {
        return in_array(strtoupper((string) $record->status), [
            'SUBMIT_FAILED', 'FAILED', 'FAIL', 'ERROR', 'CANCELED', 'SKIPPED',
        ], true);
    }

    /** @param Collection<int, mixed> $items */
    private function logBatch(Collection $items, RobotMomentConfig $config, array $target, ?RobotMessageRequest $record, ?string $error = null): void
    {
        $status = $record === null ? 'failed' : $this->classify($record);
        $error = $error ?? $record?->error_message;
        $contentType = $items->first() instanceof Task ? 'task' : 'community_post';
        $snsId = $record?->payload['sns_id'] ?? null;
        $now = now();

        foreach ($items as $item) {
            // 同一配置/内容/目标只保留一条日志，避免失败重试时无限堆积。
            RobotMomentLog::query()->updateOrCreate([
                'moment_config_id' => $config->id,
                'content_type' => $contentType,
                'content_id' => (int) $item->id,
                'device_id' => (string) $target['device_id'],
                'wxid' => (string) $target['wxid'],
            ], [
                'status' => $status,
                'message_request_id' => $record?->id,
                'sns_id' => is_string($snsId) && $snsId !== '' ? $snsId : null,
                'error_message' => $error === null ? null : mb_substr($error, 0, 500),
                'manual' => false,
                'forwarded_at' => $now,
            ]);
        }
    }

    private function classify(RobotMessageRequest $record): string
    {
        $status = strtoupper((string) $record->status);
        if (in_array($status, ['SUBMIT_FAILED', 'FAILED', 'FAIL', 'ERROR', 'CANCELED', 'SKIPPED'], true)) {
            return 'failed';
        }
        if ($status === 'SUBMIT_UNKNOWN' || $status === '') {
            return 'unknown';
        }

        return 'success';
    }

    /** @param array<string, mixed> $filter */
    private function pendingItems(RobotMomentConfig $config, array $filter): ?Collection
    {
        $max = max(1, (int) ($filter['max_messages'] ?? 20));
        $contentType = ($filter['content_type'] ?? 'community_post') === 'task' ? 'task' : 'community_post';
        $prefix = $contentType === 'task' ? 'tasks.' : '';
        $query = $this->configs->matchingQuery($filter)
            ->where($prefix.'published_at', '<=', now())
            ->where($prefix.'id', '>', (int) ($config->last_forwarded_post_id ?? 0));
        $this->applyKeywords($query, $config->template_config['keywords'] ?? [], $contentType);

        $items = $query->orderBy($prefix.'id')->limit($max)->get();

        return $items->isEmpty() ? null : $items;
    }

    /** @param array<int, string> $keywords */
    private function applyKeywords(Builder $query, array $keywords, string $contentType): void
    {
        $keywords = collect($keywords)->map(fn (mixed $keyword): string => trim((string) $keyword))->filter()->values();
        if ($keywords->isEmpty()) {
            return;
        }

        $query->where(function (Builder $nested) use ($keywords, $contentType): void {
            foreach ($keywords as $keyword) {
                $like = '%'.$keyword.'%';
                if ($contentType === 'task') {
                    $nested->orWhereRaw("task_versions.content->>'title' LIKE ?", [$like])
                        ->orWhereRaw("task_versions.content->>'description' LIKE ?", [$like]);
                } else {
                    $nested->orWhere('title', 'like', $like)->orWhere('content', 'like', $like);
                }
            }
        });
    }

    /** @param array<string, mixed> $filter */
    private function activeToday(array $filter): bool
    {
        $weekdays = collect($filter['active_weekdays'] ?? [])->map(fn (mixed $day): int => (int) $day)->all();
        if ($weekdays === []) {
            return true;
        }

        return in_array(now()->dayOfWeekIso, $weekdays, true);
    }

    /** @param array<string, mixed> $filter */
    private function inQuietHours(array $filter): bool
    {
        $start = $this->minutes($filter['quiet_start'] ?? null);
        $end = $this->minutes($filter['quiet_end'] ?? null);
        if ($start === null || $end === null || $start === $end) {
            return false;
        }

        $now = now()->hour * 60 + now()->minute;

        return $start < $end
            ? $now >= $start && $now < $end
            : $now >= $start || $now < $end;
    }

    /** @param array<string, mixed> $filter */
    private function intervalElapsed(RobotMomentConfig $config, array $filter): bool
    {
        if ($config->last_dispatch_at === null) {
            return true;
        }

        $minutes = max(1, (int) ($filter['aggregate_interval'] ?? 1));

        return $config->last_dispatch_at->copy()->startOfMinute()->addMinutes($minutes)->lte(now()->startOfMinute());
    }

    private function admin(RobotMomentConfig $config): ?AdminUser
    {
        if ($config->created_by_admin_id !== null) {
            $admin = AdminUser::query()->find($config->created_by_admin_id);
            if ($admin !== null) {
                return $admin;
            }
        }

        return AdminUser::query()->where('status', 'active')->orderBy('id')->first();
    }

    private function minutes(mixed $value): ?int
    {
        $value = trim((string) $value);
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $value, $matches) !== 1) {
            return null;
        }

        return (int) $matches[1] * 60 + (int) $matches[2];
    }
}
