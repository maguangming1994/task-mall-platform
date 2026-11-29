<?php

namespace App\Console\Commands;

use App\Modules\Campus\Services\CampusBranchSyncService;
use Illuminate\Console\Command;

class SyncCampusBranches extends Command
{
    protected $signature = 'campuses:sync-branches
                            {--dry-run : 只检查变化，不写入数据库}
                            {--file= : 指定分校区数据文件或目录（默认读取 database/data 下全部已核验名录）}';

    protected $description = '从仓库内已核验的分校区名录补充高校分校区';

    public function handle(CampusBranchSyncService $branches): int
    {
        $path = $this->option('file') ?: null;
        $result = $branches->sync((bool) $this->option('dry-run'), $path);
        $this->table(
            ['版本', '总数', '新增', '变化', '无变化', '模式'],
            [[
                $result['version'],
                $result['total'],
                $result['new'],
                $result['changed'],
                $result['unchanged'],
                $result['dry_run'] ? '预检' : '已写入',
            ]],
        );

        return self::SUCCESS;
    }
}
