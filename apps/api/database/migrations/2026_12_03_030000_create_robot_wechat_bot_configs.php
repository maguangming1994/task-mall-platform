<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('robot_wechat_bot_configs', function (Blueprint $table): void {
            $table->id();
            $table->string('public_id', 26)->unique();
            $table->string('name', 191)->unique();
            $table->string('device_id', 191);
            $table->string('device_name', 191)->nullable();
            $table->string('wxid', 191);
            $table->string('account_name', 191)->nullable();
            $table->string('account_type', 32)->nullable();
            $table->json('settings')->nullable();
            $table->boolean('is_default')->default(false)->index();
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignId('updated_by_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('robot_wechat_bot_configs');
    }
};
