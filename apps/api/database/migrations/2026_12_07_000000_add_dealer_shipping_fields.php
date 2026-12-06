<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dealer_purchase_orders', function (Blueprint $table): void {
            $table->string('carrier_code', 32)->nullable()->after('payment_reference');
            $table->string('carrier_name', 64)->nullable()->after('carrier_code');
            $table->string('tracking_no', 100)->nullable()->index()->after('carrier_name');
            $table->timestampTz('shipped_at')->nullable()->after('paid_at');
            $table->foreignId('shipped_by_admin_id')->nullable()->after('confirmed_by_admin_id')
                ->constrained('admin_users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('dealer_purchase_orders', function (Blueprint $table): void {
            $table->dropForeign(['shipped_by_admin_id']);
            $table->dropIndex(['tracking_no']);
            $table->dropColumn(['carrier_code', 'carrier_name', 'tracking_no', 'shipped_at', 'shipped_by_admin_id']);
        });
    }
};
