<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chain_brands', function (Blueprint $table): void {
            $table->id();
            $table->string('public_id', 64)->unique();
            $table->string('name', 120);
            $table->string('logo_url', 1000)->nullable();
            $table->text('description')->nullable();
            $table->string('contact_name', 60)->nullable();
            $table->string('contact_phone', 40)->nullable();
            $table->string('status', 20)->default('active');
            $table->unsignedInteger('commission_rate_bps')->nullable();
            $table->foreignId('template_store_id')->nullable()->constrained('stores')->nullOnDelete();
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();

            $table->index('name');
            $table->index('status');
        });

        Schema::create('catering_companies', function (Blueprint $table): void {
            $table->id();
            $table->string('public_id', 64)->unique();
            $table->string('name', 160);
            $table->foreignId('campus_id')->constrained('campuses')->restrictOnDelete();
            $table->string('contact_name', 60)->nullable();
            $table->string('contact_phone', 40)->nullable();
            $table->string('license_no', 100)->nullable();
            $table->date('license_expire_at')->nullable();
            $table->string('status', 20)->default('active');
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();

            $table->index('campus_id');
            $table->index(['campus_id', 'status']);
        });

        Schema::table('stores', function (Blueprint $table): void {
            $table->foreignId('chain_brand_id')->nullable()->after('campus_id')
                ->constrained('chain_brands')->nullOnDelete();
            $table->foreignId('catering_company_id')->nullable()->after('chain_brand_id')
                ->constrained('catering_companies')->nullOnDelete();
        });

        Schema::create('store_clone_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('chain_brand_id')->constrained('chain_brands')->cascadeOnDelete();
            $table->foreignId('source_store_id')->constrained('stores')->nullOnDelete();
            $table->foreignId('target_store_id')->nullable()->constrained('stores')->nullOnDelete();
            $table->foreignId('target_campus_id')->constrained('campuses')->restrictOnDelete();
            $table->string('status', 20);
            $table->text('error')->nullable();
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['chain_brand_id', 'created_at']);
        });

        // 幂等写入新权限码并授权给相关角色（已部署库无需重跑 seeder）
        $permissions = [
            ['code' => 'chain_brand.view', 'name' => '查看连锁品牌', 'group' => 'store'],
            ['code' => 'chain_brand.manage', 'name' => '管理连锁品牌与克隆', 'group' => 'store'],
            ['code' => 'chain_brand.settle', 'name' => '查看连锁品牌汇总结算', 'group' => 'store'],
            ['code' => 'catering.view', 'name' => '查看餐饮公司', 'group' => 'store'],
            ['code' => 'catering.manage', 'name' => '管理餐饮公司与档口归组', 'group' => 'store'],
            ['code' => 'catering.settle', 'name' => '查看餐饮公司汇总结算', 'group' => 'store'],
        ];

        $permissionIds = [];
        foreach ($permissions as $permission) {
            $id = DB::table('permissions')->where('code', $permission['code'])->value('id');
            if (! $id) {
                $id = DB::table('permissions')->insertGetId($permission);
            }
            $permissionIds[$permission['code']] = (int) $id;
        }

        $roleGrants = [
            'super_admin' => ['chain_brand.view', 'chain_brand.manage', 'chain_brand.settle', 'catering.view', 'catering.manage', 'catering.settle'],
            'operations_admin' => ['chain_brand.view', 'chain_brand.manage', 'chain_brand.settle', 'catering.view', 'catering.manage', 'catering.settle'],
            'finance' => ['chain_brand.view', 'chain_brand.settle', 'catering.view', 'catering.settle'],
        ];
        foreach ($roleGrants as $roleCode => $codes) {
            $roleId = DB::table('roles')->where('code', $roleCode)->value('id');
            if (! $roleId) {
                continue;
            }
            foreach ($codes as $code) {
                DB::table('permission_role')->insertOrIgnore([
                    'permission_id' => $permissionIds[$code],
                    'role_id' => (int) $roleId,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('store_clone_logs', static function (Blueprint $table): void {
            $table->dropForeign(['chain_brand_id']);
            $table->dropForeign(['source_store_id']);
            $table->dropForeign(['target_store_id']);
            $table->dropForeign(['target_campus_id']);
            $table->dropForeign(['created_by_admin_id']);
        });
        Schema::table('stores', static function (Blueprint $table): void {
            $table->dropForeign(['chain_brand_id']);
            $table->dropForeign(['catering_company_id']);
            $table->dropColumn(['chain_brand_id', 'catering_company_id']);
        });
        Schema::dropIfExists('store_clone_logs');
        Schema::dropIfExists('catering_companies');
        Schema::dropIfExists('chain_brands');

        DB::table('permission_role')->whereIn('permission_id', function ($query): void {
            $query->select('id')->from('permissions')->whereIn('code', [
                'chain_brand.view', 'chain_brand.manage', 'chain_brand.settle',
                'catering.view', 'catering.manage', 'catering.settle',
            ]);
        })->delete();
        DB::table('permissions')->whereIn('code', [
            'chain_brand.view', 'chain_brand.manage', 'chain_brand.settle',
            'catering.view', 'catering.manage', 'catering.settle',
        ])->delete();
    }
};
