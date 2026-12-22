<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplier_purchases', function (Blueprint $t) {
            $t->integer('return_units')->nullable();
        });
        Schema::table('supplier_statements', function (Blueprint $t) {
            $t->bigInteger('credit_cents')->default(0);
            $t->string('refund_receipt', 100)->nullable()->unique();
        });
        Schema::create('supplier_deposit_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('statement_id')->constrained('supplier_statements');
            $t->string('kind', 20);
            $t->bigInteger('amount_cents');
            $t->string('reference', 100)->unique();
            $t->string('actor', 48);
            $t->timestamp('created_at');
            $t->unique(['statement_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_deposit_entries');
        Schema::table('supplier_statements', function (Blueprint $t) {
            $t->dropUnique(['refund_receipt']);
        });
        Schema::table('supplier_statements', function (Blueprint $t) {
            $t->dropColumn(['credit_cents', 'refund_receipt']);
        });
        Schema::table('supplier_purchases', function (Blueprint $t) {
            $t->dropColumn('return_units');
        });
    }
};
