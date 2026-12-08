<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->boolean('is_preorder')->default(false)->after('store_fulfillment_mode');
            $table->timestamp('preorder_ready_at')->nullable()->after('is_preorder');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn(['is_preorder', 'preorder_ready_at']);
        });
    }
};
