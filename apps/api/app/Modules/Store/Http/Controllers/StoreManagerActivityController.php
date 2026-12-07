<?php

namespace App\Modules\Store\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Store\Http\Controllers\Concerns\ResolvesStoreContext;
use App\Modules\Store\Models\StoreActivity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class StoreManagerActivityController extends Controller
{
    use ResolvesStoreContext;

    public function index(Request $request): JsonResponse
    {
        $items = StoreActivity::query()
            ->where('store_id', $this->currentStore($request)->id)
            ->latest('id')
            ->get()
            ->map(fn (StoreActivity $activity): array => $this->present($activity))
            ->all();

        return ApiResponse::success(['items' => $items]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->assertCanManage($request);
        $activity = StoreActivity::query()->create([
            'store_id' => $this->currentStore($request)->id,
            ...$this->validatedActivity($request),
        ]);

        return ApiResponse::success($this->present($activity), 201, '活动已创建。');
    }

    public function update(Request $request, StoreActivity $activity): JsonResponse
    {
        $this->assertCanManage($request);
        abort_unless((int) $activity->store_id === (int) $this->currentStore($request)->id, 404);
        $activity->update($this->validatedActivity($request));

        return ApiResponse::success($this->present($activity->fresh()), 200, '活动已更新。');
    }

    public function destroy(Request $request, StoreActivity $activity): JsonResponse
    {
        $this->assertCanManage($request);
        abort_unless((int) $activity->store_id === (int) $this->currentStore($request)->id, 404);
        $activity->delete();

        return ApiResponse::success(null, 200, '活动已删除。');
    }

    /** @return array<string, mixed> */
    private function validatedActivity(Request $request): array
    {
        $data = $request->validate([
            'type' => ['required', 'in:full_reduction,new_customer,pickup_discount'],
            'title' => ['required', 'string', 'max:80'],
            'threshold_amount' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'discount_amount' => ['required', 'integer', 'min:1', 'max:100000000'],
            'enabled' => ['nullable', 'boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
        ]);
        if (($data['type'] ?? '') === StoreActivity::TYPE_FULL_REDUCTION && (int) ($data['threshold_amount'] ?? 0) < 1) {
            throw ValidationException::withMessages(['threshold_amount' => '满减活动必须填写门槛金额。']);
        }

        return [
            'type' => $data['type'],
            'title' => trim($data['title']),
            'threshold_amount' => (int) ($data['threshold_amount'] ?? 0),
            'discount_amount' => (int) $data['discount_amount'],
            'enabled' => (bool) ($data['enabled'] ?? true),
            'starts_at' => $data['starts_at'] ?? null,
            'ends_at' => $data['ends_at'] ?? null,
        ];
    }

    /** @return array<string, mixed> */
    private function present(StoreActivity $activity): array
    {
        return [
            'id' => $activity->public_id,
            'type' => $activity->type,
            'title' => $activity->title,
            'threshold_amount' => (int) $activity->threshold_amount,
            'discount_amount' => (int) $activity->discount_amount,
            'enabled' => (bool) $activity->enabled,
            'running' => $activity->isRunning(),
            'starts_at' => $activity->starts_at?->toIso8601String(),
            'ends_at' => $activity->ends_at?->toIso8601String(),
            'created_at' => $activity->created_at?->toIso8601String(),
        ];
    }
}
