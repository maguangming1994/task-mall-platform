<?php

namespace App\Modules\Store\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Order\Models\Order;
use App\Modules\Payment\Services\OrderPaymentReleaseService;
use App\Modules\Store\Http\Controllers\Concerns\ResolvesStoreContext;
use App\Modules\Store\Services\StoreCampusService;
use App\Modules\Store\Services\StoreOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class StoreManagerOrderController extends Controller
{
    use ResolvesStoreContext;

    public function index(Request $request, StoreOrderService $service): JsonResponse
    {
        $paginator = $service->paginate($this->currentStore($request), [
            'status' => $request->query('status'),
            'keyword' => $request->query('keyword'),
            'preorder' => $request->boolean('preorder'),
            'page' => $request->query('page'),
            'page_size' => $request->query('page_size'),
        ], $this->currentCampusId($request, false));

        return ApiResponse::success([
            'items' => $paginator->items(),
            'pagination' => ['page' => $paginator->currentPage(), 'page_size' => $paginator->perPage(), 'total' => $paginator->total(), 'last_page' => $paginator->lastPage()],
        ]);
    }

    public function show(Request $request, string $order, StoreOrderService $service, StoreCampusService $campuses): JsonResponse
    {
        $model = $this->findStoreOrder($request, $order, $campuses);

        return ApiResponse::success($service->present($model));
    }

    /** 店长/店员核对买家出示的自提码，完成到店自提核销。 */
    public function verifyPickup(Request $request, string $order, StoreOrderService $service, StoreCampusService $campuses): JsonResponse
    {
        $data = $request->validate(['pickup_code' => ['required', 'digits:6']]);
        $store = $this->currentStore($request);
        $model = $this->findStoreOrder($request, $order, $campuses);
        $updated = $service->verifyPickup($store, $model, (string) $data['pickup_code'], $request->user());
        $updated->load(['items' => fn ($query) => $query->where('store_id', $store->id)]);

        return ApiResponse::success($service->present($updated), 200, '自提核销成功。');
    }

    /** 门店取消未支付订单，释放库存与积分/优惠券占用。 */
    public function cancel(Request $request, string $order, StoreOrderService $service, StoreCampusService $campuses, OrderPaymentReleaseService $release): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:100']]);
        $store = $this->currentStore($request);
        $model = $this->findStoreOrder($request, $order, $campuses);
        if ($model->status !== 'pending_payment') {
            throw ValidationException::withMessages(['order' => '仅未支付订单可由门店取消。']);
        }
        $reason = trim((string) ($data['reason'] ?? '')) ?: '门店取消未支付订单';
        $cancelled = $release->close($model, 'store_cancelled', $reason);
        $cancelled->load(['items' => fn ($query) => $query->where('store_id', $store->id)]);

        return ApiResponse::success($service->present($cancelled), 200, '订单已取消。');
    }

    private function findStoreOrder(Request $request, string $order, StoreCampusService $campuses): Order
    {
        $store = $this->currentStore($request);
        $campusId = $this->currentCampusId($request, false);
        // 显式按门店与校区定位，避免订单全局校区作用域跟随店主个人校区
        $model = Order::query()
            ->withoutGlobalScope('campus_context')
            ->where('public_id', $order)
            ->whereHas('items', fn ($query) => $query->where('store_id', $store->id))
            ->when($campusId !== null, fn ($query) => $campuses->applyOrderCampus($query, $store, $campusId))
            ->firstOrFail();
        $model->load(['items' => fn ($query) => $query->where('store_id', $store->id)]);

        return $model;
    }

    public function overview(Request $request, StoreOrderService $service): JsonResponse
    {
        return ApiResponse::success($service->overview($this->currentStore($request), $this->currentCampusId($request, false)));
    }
}
