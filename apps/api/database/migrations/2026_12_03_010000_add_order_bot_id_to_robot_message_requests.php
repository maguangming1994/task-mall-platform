<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('robot_message_requests', function (Blueprint $table): void {
            $table->foreignId('order_bot_id')
                ->nullable()
                ->after('forward_config_id')
                ->constrained('robot_order_bots')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('robot_message_requests', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('order_bot_id');
        });
    }
};
