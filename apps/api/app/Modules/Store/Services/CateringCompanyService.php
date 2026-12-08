<?php

namespace App\Modules\Store\Services;

use App\Modules\Store\Models\CateringCompany;
use App\Modules\Store\Models\Store;
use Illuminate\Validation\ValidationException;

class CateringCompanyService
{
    public function __construct(private readonly StoreSettlementAggregateService $aggregate) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function list(array $filters, int $page, int $size): array
    {
        $monthStart = now()->startOfMonth();
        $monthEnd = now()->endOfMonth();

        $query = CateringCompany::query()
            ->with('campus')
            ->withCount('stores')
            ->withSum(['settlements as month_gross_amount' => fn ($q) => $q->whereBetween('store_settlements.created_at', [$monthStart, $monthEnd])], 'gross_amount')
            ->withSum(['settlements as pending_amount' => fn ($q) => $q->where('store_settlements.status', 'pending')], 'net_amount');

        if (! empty($filters['keyword'])) {
            $kw = '%'.$filters['keyword'].'%';
            $query->where(fn ($q) => $q->where('name', 'like', $kw)->orWhere('contact_name', 'like', $kw)->orWhere('contact_phone', 'like', $kw));
        }
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['campus_id'])) {
            $query->where('campus_id', (int) $filters['campus_id']);
        }

        $paginator = $query->latest('id')->paginate($size, ['*'], 'page', $page);

        return [
            'items' => $paginator->getCollection()->map(fn (CateringCompany $company) => $this->present($company, [
                'campus' => $company->campus === null ? null : ['id' => $company->campus->public_id, 'name' => $company->campus->name],
                'stores_count' => (int) $company->stores_count,
                'month_gross_amount' => (int) ($company->month_gross_amount ?? 0),
                'pending_amount' => (int) ($company->pending_amount ?? 0),
            ]))->all(),
            'pagination' => [
                'page' => $paginator->currentPage(),
                'page_size' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, int $adminId): CateringCompany
    {
        $company = new CateringCompany;
        $company->fill($data);
        $company->created_by_admin_id = $adminId;
        $company->save();

        return $company;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(CateringCompany $company, array $data): CateringCompany
    {
        $company->fill($data);
        $company->save();

        return $company;
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(CateringCompany $company): array
    {
        $company->load('campus');
        $stores = $company->stores()->with(['campus', 'chainBrand'])->withCount('products')->latest('id')->get();
        $storeIds = $stores->pluck('id')->all();

        return [
            'company' => $this->present($company, [
                'campus' => $company->campus === null ? null : ['id' => $company->campus->public_id, 'name' => $company->campus->name],
                'stores_count' => $stores->count(),
            ]),
            'stores' => $stores->map(fn (Store $store) => [
                'id' => $store->public_id,
                'name' => $store->name,
                'products_count' => (int) $store->products_count,
                'status' => $store->status,
                'business_status' => $store->business_status,
                'chain_brand' => $store->chainBrand === null ? null : ['id' => $store->chainBrand->public_id, 'name' => $store->chainBrand->name],
                'created_at' => $store->created_at?->toIso8601String(),
            ])->all(),
            'summary' => $this->aggregate->summary($storeIds),
            'store_breakdown' => $this->aggregate->storeBreakdown($storeIds),
        ];
    }

    public function assignStore(CateringCompany $company, Store $store): void
    {
        if ((int) $store->campus_id !== (int) $company->campus_id) {
            throw ValidationException::withMessages(['message' => ['档口门店与餐饮公司不在同一校区，无法归组']]);
        }
        if ($store->catering_company_id !== null && (int) $store->catering_company_id !== (int) $company->id) {
            throw ValidationException::withMessages(['message' => ['该档口已归属于其他餐饮公司']]);
        }
        $store->catering_company_id = $company->id;
        $store->save();
    }

    public function removeStore(CateringCompany $company, Store $store): void
    {
        if ((int) $store->catering_company_id !== (int) $company->id) {
            throw ValidationException::withMessages(['message' => ['该档口不属于当前餐饮公司']]);
        }
        $store->catering_company_id = null;
        $store->save();
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    public function present(CateringCompany $company, array $extra = []): array
    {
        return array_merge([
            'id' => $company->public_id,
            'name' => $company->name,
            'campus_id' => $company->campus_id,
            'contact_name' => $company->contact_name,
            'contact_phone' => $company->contact_phone,
            'license_no' => $company->license_no,
            'license_expire_at' => $company->license_expire_at?->toDateString(),
            'status' => $company->status,
            'created_at' => $company->created_at?->toIso8601String(),
            'updated_at' => $company->updated_at?->toIso8601String(),
        ], $extra);
    }
}
