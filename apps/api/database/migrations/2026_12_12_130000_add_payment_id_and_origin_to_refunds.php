<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 课程报名、课程包、充值、社区推广、二手、代取等非订单类支付同样需要原路退款，
        // 退款单不再强依赖订单，改为按支付单归属。
        Schema::table('refunds', function (Blueprint $t) {
            $t->foreignId('order_id')->nullable()->change();
        });
        Schema::table('refunds', function (Blueprint $t) {
            $t->foreignId('payment_id')->nullable()->index()->after('order_id')->constrained('payments')->restrictOnDelete();
            $t->string('origin', 16)->default('user')->after('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('refunds', function (Blueprint $t) {
            $t->dropForeign(['payment_id']);
            $t->dropIndex(['payment_id']);
            $t->dropColumn(['payment_id', 'origin']);
        });
        Schema::table('refunds', function (Blueprint $t) {
            $t->foreignId('order_id')->nullable(false)->change();
        });
    }
};
