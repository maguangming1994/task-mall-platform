<?php

namespace App\Modules\Store\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Refund\Models\Refund;
use App\Modules\Store\Http\Controllers\Concerns\ResolvesStoreContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StoreManagerRefundController extends Controller
{
    use ResolvesStoreContext;

    /** 店长侧售后/退款查询：仅展示包含本店商品的退款单，处理动作仍由平台完成。 */
    public function index(Request $request): JsonResponse
    {
        $this->assertCanViewFinance($request);
        $store = $this->currentStore($request);
        $status = trim((string) $request->query('status', ''));
        $paginator = Refund::query()
            ->whereHas('order.items', fn ($query) => $query->where('store_id', $store->id))
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->with([
                'order' => fn ($query) => $query->withoutGlobalScope('campus_context'),
                'order.items' => fn ($query) => $query->where('store_id', $store->id),
            ])
            ->latest('id')
            ->paginate(
                min(50, max(1, (int) $request->query('page_size', 20))),
                ['*'],
                'page',
                max(1, (int) $request->query('page', 1)),
            );
        $refundIds = collect($paginator->items())->pluck('id');
        $amounts = DB::table('refund_items')
            ->join('order_items', 'order_items.id', '=', 'refund_items.order_item_id')
            ->whereIn('refund_items.refund_id', $refundIds)
            ->where('order_items.store_id', $store->id)
            ->selectRaw('refund_items.refund_id, SUM(refund_items.refund_cash_amount) AS cash_amount, SUM(refund_items.quantity) AS quantity')
            ->groupBy('refund_items.refund_id')
            ->get()
            ->keyBy('refund_id');

        return ApiResponse::success([
            'items' => collect($paginator->items())->map(fn (Refund $refund): array => [
                'id' => $refund->public_id,
                'refund_no' => $refund->refund_no,
                'order_id' => $refund->order?->public_id,
                'order_no' => $refund->order?->order_no,
                'service_type' => $refund->service_type,
                'status' => $refund->status,
                'description' => $refund->description,
                'review_note' => $refund->review_note,
                'store_refund_cash_amount' => (int) ($amounts->get($refund->id)->cash_amount ?? 0),
                'store_refund_quantity' => (int) ($amounts->get($refund->id)->quantity ?? 0),
                'store_items' => $refund->order?->items?->map(fn ($item): array => [
                    'product_name' => $item->product_name,
                    'sku_name' => $item->sku_name,
                    'quantity' => (int) $item->quantity,
                ])->all() ?? [],
                'created_at' => $refund->created_at?->toIso8601String(),
                'completed_at' => $refund->completed_at?->toIso8601String(),
            ])->all(),
            'pagination' => [
                'page' => $paginator->currentPage(),
                'page_size' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }
}
