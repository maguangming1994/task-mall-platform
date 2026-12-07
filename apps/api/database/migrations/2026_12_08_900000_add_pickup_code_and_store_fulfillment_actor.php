<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->char('pickup_code', 6)->nullable()->index();
            $table->timestampTz('pickup_verified_at')->nullable();
        });

        // 门店自提核销由门店成员执行，履约记录不再强制要求平台管理员。
        Schema::table('fulfillments', function (Blueprint $table): void {
            $table->foreignId('created_by_admin_id')->nullable()->change();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('fulfillments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('created_by_user_id');
            $table->foreignId('created_by_admin_id')->nullable(false)->change();
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex(['pickup_code']);
            $table->dropColumn(['pickup_code', 'pickup_verified_at']);
        });
    }
};
