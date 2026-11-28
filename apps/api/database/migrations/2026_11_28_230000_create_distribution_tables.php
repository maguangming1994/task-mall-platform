<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->unsignedInteger('distribution_l1_bps')->default(0);
            $table->unsignedInteger('distribution_l2_bps')->default(0);
        });
        Schema::table('store_products', function (Blueprint $table) {
            $table->unsignedInteger('distribution_l1_bps')->default(0);
            $table->unsignedInteger('distribution_l2_bps')->default(0);
        });
        Schema::table('order_items', function (Blueprint $table) {
            $table->json('distribution_snapshot')->nullable();
        });

        Schema::create('distribution_attributions', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('buyer_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('product_type', 16);
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('campus_id')->default(0);
            $table->foreignId('sharer_user_id')->constrained('users')->restrictOnDelete();
            $table->char('token_hash', 64);
            $table->timestampTz('claimed_at');
            $table->timestampTz('expires_at')->index();
            $table->timestamps();
            $table->unique(['buyer_user_id', 'product_type', 'product_id', 'campus_id'], 'distribution_attribution_unique');
            $table->index(['sharer_user_id', 'expires_at'], 'distribution_attribution_sharer_index');
        });

        Schema::create('distribution_commissions', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('order_item_id')->constrained('order_items')->cascadeOnDelete();
            $table->foreignId('attribution_id')->nullable()->constrained('distribution_attributions')->nullOnDelete();
            $table->foreignId('beneficiary_user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedTinyInteger('level');
            $table->unsignedInteger('rate_bps');
            $table->unsignedBigInteger('basis_cash_amount');
            $table->unsignedBigInteger('commission_amount');
            $table->unsignedBigInteger('reversed_basis_amount')->default(0);
            $table->unsignedBigInteger('reversal_amount')->default(0);
            $table->unsignedBigInteger('recovered_amount')->default(0);
            $table->unsignedBigInteger('wallet_credited_amount')->default(0);
            $table->unsignedBigInteger('debt_offset_amount')->default(0);
            $table->unsignedBigInteger('unrecovered_amount')->default(0)->index();
            $table->string('status', 32)->default('settled')->index();
            $table->timestampTz('settled_at');
            $table->timestamps();
            $table->unique(['order_item_id', 'level'], 'distribution_commission_item_level_unique');
            $table->index(['beneficiary_user_id', 'status'], 'distribution_commission_beneficiary_index');
        });

        Schema::create('distribution_commission_reversals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('commission_id')->constrained('distribution_commissions')->cascadeOnDelete();
            $table->foreignId('refund_id')->constrained('refunds')->restrictOnDelete();
            $table->foreignId('refund_item_id')->constrained('refund_items')->restrictOnDelete();
            $table->unsignedBigInteger('refund_cash_amount');
            $table->unsignedBigInteger('reversal_amount');
            $table->unsignedBigInteger('recovered_amount');
            $table->timestamps();
            $table->unique(['commission_id', 'refund_item_id'], 'distribution_reversal_refund_unique');
        });

        Schema::table('store_settlements', function (Blueprint $table) {
            $table->unsignedBigInteger('distribution_amount')->default(0);
        });
        Schema::table('store_settlement_items', function (Blueprint $table) {
            $table->unsignedBigInteger('distribution_amount')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('store_settlement_items', fn (Blueprint $table) => $table->dropColumn('distribution_amount'));
        Schema::table('store_settlements', fn (Blueprint $table) => $table->dropColumn('distribution_amount'));
        Schema::dropIfExists('distribution_commission_reversals');
        Schema::dropIfExists('distribution_commissions');
        Schema::dropIfExists('distribution_attributions');
        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn('distribution_snapshot'));
        Schema::table('store_products', fn (Blueprint $table) => $table->dropColumn(['distribution_l1_bps', 'distribution_l2_bps']));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(['distribution_l1_bps', 'distribution_l2_bps']));
    }
};
