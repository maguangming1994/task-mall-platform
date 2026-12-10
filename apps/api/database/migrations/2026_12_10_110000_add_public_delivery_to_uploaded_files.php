<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('uploaded_files', function (Blueprint $table): void {
            // 帖子等公开媒体的 CDN 直链；为空表示仍走受控代理访问。
            $table->string('public_url', 1500)->nullable()->after('quarantine_path');
        });

        Schema::table('media_storage_migrations', function (Blueprint $table): void {
            $table->unsignedBigInteger('total_files')->default(0)->after('total_assets');
            $table->unsignedBigInteger('processed_files')->default(0)->after('processed_assets');
            $table->unsignedBigInteger('failed_files')->default(0)->after('failed_assets');
        });
    }

    public function down(): void
    {
        Schema::table('uploaded_files', function (Blueprint $table): void {
            $table->dropColumn('public_url');
        });

        Schema::table('media_storage_migrations', function (Blueprint $table): void {
            $table->dropColumn(['total_files', 'processed_files', 'failed_files']);
        });
    }
};
