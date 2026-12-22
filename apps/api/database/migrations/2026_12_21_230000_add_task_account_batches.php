<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_platform_accounts', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('user_id')->constrained();
            $table->string('platform', 32);
            $table->string('handle', 64);
            $table->string('nickname', 80);
            $table->string('homepage', 500);
            $table->unsignedInteger('followers')->default(0);
            $table->string('status', 20)->default('pending');
            $table->string('note', 300)->nullable();
            $table->unsignedBigInteger('reviewer_id')->nullable();
            $table->timestamps();
            $table->unique(['platform', 'handle']);
        });
        Schema::create('task_claim_batches', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('task_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->char('request_hash', 64)->unique();
            $table->json('accounts');
            $table->timestamps();
        });
        Schema::table('task_claims', function (Blueprint $table) {
            $table->unsignedBigInteger('task_account_id')->default(0);
            $table->char('batch_ref', 26)->nullable()->index();
            $table->unique(['task_id', 'user_id', 'cycle_key', 'task_account_id'], 'task_cycle_account_unique');
            $table->dropUnique(['task_id', 'user_id', 'cycle_key']);
        });
    }

    public function down(): void
    {
        if (DB::table('task_claim_batches')->exists() || DB::table('task_platform_accounts')->exists()
            || DB::table('task_claims')->whereNotNull('batch_ref')->orWhere('task_account_id', '<>', 0)->exists()) {
            throw new RuntimeException('请先归档多账号业务数据，禁止直接回退。');
        }
        Schema::table('task_claims', function (Blueprint $table) {
            $table->unique(['task_id', 'user_id', 'cycle_key']);
            $table->dropUnique('task_cycle_account_unique');
            $table->dropIndex(['batch_ref']);
            $table->dropColumn(['batch_ref', 'task_account_id']);
        });
        Schema::dropIfExists('task_claim_batches');
        Schema::dropIfExists('task_platform_accounts');
    }
};
