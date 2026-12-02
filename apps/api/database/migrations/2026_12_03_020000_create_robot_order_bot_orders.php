<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('robot_order_bot_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bot_id')->constrained('robot_order_bots')->cascadeOnDelete();
            $table->unsignedBigInteger('external_order_id');
            $table->string('order_no', 191)->nullable();
            $table->unsignedInteger('store_serial')->nullable();
            $table->tinyInteger('external_status')->nullable();
            $table->timestampTz('pushed_at')->nullable();
            $table->timestampTz('canceled_notified_at')->nullable();
            $table->timestamps();

            $table->unique(['bot_id', 'external_order_id']);
            $table->index(['bot_id', 'canceled_notified_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('robot_order_bot_orders');
    }
};
