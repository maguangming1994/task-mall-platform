<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 建立「导入批次 → 试题」关联，用于批次回滚。
        if (! Schema::hasColumn('exam_questions', 'import_batch_id')) {
            Schema::table('exam_questions', function (Blueprint $table): void {
                $table->foreignId('import_batch_id')
                    ->nullable()
                    ->after('created_by_admin_id')
                    ->constrained('exam_import_batches')
                    ->nullOnDelete();
                $table->index('import_batch_id');
            });
        }

        // 回滚审计：记录回滚时间与操作人。
        if (! Schema::hasColumn('exam_import_batches', 'rolled_back_at')) {
            Schema::table('exam_import_batches', function (Blueprint $table): void {
                $table->timestampTz('rolled_back_at')->nullable()->after('duplicate_count');
                $table->foreignId('rolled_back_by_admin_id')
                    ->nullable()
                    ->after('rolled_back_at')
                    ->constrained('admin_users')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('exam_questions', 'import_batch_id')) {
            Schema::table('exam_questions', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('import_batch_id');
            });
        }
        if (Schema::hasColumn('exam_import_batches', 'rolled_back_at')) {
            Schema::table('exam_import_batches', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('rolled_back_by_admin_id');
                $table->dropColumn('rolled_back_at');
            });
        }
    }
};
