<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 圈内资料：给资料投喂增加圈子归属，圈子壳内可按圈展示。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('materials', function (Blueprint $table): void {
            $table->foreignId('circle_id')->nullable()->after('campus_id')
                ->constrained('circles')->nullOnDelete();
            $table->index(['circle_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('materials', function (Blueprint $table): void {
            $table->dropIndex(['circle_id', 'status']);
            $table->dropConstrainedForeignId('circle_id');
        });
    }
};
