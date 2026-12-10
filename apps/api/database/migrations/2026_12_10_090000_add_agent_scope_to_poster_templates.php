<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('poster_templates', function (Blueprint $table) {
            $table->foreignId('campus_id')->nullable()->after('code')->constrained('campuses')->nullOnDelete();
            $table->string('region_level', 16)->nullable()->after('campus_id');
            $table->string('region_province', 60)->nullable()->after('region_level');
            $table->string('region_city', 60)->nullable()->after('region_province');
            $table->string('region_district', 60)->nullable()->after('region_city');

            $table->index(['campus_id', 'code', 'is_active'], 'poster_templates_campus_scope_index');
            $table->index(
                ['region_level', 'region_province', 'region_city', 'region_district', 'code'],
                'poster_templates_region_scope_index',
            );
        });
    }

    public function down(): void
    {
        Schema::table('poster_templates', function (Blueprint $table) {
            $table->dropIndex('poster_templates_campus_scope_index');
            $table->dropIndex('poster_templates_region_scope_index');
            $table->dropForeign(['campus_id']);
            $table->dropColumn([
                'campus_id',
                'region_level',
                'region_province',
                'region_city',
                'region_district',
            ]);
        });
    }
};
