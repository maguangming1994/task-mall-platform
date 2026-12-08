<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const PERMISSION = [
        'code' => 'live_code.manage',
        'name' => '管理活码',
        'group' => 'operations',
    ];

    /** @var list<string> */
    private const ROLES = ['super_admin', 'operations_admin'];

    public function up(): void
    {
        $permissionId = DB::table('permissions')->where('code', self::PERMISSION['code'])->value('id');
        if ($permissionId === null) {
            $permissionId = DB::table('permissions')->insertGetId([
                'code' => self::PERMISSION['code'],
                'name' => self::PERMISSION['name'],
                'group' => self::PERMISSION['group'],
                'description' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        foreach (self::ROLES as $roleCode) {
            $roleId = DB::table('roles')->where('code', $roleCode)->value('id');
            if ($roleId === null) {
                continue;
            }
            if (! DB::table('permission_role')->where('role_id', $roleId)->where('permission_id', $permissionId)->exists()) {
                DB::table('permission_role')->insert([
                    'role_id' => $roleId,
                    'permission_id' => $permissionId,
                ]);
            }
        }
    }

    public function down(): void
    {
        $permissionId = DB::table('permissions')->where('code', self::PERMISSION['code'])->value('id');
        if ($permissionId === null) {
            return;
        }
        DB::table('permission_role')->where('permission_id', $permissionId)->delete();
        DB::table('permissions')->where('id', $permissionId)->delete();
    }
};
