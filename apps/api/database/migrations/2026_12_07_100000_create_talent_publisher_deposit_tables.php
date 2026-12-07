<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('can_publish_talent_tasks')->default(false)->index();
            $table->timestampTz('talent_publisher_approved_at')->nullable();
        });

        Schema::create('talent_publisher_applications', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('status', 16)->default('pending')->index();
            $table->text('application_reason')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->foreignId('reviewed_by_admin_id')->nullable()->constrained('admin_users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->char('idempotency_key_hash', 64);
            $table->timestamps();
            $table->unique(['user_id', 'idempotency_key_hash']);
        });

        Schema::create('publisher_deposit_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('held_cents')->default(0);
            $table->unsignedBigInteger('total_held_cents')->default(0);
            $table->unsignedBigInteger('total_released_cents')->default(0);
            $table->unsignedBigInteger('total_refunded_cents')->default(0);
            $table->unsignedBigInteger('version')->default(1);
            $table->timestamps();
        });

        Schema::create('publisher_deposit_transactions', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('task_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('transaction_type', 24);
            $table->integer('change_held_cents');
            $table->unsignedBigInteger('held_after_cents');
            $table->char('event_key_hash', 64)->unique();
            $table->string('reason', 255);
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('task_publish_charges', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('task_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('publisher_user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('fee_cents')->default(0);
            $table->unsignedBigInteger('deposit_cents')->default(0);
            $table->string('status', 16)->default('held')->index();
            $table->timestampTz('held_at');
            $table->timestampTz('released_at')->nullable();
            $table->char('event_key_hash', 64)->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_publish_charges');
        Schema::dropIfExists('publisher_deposit_transactions');
        Schema::dropIfExists('publisher_deposit_accounts');
        Schema::dropIfExists('talent_publisher_applications');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['can_publish_talent_tasks', 'talent_publisher_approved_at']);
        });
    }
};
