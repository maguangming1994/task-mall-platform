<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campus_channel_identities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('channel_id')->constrained('campus_channels')->restrictOnDelete();
            $t->string('openid_hash', 64);
            $t->text('openid_ciphertext');
            $t->string('union_hash', 64)->nullable()->index();
            $t->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $t->timestamps();
            $t->unique(['channel_id', 'openid_hash']);
            $t->unique(['channel_id', 'user_id']);
        });
        Schema::create('campus_channel_sessions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('identity_id')->constrained('campus_channel_identities')->cascadeOnDelete();
            $t->string('access_hash', 64)->unique();
            $t->string('refresh_hash', 64)->unique();
            $t->timestamp('access_until');
            $t->timestamp('expires_at')->index();
            $t->timestamps();
        });
        Schema::create('user_campus_memberships', function (Blueprint $t) {
            $t->id();
            $t->ulid('public_id')->unique();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->foreignId('campus_id')->constrained()->restrictOnDelete();
            $t->foreignId('channel_id')->constrained('campus_channels')->restrictOnDelete();
            $t->string('status', 16);
            $t->unsignedBigInteger('reviewer_id')->nullable();
            $t->timestamps();
            $t->unique(['user_id', 'campus_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_campus_memberships');
        Schema::dropIfExists('campus_channel_sessions');
        Schema::dropIfExists('campus_channel_identities');
    }
};
