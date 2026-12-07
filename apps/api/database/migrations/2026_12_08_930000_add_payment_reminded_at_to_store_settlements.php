<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_settlements', function (Blueprint $table): void {
            $table->timestampTz('payment_reminded_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('store_settlements', fn (Blueprint $table) => $table->dropColumn('payment_reminded_at'));
    }
};
