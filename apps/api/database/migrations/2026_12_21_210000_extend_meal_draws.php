<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meal_draws', function (Blueprint $t) {
            $t->string('status')->default('active');
            $t->string('cover', 1024)->nullable();
            $t->integer('price_cents')->nullable();
            $t->text('rules')->nullable();
            $t->integer('hours')->default(24);
            $t->integer('reserve_hours')->nullable();
            $t->integer('win_limit')->nullable();
            $t->integer('revision')->default(1);
        });
        Schema::table('meal_entries', function (Blueprint $t) {
            $t->timestamp('valid_until')->nullable()->index();
            $t->timestamp('due_at')->nullable()->index();
            $t->timestamp('overdue_at')->nullable();
            $t->timestamp('waived_at')->nullable();
            $t->unsignedBigInteger('skip_draw')->nullable();
            $t->string('appeal', 500)->nullable();
            $t->string('decision')->nullable();
            $t->integer('round')->default(0);
            $t->timestamp('won_at')->nullable();
        });
        DB::table('meal_entries')->whereNotNull('code')->update(['won_at' => DB::raw('created_at')]);
        DB::table('meal_entries')->whereIn('state', ['redeemed', 'returned'])->update(['due_at' => now()->addDay()]);
        Schema::create('meal_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('entry_id')->constrained('meal_entries');
            $t->string('kind');
            $t->integer('round');
            $t->unsignedBigInteger('admin_id')->nullable();
            $t->text('detail')->nullable();
            $t->timestamp('created_at');
            $t->unique(['entry_id', 'kind', 'round']);
        });
        Schema::create('meal_blocks', function (Blueprint $t) {
            $t->foreignId('user_id')->primary()->constrained('users');
            $t->string('reason');
            $t->unsignedBigInteger('admin_id');
            $t->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meal_blocks');
        Schema::dropIfExists('meal_events');
        Schema::table('meal_entries', function (Blueprint $t) {
            $t->dropIndex(['valid_until']);
            $t->dropIndex(['due_at']);
            $t->dropColumn(['valid_until', 'due_at', 'overdue_at', 'waived_at', 'skip_draw', 'appeal', 'decision', 'round', 'won_at']);
        });
        Schema::table('meal_draws', function (Blueprint $t) {
            $t->dropColumn(['status', 'cover', 'price_cents', 'rules', 'hours', 'reserve_hours', 'win_limit', 'revision']);
        });
    }
};
