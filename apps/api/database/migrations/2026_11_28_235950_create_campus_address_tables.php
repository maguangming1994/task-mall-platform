<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campus_address_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campus_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('address_mode', 16)->default('default');
            $table->string('delivery_fee_mode', 16)->default('default');
            $table->string('runner_fee_mode', 16)->default('default');
            $table->timestamps();
        });

        Schema::create('campus_address_nodes', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('campus_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('campus_address_nodes')->restrictOnDelete();
            $table->unsignedTinyInteger('level');
            $table->string('name', 80);
            $table->unsignedInteger('delivery_fee_cents')->nullable();
            $table->unsignedInteger('runner_fee_cents')->nullable();
            $table->string('status', 16)->default('active');
            $table->integer('sort_order')->default(0);
            $table->timestamps();

            $table->index(['campus_id', 'status', 'sort_order']);
            $table->index(['parent_id', 'sort_order']);
            $table->unique(['campus_id', 'parent_id', 'name']);
        });

        Schema::table('user_addresses', function (Blueprint $table) {
            $table->foreignId('campus_address_node_id')->nullable()->after('district')->constrained('campus_address_nodes')->nullOnDelete();
            $table->string('campus_address_path', 500)->nullable()->after('campus_address_node_id');
        });

        Schema::table('express_pickup_orders', function (Blueprint $table) {
            $table->foreignId('campus_address_node_id')->nullable()->after('deliver_address')->constrained('campus_address_nodes')->nullOnDelete();
            $table->string('campus_address_path', 500)->nullable()->after('campus_address_node_id');
            $table->unsignedInteger('delivery_fee_cents')->default(0)->after('reward_cents');
            $table->json('campus_address_pricing_snapshot')->nullable()->after('delivery_fee_cents');
        });
    }

    public function down(): void
    {
        Schema::table('express_pickup_orders', function (Blueprint $table) {
            $table->dropForeign(['campus_address_node_id']);
            $table->dropColumn(['campus_address_node_id', 'campus_address_path', 'delivery_fee_cents', 'campus_address_pricing_snapshot']);
        });
        Schema::table('user_addresses', function (Blueprint $table) {
            $table->dropForeign(['campus_address_node_id']);
            $table->dropColumn(['campus_address_node_id', 'campus_address_path']);
        });
        Schema::dropIfExists('campus_address_nodes');
        Schema::dropIfExists('campus_address_settings');
    }
};
