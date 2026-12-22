<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_task_projects', function (Blueprint $t) {
            $t->id();
            $t->foreignId('supplier_id')->constrained();
            $t->string('public_id', 26)->unique();
            $t->string('title', 120);
            $t->integer('budget_cents');
            $t->integer('reward_cents');
            $t->integer('quota');
            $t->string('review_mode', 20)->default('platform');
            $t->string('dispatch_mode', 20)->default('public');
            $t->string('status', 24)->default('draft')->index();
            $t->string('task_public_id', 26)->nullable()->unique();
            $t->unsignedInteger('task_version_no')->nullable();
            $t->foreignId('task_version_id')->nullable()->unique()->constrained('task_versions');
            $t->text('description')->nullable();
            $t->string('reason', 500)->nullable();
            $t->timestamps();
        });
        Schema::create('supplier_task_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained('supplier_task_projects');
            $t->foreignId('submission_id')->nullable()->unique()->constrained('task_submissions');
            $t->string('actor', 40);
            $t->string('action', 40);
            $t->json('payload')->nullable();
            $t->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_task_events');
        Schema::dropIfExists('supplier_task_projects');
    }
};
