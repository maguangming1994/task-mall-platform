<?php

namespace App\Modules\Store\Services;

use App\Modules\Store\Models\StoreProduct;
use Illuminate\Validation\ValidationException;

/**
 * 校验买家选择的属性/加料，并按商品配置重新计算加价。
 *
 * 选项分组结构：{name, selection:'single'|'multi', min, max, options:[{name, cash_amount}]}。
 * max = 0 表示不限数量（多选时按选项数量处理）。
 */
class StoreProductOptionService
{
    public const TYPE_ATTRIBUTE = 'attribute';

    public const TYPE_TOPPING = 'topping';

    /**
     * @param  array<int,array{name?:string,options?:array<int,string>}>  $attributes
     * @param  array<int,array{name?:string,options?:array<int,string>}>  $toppings
     * @return array{snapshot:array<int,array<string,mixed>>,amount:int,hash:string}
     */
    public function resolve(StoreProduct $product, array $attributes, array $toppings): array
    {
        $snapshot = [];
        $amount = 0;

        $snapshot = [
            ...$this->resolveGroups($product->attributes ?? [], $attributes, self::TYPE_ATTRIBUTE, $amount),
            ...$this->resolveGroups($product->toppings ?? [], $toppings, self::TYPE_TOPPING, $amount),
        ];

        return ['snapshot' => $snapshot, 'amount' => $amount, 'hash' => $this->hash($snapshot)];
    }

    /** @param array<int,array<string,mixed>> $snapshot */
    public function hash(array $snapshot): string
    {
        $canonical = collect($snapshot)
            ->map(fn (array $row): array => [(string) $row['type'], (string) $row['group_name'], (string) $row['option']])
            ->sortBy(fn (array $row): string => implode('|', $row))
            ->values()
            ->all();

        return hash('sha256', json_encode($canonical, JSON_UNESCAPED_UNICODE));
    }

    /** @param array<int,array<string,mixed>>|null $snapshot */
    public function text(?array $snapshot): string
    {
        if ($snapshot === null || $snapshot === []) {
            return '';
        }

        return collect($snapshot)
            ->groupBy('group_name')
            ->map(fn ($rows, $group): string => $group.'：'.collect($rows)->pluck('option')->implode('/'))
            ->implode('；');
    }

    /**
     * @param  array<int,array<string,mixed>>  $groups
     * @param  array<int,array{name?:string,options?:array<int,string>}>  $inputs
     * @return array<int,array<string,mixed>>
     */
    private function resolveGroups(array $groups, array $inputs, string $type, int &$amount): array
    {
        $selected = $this->normalizeInputs($inputs);
        $configured = [];
        $snapshot = [];

        foreach ($groups as $group) {
            if (! is_array($group) || trim((string) ($group['name'] ?? '')) === '') {
                continue;
            }
            $name = trim((string) $group['name']);
            $configured[$name] = true;
            $picked = $selected[$name] ?? [];
            $selection = ($group['selection'] ?? 'single') === 'multi' ? 'multi' : 'single';
            $min = max(0, (int) ($group['min'] ?? 0));
            $max = max(0, (int) ($group['max'] ?? 0));
            $options = collect($group['options'] ?? [])
                ->filter(fn ($option): bool => is_array($option) && trim((string) ($option['name'] ?? '')) !== '')
                ->keyBy(fn ($option): string => trim((string) $option['name']));

            // 没有有效选项的分组视为未配置，避免商品因导入残缺而永远无法下单
            if ($options->isEmpty()) {
                continue;
            }

            if ($selection === 'single' && count($picked) > 1) {
                throw ValidationException::withMessages(['items' => "{$name}只能选择一项。"]);
            }
            if (count($picked) < $min) {
                throw ValidationException::withMessages(['items' => $min === 1 ? "请选择{$name}。" : "{$name}至少选择 {$min} 项。"]);
            }
            if ($max > 0 && count($picked) > $max) {
                throw ValidationException::withMessages(['items' => "{$name}最多选择 {$max} 项。"]);
            }

            foreach ($picked as $optionName) {
                $option = $options->get($optionName);
                if ($option === null) {
                    throw ValidationException::withMessages(['items' => "{$name}不包含选项 {$optionName}。"]);
                }
                $cashAmount = max(0, (int) ($option['cash_amount'] ?? 0));
                $amount += $cashAmount;
                $snapshot[] = [
                    'type' => $type,
                    'group_name' => $name,
                    'selection' => $selection,
                    'option' => $optionName,
                    'cash_amount' => $cashAmount,
                ];
            }
        }

        foreach (array_keys($selected) as $name) {
            if (! isset($configured[$name])) {
                throw ValidationException::withMessages(['items' => "商品不包含{$name}分组。"]);
            }
        }

        return $snapshot;
    }

    /**
     * @param  array<int,array{name?:string,options?:array<int,string>}>  $inputs
     * @return array<string,array<int,string>>
     */
    private function normalizeInputs(array $inputs): array
    {
        $normalized = [];
        foreach ($inputs as $input) {
            if (! is_array($input)) {
                continue;
            }
            $name = trim((string) ($input['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            foreach ((array) ($input['options'] ?? []) as $option) {
                if (! is_string($option)) {
                    continue;
                }
                $option = trim($option);
                if ($option === '') {
                    continue;
                }
                $normalized[$name][] = $option;
            }
        }
        foreach ($normalized as $name => $options) {
            $normalized[$name] = array_values(array_unique($options));
        }

        return $normalized;
    }
}
