<?php

namespace App\Modules\Store\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Store\Models\Store;
use App\Modules\Store\Models\StoreActivity;
use App\Modules\Store\Models\StoreReview;
use App\Modules\Store\Services\StoreReviewService;
use App\Modules\Store\Services\StoreStatsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AdminStoreOperationController extends Controller
{
    public function stats(Request $request, Store $store, StoreStatsService $stats): JsonResponse
    {
        $data = $request->validate(['range' => ['nullable', 'in:7,30']]);

        return ApiResponse::success($stats->overview($store, null, (string) ($data['range'] ?? '7')));
    }

    public function reviews(Request $request, Store $store, StoreReviewService $service): JsonResponse
    {
        $status = trim((string) $request->query('status', ''));
        $rating = (int) $request->query('rating', 0);
        $page = max(1, (int) $request->query('page', 1));
        $size = min(50, max(1, (int) $request->query('page_size', 20)));

        $paginator = StoreReview::query()
            ->where('store_id', $store->id)
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($rating > 0, fn ($query) => $query->where('rating', $rating))
            ->with(['user', 'order'])
            ->latest('id')
            ->paginate($size, ['*'], 'page', $page);

        return ApiResponse::success([
            'items' => $paginator->getCollection()->map(fn (StoreReview $review): array => $service->present($review, true))->all(),
            'summary' => ['rating_avg' => (float) $store->rating_avg, 'rating_count' => (int) $store->rating_count],
            'pagination' => ['page' => $paginator->currentPage(), 'page_size' => $paginator->perPage(), 'total' => $paginator->total(), 'last_page' => $paginator->lastPage()],
        ]);
    }

    public function reply(Request $request, StoreReview $review, StoreReviewService $service): JsonResponse
    {
        $data = $request->validate(['content' => ['required', 'string', 'max:500']]);
        $review = $service->reply($review, $data['content'], (int) $request->user()->id);

        return ApiResponse::success($service->present($review, true), 200, '评价回复已保存。');
    }

    public function reviewStatus(Request $request, StoreReview $review, StoreReviewService $service): JsonResponse
    {
        $data = $request->validate(['status' => ['required', 'in:visible,hidden']]);
        $review = $service->setStatus($review, $data['status']);

        return ApiResponse::success($service->present($review, true), 200, '评价状态已更新。');
    }

    public function activities(Store $store): JsonResponse
    {
        $items = StoreActivity::query()->where('store_id', $store->id)->latest('id')->get()
            ->map(fn (StoreActivity $activity): array => $this->presentActivity($activity))->all();

        return ApiResponse::success(['items' => $items]);
    }

    public function storeActivity(Request $request, Store $store): JsonResponse
    {
        $activity = StoreActivity::query()->create(['store_id' => $store->id, ...$this->validatedActivity($request)]);

        return ApiResponse::success($this->presentActivity($activity), 201, '活动已创建。');
    }

    public function updateActivity(Request $request, StoreActivity $activity): JsonResponse
    {
        $activity->update($this->validatedActivity($request));

        return ApiResponse::success($this->presentActivity($activity->fresh()), 200, '活动已更新。');
    }

    public function destroyActivity(StoreActivity $activity): JsonResponse
    {
        $activity->delete();

        return ApiResponse::success(null, 200, '活动已删除。');
    }

    public function customers(Request $request, Store $store, StoreStatsService $stats): JsonResponse
    {
        return ApiResponse::success($stats->customers($store, [
            'keyword' => $request->query('keyword', ''),
            'level' => $request->query('level', ''),
            'page' => (int) $request->query('page', 1),
            'page_size' => (int) $request->query('page_size', 20),
        ]));
    }

    /** @return array<string, mixed> */
    private function validatedActivity(Request $request): array
    {
        $data = $request->validate([
            'type' => ['required', 'in:full_reduction,new_customer,pickup_discount'],
            'title' => ['required', 'string', 'max:80'],
            'threshold_amount' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'discount_amount' => ['required', 'integer', 'min:1', 'max:100000000'],
            'enabled' => ['nullable', 'boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
        ]);
        if (($data['type'] ?? '') === StoreActivity::TYPE_FULL_REDUCTION && (int) ($data['threshold_amount'] ?? 0) < 1) {
            throw ValidationException::withMessages(['threshold_amount' => '满减活动必须填写门槛金额。']);
        }

        return [
            'type' => $data['type'],
            'title' => trim($data['title']),
            'threshold_amount' => (int) ($data['threshold_amount'] ?? 0),
            'discount_amount' => (int) $data['discount_amount'],
            'enabled' => (bool) ($data['enabled'] ?? true),
            'starts_at' => $data['starts_at'] ?? null,
            'ends_at' => $data['ends_at'] ?? null,
        ];
    }

    /** @return array<string, mixed> */
    private function presentActivity(StoreActivity $activity): array
    {
        return [
            'id' => $activity->public_id,
            'type' => $activity->type,
            'title' => $activity->title,
            'threshold_amount' => (int) $activity->threshold_amount,
            'discount_amount' => (int) $activity->discount_amount,
            'enabled' => (bool) $activity->enabled,
            'running' => $activity->isRunning(),
            'starts_at' => $activity->starts_at?->toIso8601String(),
            'ends_at' => $activity->ends_at?->toIso8601String(),
            'created_at' => $activity->created_at?->toIso8601String(),
        ];
    }
}
