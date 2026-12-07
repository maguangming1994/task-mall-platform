<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_reviews', function (Blueprint $table): void {
            $table->foreignId('replied_by_user_id')->nullable()->after('replied_by_admin_id')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('store_reviews', fn (Blueprint $table) => $table->dropConstrainedForeignId('replied_by_user_id'));
    }
};
