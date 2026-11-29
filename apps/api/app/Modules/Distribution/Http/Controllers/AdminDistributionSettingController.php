<?php

namespace App\Modules\Distribution\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Distribution\Services\DistributionSettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminDistributionSettingController extends Controller
{
    public function show(DistributionSettingService $settings): JsonResponse
    {
        return ApiResponse::success([
            'values' => $settings->all(),
            'defaults' => $settings->defaults(),
        ]);
    }

    public function update(Request $request, DistributionSettingService $settings, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:4', 'max:500'],
            'enabled' => ['sometimes', 'boolean'],
            'require_application_review' => ['sometimes', 'boolean'],
            'levels_enabled' => ['sometimes', 'boolean'],
            'share_requires_distributor' => ['sometimes', 'boolean'],
            'invite_bind_required' => ['sometimes', 'boolean'],
            'default_l1_bps' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            'default_l2_bps' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            'validity_days' => ['sometimes', 'integer', 'min:0', 'max:3650'],
        ]);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $before = $settings->all();
        $input = [];
        foreach ([
            'enabled' => DistributionSettingService::KEY_ENABLED,
            'require_application_review' => DistributionSettingService::KEY_REQUIRE_REVIEW,
            'levels_enabled' => DistributionSettingService::KEY_LEVELS_ENABLED,
            'share_requires_distributor' => DistributionSettingService::KEY_SHARE_REQUIRES_DISTRIBUTOR,
            'invite_bind_required' => DistributionSettingService::KEY_INVITE_BIND_REQUIRED,
            'default_l1_bps' => DistributionSettingService::KEY_DEFAULT_L1_BPS,
            'default_l2_bps' => DistributionSettingService::KEY_DEFAULT_L2_BPS,
            'validity_days' => DistributionSettingService::KEY_VALIDITY_DAYS,
        ] as $field => $key) {
            if (array_key_exists($field, $data)) {
                $input[$key] = $data[$field];
            }
        }
        $after = $settings->update($input, $data['reason'], $admin);
        $audit->record($admin, 'distribution.settings.update', 'distribution_settings', 'default', $before, $after, $data['reason']);

        return ApiResponse::success(['values' => $after, 'defaults' => $settings->defaults()], 200, '分销配置已更新。');
    }
}
