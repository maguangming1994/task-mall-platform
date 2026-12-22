<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_dispatch_groups', function (Blueprint $t) {
            $t->id();
            $t->foreignId('admin_id')->constrained('admin_users')->cascadeOnDelete();
            $t->string('name', 60);
            $t->json('uids');
            $t->unique(['admin_id', 'name']);
        });
        Schema::create('task_invitation_declines', function (Blueprint $t) {
            $t->foreignId('task_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->timestamp('declined_at');
            $t->foreignId('replacement_id')->nullable()->constrained('users');
            $t->foreignId('replaced_by')->nullable()->constrained('admin_users');
            $t->timestamp('replaced_at')->nullable();
            $t->primary(['task_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_invitation_declines');
        Schema::dropIfExists('task_dispatch_groups');
    }
};
