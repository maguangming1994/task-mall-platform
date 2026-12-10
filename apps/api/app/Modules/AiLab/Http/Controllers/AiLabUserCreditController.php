<?php

namespace App\Modules\AiLab\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\AiLab\Exceptions\AiLabException;
use App\Modules\AiLab\Models\AiLabCreditOrder;
use App\Modules\AiLab\Services\AiLabCreditOrderService;
use App\Modules\AiLab\Services\AiLabCreditService;
use App\Modules\AiLab\Support\AiLabErrorCode;
use App\Modules\Assets\Services\AssetLedgerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AiLabUserCreditController extends Controller
{
    public function __construct(
        private readonly AiLabCreditService $credits,
        private readonly AiLabCreditOrderService $orders,
        private readonly AssetLedgerService $assets,
    ) {}

    public function packages(): JsonResponse
    {
        return ApiResponse::success(['items' => $this->orders->packages(true)]);
    }

    public function account(Request $request): JsonResponse
    {
        $user = $request->user();
        $wallet = $this->assets->account($user);

        return ApiResponse::success([
            'credits' => $this->credits->snapshot('user', (int) $user->id),
            'wallet' => [
                'available_cents' => (int) $wallet->wallet_available_cents,
                'frozen_cents' => (int) $wallet->wallet_frozen_cents,
            ],
        ]);
    }

    public function orders(Request $request): JsonResponse
    {
        $user = $request->user();
        $paginator = $this->orders->listOrders(
            $request->only(['status']),
            'user',
            (int) $user->id,
            (int) $request->query('page_size', 20),
        );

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

    public function purchase(Request $request): JsonResponse
    {
        $data = $request->validate([
            'package_code' => ['required', 'string', 'max:40'],
        ]);

        $order = $this->orders->purchaseWithWallet(
            $request->user(),
            $data['package_code'],
            $request->header('Idempotency-Key'),
        );

        return ApiResponse::success([
            'order' => $this->orders->presentOrder($order),
            'credits' => $this->credits->snapshot('user', (int) $request->user()->id),
        ], 201, '创作点已到账。');
    }

    public function cancel(Request $request, string $order): JsonResponse
    {
        $user = $request->user();
        $model = AiLabCreditOrder::query()->where('public_id', $order)->first();
        if ($model === null || $model->buyer_scope_type !== 'user' || (int) $model->buyer_scope_id !== (int) $user->id) {
            throw new AiLabException(AiLabErrorCode::INVALID_INPUT, '订单不存在。', 404);
        }
        if ($model->status !== AiLabCreditOrder::STATUS_PENDING) {
            throw new AiLabException(AiLabErrorCode::CREDIT_ORDER_STATE_INVALID, '当前订单状态不可取消。', 409);
        }

        $model->status = AiLabCreditOrder::STATUS_CANCELED;
        $model->canceled_at = now();
        $model->save();

        return ApiResponse::success($this->orders->presentOrder($model), 200, '订单已取消。');
    }

    public function ledger(Request $request): JsonResponse
    {
        $user = $request->user();
        $paginator = $this->orders->listLedger(
            $request->only(['type']),
            'user',
            (int) $user->id,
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
}
