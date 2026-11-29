<?php

namespace App\Modules\Distribution\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Distribution\Models\DistributionLevel;
use App\Modules\Distribution\Services\DistributionLevelService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminDistributionLevelController extends Controller
{
    public function index(DistributionLevelService $levels): JsonResponse
    {
        return ApiResponse::success([
            'items' => array_values(array_map(
                fn (DistributionLevel $level): array => $levels->presentLevel($level),
                $levels->levels(),
            )),
        ]);
    }

    public function store(Request $request, AuditLogger $audit): JsonResponse
    {
        $data = $this->validatePayload($request, true);
        $level = DistributionLevel::query()->create($data);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $audit->record($admin, 'distribution.level.store', 'distribution_level', $level->code, null, $level->toArray(), '新增分销等级');

        return ApiResponse::success(['level' => $level], 201, '等级已创建。');
    }

    public function update(Request $request, DistributionLevel $level, AuditLogger $audit): JsonResponse
    {
        $data = $this->validatePayload($request, false);
        $before = $level->toArray();
        $level->update($data);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $audit->record($admin, 'distribution.level.update', 'distribution_level', $level->code, $before, $level->refresh()->toArray(), '更新分销等级');

        return ApiResponse::success(['level' => $level], 200, '等级已更新。');
    }

    /** @return array<string, mixed> */
    private function validatePayload(Request $request, bool $creating): array
    {
        return $request->validate([
            'code' => [$creating ? 'required' : 'sometimes', 'string', 'max:16', 'regex:/^[A-Za-z0-9]{1,16}$/'],
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:48'],
            'coefficient' => ['sometimes', 'numeric', 'min:0.1', 'max:5'],
            'min_commission_amount' => ['sometimes', 'integer', 'min:0'],
            'min_order_count' => ['sometimes', 'integer', 'min:0'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            'status' => ['sometimes', 'in:active,disabled'],
        ]);
    }
}
