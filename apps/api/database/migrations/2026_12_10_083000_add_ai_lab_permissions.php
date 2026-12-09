<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** @var list<array{code: string, name: string}> */
    private const PERMISSIONS = [
        ['code' => 'ai_lab.task_view', 'name' => '查看 AI 实验室任务与成本'],
        ['code' => 'ai_lab.task_manage', 'name' => '重试与取消 AI 实验室任务'],
        ['code' => 'ai_lab.template_manage', 'name' => '管理 AI 实验室模板与提示词'],
        ['code' => 'ai_lab.quota_manage', 'name' => '管理 AI 实验室额度与预算'],
        ['code' => 'ai_lab.review', 'name' => '审核 AI 实验室生成内容'],
    ];

    /** @var array<string, list<string>> */
    private const ROLE_PERMISSIONS = [
        'operations_admin' => [
            'ai_lab.task_view',
            'ai_lab.task_manage',
            'ai_lab.template_manage',
            'ai_lab.quota_manage',
            'ai_lab.review',
        ],
        'finance' => [
            'ai_lab.task_view',
            'ai_lab.quota_manage',
        ],
        'customer_service' => [
            'ai_lab.task_view',
        ],
        'community_reviewer' => [
            'ai_lab.review',
        ],
    ];

    public function up(): void
    {
        foreach (self::PERMISSIONS as $permission) {
            $exists = DB::table('permissions')->where('code', $permission['code'])->exists();
            if (! $exists) {
                DB::table('permissions')->insert([
                    'code' => $permission['code'],
                    'name' => $permission['name'],
                    'group' => 'ai',
                    'description' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        foreach (self::ROLE_PERMISSIONS as $roleCode => $permissionCodes) {
            $roleId = DB::table('roles')->where('code', $roleCode)->value('id');
            if ($roleId === null) {
                continue;
            }
            $permissionIds = DB::table('permissions')->whereIn('code', $permissionCodes)->pluck('id');
            foreach ($permissionIds as $permissionId) {
                $exists = DB::table('permission_role')
                    ->where('role_id', $roleId)
                    ->where('permission_id', $permissionId)
                    ->exists();
                if (! $exists) {
                    DB::table('permission_role')->insert([
                        'role_id' => $roleId,
                        'permission_id' => $permissionId,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        $permissionIds = DB::table('permissions')
            ->whereIn('code', array_column(self::PERMISSIONS, 'code'))
            ->pluck('id');
        if ($permissionIds->isEmpty()) {
            return;
        }
        DB::table('permission_role')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permissions')->whereIn('id', $permissionIds)->delete();
    }
};
