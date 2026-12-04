<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wechat_payment_credentials', function (Blueprint $table): void {
            $table->text('api_key')->nullable()->after('provider');
            $table->longText('merchant_certificate')->nullable()->after('merchant_private_key');
        });
    }

    public function down(): void
    {
        Schema::table('wechat_payment_credentials', function (Blueprint $table): void {
            $table->dropColumn(['api_key', 'merchant_certificate']);
        });
    }
};
