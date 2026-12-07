<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campus_calendar_events', function (Blueprint $table): void {
            $table->id();
            // 为空表示平台通用事件（所有校区可见）
            $table->foreignId('campus_id')->nullable()->constrained('campuses')->nullOnDelete();
            $table->string('title', 120);
            $table->string('type', 32)->default('other');
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->string('semester', 32)->nullable();
            $table->unsignedSmallInteger('week_no')->nullable();
            $table->string('location', 120)->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_published')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['campus_id', 'start_date']);
            $table->index(['is_published', 'start_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campus_calendar_events');
    }
};
