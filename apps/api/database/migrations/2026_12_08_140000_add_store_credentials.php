<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table): void {
            $table->string('business_license_url', 1500)->nullable()->after('food_license_expire_at');
            $table->string('food_license_url', 1500)->nullable()->after('business_license_url');
            $table->json('environment_images')->nullable()->after('food_license_url');
            $table->timestampTz('credentials_updated_at')->nullable()->after('environment_images');
        });
    }

    public function down(): void
    {
        Schema::table('stores', function (Blueprint $table): void {
            $table->dropColumn([
                'business_license_url', 'food_license_url', 'environment_images', 'credentials_updated_at',
            ]);
        });
    }
};
