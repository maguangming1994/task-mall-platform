<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const PERMISSION = [
        'code' => 'store.manager_portal',
        'name' => '店长PC工作台',
        'group' => 'store',
    ];

    private const ROLE = [
        'code' => 'store_manager',
        'name' => '店长',
        'scope' => 'global',
    ];

    public function up(): void
    {
        $permissionId = DB::table('permissions')->where('code', self::PERMISSION['code'])->value('id');
        if ($permissionId === null) {
            $permissionId = DB::table('permissions')->insertGetId([
                'code' => self::PERMISSION['code'],
                'name' => self::PERMISSION['name'],
                'group' => self::PERMISSION['group'],
                'description' => '使用手机号登录PC后台，仅操作自己负责的门店。',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $roleId = DB::table('roles')->where('code', self::ROLE['code'])->value('id');
        if ($roleId === null) {
            $roleId = DB::table('roles')->insertGetId([
                'code' => self::ROLE['code'],
                'name' => self::ROLE['name'],
                'description' => '门店店长/店主PC端工作台账号。',
                'system_role' => true,
                'scope' => self::ROLE['scope'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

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

    public function down(): void
    {
        $permissionId = DB::table('permissions')->where('code', self::PERMISSION['code'])->value('id');
        $roleId = DB::table('roles')->where('code', self::ROLE['code'])->value('id');
        if ($roleId !== null) {
            DB::table('permission_role')->where('role_id', $roleId)->delete();
            DB::table('admin_user_role')->where('role_id', $roleId)->delete();
            DB::table('roles')->where('id', $roleId)->delete();
        }
        if ($permissionId !== null) {
            DB::table('permission_role')->where('permission_id', $permissionId)->delete();
            DB::table('permissions')->where('id', $permissionId)->delete();
        }
    }
};
