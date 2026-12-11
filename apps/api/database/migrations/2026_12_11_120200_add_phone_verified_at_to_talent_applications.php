<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 记录达人入驻时手机号通过短信验证码校验的时间，便于审核与追溯。
        Schema::table('talent_applications', function (Blueprint $table): void {
            $table->timestampTz('phone_verified_at')->nullable()->after('phone_hash');
        });
    }

    public function down(): void
    {
        Schema::table('talent_applications', function (Blueprint $table): void {
            $table->dropColumn('phone_verified_at');
        });
    }
};
