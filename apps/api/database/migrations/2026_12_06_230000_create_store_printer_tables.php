<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_printers', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 60);
            $table->string('vendor', 16);
            $table->string('sn', 64);
            $table->string('username', 64)->nullable();
            $table->text('secret_encrypted')->nullable();
            $table->unsignedSmallInteger('paper_width')->default(58);
            $table->text('template')->nullable();
            $table->boolean('is_default')->default(false);
            $table->string('status', 16)->default('enabled');
            $table->timestampTz('last_test_at')->nullable();
            $table->string('last_test_status', 16)->nullable();
            $table->string('last_test_message', 300)->nullable();
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignId('updated_by_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['vendor', 'sn']);
            $table->index(['store_id', 'status']);
            $table->index(['store_id', 'is_default']);
        });

        Schema::create('store_printer_print_jobs', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('store_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('printer_id')->nullable()->constrained('store_printers')->nullOnDelete();
            $table->foreignId('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->string('business_type', 32)->default('store_order');
            $table->string('business_id', 26);
            $table->string('source', 16)->default('auto');
            $table->char('dedupe_key', 64)->nullable()->unique();
            $table->text('content');
            $table->string('status', 16)->default('pending')->index();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('error_message', 500)->nullable();
            $table->timestampTz('printed_at')->nullable();
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();

            $table->index(['store_id', 'created_at']);
            $table->index('order_id');
            $table->index(['business_type', 'business_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_printer_print_jobs');
        Schema::dropIfExists('store_printers');
    }
};
