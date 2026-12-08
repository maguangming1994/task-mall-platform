<?php

namespace App\Modules\Store\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Common\Support\XlsxSpreadsheet;
use App\Modules\Campus\Models\Campus;
use App\Modules\Store\Models\CateringCompany;
use App\Modules\Store\Models\Store;
use App\Modules\Store\Services\CateringCompanyService;
use App\Modules\Store\Services\StoreSettlementAggregateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminCateringCompanyController extends Controller
{
    public function __construct(
        private readonly CateringCompanyService $service,
        private readonly StoreSettlementAggregateService $aggregate,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->only(['keyword', 'status']);
        if (! empty($request->input('campus_id'))) {
            $campus = Campus::query()->where('public_id', $request->input('campus_id'))->first();
            if ($campus !== null) {
                $filters['campus_id'] = (int) $campus->id;
            }
        }
        [$page, $size] = $this->pagination($request);

        return ApiResponse::success($this->service->list(array_filter($filters, fn ($v) => $v !== null && $v !== ''), $page, $size));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'campus_id' => ['required', 'string'],
            'contact_name' => ['nullable', 'string', 'max:60'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
            'license_no' => ['nullable', 'string', 'max:80'],
            'license_expire_at' => ['nullable', 'date'],
            'status' => ['nullable', Rule::in([CateringCompany::STATUS_ACTIVE, CateringCompany::STATUS_SUSPENDED])],
        ]);

        $data['campus_id'] = $this->resolveCampusId($data['campus_id']);

        $company = $this->service->create($data, (int) $request->user()->id);

        return ApiResponse::success($this->service->present($company, [
            'campus' => $company->campus === null ? null : ['id' => $company->campus->public_id, 'name' => $company->campus->name],
        ]), 200, '餐饮公司已创建');
    }

    public function show(CateringCompany $company): JsonResponse
    {
        return ApiResponse::success($this->service->detail($company));
    }

    public function update(Request $request, CateringCompany $company): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'campus_id' => ['sometimes', 'required', 'string'],
            'contact_name' => ['nullable', 'string', 'max:60'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
            'license_no' => ['nullable', 'string', 'max:80'],
            'license_expire_at' => ['nullable', 'date'],
            'status' => ['nullable', Rule::in([CateringCompany::STATUS_ACTIVE, CateringCompany::STATUS_SUSPENDED])],
        ]);

        if (! empty($data['campus_id'])) {
            $data['campus_id'] = $this->resolveCampusId($data['campus_id']);
        }

        $company = $this->service->update($company, $data);
        $company->load('campus');

        return ApiResponse::success($this->service->present($company, [
            'campus' => $company->campus === null ? null : ['id' => $company->campus->public_id, 'name' => $company->campus->name],
        ]), 200, '餐饮公司已更新');
    }

    public function assignStore(Request $request, CateringCompany $company): JsonResponse
    {
        $data = $request->validate([
            'store_id' => ['required', 'string'],
        ]);

        $store = $this->resolveStore($data['store_id']);
        $this->service->assignStore($company, $store);

        return ApiResponse::success([
            'company' => ['id' => $company->public_id, 'name' => $company->name],
            'store' => ['id' => $store->public_id, 'name' => $store->name],
        ], 200, '档口已归组到餐饮公司');
    }

    public function removeStore(Request $request, CateringCompany $company, string $store): JsonResponse
    {
        $storeModel = $this->resolveStore($store);
        $this->service->removeStore($company, $storeModel);

        return ApiResponse::success(null, 200, '档口已移出餐饮公司');
    }

    public function settlements(Request $request, CateringCompany $company): JsonResponse
    {
        $storeIds = $company->stores()->pluck('id')->all();
        $filters = $this->settlementFilters($request);
        [$page, $size] = $this->pagination($request);

        return ApiResponse::success([
            'summary' => $this->aggregate->summary($storeIds),
            'store_breakdown' => $this->aggregate->storeBreakdown($storeIds),
            ...$this->aggregate->paginate($storeIds, $filters, $page, $size),
        ]);
    }

    public function settlementsExport(Request $request, CateringCompany $company): StreamedResponse
    {
        $storeIds = $company->stores()->pluck('id')->all();
        $filters = $this->settlementFilters($request);
        $payload = $this->aggregate->exportPayload($storeIds, $filters);

        $xlsx = XlsxSpreadsheet::write([
            [
                'name' => '结算汇总',
                'rows' => array_merge([$payload['header']], $payload['rows']),
                'widths' => [22, 20, 16, 12, 12, 12, 12, 12, 14, 14, 10, 10, 20, 20],
            ],
        ]);

        $filename = 'catering-company-'.$company->public_id.'-settlements-'.now()->format('YmdHis').'.xlsx';

        return response()->streamDownload(function () use ($xlsx): void {
            echo $xlsx;
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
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

        return array_filter($filters, fn ($v) => $v !== null && $v !== '');
    }

    private function resolveCampusId(string $publicId): int
    {
        $campus = Campus::query()->where('public_id', $publicId)->first();
        if ($campus === null) {
            throw ValidationException::withMessages(['campus_id' => ['校区不存在']]);
        }

        return (int) $campus->id;
    }

    private function resolveStore(string $publicId): Store
    {
        $store = Store::query()->where('public_id', $publicId)->first();
        if ($store === null) {
            throw ValidationException::withMessages(['store_id' => ['档口门店不存在']]);
        }

        return $store;
    }
}
