<?php

namespace App\Modules\Store\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Store\Http\Controllers\Concerns\ResolvesStoreContext;
use App\Modules\Store\Models\StoreReview;
use App\Modules\Store\Services\StoreReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StoreManagerReviewController extends Controller
{
    use ResolvesStoreContext;

    public function index(Request $request, StoreReviewService $service): JsonResponse
    {
        $store = $this->currentStore($request);
        $status = trim((string) $request->query('status', ''));
        $rating = (int) $request->query('rating', 0);
        $paginator = StoreReview::query()
            ->where('store_id', $store->id)
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($rating > 0, fn ($query) => $query->where('rating', $rating))
            ->with(['user', 'order'])
            ->latest('id')
            ->paginate(
                min(50, max(1, (int) $request->query('page_size', 20))),
                ['*'],
                'page',
                max(1, (int) $request->query('page', 1)),
            );

        return ApiResponse::success([
            'items' => $paginator->getCollection()->map(fn (StoreReview $review): array => $service->present($review, true))->all(),
            'summary' => ['rating_avg' => (float) $store->rating_avg, 'rating_count' => (int) $store->rating_count],
            'pagination' => [
                'page' => $paginator->currentPage(),
                'page_size' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function reply(Request $request, StoreReview $review, StoreReviewService $service): JsonResponse
    {
        $this->assertCanManage($request);
        abort_unless((int) $review->store_id === (int) $this->currentStore($request)->id, 404);
        $data = $request->validate(['content' => ['required', 'string', 'max:500']]);
        $updated = $service->reply($review, $data['content'], null, (int) $request->user()->id);

        return ApiResponse::success($service->present($updated, true), 200, '评价回复已保存。');
    }
}
