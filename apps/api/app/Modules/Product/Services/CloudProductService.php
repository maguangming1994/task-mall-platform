<?php

namespace App\Modules\Product\Services;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Product\Models\CloudProduct;
use App\Modules\Product\Models\CloudProductSku;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CloudProductService
{
    /** @return array<string, mixed> */
    public function present(CloudProduct $product, bool $detail = true): array
    {
        $product->loadMissing('skus');

        return [
            'id' => $product->public_id,
            'name' => $product->name,
            'subtitle' => $product->subtitle,
            'description' => $detail ? $product->description : null,
            'category' => $product->category,
            'cover_url' => $product->cover_url,
            'gallery_images' => $product->gallery_images ?? [],
            'status' => $product->status,
            'sort_weight' => (int) $product->sort_weight,
            'version' => (int) $product->lock_version,
            'published_at' => $product->published_at?->toIso8601String(),
            'archived_at' => $product->archived_at?->toIso8601String(),
            'created_at' => $product->created_at?->toIso8601String(),
            'updated_at' => $product->updated_at?->toIso8601String(),
            'skus' => $product->skus->map(fn (CloudProductSku $sku): array => $this->presentSku($sku))->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function presentSku(CloudProductSku $sku): array
    {
        return [
            'id' => $sku->public_id,
            'name' => $sku->name,
            'specs' => $sku->specs ?? [],
            'image_url' => $sku->image_url,
            'fulfillment_type' => $sku->fulfillment_type,
            'weight_grams' => $sku->weight_grams,
            'suggested_cash_amount' => (int) $sku->suggested_cash_amount,
            'status' => $sku->status,
        ];
    }

    /** @param array<string, mixed> $data */
    public function create(AdminUser $admin, array $data): CloudProduct
    {
        $this->validateDefinition($data);

        return DB::transaction(function () use ($admin, $data): CloudProduct {
            $product = CloudProduct::query()->create([
                'name' => trim((string) $data['name']),
                'subtitle' => $data['subtitle'] ?? null,
                'description' => $data['description'] ?? null,
                'category' => $data['category'] ?? null,
                'cover_url' => $data['cover_url'] ?? null,
                'gallery_images' => array_values($data['gallery_images'] ?? []),
                'sort_weight' => (int) ($data['sort_weight'] ?? 0),
                'status' => CloudProduct::STATUS_DRAFT,
                'created_by_admin_id' => $admin->id,
            ]);
            $this->syncSkus($product, $data['skus'] ?? []);
            if (($data['status'] ?? null) === CloudProduct::STATUS_PUBLISHED) {
                $this->transition($product, 'publish');
            }

            return $product->fresh('skus');
        });
    }

    /** @param array<string, mixed> $data */
    public function update(CloudProduct $product, array $data, int $expectedVersion): CloudProduct
    {
        $this->validateDefinition($data);

        return DB::transaction(function () use ($product, $data, $expectedVersion): CloudProduct {
            $locked = CloudProduct::query()->lockForUpdate()->findOrFail($product->id);
            if ((int) $locked->lock_version !== $expectedVersion) {
                throw ValidationException::withMessages(['version' => ['云商品已被其他管理员修改，请刷新后重试。']]);
            }
            $locked->update([
                'name' => trim((string) $data['name']),
                'subtitle' => $data['subtitle'] ?? null,
                'description' => $data['description'] ?? null,
                'category' => $data['category'] ?? null,
                'cover_url' => $data['cover_url'] ?? null,
                'gallery_images' => array_values($data['gallery_images'] ?? []),
                'sort_weight' => (int) ($data['sort_weight'] ?? 0),
                'lock_version' => $locked->lock_version + 1,
            ]);
            $this->syncSkus($locked, $data['skus'] ?? []);
            $status = $data['status'] ?? null;
            if ($status === CloudProduct::STATUS_PUBLISHED) {
                $this->transition($locked, 'publish');
            } elseif ($status === CloudProduct::STATUS_ARCHIVED) {
                $this->transition($locked, 'archive');
            } elseif ($status === CloudProduct::STATUS_DRAFT) {
                $this->transition($locked, 'draft');
            }

            return $locked->fresh('skus');
        });
    }

    public function transition(CloudProduct $product, string $action): CloudProduct
    {
        return DB::transaction(function () use ($product, $action): CloudProduct {
            $locked = CloudProduct::query()->lockForUpdate()->findOrFail($product->id);
            if ($action === 'publish') {
                $activeSkus = $locked->skus()->where('status', 'active')->count();
                if ($activeSkus === 0) {
                    throw ValidationException::withMessages(['skus' => ['至少需要一个上架中的规格才能发布云商品。']]);
                }
                $locked->update([
                    'status' => CloudProduct::STATUS_PUBLISHED,
                    'published_at' => $locked->published_at ?? now(),
                    'archived_at' => null,
                    'lock_version' => $locked->lock_version + 1,
                ]);
            } elseif ($action === 'archive') {
                $locked->update([
                    'status' => CloudProduct::STATUS_ARCHIVED,
                    'archived_at' => now(),
                    'lock_version' => $locked->lock_version + 1,
                ]);
            } elseif ($action === 'draft') {
                $locked->update([
                    'status' => CloudProduct::STATUS_DRAFT,
                    'archived_at' => null,
                    'lock_version' => $locked->lock_version + 1,
                ]);
            } else {
                throw ValidationException::withMessages(['action' => ['不支持的云商品状态操作。']]);
            }

            return $locked->fresh('skus');
        });
    }

    /** @param array<int, array<string, mixed>> $skus */
    private function syncSkus(CloudProduct $product, array $skus): void
    {
        if ($skus === []) {
            throw ValidationException::withMessages(['skus' => ['云商品至少需要一个规格。']]);
        }
        $existing = $product->skus()->get()->keyBy('public_id');
        $kept = [];
        foreach (array_values($skus) as $index => $input) {
            $id = (string) ($input['id'] ?? '');
            $sku = $id !== '' ? $existing->get($id) : null;
            if ($id !== '' && $sku === null) {
                throw ValidationException::withMessages(['skus' => ['包含不属于当前云商品的规格。']]);
            }
            $attributes = [
                'name' => trim((string) $input['name']),
                'specs' => (array) ($input['specs'] ?? []),
                'image_url' => $input['image_url'] ?? null,
                'fulfillment_type' => (string) ($input['fulfillment_type'] ?? 'logistics'),
                'weight_grams' => isset($input['weight_grams']) ? (int) $input['weight_grams'] : null,
                'suggested_cash_amount' => (int) ($input['suggested_cash_amount'] ?? 0),
                'status' => (string) ($input['status'] ?? 'active'),
                'sort_order' => $index,
            ];
            if ($sku === null) {
                $sku = $product->skus()->create($attributes);
            } else {
                $sku->update($attributes);
            }
            $kept[] = $sku->id;
        }
        // 移除的规格保留历史但不再参与发布与导入。
        $product->skus()->whereNotIn('id', $kept)->update(['status' => 'inactive']);
    }

    /** @param array<string, mixed> $data */
    private function validateDefinition(array $data): void
    {
        if (trim((string) ($data['name'] ?? '')) === '') {
            throw ValidationException::withMessages(['name' => ['请填写云商品名称。']]);
        }
        if (mb_strlen((string) $data['name']) > 160) {
            throw ValidationException::withMessages(['name' => ['云商品名称不能超过 160 个字。']]);
        }
        if (mb_strlen((string) ($data['description'] ?? '')) > 20000) {
            throw ValidationException::withMessages(['description' => ['云商品详情过长。']]);
        }
        if (count($data['gallery_images'] ?? []) > 9) {
            throw ValidationException::withMessages(['gallery_images' => ['云商品图片最多 9 张。']]);
        }
        $skus = array_values($data['skus'] ?? []);
        if (count($skus) > 30) {
            throw ValidationException::withMessages(['skus' => ['单个云商品最多 30 个规格。']]);
        }
        foreach ($skus as $index => $sku) {
            $position = $index + 1;
            if (trim((string) ($sku['name'] ?? '')) === '') {
                throw ValidationException::withMessages(['skus' => ["第 {$position} 个规格缺少名称。"]]);
            }
            $amount = (int) ($sku['suggested_cash_amount'] ?? 0);
            if ($amount < 1 || $amount > 10000000) {
                throw ValidationException::withMessages(['skus' => ["第 {$position} 个规格的建议售价需在 0.01 至 100000 元之间。"]]);
            }
            if (! in_array((string) ($sku['fulfillment_type'] ?? 'logistics'), ['logistics', 'no_logistics'], true)) {
                throw ValidationException::withMessages(['skus' => ["第 {$position} 个规格的交付方式无效。"]]);
            }
            if (count((array) ($sku['specs'] ?? [])) > 10) {
                throw ValidationException::withMessages(['skus' => ["第 {$position} 个规格的属性最多 10 项。"]]);
            }
        }
    }
}
