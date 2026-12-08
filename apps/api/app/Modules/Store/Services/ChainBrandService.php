<?php

namespace App\Modules\Store\Services;

use App\Modules\Store\Models\ChainBrand;
use App\Modules\Store\Models\Store;
use Illuminate\Support\Facades\DB;

class ChainBrandService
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

        $query = ChainBrand::query()
            ->withCount('stores')
            ->withCount(['stores as campus_count' => fn ($q) => $q->select(DB::raw('COUNT(DISTINCT campus_id)'))])
            ->withSum(['settlements as month_gross_amount' => fn ($q) => $q->whereBetween('store_settlements.created_at', [$monthStart, $monthEnd])], 'gross_amount');

        if (! empty($filters['keyword'])) {
            $kw = '%'.$filters['keyword'].'%';
            $query->where(fn ($q) => $q->where('name', 'like', $kw)->orWhere('contact_name', 'like', $kw)->orWhere('contact_phone', 'like', $kw));
        }
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        $paginator = $query->latest('id')->paginate($size, ['*'], 'page', $page);

        return [
            'items' => $paginator->getCollection()->map(fn (ChainBrand $brand) => $this->present($brand, [
                'stores_count' => (int) $brand->stores_count,
                'campus_count' => (int) $brand->campus_count,
                'month_gross_amount' => (int) ($brand->month_gross_amount ?? 0),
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
    public function create(array $data, int $adminId): ChainBrand
    {
        $brand = new ChainBrand;
        $brand->fill($data);
        $brand->created_by_admin_id = $adminId;
        $brand->save();

        $this->syncTemplateStore($brand);

        return $brand;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(ChainBrand $brand, array $data): ChainBrand
    {
        $brand->fill($data);
        $brand->save();

        $this->syncTemplateStore($brand);

        return $brand;
    }

    /**
     * 模板门店本身也是品牌旗下门店之一，需把它归到品牌下，
     * 否则品牌门店列表 / 计数 / 汇总结算会漏掉模板店。
     */
    private function syncTemplateStore(ChainBrand $brand): void
    {
        if ($brand->template_store_id === null) {
            return;
        }

        Store::query()->where('id', $brand->template_store_id)->update(['chain_brand_id' => $brand->id]);
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(ChainBrand $brand): array
    {
        $brand->load(['templateStore.campus', 'owner']);
        $stores = $brand->stores()->with('campus')->withCount('products')->latest('id')->get();
        $storeIds = $stores->pluck('id')->all();

        $templateId = $brand->template_store_id;

        return [
            'brand' => $this->present($brand, [
                'stores_count' => $stores->count(),
                'campus_count' => (int) $stores->pluck('campus_id')->unique()->count(),
            ]),
            'template_store' => $brand->templateStore === null ? null : [
                'id' => $brand->templateStore->public_id,
                'name' => $brand->templateStore->name,
                'campus' => $brand->templateStore->campus === null ? null : [
                    'id' => $brand->templateStore->campus->public_id,
                    'name' => $brand->templateStore->campus->name,
                ],
                'products_count' => $brand->templateStore->products()->count(),
            ],
            'stores' => $stores->map(fn ($store) => [
                'id' => $store->public_id,
                'name' => $store->name,
                'is_template' => $templateId !== null && (int) $store->id === (int) $templateId,
                'products_count' => (int) $store->products_count,
                'status' => $store->status,
                'business_status' => $store->business_status,
                'campus' => $store->campus === null ? null : ['id' => $store->campus->public_id, 'name' => $store->campus->name],
                'created_at' => $store->created_at?->toIso8601String(),
            ])->all(),
            'summary' => $this->aggregate->summary($storeIds),
            'campus_breakdown' => $this->aggregate->campusBreakdown($storeIds),
        ];
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    public function present(ChainBrand $brand, array $extra = []): array
    {
        return array_merge([
            'id' => $brand->public_id,
            'name' => $brand->name,
            'logo_url' => $brand->logo_url,
            'description' => $brand->description,
            'contact_name' => $brand->contact_name,
            'contact_phone' => $brand->contact_phone,
            'status' => $brand->status,
            'commission_rate_bps' => $brand->commission_rate_bps === null ? null : (int) $brand->commission_rate_bps,
            'commission_rate' => $brand->commission_rate_bps === null ? null : round($brand->commission_rate_bps / 100, 2),
            'template_store_id' => $brand->template_store_id === null ? null : (int) $brand->template_store_id,
            'template_store' => $brand->relationLoaded('templateStore') && $brand->templateStore !== null ? [
                'id' => $brand->templateStore->public_id,
                'name' => $brand->templateStore->name,
            ] : null,
            'owner_user_id' => $brand->owner_user_id,
            'created_at' => $brand->created_at?->toIso8601String(),
            'updated_at' => $brand->updated_at?->toIso8601String(),
        ], $extra);
    }
}
