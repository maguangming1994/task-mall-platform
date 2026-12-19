<?php

namespace App\Modules\SecondHand\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Account\Models\UserAddress;
use App\Modules\Assets\Services\AssetLedgerService;
use App\Modules\Campus\Models\Campus;
use App\Modules\Payment\Services\PaymentSceneChannelService;
use App\Modules\Payment\Services\PaymentService;
use App\Modules\SecondHand\Models\SecondHandItem;
use App\Modules\SecondHand\Models\SecondHandOrder;
use App\Modules\SecondHand\Services\SecondHandNotificationService;
use App\Modules\Upload\Models\UploadedFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SecondHandOrderController extends Controller
{
    private const CONDITIONS = [
        'new' => '全新',
        'like_new' => '几乎全新',
        'very_good' => '轻微使用',
        'good' => '正常使用',
        'fair' => '明显使用',
    ];

    public function __construct(
        private readonly AssetLedgerService $ledger,
        private readonly SecondHandNotificationService $notify,
        private readonly PaymentService $payment,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:50'],
            'role' => ['required', Rule::in(['buyer', 'seller'])],
            'counterparty_id' => ['nullable', 'string', 'max:64'],
            'status' => ['nullable', 'string'],
        ]);
        $page = $data['page'] ?? 1;
        $size = $data['page_size'] ?? 20;
        $user = $request->user();

        $query = SecondHandOrder::query()->with(['item', 'buyer', 'seller']);
        if ($data['role'] === 'buyer') {
            $query->where('buyer_user_id', $user->id);
        } else {
            $query->where('seller_user_id', $user->id);
        }
        if (isset($data['counterparty_id'])) {
            $peer = $data['role'] === 'buyer' ? 'seller' : 'buyer';
            $query->whereHas($peer, fn ($q) => $q->where('public_id', $data['counterparty_id']));
        }
        if (! empty($data['status'])) {
            $query->where('status', $data['status']);
        }
        $query->latest('id');
        $total = $query->count();
        $orders = $query->forPage($page, $size)->get();

        return ApiResponse::success([
            'items' => $orders->map(fn (SecondHandOrder $o) => $this->present($o, $user->id)),
            'pagination' => ['page' => $page, 'page_size' => $size, 'total' => $total],
        ]);
    }

    public function show(Request $request, SecondHandOrder $order): JsonResponse
    {
        $user = $request->user();
        abort_unless($order->buyer_user_id === $user->id || $order->seller_user_id === $user->id, 404);
        $order->loadMissing(['item', 'buyer', 'seller']);

        return ApiResponse::success($this->present($order, $user->id, true));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'item_id' => ['required', 'string'],
            'trade_type' => ['nullable', Rule::in(['meetup', 'mail'])],
            'address_id' => ['nullable', 'string', 'size:26'],
            'address' => ['nullable', 'array'],
            'buyer_message' => ['nullable', 'string', 'max:100'],
        ]);

        $item = SecondHandItem::where('public_id', $data['item_id'])->firstOrFail();
        abort_unless($item->status === 'on_sale', 409, '商品已售出或下架');
        $buyer = $request->user();
        abort_unless($item->seller_user_id !== $buyer->id, 400, '不能购买自己发布的商品');
        $addressSnapshot = $data['address'] ?? null;
        if (! empty($data['address_id'])) {
            $address = UserAddress::query()->where('public_id', $data['address_id'])->where('user_id', $buyer->id)->firstOrFail();
            $addressSnapshot = [
                ...$address->only(['recipient_name', 'phone', 'province', 'city', 'district', 'detail', 'postal_code', 'campus_address_path']),
                'campus_address_node_id' => $address->campusAddressNode?->public_id,
            ];
        }

        $order = DB::transaction(function () use ($item, $buyer, $data, $request, $addressSnapshot) {
            $tradeType = $data['trade_type'] ?? ($item->trade_type === 'mail' ? 'mail' : 'meetup');
            if ($item->trade_type === 'mail') {
                $tradeType = 'mail';
            } elseif ($item->trade_type === 'meetup') {
                $tradeType = 'meetup';
            }
            abort_if($tradeType === 'mail' && $addressSnapshot === null, 422, '邮寄订单请选择收货地址。');
            $shippingFee = $tradeType === 'mail' ? (int) $item->shipping_fee : 0;

            $order = SecondHandOrder::create([
                'buyer_user_id' => $buyer->id,
                'seller_user_id' => $item->seller_user_id,
                'item_id' => $item->id,
                'title_snapshot' => $item->title,
                'cover_snapshot' => $item->displayCover(),
                'price' => $item->price,
                'shipping_fee' => $shippingFee,
                'trade_type' => $tradeType,
                'address_snapshot' => $addressSnapshot,
                'buyer_message' => isset($data['buyer_message']) ? (trim($data['buyer_message']) ?: null) : null,
                'status' => 'pending_payment',
                'idempotency_key_hash' => hash('sha256', $request->header('Idempotency-Key') ?: ($request->ip().'|'.$buyer->id.'|'.$item->id)),
            ]);

            return $order;
        });
        $order->loadMissing(['item', 'buyer', 'seller']);
        $this->notify->orderCreated($order);

        return ApiResponse::success($this->present($order, $buyer->id, true), 201);
    }

    public function pay(Request $request, SecondHandOrder $order, PaymentSceneChannelService $sceneChannels): JsonResponse
    {
        $user = $request->user();
        abort_unless($order->buyer_user_id === $user->id, 403);
        abort_unless($order->status === 'pending_payment', 409, '订单状态不允许支付');

        $data = $request->validate([
            'payment_method' => ['nullable', Rule::in(['wallet', 'wechat', 'saobei'])],
        ]);

        $method = $data['payment_method'] ?? 'wallet';
        $sceneChannels->assertAllowed('second_hand_order', $method);

        if ($method === 'wechat' || $method === 'saobei') {
            // 外部支付：创建支付单，返回调起参数，等回调确认后更新订单状态
            $scene = $request->header('X-Client-Platform', 'wechat-mini');
            abort_unless(in_array($scene, ['wechat-mini', 'h5-wechat', 'h5-browser'], true), 422, '不支持的平台场景');
            $key = (string) $request->header('Idempotency-Key', '');
            abort_unless(strlen($key) >= 12 && strlen($key) <= 128, 422, 'Idempotency-Key is required.');
            $payment = $this->payment->createSecondHandPayment($order, $user, $scene, $key, $method);

            return ApiResponse::success([
                'payment' => $this->payment->present($payment),
                'order' => $this->present($order->fresh(), $user->id, true),
            ]);
        }

        DB::transaction(function () use ($order, $user, $data) {
            $locked = SecondHandOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'pending_payment', 409, '订单状态不允许支付');
            $amount = (int) $locked->price + (int) $locked->shipping_fee;

            // 钱包余额扣款（余额不足时抛出 ValidationException，由全局异常处理器返回 422）
            $this->ledger->changeWallet(
                $user,
                -$amount,
                '二手闲置订单支付',
                'second-hand-order-payment:'.$locked->public_id,
                null,
                'second_hand_payment',
            );

            $locked->update([
                'status' => 'paid',
                'paid_amount' => $amount,
                'paid_at' => now(),
                'cash_payment_method' => $data['payment_method'] ?? 'wallet',
            ]);
            $locked->item()->update(['status' => 'reserved']);
        });
        $order->refresh();
        $this->notify->orderPaid($order);

        return ApiResponse::success($this->present($order, $user->id, true));
    }

    public function ship(Request $request, SecondHandOrder $order): JsonResponse
    {
        $user = $request->user();
        abort_unless($order->seller_user_id === $user->id, 403);
        abort_unless($order->status === 'paid', 409, '订单状态不允许发货');

        $data = $request->validate([
            'logistics_company' => ['nullable', 'string', 'max:50'],
            'tracking_no' => ['nullable', 'string', 'max:100'],
        ]);
        if ($order->trade_type === 'mail') {
            abort_if(blank($data['logistics_company'] ?? null) || blank($data['tracking_no'] ?? null), 422, '邮寄订单请填写物流公司和运单号。');
        }

        $order->update([
            'status' => 'shipped',
            'shipped_at' => now(),
            'logistics_company' => $data['logistics_company'] ?? null,
            'tracking_no' => $data['tracking_no'] ?? null,
        ]);
        $this->notify->orderShipped($order);

        return ApiResponse::success($this->present($order, $user->id, true));
    }

    public function complete(Request $request, SecondHandOrder $order): JsonResponse
    {
        $user = $request->user();
        abort_unless($order->buyer_user_id === $user->id, 403);
        // 邮寄订单必须等卖家发货后才能确认收货，避免未收货即释放托管货款；面交订单可在付款后直接确认交付。
        abort_unless($this->canComplete($order->trade_type, $order->status), 409, '订单状态不允许确认收货');

        DB::transaction(function () use ($order) {
            $locked = SecondHandOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            abort_unless($this->canComplete($locked->trade_type, $locked->status), 409, '订单状态不允许确认收货');

            // 托管货款结算给卖家钱包
            if ($locked->paid_amount > 0) {
                $seller = User::query()->findOrFail($locked->seller_user_id);
                $this->ledger->changeWallet(
                    $seller,
                    $locked->paid_amount,
                    '二手闲置订单结算',
                    'second-hand-order-settle:'.$locked->public_id,
                    null,
                    'second_hand_settlement',
                );
            }

            $locked->update(['status' => 'completed', 'completed_at' => now()]);
            $locked->item()->update(['status' => 'sold']);
        });
        $order->refresh();
        $this->notify->orderCompleted($order);

        return ApiResponse::success($this->present($order, $user->id, true));
    }

    public function cancel(Request $request, SecondHandOrder $order): JsonResponse
    {
        $user = $request->user();
        abort_unless($order->buyer_user_id === $user->id || $order->seller_user_id === $user->id, 403);
        abort_unless(in_array($order->status, ['pending_payment', 'paid'], true), 409, '订单状态不允许取消');

        DB::transaction(function () use ($order) {
            $locked = SecondHandOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($locked->status, ['pending_payment', 'paid'], true), 409, '订单状态不允许取消');

            // 已支付订单取消时，全额退款到买家钱包
            if ($locked->status === 'paid' && $locked->paid_amount > 0) {
                $buyer = User::query()->findOrFail($locked->buyer_user_id);
                $this->ledger->changeWallet(
                    $buyer,
                    $locked->paid_amount,
                    '二手闲置订单取消退款',
                    'second-hand-order-refund:'.$locked->public_id,
                    null,
                    'second_hand_refund',
                );
            }

            $locked->update(['status' => 'cancelled', 'cancelled_at' => now()]);
            if ($locked->item()->where('status', 'reserved')->exists()) {
                $locked->item()->update(['status' => 'on_sale']);
            }
        });
        $order->refresh();
        if ($order->paid_amount > 0) {
            $this->notify->orderCancelled($order);
        }

        return ApiResponse::success($this->present($order, $user->id, true));
    }

    private function canComplete(?string $tradeType, ?string $status): bool
    {
        return $tradeType === 'mail'
            ? $status === 'shipped'
            : in_array($status, ['paid', 'shipped'], true);
    }

    private function present(SecondHandOrder $order, int $viewerId, bool $detail = false): array
    {
        $role = $order->buyer_user_id === $viewerId ? 'buyer' : 'seller';
        $base = [
            'id' => $order->public_id,
            'order_no' => $order->order_no,
            'role' => $role,
            'status' => $order->status,
            'title' => $order->title_snapshot,
            'cover' => $order->cover_snapshot,
            'cover_url' => SecondHandPhotoController::url($order, $order->cover_snapshot),
            'price' => round($order->price / 100, 2),
            'shipping_fee' => round($order->shipping_fee / 100, 2),
            'total_amount' => round(($order->price + $order->shipping_fee) / 100, 2),
            'trade_type' => $order->trade_type,
            'logistics_company' => $order->logistics_company,
            'tracking_no' => $order->tracking_no,
            'item_id' => $order->item?->public_id,
            'counterparty' => $role === 'buyer' ? $this->presentUser($order->seller) : $this->presentUser($order->buyer),
            'created_at' => $order->created_at?->toIso8601String(),
            'paid_at' => $order->paid_at?->toIso8601String(),
            'shipped_at' => $order->shipped_at?->toIso8601String(),
            'completed_at' => $order->completed_at?->toIso8601String(),
        ];
        if ($detail) {
            $base['address'] = $order->address_snapshot;
            $base['buyer_message'] = $order->buyer_message;
            $base['buyer'] = $this->presentUser($order->buyer);
            $base['seller'] = $this->presentUser($order->seller);
            $base['has_refund'] = $order->refund()->where('status', '!=', 'cancelled')->exists();
            $base['has_rated'] = $order->ratings()->where('rater_user_id', $viewerId)->exists();
            // 订单详情展示商品成色与交易地点（快照仅含标题/封面/价格，需回读商品）
            $item = $order->item;
            $base['item_condition'] = $item?->condition;
            $base['item_condition_label'] = $item ? (self::CONDITIONS[$item->condition] ?? $item->condition) : null;
            $base['location'] = $item?->location;
            $base['campus_name'] = $item?->campus_id ? Campus::query()->whereKey($item->campus_id)->value('name') : null;
        }

        return $base;
    }

    private function presentUser(?User $user): ?array
    {
        if ($user === null) {
            return null;
        }

        $avatar = $user->avatar_file_id && $user->status === 'active'
            ? UploadedFile::query()
                ->where('owner_user_id', $user->id)
                ->where('purpose', 'avatar')
                ->where('status', 'clean')
                ->find($user->avatar_file_id)
            : null;

        return [
            'id' => $user->public_id,
            'nickname' => $user->nickname ?: '校园用户',
            'avatar' => $avatar ? route('user-avatars.show', ['file' => $avatar], false) : null,
        ];
    }
}
