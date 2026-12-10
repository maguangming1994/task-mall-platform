<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('community_post_versions', function (Blueprint $table) {
            $table->string('external_video_url', 2048)->nullable()->after('content');
        });
    }

    public function down(): void
    {
        Schema::table('community_post_versions', function (Blueprint $table) {
            $table->dropColumn('external_video_url');
        });
    }
};
