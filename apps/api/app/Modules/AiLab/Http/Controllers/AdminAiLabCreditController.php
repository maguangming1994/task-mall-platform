<?php

namespace App\Modules\AiLab\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Http\Middleware\RequirePlatformAdmin;
use App\Modules\AiLab\Exceptions\AiLabException;
use App\Modules\AiLab\Models\AiLabCreditAccount;
use App\Modules\AiLab\Models\AiLabCreditOrder;
use App\Modules\AiLab\Models\AiLabCreditPackage;
use App\Modules\AiLab\Services\AiLabCreditOrderService;
use App\Modules\AiLab\Services\AiLabCreditService;
use App\Modules\AiLab\Support\AiLabErrorCode;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Store\Models\Store;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminAiLabCreditController extends Controller
{
    public function __construct(
        private readonly AiLabCreditService $credits,
        private readonly AiLabCreditOrderService $orders,
        private readonly AuditLogger $audit,
    ) {}

    public function packages(Request $request): JsonResponse
    {
        $platform = ! RequirePlatformAdmin::isCampusAgent($request->user());

        return ApiResponse::success(['items' => $this->orders->packages(! $platform)]);
    }

    public function storePackage(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9_]+$/'],
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:255'],
            'price_cents' => ['required', 'integer', 'min:1', 'max:100000000'],
            'credits' => ['required', 'integer', 'min:1', 'max:100000000'],
            'bonus_credits' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'validity_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'sort_weight' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);

        if (AiLabCreditPackage::query()->where('code', $data['code'])->exists()) {
            throw new AiLabException(AiLabErrorCode::INVALID_INPUT, '套餐编码已存在。', 422);
        }

        $package = AiLabCreditPackage::query()->create($data + [
            'bonus_credits' => $data['bonus_credits'] ?? 0,
            'validity_days' => $data['validity_days'] ?? 0,
            'status' => $data['status'] ?? 'active',
            'sort_weight' => $data['sort_weight'] ?? 0,
            'created_by_admin_id' => (int) $request->user()->id,
        ]);

        $this->audit->record($request->user(), 'ai_lab.credit_package.create', 'ai_lab_credit_package', $package->public_id, null, $data);

        return ApiResponse::success($this->orders->presentPackage($package), 201, '套餐已创建。');
    }

    public function updatePackage(Request $request, string $package): JsonResponse
    {
        $model = AiLabCreditPackage::query()->where('public_id', $package)->first();
        if ($model === null) {
            throw new AiLabException(AiLabErrorCode::INVALID_INPUT, '套餐不存在。', 404);
        }

        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:255'],
            'price_cents' => ['nullable', 'integer', 'min:1', 'max:100000000'],
            'credits' => ['nullable', 'integer', 'min:1', 'max:100000000'],
            'bonus_credits' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'validity_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'sort_weight' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);

        $before = $this->orders->presentPackage($model);
        $model->fill($data);
        $model->save();
        $this->audit->record($request->user(), 'ai_lab.credit_package.update', 'ai_lab_credit_package', $model->public_id, $before, $this->orders->presentPackage($model));

        return ApiResponse::success($this->orders->presentPackage($model), 200, '套餐已更新。');
    }

    public function orders(Request $request): JsonResponse
    {
        $platform = ! RequirePlatformAdmin::isCampusAgent($request->user());
        $paginator = $this->orders->listOrders(
            $request->only(['status', 'keyword']),
            $platform ? null : 'agent',
            $platform ? null : (int) $request->user()->id,
            (int) $request->query('page_size', 20),
        );

        $paginator->getCollection()->load(['buyer', 'buyerUser']);

        return ApiResponse::success([
            'items' => collect($paginator->items())->map(fn (AiLabCreditOrder $order) => $this->orders->presentOrder($order))->all(),
            'pagination' => [
                'page' => $paginator->currentPage(),
                'page_size' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function createOrder(Request $request): JsonResponse
    {
        $data = $request->validate([
            'package_code' => ['required', 'string', 'max:40'],
            'remark' => ['nullable', 'string', 'max:255'],
        ]);

        $order = $this->orders->createOrder(
            'agent',
            (int) $request->user()->id,
            $data['package_code'],
            $request->header('Idempotency-Key'),
            $data['remark'] ?? null,
        );

        return ApiResponse::success($this->orders->presentOrder($order), 201, '订单已创建，请完成线下付款后等待平台确认。');
    }

    public function cancelOrder(Request $request, string $order): JsonResponse
    {
        $model = $this->findOrder($order);
        $this->orders->cancelOrder(
            $model,
            (int) $request->user()->id,
            ! RequirePlatformAdmin::isCampusAgent($request->user()),
        );

        return ApiResponse::success($this->orders->presentOrder($model->fresh()), 200, '订单已取消。');
    }

    public function markPaid(Request $request, string $order): JsonResponse
    {
        $model = $this->findOrder($order);
        $data = $request->validate([
            'payment_reference' => ['nullable', 'string', 'max:120'],
            'remark' => ['nullable', 'string', 'max:255'],
        ]);

        if ($data['payment_reference'] ?? null) {
            $model->payment_reference = $data['payment_reference'];
        }
        if ($data['remark'] ?? null) {
            $model->remark = $data['remark'];
        }
        $model->save();

        $model = $this->credits->creditPurchase($model, (int) $request->user()->id);
        $this->audit->record($request->user(), 'ai_lab.credit_order.mark_paid', 'ai_lab_credit_order', $model->public_id, null, [
            'total_credits' => $model->total_credits,
        ]);

        return ApiResponse::success($this->orders->presentOrder($model), 200, '收款已确认，创作点已入账。');
    }

    public function refundOrder(Request $request, string $order): JsonResponse
    {
        $model = $this->findOrder($order);
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $model = $this->credits->refundOrder($model, (int) $request->user()->id, $data['reason']);
        $this->audit->record($request->user(), 'ai_lab.credit_order.refund', 'ai_lab_credit_order', $model->public_id, null, $data);

        return ApiResponse::success($this->orders->presentOrder($model), 200, '订单已退款。');
    }

    public function accounts(Request $request): JsonResponse
    {
        $platform = ! RequirePlatformAdmin::isCampusAgent($request->user());
        $paginator = $this->orders->listAccounts(
            $request->only(['scope_type']),
            $platform ? null : 'agent',
            $platform ? null : (int) $request->user()->id,
            (int) $request->query('page_size', 20),
        );

        return ApiResponse::success([
            'items' => collect($paginator->items())->map(fn (AiLabCreditAccount $account) => $this->orders->presentAccount($account))->all(),
            'pagination' => [
                'page' => $paginator->currentPage(),
                'page_size' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function allocate(Request $request): JsonResponse
    {
        $platform = ! RequirePlatformAdmin::isCampusAgent($request->user());
        $data = $request->validate([
            'to_store_id' => ['required', 'integer', 'min:1'],
            'units' => ['required', 'integer', 'min:1', 'max:100000000'],
            'remark' => ['nullable', 'string', 'max:255'],
            'from_admin_id' => [$platform ? 'required' : 'nullable', 'integer', 'min:1'],
        ]);

        $fromAdminId = $platform ? (int) $data['from_admin_id'] : (int) $request->user()->id;
        $allocation = $this->credits->allocate(
            $fromAdminId,
            (int) $data['to_store_id'],
            (int) $data['units'],
            (int) $request->user()->id,
            $request->header('Idempotency-Key'),
            $data['remark'] ?? null,
        );
        $this->audit->record($request->user(), 'ai_lab.credit.allocate', 'ai_lab_credit_allocation', $allocation->public_id, null, $data);

        return ApiResponse::success([
            'id' => $allocation->public_id,
            'from_admin_id' => $allocation->from_admin_id,
            'to_store_id' => $allocation->to_store_id,
            'units' => $allocation->units,
            'created_at' => $allocation->created_at?->toIso8601String(),
        ], 201, '创作点已分配。');
    }

    public function ledger(Request $request): JsonResponse
    {
        $platform = ! RequirePlatformAdmin::isCampusAgent($request->user());
        $paginator = $this->orders->listLedger(
            $request->only(['type', 'scope_type']),
            $platform ? null : 'agent',
            $platform ? null : (int) $request->user()->id,
            (int) $request->query('page_size', 20),
        );

        return ApiResponse::success([
            'items' => collect($paginator->items())->map(fn ($entry) => $this->orders->presentLedger($entry))->all(),
            'pagination' => [
                'page' => $paginator->currentPage(),
                'page_size' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function adjust(Request $request, string $account): JsonResponse
    {
        $model = AiLabCreditAccount::query()->where('public_id', $account)->first();
        if ($model === null) {
            throw new AiLabException(AiLabErrorCode::CREDIT_ACCOUNT_NOT_FOUND, '创作点账户不存在。', 404);
        }

        $data = $request->validate([
            'units' => ['required', 'integer', 'not_in:0', 'min:-100000000', 'max:100000000'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $model = $this->credits->adjust($model, (int) $data['units'], (int) $request->user()->id, $data['reason']);
        $this->audit->record($request->user(), 'ai_lab.credit.adjust', 'ai_lab_credit_account', $model->public_id, null, $data);

        return ApiResponse::success($this->orders->presentAccount($model), 200, '账户已调整。');
    }

    public function stores(): JsonResponse
    {
        $items = Store::query()
            ->withoutGlobalScope('campus_context')
            ->where('status', Store::STATUS_ACTIVE)
            ->orderBy('name')
            ->limit(200)
            ->get(['id', 'public_id', 'name'])
            ->map(fn (Store $store) => [
                'id' => $store->id,
                'public_id' => $store->public_id,
                'name' => $store->name,
            ]);

        return ApiResponse::success(['items' => $items]);
    }

    private function findOrder(string $publicId): AiLabCreditOrder
    {
        $order = AiLabCreditOrder::query()->where('public_id', $publicId)->first();
        if ($order === null) {
            throw new AiLabException(AiLabErrorCode::INVALID_INPUT, '订单不存在。', 404);
        }

        return $order;
    }
}
