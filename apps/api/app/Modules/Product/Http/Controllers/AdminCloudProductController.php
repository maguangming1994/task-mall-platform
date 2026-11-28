<?php

namespace App\Modules\Product\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Product\Models\CloudProduct;
use App\Modules\Product\Services\CloudProductService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminCloudProductController extends Controller
{
    public function index(Request $request, CloudProductService $service): JsonResponse
    {
        $status = trim((string) $request->query('status', ''));
        $keyword = trim((string) $request->query('keyword', ''));
        $page = max(1, (int) $request->query('page', 1));
        $size = min(100, max(1, (int) $request->query('page_size', 20)));

        $paginator = CloudProduct::query()
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($keyword !== '', fn ($query) => $query->where(function ($builder) use ($keyword): void {
                $builder->where('name', 'like', "%{$keyword}%")->orWhere('category', 'like', "%{$keyword}%");
            }))
            ->with('skus')
            ->orderByDesc('sort_weight')
            ->latest('id')
            ->paginate($size, ['*'], 'page', $page);

        return ApiResponse::success([
            'items' => $paginator->getCollection()->map(fn (CloudProduct $product): array => $service->present($product, false))->all(),
            'pagination' => [
                'page' => $paginator->currentPage(),
                'page_size' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function show(CloudProduct $cloudProduct, CloudProductService $service): JsonResponse
    {
        return ApiResponse::success($service->present($cloudProduct));
    }

    public function store(Request $request, CloudProductService $service, AuditLogger $audit): JsonResponse
    {
        /** @var AdminUser $admin */
        $admin = $request->user();
        $product = $service->create($admin, $this->definition($request));
        $data = $service->present($product);
        $audit->record($admin, 'cloud_product.create', 'cloud_product', $product->public_id, null, $data);

        return ApiResponse::success($data, 201, '云商品已保存。');
    }

    public function update(Request $request, CloudProduct $cloudProduct, CloudProductService $service, AuditLogger $audit): JsonResponse
    {
        /** @var AdminUser $admin */
        $admin = $request->user();
        $before = $service->present($cloudProduct);
        $version = (int) $request->input('version', 0);
        $product = $service->update($cloudProduct, $this->definition($request), $version);
        $after = $service->present($product);
        $audit->record($admin, 'cloud_product.update', 'cloud_product', $product->public_id, $before, $after);

        return ApiResponse::success($after, 200, '云商品已更新。');
    }

    public function status(Request $request, CloudProduct $cloudProduct, CloudProductService $service, AuditLogger $audit): JsonResponse
    {
        /** @var AdminUser $admin */
        $admin = $request->user();
        $data = $request->validate(['action' => ['required', 'in:publish,archive,draft']]);
        $before = $service->present($cloudProduct, false);
        $product = $service->transition($cloudProduct, $data['action']);
        $after = $service->present($product, false);
        $audit->record($admin, 'cloud_product.status', 'cloud_product', $product->public_id, $before, $after);

        $message = match ($data['action']) {
            'publish' => '云商品已发布，门店可导入。',
            'archive' => '云商品已归档。',
            default => '云商品已转为草稿。',
        };

        return ApiResponse::success($after, 200, $message);
    }

    /** @return array<string, mixed> */
    private function definition(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'subtitle' => ['sometimes', 'nullable', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'category' => ['sometimes', 'nullable', 'string', 'max:60'],
            'cover_url' => ['sometimes', 'nullable', 'url:http,https', 'max:1500'],
            'gallery_images' => ['sometimes', 'array', 'max:9'],
            'gallery_images.*' => ['url:http,https', 'max:1500'],
            'sort_weight' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            'status' => ['sometimes', 'in:draft,published,archived'],
            'version' => ['sometimes', 'integer', 'min:1'],
            'skus' => ['required', 'array', 'min:1', 'max:30'],
            'skus.*.id' => ['sometimes', 'nullable', 'string', 'size:26'],
            'skus.*.name' => ['required', 'string', 'max:160'],
            'skus.*.specs' => ['sometimes', 'array', 'max:10'],
            'skus.*.specs.*' => ['nullable', 'string', 'max:40'],
            'skus.*.image_url' => ['sometimes', 'nullable', 'url:http,https', 'max:1500'],
            'skus.*.fulfillment_type' => ['required', 'in:logistics,no_logistics'],
            'skus.*.weight_grams' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000'],
            'skus.*.suggested_cash_amount' => ['required', 'integer', 'min:1', 'max:10000000'],
            'skus.*.status' => ['sometimes', 'in:active,inactive'],
        ]);
    }
}
