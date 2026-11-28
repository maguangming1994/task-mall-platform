<?php

namespace App\Modules\Distribution\Services;

use App\Models\User;
use App\Modules\Distribution\Models\DistributionCommission;
use Illuminate\Database\Eloquent\Builder;

class DistributionQueryService
{
    /** @return array<string,mixed> */
    public function overview(User $user): array
    {
        return ['summary' => $this->summary(DistributionCommission::query()->where('beneficiary_user_id', $user->id))];
    }

    /** @return array<string,mixed> */
    public function mine(User $user, array $filters): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $size = min(50, max(1, (int) ($filters['page_size'] ?? 20)));
        $query = DistributionCommission::query()->where('beneficiary_user_id', $user->id);
        $this->applyFilters($query, $filters);
        $summary = $this->summary(clone $query);
        $paginator = $query->with(['order', 'orderItem'])->latest('id')->paginate($size, ['*'], 'page', $page);

        return [
            'summary' => $summary,
            'items' => $paginator->getCollection()->map(fn (DistributionCommission $commission): array => $this->present($commission))->all(),
            'pagination' => ['page' => $paginator->currentPage(), 'page_size' => $paginator->perPage(), 'total' => $paginator->total(), 'last_page' => $paginator->lastPage()],
        ];
    }

    /** @return array<string,mixed> */
    public function adminList(array $filters, ?int $campusId): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $size = min(50, max(1, (int) ($filters['page_size'] ?? 20)));
        $query = DistributionCommission::query();
        $this->applyFilters($query, $filters);
        $query->when($campusId !== null, fn (Builder $inner) => $inner->whereHas('order', fn (Builder $order) => $order->withoutGlobalScope('campus_context')->where('campus_id', $campusId)));
        $query->when(! empty($filters['beneficiary']), function (Builder $inner) use ($filters): void {
            $keyword = '%'.trim((string) $filters['beneficiary']).'%';
            $inner->whereHas('beneficiary', fn (Builder $user) => $user->where('nickname', 'like', $keyword)->orWhere('public_id', 'like', $keyword));
        });
        $summary = $this->summary(clone $query);
        $paginator = $query->with(['order', 'orderItem', 'beneficiary'])->latest('id')->paginate($size, ['*'], 'page', $page);

        return [
            'summary' => $summary,
            'items' => $paginator->getCollection()->map(fn (DistributionCommission $commission): array => $this->present($commission, true))->all(),
            'pagination' => ['page' => $paginator->currentPage(), 'page_size' => $paginator->perPage(), 'total' => $paginator->total(), 'last_page' => $paginator->lastPage()],
        ];
    }

    /** @return array<string,mixed> */
    public function detail(DistributionCommission $commission): array
    {
        $commission->loadMissing(['order', 'orderItem', 'beneficiary', 'reversals']);

        return $this->present($commission, true) + [
            'reversals' => $commission->reversals->map(fn ($row): array => [
                'refund_item_id' => (int) $row->refund_item_id,
                'refund_cash_amount' => (int) $row->refund_cash_amount,
                'reversal_amount' => (int) $row->reversal_amount,
                'recovered_amount' => (int) $row->recovered_amount,
                'created_at' => $row->created_at?->toIso8601String(),
            ])->values()->all(),
        ];
    }

    private function applyFilters(Builder $query, array $filters): void
    {
        $query->when(! empty($filters['level']), fn (Builder $inner) => $inner->where('level', (int) $filters['level']))
            ->when(! empty($filters['status']), fn (Builder $inner) => $inner->where('status', $filters['status']))
            ->when(! empty($filters['unrecovered']), fn (Builder $inner) => $inner->where('unrecovered_amount', '>', 0))
            ->when(! empty($filters['order_no']), fn (Builder $inner) => $inner->whereHas('order', fn (Builder $order) => $order->where('order_no', 'like', '%'.trim((string) $filters['order_no']).'%')))
            ->when(($filters['product_type'] ?? '') === 'store', fn (Builder $inner) => $inner->whereHas('orderItem', fn (Builder $item) => $item->whereNotNull('store_sku_id')))
            ->when(($filters['product_type'] ?? '') === 'platform', fn (Builder $inner) => $inner->whereHas('orderItem', fn (Builder $item) => $item->whereNull('store_sku_id')));
    }

    /** @return array<string,int> */
    private function summary(Builder $query): array
    {
        $row = $query->reorder()->selectRaw('COALESCE(SUM(commission_amount),0) as total_commission, COALESCE(SUM(CASE WHEN level = 1 THEN commission_amount ELSE 0 END),0) as level1_commission, COALESCE(SUM(CASE WHEN level = 2 THEN commission_amount ELSE 0 END),0) as level2_commission, COALESCE(SUM(reversal_amount),0) as total_reversal, COALESCE(SUM(unrecovered_amount),0) as total_unrecovered, COALESCE(SUM(wallet_credited_amount),0) as total_credited')->first();

        return [
            'commission_amount' => (int) ($row->total_commission ?? 0),
            'level1_amount' => (int) ($row->level1_commission ?? 0),
            'level2_amount' => (int) ($row->level2_commission ?? 0),
            'reversal_amount' => (int) ($row->total_reversal ?? 0),
            'net_amount' => (int) ($row->total_commission ?? 0) - (int) ($row->total_reversal ?? 0),
            'unrecovered_amount' => (int) ($row->total_unrecovered ?? 0),
            'wallet_credited_amount' => (int) ($row->total_credited ?? 0),
        ];
    }

    /** @return array<string,mixed> */
    private function present(DistributionCommission $commission, bool $withBeneficiary = false): array
    {
        $item = $commission->orderItem;
        $data = [
            'id' => $commission->public_id,
            'order_id' => $commission->order?->public_id,
            'order_no' => $commission->order?->order_no,
            'product_type' => $item?->store_sku_id !== null ? 'store' : 'platform',
            'product_id' => $item?->product_public_id,
            'product_name' => $item?->product_name,
            'sku_name' => $item?->sku_name,
            'level' => (int) $commission->level,
            'rate_bps' => (int) $commission->rate_bps,
            'basis_cash_amount' => (int) $commission->basis_cash_amount,
            'commission_amount' => (int) $commission->commission_amount,
            'reversal_amount' => (int) $commission->reversal_amount,
            'recovered_amount' => (int) $commission->recovered_amount,
            'unrecovered_amount' => (int) $commission->unrecovered_amount,
            'wallet_credited_amount' => (int) $commission->wallet_credited_amount,
            'status' => $commission->status,
            'settled_at' => $commission->settled_at?->toIso8601String(),
        ];
        if ($withBeneficiary) {
            $data['beneficiary'] = ['id' => $commission->beneficiary?->public_id, 'nickname' => $commission->beneficiary?->nickname];
        }

        return $data;
    }
}
