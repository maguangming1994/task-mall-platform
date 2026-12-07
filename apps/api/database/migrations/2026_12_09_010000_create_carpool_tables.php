<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('carpool_trips', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('campus_id')->nullable()->constrained('campuses')->nullOnDelete();
            $table->foreignId('creator_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('origin', 120);
            $table->string('destination', 120);
            $table->dateTime('depart_at');
            $table->unsignedTinyInteger('seats_total')->default(3);
            $table->unsignedTinyInteger('seats_taken')->default(1);
            $table->decimal('price_per_person', 8, 2)->nullable();
            $table->string('vehicle_type', 32)->nullable();
            $table->string('contact_note', 255)->nullable();
            $table->text('description')->nullable();
            $table->string('status', 16)->default('open');
            $table->timestamps();

            $table->index(['campus_id', 'depart_at']);
            $table->index(['status', 'depart_at']);
        });

        Schema::create('carpool_signups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('trip_id')->constrained('carpool_trips')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 16)->default('joined');
            $table->string('remark', 255)->nullable();
            $table->timestamps();

            $table->unique(['trip_id', 'user_id']);
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('carpool_signups');
        Schema::dropIfExists('carpool_trips');
    }
};
