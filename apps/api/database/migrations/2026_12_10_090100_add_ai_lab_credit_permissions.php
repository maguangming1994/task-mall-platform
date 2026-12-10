<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** @var list<array{code: string, name: string}> */
    private const PERMISSIONS = [
        ['code' => 'ai_lab.credit_view', 'name' => '查看 AI 创作点套餐、账户与流水'],
        ['code' => 'ai_lab.credit_purchase', 'name' => '购买与划拨 AI 创作点'],
        ['code' => 'ai_lab.credit_package_manage', 'name' => '管理 AI 创作点套餐'],
        ['code' => 'ai_lab.credit_order_manage', 'name' => '确认 AI 创作点订单支付'],
        ['code' => 'ai_lab.credit_manage', 'name' => '调整与退款 AI 创作点'],
    ];

    /** @var array<string, list<string>> */
    private const ROLE_PERMISSIONS = [
        'operations_admin' => [
            'ai_lab.credit_view',
        ],
        'finance' => [
            'ai_lab.credit_view',
            'ai_lab.credit_purchase',
            'ai_lab.credit_package_manage',
            'ai_lab.credit_order_manage',
            'ai_lab.credit_manage',
        ],
        'customer_service' => [
            'ai_lab.credit_view',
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
