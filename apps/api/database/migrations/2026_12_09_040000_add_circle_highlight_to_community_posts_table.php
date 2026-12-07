<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('community_posts', function (Blueprint $table): void {
            $table->timestamp('circle_pinned_at')->nullable()->after('circle_id');
            $table->timestamp('circle_featured_at')->nullable()->after('circle_pinned_at');
        });
    }

    public function down(): void
    {
        Schema::table('community_posts', function (Blueprint $table): void {
            $table->dropColumn(['circle_pinned_at', 'circle_featured_at']);
        });
    }
};
