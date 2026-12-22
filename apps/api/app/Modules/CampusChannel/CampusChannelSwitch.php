<?php

namespace App\Modules\CampusChannel;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

final class CampusChannelSwitch
{
    public function enabled(): bool
    {
        try {
            return Schema::hasTable('campus_channel_settings')
                && (bool) DB::table('campus_channel_settings')->useWritePdo()->where('id', 1)->value('enabled');
        } catch (Throwable $error) {
            report($error);

            return false;
        }
    }
}
