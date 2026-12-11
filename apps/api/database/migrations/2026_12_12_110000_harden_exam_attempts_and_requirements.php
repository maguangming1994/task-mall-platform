<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 开考时冻结及格线：管理员中途调整试卷及格分不应影响已开考的答卷判定。
        Schema::table('exam_attempts', function (Blueprint $table): void {
            $table->unsignedInteger('pass_score')->nullable();
        });

        // campus_key 用于承载 (category, 校区) 的唯一约束：
        // MySQL 的唯一索引把 NULL 视为互不相同，区域级规则（campus_id 为空）必须落成 0 才能被约束住。
        Schema::table('exam_requirements', function (Blueprint $table): void {
            $table->unsignedBigInteger('campus_key')->default(0);
        });

        DB::table('exam_requirements')->update(['campus_key' => DB::raw('COALESCE(campus_id, 0)')]);

        $this->deduplicateRequirements();

        Schema::table('exam_requirements', function (Blueprint $table): void {
            $table->unique(['category', 'campus_key'], 'exam_requirements_category_campus_key_unique');
        });
    }

    public function down(): void
    {
        Schema::table('exam_requirements', function (Blueprint $table): void {
            $table->dropUnique('exam_requirements_category_campus_key_unique');
            $table->dropColumn('campus_key');
        });

        Schema::table('exam_attempts', function (Blueprint $table): void {
            $table->dropColumn('pass_score');
        });
    }

    /**
     * 清理存量重复规则，否则唯一索引无法创建。
     * 保留最新的规则，并把重复规则上的考试记录与资格迁移过去，避免成绩丢失。
     */
    private function deduplicateRequirements(): void
    {
        $groups = DB::table('exam_requirements')
            ->select('category', 'campus_key')
            ->groupBy('category', 'campus_key')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($groups as $group) {
            $ids = DB::table('exam_requirements')
                ->where('category', $group->category)
                ->where('campus_key', $group->campus_key)
                ->orderByDesc('id')
                ->pluck('id');

            $keepId = (int) $ids->shift();
            foreach ($ids as $duplicateId) {
                $duplicateId = (int) $duplicateId;
                DB::table('exam_attempts')
                    ->where('requirement_id', $duplicateId)
                    ->update(['requirement_id' => $keepId]);

                // 同一用户在同一规则下只能有一条资格，冲突的先删重复侧再整体迁移。
                $userIds = DB::table('exam_qualifications')->where('requirement_id', $duplicateId)->pluck('user_id');
                if ($userIds->isNotEmpty()) {
                    DB::table('exam_qualifications')
                        ->where('requirement_id', $keepId)
                        ->whereIn('user_id', $userIds)
                        ->delete();
                }
                DB::table('exam_qualifications')
                    ->where('requirement_id', $duplicateId)
                    ->update(['requirement_id' => $keepId]);

                // 学习资料随规则一并清理，保留规则自身的资料不受影响。
                DB::table('exam_materials')->where('requirement_id', $duplicateId)->delete();
                DB::table('exam_requirements')->where('id', $duplicateId)->delete();
            }
        }
    }
};
