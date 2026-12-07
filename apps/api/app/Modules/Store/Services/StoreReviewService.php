<?php

namespace App\Modules\Store\Services;

use App\Models\User;
use App\Modules\Order\Models\OrderItem;
use App\Modules\Store\Models\Store;
use App\Modules\Store\Models\StoreReview;
use Illuminate\Validation\ValidationException;

class StoreReviewService
{
    public function create(User $user, array $data): StoreReview
    {
        $store = Store::query()->where('public_id', (string) $data['store_id'])->firstOrFail();
        $orderItem = OrderItem::query()->where('public_id', (string) $data['order_item_id'])->with('order')->first();
        if ($orderItem === null || (int) $orderItem->store_id !== (int) $store->id) {
            throw ValidationException::withMessages(['order_item_id' => '该商品不属于当前门店。']);
        }
        if ((int) $orderItem->order?->user_id !== (int) $user->id) {
            abort(404);
        }
        if ($orderItem->order?->status !== 'completed') {
            throw ValidationException::withMessages(['order_item_id' => '订单完成后才能评价。']);
        }
        if (StoreReview::query()->where('order_item_id', $orderItem->id)->exists()) {
            throw ValidationException::withMessages(['order_item_id' => '该商品已评价。']);
        }

        $review = StoreReview::query()->create([
            'store_id' => $store->id,
            'order_id' => $orderItem->order_id,
            'order_item_id' => $orderItem->id,
            'user_id' => $user->id,
            'rating' => (int) $data['rating'],
            'content' => isset($data['content']) ? trim((string) $data['content']) : null,
            'images' => array_values($data['images'] ?? []),
            'is_anonymous' => (bool) ($data['is_anonymous'] ?? false),
            'status' => StoreReview::STATUS_VISIBLE,
        ]);
        $this->recalculate($store);

        return $review->fresh(['user', 'order', 'orderItem']);
    }

    public function reply(StoreReview $review, string $content, ?int $adminId = null, ?int $userId = null): StoreReview
    {
        $content = trim($content);
        if ($content === '') {
            throw ValidationException::withMessages(['content' => '回复内容不能为空。']);
        }
        $review->update([
            'reply_content' => mb_substr($content, 0, 500),
            'replied_at' => now(),
            'replied_by_admin_id' => $adminId,
            'replied_by_user_id' => $userId,
        ]);

        return $review->fresh(['user', 'order']);
    }

    public function setStatus(StoreReview $review, string $status): StoreReview
    {
        if (! in_array($status, [StoreReview::STATUS_VISIBLE, StoreReview::STATUS_HIDDEN], true)) {
            throw ValidationException::withMessages(['status' => '不支持的评价状态。']);
        }
        $review->update(['status' => $status]);
        $this->recalculate($review->store);

        return $review->fresh(['user', 'order']);
    }

    public function recalculate(Store $store): void
    {
        $stats = StoreReview::query()
            ->where('store_id', $store->id)
            ->where('status', StoreReview::STATUS_VISIBLE)
            ->selectRaw('COUNT(*) AS total, AVG(rating) AS average')
            ->first();
        $store->update([
            'rating_count' => (int) ($stats->total ?? 0),
            'rating_avg' => round((float) ($stats->average ?? 0), 1),
        ]);
    }

    /** @return array<string, mixed> */
    public function present(StoreReview $review, bool $forAdmin = false): array
    {
        $review->loadMissing(['user', 'order']);
        $anonymous = (bool) $review->is_anonymous;

        return [
            'id' => $review->public_id,
            'rating' => (int) $review->rating,
            'content' => $review->content,
            'images' => $review->images ?? [],
            'is_anonymous' => $anonymous,
            'nickname' => $anonymous ? '匿名用户' : ($review->user?->nickname ?? '用户'),
            'avatar_url' => $anonymous ? null : ($review->user?->avatar_url ?? null),
            'order_no' => $forAdmin ? $review->order?->order_no : null,
            'reply_content' => $review->reply_content,
            'replied_at' => $review->replied_at?->toIso8601String(),
            'status' => $review->status,
            'created_at' => $review->created_at?->toIso8601String(),
        ];
    }
}
