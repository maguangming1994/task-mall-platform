<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('talent_profiles', function (Blueprint $table) {
            $table->timestamp('certification_expires_at')->nullable();
            $table->timestamp('authorization_invalidated_at')->nullable();
            $table->timestamp('reauthorization_requested_at')->nullable();
            $table->timestamp('cooperation_terminated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('talent_profiles', function (Blueprint $table) {
            $table->dropColumn(['certification_expires_at', 'authorization_invalidated_at', 'reauthorization_requested_at', 'cooperation_terminated_at']);
        });
    }
};
