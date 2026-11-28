<?php

use App\Modules\Settings\Models\SystemSettingDefinition;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->string('product_type', 24)->default('retail')->index()->after('product_category_id');
        });

        SystemSettingDefinition::query()->updateOrCreate(
            ['setting_key' => 'region_dealer.purchase_discounts'],
            [
                'group_code' => 'mall',
                'name' => '省市区经销商进货折扣',
                'description' => '省级、市级、区县级经销商从平台进货的折扣；发布后仅影响新进货单，历史订单保留价格快照。',
                'value_type' => 'object',
                'unit' => '万分比',
                'options' => null,
                'validation_rules' => [
                    'required_keys' => ['province_bps', 'city_bps', 'district_bps'],
                    'properties' => [
                        'province_bps' => ['type' => 'integer', 'min' => 1, 'max' => 10000],
                        'city_bps' => ['type' => 'integer', 'min' => 1, 'max' => 10000],
                        'district_bps' => ['type' => 'integer', 'min' => 1, 'max' => 10000],
                    ],
                ],
                'default_value' => ['province_bps' => 9000, 'city_bps' => 9300, 'district_bps' => 9500],
                'risk_level' => 'normal',
                'enabled' => true,
            ],
        );

        Schema::create('dealer_purchase_orders', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->string('order_no', 40)->unique();
            $table->foreignId('dealer_admin_user_id')->constrained('admin_users')->restrictOnDelete();
            $table->string('status', 32)->default('pending_payment')->index();
            $table->string('dealer_level', 16);
            $table->unsignedInteger('discount_bps');
            $table->unsignedBigInteger('retail_amount');
            $table->unsignedBigInteger('purchase_amount');
            $table->string('recipient_name', 80);
            $table->string('recipient_phone', 30);
            $table->string('shipping_address', 500);
            $table->string('remark', 500)->nullable();
            $table->string('payment_reference', 100)->nullable();
            $table->char('idempotency_key_hash', 64);
            $table->unsignedBigInteger('lock_version')->default(1);
            $table->foreignId('confirmed_by_admin_id')->nullable()->constrained('admin_users')->restrictOnDelete();
            $table->timestampTz('paid_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestamps();
            $table->unique(['dealer_admin_user_id', 'idempotency_key_hash'], 'dealer_purchase_idempotency_unique');
            $table->index(['dealer_admin_user_id', 'created_at'], 'dealer_purchase_dealer_created_index');
        });

        Schema::create('dealer_purchase_order_items', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('dealer_purchase_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_sku_id')->constrained()->restrictOnDelete();
            $table->char('product_public_id', 26);
            $table->char('sku_public_id', 26);
            $table->string('product_name', 160);
            $table->string('sku_name', 160);
            $table->json('specs_snapshot');
            $table->string('dealer_level', 16);
            $table->unsignedInteger('discount_bps');
            $table->unsignedBigInteger('retail_unit_amount');
            $table->unsignedBigInteger('purchase_unit_amount');
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('retail_subtotal');
            $table->unsignedBigInteger('purchase_subtotal');
            $table->timestamps();
        });

        Schema::create('dealer_inventory_reservations', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('dealer_purchase_order_item_id')->constrained()->restrictOnDelete()->unique();
            $table->foreignId('inventory_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->string('status', 24)->default('reserved')->index();
            $table->timestampTz('consumed_at')->nullable();
            $table->timestampTz('released_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dealer_inventory_reservations');
        Schema::dropIfExists('dealer_purchase_order_items');
        Schema::dropIfExists('dealer_purchase_orders');
        Schema::table('products', function (Blueprint $table): void {
            $table->dropIndex(['product_type']);
            $table->dropColumn('product_type');
        });
    }
};
