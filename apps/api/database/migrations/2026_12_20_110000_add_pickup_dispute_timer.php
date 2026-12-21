<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('express_pickup_orders', function (Blueprint $table): void {
            $table->timestamp('dispute_opened_at')->nullable();
            $table->timestamp('confirmation_due_at')->nullable();
            $table->string('dispute_reason', 200)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('express_pickup_orders', function (Blueprint $table): void {
            $table->dropColumn(['dispute_opened_at', 'confirmation_due_at', 'dispute_reason']);
        });
    }
};
