<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rider_applications', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->foreignId('campus_id')->nullable()->constrained('campuses')->nullOnDelete();
            $table->string('real_name', 40);
            $table->string('phone', 20);
            $table->string('student_no', 40);
            $table->string('id_card_no', 64);
            $table->string('id_card_front_url', 255);
            $table->string('id_card_back_url', 255);
            $table->string('student_card_url', 255)->nullable();
            $table->string('status', 16)->default('pending');
            $table->string('review_note', 255)->nullable();
            $table->foreignId('reviewer_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['campus_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rider_applications');
    }
};
