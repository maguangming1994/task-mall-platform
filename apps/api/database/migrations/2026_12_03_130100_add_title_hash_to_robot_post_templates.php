<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('robot_post_templates', function (Blueprint $table): void {
            $table->string('title_hash', 64)->nullable()->after('title');
        });

        // 回填：同一机器人内重复标题保留最早一条，其余删除，再加唯一索引。
        $seen = [];
        $duplicateIds = [];
        DB::table('robot_post_templates')
            ->select(['id', 'robot_post_bot_id', 'title'])
            ->chunkById(1000, function ($rows) use (&$seen, &$duplicateIds): void {
                foreach ($rows as $row) {
                    $hash = $this->hashTitle((string) $row->title);
                    $key = $row->robot_post_bot_id.':'.$hash;
                    if (isset($seen[$key])) {
                        $duplicateIds[] = (int) $row->id;

                        continue;
                    }
                    $seen[$key] = true;
                    DB::table('robot_post_templates')->where('id', $row->id)->update(['title_hash' => $hash]);
                }
            });

        foreach (array_chunk($duplicateIds, 500) as $ids) {
            DB::table('robot_post_templates')->whereIn('id', $ids)->delete();
        }

        Schema::table('robot_post_templates', function (Blueprint $table): void {
            $table->unique(['robot_post_bot_id', 'title_hash'], 'robot_post_templates_bot_title_hash_unique');
        });
    }

    public function down(): void
    {
        Schema::table('robot_post_templates', function (Blueprint $table): void {
            $table->dropUnique('robot_post_templates_bot_title_hash_unique');
            $table->dropColumn('title_hash');
        });
    }

    private function hashTitle(string $title): string
    {
        $normalized = (string) preg_replace('/[\s\x{3000}]+/u', '', mb_strtolower(trim($title)));

        return hash('sha256', $normalized);
    }
};
