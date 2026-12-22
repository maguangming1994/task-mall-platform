<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_ratings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('supplier_id')->constrained();
            $t->string('grade', 32);
            $t->boolean('blocked');
            $t->string('reason', 300);
            $t->foreignId('admin_id')->constrained('admin_users');
            $t->timestamp('created_at');
            $t->index(['supplier_id', 'id']);
        });
        Schema::create('supplier_integrations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('supplier_id')->unique()->constrained();
            $t->string('public_key', 64)->nullable()->unique();
            $t->foreignId('member_id')->constrained('supplier_members');
            $t->timestamps();
        });
        Schema::create('supplier_request_nonces', function (Blueprint $t) {
            $t->id();
            $t->string('digest', 64)->unique();
            $t->timestamp('expires_at')->index();
        });
        Schema::create('supplier_purchases', function (Blueprint $t) {
            $t->id();
            $t->string('public_id', 26)->unique();
            $t->foreignId('supplier_id')->constrained();
            $t->foreignId('offer_id')->constrained('supplier_offers');
            $t->string('reference', 64)->unique();
            $t->string('sku', 48);
            $t->integer('quantity');
            $t->integer('original_quantity');
            $t->string('root_reference', 64)->index();
            $t->string('before_return', 32)->nullable();
            $t->string('dispute', 300)->nullable();
            $t->string('resolution', 300)->nullable();
            $t->integer('cost_cents');
            $t->string('status', 32);
            $t->string('tracking', 100)->nullable();
            $t->string('return_reason', 300)->nullable();
            $t->timestamps();
            $t->index(['supplier_id', 'status']);
        });
        Schema::create('supplier_statements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_id')->unique()->constrained('supplier_purchases');
            $t->string('contract', 80);
            $t->integer('cycle_days');
            $t->date('due_on');
            $t->bigInteger('amount_cents');
            $t->bigInteger('deposit_required_cents');
            $t->string('deposit_receipt', 100)->nullable();
            $t->string('invoice', 80)->nullable()->unique();
            $t->string('receipt', 100)->nullable()->unique();
            $t->string('status', 24);
            $t->unsignedInteger('attempt')->default(0);
            $t->timestamps();
        });
        Schema::create('supplier_statement_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('statement_id')->constrained('supplier_statements');
            $t->string('actor', 48);
            $t->string('action', 24);
            $t->integer('attempt');
            $t->string('note', 300);
            $t->timestamp('created_at');
            $t->unique(['statement_id', 'action', 'attempt']);
        });
        Schema::create('supplier_purchase_ledger', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_id')->constrained('supplier_purchases');
            $t->string('kind', 32);
            $t->bigInteger('amount_cents');
            $t->string('actor', 48);
            $t->timestamp('created_at');
            $t->unique(['purchase_id', 'kind']);
        });
        Schema::create('supplier_purchase_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_id')->constrained('supplier_purchases');
            $t->string('actor', 48);
            $t->string('action', 32);
            $t->integer('quantity');
            $t->string('status', 32);
            $t->timestamp('created_at');
            $t->timestamp('acknowledged_at')->nullable();
            $t->unsignedInteger('push_attempts')->default(0);
            $t->timestamp('next_push')->nullable();
            $t->timestamp('pushed_at')->nullable();
            $t->unique(['purchase_id', 'action']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_purchase_events');
        Schema::dropIfExists('supplier_purchase_ledger');
        Schema::dropIfExists('supplier_statement_events');
        Schema::dropIfExists('supplier_statements');
        Schema::dropIfExists('supplier_purchases');
        Schema::dropIfExists('supplier_request_nonces');
        Schema::dropIfExists('supplier_integrations');
        Schema::dropIfExists('supplier_ratings');
    }
};
