<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 旧购物车行的 options_hash 默认为空字符串，新逻辑使用空选项快照的 SHA-256。
 * 不回填会导致升级后同一无选项商品被重复加入购物车。
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('cart_items')
            ->whereNotNull('store_sku_id')
            ->where('options_hash', '')
            ->update(['options_hash' => hash('sha256', json_encode([], JSON_UNESCAPED_UNICODE))]);
    }

    public function down(): void
    {
        // 回填值可由购物车服务重新计算，无需还原。
    }
};
