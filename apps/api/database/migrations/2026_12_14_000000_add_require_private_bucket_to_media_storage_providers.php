<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media_storage_providers', function (Blueprint $table): void {
            // 默认允许单桶：私有桶留空即回落公共素材桶；开启后强制独立私有桶。
            $table->boolean('require_private_bucket')->default(false)->after('private_bucket');
        });
    }

    public function down(): void
    {
        Schema::table('media_storage_providers', function (Blueprint $table): void {
            $table->dropColumn('require_private_bucket');
        });
    }
};
