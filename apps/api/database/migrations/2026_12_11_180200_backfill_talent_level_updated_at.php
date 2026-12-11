<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('talent_profiles')->update([
            'level_updated_at' => DB::raw(
                '(select max(created_at) from talent_growth_logs where talent_growth_logs.talent_profile_id = talent_profiles.id and talent_growth_logs.level_code_before is not null and talent_growth_logs.level_code_before <> talent_growth_logs.level_code_after)'
            ),
        ]);
    }

    public function down(): void
    {
        // 回填数据无需回滚。
    }
};
