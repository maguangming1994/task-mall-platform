<?php

namespace App\Modules\Store\Services;

use App\Modules\Store\Models\StoreSettlement;
use Illuminate\Support\Facades\DB;

/**
 * 按「一组门店」聚合结算单：连锁品牌跨校区、餐饮公司跨档口共用，只读不改资金流。
 */
class StoreSettlementAggregateService
{
    /**
     * @param  array<int, int>  $storeIds
     * @return array<string, int>
     */
    public function summary(array $storeIds): array
    {
        $ids = array_values(array_filter(array_map('intval', $storeIds)));
        if ($ids === []) {
            return $this->emptySummary();
        }

        $row = StoreSettlement::query()
            ->whereIn('store_id', $ids)
            ->selectRaw('COALESCE(SUM(gross_amount),0) AS gross, COALESCE(SUM(refunded_amount),0) AS refunded, COALESCE(SUM(net_amount),0) AS net, COALESCE(SUM(commission_amount),0) AS commission, COALESCE(SUM(distribution_amount),0) AS distribution, COALESCE(SUM(item_count),0) AS item_count')
            ->first();

        $counts = StoreSettlement::query()
            ->whereIn('store_id', $ids)
            ->selectRaw('status, COUNT(*) AS c')
            ->groupBy('status')
            ->pluck('c', 'status')
            ->all();

        return [
            'gross_amount' => (int) ($row->gross ?? 0),
            'refunded_amount' => (int) ($row->refunded ?? 0),
            'net_amount' => (int) ($row->net ?? 0),
            'commission_amount' => (int) ($row->commission ?? 0),
            'distribution_amount' => (int) ($row->distribution ?? 0),
            'item_count' => (int) ($row->item_count ?? 0),
            'settlement_count' => (int) array_sum($counts),
            'pending_count' => (int) ($counts['pending'] ?? 0),
            'confirmed_count' => (int) ($counts['confirmed'] ?? 0),
            'paid_count' => (int) ($counts['paid'] ?? 0),
        ];
    }

    /**
     * @param  array<int, int>  $storeIds
     * @return array<int, array<string, mixed>>
     */
    public function campusBreakdown(array $storeIds): array
    {
        return $this->breakdown($storeIds, 'campus_id');
    }

    /**
     * @param  array<int, int>  $storeIds
     * @return array<int, array<string, mixed>>
     */
    public function storeBreakdown(array $storeIds): array
    {
        return $this->breakdown($storeIds, 'store_id');
    }

    /**
     * @param  array<int, int>  $storeIds
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function paginate(array $storeIds, array $filters, int $page, int $size): array
    {
        $ids = array_values(array_filter(array_map('intval', $storeIds)));
        $query = StoreSettlement::query()->with(['store', 'campus']);
        if ($ids === []) {
            $query->whereRaw('1 = 0');
        } else {
            $query->whereIn('store_id', $ids);
        }
        $query
            ->when(! empty($filters['status']), fn ($q, $status) => $q->where('status', $status))
            ->when(! empty($filters['campus_id']), fn ($q, $campusId) => $q->where('campus_id', (int) $campusId))
            ->when(! empty($filters['period_start']), fn ($q, $date) => $q->where('period_start', '>=', $date))
            ->when(! empty($filters['period_end']), fn ($q, $date) => $q->where('period_end', '<=', $date));

        $paginator = $query->latest('id')->paginate($size, ['*'], 'page', $page);

        return [
            'items' => $paginator->getCollection()->map(fn (StoreSettlement $settlement): array => $this->present($settlement))->all(),
            'pagination' => [
                'page' => $paginator->currentPage(),
                'page_size' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ];
    }

    /**
     * @param  array<int, int>  $storeIds
     * @param  array<string, mixed>  $filters
     * @return array{header: array<int, string>, rows: array<int, array<int, string|int|null>>}
     */
    public function exportPayload(array $storeIds, array $filters): array
    {
        $page = 1;
        $rows = [];
        do {
            $result = $this->paginate($storeIds, $filters, $page, 500);
            foreach ($result['items'] as $item) {
                $rows[] = [
                    $item['batch_no'],
                    $item['store']['name'] ?? '',
                    $item['campus']['name'] ?? '',
                    $item['period_start'],
                    $item['period_end'],
                    $this->yuan($item['gross_amount']),
                    $this->yuan($item['refunded_amount']),
                    $this->yuan($item['net_amount']),
                    $this->yuan($item['commission_amount']),
                    $this->yuan($item['distribution_amount']),
                    $item['item_count'],
                    $item['status'],
                    $item['confirmed_at'],
                    $item['paid_at'],
                ];
            }
            $page++;
        } while ($page <= $result['pagination']['last_page']);

        return [
            'header' => ['结算单号', '门店', '校区', '账期起', '账期止', '营业额(元)', '退款(元)', '净额(元)', '平台佣金(元)', '分销佣金(元)', '订单数', '状态', '确认时间', '打款时间'],
            'rows' => $rows,
        ];
    }

    /** @return array<string, mixed> */
    public function present(StoreSettlement $settlement): array
    {
        return [
            'id' => $settlement->public_id,
            'batch_no' => $settlement->batch_no,
            'store' => $settlement->store === null ? null : ['id' => $settlement->store->public_id, 'name' => $settlement->store->name],
            'campus' => $settlement->campus === null ? null : ['id' => $settlement->campus->public_id, 'name' => $settlement->campus->name],
            'period_start' => $settlement->period_start?->toDateString(),
            'period_end' => $settlement->period_end?->toDateString(),
            'gross_amount' => (int) $settlement->gross_amount,
            'refunded_amount' => (int) $settlement->refunded_amount,
            'net_amount' => (int) $settlement->net_amount,
            'commission_amount' => (int) $settlement->commission_amount,
            'distribution_amount' => (int) $settlement->distribution_amount,
            'item_count' => (int) $settlement->item_count,
            'status' => $settlement->status,
            'confirmed_at' => $settlement->confirmed_at?->toIso8601String(),
            'paid_at' => $settlement->paid_at?->toIso8601String(),
            'created_at' => $settlement->created_at?->toIso8601String(),
        ];
    }

    /**
     * @param  array<int, int>  $storeIds
     * @return array<int, array<string, mixed>>
     */
    private function breakdown(array $storeIds, string $groupColumn): array
    {
        $ids = array_values(array_filter(array_map('intval', $storeIds)));
        if ($ids === []) {
            return [];
        }

        return StoreSettlement::query()
            ->whereIn('store_id', $ids)
            ->selectRaw("{$groupColumn} AS dimension, COALESCE(SUM(gross_amount),0) AS gross, COALESCE(SUM(net_amount),0) AS net, COALESCE(SUM(commission_amount),0) AS commission, COUNT(*) AS settlement_count")
            ->groupBy($groupColumn)
            ->get()
            ->map(function ($row) use ($groupColumn): array {
                $dimensionId = (int) $row->dimension;
                $label = '';
                if ($groupColumn === 'campus_id') {
                    $label = (string) DB::table('campuses')->where('id', $dimensionId)->value('name');
                } else {
                    $label = (string) DB::table('stores')->where('id', $dimensionId)->value('name');
                }

                return [
                    'dimension_id' => $dimensionId,
                    'label' => $label,
                    'gross_amount' => (int) $row->gross,
                    'net_amount' => (int) $row->net,
                    'commission_amount' => (int) $row->commission,
                    'settlement_count' => (int) $row->settlement_count,
                ];
            })
            ->values()
            ->all();
    }

    /** @return array<string, int> */
    private function emptySummary(): array
    {
        return [
            'gross_amount' => 0, 'refunded_amount' => 0, 'net_amount' => 0,
            'commission_amount' => 0, 'distribution_amount' => 0, 'item_count' => 0,
            'settlement_count' => 0, 'pending_count' => 0, 'confirmed_count' => 0, 'paid_count' => 0,
        ];
    }

    private function yuan(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
