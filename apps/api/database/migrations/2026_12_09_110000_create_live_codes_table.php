<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 活码：后台自定义标题与目标二维码，生成的小程序码扫码后展示该二维码
        Schema::create('live_codes', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->string('title', 60);
            $table->string('qr_image_url', 500);
            $table->string('status', 16)->default('active')->index()->comment('active/disabled');
            $table->unsignedInteger('scan_count')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('live_codes');
    }
};
