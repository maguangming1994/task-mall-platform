<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('short_drama_tenants', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('parent_id')->nullable()->constrained('short_drama_tenants')->restrictOnDelete();
            $table->string('name', 120);
            $table->string('type', 16)->default('tenant')->index();
            $table->string('status', 16)->default('active')->index();
            $table->unsignedBigInteger('credit_balance')->default(0);
            $table->unsignedBigInteger('monthly_quota')->default(0);
            $table->unsignedBigInteger('monthly_used')->default(0);
            $table->decimal('revenue_share', 5, 2)->default(0);
            $table->string('region', 120)->nullable();
            $table->timestamps();
        });

        Schema::create('short_drama_projects', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('tenant_id')->constrained('short_drama_tenants')->restrictOnDelete();
            $table->string('title', 120);
            $table->text('story');
            $table->string('source_path', 500)->nullable();
            $table->string('source_name', 255)->nullable();
            $table->string('creation_type', 40)->default('original');
            $table->string('target_platform', 40)->default('douyin');
            $table->string('style', 80)->default('realistic');
            $table->string('ratio', 20)->default('9:16');
            $table->unsignedTinyInteger('episodes');
            $table->unsignedInteger('episode_duration')->default(60);
            $table->string('voice_mode', 40)->default('auto');
            $table->string('video_model', 100)->default('auto');
            $table->string('subtitle_mode', 40)->default('burned_in');
            $table->string('status', 24)->default('queued')->index();
            $table->unsignedTinyInteger('progress')->default(0);
            $table->unsignedBigInteger('estimated_credits');
            $table->unsignedBigInteger('actual_credits')->default(0);
            $table->string('output_url', 1000)->nullable();
            $table->string('error_message', 500)->nullable();
            $table->string('review_note', 500)->nullable();
            $table->json('spec')->nullable();
            $table->foreignId('created_by_admin_id')->constrained('admin_users')->restrictOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'created_at']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('short_drama_jobs', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('project_id')->constrained('short_drama_projects')->restrictOnDelete();
            $table->foreignId('tenant_id')->constrained('short_drama_tenants')->restrictOnDelete();
            $table->string('stage', 20)->default('video');
            $table->string('status', 16)->default('queued')->index();
            $table->unsignedTinyInteger('progress')->default(0);
            $table->unsignedInteger('attempt')->default(1);
            $table->unsignedInteger('max_attempts')->default(12);
            $table->string('provider', 80)->nullable();
            $table->string('provider_model', 100)->nullable();
            $table->string('provider_task_id', 120)->nullable()->index();
            $table->json('payload')->nullable();
            $table->json('result')->nullable();
            $table->string('error_message', 500)->nullable();
            $table->timestamp('deadline_at')->nullable()->index();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'created_at']);
            $table->index(['tenant_id', 'status', 'created_at']);
        });

        Schema::create('short_drama_ledgers', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('tenant_id')->constrained('short_drama_tenants')->restrictOnDelete();
            $table->foreignId('project_id')->constrained('short_drama_projects')->restrictOnDelete();
            $table->foreignId('job_id')->nullable()->constrained('short_drama_jobs')->restrictOnDelete();
            $table->string('type', 16)->index();
            $table->bigInteger('credits');
            $table->string('status', 16)->default('held')->index();
            $table->string('note', 500)->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'created_at']);
            $table->index(['project_id', 'job_id', 'type']);
        });

        Schema::create('short_drama_providers', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('tenant_id')->nullable()->constrained('short_drama_tenants')->nullOnDelete();
            $table->string('name', 120);
            $table->string('vendor', 80);
            $table->string('driver', 40)->default('dashscope');
            $table->string('capability', 16)->index();
            $table->string('model', 100);
            $table->string('status', 16)->default('active')->index();
            $table->integer('priority')->default(0);
            $table->json('config')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'capability', 'status', 'priority'], 'short_drama_provider_selection');
        });

        Schema::create('short_drama_reviews', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('project_id')->constrained('short_drama_projects')->restrictOnDelete();
            $table->foreignId('tenant_id')->constrained('short_drama_tenants')->restrictOnDelete();
            $table->string('target_type', 20)->default('film');
            $table->string('status', 16)->default('pending')->index();
            $table->string('risk_level', 16)->default('low');
            $table->string('note', 500)->nullable();
            $table->foreignId('reviewer_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'created_at']);
            $table->index(['tenant_id', 'status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('short_drama_reviews');
        Schema::dropIfExists('short_drama_providers');
        Schema::dropIfExists('short_drama_ledgers');
        Schema::dropIfExists('short_drama_jobs');
        Schema::dropIfExists('short_drama_projects');
        Schema::dropIfExists('short_drama_tenants');
    }
};
