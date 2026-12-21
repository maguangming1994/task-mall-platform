<?php

namespace App\Modules\Order\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\CardKey\Models\CardKeyItem;
use App\Modules\CardKey\Models\CardKeyViewLog;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\OrderBatch;
use App\Modules\Order\Services\CheckoutOrderService;
use App\Modules\Payment\Services\OrderPaymentReleaseService;
use App\Modules\Refund\Models\Refund;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    public function index(Request $request, CheckoutOrderService $service): JsonResponse
    {
        /** @var User $user */ $user = $request->user();
        $filters = $request->validate([
            'status' => ['sometimes', 'string', 'max:32'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'page_size' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $paginator = Order::query()
            ->where('user_id', $user->id)
            ->with(['batch', 'items', 'fulfillments'])
            ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->latest('id')
            ->paginate(
                (int) ($filters['page_size'] ?? 20),
                ['*'],
                'page',
                (int) ($filters['page'] ?? 1),
            );

        // 列表不返回卡密明文交付内容，避免整页订单批量泄露；详情接口仍完整返回。
        $orders = collect($paginator->items())->map(fn ($order) => $service->presentOrder($order, false))->values();

        return ApiResponse::success([
            'items' => $orders,
            'pagination' => [
                'page' => $paginator->currentPage(),
                'page_size' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    /** 个人中心「我的订单」角标统计：待付款 / 待履约 / 已完成 / 售后退款处理中。 */
    public function stats(Request $request): JsonResponse
    {
        /** @var User $user */ $user = $request->user();

        $counts = Order::query()
            ->where('user_id', $user->id)
            ->selectRaw('status, COUNT(*) AS total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $refundCount = Refund::query()
            ->where('user_id', $user->id)
            ->whereIn('status', ['submitted', 'awaiting_return', 'return_in_transit', 'processing'])
            ->count();

        return ApiResponse::success([
            'pending_payment' => (int) ($counts['pending_payment'] ?? 0),
            'pending_fulfillment' => (int) ($counts['pending_fulfillment'] ?? 0),
            'completed' => (int) ($counts['completed'] ?? 0),
            'refund' => $refundCount,
        ]);
    }

    public function show(Request $request, Order $order, CheckoutOrderService $service): JsonResponse
    {
        abort_unless($order->user_id === $request->user()->id, 404);

        $payload = $service->presentOrder($order);
        $this->recordCardKeyView($request, $order);

        return ApiResponse::success($payload);
    }

    public function batch(Request $request, OrderBatch $orderBatch, CheckoutOrderService $service): JsonResponse
    {
        abort_unless($orderBatch->user_id === $request->user()->id, 404);

        return ApiResponse::success($service->presentBatch($orderBatch));
    }

    /** 用户取消自己的待付款订单：释放库存、积分与优惠券占用，并关闭在途支付单。 */
    public function cancel(Request $request, Order $order, OrderPaymentReleaseService $release): JsonResponse
    {
        abort_unless($order->user_id === $request->user()->id, 404);

        if ($order->status !== 'pending_payment') {
            throw ValidationException::withMessages(['order' => '仅待付款订单可以取消。']);
        }

        $cancelled = $release->close($order, 'user_cancelled', '用户取消未支付订单');

        return ApiResponse::success(['id' => $cancelled->public_id, 'status' => $cancelled->status]);
    }

    /** 记录用户查看已发放卡密的时间与次数，用于售后争议溯源。 */
    private function recordCardKeyView(Request $request, Order $order): void
    {
        $itemIds = DB::table('card_key_items')
            ->where('order_id', $order->id)
            ->where('status', CardKeyItem::STATUS_SOLD)
            ->pluck('id');
        if ($itemIds->isEmpty()) {
            return;
        }
        foreach ($itemIds as $itemId) {
            CardKeyViewLog::query()->create([
                'card_key_item_id' => (int) $itemId,
                'order_id' => $order->id,
                'viewer_type' => CardKeyViewLog::VIEWER_USER,
                'viewer_id' => $order->user_id,
                'view_type' => CardKeyViewLog::VIEW_DETAIL,
                'ip' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
            ]);
        }
    }
}
