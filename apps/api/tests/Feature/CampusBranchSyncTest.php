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
        $this->assertSame(113, $result['total']);
        $this->assertSame(113, $result['new']);
        $this->assertDatabaseCount('campuses', 3309);
        $this->assertSame(113, Campus::query()->where('catalog_type', 'manual')->count());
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
        $this->assertSame(113, $result['unchanged']);
        $campus->refresh();
        $this->assertSame('disabled', $campus->status);
        $this->assertSame(7, $campus->sort_order);
        $this->assertSame(28.68, $campus->latitude);
    }

    public function test_branch_sync_dry_run_does_not_write(): void
    {
        app(CampusDirectorySyncService::class)->sync();

        $result = app(CampusBranchSyncService::class)->sync(dryRun: true);

        $this->assertTrue($result['dry_run']);
        $this->assertSame(113, $result['new']);
        $this->assertDatabaseCount('campuses', 3196);
    }
}
