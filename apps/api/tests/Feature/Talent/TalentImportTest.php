<?php

namespace Tests\Feature\Talent;

use App\Modules\Campus\Models\Campus;
use App\Modules\Talent\Models\TalentAccount;
use App\Modules\Talent\Models\TalentProfile;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TalentImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_import_creates_profile_and_skips_duplicates(): void
    {
        $this->seed(DatabaseSeeder::class);
        $campus = Campus::query()->firstOrFail();
        $path = storage_path('app/talent-import-test.csv');
        file_put_contents($path, implode("\n", [
            '达人昵称,主营平台,达人ID,达人类型,达人性别,主页链接,粉丝数量,点赞数量,收藏数量,达人微信号,达人手机号码',
            '导入达人,小红书,legacy-xh-001,美妆护肤/时尚穿搭,女,https://example.com/legacy,13000,52000,7000,legacy_wx,13900008888',
        ]));

        try {
            $this->artisan('talent:import-legacy', ['file' => $path, '--campus' => $campus->id])
                ->assertExitCode(0);

            $profile = TalentProfile::query()->where('display_name', '导入达人')->firstOrFail();
            $this->assertSame('import', $profile->source);
            $this->assertNull($profile->user_id);
            $this->assertSame(13000, $profile->follower_count);
            $this->assertSame(2, $profile->types()->count());
            $this->assertSame(1, $profile->accounts()->count());
            $this->assertSame(
                hash('sha256', 'xiaohongshu|legacy-xh-001'),
                $profile->accounts()->first()->account_fingerprint,
            );

            // 重复账号不会重复写入
            $this->artisan('talent:import-legacy', ['file' => $path, '--campus' => $campus->id])
                ->assertExitCode(0);
            $this->assertSame(1, TalentProfile::query()->where('display_name', '导入达人')->count());
            $this->assertSame(1, TalentAccount::query()->count());
        } finally {
            @unlink($path);
        }
    }

    public function test_dry_run_does_not_write(): void
    {
        $this->seed(DatabaseSeeder::class);
        $path = storage_path('app/talent-import-dry-run.csv');
        file_put_contents($path, implode("\n", [
            '达人昵称,主营平台,达人ID,达人类型,达人性别,达人微信号,达人手机号码',
            '试运行达人,抖音,dry-run-dy-001,美食,男,dry_run_wx,13900007777',
        ]));

        try {
            $this->artisan('talent:import-legacy', ['file' => $path, '--dry-run' => true])
                ->assertExitCode(0);
            $this->assertSame(0, TalentProfile::query()->count());
        } finally {
            @unlink($path);
        }
    }
}
