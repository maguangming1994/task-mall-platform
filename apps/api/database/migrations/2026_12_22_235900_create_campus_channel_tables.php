<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campus_channel_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->boolean('enabled')->default(false);
            $table->unsignedBigInteger('version')->default(1);
            $table->unsignedBigInteger('updated_by_admin_id')->nullable();
            $table->timestamps();
        });
        DB::table('campus_channel_settings')->insert(['id' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Schema::create('campus_channels', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('campus_id')->unique()->constrained()->restrictOnDelete();
            $table->string('appid', 18)->unique();
            $table->string('name', 60);
            $table->text('secret_ciphertext');
            $table->boolean('enabled')->default(false);
            $table->timestamps();
        });
        Schema::create('campus_channel_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_id');
            $table->uuid('request_key');
            $table->string('fingerprint', 64);
            $table->unsignedBigInteger('version')->unique();
            $table->timestamp('created_at');
            $table->unique(['admin_id', 'request_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campus_channel_events');
        Schema::dropIfExists('campus_channels');
        Schema::dropIfExists('campus_channel_settings');
    }
};
