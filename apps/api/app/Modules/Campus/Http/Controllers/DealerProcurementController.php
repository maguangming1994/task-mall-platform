<?php

namespace App\Modules\Campus\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Campus\Models\DealerPurchaseOrder;
use App\Modules\Campus\Services\RegionDealerProcurementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DealerProcurementController extends Controller
{
    public function __construct(private readonly RegionDealerProcurementService $procurement) {}

    public function catalog(Request $request): JsonResponse
    {
        return ApiResponse::success($this->procurement->catalog($this->dealer($request)));
    }

    public function preview(Request $request): JsonResponse
    {
        $data = $request->validate($this->itemRules());

        return ApiResponse::success($this->procurement->quote($this->dealer($request), $data['items']));
    }

    public function store(Request $request, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            ...$this->itemRules(),
            'recipient_name' => ['required', 'string', 'max:80'],
            'recipient_phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+\-\s]{5,30}$/'],
            'shipping_address' => ['required', 'string', 'min:5', 'max:500'],
            'remark' => ['nullable', 'string', 'max:500'],
        ]);
        $key = (string) $request->header('Idempotency-Key');
        abort_unless(strlen($key) >= 12 && strlen($key) <= 128, 422, 'Idempotency-Key is required.');
        $dealer = $this->dealer($request);
        $order = $this->procurement->create($dealer, $data['items'], $data, $key);
        $presented = $this->procurement->present($order);
        if (! $order->wasRecentlyCreated) {
            return ApiResponse::success($presented, 200, '进货单已创建，请勿重复提交。');
        }
        $audit->record($dealer, 'region_dealer.purchase_create', 'dealer_purchase_order', $order->public_id, null, $presented, '经销商在独立采购后台提交进货单。');

        return ApiResponse::success($presented, 201, '进货单已创建，请线下转账并等待平台确认收款。');
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['sometimes', 'in:pending_payment,paid,shipped,cancelled'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'page_size' => ['sometimes', 'integer', 'min:10', 'max:100'],
        ]);

        return ApiResponse::success($this->procurement->dealerOrders($this->dealer($request), $filters));
    }

    public function show(Request $request, DealerPurchaseOrder $order): JsonResponse
    {
        return ApiResponse::success($this->procurement->present($this->procurement->dealerOrder($this->dealer($request), $order)));
    }

    public function cancel(Request $request, DealerPurchaseOrder $order, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:4', 'max:500']]);
        $dealer = $this->dealer($request);
        $before = $this->procurement->present($this->procurement->dealerOrder($dealer, $order));
        $updated = $this->procurement->cancel($dealer, $order, $data['reason']);
        $after = $this->procurement->present($updated);
        $audit->record($dealer, 'region_dealer.purchase_cancel', 'dealer_purchase_order', $order->public_id, $before, $after, $data['reason']);

        return ApiResponse::success($after, 200, '进货单已取消，预占库存已释放。');
    }

    /** @return array<string,array<int,mixed>> */
    private function itemRules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.sku_id' => ['required', 'string', 'size:26', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:9999'],
        ];
    }

    private function dealer(Request $request): AdminUser
    {
        /** @var AdminUser $dealer */
        $dealer = $request->user();

        return $dealer;
    }
}
