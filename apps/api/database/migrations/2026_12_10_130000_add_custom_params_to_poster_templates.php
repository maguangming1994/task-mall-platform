<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('poster_templates', function (Blueprint $table) {
            // 自定义固定参数：{"service_wechat":"客服微信","activity_code":"口令"}，海报文案中用 {key} 引用
            $table->json('custom_params')->nullable()->after('qrcode_config');
        });
    }

    public function down(): void
    {
        Schema::table('poster_templates', function (Blueprint $table) {
            $table->dropColumn('custom_params');
        });
    }
};
