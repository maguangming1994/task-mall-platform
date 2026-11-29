<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('community_ad_packages', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->string('scene', 24);
            $table->string('name', 60);
            $table->unsignedSmallInteger('days');
            $table->unsignedInteger('price_cents');
            $table->boolean('enabled')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['scene', 'enabled', 'sort_order']);
        });

        Schema::create('community_ad_campaigns', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('section', 32)->default('business_promotion');
            $table->text('content');
            $table->json('images')->nullable();
            $table->unsignedInteger('amount_cents');
            $table->string('status', 24)->index();
            $table->string('payment_method', 16)->nullable();
            $table->foreignId('payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->timestampTz('submitted_at')->nullable();
            $table->foreignId('reviewed_by_admin_id')->nullable()->constrained('admin_users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->char('idempotency_key_hash', 64)->unique();
            $table->timestamps();
            $table->index(['user_id', 'status', 'created_at']);
        });

        Schema::create('community_ad_campaign_schools', function (Blueprint $table) {
            $table->id();
            $table->foreignId('community_ad_campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campus_id')->constrained('campuses')->restrictOnDelete();
            $table->string('campus_name', 160);
            $table->string('city', 64)->nullable();
            $table->unsignedSmallInteger('days');
            $table->unsignedInteger('price_cents');
            $table->string('status', 24)->default('queued')->index();
            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('ends_at')->nullable();
            $table->timestamps();
            $table->unique(['community_ad_campaign_id', 'campus_id']);
            $table->index(['campus_id', 'status', 'ends_at']);
        });

        Schema::create('community_post_pins', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('community_post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('package_id')->constrained('community_ad_packages')->restrictOnDelete();
            $table->unsignedSmallInteger('days');
            $table->unsignedInteger('amount_cents');
            $table->string('status', 24)->index();
            $table->string('payment_method', 16)->nullable();
            $table->foreignId('payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('ends_at')->nullable()->index();
            $table->foreignId('reviewed_by_admin_id')->nullable()->constrained('admin_users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->char('idempotency_key_hash', 64)->unique();
            $table->timestamps();
            $table->index(['community_post_id', 'status']);
            $table->index(['user_id', 'status']);
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('community_post_pin_id')->nullable()->after('course_enrollment_id')->constrained('community_post_pins')->nullOnDelete();
            $table->foreignId('community_ad_campaign_id')->nullable()->after('community_post_pin_id')->constrained('community_ad_campaigns')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('community_ad_campaign_id');
            $table->dropConstrainedForeignId('community_post_pin_id');
        });
        Schema::dropIfExists('community_post_pins');
        Schema::dropIfExists('community_ad_campaign_schools');
        Schema::dropIfExists('community_ad_campaigns');
        Schema::dropIfExists('community_ad_packages');
    }
};
