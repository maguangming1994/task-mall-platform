<?php

namespace App\Modules\CardKey\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\CardKey\Models\CardKeyStock;
use App\Modules\Media\Models\MediaAsset;
use App\Modules\Product\Models\ProductSku;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 用户端「卡密专区」聚合入口：仅展示开启卡密交付且在售、有货的 SKU。
 */
class CardKeyZoneController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'keyword' => ['nullable', 'string', 'max:60'],
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $page = (int) ($data['page'] ?? 1);
        $size = (int) ($data['page_size'] ?? 20);

        $query = ProductSku::query()
            ->with(['product.category', 'purchaseOptions'])
            ->where('card_key_enabled', true)
            ->where('status', 'active')
            ->whereHas('product', fn ($query) => $query->where('status', 'on_sale'))
            // 售罄即停售：只在 SQL 层筛出平台池有货的 SKU，分页总数才与列表一致。
            ->whereIn('id', CardKeyStock::query()
                ->where('owner_type', CardKeyStock::OWNER_PLATFORM)
                ->where('available_count', '>', 0)
                ->select('product_sku_id'))
            ->when(! empty($data['keyword']), function ($query) use ($data): void {
                $keyword = '%'.$data['keyword'].'%';
                $query->where(fn ($inner) => $inner->where('name', 'like', $keyword)->orWhereHas('product', fn ($p) => $p->where('name', 'like', $keyword)));
            })
            ->orderBy('sort_order')
            ->orderBy('id');

        $total = (clone $query)->count();
        $skus = $query->forPage($page, $size)->get();
        $available = CardKeyStock::query()
            ->where('owner_type', CardKeyStock::OWNER_PLATFORM)
            ->whereIn('product_sku_id', $skus->pluck('id'))
            ->pluck('available_count', 'product_sku_id');

        $covers = MediaAsset::query()
            ->whereIn('public_id', $skus->pluck('product.cover_file_public_id')->filter()->all())
            ->where('status', 'active')
            ->pluck('public_url', 'public_id');

        $items = $skus
            ->map(function (ProductSku $sku) use ($available, $covers): array {
                $stock = (int) ($available[$sku->id] ?? 0);

                return [
                    'product_id' => $sku->product?->public_id,
                    'product_name' => $sku->product?->name,
                    'category_name' => $sku->product?->category?->name,
                    'cover_url' => $covers[$sku->product?->cover_file_public_id] ?? null,
                    'sku_id' => $sku->public_id,
                    'sku_name' => $sku->name,
                    'specs' => $sku->specs ?? [],
                    'image_file_public_id' => $sku->image_file_public_id,
                    'delivery_note' => $sku->card_key_delivery_note,
                    'available_count' => $stock,
                    'sold_out' => $stock <= 0,
                    'purchase_options' => $sku->purchaseOptions->where('enabled', true)->map(fn ($option): array => [
                        'purchase_mode' => $option->purchase_mode,
                        'cash_amount' => (int) $option->cash_amount,
                        'points' => (int) $option->points,
                    ])->values(),
                ];
            })
            // 售罄即停售：专区不展示无货卡密。
            ->reject(fn (array $item): bool => $item['sold_out'])
            ->values();

        return ApiResponse::success([
            'items' => $items,
            'pagination' => [
                'page' => $page,
                'page_size' => $size,
                'total' => $total,
                'has_more' => $page * $size < $total,
            ],
        ]);
    }
}
