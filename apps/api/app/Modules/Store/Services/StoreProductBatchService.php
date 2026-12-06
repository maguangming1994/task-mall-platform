<?php

namespace App\Modules\Store\Services;

use App\Modules\Store\Models\Store;
use App\Modules\Store\Models\StoreProduct;
use App\Modules\Store\Models\StoreProductSku;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StoreProductBatchService
{
    /**
     * @param  array<int,string>  $productIds
     * @param  array<string,mixed>  $payload
     * @return array{updated_count:int,updated_sku_count:int,operation:string}
     */
    public function apply(Store $store, array $productIds, array $payload): array
    {
        $ids = array_values(array_unique(array_filter(array_map('strval', $productIds))));
        if ($ids === [] || count($ids) > 200) {
            throw ValidationException::withMessages(['product_ids' => ['请选择 1 至 200 个商品。']]);
        }

        $products = StoreProduct::query()
            ->where('store_id', $store->id)
            ->whereIn('public_id', $ids)
            ->with('skus')
            ->get();
        if ($products->count() !== count($ids)) {
            throw ValidationException::withMessages(['product_ids' => ['部分商品不属于当前门店，请刷新后重试。']]);
        }

        $operation = (string) ($payload['operation'] ?? '');
        $updatedSkuCount = 0;

        DB::transaction(function () use ($products, $operation, $payload, &$updatedSkuCount): void {
            /** @var StoreProduct $product */
            foreach ($products as $product) {
                if ($operation === 'add_toppings' || $operation === 'add_attributes') {
                    $field = $operation === 'add_toppings' ? 'toppings' : 'attributes';
                    $group = $this->normalizeGroup((array) ($payload['group'] ?? []));
                    $current = is_array($product->{$field}) ? $product->{$field} : [];
                    $merged = [];
                    $replaced = false;
                    foreach ($current as $existing) {
                        if (is_array($existing) && (string) ($existing['name'] ?? '') === $group['name']) {
                            $merged[] = $group;
                            $replaced = true;
                        } else {
                            $merged[] = $existing;
                        }
                    }
                    if (! $replaced) {
                        $merged[] = $group;
                    }
                    $product->update([$field => $merged, 'lock_version' => $product->lock_version + 1]);

                    continue;
                }

                if ($operation === 'update_price') {
                    $mode = (string) ($payload['price_mode'] ?? '');
                    $direction = (string) ($payload['price_direction'] ?? 'increase');
                    $value = (int) ($payload['price_value'] ?? 0);
                    if (! in_array($mode, ['set', 'delta', 'percent'], true) || $value < 0) {
                        throw ValidationException::withMessages(['price_value' => ['请填写有效的改价规则。']]);
                    }
                    if ($mode === 'percent' && $value > 1000) {
                        throw ValidationException::withMessages(['price_value' => ['百分比调整不能超过 1000%。']]);
                    }
                    foreach ($product->skus as $sku) {
                        /** @var StoreProductSku $sku */
                        $price = $this->newPrice((int) $sku->cash_amount, $mode, $direction, $value);
                        $sku->update(['cash_amount' => $price, 'lock_version' => $sku->lock_version + 1]);
                        $updatedSkuCount++;
                    }
                    $product->update(['lock_version' => $product->lock_version + 1]);

                    continue;
                }

                throw ValidationException::withMessages(['operation' => ['不支持的批量操作。']]);
            }
        });

        return [
            'updated_count' => $products->count(),
            'updated_sku_count' => $updatedSkuCount,
            'operation' => $operation,
        ];
    }

    /** @param array<string,mixed> $group */
    private function normalizeGroup(array $group): array
    {
        $name = trim((string) ($group['name'] ?? ''));
        if ($name === '') {
            throw ValidationException::withMessages(['group.name' => ['请填写分组名称，例如“加料”或“辣度”。']]);
        }
        $options = [];
        foreach ((array) ($group['options'] ?? []) as $option) {
            $optionName = trim((string) ($option['name'] ?? ''));
            if ($optionName === '') {
                continue;
            }
            $options[] = [
                'name' => mb_substr($optionName, 0, 40),
                'cash_amount' => max(0, (int) ($option['cash_amount'] ?? 0)),
            ];
        }
        if ($options === []) {
            throw ValidationException::withMessages(['group.options' => ['请至少填写一个选项。']]);
        }
        $selection = (string) ($group['selection'] ?? 'single');
        $min = max(0, (int) ($group['min'] ?? ($selection === 'multi' ? 0 : 1)));
        $rawMax = max(0, (int) ($group['max'] ?? 0));
        $max = $rawMax > 0 ? max($min, $rawMax) : max($min, count($options));

        return [
            'name' => mb_substr($name, 0, 40),
            'selection' => $selection === 'multi' ? 'multi' : 'single',
            'min' => $min,
            'max' => $max,
            'options' => $options,
        ];
    }

    private function newPrice(int $current, string $mode, string $direction, int $value): int
    {
        $price = match ($mode) {
            'set' => $value,
            'delta' => $direction === 'decrease' ? $current - $value : $current + $value,
            'percent' => $direction === 'decrease'
                ? (int) round($current * (100 - $value) / 100)
                : (int) round($current * (100 + $value) / 100),
            default => $current,
        };

        return max(1, min(10000000, $price));
    }
}
