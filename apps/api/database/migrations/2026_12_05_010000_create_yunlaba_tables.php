<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('yunlaba_store_mappings', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->string('kind', 16);
            $table->foreignId('store_id')->nullable()->constrained('stores')->restrictOnDelete();
            $table->foreignId('campus_id')->nullable()->constrained('campuses')->restrictOnDelete();
            $table->string('source', 80);
            $table->string('uuid', 128)->nullable();
            $table->string('external_shop_id', 128)->nullable();
            $table->string('status', 24)->default('pending')->index();
            $table->foreignId('authorized_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('authorized_at')->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();
            $table->unique(['kind', 'store_id', 'campus_id'], 'yunlaba_mapping_business_unique');
            $table->unique(['source', 'external_shop_id'], 'yunlaba_mapping_external_unique');
        });

        Schema::create('yunlaba_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('mapping_id')->nullable()->constrained('yunlaba_store_mappings')->nullOnDelete();
            $table->foreignId('express_pickup_order_id')->nullable()->constrained('express_pickup_orders')->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('orders')->restrictOnDelete();
            $table->foreignId('store_id')->nullable()->constrained('stores')->restrictOnDelete();
            $table->string('external_order_no', 128)->nullable()->index();
            $table->string('status', 32)->default('pending')->index();
            $table->string('rider_name', 80)->nullable();
            $table->string('rider_phone', 40)->nullable();
            $table->decimal('rider_latitude', 10, 7)->nullable();
            $table->decimal('rider_longitude', 10, 7)->nullable();
            $table->timestampTz('last_event_at')->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();
            $table->unique('express_pickup_order_id');
            $table->unique(['order_id', 'store_id']);
        });

        Schema::create('yunlaba_push_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('delivery_id')->nullable()->constrained('yunlaba_deliveries')->nullOnDelete();
            $table->string('action', 24);
            $table->string('idempotency_key', 191)->unique();
            $table->json('payload')->nullable();
            $table->json('response')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->string('status', 24)->default('pending')->index();
            $table->timestampTz('next_retry_at')->nullable()->index();
            $table->text('last_error')->nullable();
            $table->timestampTz('dispatched_at')->nullable();
            $table->timestampTz('succeeded_at')->nullable();
            $table->timestamps();
        });

        Schema::create('yunlaba_callback_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('delivery_id')->nullable()->constrained('yunlaba_deliveries')->nullOnDelete();
            $table->char('event_hash', 64)->unique();
            $table->boolean('signature_valid')->default(false);
            $table->json('payload');
            $table->string('result', 32)->default('received')->index();
            $table->string('message', 500)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('yunlaba_callback_logs');
        Schema::dropIfExists('yunlaba_push_records');
        Schema::dropIfExists('yunlaba_deliveries');
        Schema::dropIfExists('yunlaba_store_mappings');
    }
};
