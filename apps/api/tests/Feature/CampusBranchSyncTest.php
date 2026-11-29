<?php

namespace Tests\Feature;

use App\Modules\Campus\Models\Campus;
use App\Modules\Campus\Services\CampusBranchSyncService;
use App\Modules\Campus\Services\CampusDirectorySyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CampusBranchSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_branch_sync_imports_verified_branch_campuses(): void
    {
        app(CampusDirectorySyncService::class)->sync();

        $result = app(CampusBranchSyncService::class)->sync();

        $this->assertSame('2026-11-29', $result['version']);
        $this->assertSame(195, $result['total']);
        $this->assertSame(195, $result['new']);
        $this->assertDatabaseCount('campuses', 3391);
        $this->assertSame(195, Campus::query()->where('catalog_type', 'manual')->count());
        $this->assertDatabaseHas('campuses', [
            'code' => 'branch-4136010407-yingtan',
            'name' => '江西理工大学（鹰潭校区）',
            'official_school_code' => null,
            'province' => '江西省',
            'city' => '鹰潭市',
            'address' => '江西省鹰潭市信江北大道58号',
            'catalog_type' => 'manual',
            'catalog_status' => 'manual',
            'education_level' => '本科',
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('campuses', [
            'code' => 'branch-4144010558-zhuhai',
            'name' => '中山大学（珠海校区）',
            'province' => '广东省',
            'city' => '珠海市',
        ]);
        $this->assertDatabaseHas('campuses', [
            'code' => 'branch-4142010489-wuhan',
            'name' => '长江大学（武汉校区）',
            'province' => '湖北省',
            'city' => '武汉市',
            'catalog_type' => 'manual',
        ]);
        $this->assertDatabaseHas('campuses', [
            'code' => 'branch-4143010533-tianxin',
            'name' => '中南大学（天心校区）',
            'province' => '湖南省',
            'city' => '长沙市',
            'catalog_type' => 'manual',
        ]);
    }

    public function test_branch_sync_is_idempotent_and_preserves_operational_fields(): void
    {
        app(CampusDirectorySyncService::class)->sync();
        $branches = app(CampusBranchSyncService::class);
        $branches->sync();

        $campus = Campus::query()->where('code', 'branch-4136010403-donghu')->firstOrFail();
        $campus->update(['status' => 'disabled', 'sort_order' => 7, 'latitude' => 28.68]);

        $result = $branches->sync();

        $this->assertSame(0, $result['new']);
        $this->assertSame(0, $result['changed']);
        $this->assertSame(195, $result['unchanged']);
        $campus->refresh();
        $this->assertSame('disabled', $campus->status);
        $this->assertSame(7, $campus->sort_order);
        $this->assertSame(28.68, $campus->latitude);
    }

    public function test_branch_sync_inherits_parent_emblem_when_missing(): void
    {
        app(CampusDirectorySyncService::class)->sync();
        $parent = Campus::query()->where('official_school_code', '4144010558')->firstOrFail();
        $parent->update([
            'emblem_asset_id' => 'asset-parent-emblem',
            'emblem_url' => 'https://cdn.example.test/emblems/sysu.png',
        ]);

        app(CampusBranchSyncService::class)->sync();

        $branch = Campus::query()->where('code', 'branch-4144010558-zhuhai')->firstOrFail();
        $this->assertSame('asset-parent-emblem', $branch->emblem_asset_id);
        $this->assertSame('https://cdn.example.test/emblems/sysu.png', $branch->emblem_url);

        // 已存在的分校区在再次同步时也会补全，但不会覆盖手工配置。
        $branch->update(['emblem_url' => 'https://cdn.example.test/custom/zhuhai.png']);
        app(CampusBranchSyncService::class)->sync();
        $this->assertSame('https://cdn.example.test/custom/zhuhai.png', $branch->refresh()->emblem_url);
    }

    public function test_branch_sync_dry_run_does_not_write(): void
    {
        app(CampusDirectorySyncService::class)->sync();

        $result = app(CampusBranchSyncService::class)->sync(dryRun: true);

        $this->assertTrue($result['dry_run']);
        $this->assertSame(195, $result['new']);
        $this->assertDatabaseCount('campuses', 3196);
    }
}
