<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 原唯一索引包含可空的 buyer_admin_id，用户购买时该列为 NULL，
        // MySQL/PostgreSQL 不会对 NULL 生效，导致同一幂等键可并发建出两单。
        Schema::table('ai_lab_credit_orders', function (Blueprint $table) {
            $table->dropUnique('ai_lab_credit_orders_idempotency_unique');
            $table->unique(
                ['buyer_scope_type', 'buyer_scope_id', 'idempotency_key_hash'],
                'ai_lab_credit_orders_scope_idempotency_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::table('ai_lab_credit_orders', function (Blueprint $table) {
            $table->dropUnique('ai_lab_credit_orders_scope_idempotency_unique');
            $table->unique(['buyer_admin_id', 'idempotency_key_hash'], 'ai_lab_credit_orders_idempotency_unique');
        });
    }
};
