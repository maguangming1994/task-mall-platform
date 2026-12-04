<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('express_pickup_orders', function (Blueprint $table) {
            $table->timestamp('refund_requested_at')->nullable()->after('refund_status');
        });
    }

    public function down(): void
    {
        Schema::table('express_pickup_orders', function (Blueprint $table) {
            $table->dropColumn('refund_requested_at');
        });
    }
};
