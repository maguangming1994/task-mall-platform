<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campus_calendar_events', function (Blueprint $table) {
            $table->time('start_time')->nullable();
        });
        Schema::create('campus_calendar_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('campus_calendar_events')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('minutes');
            $table->dateTime('remind_at')->index();
            $table->unique(['event_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campus_calendar_reminders');
        Schema::table('campus_calendar_events', fn (Blueprint $table) => $table->dropColumn('start_time'));
    }
};
