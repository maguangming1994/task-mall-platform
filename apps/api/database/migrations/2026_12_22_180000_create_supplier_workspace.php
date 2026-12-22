<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $t) {
            $t->id();
            $t->string('code', 32)->unique();
            $t->string('name', 100);
            $t->string('kind', 16);
            $t->string('identity_hash', 64)->unique();
            $t->text('identity_encrypted');
            $t->text('contact_encrypted');
            $t->json('services');
            $t->string('status', 24)->default('pending')->index();
            $t->string('source', 24);
            $t->unsignedBigInteger('inviter_id')->nullable();
            $t->string('reason', 300)->nullable();
            $t->timestamps();
        });
        Schema::create('supplier_accounts', function (Blueprint $t) {
            $t->id();
            $t->string('login', 48)->unique();
            $t->string('password');
            $t->timestamps();
        });
        Schema::create('supplier_members', function (Blueprint $t) {
            $t->id();
            $t->foreignId('supplier_id')->constrained();
            $t->foreignId('account_id')->constrained('supplier_accounts');
            $t->string('role', 24);
            $t->boolean('enabled')->default(true);
            $t->unique(['supplier_id', 'account_id']);
        });
        Schema::create('supplier_sessions', function (Blueprint $t) {
            $t->string('digest', 64)->primary();
            $t->foreignId('member_id')->constrained('supplier_members');
            $t->timestamp('expires_at')->index();
        });
        Schema::create('supplier_invites', function (Blueprint $t) {
            $t->id();
            $t->string('digest', 64)->unique();
            $t->foreignId('supplier_id')->nullable()->constrained();
            $t->string('role', 24);
            $t->unsignedBigInteger('issuer_id');
            $t->timestamp('expires_at');
            $t->timestamp('used_at')->nullable();
        });
        Schema::create('supplier_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('supplier_id')->nullable()->constrained();
            $t->string('actor', 32);
            $t->string('action', 64);
            $t->string('subject', 80)->nullable();
            $t->timestamp('created_at');
        });
        Schema::create('supplier_offers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('supplier_id')->constrained();
            $t->string('sku', 48);
            $t->string('name', 100);
            $t->integer('cost_cents');
            $t->integer('stock');
            $t->string('status', 24)->default('pending');
            $t->string('reason', 300)->nullable();
            $t->timestamps();
            $t->unique(['supplier_id', 'sku']);
        });
    }

    public function down(): void
    {
        foreach (['supplier_offers', 'supplier_events', 'supplier_invites', 'supplier_sessions', 'supplier_members', 'supplier_accounts', 'suppliers'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
