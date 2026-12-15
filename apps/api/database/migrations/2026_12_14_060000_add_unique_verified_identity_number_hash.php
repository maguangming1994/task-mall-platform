<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // 历史上同一身份证可能被多个账号核验通过。保留最早一条，其余标记为失败，
        // 保证后续唯一索引可以创建，同时保留最初的合法认证结果。
        $groups = DB::table('user_identity_verifications')
            ->where('status', 'verified')
            ->orderBy('id')
            ->get(['id', 'identity_number_hash'])
            ->groupBy('identity_number_hash');

        foreach ($groups as $records) {
            $keepId = (int) $records->first()->id;
            $removeIds = $records->pluck('id')
                ->reject(fn ($id) => (int) $id === $keepId)
                ->values()
                ->all();
            if ($removeIds === []) {
                continue;
            }

            DB::table('user_identity_verifications')->whereIn('id', $removeIds)->update([
                'status' => 'failed',
                'failure_code' => 'duplicate_identity',
                'verified_at' => null,
                'updated_at' => now(),
            ]);
        }

        DB::statement(
            "CREATE UNIQUE INDEX user_identity_verifications_identity_number_verified_unique
             ON user_identity_verifications (identity_number_hash)
             WHERE status = 'verified'"
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS user_identity_verifications_identity_number_verified_unique');
    }
};
