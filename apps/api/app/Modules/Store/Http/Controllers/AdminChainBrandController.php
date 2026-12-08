<?php

namespace App\Modules\Store\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Common\Support\XlsxSpreadsheet;
use App\Modules\Campus\Models\Campus;
use App\Modules\Store\Models\ChainBrand;
use App\Modules\Store\Models\Store;
use App\Modules\Store\Services\ChainBrandCloneService;
use App\Modules\Store\Services\ChainBrandService;
use App\Modules\Store\Services\StoreSettlementAggregateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminChainBrandController extends Controller
{
    public function __construct(
        private readonly ChainBrandService $service,
        private readonly ChainBrandCloneService $cloneService,
        private readonly StoreSettlementAggregateService $aggregate,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->only(['keyword', 'status']);
        [$page, $size] = $this->pagination($request);

        return ApiResponse::success($this->service->list($filters, $page, $size));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'logo_url' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:2000'],
            'contact_name' => ['nullable', 'string', 'max:60'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
            'status' => ['nullable', Rule::in([ChainBrand::STATUS_ACTIVE, ChainBrand::STATUS_SUSPENDED])],
            'commission_rate_bps' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'template_store_id' => ['nullable', 'string'],
        ]);

        if (! empty($data['template_store_id'])) {
            $data['template_store_id'] = $this->resolveStoreId($data['template_store_id']);
        }

        $brand = $this->service->create($data, (int) $request->user()->id);

        return ApiResponse::success($this->service->present($brand), 200, '连锁品牌已创建');
    }

    public function show(ChainBrand $brand): JsonResponse
    {
        return ApiResponse::success($this->service->detail($brand));
    }

    public function update(Request $request, ChainBrand $brand): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'logo_url' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:2000'],
            'contact_name' => ['nullable', 'string', 'max:60'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
            'status' => ['nullable', Rule::in([ChainBrand::STATUS_ACTIVE, ChainBrand::STATUS_SUSPENDED])],
            'commission_rate_bps' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'template_store_id' => ['nullable', 'string'],
        ]);

        if (array_key_exists('template_store_id', $data)) {
            $data['template_store_id'] = $data['template_store_id'] === null || $data['template_store_id'] === ''
                ? null
                : $this->resolveStoreId($data['template_store_id']);
        }

        $brand = $this->service->update($brand, $data);

        return ApiResponse::success($this->service->present($brand), 200, '连锁品牌已更新');
    }

    public function clone(Request $request, ChainBrand $brand): JsonResponse
    {
        $data = $request->validate([
            'target_campus_id' => ['required', 'string'],
            'new_store_name' => ['required', 'string', 'max:120'],
            'copy' => ['nullable', 'array'],
            'copy.categories' => ['nullable', 'boolean'],
            'copy.products' => ['nullable', 'boolean'],
            'copy.home_sections' => ['nullable', 'boolean'],
            'copy.settings' => ['nullable', 'boolean'],
        ]);

        $campus = Campus::query()->where('public_id', $data['target_campus_id'])->first();
        if ($campus === null) {
            throw ValidationException::withMessages(['target_campus_id' => ['目标校区不存在']]);
        }

        $store = $this->cloneService->clone(
            $brand,
            $campus,
            $data['new_store_name'],
            $data['copy'] ?? [],
            (int) $request->user()->id,
        );

        return ApiResponse::success([
            'store' => ['id' => $store->public_id, 'name' => $store->name],
            'campus' => ['id' => $campus->public_id, 'name' => $campus->name],
        ], 200, '门店已复制到目标校区');
    }

    public function stores(ChainBrand $brand): JsonResponse
    {
        $stores = $brand->stores()->with('campus')->withCount('products')->latest('id')->get();

        return ApiResponse::success([
            'items' => $stores->map(fn (Store $store) => [
                'id' => $store->public_id,
                'name' => $store->name,
                'is_template' => $brand->template_store_id !== null && (int) $store->id === (int) $brand->template_store_id,
                'products_count' => (int) $store->products_count,
                'status' => $store->status,
                'business_status' => $store->business_status,
                'campus' => $store->campus === null ? null : ['id' => $store->campus->public_id, 'name' => $store->campus->name],
                'created_at' => $store->created_at?->toIso8601String(),
            ])->all(),
        ]);
    }

    public function settlements(Request $request, ChainBrand $brand): JsonResponse
    {
        $storeIds = $brand->stores()->pluck('id')->all();
        $filters = $this->settlementFilters($request);
        [$page, $size] = $this->pagination($request);

        return ApiResponse::success([
            'summary' => $this->aggregate->summary($storeIds),
            'campus_breakdown' => $this->aggregate->campusBreakdown($storeIds),
            ...$this->aggregate->paginate($storeIds, $filters, $page, $size),
        ]);
    }

    public function settlementsExport(Request $request, ChainBrand $brand): StreamedResponse
    {
        $storeIds = $brand->stores()->pluck('id')->all();
        $filters = $this->settlementFilters($request);
        $payload = $this->aggregate->exportPayload($storeIds, $filters);

        $xlsx = XlsxSpreadsheet::write([
            [
                'name' => '结算汇总',
                'rows' => array_merge([$payload['header']], $payload['rows']),
                'widths' => [22, 20, 16, 12, 12, 12, 12, 12, 14, 14, 10, 10, 20, 20],
            ],
        ]);

        $filename = 'chain-brand-'.$brand->public_id.'-settlements-'.now()->format('YmdHis').'.xlsx';

        return response()->streamDownload(function () use ($xlsx): void {
            echo $xlsx;
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function cloneLogs(ChainBrand $brand): JsonResponse
    {
        $logs = $brand->cloneLogs()->with(['campus', 'targetStore', 'sourceStore', 'admin'])->limit(100)->get();

        return ApiResponse::success([
            'items' => $logs->map(fn ($log) => [
                'id' => $log->id,
                'status' => $log->status,
                'source_store' => $log->sourceStore === null ? null : ['id' => $log->sourceStore->public_id, 'name' => $log->sourceStore->name],
                'new_store' => $log->targetStore === null ? null : ['id' => $log->targetStore->public_id, 'name' => $log->targetStore->name],
                'target_campus' => $log->campus === null ? null : ['id' => $log->campus->public_id, 'name' => $log->campus->name],
                'error_message' => $log->error,
                'admin' => $log->admin === null ? null : ['id' => $log->admin->id, 'name' => $log->admin->name],
                'created_at' => $log->created_at?->toIso8601String(),
            ])->all(),
        ]);
    }

    /** @return array{0:int,1:int} */
    private function pagination(Request $request): array
    {
        $page = max(1, (int) $request->input('page', 1));
        $size = min(100, max(1, (int) $request->input('page_size', 15)));

        return [$page, $size];
    }

    /** @return array<string, mixed> */
    private function settlementFilters(Request $request): array
    {
        $filters = $request->only(['status', 'period_start', 'period_end']);
        if (! empty($request->input('campus_id'))) {
            $campus = Campus::query()->where('public_id', $request->input('campus_id'))->first();
            if ($campus !== null) {
                $filters['campus_id'] = (int) $campus->id;
            }
        }

        return array_filter($filters, fn ($v) => $v !== null && $v !== '');
    }

    private function resolveStoreId(string $publicId): int
    {
        $store = Store::query()->where('public_id', $publicId)->first();
        if ($store === null) {
            throw ValidationException::withMessages(['template_store_id' => ['模板门店不存在']]);
        }

        return (int) $store->id;
    }
}
