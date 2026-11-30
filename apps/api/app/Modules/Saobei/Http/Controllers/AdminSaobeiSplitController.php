<?php

namespace App\Modules\Saobei\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Payment\Models\Payment;
use App\Modules\Saobei\Models\PaymentSplitItem;
use App\Modules\Saobei\Models\PaymentSplitPlan;
use App\Modules\Saobei\Models\SaobeiSplitRatio;
use App\Modules\Saobei\Services\SaobeiSplitPlanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminSaobeiSplitController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['nullable', 'string', 'max:24'],
            'business_type' => ['nullable', 'string', 'max:32'],
            'keyword' => ['nullable', 'string', 'max:64'],
        ]);
        $query = PaymentSplitPlan::query()
            ->when($filters['status'] ?? null, fn ($builder, string $status) => $builder->where('status', $status))
            ->when($filters['business_type'] ?? null, fn ($builder, string $type) => $builder->where('business_type', $type));
        if (($filters['keyword'] ?? null) !== null) {
            $keyword = (string) $filters['keyword'];
            $paymentIds = Payment::query()
                ->where('payment_no', 'like', "%{$keyword}%")
                ->pluck('id');
            $query->whereIn('payment_id', $paymentIds);
        }
        $plans = $query->with(['items'])->latest('id')->paginate(20);
        $stats = PaymentSplitPlan::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();

        return ApiResponse::success([
            'items' => collect($plans->items())->map(fn (PaymentSplitPlan $plan): array => $this->present($plan))->all(),
            'stats' => $stats,
            'pagination' => ['page' => $plans->currentPage(), 'page_size' => $plans->perPage(), 'total' => $plans->total()],
        ]);
    }

    public function show(PaymentSplitPlan $plan): JsonResponse
    {
        $plan->load(['items', 'events' => fn ($query) => $query->latest('id')->limit(50)]);

        return ApiResponse::success([
            ...$this->present($plan),
            'events' => $plan->events->map(fn ($event): array => [
                'action' => $event->action,
                'status' => $event->status,
                'error_message' => $event->error_message,
                'response' => $event->response_summary,
                'created_at' => $event->created_at?->toIso8601String(),
            ])->all(),
        ]);
    }

    public function retry(Request $request, PaymentSplitPlan $plan, SaobeiSplitPlanService $splits, AuditLogger $audit): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof AdminUser, 401);
        $before = ['status' => $plan->status];
        $plan = $splits->retry($plan);
        $audit->record($actor, 'saobei.split.retry', 'payment_split_plan', $plan->public_id, $before, ['status' => $plan->status]);

        return ApiResponse::success($this->present($plan));
    }

    public function manual(Request $request, PaymentSplitPlan $plan, SaobeiSplitPlanService $splits, AuditLogger $audit): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof AdminUser, 401);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $before = ['status' => $plan->status];
        $plan = $splits->markManual($plan, $data['reason']);
        $audit->record($actor, 'saobei.split.manual', 'payment_split_plan', $plan->public_id, $before, ['status' => $plan->status], $data['reason']);

        return ApiResponse::success($this->present($plan));
    }

    public function ratios(): JsonResponse
    {
        return ApiResponse::success([
            'items' => SaobeiSplitRatio::query()->orderBy('role_code')->get()->map(fn (SaobeiSplitRatio $ratio): array => [
                'role_code' => $ratio->role_code,
                'bps' => $ratio->bps,
                'enabled' => (bool) $ratio->enabled,
            ])->all(),
            'defaults' => ['runner' => 10000, 'tutor' => 8000, 'agent' => 0],
        ]);
    }

    public function updateRatios(Request $request, AuditLogger $audit): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof AdminUser, 401);
        $data = $request->validate([
            'items' => ['required', 'array'],
            'items.*.role_code' => ['required', 'string', 'in:runner,tutor,agent'],
            'items.*.bps' => ['required', 'integer', 'min:0', 'max:10000'],
            'items.*.enabled' => ['sometimes', 'boolean'],
        ]);
        foreach ($data['items'] as $row) {
            SaobeiSplitRatio::query()->updateOrCreate(
                ['role_code' => $row['role_code']],
                ['bps' => $row['bps'], 'enabled' => $row['enabled'] ?? true],
            );
        }
        $audit->record($actor, 'saobei.split.ratios', 'saobei_split_ratio', null, null, ['roles' => array_column($data['items'], 'role_code')]);

        return $this->ratios();
    }

    /** @return array<string,mixed> */
    private function present(PaymentSplitPlan $plan): array
    {
        return [
            'id' => $plan->public_id,
            'payment_id' => $plan->payment_id,
            'business_type' => $plan->business_type,
            'business_id' => $plan->business_id,
            'status' => $plan->status,
            'total_cents' => $plan->total_cents,
            'platform_cents' => $plan->platform_cents,
            'retry_count' => $plan->retry_count,
            'next_retry_at' => $plan->next_retry_at?->toIso8601String(),
            'degrade_reason' => $plan->degrade_reason,
            'frozen_at' => $plan->frozen_at?->toIso8601String(),
            'settled_at' => $plan->settled_at?->toIso8601String(),
            'provider_split_no' => $plan->provider_split_no,
            'provider_finish_no' => $plan->provider_finish_no,
            'items' => $plan->relationLoaded('items') ? $plan->items->map(fn (PaymentSplitItem $item): array => [
                'id' => $item->id,
                'role' => $item->role,
                'owner_type' => $item->owner_type,
                'owner_id' => $item->owner_id,
                'amount_cents' => $item->amount_cents,
                'ratio_bps' => $item->ratio_bps,
                'status' => $item->status,
                'wallet_fallback' => (bool) $item->wallet_fallback,
                'fallback_reason' => $item->fallback_reason,
            ])->all() : [],
            'created_at' => $plan->created_at?->toIso8601String(),
        ];
    }
}
