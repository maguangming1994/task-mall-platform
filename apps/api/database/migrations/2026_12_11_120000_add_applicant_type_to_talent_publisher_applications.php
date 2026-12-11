<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 发布达人任务的主体分为「个人任务主」与「MCN 机构」，入驻时必须选择。
        Schema::table('talent_publisher_applications', function (Blueprint $table): void {
            $table->string('applicant_type', 16)->default('individual')->index()->after('status');
            $table->string('organization_name', 120)->nullable()->after('applicant_type');
            $table->string('organization_code', 64)->nullable()->after('organization_name');
            $table->string('contact_name', 60)->nullable()->after('organization_code');
            $table->string('contact_phone', 32)->nullable()->after('contact_name');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->string('talent_publisher_type', 16)->nullable()->index();
            $table->string('talent_publisher_org_name', 120)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['talent_publisher_type', 'talent_publisher_org_name']);
        });

        Schema::table('talent_publisher_applications', function (Blueprint $table): void {
            $table->dropColumn(['applicant_type', 'organization_name', 'organization_code', 'contact_name', 'contact_phone']);
        });
    }
};
