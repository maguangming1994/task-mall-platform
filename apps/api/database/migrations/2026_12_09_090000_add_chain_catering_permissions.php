<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** @var list<array{code: string, name: string}> */
    private const PERMISSIONS = [
        ['code' => 'chain_brand.view', 'name' => '查看连锁品牌'],
        ['code' => 'chain_brand.manage', 'name' => '管理连锁品牌与克隆'],
        ['code' => 'chain_brand.settle', 'name' => '查看连锁品牌汇总结算'],
        ['code' => 'catering.view', 'name' => '查看餐饮公司'],
        ['code' => 'catering.manage', 'name' => '管理餐饮公司与档口归组'],
        ['code' => 'catering.settle', 'name' => '查看餐饮公司汇总结算'],
    ];

    /** @var array<string, list<string>> */
    private const ROLE_PERMISSIONS = [
        'operations_admin' => [
            'chain_brand.view',
            'chain_brand.manage',
            'chain_brand.settle',
            'catering.view',
            'catering.manage',
            'catering.settle',
        ],
        'finance' => [
            'chain_brand.view',
            'chain_brand.settle',
            'catering.view',
            'catering.settle',
        ],
    ];

    public function up(): void
    {
        foreach (self::PERMISSIONS as $permission) {
            $id = DB::table('permissions')->where('code', $permission['code'])->value('id');
            if ($id === null) {
                DB::table('permissions')->insert([
                    'code' => $permission['code'],
                    'name' => $permission['name'],
                    'group' => 'store',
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
                if (! DB::table('permission_role')
                    ->where('role_id', $roleId)
                    ->where('permission_id', $permissionId)
                    ->exists()) {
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
