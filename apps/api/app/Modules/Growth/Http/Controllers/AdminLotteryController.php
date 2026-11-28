<?php

namespace App\Modules\Growth\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Assets\Models\CouponTemplate;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Growth\Models\LotteryActivityConfig;
use App\Modules\Growth\Models\LotteryPrize;
use App\Modules\Growth\Models\LotteryRecord;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminLotteryController extends Controller
{
    /**
     * GET /admin/lottery/prizes —— 奖项列表。
     */
    public function prizes(): JsonResponse
    {
        $items = LotteryPrize::query()
            ->with('couponTemplate:id,public_id,name,status')
            ->orderBy('sort')
            ->orderBy('id')
            ->get()
            ->map(fn (LotteryPrize $p): array => $this->presentPrize($p));

        return ApiResponse::success(['items' => $items]);
    }

    /**
     * GET /admin/lottery/coupon-templates —— 可选的优惠券模板（用于优惠券类奖项）。
     */
    public function couponTemplates(): JsonResponse
    {
        $items = CouponTemplate::query()
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'public_id', 'name'])
            ->map(fn (CouponTemplate $t): array => [
                'id' => $t->id,
                'public_id' => $t->public_id,
                'name' => $t->name,
            ]);

        return ApiResponse::success(['items' => $items]);
    }

    /**
     * POST /admin/lottery/prizes —— 新增奖项。
     */
    public function storePrize(Request $request, AuditLogger $audit): JsonResponse
    {
        $data = $this->prizeDefinition($request);
        /** @var AdminUser $admin */ $admin = $request->user();

        $prize = LotteryPrize::query()->create($data)->refresh();
        $audit->record($admin, 'lottery.prize.create', 'lottery_prize', $prize->public_id, null, $this->presentPrize($prize));

        return ApiResponse::success($this->presentPrize($prize), 201);
    }

    /**
     * PUT /admin/lottery/prizes/{lotteryPrize} —— 更新奖项。
     */
    public function updatePrize(Request $request, LotteryPrize $lotteryPrize, AuditLogger $audit): JsonResponse
    {
        $data = $this->prizeDefinition($request);
        $this->ensureAtLeastOneEnabled($lotteryPrize->id, $data['is_enabled'] ?? true);
        /** @var AdminUser $admin */ $admin = $request->user();

        $before = $this->presentPrize($lotteryPrize);
        $lotteryPrize->update($data);
        $audit->record($admin, 'lottery.prize.update', 'lottery_prize', $lotteryPrize->public_id, $before, $this->presentPrize($lotteryPrize->fresh()));

        return ApiResponse::success($this->presentPrize($lotteryPrize->fresh()));
    }

    /**
     * PATCH /admin/lottery/prizes/{lotteryPrize}/toggle —— 启用/停用。
     */
    public function togglePrize(Request $request, LotteryPrize $lotteryPrize, AuditLogger $audit): JsonResponse
    {
        $enabled = $request->boolean('is_enabled');
        if (! $enabled) {
            $this->ensureAtLeastOneEnabled($lotteryPrize->id, false);
        }
        /** @var AdminUser $admin */ $admin = $request->user();

        $before = $this->presentPrize($lotteryPrize);
        $lotteryPrize->update(['is_enabled' => $enabled]);
        $audit->record($admin, 'lottery.prize.toggle', 'lottery_prize', $lotteryPrize->public_id, $before, $this->presentPrize($lotteryPrize->fresh()));

        return ApiResponse::success($this->presentPrize($lotteryPrize->fresh()));
    }

    /**
     * DELETE /admin/lottery/prizes/{lotteryPrize} —— 删除奖项。
     */
    public function destroyPrize(Request $request, LotteryPrize $lotteryPrize, AuditLogger $audit): JsonResponse
    {
        $this->ensureAtLeastOneEnabled($lotteryPrize->id, false);
        /** @var AdminUser $admin */ $admin = $request->user();

        $before = $this->presentPrize($lotteryPrize);
        $lotteryPrize->delete();
        $audit->record($admin, 'lottery.prize.delete', 'lottery_prize', $lotteryPrize->public_id, $before, null);

        return ApiResponse::success(null);
    }

    /**
     * GET /admin/lottery/config —— 活动配置。
     */
    public function getConfig(): JsonResponse
    {
        $config = LotteryActivityConfig::query()->firstOrCreate(
            ['id' => LotteryActivityConfig::SINGLETON_ID],
            ['daily_free_times' => 3, 'point_cost_per_spin' => 20],
        );

        return ApiResponse::success($this->presentConfig($config));
    }

    /**
     * PUT /admin/lottery/config —— 更新活动配置（热生效）。
     */
    public function updateConfig(Request $request, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'daily_free_times' => ['required', 'integer', 'min:0', 'max:100'],
            'point_cost_per_spin' => ['required', 'integer', 'min:0', 'max:1000000'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'rule_text' => ['nullable', 'string', 'max:2000'],
        ]);
        /** @var AdminUser $admin */ $admin = $request->user();

        $config = LotteryActivityConfig::query()->firstOrCreate(
            ['id' => LotteryActivityConfig::SINGLETON_ID],
            ['daily_free_times' => 3, 'point_cost_per_spin' => 20],
        );
        $before = $this->presentConfig($config);
        $config->update($data);
        $audit->record($admin, 'lottery.config.update', 'lottery_config', '1', $before, $this->presentConfig($config->fresh()));

        return ApiResponse::success($this->presentConfig($config->fresh()));
    }

    /**
     * GET /admin/lottery/records —— 中奖记录（分页 + 筛选）。
     */
    public function records(Request $request): JsonResponse
    {
        $query = LotteryRecord::query()->with(['user:id,public_id,nickname', 'prize:id,public_id,name']);

        $keyword = trim((string) $request->input('q', ''));
        if ($keyword !== '') {
            $query->whereHas('user', function ($q) use ($keyword): void {
                $q->where('nickname', 'like', "%{$keyword}%")
                    ->orWhere('public_id', $keyword)
                    ->orWhere('id', $keyword);
            });
        }
        if ($request->filled('prize_type')) {
            $query->where('prize_type', $request->input('prize_type'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->input('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->input('date_to'));
        }

        $records = $query->latest('id')->paginate(20);
        $records->getCollection()->transform(fn (LotteryRecord $r): array => $this->presentRecord($r));

        return ApiResponse::success($records);
    }

    /**
     * POST /admin/lottery/records/{lotteryRecord}/ship —— 实物奖品发货。
     */
    public function ship(Request $request, LotteryRecord $lotteryRecord, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'logistics_company' => ['required', 'string', 'max:100'],
            'tracking_no' => ['required', 'string', 'max:100'],
        ]);
        /** @var AdminUser $admin */ $admin = $request->user();

        if ($lotteryRecord->status !== LotteryRecord::STATUS_PENDING_SHIPMENT) {
            throw ValidationException::withMessages(['status' => ['仅待发货的实物奖品可以执行发货。']]);
        }

        $before = $this->presentRecord($lotteryRecord);
        $lotteryRecord->update(array_merge($data, [
            'status' => LotteryRecord::STATUS_SHIPPED,
            'shipped_at' => now(),
        ]));
        $audit->record($admin, 'lottery.record.ship', 'lottery_record', $lotteryRecord->public_id, $before, $this->presentRecord($lotteryRecord->fresh()));

        return ApiResponse::success($this->presentRecord($lotteryRecord->fresh()));
    }

    /**
     * 校验：停用/删除后至少保留一个启用奖项。
     */
    private function ensureAtLeastOneEnabled(?int $excludingId, bool $willBeEnabled): void
    {
        if ($willBeEnabled) {
            return;
        }
        $remaining = LotteryPrize::query()
            ->where('is_enabled', true)
            ->when($excludingId !== null, fn ($q) => $q->where('id', '!=', $excludingId))
            ->count();

        if ($remaining < 1) {
            throw ValidationException::withMessages(['is_enabled' => ['至少需要保留一个启用的奖项。']]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function prizeDefinition(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'prize_type' => ['required', Rule::in(LotteryPrize::types())],
            'points_amount' => ['nullable', 'integer', 'min:1'],
            'coupon_template_id' => ['nullable', 'integer', 'exists:coupon_templates,id'],
            'image' => ['nullable', 'string', 'max:500'],
            'icon' => ['nullable', 'string', 'max:500'],
            'weight' => ['required', 'integer', 'min:0'],
            'sort' => ['nullable', 'integer', 'min:0'],
            'is_enabled' => ['required', 'boolean'],
            'stock' => ['nullable', 'integer', 'min:0'],
        ]);

        if ($data['prize_type'] === LotteryPrize::TYPE_POINTS && empty($data['points_amount'])) {
            throw ValidationException::withMessages(['points_amount' => ['积分类奖项必须设置大于 0 的面值。']]);
        }
        if ($data['prize_type'] === LotteryPrize::TYPE_COUPON && empty($data['coupon_template_id'])) {
            throw ValidationException::withMessages(['coupon_template_id' => ['优惠券类奖项必须关联优惠券模板。']]);
        }
        if ($data['prize_type'] === LotteryPrize::TYPE_COUPON && ! empty($data['coupon_template_id'])) {
            $template = CouponTemplate::query()->find($data['coupon_template_id']);
            if ($template === null || $template->status !== 'active') {
                throw ValidationException::withMessages(['coupon_template_id' => ['优惠券模板不存在或未启用。']]);
            }
        }
        // 非 points/coupon 类型清空无关字段
        if ($data['prize_type'] !== LotteryPrize::TYPE_POINTS) {
            $data['points_amount'] = null;
        }
        if ($data['prize_type'] !== LotteryPrize::TYPE_COUPON) {
            $data['coupon_template_id'] = null;
        }
        $data['sort'] = $data['sort'] ?? 0;

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function presentPrize(LotteryPrize $prize): array
    {
        return [
            'public_id' => $prize->public_id,
            'name' => $prize->name,
            'prize_type' => $prize->prize_type,
            'points_amount' => $prize->points_amount,
            'coupon_template_id' => $prize->coupon_template_id,
            'coupon_template' => $prize->couponTemplate ? [
                'public_id' => $prize->couponTemplate->public_id,
                'name' => $prize->couponTemplate->name,
                'status' => $prize->couponTemplate->status,
            ] : null,
            'image' => $prize->image,
            'icon' => $prize->icon,
            'weight' => $prize->weight,
            'sort' => $prize->sort,
            'is_enabled' => $prize->is_enabled,
            'stock' => $prize->stock,
            'created_at' => $prize->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentConfig(LotteryActivityConfig $config): array
    {
        return [
            'daily_free_times' => $config->daily_free_times,
            'point_cost_per_spin' => $config->point_cost_per_spin,
            'starts_at' => $config->starts_at?->toIso8601String(),
            'ends_at' => $config->ends_at?->toIso8601String(),
            'rule_text' => $config->rule_text,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentRecord(LotteryRecord $record): array
    {
        return [
            'public_id' => $record->public_id,
            'user' => $record->user ? [
                'id' => $record->user->id,
                'public_id' => $record->user->public_id,
                'nickname' => $record->user->nickname,
            ] : null,
            'prize' => $record->prize ? [
                'public_id' => $record->prize->public_id,
                'name' => $record->prize->name,
            ] : null,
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
