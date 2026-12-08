<?php

namespace App\Modules\Store\Services;

use App\Common\Support\XlsxSpreadsheet;
use App\Models\User;
use App\Modules\Store\Models\Store;
use App\Modules\Store\Models\StoreCategory;
use App\Modules\Store\Models\StoreProduct;
use App\Modules\Store\Models\StoreProductSku;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * 门店商品表格导入：模板与美团/饿了么商品表保持同一列结构，兼容商品规格、属性、加料文本。
 */
class StoreProductImportService
{
    public const HEADERS = [
        '商品名称', '所属分类', '单位(份)', '价格(元)', '打包费(元)', '标签', '总库存', '已卖出',
        '商品图片路径', '排序', '商品详情', '商品规格', '商品属性', '编号', '商品类型', '店内价格',
        '商品简单描述', '商品原价', '超级会员价格', '采购价', '商品加料', '商品重量(克)', '商品加价', '是否热销',
    ];

    private const WIDTHS = [20, 18, 10, 10, 12, 18, 16, 10, 30, 12, 44, 32, 36, 16, 10, 14, 24, 12, 14, 10, 32, 12, 10, 10];

    public function __construct(private readonly StoreCatalogService $catalog) {}

    public function template(): string
    {
        return XlsxSpreadsheet::write([
            ['name' => '商品导入', 'rows' => [self::HEADERS], 'widths' => self::WIDTHS],
            ['name' => '填写示例', 'rows' => [self::HEADERS, $this->exampleRow()], 'widths' => self::WIDTHS],
            ['name' => '填写说明', 'rows' => $this->instructions(), 'widths' => [24, 10, 90]],
        ]);
    }

    /** CSV 模板：单表结构，只保留表头与示例行，规格/属性/加料仍按单元格文本换行填写。 */
    public function templateCsv(): string
    {
        return XlsxSpreadsheet::writeCsv([self::HEADERS, $this->exampleRow()]);
    }

    /** @return array<int,string> */
    private function exampleRow(): array
    {
        return [
            '西红柿炒鸡蛋（示例）', '特色菜', '盘', '10', '0', '新品', '100', '2',
            'https://example.com/product.jpg', '10',
            '西红柿炒鸡蛋是一道常见的家常菜，口感鲜嫩、酸甜适口。',
            "规格名称:规格\n选项名称:标准份|外卖价格:10|店内价格:10|超级会员价格:8",
            "属性名称:辣度|选择:单选|最少选择:1|最多选择:1\n选项名称:不辣|店内价格:0\n选项名称:微辣|店内价格:0",
            'SP001', '3', '10', '西红柿炒鸡蛋', '12', '8', '6',
            "加料名称:加料|选择:多选|最少选择:0|最多选择:3\n选项名称:加蛋|店内价格:2\n选项名称:加饭|店内价格:1",
            '400', '0', '是',
        ];
    }

    /**
     * @return array{created_count:int,updated_count:int,failed_count:int,errors:array<int,array{row:int,message:string}>,items:array<int,array{id:string,name:string,action:string}>}
     */
    public function import(Store $store, User $actor, UploadedFile $file, ?int $campusId, bool $publish = false): array
    {
        $rows = XlsxSpreadsheet::read($file);
        if ($rows === []) {
            throw ValidationException::withMessages(['file' => ['表格中没有可导入的数据，请按模板填写后重试。']]);
        }
        $headers = array_keys($rows[0]);
        $hasName = collect($headers)->contains(fn (string $header): bool => str_starts_with($header, '商品名称'));
        $hasPrice = collect($headers)->contains(fn (string $header): bool => str_starts_with($header, '价格') || str_starts_with($header, '店内价格'));
        if (! $hasName || ! $hasPrice) {
            throw ValidationException::withMessages(['file' => ['模板缺少“商品名称”或“价格”列，请下载最新模板填写。']]);
        }
        if (count($rows) > 500) {
            throw ValidationException::withMessages(['file' => ['单次最多导入 500 个商品，请分批导入。']]);
        }

        $created = [];
        $updated = [];
        $items = [];
        $errors = [];
        foreach ($rows as $index => $row) {
            $rowNumber = (int) ($row['_row'] ?? $index + 2);
            try {
                [$product, $action] = DB::transaction(fn (): array => $this->upsertProduct($store, $actor, $row, $campusId, $publish));
                $item = ['id' => $product->public_id, 'name' => $product->name, 'action' => $action];
                $items[] = $item;
                if ($action === 'updated') {
                    $updated[] = $item;
                } else {
                    $created[] = $item;
                }
            } catch (ValidationException $exception) {
                $errors[] = ['row' => $rowNumber, 'message' => (string) (collect($exception->errors())->flatten()->first() ?: '数据校验失败。')];
            } catch (Throwable $exception) {
                report($exception);
                $errors[] = ['row' => $rowNumber, 'message' => '导入失败：'.$exception->getMessage()];
            }
        }

        return [
            'created_count' => count($created),
            'updated_count' => count($updated),
            'failed_count' => count($errors),
            'errors' => $errors,
            'items' => $items,
        ];
    }

    /**
     * 编号命中门店内已有商品时更新该商品，否则新建。
     *
     * @param  array<string,string>  $row
     * @return array{0:StoreProduct,1:string}
     */
    private function upsertProduct(Store $store, User $actor, array $row, ?int $campusId, bool $publish): array
    {
        $code = $this->nullableText($this->value($row, ['编号', '商品编号']), 80);
        if ($code !== null) {
            $matches = StoreProduct::query()
                ->where('store_id', $store->id)
                ->where('external_code', $code)
                ->limit(2)
                ->get();
            if ($matches->count() > 1) {
                throw ValidationException::withMessages(['external_code' => ["编号“{$code}”匹配到多个商品，请先清理重复编号。"]]);
            }
            if ($matches->isNotEmpty()) {
                return [$this->updateProduct($matches->first(), $store, $actor, $row, $code, $campusId, $publish), 'updated'];
            }
        }

        return [$this->createProduct($store, $actor, $row, $code, $campusId, $publish), 'created'];
    }

    /** @param array<string,string> $row */
    private function updateProduct(StoreProduct $product, Store $store, User $actor, array $row, ?string $code, ?int $campusId, bool $publish): StoreProduct
    {
        $name = mb_substr(trim($this->value($row, ['商品名称'])), 0, 160);
        if ($name === '') {
            throw ValidationException::withMessages(['name' => ['商品名称不能为空。']]);
        }
        $basePrice = $this->money($this->value($row, ['店内价格']));
        if ($basePrice === null || $basePrice < 1) {
            $basePrice = $this->money($this->value($row, ['价格(元)', '价格（元）', '价格']));
        }
        if ($basePrice === null || $basePrice < 1) {
            throw ValidationException::withMessages(['price' => ['请填写大于 0 的价格或店内价格。']]);
        }

        $specText = $this->value($row, ['商品规格']);
        $skuInputs = $this->buildSkus(
            $this->parseOptionGroups($specText),
            $basePrice,
            $this->integer($this->value($row, ['商品重量'])),
            $this->integer($this->value($row, ['总库存'])),
        );
        $activeSkus = $product->skus()->where('status', 'active')->orderBy('sort_order')->get();
        if ($specText === '' && $activeSkus->count() > 1) {
            // 多规格商品未填写规格列时保留原规格与价格，避免误删规格
            $skuInputs = $activeSkus->map(fn (StoreProductSku $sku): array => [
                'id' => $sku->public_id,
                'name' => $sku->name,
                'specs' => $sku->specs ?? [],
                'image_url' => $sku->image_url,
                'fulfillment_type' => $sku->fulfillment_type,
                'weight_grams' => $sku->weight_grams,
                'cash_amount' => (int) $sku->cash_amount,
                'limit_per_order' => $sku->limit_per_order,
                'status' => $sku->status,
            ])->all();
        } else {
            $existingByName = $activeSkus->keyBy('name');
            $skuInputs = array_map(function (array $sku) use ($existingByName): array {
                $match = $existingByName->get($sku['name']);
                if ($match !== null) {
                    $sku['id'] = $match->public_id;
                }

                return $sku;
            }, $skuInputs);
        }

        $tagsRaw = $this->value($row, ['标签']);
        $tags = $this->tags($tagsRaw);
        $image = trim($this->value($row, ['商品图片路径']));
        $cover = preg_match('/^https?:\/\//i', $image) === 1 ? $image : null;
        $category = $this->resolveCategory($store, $this->value($row, ['所属分类']));
        $unit = mb_substr(trim($this->value($row, ['单位'])), 0, 20);
        $hotRaw = trim($this->value($row, ['是否热销']));

        $data = [
            'name' => $name,
            'subtitle' => $this->nullableText($this->value($row, ['商品简单描述']), 255) ?? $product->subtitle,
            'description' => $this->nullableText($this->value($row, ['商品详情']), 20000) ?? $product->description,
            'cover_url' => $cover ?? $product->cover_url,
            'gallery_images' => $cover !== null ? [$cover] : ($product->gallery_images ?? []),
            'category_id' => $category?->public_id ?? $product->category?->public_id,
            'skus' => $skuInputs,
        ];
        if ($publish) {
            $data['status'] = StoreProduct::STATUS_ON_SALE;
        }
        $updated = $this->catalog->update($product, $actor, $data, (int) $product->lock_version, $campusId);

        $extra = ['external_code' => $code, 'lock_version' => $updated->lock_version + 1];
        if ($unit !== '') {
            $extra['unit'] = $unit;
        }
        $packageFee = $this->money($this->value($row, ['打包费', '餐盒费']));
        if ($packageFee !== null) {
            $extra['package_fee_amount'] = $packageFee;
        }
        if ($tagsRaw !== '') {
            $extra['tags'] = $tags;
        }
        $attributeText = $this->value($row, ['商品属性']);
        if ($attributeText !== '') {
            $extra['attributes'] = $this->optionGroupsToJson($this->parseOptionGroups($attributeText));
        }
        $toppingText = $this->value($row, ['商品加料']);
        if ($toppingText !== '') {
            $extra['toppings'] = $this->optionGroupsToJson($this->parseOptionGroups($toppingText));
        }
        $productTypeText = trim($this->value($row, ['商品类型']));
        if ($productTypeText !== '') {
            $extra['product_type'] = $this->productType($productTypeText);
        }
        foreach (['商品原价' => 'original_price_amount', '超级会员价格' => 'member_price_amount', '采购价' => 'purchase_price_amount', '商品加价' => 'markup_amount'] as $column => $field) {
            $amount = $this->money($this->value($row, [$column]));
            if ($amount !== null) {
                $extra[$field] = $amount;
            }
        }
        if ($hotRaw !== '' || $tagsRaw !== '') {
            $extra['is_hot'] = $this->boolean($hotRaw) || in_array('热销', $tags, true);
        }
        $sort = $this->integer($this->value($row, ['排序']));
        if ($sort !== null) {
            $extra['sort_weight'] = $sort;
        }
        $sold = $this->integer($this->value($row, ['已卖出']));
        if ($sold !== null) {
            $extra['sold_count'] = max(0, $sold);
        }
        $updated->update($extra);

        return $updated->fresh(['store', 'category', 'skus.inventories']);
    }

    /** @param array<string,string> $row */
    private function createProduct(Store $store, User $actor, array $row, ?string $code, ?int $campusId, bool $publish): StoreProduct
    {
        $name = mb_substr(trim($this->value($row, ['商品名称'])), 0, 160);
        if ($name === '') {
            throw ValidationException::withMessages(['name' => ['商品名称不能为空。']]);
        }

        $basePrice = $this->money($this->value($row, ['店内价格']));
        if ($basePrice === null || $basePrice < 1) {
            $basePrice = $this->money($this->value($row, ['价格(元)', '价格（元）', '价格']));
        }
        if ($basePrice === null || $basePrice < 1) {
            throw ValidationException::withMessages(['price' => ['请填写大于 0 的价格或店内价格。']]);
        }

        $specGroups = $this->parseOptionGroups($this->value($row, ['商品规格']));
        $skus = $this->buildSkus($specGroups, $basePrice, $this->integer($this->value($row, ['商品重量'])), $this->integer($this->value($row, ['总库存'])));
        if ($skus === []) {
            throw ValidationException::withMessages(['skus' => ['没有解析到有效的商品规格。']]);
        }

        $tags = $this->tags($this->value($row, ['标签']));
        $image = trim($this->value($row, ['商品图片路径']));
        $cover = preg_match('/^https?:\/\//i', $image) === 1 ? $image : null;
        $category = $this->resolveCategory($store, $this->value($row, ['所属分类']));
        $hot = $this->boolean($this->value($row, ['是否热销'])) || in_array('热销', $tags, true);
        $unit = mb_substr(trim($this->value($row, ['单位'])), 0, 20);

        $data = [
            'name' => $name,
            'subtitle' => $this->nullableText($this->value($row, ['商品简单描述']), 255),
            'description' => $this->nullableText($this->value($row, ['商品详情']), 20000),
            'cover_url' => $cover,
            'gallery_images' => $cover === null ? [] : [$cover],
            'category_id' => $category?->public_id,
            'status' => StoreProduct::STATUS_DRAFT,
            'distribution_l1_bps' => 0,
            'distribution_l2_bps' => 0,
            'skus' => $skus,
        ];

        $product = $this->catalog->create($store, $actor, $data, $campusId);
        $product->update([
            'unit' => $unit !== '' ? $unit : null,
            'package_fee_amount' => $this->money($this->value($row, ['打包费', '餐盒费'])) ?? 0,
            'tags' => $tags,
            'attributes' => $this->optionGroupsToJson($this->parseOptionGroups($this->value($row, ['商品属性']))),
            'toppings' => $this->optionGroupsToJson($this->parseOptionGroups($this->value($row, ['商品加料']))),
            'product_type' => $this->productType($this->value($row, ['商品类型'])),
            'external_code' => $code,
            'original_price_amount' => $this->money($this->value($row, ['商品原价'])),
            'member_price_amount' => $this->money($this->value($row, ['超级会员价格'])),
            'purchase_price_amount' => $this->money($this->value($row, ['采购价'])),
            'markup_amount' => $this->money($this->value($row, ['商品加价'])) ?? 0,
            'is_hot' => $hot,
            'sort_weight' => $this->integer($this->value($row, ['排序'])) ?? 0,
            'sold_count' => max(0, $this->integer($this->value($row, ['已卖出'])) ?? 0),
        ]);

        if ($publish) {
            $this->catalog->transition($product, 'publish', null, $actor);
        }

        return $product->fresh(['store', 'category', 'skus.inventories']);
    }

    /**
     * 解析“规格/属性/加料”文本。
     *
     * 规格名称:规格
     * 选项名称:中杯|外卖价格:17|店内价格:17
     * 选项名称:大杯|外卖价格:22|店内价格:22
     *
     * @return array<int,array{name:string,selection:string,min:int,max:int,options:array<int,array{name:string,cash_amount:int}>}>
     */
    private function parseOptionGroups(string $text): array
    {
        $text = str_replace(["\r\n", "\r"], "\n", trim($text));
        if ($text === '') {
            return [];
        }

        $groups = [];
        $current = null;
        foreach (explode("\n", $text) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (preg_match('/^(?:规格名称|属性名称|加料名称)\s*[:：]\s*(.*)$/u', $line, $match) === 1) {
                $parts = explode('|', $match[1]);
                $groups[] = $this->newGroup(trim((string) array_shift($parts)));
                $current = array_key_last($groups);
                foreach ($parts as $part) {
                    $this->applyGroupAttribute($groups[$current], $part);
                }

                continue;
            }
            if (preg_match('/^选项名称\s*[:：]\s*(.*)$/u', $line, $match) === 1) {
                if ($current === null) {
                    $groups[] = $this->newGroup('规格');
                    $current = array_key_last($groups);
                }
                $parts = explode('|', $match[1]);
                $optionName = trim((string) array_shift($parts));
                $price = null;
                foreach ($parts as $part) {
                    [$key, $value] = $this->splitPair($part);
                    if ($key === '' || $value === '') {
                        continue;
                    }
                    if (str_contains($key, '店内价格')) {
                        $price = $this->money($value);
                    } elseif ($price === null && str_contains($key, '外卖价格')) {
                        $price = $this->money($value);
                    }
                }
                if ($optionName !== '') {
                    $groups[$current]['options'][] = ['name' => mb_substr($optionName, 0, 40), 'cash_amount' => max(0, $price ?? 0)];
                }

                continue;
            }
            if ($current !== null && preg_match('/^(?:选择|最少选择|最多选择)\s*[:：]/u', $line) === 1) {
                foreach (explode('|', $line) as $part) {
                    $this->applyGroupAttribute($groups[$current], $part);
                }

                continue;
            }
            // 没有标准前缀时，按单个选项文本处理，例如“标准款”
            if ($current === null) {
                $groups[] = $this->newGroup('规格');
                $current = array_key_last($groups);
            }
            $groups[$current]['options'][] = ['name' => mb_substr($line, 0, 40), 'cash_amount' => 0];
        }

        return array_values(array_filter($groups, fn (array $group): bool => $group['options'] !== []));
    }

    /** @param array{name:string,selection:string,min:int,max:int,options:array<int,array{name:string,cash_amount:int}>} $group */
    private function applyGroupAttribute(array &$group, string $part): void
    {
        [$key, $value] = $this->splitPair($part);
        if ($key === '' || $value === '') {
            return;
        }
        if (str_contains($key, '最少选择')) {
            $group['min'] = max(0, (int) $value);
        } elseif (str_contains($key, '最多选择')) {
            $group['max'] = max(0, (int) $value);
        } elseif (str_contains($key, '选择')) {
            $group['selection'] = str_contains($value, '多') ? 'multi' : 'single';
        }
    }

    /** @return array{name:string,selection:string,min:int,max:int,options:array<int,array{name:string,cash_amount:int}>} */
    private function newGroup(string $name): array
    {
        return ['name' => $name !== '' ? mb_substr($name, 0, 40) : '规格', 'selection' => 'single', 'min' => 1, 'max' => 1, 'options' => []];
    }

    /**
     * @param  array<int,array{name:string,selection:string,min:int,max:int,options:array<int,array{name:string,cash_amount:int}>}>  $groups
     * @return array<int,array<string,mixed>>
     */
    private function buildSkus(array $groups, int $basePrice, ?int $weight, ?int $stock): array
    {
        if ($groups === []) {
            return [$this->sku('默认规格', [], $basePrice, $weight, $stock)];
        }

        if (count($groups) === 1) {
            $group = $groups[0];
            $skus = [];
            foreach ($group['options'] as $index => $option) {
                $specs = [$group['name'] => $option['name']];
                $price = $option['cash_amount'] > 0 ? $option['cash_amount'] : $basePrice;
                $skus[] = $this->sku($option['name'] !== '' ? $option['name'] : $group['name'].' '.($index + 1), $specs, $price, $weight, $stock);
            }

            return $skus;
        }

        $combinations = [[]];
        foreach ($groups as $group) {
            $next = [];
            foreach ($combinations as $combination) {
                foreach ($group['options'] as $option) {
                    $next[] = [...$combination, ['group' => $group['name'], 'option' => $option]];
                }
            }
            $combinations = $next;
            if (count($combinations) > 30) {
                throw ValidationException::withMessages(['skus' => ['规格组合超过 30 个，请精简规格选项后再导入。']]);
            }
        }

        $skus = [];
        foreach ($combinations as $combination) {
            $specs = [];
            $names = [];
            $price = 0;
            foreach ($combination as $item) {
                $specs[$item['group']] = $item['option']['name'];
                $names[] = $item['option']['name'];
                $price += (int) $item['option']['cash_amount'];
            }
            $skus[] = $this->sku(implode(' / ', array_filter($names)), $specs, $price > 0 ? $price : $basePrice, $weight, $stock);
        }

        return $skus;
    }

    /** @param array<string,string> $specs */
    private function sku(string $name, array $specs, int $price, ?int $weight, ?int $stock): array
    {
        $sku = [
            'name' => mb_substr($name !== '' ? $name : '默认规格', 0, 160),
            'specs' => $specs,
            'fulfillment_type' => 'logistics',
            'cash_amount' => max(1, $price),
            'status' => 'active',
        ];
        if ($weight !== null && $weight > 0) {
            $sku['weight_grams'] = min(100000, $weight);
        }
        if ($stock !== null && $stock >= 0) {
            $sku['stock_quantity'] = min(1000000, $stock);
        }

        return $sku;
    }

    private function resolveCategory(Store $store, string $raw): ?StoreCategory
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }
        $raw = preg_replace('/[（(].*$/u', '', $raw) ?? $raw;
        $raw = str_replace(['：', '/', '>', '＞'], ':', $raw);
        $segments = array_values(array_filter(array_map('trim', explode(':', $raw)), fn (string $value): bool => $value !== ''));
        $name = mb_substr((string) (end($segments) ?: $raw), 0, 40);
        if ($name === '') {
            return null;
        }

        return StoreCategory::query()->firstOrCreate(
            ['store_id' => $store->id, 'name' => $name],
            ['sort_order' => (int) StoreCategory::query()->where('store_id', $store->id)->max('sort_order') + 1],
        );
    }

    /**
     * @param  array<int,array{name:string,selection:string,min:int,max:int,options:array<int,array{name:string,cash_amount:int}>}>  $groups
     * @return array<int,array<string,mixed>>
     */
    private function optionGroupsToJson(array $groups): array
    {
        return array_map(fn (array $group): array => [
            'name' => $group['name'],
            'selection' => $group['selection'],
            'min' => $group['min'],
            'max' => $group['max'] > 0 ? max($group['min'], $group['max']) : max($group['min'], count($group['options'])),
            'options' => array_map(fn (array $option): array => [
                'name' => $option['name'],
                'cash_amount' => $option['cash_amount'],
            ], $group['options']),
        ], $groups);
    }

    /** @param array<string,string> $row */
    private function value(array $row, array $keywords): string
    {
        foreach ($row as $header => $value) {
            foreach ($keywords as $keyword) {
                if ($header === $keyword || str_starts_with($header, $keyword)) {
                    return trim((string) $value);
                }
            }
        }

        return '';
    }

    /** @return array{0:string,1:string} */
    private function splitPair(string $part): array
    {
        $pair = explode(':', str_replace('：', ':', $part), 2);

        return [trim($pair[0] ?? ''), trim($pair[1] ?? '')];
    }

    private function money(string $value): ?int
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        $number = preg_replace('/[^\d.\-]/u', '', $value);
        if ($number === '' || ! is_numeric($number)) {
            return null;
        }

        return (int) round((float) $number * 100);
    }

    private function integer(string $value): ?int
    {
        if (! preg_match('/-?\d+/', $value, $match)) {
            return null;
        }

        return (int) $match[0];
    }

    /** @return array<int,string> */
    private function tags(string $value): array
    {
        if ($value === '') {
            return [];
        }

        return array_values(array_filter(array_map('trim', preg_split('/[,，、;；|]+/u', $value) ?: []), fn (string $tag): bool => $tag !== ''));
    }

    private function boolean(string $value): bool
    {
        return in_array(mb_strtolower(trim($value)), ['是', 'true', '1', 'yes', 'y'], true);
    }

    private function productType(string $value): int
    {
        $type = $this->integer($value);

        return in_array($type, [1, 2, 3], true) ? $type : 3;
    }

    private function nullableText(string $value, int $limit): ?string
    {
        $value = trim($value);

        return $value === '' ? null : mb_substr($value, 0, $limit);
    }

    /** @return array<int,array<int,string>> */
    private function instructions(): array
    {
        return [
            ['列名', '是否必填', '填写说明'],
            ['商品名称', '必填', '商品展示名称，最多 160 字。'],
            ['所属分类', '选填', '填写门店直接分类名称，例如“特色菜”；多级分类用冒号分隔时会取最后一级。'],
            ['单位(份)', '选填', '例如：份、杯、盘。'],
            ['价格(元)', '必填', '商品基准价格，例如 17 或 17.50。'],
            ['打包费(元)', '选填', '每份商品收取的打包费，默认 0。'],
            ['标签', '选填', '多个标签用逗号分隔，例如：热销,新品,爆款。'],
            ['总库存', '选填', '填写 -1 表示不限库存（导入后按 0 处理，可在库存管理补货）；其他整数为当前校区库存。'],
            ['已卖出', '选填', '历史销量，默认 0。'],
            ['商品图片路径', '选填', 'http/https 图片地址，导入后作为商品封面。'],
            ['排序', '选填', '越大越靠前，默认 0。'],
            ['商品详情', '选填', '商品详细介绍。'],
            ['商品规格', '选填', '格式：规格名称:规格，换行后写选项名称:中杯|外卖价格:17|店内价格:17。不填则生成“默认规格”。'],
            ['商品属性', '选填', '格式：属性名称:温度|选择:单选|最少选择:1|最多选择:1，换行后写选项名称:标准冰|店内价格:0。'],
            ['编号', '选填', '同一门店内唯一的商品编号。填写已存在的编号时更新该商品；留空则新建商品。'],
            ['商品类型', '选填', '1=外卖，2=店内，3=店内加外卖，默认 3。'],
            ['店内价格', '选填', '优先作为规格价格；留空时使用“价格(元)”列。'],
            ['商品简单描述', '选填', '一句话卖点，最多 255 字。'],
            ['商品原价', '选填', '划线价，单位元。'],
            ['超级会员价格', '选填', '会员价，单位元。'],
            ['采购价', '选填', '门店采购成本，单位元。'],
            ['商品加料', '选填', '格式与商品属性一致，例如：加料名称:加料|选择:多选|最少选择:0|最多选择:3。'],
            ['商品重量(克)', '选填', '填写数字，应用到该商品所有规格。'],
            ['商品加价', '选填', '商品整体加价，单位元，默认 0。'],
            ['是否热销', '选填', '填写“是”或“否”。'],
            ['更新说明', '提示', '按编号更新已有商品时，留空的选填列不会覆盖原数据；“商品规格”留空时保留原规格，多规格商品需填写该列才能更新规格价格；“总库存”留空或 -1 表示不改库存，填写数字则覆盖当前校区库存。'],
        ];
    }
}
