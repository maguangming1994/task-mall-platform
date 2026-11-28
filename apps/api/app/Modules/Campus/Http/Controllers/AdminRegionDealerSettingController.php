<?php

namespace App\Modules\Campus\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Campus\Services\RegionDealerProcurementService;
use App\Modules\Settings\Services\SystemSettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminRegionDealerSettingController extends Controller
{
    private const KEY = 'region_dealer.purchase_discounts';

    public function show(SystemSettingService $settings): JsonResponse
    {
        return ApiResponse::success($settings->read(self::KEY));
    }

    public function update(Request $request, SystemSettingService $settings, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'province_bps' => ['required', 'integer', 'min:1', 'max:10000'],
            'city_bps' => ['required', 'integer', 'min:1', 'max:10000'],
            'district_bps' => ['required', 'integer', 'min:1', 'max:10000'],
            'reason' => ['required', 'string', 'min:4', 'max:500'],
        ]);
        $value = [
            'province_bps' => (int) $data['province_bps'],
            'city_bps' => (int) $data['city_bps'],
            'district_bps' => (int) $data['district_bps'],
        ];
        /** @var AdminUser $actor */
        $actor = $request->user();
        $before = $settings->read(self::KEY);
        $settings->saveDraft(self::KEY, $value, $data['reason'], $actor);
        $version = $settings->publish(self::KEY, $actor);
        $after = ['value' => $version->value, 'version' => $version->version, 'source' => 'published'];
        $audit->record($actor, 'region_dealer.discounts_update', 'system_setting', self::KEY, $before, $after, $data['reason']);

        return ApiResponse::success($after, 200, '经销商进货折扣已发布，仅影响新进货单。');
    }
}
