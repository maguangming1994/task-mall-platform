<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const PERMISSIONS = [
        ['code' => 'short_drama.view', 'name' => '查看短剧项目、任务与流水'],
        ['code' => 'short_drama.manage', 'name' => '创建、取消与重试短剧项目'],
        ['code' => 'short_drama.review', 'name' => '审核短剧成片'],
        ['code' => 'short_drama.tenant_manage', 'name' => '管理短剧租户与额度'],
        ['code' => 'short_drama.provider_manage', 'name' => '管理短剧生成供应商'],
    ];

    private const ROLE_PERMISSIONS = [
        'super_admin' => [
            'short_drama.view',
            'short_drama.manage',
            'short_drama.review',
            'short_drama.tenant_manage',
            'short_drama.provider_manage',
        ],
        'operations_admin' => [
            'short_drama.view',
            'short_drama.manage',
            'short_drama.review',
            'short_drama.tenant_manage',
            'short_drama.provider_manage',
        ],
        'community_reviewer' => ['short_drama.view', 'short_drama.review'],
        'customer_service' => ['short_drama.view'],
    ];

    public function up(): void
    {
        foreach (self::PERMISSIONS as $permission) {
            if (! DB::table('permissions')->where('code', $permission['code'])->exists()) {
                DB::table('permissions')->insert($permission + [
                    'group' => 'short_drama',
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
                DB::table('permission_role')->insertOrIgnore([
                    'role_id' => $roleId,
                    'permission_id' => $permissionId,
                ]);
            }
        }
    }

    public function down(): void
    {
        $permissionIds = DB::table('permissions')
            ->whereIn('code', array_column(self::PERMISSIONS, 'code'))
            ->pluck('id');
        DB::table('permission_role')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permissions')->whereIn('id', $permissionIds)->delete();
    }
};
