<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meal_draws', function (Blueprint $t) {
            $t->id();
            $t->foreignId('store_id')->constrained();
            $t->string('title');
            $t->text('requirements');
            $t->integer('quota');
            $t->string('mode');
            $t->integer('chance')->nullable();
            $t->timestamp('draw_at')->index();
            $t->timestamp('expires_at');
            $t->timestamp('drawn_at')->nullable();
            $t->unsignedBigInteger('creator');
            $t->timestamps();
        });
        Schema::create('meal_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('draw_id')->constrained('meal_draws');
            $t->foreignId('user_id')->constrained();
            $t->unique(['draw_id', 'user_id']);
            $t->string('state')->index();
            $t->string('code')->nullable()->unique();
            $t->unsignedBigInteger('redeemer')->nullable();
            $t->timestamp('redeemed_at')->nullable();
            $t->string('proof')->nullable()->unique();
            $t->text('note')->nullable();
            $t->unsignedBigInteger('reviewer')->nullable();
            $t->string('feedback')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meal_entries');
        Schema::dropIfExists('meal_draws');
    }
};
