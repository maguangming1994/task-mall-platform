<?php

namespace App\Modules\Campus\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Campus\Jobs\PrintDealerReceiptJob;
use App\Modules\Campus\Models\DealerPurchaseOrder;
use App\Modules\Campus\Services\RegionDealerProcurementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class AdminDealerPurchaseOrderController extends Controller
{
    public function __construct(private readonly RegionDealerProcurementService $procurement) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'keyword' => ['sometimes', 'string', 'max:100'],
            'status' => ['sometimes', 'in:pending_payment,paid,shipped,cancelled'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'page_size' => ['sometimes', 'integer', 'min:10', 'max:100'],
        ]);

        return ApiResponse::success($this->procurement->platformOrders($filters));
    }

    public function show(DealerPurchaseOrder $order): JsonResponse
    {
        return ApiResponse::success($this->procurement->present($order));
    }

    public function confirmPayment(Request $request, DealerPurchaseOrder $order, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'payment_reference' => ['required', 'string', 'min:4', 'max:100'],
            'reason' => ['required', 'string', 'min:4', 'max:500'],
        ]);
        /** @var AdminUser $actor */
        $actor = $request->user();
        $before = $this->procurement->present($order);
        $updated = $this->procurement->confirmPayment($actor, $order, $data['payment_reference'], $data['reason']);
        $after = $this->procurement->present($updated);
        $audit->record($actor, 'region_dealer.payment_confirm', 'dealer_purchase_order', $order->public_id, $before, $after, $data['reason']);

        return ApiResponse::success($after, 200, '已确认线下收款，进货单转为已付款。');
    }

    public function ship(Request $request, DealerPurchaseOrder $order, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'carrier_code' => ['nullable', 'string', 'max:32'],
            'carrier_name' => ['required', 'string', 'max:64'],
            'tracking_no' => ['required', 'string', 'max:100'],
            'reason' => ['required', 'string', 'min:4', 'max:500'],
        ]);
        /** @var AdminUser $actor */
        $actor = $request->user();
        $before = $this->procurement->present($order);
        $updated = $this->procurement->ship($actor, $order, $data);
        $after = $this->procurement->present($updated);
        $audit->record($actor, 'region_dealer.ship', 'dealer_purchase_order', $order->public_id, $before, $after, $data['reason']);

        try {
            PrintDealerReceiptJob::dispatch($order->id);
        } catch (\Throwable $exception) {
            Log::warning('经销商发货小票入队失败', [
                'order' => $order->public_id,
                'error' => $exception->getMessage(),
            ]);
        }

        return ApiResponse::success($after, 200, '已标记发货，小票将自动打印。');
    }
}
