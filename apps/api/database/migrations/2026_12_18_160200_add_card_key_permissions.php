<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const PERMISSIONS = [
        ['code' => 'card_key.view', 'name' => '查看卡密池、批次与发放记录'],
        ['code' => 'card_key.manage', 'name' => '导入卡密、撤回批次与配置字段'],
        ['code' => 'card_key.decrypt', 'name' => '解密查看卡密明文（需二次确认）'],
    ];

    private const ROLE_PERMISSIONS = [
        'super_admin' => ['card_key.view', 'card_key.manage', 'card_key.decrypt'],
        'platform_admin' => ['card_key.view', 'card_key.manage', 'card_key.decrypt'],
        'operations_admin' => ['card_key.view', 'card_key.manage'],
        'warehouse' => ['card_key.view', 'card_key.manage'],
        'customer_service' => ['card_key.view'],
        'finance' => ['card_key.view'],
        'auditor' => ['card_key.view'],
    ];

    public function up(): void
    {
        foreach (self::PERMISSIONS as $permission) {
            if (! DB::table('permissions')->where('code', $permission['code'])->exists()) {
                DB::table('permissions')->insert($permission + [
                    'group' => 'card_key',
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
            foreach (DB::table('permissions')->whereIn('code', $permissionCodes)->pluck('id') as $permissionId) {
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
