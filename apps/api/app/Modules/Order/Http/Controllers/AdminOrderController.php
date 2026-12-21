<?php

namespace App\Modules\Order\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Auth\Services\PhoneVerificationService;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Services\AdminOrderCancellationService;
use App\Modules\Order\Services\AdminOrderPresenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminOrderController extends Controller
{
    private function financeOnly(AdminUser $admin): bool
    {
        return $admin->hasPermission('finance.manage')
            && ! $admin->hasPermission('fulfillment.manage')
            && ! $admin->hasPermission('after_sale.review');
    }

    public function index(Request $request, AdminOrderPresenter $presenter, PhoneVerificationService $phoneVerification): JsonResponse
    {
        if ($this->financeOnly($request->user())) {
            $number = $request->validate(['order_no' => ['required', 'string', 'max:100']])['order_no'];
            $order = Order::query()->where('order_no', $number)
                ->when(is_int($request->attributes->get('campus_database_id')),
                    fn ($query) => $query->where('campus_id', $request->attributes->get('campus_database_id')))
                ->firstOrFail();

            return ApiResponse::success(['items' => [$order->only([
                'order_no', 'status', 'paid_wallet_amount', 'paid_external_amount', 'paid_points',
                'refunded_wallet_amount', 'refunded_external_amount', 'refunded_points',
            ])]]);
        }

        $filters = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'page_size' => ['sometimes', 'integer', 'min:10', 'max:100'],
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'status' => ['sometimes', 'nullable', 'string', 'max:32'],
            'tab' => ['sometimes', 'nullable', 'in:all,pending_payment,pending_fulfillment,shipped,completed,after_sale,store_delivery'],
            'fulfillment_type' => ['sometimes', 'nullable', 'in:logistics,no_logistics,virtual_delivery'],
            'cash_payment_method' => ['sometimes', 'nullable', 'in:wallet,wechat,saobei'],
            'created_from' => ['sometimes', 'nullable', 'date'],
            'created_to' => ['sometimes', 'nullable', 'date', 'after_or_equal:created_from'],
        ]);

        $summaryQuery = Order::query();
        $this->applyFilters($summaryQuery, [...$filters, 'status' => null], $phoneVerification);
        $statusCounts = (clone $summaryQuery)
            ->reorder()
            ->selectRaw('status, COUNT(*) AS aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->map(fn ($value): int => (int) $value);
        $tabCounts = [
            'all' => (int) $statusCounts->sum(),
            'pending_payment' => (int) ($statusCounts->get('pending_payment') ?? 0),
            'pending_fulfillment' => (int) ($statusCounts->get('pending_fulfillment') ?? 0),
            'shipped' => (int) $statusCounts->only(['partially_fulfilled', 'fulfilled', 'shipped', 'delivered'])->sum(),
            'completed' => (int) ($statusCounts->get('completed') ?? 0),
            'after_sale' => (int) $statusCounts->only(['refund_processing', 'refunded', 'partially_refunded'])->sum(),
            'store_delivery' => (clone $summaryQuery)->where('store_fulfillment_mode', 'delivery')->count(),
        ];

        $query = Order::query()->with(['user', 'items', 'fulfillments', 'refunds', 'exchanges']);
        $this->applyFilters($query, $filters, $phoneVerification);
        $this->applyTab($query, $filters['tab'] ?? 'all');
        $paginator = $query->latest('orders.id')->paginate((int) ($filters['page_size'] ?? 20));
        /** @var AdminUser $admin */
        $admin = $request->user();

        return ApiResponse::success([
            'items' => $presenter->presentMany($paginator->getCollection(), $admin->hasPermission('user.view_sensitive')),
            'pagination' => [
                'page' => $paginator->currentPage(),
                'page_size' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
            'summary' => [
                'total' => $tabCounts['all'],
                'status_counts' => $statusCounts,
                'tab_counts' => $tabCounts,
                'pending_fulfillment' => $tabCounts['pending_fulfillment'],
                'paid_cash_amount' => (int) (clone $summaryQuery)
                    ->reorder()
                    ->selectRaw('COALESCE(SUM(paid_wallet_amount + paid_external_amount), 0) AS aggregate')
                    ->value('aggregate'),
                'refunded_cash_amount' => (int) (clone $summaryQuery)
                    ->reorder()
                    ->selectRaw('COALESCE(SUM(refunded_wallet_amount + refunded_external_amount), 0) AS aggregate')
                    ->value('aggregate'),
            ],
        ]);
    }

    public function show(Request $request, Order $order, AdminOrderPresenter $presenter): JsonResponse
    {
        abort_if($this->financeOnly($request->user()), 403);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $items = $presenter->presentMany(
            new Collection([$order]),
            $admin->hasPermission('user.view_sensitive'),
            true,
        );

        return ApiResponse::success($items->first());
    }

    public function cancel(
        Request $request,
        Order $order,
        AdminOrderCancellationService $cancellations,
        AdminOrderPresenter $presenter,
        AuditLogger $audit,
    ): JsonResponse {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:200']]);
        $reason = trim((string) ($data['reason'] ?? '')) ?: '管理员取消订单';

        /** @var AdminUser $admin */
        $admin = $request->user();
        $showSensitive = $admin->hasPermission('user.view_sensitive');
        $before = $presenter->presentMany(new Collection([$order]), $showSensitive)->first();
        $cancelled = $cancellations->cancel($admin, $order, $reason);
        $after = $presenter->presentMany(new Collection([$cancelled]), $showSensitive, true)->first();

        if (($before['status'] ?? null) !== ($after['status'] ?? null)) {
            $audit->record($admin, 'order.cancel', 'order', $order->public_id, $before, $after, $reason);
        }

        return ApiResponse::success($after, 200, '订单已取消。');
    }

    private function applyTab(Builder $query, string $tab): void
    {
        match ($tab) {
            'pending_payment', 'pending_fulfillment', 'completed' => $query->where('orders.status', $tab),
            'shipped' => $query->whereIn('orders.status', ['partially_fulfilled', 'fulfilled', 'shipped', 'delivered']),
            'after_sale' => $query->whereIn('orders.status', ['refund_processing', 'refunded', 'partially_refunded']),
            'store_delivery' => $query->where('orders.store_fulfillment_mode', 'delivery'),
            default => null,
        };
    }

    /** @param array<string, mixed> $filters */
    private function applyFilters(Builder $query, array $filters, PhoneVerificationService $phoneVerification): void
    {
        $query
            ->when($filters['status'] ?? null, fn (Builder $builder, string $status) => $builder->where('orders.status', $status))
            ->when($filters['fulfillment_type'] ?? null, fn (Builder $builder, string $type) => $builder->where('orders.fulfillment_type', $type))
            ->when($filters['cash_payment_method'] ?? null, fn (Builder $builder, string $method) => $builder->where('orders.cash_payment_method', $method))
            ->when($filters['created_from'] ?? null, fn (Builder $builder, string $date) => $builder->where('orders.created_at', '>=', $date))
            ->when($filters['created_to'] ?? null, fn (Builder $builder, string $date) => $builder->where('orders.created_at', '<=', $date));

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search === '') {
            return;
        }

        $normalizedPhone = preg_replace('/[^0-9+]/', '', $search) ?? $search;
        $query->where(function (Builder $builder) use ($search, $normalizedPhone, $phoneVerification): void {
            $builder
                ->where('orders.order_no', 'like', '%'.$search.'%')
                ->orWhere('orders.public_id', $search)
                ->orWhereHas('user', function (Builder $userQuery) use ($search, $normalizedPhone, $phoneVerification): void {
                    $userQuery->where('public_id', $search)->orWhere('nickname', 'like', '%'.$search.'%');
                    if (preg_match('/^\+?[0-9]{7,20}$/', $normalizedPhone) === 1) {
                        $userQuery->orWhere('phone_hash', $phoneVerification->phoneHash($normalizedPhone));
                    }
                });
        });
    }
}
