<?php

namespace App\Modules\Task\Services;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Task\Jobs\CollectTaskPublicData;
use App\Modules\Task\Models\TaskPublicDataCollectorSetting;
use App\Modules\Task\Models\TaskPublicDataEvidence;
use Illuminate\Support\Facades\DB;

class TaskPublicDataCollectorModeService
{
    public const MODE_SERVER = 'server';

    public const MODE_LOCAL_AGENT = 'local_agent';

    public function mode(): string
    {
        $mode = TaskPublicDataCollectorSetting::query()->orderBy('id')->value('collector_mode');

        return in_array($mode, [self::MODE_SERVER, self::MODE_LOCAL_AGENT], true) ? $mode : self::MODE_SERVER;
    }

    public function isLocalAgent(): bool
    {
        return $this->mode() === self::MODE_LOCAL_AGENT;
    }

    /** @return array{mode:string,dispatched:int} */
    public function update(string $mode, AdminUser $admin): array
    {
        $previous = $this->mode();
        DB::transaction(function () use ($mode, $admin): void {
            $setting = TaskPublicDataCollectorSetting::query()->firstOrCreate(['id' => 1], ['collector_mode' => self::MODE_SERVER]);
            $setting->update(['collector_mode' => $mode, 'updated_by_admin_id' => $admin->id]);
        });
        $dispatched = 0;
        if ($previous !== self::MODE_SERVER && $mode === self::MODE_SERVER) {
            $dispatched = $this->dispatchPendingToServer();
        }

        return ['mode' => $mode, 'dispatched' => $dispatched];
    }

    public function dispatchPendingToServer(): int
    {
        // 切回线上采集时，把本地 Agent 已领取但未回传的任务收回，避免任务悬挂。
        TaskPublicDataEvidence::query()
            ->where('link_status', 'running')
            ->whereNotNull('collector_agent_id')
            ->update([
                'link_status' => 'pending', 'collector_agent_id' => null, 'link_lease_token' => null,
                'link_leased_until' => null, 'link_error' => null, 'link_started_at' => null, 'link_finished_at' => null,
            ]);
        $total = 0;
        TaskPublicDataEvidence::query()
            ->where('link_status', 'pending')
            ->orderBy('id')
            ->chunkById(100, function ($items) use (&$total): void {
                foreach ($items as $evidence) {
                    CollectTaskPublicData::dispatch($evidence->id);
                    $total++;
                }
            });

        return $total;
    }
}
