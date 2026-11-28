<?php

namespace App\Modules\Growth\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Growth\Models\LotteryRecord;
use App\Modules\Growth\Services\LotteryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LotteryController extends Controller
{
    public function __construct(private readonly LotteryService $lottery) {}

    /**
     * GET /growth/lottery —— 活动配置 + 奖项 + 用户当前状态。
     */
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        return ApiResponse::success(array_merge(
            $this->lottery->config(),
            ['user_state' => $user !== null ? $this->lottery->userState($user) : null],
        ));
    }

    /**
     * POST /growth/lottery/spin —— 执行一次抽奖。
     */
    public function store(Request $request): JsonResponse
    {
        $result = $this->lottery->draw($request->user());

        return ApiResponse::success([
            'record' => $this->recordToArray($result['record']),
            'user_state' => $result['user_state'],
        ], 201);
    }

    /**
     * GET /growth/lottery/records —— 当前用户的中奖记录（分页）。
     */
    public function records(Request $request): JsonResponse
    {
        $records = LotteryRecord::query()
            ->with('prize:id,public_id,name')
            ->where('user_id', $request->user()->id)
            ->latest('id')
            ->paginate(20);

        $records->getCollection()->transform(fn (LotteryRecord $r): array => $this->recordToArray($r));

        return ApiResponse::success($records);
    }

    /**
     * POST /growth/lottery/records/{record}/address —— 实物奖品提交/修改收货地址。
     */
    public function updateAddress(Request $request, LotteryRecord $record): JsonResponse
    {
        $this->authorizeOwnership($request, $record);

        if (! in_array($record->status, [LotteryRecord::STATUS_PENDING_ADDRESS, LotteryRecord::STATUS_PENDING_SHIPMENT], true)) {
            return ApiResponse::error('INVALID_STATUS', '当前奖品状态不允许修改收货地址。', 422);
        }

        $validated = $request->validate([
            'recipient' => ['required', 'string', 'max:50'],
            'phone' => ['required', 'string', 'max:20'],
            'region' => ['required', 'string', 'max:100'],
            'detail' => ['required', 'string', 'max:255'],
        ]);

        $record->update([
            'shipping_address' => $validated,
            'status' => LotteryRecord::STATUS_PENDING_SHIPMENT,
        ]);

        return ApiResponse::success($this->recordToArray($record->fresh()));
    }

    /**
     * POST /growth/lottery/records/{record}/confirm —— 确认收货。
     */
    public function confirmReceipt(Request $request, LotteryRecord $record): JsonResponse
    {
        $this->authorizeOwnership($request, $record);

        if ($record->status !== LotteryRecord::STATUS_SHIPPED) {
            return ApiResponse::error('INVALID_STATUS', '仅已发货的奖品可以确认收货。', 422);
        }

        $record->update([
            'status' => LotteryRecord::STATUS_COMPLETED,
            'completed_at' => now(),
        ]);

        return ApiResponse::success($this->recordToArray($record->fresh()));
    }

    private function authorizeOwnership(Request $request, LotteryRecord $record): void
    {
        abort_unless($record->user_id === $request->user()->id, 403, '无权操作该记录。');
    }

    /**
     * @return array<string, mixed>
     */
    private function recordToArray(LotteryRecord $record): array
    {
        return [
            'public_id' => $record->public_id,
            'prize_public_id' => $record->prize?->public_id,
            'prize_snapshot' => $record->prize_snapshot,
            'prize_type' => $record->prize_type,
            'cost_type' => $record->cost_type,
            'cost_points' => $record->cost_points,
            'status' => $record->status,
            'shipping_address' => $record->shipping_address,
            'logistics_company' => $record->logistics_company,
            'tracking_no' => $record->tracking_no,
            'shipped_at' => $record->shipped_at?->toIso8601String(),
            'completed_at' => $record->completed_at?->toIso8601String(),
            'created_at' => $record->created_at?->toIso8601String(),
        ];
    }
}
