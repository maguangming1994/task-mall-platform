<?php

namespace App\Modules\Notification\Services;

use App\Models\User;
use App\Modules\Notification\Models\Notification;
use App\Modules\Notification\Models\NotificationBusinessEvent;
use App\Modules\Order\Models\Order;
use App\Modules\Task\Models\TaskClaim;
use App\Modules\Task\Services\BatchDeadlineReminder;
use App\Modules\Task\Support\TaskClaimState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BusinessNotificationService
{
    /** 评论/回复互动在窗口期内合并为一条通知，避免连续消耗一次性订阅授权。 */
    private const AGGREGATABLE_SCENES = ['community_post_commented', 'community_comment_replied'];

    private const AGGREGATE_WINDOW_MINUTES = 10;

    public function __construct(
        private readonly NotificationSceneRegistry $registry,
        private readonly NotificationSceneConfigService $configs,
        private readonly NotificationService $notifications,
        private readonly WechatMiniTemplateData $wechatTemplates,
    ) {}

    public function dispatch(NotificationBusinessEvent $event): ?Notification
    {
        if (! $this->stillRelevant($event)) {
            return null;
        }
        $definition = $this->registry->get($event->scene_code);
        $configuration = $this->configs->configuration($event->scene_code);
        if (! $configuration->enabled) {
            return null;
        }
        // 自己操作产生的成功通知只发站内信：微信订阅是「一次授权一次推送」，
        // 发布时刚授权的额度会被这类消息立即消耗，导致后续他人评论/回复的提醒无法送达。
        $channels = in_array($event->scene_code, ['post_published', 'comment_published'], true)
            ? ['in_app']
            : $configuration->channels;
        $user = User::query()->findOrFail($event->user_id);
        $variables = $this->variables($definition['allowed_variables'], $event->variables ?? []);
        $externalChannels = array_values(array_diff($channels, ['in_app']));
        $aggregateKey = $this->aggregateKey($event);
        if ($aggregateKey !== null && in_array('wechat_mini', $externalChannels, true)) {
            $aggregated = $this->extendOpenAggregate($event, $aggregateKey, $variables);
            if ($aggregated !== null) {
                return $aggregated;
            }
        }
        $inApp = $this->configs->publishedTemplate($event->scene_code, 'in_app');
        $title = $this->render((string) ($inApp['subject'] ?? $definition['default_subject']), $variables);
        $body = $this->render((string) ($inApp['body'] ?? $definition['default_body']), $variables);
        $channelPayloads = [];

        foreach (array_diff($channels, ['in_app']) as $channel) {
            $template = $this->configs->publishedTemplate($event->scene_code, $channel);
            if (! $this->configs->templateReady($channel, $template)) {
                $channelPayloads[$channel] = [
                    'configured' => false,
                    'config_error' => '该场景的渠道模板尚未发布或配置不完整。',
                ];

                continue;
            }
            $channelPayloads[$channel] = [
                'configured' => true,
                'template_id' => $template['template_id'],
                'template_version_no' => $template['version_no'],
                'provider_template_id' => $template['provider_template_id'],
                'subject' => $this->render((string) $template['subject'], $variables),
                'body' => $this->render((string) $template['body'], $variables),
                'variables' => $variables,
            ];
            if ($channel === 'wechat_mini') {
                $channelPayloads[$channel] += [
                    'provider' => 'wechat_mini_subscription',
                    'subscription_required' => true,
                    'provider_data' => $this->wechatTemplates->render((string) $template['body'], $variables),
                    'page' => $this->render((string) $definition['deep_link'], $variables),
                ];
            }
            if ($channel === 'wechat_oa') {
                $channelPayloads[$channel] += [
                    'provider' => 'wechat_official_account_subscription',
                    'provider_data' => $this->wechatTemplates->render((string) $template['body'], $variables),
                    'url' => $this->deepLinkUrl((string) $definition['deep_link'], $variables),
                ];
            }
        }

        $data = $event->data ?? [];
        $wechatDelay = null;
        if ($aggregateKey !== null && in_array('wechat_mini', $externalChannels, true)) {
            $data['aggregate_key'] = $aggregateKey;
            $data['aggregate_count'] = 1;
            $wechatDelay = self::AGGREGATE_WINDOW_MINUTES;
        }

        return $this->notifications->create(
            $user,
            $definition['category'],
            $event->scene_code,
            Str::limit($title, 160, ''),
            $body,
            'business-notification-event:'.$event->public_id,
            (bool) $definition['essential'],
            $externalChannels,
            $data,
            $channelPayloads,
            $wechatDelay,
        );
    }

    /** 聚合维度：帖子的新评论按帖子合并，评论的回复按父评论合并。 */
    private function aggregateKey(NotificationBusinessEvent $event): ?string
    {
        if (! in_array($event->scene_code, self::AGGREGATABLE_SCENES, true)) {
            return null;
        }
        $postId = (string) data_get($event->data, 'post_id', '');
        if ($postId === '') {
            return null;
        }
        if ($event->scene_code === 'community_comment_replied') {
            $parentId = (string) data_get($event->data, 'parent_comment_id', '');

            return 'reply:'.$postId.':'.($parentId !== '' ? $parentId : 'root');
        }

        return 'comment:'.$postId;
    }

    /**
     * 把窗口期内的后续互动并入尚未发送的聚合通知：
     * 站内信更新为摘要并重新标记未读，微信投递内容同步更新，窗口结束时间不变。
     *
     * @param  array<string,string>  $variables
     */
    private function extendOpenAggregate(NotificationBusinessEvent $event, string $aggregateKey, array $variables): ?Notification
    {
        $candidate = Notification::query()
            ->where('user_id', $event->user_id)
            ->where('scene_code', $event->scene_code)
            ->where('data->aggregate_key', $aggregateKey)
            ->where('created_at', '>=', now()->subMinutes(self::AGGREGATE_WINDOW_MINUTES))
            ->whereExists(fn ($query) => $query->select(DB::raw(1))
                ->from('notification_deliveries')
                ->whereColumn('notification_deliveries.notification_id', 'notifications.id')
                ->where('channel', 'wechat_mini')
                ->where('status', 'scheduled'))
            ->latest('id')
            ->first();
        if ($candidate === null) {
            return null;
        }

        return DB::transaction(function () use ($candidate, $event, $variables): ?Notification {
            $notification = Notification::query()->lockForUpdate()->find($candidate->id);
            $delivery = DB::table('notification_deliveries')
                ->where('notification_id', $candidate->id)
                ->where('channel', 'wechat_mini')
                ->where('status', 'scheduled')
                ->lockForUpdate()
                ->first();
            // 投递已被发送或处理时放弃合并，由调用方按新窗口重新创建通知。
            if ($notification === null || $delivery === null) {
                return null;
            }

            $payload = json_decode((string) $delivery->payload_snapshot, true) ?: [];
            $count = (int) data_get($notification->data, 'aggregate_count', 1) + 1;
            $firstAuthor = (string) data_get($payload, 'variables.comment_author', '');
            $variables['comment_author'] = $firstAuthor !== '' ? $firstAuthor.' 等 '.$count.' 人' : $count.' 位同学';

            $template = $this->configs->publishedTemplate($event->scene_code, 'wechat_mini');
            if ($this->configs->templateReady('wechat_mini', $template)) {
                $payload['subject'] = $this->render((string) $template['subject'], $variables);
                $payload['body'] = $this->render((string) $template['body'], $variables);
                $payload['provider_data'] = $this->wechatTemplates->render((string) $template['body'], $variables);
                $payload['variables'] = $variables;
            }
            $payload['aggregate_count'] = $count;

            $postTitle = (string) ($variables['post_title'] ?? '');
            $body = $event->scene_code === 'community_comment_replied'
                ? '你在“'.$postTitle.'”下的评论收到 '.$count.' 条新回复，点击查看。'
                : '你的帖子“'.$postTitle.'”收到 '.$count.' 条新评论，点击查看。';
            $data = $notification->data ?? [];
            $data['aggregate_count'] = $count;
            $data['latest_comment_id'] = data_get($event->data, 'comment_id');

            $notification->forceFill(['body' => $body, 'data' => $data, 'read_at' => null])->save();
            DB::table('notification_deliveries')->where('id', $delivery->id)->update([
                'payload_snapshot' => json_encode($payload, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);

            return $notification;
        });
    }

    /** @param array<int,string> $allowed
     * @param  array<string,mixed>  $values
     * @return array<string,string>
     */
    private function variables(array $allowed, array $values): array
    {
        $result = [];
        foreach ($allowed as $name) {
            $value = $values[$name] ?? '';
            $result[$name] = is_scalar($value) || $value === null ? trim((string) $value) : '';
        }

        return $result;
    }

    /** @param array<string,string> $variables */
    private function render(string $template, array $variables): string
    {
        return strtr($template, collect($variables)->mapWithKeys(fn (string $value, string $key): array => ['{{'.$key.'}}' => $value])->all());
    }

    /**
     * 公众号订阅通知只能跳转绝对地址，把站内深链转成 H5 hash 路由。
     *
     * @param  array<string,string>  $variables
     */
    private function deepLinkUrl(string $template, array $variables): string
    {
        $path = ltrim($this->render($template, $variables), '/');
        if ($path === '' || preg_match('#^https?://#i', $path)) {
            return $path;
        }

        return rtrim((string) config('app.url'), '/').'/#/'.$path;
    }

    private function stillRelevant(NotificationBusinessEvent $event): bool
    {
        if ($event->scene_code === BatchDeadlineReminder::SCENE) {
            $claim = TaskClaim::query()->where('user_id', $event->user_id)
                ->where('public_id', $event->data['task_claim_id'] ?? '')->first();

            return $claim && $claim->completion_deadline_at?->timestamp === ($event->data['due_at'] ?? null)
                && BatchDeadlineReminder::eligible($claim);
        }
        if (in_array($event->scene_code, ['task_claimed', 'task_review_started', 'task_progress_started', 'task_ready_to_submit'], true)) {
            $claimId = (string) data_get($event->data, 'task_claim_id', '');
            $query = TaskClaim::query()->where('public_id', $claimId);
            $expected = match ($event->scene_code) {
                'task_claimed' => ['status', 'claimed'],
                'task_review_started' => ['status', 'reviewing'],
                'task_progress_started' => ['execution_status', TaskClaimState::EXECUTION_IN_PROGRESS],
                default => ['execution_status', TaskClaimState::EXECUTION_READY_TO_SUBMIT],
            };

            return $claimId !== '' && $query->where($expected[0], $expected[1])->exists();
        }
        if ($event->scene_code === 'order_fulfillment_updated') {
            $orderId = (string) data_get($event->data, 'order_id', '');

            return $orderId !== '' && Order::query()
                ->where('public_id', $orderId)
                ->where('status', 'pending_fulfillment')
                ->exists();
        }

        return true;
    }
}
