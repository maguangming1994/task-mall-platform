<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_lab_credit_orders', function (Blueprint $table): void {
            $table->string('buyer_scope_type', 10)->default('agent')->after('public_id');
            $table->unsignedBigInteger('buyer_scope_id')->nullable()->after('buyer_scope_type');
            $table->unsignedBigInteger('buyer_admin_id')->nullable()->change();
            $table->index(['buyer_scope_type', 'buyer_scope_id', 'created_at'], 'ai_lab_credit_orders_buyer_scope_index');
        });

        DB::table('ai_lab_credit_orders')->update([
            'buyer_scope_type' => 'agent',
            'buyer_scope_id' => DB::raw('buyer_admin_id'),
        ]);
    }

    public function down(): void
    {
        Schema::table('ai_lab_credit_orders', function (Blueprint $table): void {
            $table->dropIndex('ai_lab_credit_orders_buyer_scope_index');
            $table->dropColumn(['buyer_scope_type', 'buyer_scope_id']);
            $table->unsignedBigInteger('buyer_admin_id')->nullable(false)->change();
        });
    }
};
