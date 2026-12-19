<?php

namespace App\Modules\CardKey\Services;

use App\Modules\CardKey\Models\CardKeyStock;
use App\Modules\CardKey\Support\CardKeyScope;
use Illuminate\Support\Facades\DB;

class CardKeyStockService
{
    /** 按归属获取（或创建）卡密池。 */
    public function resolve(CardKeyScope $scope, ?string $name = null): CardKeyStock
    {
        $stock = CardKeyStock::query()->where('scope_key', $scope->scopeKey())->first();
        if ($stock !== null) {
            return $stock;
        }

        return CardKeyStock::query()->firstOrCreate(
            ['scope_key' => $scope->scopeKey()],
            [
                'owner_type' => $scope->ownerType,
                'store_id' => $scope->storeId,
                'product_sku_id' => $scope->productSkuId,
                'store_product_sku_id' => $scope->storeProductSkuId,
                'name' => $name === null ? '卡密池' : mb_substr($name, 0, 120),
                'status' => CardKeyStock::STATUS_ACTIVE,
            ],
        );
    }

    /** 池内可售数量。 */
    public function availableCount(CardKeyScope $scope): int
    {
        return (int) CardKeyStock::query()->where('scope_key', $scope->scopeKey())->value('available_count');
    }

    /** 可售总量：门店池优先，不足由平台公共池兜底。 */
    public function availableForSale(CardKeyScope $primary, ?CardKeyScope $fallback = null): int
    {
        $available = $this->availableCount($primary);

        return $fallback === null ? $available : $available + $this->availableCount($fallback);
    }

    public function imported(CardKeyStock $stock, int $count): void
    {
        DB::table('card_key_stocks')->where('id', $stock->id)->update([
            'total_count' => DB::raw('total_count + '.$count),
            'available_count' => DB::raw('available_count + '.$count),
            'last_imported_at' => now(),
            'updated_at' => now(),
        ]);
        $stock->refresh();
    }

    public function sold(CardKeyStock $stock, int $count): void
    {
        DB::table('card_key_stocks')->where('id', $stock->id)->update([
            'available_count' => DB::raw('available_count - '.$count),
            'sold_count' => DB::raw('sold_count + '.$count),
            'updated_at' => now(),
        ]);
        $stock->refresh();
    }

    public function voided(CardKeyStock $stock, int $count, bool $fromSold): void
    {
        $update = ['voided_count' => DB::raw('voided_count + '.$count), 'updated_at' => now()];
        $update[$fromSold ? 'sold_count' : 'available_count'] = DB::raw(($fromSold ? 'sold_count' : 'available_count').' - '.$count);
        DB::table('card_key_stocks')->where('id', $stock->id)->update($update);
        $stock->refresh();
    }

    /** 重新统计池与批次计数，用于运维纠偏。 */
    public function recount(CardKeyStock $stock): CardKeyStock
    {
        $counts = DB::table('card_key_items')
            ->selectRaw("sum(case when status = 'available' then 1 else 0 end) as available_count")
            ->selectRaw("sum(case when status = 'sold' then 1 else 0 end) as sold_count")
            ->selectRaw("sum(case when status = 'voided' then 1 else 0 end) as voided_count")
            ->selectRaw('count(*) as total_count')
            ->where('card_key_stock_id', $stock->id)
            ->first();
        $stock->update([
            'available_count' => (int) ($counts->available_count ?? 0),
            'sold_count' => (int) ($counts->sold_count ?? 0),
            'voided_count' => (int) ($counts->voided_count ?? 0),
            'total_count' => (int) ($counts->total_count ?? 0),
        ]);

        return $stock->fresh();
    }
}
