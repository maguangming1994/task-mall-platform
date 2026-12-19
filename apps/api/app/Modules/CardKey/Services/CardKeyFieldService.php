<?php

namespace App\Modules\CardKey\Services;

use App\Modules\CardKey\Models\CardKeyFieldTemplate;
use App\Modules\CardKey\Support\CardKeyScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * SKU 级卡密字段配置：导入表头即字段名，敏感字段默认脱敏展示。
 */
class CardKeyFieldService
{
    /** 未配置字段时的默认交付结构。 */
    public const DEFAULT_FIELDS = [
        ['field_key' => '账号', 'field_label' => '账号', 'is_sensitive' => false, 'include_in_copy_all' => true],
        ['field_key' => '密码', 'field_label' => '密码', 'is_sensitive' => true, 'include_in_copy_all' => true],
        ['field_key' => '到期时间', 'field_label' => '到期时间', 'is_sensitive' => false, 'include_in_copy_all' => true],
    ];

    /**
     * @return array<int,array{field_key:string,field_label:string,is_sensitive:bool,include_in_copy_all:bool}>
     */
    public function fields(CardKeyScope $scope): array
    {
        $rows = $this->query($scope)->get();
        if ($rows->isEmpty()) {
            return self::DEFAULT_FIELDS;
        }

        return $rows->map(fn (CardKeyFieldTemplate $field): array => [
            'field_key' => $field->field_key,
            'field_label' => $field->field_label,
            'is_sensitive' => (bool) $field->is_sensitive,
            'include_in_copy_all' => (bool) $field->include_in_copy_all,
        ])->all();
    }

    /**
     * 用导入表头同步字段：已有字段保留敏感标记与顺序，新表头追加到末尾。
     *
     * @param  array<int,string>  $headers
     * @return array<int,array{field_key:string,field_label:string,is_sensitive:bool,include_in_copy_all:bool}>
     */
    public function syncFromHeaders(CardKeyScope $scope, array $headers): array
    {
        $existing = $this->query($scope)->get()->keyBy('field_key');
        $sort = (int) ($existing->max('sort_order') ?? -1);
        foreach ($headers as $header) {
            $header = $this->normalizeKey($header);
            if ($header === '') {
                continue;
            }
            if ($existing->has($header)) {
                continue;
            }
            $sort++;
            CardKeyFieldTemplate::query()->create([
                'owner_type' => $scope->ownerType,
                'store_id' => $scope->storeId,
                'product_sku_id' => $scope->productSkuId,
                'store_product_sku_id' => $scope->storeProductSkuId,
                'field_key' => $header,
                'field_label' => $header,
                'is_sensitive' => $this->guessSensitive($header),
                'include_in_copy_all' => true,
                'sort_order' => $sort,
            ]);
        }

        return $this->fields($scope);
    }

    /**
     * 后台显式保存字段配置。
     *
     * @param  array<int,array{field_key:string,field_label?:string,is_sensitive?:bool,include_in_copy_all?:bool}>  $fields
     * @return array<int,array{field_key:string,field_label:string,is_sensitive:bool,include_in_copy_all:bool}>
     */
    public function replace(CardKeyScope $scope, array $fields): array
    {
        $normalized = [];
        foreach (array_values($fields) as $index => $field) {
            $key = $this->normalizeKey((string) ($field['field_key'] ?? ''));
            if ($key === '') {
                throw ValidationException::withMessages(['fields' => '字段名不能为空。']);
            }
            if (isset($normalized[$key])) {
                throw ValidationException::withMessages(['fields' => '字段名「'.$key.'」重复。']);
            }
            $normalized[$key] = [
                'key' => $key,
                'label' => $this->normalizeKey((string) ($field['field_label'] ?? $key)) ?: $key,
                'sensitive' => (bool) ($field['is_sensitive'] ?? $this->guessSensitive($key)),
                'copy_all' => (bool) ($field['include_in_copy_all'] ?? true),
                'sort' => $index,
            ];
        }

        return DB::transaction(function () use ($scope, $normalized): array {
            $this->query($scope)->delete();
            foreach ($normalized as $row) {
                CardKeyFieldTemplate::query()->create([
                    'owner_type' => $scope->ownerType,
                    'store_id' => $scope->storeId,
                    'product_sku_id' => $scope->productSkuId,
                    'store_product_sku_id' => $scope->storeProductSkuId,
                    'field_key' => $row['key'],
                    'field_label' => $row['label'],
                    'is_sensitive' => $row['sensitive'],
                    'include_in_copy_all' => $row['copy_all'],
                    'sort_order' => $row['sort'],
                ]);
            }

            return $this->fields($scope);
        });
    }

    public function normalizeKey(string $key): string
    {
        $key = trim(str_replace(["\r", "\n", '{', '}'], '', $key));

        return mb_substr($key, 0, 40);
    }

    /** 密码、密钥、验证码等字段默认标记为敏感。 */
    private function guessSensitive(string $key): bool
    {
        return (bool) preg_match('/密码|口令|密钥|secret|password|token|验证码|卡号/i', $key);
    }

    private function query(CardKeyScope $scope): Builder
    {
        return CardKeyFieldTemplate::query()
            ->where(function (Builder $query) use ($scope): void {
                if ($scope->storeProductSkuId !== null) {
                    $query->where('store_product_sku_id', $scope->storeProductSkuId);

                    return;
                }
                $query->where('product_sku_id', $scope->productSkuId);
            })
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    /** @return Collection<int,CardKeyFieldTemplate> */
    public function rows(CardKeyScope $scope): Collection
    {
        return $this->query($scope)->get();
    }
}
