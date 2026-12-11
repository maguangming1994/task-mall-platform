<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('course_package_enrollment_id')
                ->nullable()
                ->after('course_enrollment_id')
                ->constrained('course_package_enrollments')
                ->nullOnDelete();
            $table->index('course_package_enrollment_id');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropForeign(['course_package_enrollment_id']);
            $table->dropIndex(['course_package_enrollment_id']);
            $table->dropColumn('course_package_enrollment_id');
        });
    }
};
