<?php

namespace App\Modules\Store\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Store\Http\Controllers\Concerns\ResolvesStoreContext;
use App\Modules\Store\Models\StoreSettlement;
use App\Modules\Store\Services\StoreSettlementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class StoreManagerSettlementController extends Controller
{
    use ResolvesStoreContext;

    public function index(Request $request, StoreSettlementService $service): JsonResponse
    {
        $this->assertCanViewFinance($request);
        $store = $this->currentStore($request);
        $campusId = $this->currentCampusId($request, false);
        $status = trim((string) $request->query('status', ''));
        $paginator = StoreSettlement::query()
            ->where('store_id', $store->id)
            ->where('campus_id', $campusId)
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->latest('id')
            ->paginate(min(50, max(1, (int) $request->query('page_size', 20))))
            ->through(fn (StoreSettlement $settlement): array => $service->present($settlement));

        return ApiResponse::success([
            'items' => $paginator->items(),
            'unbilled' => $service->unbilled($store, $campusId),
            'pagination' => ['page' => $paginator->currentPage(), 'page_size' => $paginator->perPage(), 'total' => $paginator->total(), 'last_page' => $paginator->lastPage()],
        ]);
    }

    public function show(Request $request, StoreSettlement $settlement, StoreSettlementService $service): JsonResponse
    {
        $this->assertCanViewFinance($request);
        abort_unless((int) $settlement->store_id === (int) $this->currentStore($request)->id, 404);

        return ApiResponse::success($service->present($settlement, true));
    }

    /** 导出对账单明细为 CSV，便于门店留档与线下核对。 */
    public function export(Request $request, StoreSettlement $settlement, StoreSettlementService $service)
    {
        $this->assertCanViewFinance($request);
        abort_unless((int) $settlement->store_id === (int) $this->currentStore($request)->id, 404);
        $data = $service->present($settlement, true);
        $filename = 'settlement-'.$settlement->batch_no.'.csv';

        return response()->streamDownload(function () use ($data): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['对账单号', '订单号', '商品', '规格', '数量', '商品金额', '餐盒费', '打包费', '费用优惠', '退款', '平台抽成', '分销佣金', '应结金额']);
            foreach ($data['items'] as $item) {
                fputcsv($out, [
                    $data['batch_no'],
                    $this->csvCell((string) ($item['order_no'] ?? '')),
                    $this->csvCell((string) ($item['product_name'] ?? '')),
                    $this->csvCell((string) ($item['sku_name'] ?? '')),
                    (int) $item['quantity'],
                    $this->yuan($item['goods_amount']),
                    $this->yuan($item['package_fee_amount']),
                    $this->yuan($item['packing_fee_amount']),
                    $this->yuan($item['fee_discount_amount']),
                    $this->yuan($item['refunded_amount']),
                    $this->yuan($item['commission_amount']),
                    $this->yuan($item['distribution_amount']),
                    $this->yuan($item['net_amount']),
                ]);
            }
            fputcsv($out, [
                '合计', '', '', '', (int) $data['item_count'],
                $this->yuan($data['goods_amount']), $this->yuan($data['package_fee_amount']), $this->yuan($data['packing_fee_amount']),
                $this->yuan($data['fee_discount_amount']), $this->yuan($data['refunded_amount']), $this->yuan($data['commission_amount']),
                $this->yuan($data['distribution_amount']), $this->yuan($data['net_amount']),
            ]);
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** 门店提醒平台尽快打款，记录提醒时间供后台查看。 */
    public function remind(Request $request, StoreSettlement $settlement, StoreSettlementService $service): JsonResponse
    {
        $this->assertCanViewFinance($request);
        abort_unless((int) $settlement->store_id === (int) $this->currentStore($request)->id, 404);
        if (in_array($settlement->status, ['paid', 'void'], true)) {
            throw ValidationException::withMessages(['settlement' => '当前批次已完成，无需提醒打款。']);
        }
        $settlement->update(['payment_reminded_at' => now()]);

        return ApiResponse::success($service->present($settlement->fresh()), 200, '已提醒平台财务尽快打款。');
    }

    private function yuan(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    private function csvCell(string $value): string
    {
        return preg_match('/^[=+\-@]/', $value) === 1 ? "'".$value : $value;
    }
}
