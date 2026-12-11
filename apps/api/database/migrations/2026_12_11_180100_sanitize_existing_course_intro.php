<?php

use App\Common\Support\RichTextSanitizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $sanitizer = app(RichTextSanitizer::class);

        foreach (['courses', 'course_packages'] as $table) {
            DB::table($table)
                ->whereNotNull('intro')
                ->orderBy('id')
                ->chunkById(100, function ($rows) use ($sanitizer, $table): void {
                    foreach ($rows as $row) {
                        $original = (string) $row->intro;
                        $clean = $sanitizer->sanitize($original);
                        if ($clean !== $original) {
                            DB::table($table)->where('id', $row->id)->update([
                                'intro' => $clean === '' ? null : $clean,
                            ]);
                        }
                    }
                });
        }
    }

    public function down(): void
    {
        // 清洗不可逆，回滚不恢复原始 HTML。
    }
};
