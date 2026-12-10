<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /** @var list<array{code: string, name: string}> */
    private const PERMISSIONS = [
        ['code' => 'ai_lab.credit_view', 'name' => '查看 AI 创作点账户与流水'],
        ['code' => 'ai_lab.credit_purchase', 'name' => '购买与分配 AI 创作点'],
        ['code' => 'ai_lab.credit_manage', 'name' => '管理 AI 创作点账户与退款'],
        ['code' => 'ai_lab.credit_package_manage', 'name' => '管理 AI 创作点套餐'],
        ['code' => 'ai_lab.credit_order_manage', 'name' => '确认 AI 创作点订单收款'],
    ];

    /** @var array<string, list<string>> */
    private const ROLE_PERMISSIONS = [
        'operations_admin' => [
            'ai_lab.credit_view',
            'ai_lab.credit_purchase',
            'ai_lab.credit_manage',
            'ai_lab.credit_package_manage',
            'ai_lab.credit_order_manage',
        ],
        'finance' => [
            'ai_lab.credit_view',
            'ai_lab.credit_manage',
            'ai_lab.credit_package_manage',
            'ai_lab.credit_order_manage',
        ],
        'campus_agent' => [
            'ai_lab.credit_view',
            'ai_lab.credit_purchase',
        ],
        'region_agent' => [
            'ai_lab.credit_view',
            'ai_lab.credit_purchase',
        ],
        'customer_service' => [
            'ai_lab.credit_view',
        ],
    ];

    public function up(): void
    {
        Schema::create('ai_lab_credit_packages', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->string('code', 40)->unique();
            $table->string('name', 80);
            $table->string('description', 255)->nullable();
            $table->unsignedBigInteger('price_cents')->default(0);
            $table->unsignedBigInteger('credits')->default(0);
            $table->unsignedBigInteger('bonus_credits')->default(0);
            $table->unsignedSmallInteger('validity_days')->default(0);
            $table->string('status', 16)->default('active');
            $table->integer('sort_weight')->default(0);
            $table->unsignedBigInteger('created_by_admin_id')->nullable();
            $table->timestamps();

            $table->index(['status', 'sort_weight']);
        });

        Schema::create('ai_lab_credit_accounts', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->string('scope_type', 10);
            $table->unsignedBigInteger('scope_id');
            $table->unsignedBigInteger('balance')->default(0);
            $table->unsignedBigInteger('reserved_units')->default(0);
            $table->unsignedBigInteger('total_purchased')->default(0);
            $table->unsignedBigInteger('total_allocated_in')->default(0);
            $table->unsignedBigInteger('total_allocated_out')->default(0);
            $table->unsignedBigInteger('total_consumed')->default(0);
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->unique(['scope_type', 'scope_id'], 'ai_lab_credit_accounts_unique');
        });

        Schema::create('ai_lab_credit_orders', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->unsignedBigInteger('buyer_admin_id');
            $table->unsignedBigInteger('package_id')->nullable();
            $table->string('package_code', 40);
            $table->string('package_name', 80);
            $table->unsignedBigInteger('price_cents');
            $table->unsignedBigInteger('credits');
            $table->unsignedBigInteger('bonus_credits')->default(0);
            $table->unsignedBigInteger('total_credits');
            $table->string('status', 20)->default('pending_payment');
            $table->string('payment_method', 20)->default('offline_transfer');
            $table->string('payment_reference', 120)->nullable();
            $table->string('remark', 255)->nullable();
            $table->unsignedBigInteger('operator_admin_id')->nullable();
            $table->char('idempotency_key_hash', 64)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('credited_at')->nullable();
            $table->timestamp('canceled_at')->nullable();
            $table->timestamps();

            $table->unique(['buyer_admin_id', 'idempotency_key_hash'], 'ai_lab_credit_orders_idempotency_unique');
            $table->index(['buyer_admin_id', 'created_at']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('ai_lab_credit_allocations', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->unsignedBigInteger('from_admin_id');
            $table->unsignedBigInteger('to_store_id');
            $table->unsignedBigInteger('units');
            $table->string('status', 16)->default('completed');
            $table->string('remark', 255)->nullable();
            $table->unsignedBigInteger('operator_admin_id')->nullable();
            $table->char('idempotency_key_hash', 64)->nullable();
            $table->timestamps();

            $table->unique(['from_admin_id', 'idempotency_key_hash'], 'ai_lab_credit_allocations_idempotency_unique');
            $table->index(['from_admin_id', 'created_at']);
            $table->index(['to_store_id', 'created_at']);
        });

        Schema::create('ai_lab_credit_ledger', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->unsignedBigInteger('account_id');
            $table->string('scope_type', 10);
            $table->unsignedBigInteger('scope_id');
            $table->string('type', 24);
            $table->bigInteger('units');
            $table->unsignedBigInteger('balance_after')->default(0);
            $table->unsignedBigInteger('task_id')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('allocation_id')->nullable();
            $table->string('counterparty_scope_type', 10)->nullable();
            $table->unsignedBigInteger('counterparty_scope_id')->nullable();
            $table->unsignedBigInteger('operator_admin_id')->nullable();
            $table->string('idempotency_key', 120)->unique();
            $table->string('reason', 255)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['scope_type', 'scope_id', 'created_at'], 'ai_lab_credit_ledger_scope_index');
            $table->index('task_id');
            $table->index('order_id');
        });

        Schema::table('ai_lab_tasks', function (Blueprint $table): void {
            $table->string('billing_mode', 16)->default('free_quota')->after('quota_units');
            $table->unsignedBigInteger('credit_units')->default(0)->after('billing_mode');
            $table->json('billing_snapshot')->nullable()->after('credit_units');
            $table->index(['billing_mode', 'created_at']);
        });

        foreach (self::PERMISSIONS as $permission) {
            if (DB::table('permissions')->where('code', $permission['code'])->exists()) {
                continue;
            }
            DB::table('permissions')->insert([
                'code' => $permission['code'],
                'name' => $permission['name'],
                'group' => 'ai',
                'description' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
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

        $packages = [
            ['code' => 'starter', 'name' => '轻量包', 'description' => '适合单店试用', 'price_cents' => 10000, 'credits' => 1000, 'bonus_credits' => 0, 'sort_weight' => 10],
            ['code' => 'standard', 'name' => '标准包', 'description' => '适合日常门店使用', 'price_cents' => 45000, 'credits' => 5000, 'bonus_credits' => 500, 'sort_weight' => 20],
            ['code' => 'pro', 'name' => '专业包', 'description' => '适合多门店代理', 'price_cents' => 160000, 'credits' => 20000, 'bonus_credits' => 3000, 'sort_weight' => 30],
            ['code' => 'flagship', 'name' => '旗舰包', 'description' => '适合区域代理', 'price_cents' => 350000, 'credits' => 50000, 'bonus_credits' => 8000, 'sort_weight' => 40],
        ];
        foreach ($packages as $package) {
            DB::table('ai_lab_credit_packages')->updateOrInsert(
                ['code' => $package['code']],
                $package + [
                    'public_id' => (string) Str::ulid(),
                    'status' => 'active',
                    'validity_days' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            );
        }
    }

    public function down(): void
    {
        Schema::table('ai_lab_tasks', function (Blueprint $table): void {
            $table->dropIndex(['billing_mode', 'created_at']);
            $table->dropColumn(['billing_mode', 'credit_units', 'billing_snapshot']);
        });

        Schema::dropIfExists('ai_lab_credit_ledger');
        Schema::dropIfExists('ai_lab_credit_allocations');
        Schema::dropIfExists('ai_lab_credit_orders');
        Schema::dropIfExists('ai_lab_credit_accounts');
        Schema::dropIfExists('ai_lab_credit_packages');

        $permissionIds = DB::table('permissions')
            ->whereIn('code', array_column(self::PERMISSIONS, 'code'))
            ->pluck('id');
        if ($permissionIds->isNotEmpty()) {
            DB::table('permission_role')->whereIn('permission_id', $permissionIds)->delete();
            DB::table('permissions')->whereIn('id', $permissionIds)->delete();
        }
    }
};
