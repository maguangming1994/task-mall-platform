<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_storage_migration_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('media_storage_migration_id')->constrained('media_storage_migrations')->cascadeOnDelete();
            $table->string('level', 16)->default('info');
            $table->string('event', 40);
            $table->string('message', 500);
            $table->json('context')->nullable();
            $table->timestamps();

            $table->index(['media_storage_migration_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_storage_migration_logs');
    }
};
