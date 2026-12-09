<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_lab_templates', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->string('capability', 10);
            $table->string('code', 40);
            $table->string('name', 80);
            $table->string('description', 255)->nullable();
            $table->string('cover_url', 500)->nullable();
            $table->text('system_prompt')->nullable();
            $table->text('prompt_template');
            $table->text('negative_prompt')->nullable();
            $table->json('variables')->nullable();
            $table->json('options')->nullable();
            $table->string('status', 16)->default('active');
            $table->integer('sort_weight')->default(0);
            $table->unsignedInteger('version')->default(1);
            $table->unsignedBigInteger('created_by_admin_id')->nullable();
            $table->timestamps();

            $table->unique(['capability', 'code']);
            $table->index(['capability', 'status', 'sort_weight']);
        });

        Schema::create('ai_lab_tasks', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->string('scope_type', 10);
            $table->unsignedBigInteger('scope_id');
            $table->unsignedBigInteger('owner_user_id')->nullable();
            $table->unsignedBigInteger('store_id')->nullable();
            $table->unsignedBigInteger('store_product_id')->nullable();
            $table->unsignedBigInteger('parent_task_id')->nullable();
            $table->string('capability', 10);
            $table->string('stage', 12)->nullable();
            $table->string('status', 16)->default('queued');
            $table->unsignedTinyInteger('progress')->default(0);
            $table->string('title', 120);
            $table->json('input_payload');
            $table->char('request_hash', 64);
            $table->char('idempotency_key_hash', 64)->nullable();
            $table->unsignedBigInteger('template_id')->nullable();
            $table->unsignedInteger('template_version')->nullable();
            $table->text('prompt_snapshot')->nullable();
            $table->string('provider', 20)->nullable();
            $table->string('provider_model', 80)->nullable();
            $table->string('provider_task_id', 100)->nullable();
            $table->string('provider_request_id', 100)->nullable();
            $table->json('result_payload')->nullable();
            $table->string('review_status', 16)->default('none');
            $table->boolean('ai_generated')->default(true);
            $table->unsignedSmallInteger('quota_units')->default(1);
            $table->unsignedBigInteger('estimated_cost_micros')->default(0);
            $table->unsignedBigInteger('actual_cost_micros')->default(0);
            $table->string('error_code', 40)->nullable();
            $table->string('error_message', 500)->nullable();
            $table->timestamp('deadline_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->unique(['scope_type', 'scope_id', 'capability', 'idempotency_key_hash'], 'ai_lab_tasks_idempotency_unique');
            $table->unique('provider_task_id');
            $table->index(['scope_type', 'scope_id', 'created_at']);
            $table->index(['store_id', 'created_at']);
            $table->index(['owner_user_id', 'created_at']);
            $table->index(['capability', 'status', 'created_at']);
            $table->index(['review_status', 'created_at']);
            $table->index(['status', 'deadline_at']);
        });

        Schema::create('ai_lab_task_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('task_id');
            $table->string('from_status', 16)->nullable();
            $table->string('to_status', 16);
            $table->string('source', 20)->default('system');
            $table->string('message', 255);
            $table->json('payload')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['task_id', 'id']);
        });

        Schema::create('ai_lab_assets', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->unsignedBigInteger('task_id');
            $table->string('kind', 12)->default('image');
            $table->string('storage_disk', 20)->default('local');
            $table->string('storage_path', 500);
            $table->string('public_url', 500)->nullable();
            $table->string('mime_type', 40);
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->char('checksum_sha256', 64)->nullable();
            $table->string('visibility', 12)->default('private');
            $table->string('review_status', 16)->default('pending');
            $table->boolean('ai_generated')->default(true);
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['task_id', 'kind']);
            $table->index(['review_status', 'created_at']);
        });

        Schema::create('ai_lab_quotas', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->string('scope_type', 10);
            $table->unsignedBigInteger('scope_id');
            $table->string('capability', 10);
            $table->char('period', 7);
            $table->unsignedInteger('monthly_limit')->default(0);
            $table->unsignedInteger('bonus_units')->default(0);
            $table->unsignedInteger('used_units')->default(0);
            $table->unsignedInteger('reserved_units')->default(0);
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->unique(['scope_type', 'scope_id', 'capability', 'period'], 'ai_lab_quotas_unique');
        });

        Schema::create('ai_lab_usage_ledger', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->string('scope_type', 10);
            $table->unsignedBigInteger('scope_id');
            $table->string('capability', 10);
            $table->unsignedBigInteger('task_id')->nullable();
            $table->string('type', 12);
            $table->integer('units')->default(0);
            $table->unsignedBigInteger('cost_micros')->default(0);
            $table->string('idempotency_key', 120)->unique();
            $table->unsignedBigInteger('operator_admin_id')->nullable();
            $table->string('reason', 255)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['scope_type', 'scope_id', 'capability', 'created_at'], 'ai_lab_ledger_scope_index');
            $table->index('task_id');
        });

        Schema::create('ai_lab_reviews', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->unsignedBigInteger('task_id');
            $table->unsignedBigInteger('asset_id')->nullable();
            $table->string('status', 16)->default('pending');
            $table->string('risk_level', 12)->default('low');
            $table->json('rule_hits')->nullable();
            $table->unsignedBigInteger('reviewer_admin_id')->nullable();
            $table->string('decision_reason', 500)->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index('task_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_lab_reviews');
        Schema::dropIfExists('ai_lab_usage_ledger');
        Schema::dropIfExists('ai_lab_quotas');
        Schema::dropIfExists('ai_lab_assets');
        Schema::dropIfExists('ai_lab_task_events');
        Schema::dropIfExists('ai_lab_tasks');
        Schema::dropIfExists('ai_lab_templates');
    }
};
