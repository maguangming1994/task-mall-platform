<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_user_region', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_user_id')->constrained()->cascadeOnDelete();
            $table->string('level', 16);
            $table->string('province', 60);
            $table->string('city', 60)->nullable();
            $table->string('district', 60)->nullable();
            $table->timestamps();
            $table->index(['level', 'province', 'city', 'district'], 'admin_user_region_scope_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_user_region');
    }
};
