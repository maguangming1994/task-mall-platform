<?php

namespace App\Modules\Notification\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Auth\Models\UserIdentity;
use App\Modules\Auth\Models\UserSession;
use App\Modules\Notification\Models\Notification;
use App\Modules\Notification\Models\NotificationPreference;
use App\Modules\Notification\Services\NotificationSceneConfigService;
use App\Modules\Notification\Services\NotificationService;
use App\Modules\Notification\Services\WechatSubscriptionGrantService;
use App\Modules\Operations\Services\ReleaseControlService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class NotificationController extends Controller
{
    private const CATEGORIES = ['task', 'asset', 'order', 'after_sale', 'community', 'system', 'second_hand', 'material', 'circle'];

    /** 圈子动态的评论/回复复用社区场景，查询圈子分类时一并纳入。 */
    private const CIRCLE_COMMUNITY_SCENES = ['community_post_commented', 'community_comment_replied'];

    public function __construct(private readonly ReleaseControlService $releases) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['page' => ['nullable', 'integer', 'min:1'], 'page_size' => ['nullable', 'integer', 'min:1', 'max:100'], 'category' => ['nullable', 'in:task,asset,order,after_sale,community,system,second_hand,material,circle'], 'unread_only' => ['nullable', 'boolean']]);
        $page = (int) ($data['page'] ?? 1);
        $size = (int) ($data['page_size'] ?? 20);
        $userId = $request->user()->id;
        $query = Notification::query()->where('user_id', $userId)->latest('created_at')->latest('id');
        if (! empty($data['category'])) {
            $this->applyCategory($query, $data['category']);
        }
        if (! empty($data['unread_only'])) {
            $query->whereNull('read_at');
        }
        $total = $query->count();
        $unreadQuery = Notification::query()->where('user_id', $userId)->whereNull('read_at');
        $unreadTotal = (clone $unreadQuery)->count();
        $categoryUnreadCounts = array_fill_keys(self::CATEGORIES, 0);
        foreach ((clone $unreadQuery)->selectRaw('category, COUNT(*) as aggregate')->groupBy('category')->pluck('aggregate', 'category') as $category => $count) {
            if (array_key_exists((string) $category, $categoryUnreadCounts)) {
                $categoryUnreadCounts[(string) $category] = (int) $count;
            }
        }
        // 圈子动态的评论/回复归入圈子分类未读数，保证与圈子消息入口一致。
        $categoryUnreadCounts['circle'] += (clone $unreadQuery)
            ->whereIn('scene_code', self::CIRCLE_COMMUNITY_SCENES)
            ->whereNotNull('data->circle_id')
            ->count();

        return ApiResponse::success([
            'items' => $query->forPage($page, $size)->get()->map(fn (Notification $notification) => $this->data($notification)),
            'pagination' => ['page' => $page, 'page_size' => $size, 'total' => $total, 'has_more' => $page * $size < $total],
            'unread_total' => $unreadTotal,
            'category_unread_counts' => $categoryUnreadCounts,
        ]);
    }

    public function read(Request $request, Notification $notification): JsonResponse
    {
        abort_unless($notification->user_id === $request->user()->id, 404);
        $notification->update(['read_at' => $notification->read_at ?? now()]);

        return ApiResponse::success($this->data($notification->fresh()));
    }

    public function readAll(Request $request): JsonResponse
    {
        $data = $request->validate(['category' => ['nullable', 'in:task,asset,order,after_sale,community,system,second_hand,material,circle']]);
        $query = Notification::query()->where('user_id', $request->user()->id)->whereNull('read_at');
        if (! empty($data['category'])) {
            $this->applyCategory($query, $data['category']);
        }
        $updated = $query->update(['read_at' => now()]);
        $unreadTotal = Notification::query()->where('user_id', $request->user()->id)->whereNull('read_at')->count();

        return ApiResponse::success(['updated_count' => $updated, 'unread_total' => $unreadTotal]);
    }

    /**
     * 圈子分类要同时命中圈子专属场景与“带圈子上下文的社区评论/回复”。
     */
    private function applyCategory(Builder $query, string $category): void
    {
        if ($category !== 'circle') {
            $query->where('category', $category);

            return;
        }
        $query->where(fn ($inner) => $inner
            ->where('category', 'circle')
            ->orWhere(fn ($community) => $community
                ->whereIn('scene_code', self::CIRCLE_COMMUNITY_SCENES)
                ->whereNotNull('data->circle_id')));
    }

    public function preference(Request $request, NotificationService $service): JsonResponse
    {
        return ApiResponse::success($this->preferenceData($service->preference($request->user())->refresh()));
    }

    public function updatePreference(Request $request, NotificationService $service): JsonResponse
    {
        $data = $request->validate([
            'circle_alerts' => ['sometimes', 'array:'.implode(',', NotificationPreference::CIRCLE_ALERTS), 'size:5'],
            'circle_alerts.*' => ['boolean'],
            'in_app_enabled' => ['required', 'boolean'], 'wechat_enabled' => ['required', 'boolean'], 'sms_enabled' => ['required', 'boolean'], 'marketing_subscribed' => ['required', 'boolean'], 'quiet_hours_start' => ['required', 'date_format:H:i'], 'quiet_hours_end' => ['required', 'date_format:H:i']]);
        $preference = $service->preference($request->user());
        $preference->update($data);

        return ApiResponse::success($this->preferenceData($preference->fresh()));
    }

    public function wechatSubscriptionOptions(Request $request, WechatSubscriptionGrantService $service): JsonResponse
    {
        if (! $this->externalNotificationsEnabled($request)) {
            return $this->externalNotificationsDisabled();
        }

        return ApiResponse::success($service->options($this->wechatIdentity($request)));
    }

    public function recordWechatSubscriptions(Request $request, WechatSubscriptionGrantService $service): JsonResponse
    {
        if (! $this->externalNotificationsEnabled($request)) {
            return $this->externalNotificationsDisabled();
        }
        $data = $request->validate([
            'request_id' => ['required', 'string', 'min:8', 'max:100', 'regex:/^[A-Za-z0-9:_-]+$/'],
            'results' => ['required', 'array', 'min:1', 'max:3'],
            'results.*.template_id' => ['required', 'string', 'max:160', 'distinct:strict'],
            'results.*.status' => ['required', 'in:accept,acceptWithAudio,reject,ban,filter'],
        ]);

        return ApiResponse::success($service->record($this->wechatIdentity($request), $data['results'], $data['request_id']));
    }

    public function wechatOfficialAccountTemplates(Request $request, NotificationSceneConfigService $configs): JsonResponse
    {
        if (! $this->externalNotificationsEnabled($request)) {
            return $this->externalNotificationsDisabled();
        }
        $templates = $configs->wechatOfficialAccountTemplates();

        return ApiResponse::success(['configured' => $templates !== [], 'templates' => $templates]);
    }

    private function externalNotificationsEnabled(Request $request): bool
    {
        return $this->releases->enabled(
            'external_notifications',
            (string) ($request->header('X-Device-Id') ?: 'anonymous'),
            $request->header('X-Client-Platform'),
        );
    }

    private function externalNotificationsDisabled(): JsonResponse
    {
        return ApiResponse::error('EXTERNAL_NOTIFICATIONS_DISABLED', '外部通知当前未开放，敬请期待。', 403, ['feature' => 'external_notifications']);
    }

    private function wechatIdentity(Request $request): UserIdentity
    {
        $session = $request->attributes->get('auth_session');
        $identity = $session instanceof UserSession && $session->user_identity_id !== null
            ? UserIdentity::query()->find($session->user_identity_id)
            : null;
        if ($identity === null || $identity->user_id !== $request->user()->id || $identity->provider !== 'wechat_mini') {
            throw ValidationException::withMessages(['subscription' => '请在微信小程序中重新登录后再授权订阅消息。']);
        }

        return $identity;
    }

    private function data(Notification $notification): array
    {
        return ['id' => $notification->public_id, 'category' => $notification->category, 'scene_code' => $notification->scene_code, 'title' => $notification->title, 'body' => $notification->body, 'data' => $notification->data, 'essential' => $notification->essential, 'read_at' => $notification->read_at?->toIso8601String(), 'created_at' => $notification->created_at->toIso8601String()];
    }

    private function preferenceData(NotificationPreference $preference): array
    {
        return [
            'circle_alerts' => array_replace(array_fill_keys(NotificationPreference::CIRCLE_ALERTS, true), $preference->circle_alerts ?? []),
            'in_app_enabled' => $preference->in_app_enabled,
            'wechat_enabled' => $preference->wechat_enabled,
            'sms_enabled' => $preference->sms_enabled,
            'marketing_subscribed' => $preference->marketing_subscribed,
            'quiet_hours_start' => substr((string) $preference->quiet_hours_start, 0, 5),
            'quiet_hours_end' => substr((string) $preference->quiet_hours_end, 0, 5),
        ];
    }
}
