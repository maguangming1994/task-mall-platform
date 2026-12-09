<?php

namespace App\Modules\Robot\Services;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Campus\Models\Campus;
use App\Modules\Order\Models\Order;
use App\Modules\Robot\Models\RobotOrderBot;
use App\Modules\Robot\Models\RobotOrderBotOrder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use PDO;
use Throwable;

/**
 * 订单机器人：把订单消息推送到 XP 机器人所在的微信群。
 *
 * - 本系统订单：订单支付成功后实时推送（notifyPaid）
 * - 外部系统订单：定时任务读取外部数据库增量轮询（dispatchExternal）
 *
 * 重复推送由 RobotMessageService 的幂等键兜底，同一订单同一群只发一次。
 */
class RobotOrderBotService
{
    public const DEFAULT_TEMPLATE = "所属平台：{platform}\n代理区域：{agent}\n门店：{store}\n收货人：{buyer}\n手机号：{mobile}\n详细地址：{address}\n预约送达：{reserve}\n商品名称：{goods_name}\n规格/属性：{goods_spec}\n该门店当前订单号：{store_serial}";

    /** 外部订单表 status=6 表示已取消（含已退款）。 */
    private const EXTERNAL_CANCELED_STATUS = 6;

    /** 明确失败、可安全重试的消息状态；结果未知（SUBMIT_UNKNOWN）不重试，避免重复推送。 */
    private const FAILED_STATUSES = ['SUBMIT_FAILED', 'FAILED', 'FAIL', 'ERROR', 'CANCELED', 'SKIPPED'];

    private const CANCEL_TEMPLATE = "【订单已取消】\n门店：{store}\n收货人：{buyer}\n商品名称：{goods_name}\n该门店当前订单号：{store_serial}\n订单号：{order_no}";

    /** 外部范围列缺失只记录一次，避免逐单刷日志。 */
    private bool $scopeMissLogged = false;

    public function __construct(private readonly RobotMessageService $messages) {}

    /**
     * 本系统订单支付成功后调用。失败只记录错误，绝不影响支付主流程。
     */
    public function notifyPaid(Order $order): void
    {
        $bots = RobotOrderBot::query()
            ->where('enabled', true)
            ->where('source_type', RobotOrderBot::SOURCE_INTERNAL)
            ->where(fn ($query) => $query->whereNull('campus_id')->orWhere('campus_id', $order->campus_id))
            ->get();

        foreach ($bots as $bot) {
            // 配置了本系统门店范围时，只推送所选门店的订单；未选择门店表示接收该校全部订单。
            $scopeStores = array_map('intval', (array) ($bot->internal_scope['store_ids'] ?? []));
            if ($scopeStores !== []) {
                $orderStoreIds = $order->items()->pluck('store_id')
                    ->filter()
                    ->map(fn ($id): int => (int) $id)
                    ->unique()
                    ->all();
                if ($orderStoreIds === [] || array_intersect($orderStoreIds, $scopeStores) === []) {
                    continue;
                }
            }
            try {
                $this->sendOrderToTargets($bot, $order);
                $bot->forceFill(['last_error' => null, 'last_synced_at' => now()])->save();
            } catch (Throwable $e) {
                Log::warning('robot order bot notify failed', [
                    'bot' => $bot->public_id,
                    'order_no' => $order->order_no,
                    'error' => $e->getMessage(),
                ]);
                $bot->forceFill(['last_error' => mb_substr($e->getMessage(), 0, 500)])->save();
            }
        }
    }

    /**
     * 定时任务入口：轮询所有启用的外部订单机器人。
     *
     * @return array{bots:int,dispatched:int}
     */
    public function dispatchExternal(?string $botPublicId = null, int $limit = 20): array
    {
        $bots = RobotOrderBot::query()
            ->where('enabled', true)
            ->where('source_type', RobotOrderBot::SOURCE_EXTERNAL)
            ->when(filled($botPublicId), fn ($query) => $query->where('public_id', $botPublicId))
            ->orderBy('id')
            ->limit(max(1, $limit))
            ->get();

        $dispatched = 0;
        foreach ($bots as $bot) {
            if (! $this->intervalElapsed($bot)) {
                continue;
            }
            try {
                $dispatched += $this->pollExternal($bot);
            } catch (Throwable $e) {
                Log::warning('robot order bot external poll failed', [
                    'bot' => $bot->public_id,
                    'error' => $e->getMessage(),
                ]);
                $bot->forceFill([
                    'last_error' => mb_substr($e->getMessage(), 0, 500),
                    'last_synced_at' => now(),
                ])->save();
            }
        }

        return ['bots' => $bots->count(), 'dispatched' => $dispatched];
    }

    /**
     * 立即推送一条测试消息到指定群。
     */
    public function test(RobotOrderBot $bot, string $targetId, string $groupId): array
    {
        $targets = collect($bot->robot_targets ?? []);
        $target = $targetId !== '' ? $targets->firstWhere('target_id', $targetId) : null;
        // 兼容早期未生成 target_id 的配置：未匹配到时回退到第一个机器人
        $target ??= $targets->first();
        $group = is_array($target) ? collect($target['groups'] ?? [])->firstWhere('group_id', $groupId) : null;
        if (! is_array($target) || ! is_array($group)) {
            throw new \InvalidArgumentException('机器人或群不属于当前订单机器人配置。');
        }

        $text = $this->render($bot, $this->testVariables($bot));
        $record = $this->messages->sendGroupText($this->actor($bot), [
            'device_id' => (string) $target['device_id'],
            'wxid' => (string) $target['wxid'],
            'group_id' => (string) $group['group_id'],
            'group_name' => $group['group_name'] ?? null,
            'message' => $text,
        ], 'order-bot-test:'.$bot->public_id.':'.bin2hex(random_bytes(8)), [
            'trigger_type' => 'ORDER_BOT_TEST',
            'order_bot_id' => $bot->id,
        ]);

        return $this->messages->present($record);
    }

    /** 轮询单个外部机器人，返回成功推送的订单数。 */
    private function pollExternal(RobotOrderBot $bot): int
    {
        $this->scopeMissLogged = false;
        $query = trim((string) $bot->external_query);
        if ($query === '' || ! filled($bot->external_connection['database'] ?? null)) {
            throw new \RuntimeException('外部数据库或查询语句未配置完整。');
        }

        $pdo = $this->externalPdo($bot);
        $isFull = $bot->sync_mode === RobotOrderBot::SYNC_FULL;
        $fromId = $isFull ? 0 : (int) $bot->last_order_id;
        $scope = $bot->external_scope ?? [];
        $scopeUniacid = (int) ($scope['uniacid'] ?? 0);
        $scopeAgent = (int) ($scope['agent_id'] ?? 0);
        $scopeStores = $this->scopeStoreIds($scope);
        $scopeStore = $scopeStores[0] ?? 0;
        $params = [':last_id' => $fromId];
        // 默认查询带 :scope_stores 占位符时把多店铺条件下推到 SQL；自定义查询未含占位符则保持 PHP 过滤
        $sqlScoped = $scopeStores !== [] && str_contains($query, ':scope_stores');
        if (str_contains($query, ':scope_stores')) {
            $params[':scope_stores'] = implode(',', $scopeStores);
        }
        // 兼容单店铺占位符 :scope_store（不能匹配到 :scope_stores）
        if (preg_match('/:scope_store(?!s)/', $query) === 1) {
            $params[':scope_store'] = $scopeStore;
        }
        $stmt = $pdo->prepare($query);

        $sent = 0;
        $scanFrom = $fromId;
        $lastId = $fromId;
        $pendingId = 0;
        // 单次最多处理 500 条，避免积压时长时间占用进程
        for ($round = 0; $round < 10; $round++) {
            $params[':last_id'] = $scanFrom;
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if ($rows === []) {
                break;
            }

            // 游标回退重查时，已推送订单直接跳过，避免重复推送。
            $rowIds = array_values(array_filter(array_map(
                fn (array $row): int => (int) ($row['id'] ?? 0),
                $rows,
            ), fn (int $id): bool => $id > 0));
            $pushed = array_fill_keys(
                RobotOrderBotOrder::query()
                    ->where('bot_id', $bot->id)
                    ->whereIn('external_order_id', $rowIds)
                    ->pluck('external_order_id')
                    ->map(fn ($id): int => (int) $id)
                    ->all(),
                true,
            );

            $roundMax = $scanFrom;
            foreach ($rows as $row) {
                $orderId = (int) ($row['id'] ?? 0);
                if ($orderId <= 0) {
                    continue;
                }
                $roundMax = max($roundMax, $orderId);
                // 配置了店铺范围时，只推送该门店的订单
                if (! $this->matchesExternalScope($row, $scopeUniacid, $scopeAgent, $scopeStores)) {
                    continue;
                }

                $isPaid = (int) ($row['is_pay'] ?? 1) === 1 && (int) ($row['paytime'] ?? 1) > 0;
                if (! $isPaid) {
                    // 未支付订单可能稍后支付：记录最早一笔阻塞游标，但继续处理同批后续已支付订单。
                    // 已关闭/取消，或超过 24 小时仍未支付，视为放弃可直接推进，避免游标永久卡死。
                    $status = (int) ($row['status'] ?? 0);
                    $addtime = (int) ($row['addtime'] ?? 0);
                    if ($status !== self::EXTERNAL_CANCELED_STATUS && ! ($addtime > 0 && $addtime < time() - 86400)) {
                        $pendingId = $pendingId === 0 ? $orderId : min($pendingId, $orderId);
                    }

                    continue;
                }

                // 已取消（status=6）的订单不再推下单消息；若此前从未推送过，则补一条取消通知
                if ((int) ($row['status'] ?? 0) === self::EXTERNAL_CANCELED_STATUS) {
                    $sent += $this->notifyCanceledIfNeverPushed($bot, $row);

                    continue;
                }

                if (isset($pushed[$orderId])) {
                    // 已推送过（游标回退重查）跳过，避免重复推送。
                    continue;
                }

                $orderRef = (string) ($row['order_no'] ?? $orderId);
                $text = $this->render($bot, $this->externalVariables($row, $bot));
                $count = $this->sendTextToTargets($bot, $text, 'external:'.$orderRef);
                if ($count > 0) {
                    $this->rememberPushedOrder($bot, $row);
                    $sent += $count;
                }
            }

            $lastId = max($lastId, $roundMax);
            if ($pendingId > 0) {
                // 游标不得越过最早的未支付订单；本轮已处理过的后续订单由去重跳过。
                $lastId = min($lastId, $pendingId - 1);
            }
            if (count($rows) < 50 || ! $sqlScoped || $roundMax <= $scanFrom) {
                break;
            }
            $scanFrom = $roundMax;
        }

        $canceled = $this->dispatchCancellations($bot, $pdo);

        $bot->forceFill([
            'last_order_id' => $lastId,
            'last_synced_at' => now(),
            'last_error' => null,
            'dispatched_total' => (int) $bot->dispatched_total + $sent + $canceled,
            // full 同步只有在没有 pending 阻塞时才切回 incremental，否则保持 full 继续补数据。
            'sync_mode' => $isFull && $pendingId === 0 ? RobotOrderBot::SYNC_INCREMENTAL : $bot->sync_mode,
        ])->save();

        return $sent + $canceled;
    }

    /** 支付后很快退款/取消、从未推送过的订单，补发一条取消通知（仅近 24 小时）。 */
    private function notifyCanceledIfNeverPushed(RobotOrderBot $bot, array $row): int
    {
        $id = (int) ($row['id'] ?? 0);
        if ($id <= 0) {
            return 0;
        }
        if (RobotOrderBotOrder::query()->where('bot_id', $bot->id)->where('external_order_id', $id)->exists()) {
            return 0;
        }
        $paytime = (int) ($row['paytime'] ?? 0);
        if ($paytime > 0 && $paytime < time() - 86400) {
            return 0;
        }

        try {
            $text = $this->renderCancel($bot, $this->externalVariables($row, $bot));
            $sent = $this->sendTextToTargets($bot, $text, 'cancel:'.$id);
            RobotOrderBotOrder::query()->create([
                'bot_id' => $bot->id,
                'external_order_id' => $id,
                'order_no' => isset($row['order_no']) ? (string) $row['order_no'] : (isset($row['ordersn']) ? (string) $row['ordersn'] : null),
                'store_serial' => isset($row['store_serial']) ? (int) $row['store_serial'] : (isset($row['serial_sn']) ? (int) $row['serial_sn'] : null),
                'external_status' => self::EXTERNAL_CANCELED_STATUS,
                'pushed_at' => now(),
                // 只有实际成功投递才记录取消通知时间，失败留给下轮重试。
                'canceled_notified_at' => $sent > 0 ? now() : null,
            ]);

            return $sent;
        } catch (Throwable $exception) {
            Log::warning('robot order bot canceled order notify failed', [
                'bot' => $bot->public_id,
                'order_id' => $id,
                'error' => $exception->getMessage(),
            ]);

            return 0;
        }
    }

    /** 本系统订单：渲染后推送到所有目标群。 */
    private function sendOrderToTargets(RobotOrderBot $bot, Order $order): int
    {
        $text = $this->render($bot, $this->orderVariables($order));

        return $this->sendTextToTargets($bot, $text, 'order:'.$order->order_no);
    }

    private function sendTextToTargets(RobotOrderBot $bot, string $text, string $orderRef): int
    {
        $admin = $this->actor($bot);
        $count = 0;
        foreach (($bot->robot_targets ?? []) as $target) {
            foreach (($target['groups'] ?? []) as $group) {
                $groupKey = (string) ($group['group_id'] ?? '');
                if ($groupKey === '') {
                    continue;
                }
                $record = $this->messages->sendGroupText($admin, [
                    'device_id' => (string) ($target['device_id'] ?? ''),
                    'wxid' => (string) ($target['wxid'] ?? ''),
                    'group_id' => $groupKey,
                    'group_name' => $group['group_name'] ?? null,
                    'message' => $text,
                ], 'order-bot:'.$bot->public_id.':'.$orderRef.':'.$groupKey, [
                    'trigger_type' => 'ORDER_BOT',
                    'order_bot_id' => $bot->id,
                ]);
                $status = strtoupper((string) $record->status);
                if (in_array($status, self::FAILED_STATUSES, true)) {
                    // 幂等键命中的旧失败记录不会自动重发，这里显式重试一次。
                    $record = $this->messages->dispatch($record);
                    $status = strtoupper((string) $record->status);
                }
                if (! in_array($status, self::FAILED_STATUSES, true)) {
                    $count++;
                }
            }
        }

        return $count;
    }

    /** 本系统订单模板变量。 */
    public function orderVariables(Order $order): array
    {
        $order->loadMissing(['items', 'user']);
        $cash = (int) $order->paid_wallet_amount + (int) $order->paid_external_amount;
        $address = is_array($order->address_snapshot) ? $order->address_snapshot : [];
        $storeItem = $order->items->first(fn ($item): bool => filled($item->store_name)) ?? $order->items->first();
        $storeName = trim((string) ($storeItem?->store_name ?? ''));
        $storeId = $storeItem?->store_id;
        $fullAddress = trim(implode('', array_filter([
            (string) ($address['province'] ?? ''),
            (string) ($address['city'] ?? ''),
            (string) ($address['district'] ?? ''),
            (string) ($address['detail'] ?? ''),
        ], fn (string $part): bool => $part !== '')));
        $goodsNames = $order->items->pluck('product_name')->filter()->unique()->implode('、');
        $goodsSpecs = $order->items->pluck('sku_name')->filter()->unique()->implode('、');
        $items = $order->items
            ->map(fn ($item): string => trim($item->product_name.' '.($item->sku_name ?? '')).' × '.$item->quantity)
            ->implode('、');

        return [
            'order_no' => (string) $order->order_no,
            'amount' => '￥'.number_format($cash / 100, 2, '.', ''),
            'points' => (string) ((int) $order->paid_points),
            'status' => (string) $order->status,
            'buyer' => (string) ($address['recipient_name'] ?? $order->user?->nickname ?? '未知用户'),
            'mobile' => (string) (($address['phone'] ?? '') !== '' ? $address['phone'] : '—'),
            'address' => $fullAddress !== '' ? $fullAddress : '到店自提',
            'reserve' => $order->fulfill_by?->format('Y-m-d H:i') ?? '尽快送达',
            'store' => $storeName !== '' ? ($storeId !== null ? "{$storeId} / {$storeName}" : $storeName) : '—',
            'store_name' => $storeName !== '' ? $storeName : '—',
            'store_id' => (string) ($storeId ?? ''),
            'store_serial' => (string) $order->order_no,
            'goods_name' => $goodsNames !== '' ? $goodsNames : '—',
            'goods_spec' => $goodsSpecs !== '' ? $goodsSpecs : '无',
            'items' => $items !== '' ? $items : '—',
            'campus' => $this->campusName($order->campus_id) !== '' ? $this->campusName($order->campus_id) : '全部学校',
            'paid_at' => $order->paid_at?->format('Y-m-d H:i') ?? now()->format('Y-m-d H:i'),
            'link' => rtrim((string) config('app.url'), '/').'/admin/orders?order_no='.urlencode((string) $order->order_no),
        ];
    }

    /**
     * 外部库查询结果行转模板变量。约定列别名：
     * id、order_no、serial_sn、amount、status、username、sex、mobile、address、
     * delivery_day、delivery_time、created_at、uniacid、platform、agent、store_id、store_name、data。
     */
    public function externalVariables(array $row, ?RobotOrderBot $bot = null): array
    {
        $rawAmount = $row['amount'] ?? null;
        // 外部库金额单位可配：yuan（元，如 14.50）或 cents（分，如 1450）
        $unit = (string) ($bot?->template_config['amount_unit'] ?? 'yuan');
        $amount = $rawAmount === null
            ? '—'
            : '￥'.number_format($unit === 'cents' ? ((float) $rawAmount) / 100 : (float) $rawAmount, 2, '.', '');

        $receiver = trim((string) ($row['receiver'] ?? $row['username'] ?? $row['buyer'] ?? ''));
        $sex = trim((string) ($row['sex'] ?? ''));
        $buyer = $receiver;
        if ($buyer !== '' && $sex !== '') {
            $buyer = $buyer.'（'.$sex.'）';
        }

        $uniacid = trim((string) ($row['uniacid'] ?? ''));
        $platform = trim((string) ($row['platform'] ?? ''));
        $storeId = trim((string) ($row['store_id'] ?? ''));
        $storeName = trim((string) ($row['store_name'] ?? ''));
        $store = match (true) {
            $storeId !== '' && $storeName !== '' => $storeId.' / '.$storeName,
            $storeName !== '' => $storeName,
            default => $storeId,
        };

        $deliveryAt = $this->externalDeliveryAt($row);
        $prepareAt = $this->externalPrepareAt($row);
        $reserve = $deliveryAt;
        if ($deliveryAt !== '' && $prepareAt !== '') {
            $reserve = $deliveryAt.'（备餐 '.$prepareAt.'）';
        }

        $goods = $this->externalGoods($row);

        return [
            'order_no' => (string) ($row['order_no'] ?? $row['id'] ?? ''),
            'amount' => $amount,
            'points' => (string) ($row['points'] ?? 0),
            'status' => (string) ($row['status'] ?? ''),
            'buyer' => $buyer !== '' ? $buyer : (string) ($row['buyer'] ?? ''),
            'receiver' => $receiver,
            'sex' => $sex,
            'mobile' => trim((string) ($row['mobile'] ?? '')),
            'address' => trim((string) ($row['address'] ?? '')),
            'items' => $goods['items'],
            'goods_name' => $goods['names'],
            'goods_spec' => $goods['specs'],
            'campus' => (string) ($row['campus'] ?? ''),
            'paid_at' => (string) ($row['created_at'] ?? now()->format('Y-m-d H:i')),
            'link' => (string) ($row['link'] ?? ''),
            'uniacid' => $uniacid,
            'platform' => $platform !== '' ? $platform : ($uniacid !== '' ? '平台'.$uniacid : ''),
            'agent' => trim((string) ($row['agent'] ?? '')),
            'store' => $store,
            'store_id' => $storeId,
            'store_name' => $storeName,
            'delivery_at' => $deliveryAt,
            'prepare_at' => $prepareAt,
            'reserve' => $reserve,
            'store_serial' => trim((string) ($row['store_serial'] ?? $row['serial_sn'] ?? '')),
        ];
    }

    /**
     * 外部订单商品：从 data 字段的 PHP 序列化 cart 中解析商品名称与规格。
     * 0 元小料/赠品不计入；若整单都是 0 元则全部保留。
     *
     * @return array{names:string,specs:string,items:string}
     */
    private function externalGoods(array $row): array
    {
        $aliasNames = trim((string) ($row['goods_name'] ?? ''));
        $aliasSpecs = trim((string) ($row['goods_spec'] ?? ''));
        $aliasItems = trim((string) ($row['items'] ?? ''));

        $paid = [];
        $all = [];
        $raw = (string) ($row['data'] ?? '');
        if ($raw !== '' && strpos($raw, 'a:') === 0) {
            $parsed = @unserialize($raw, ['allowed_classes' => false]);
            $cart = is_array($parsed) && isset($parsed['cart']) && is_array($parsed['cart']) ? $parsed['cart'] : [];
            foreach ($cart as $cartItem) {
                if (! is_array($cartItem)) {
                    continue;
                }
                $title = trim((string) ($cartItem['title'] ?? ''));
                if ($title === '') {
                    continue;
                }
                $options = $cartItem['options'] ?? [];
                if (is_string($options)) {
                    $options = @unserialize($options, ['allowed_classes' => false]);
                }
                $optionList = is_array($options) ? array_values(array_filter($options, 'is_array')) : [];

                $specs = [];
                $amount = 0.0;
                $num = 0;
                foreach ($optionList as $option) {
                    $spec = trim((string) ($option['option_title'] ?? ''));
                    if ($spec !== '') {
                        $specs[] = $spec;
                    }
                    $amount += (float) ($option['total_price'] ?? 0);
                    $num += max(1, (int) ($option['num'] ?? 1));
                }
                if ($optionList === []) {
                    $num = max(1, (int) ($cartItem['num'] ?? 1));
                }

                $entry = [
                    'name' => $title,
                    'spec' => implode('、', array_values(array_unique($specs))),
                    'num' => $num,
                ];
                $all[] = $entry;
                if ($amount > 0) {
                    $paid[] = $entry;
                }
            }
        }

        $entries = $paid !== [] ? $paid : $all;
        $names = implode('、', array_column($entries, 'name'));
        $specs = implode('、', array_values(array_unique(array_filter(array_column($entries, 'spec')))));
        $items = implode('、', array_map(
            fn (array $entry): string => $entry['name']
                .($entry['spec'] !== '' ? '（'.$entry['spec'].'）' : '')
                .' × '.$entry['num'],
            $entries,
        ));

        return [
            'names' => $aliasNames !== '' ? $aliasNames : ($names !== '' ? $names : '—'),
            'specs' => $aliasSpecs !== '' ? $aliasSpecs : ($specs !== '' ? $specs : '—'),
            'items' => $aliasItems !== '' ? $aliasItems : ($items !== '' ? $items : '—'),
        ];
    }

    /** 预约送达时间：优先 delivery_day + delivery_time，其次 reserve_time。 */
    private function externalDeliveryAt(array $row): string
    {
        $day = trim((string) ($row['delivery_day'] ?? ''));
        $time = trim((string) ($row['delivery_time'] ?? ''));
        if ($time === '') {
            $time = trim((string) ($row['reserve_time'] ?? ''));
        }
        if ($day === '' && $time === '') {
            return (string) ($row['created_at'] ?? '');
        }
        if ($day !== '' && $time !== '') {
            return preg_match('/^\d{1,2}:\d{2}$/', $time) === 1 ? "{$day} {$time}:00" : "{$day} {$time}";
        }

        return $day !== '' ? $day : $time;
    }

    /** 备餐时间：从 data 的 prepare_time 时间戳取，格式化到分钟。 */
    private function externalPrepareAt(array $row): string
    {
        $raw = (string) ($row['data'] ?? '');
        if ($raw === '' || strpos($raw, 'a:') !== 0) {
            return '';
        }
        $parsed = @unserialize($raw, ['allowed_classes' => false]);
        $timestamp = is_array($parsed) ? (int) ($parsed['prepare_time'] ?? 0) : 0;
        if ($timestamp <= 0) {
            return '';
        }

        return Carbon::createFromTimestamp($timestamp)->setTimezone(config('app.timezone'))->format('H:i');
    }

    /** 渲染模板并追加落款。 */
    public function render(RobotOrderBot $bot, array $variables): string
    {
        $template = (string) ($bot->template_config['template'] ?? self::DEFAULT_TEMPLATE);
        foreach ($variables as $key => $value) {
            $template = str_replace('{'.$key.'}', (string) $value, $template);
        }

        $footer = trim((string) ($bot->template_config['footer'] ?? ''));

        return $footer === '' ? $template : $template."\n".$footer;
    }

    /** 测试消息优先用所选店铺最新一笔真实订单，取不到时回退样例数据。 */
    private function testVariables(RobotOrderBot $bot): array
    {
        if ($bot->source_type === RobotOrderBot::SOURCE_EXTERNAL) {
            try {
                $row = $this->latestScopedExternalRow($bot);
            } catch (Throwable) {
                $row = null;
            }
            if (is_array($row)) {
                return $this->externalVariables($row, $bot);
            }
        }

        return $this->sampleVariables($bot);
    }

    /** 读取机器人所选店铺最新一笔已支付订单。 */
    private function latestScopedExternalRow(RobotOrderBot $bot): ?array
    {
        $scope = $bot->external_scope ?? [];
        $storeIds = $this->scopeStoreIds($scope);
        if ($storeIds === []) {
            return null;
        }

        $pdo = $this->externalPdo($bot);
        $sql = 'SELECT o.id, o.ordersn AS order_no, o.serial_sn, o.final_fee AS amount, o.status, o.username, o.sex, o.mobile, o.address, o.delivery_day, o.delivery_time, o.data, FROM_UNIXTIME(o.paytime) AS created_at, o.uniacid, o.agentid AS agent_id, la.name AS platform, a.title AS agent, o.sid AS store_id, s.title AS store_name'
            .' FROM dx_tiny_wmall_order o'
            .' LEFT JOIN dx_tiny_wmall_store s ON s.id = o.sid'
            .' LEFT JOIN dx_tiny_wmall_agent a ON a.id = o.agentid'
            .' LEFT JOIN dx_lala_account la ON la.uniacid = o.uniacid'
            .' WHERE FIND_IN_SET(o.sid, :store_ids) AND o.is_pay = 1 AND o.paytime > 0 AND o.is_delete = 0'
            .' ORDER BY o.id DESC LIMIT 1';
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':store_ids' => implode(',', $storeIds)]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    /** 预览用样例数据。 */
    public function sampleVariables(RobotOrderBot $bot): array
    {
        if ($bot->source_type === RobotOrderBot::SOURCE_EXTERNAL) {
            return $this->externalVariables([
                'id' => 1,
                'order_no' => '20261202221259242148',
                'serial_sn' => 23,
                'amount' => 11.10,
                'status' => 'paid',
                'username' => '刘47',
                'sex' => '女士',
                'mobile' => '15979100324',
                'address' => '江西师范专科学院3号楼3栋604',
                'delivery_day' => now()->addDay()->format('Y-m-d'),
                'delivery_time' => '11:35',
                'uniacid' => '16',
                'platform' => '梦航校园',
                'agent' => '鹰潭大学城市',
                'store_id' => '1915',
                'store_name' => '汤萌～酥肉小锅（师专）',
                'items' => '三鲜小锅（阳光番茄） × 1',
                'goods_name' => '三鲜小锅',
                'goods_spec' => '阳光番茄',
                'created_at' => now()->format('Y-m-d H:i:s'),
                'link' => 'https://example.com/admin/orders?order_no=20261202221259242148',
            ], $bot);
        }

        return [
            'order_no' => 'SAMPLE202612020001',
            'amount' => '￥99.90',
            'points' => '0',
            'status' => 'paid',
            'buyer' => '张三',
            'mobile' => '13800000000',
            'address' => '示例大学 1 号宿舍楼 101',
            'reserve' => now()->addDay()->format('Y-m-d H:i'),
            'store' => '示例门店',
            'store_name' => '示例门店',
            'store_id' => '1',
            'store_serial' => 'SAMPLE202612020001',
            'goods_name' => '示例商品 A、示例商品 B',
            'goods_spec' => '大份、中份',
            'items' => '示例商品 A × 1、示例商品 B × 2',
            'campus' => '示例大学',
            'paid_at' => now()->format('Y-m-d H:i'),
            'link' => 'https://example.com/admin/orders?order_no=SAMPLE202612020001',
        ];
    }

    /**
     * 新建外部机器人时「从最新订单开始」：把游标定位到外部库当前最大订单 id，
     * 避免首次运行把全部历史订单刷进群。
     */
    public function initializeCursor(RobotOrderBot $bot): void
    {
        $table = (string) $bot->external_table;
        if (! preg_match('/^[A-Za-z0-9_]+$/', $table)) {
            throw new \RuntimeException('订单表名未配置或不合法，无法定位初始游标。');
        }

        $pdo = $this->externalPdo($bot);
        $maxId = (int) $pdo->query('SELECT MAX(id) FROM `'.$table.'`')->fetchColumn();

        $bot->forceFill([
            'last_order_id' => $maxId,
            'last_synced_at' => now(),
            'sync_mode' => RobotOrderBot::SYNC_INCREMENTAL,
            'last_error' => null,
        ])->save();
    }

    /** 管理端「测试数据库连接」：不入库，仅验证网络、账号密码和库是否存在。 */
    public function testConnection(array $connection): array
    {
        try {
            $pdo = $this->connectWith($connection);

            return [
                'ok' => true,
                'server_version' => (string) $pdo->getAttribute(PDO::ATTR_SERVER_VERSION),
            ];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /** 外部库店铺范围选项：平台 → 代理区域 → 门店，供后台级联选择。 */
    public function externalScopeOptions(array $connection, string $level, ?int $uniacid = null, ?int $agentId = null): array
    {
        $pdo = $this->connectWith($connection);

        if ($level === 'platform') {
            $items = [];
            // 平台名称来自 lala 平台表，实时读取
            foreach ($pdo->query('SELECT uniacid, name FROM dx_lala_account WHERE isdeleted = 0 ORDER BY uniacid')->fetchAll() as $row) {
                $value = (int) ($row['uniacid'] ?? 0);
                $name = trim((string) ($row['name'] ?? ''));
                if ($value <= 0) {
                    continue;
                }
                $items[] = ['value' => $value, 'label' => ($name !== '' ? $name : '平台'.$value).'（uniacid='.$value.'）'];
            }

            return $items;
        }

        if ($level === 'agent') {
            if (! $uniacid) {
                return [];
            }
            // 代理区域直接读代理表（含已软删除的历史代理），不再做静态过滤
            $stmt = $pdo->prepare('SELECT id, title FROM dx_tiny_wmall_agent WHERE uniacid = :uniacid ORDER BY is_delete ASC, id ASC');
            $stmt->execute([':uniacid' => $uniacid]);

            return array_map(fn (array $row): array => ['value' => (int) $row['id'], 'label' => (string) $row['title']], $stmt->fetchAll());
        }

        if ($level === 'store') {
            if (! $uniacid || ! $agentId) {
                return [];
            }
            $stmt = $pdo->prepare('SELECT id, title FROM dx_tiny_wmall_store WHERE uniacid = :uniacid AND agentid = :agent_id AND deltime = 0 ORDER BY id');
            $stmt->execute([':uniacid' => $uniacid, ':agent_id' => $agentId]);

            return array_map(fn (array $row): array => ['value' => (int) $row['id'], 'label' => (string) $row['title']], $stmt->fetchAll());
        }

        return [];
    }

    /** 判断外部订单行是否落在机器人配置的店铺范围内。 */
    private function matchesExternalScope(array $row, int $uniacid, int $agentId, array $storeIds): bool
    {
        if ($uniacid === 0 && $agentId === 0 && $storeIds === []) {
            return true;
        }
        // 配置了范围时，缺少对应列（null/不存在）一律拒绝推送，避免越权放行。
        if ($uniacid > 0) {
            $value = $row['uniacid'] ?? null;
            if ($value === null || $value === '' || (int) $value !== $uniacid) {
                $this->logScopeMiss($row, 'uniacid', $uniacid);

                return false;
            }
        }
        if ($agentId > 0 && $storeIds === []) {
            $value = $row['agent_id'] ?? $row['agentid'] ?? null;
            if ($value === null || $value === '' || (int) $value !== $agentId) {
                $this->logScopeMiss($row, 'agent_id', $agentId);

                return false;
            }
        }
        if ($storeIds !== []) {
            // 已明确选择门店时以门店为准；外部订单的 agentid 可能与门店所属代理不一致
            $value = $row['store_id'] ?? $row['sid'] ?? null;
            if ($value === null || $value === '' || ! in_array((int) $value, $storeIds, true)) {
                $this->logScopeMiss($row, 'store_id', implode(',', $storeIds));

                return false;
            }
        }

        return true;
    }

    /** 范围列缺失只记录一次调试日志，避免逐单刷日志。 */
    private function logScopeMiss(array $row, string $column, int|string $expected): void
    {
        if ($this->scopeMissLogged) {
            return;
        }
        $this->scopeMissLogged = true;
        Log::debug('robot order bot scope column missing or mismatched', [
            'order_id' => $row['id'] ?? null,
            'column' => $column,
            'expected' => $expected,
            'actual' => $row[$column] ?? null,
        ]);
    }

    /** @return int[] */
    private function scopeStoreIds(array $scope): array
    {
        $ids = array_map(fn ($value): int => (int) $value, (array) ($scope['store_ids'] ?? []));
        if ($ids === [] && (int) ($scope['store_id'] ?? 0) > 0) {
            $ids = [(int) $scope['store_id']];
        }

        return array_values(array_unique(array_filter($ids, fn (int $value): bool => $value > 0)));
    }

    private function intervalElapsed(RobotOrderBot $bot): bool
    {
        // 调度器每 10 秒触发一次，这里按机器人配置的秒数（最低 10 秒）判断是否执行
        $interval = max(10, (int) ($bot->sync_interval_seconds ?: 60));

        return $bot->last_synced_at === null || $bot->last_synced_at->diffInSeconds(now()) >= $interval;
    }

    /** 记录已推送订单，供后续检测取消。 */
    private function rememberPushedOrder(RobotOrderBot $bot, array $row): void
    {
        $id = (int) ($row['id'] ?? 0);
        if ($id <= 0) {
            return;
        }

        try {
            RobotOrderBotOrder::query()->updateOrCreate(
                ['bot_id' => $bot->id, 'external_order_id' => $id],
                [
                    'order_no' => isset($row['order_no']) ? (string) $row['order_no'] : (isset($row['ordersn']) ? (string) $row['ordersn'] : null),
                    'store_serial' => isset($row['store_serial']) ? (int) $row['store_serial'] : (isset($row['serial_sn']) ? (int) $row['serial_sn'] : null),
                    'external_status' => isset($row['status']) ? (int) $row['status'] : null,
                    'pushed_at' => now(),
                ],
            );
        } catch (Throwable $exception) {
            Log::warning('robot order bot remember order failed', [
                'bot' => $bot->public_id,
                'order_id' => $id,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    /** 检查已推送订单是否被取消（外部表 status=6），返回本次发出的取消通知条数。 */
    private function dispatchCancellations(RobotOrderBot $bot, PDO $pdo): int
    {
        $table = $this->externalTableName($bot);
        if ($table === null) {
            return 0;
        }

        // 按 id 升序分批处理 7 天内全部未标记订单，单轮最多 500 条，避免长事务。
        $tracked = RobotOrderBotOrder::query()
            ->where('bot_id', $bot->id)
            ->whereNull('canceled_notified_at')
            ->where('pushed_at', '>=', now()->subDays(7))
            ->orderBy('id')
            ->limit(500)
            ->get();
        if ($tracked->isEmpty()) {
            return 0;
        }

        try {
            $rows = [];
            foreach (array_chunk($tracked->pluck('external_order_id')->all(), 100) as $chunk) {
                $placeholders = implode(',', array_fill(0, count($chunk), '?'));
                $sql = 'SELECT o.*, o.sid AS store_id, o.ordersn AS order_no, la.name AS platform, a.title AS agent, s.title AS store_name'
                    .' FROM `'.$table.'` o'
                    .' LEFT JOIN dx_tiny_wmall_store s ON s.id = o.sid'
                    .' LEFT JOIN dx_tiny_wmall_agent a ON a.id = o.agentid'
                    .' LEFT JOIN dx_lala_account la ON la.uniacid = o.uniacid'
                    .' WHERE o.id IN ('.$placeholders.')';
                $stmt = $pdo->prepare($sql);
                $stmt->execute($chunk);
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $rows[(int) ($row['id'] ?? 0)] = $row;
                }
            }
        } catch (Throwable $exception) {
            Log::warning('robot order bot cancellation check failed', [
                'bot' => $bot->public_id,
                'error' => $exception->getMessage(),
            ]);

            return 0;
        }

        $sent = 0;
        foreach ($tracked as $record) {
            $row = $rows[$record->external_order_id] ?? null;
            if ($row === null) {
                continue;
            }

            $status = (int) ($row['status'] ?? 0);
            $record->external_status = $status;

            if ($status === self::EXTERNAL_CANCELED_STATUS) {
                $text = $this->renderCancel($bot, $this->externalVariables($row, $bot));
                try {
                    $count = $this->sendTextToTargets($bot, $text, 'cancel:'.$record->external_order_id);
                } catch (Throwable $exception) {
                    $count = 0;
                    Log::warning('robot order bot canceled order notify failed', [
                        'bot' => $bot->public_id,
                        'order_id' => $record->external_order_id,
                        'error' => $exception->getMessage(),
                    ]);
                }
                if ($count > 0) {
                    // 只有实际成功投递才写通知时间，失败保留以便下轮重试。
                    $record->canceled_notified_at = now();
                    $sent += $count;
                }
            }

            $record->save();
        }

        return $sent;
    }

    /** 取消通知模板，附带机器人配置的落款。 */
    private function renderCancel(RobotOrderBot $bot, array $variables): string
    {
        $text = self::CANCEL_TEMPLATE;
        foreach ($variables as $key => $value) {
            $text = str_replace('{'.$key.'}', (string) $value, $text);
        }

        $footer = trim((string) ($bot->template_config['footer'] ?? ''));

        return $footer === '' ? $text : $text."\n".$footer;
    }

    private function externalTableName(RobotOrderBot $bot): ?string
    {
        $table = (string) $bot->external_table;

        return preg_match('/^[A-Za-z0-9_]+$/', $table) === 1 ? $table : null;
    }

    private function externalPdo(RobotOrderBot $bot): PDO
    {
        return $this->connectWith($bot->external_connection ?? []);
    }

    private function connectWith(array $connection): PDO
    {
        $driver = (string) ($connection['driver'] ?? 'mysql');
        $host = (string) ($connection['host'] ?? '127.0.0.1');
        $port = (int) ($connection['port'] ?? ($driver === 'pgsql' ? 5432 : 3306));
        $database = (string) ($connection['database'] ?? '');
        $charset = (string) ($connection['charset'] ?? ($driver === 'pgsql' ? 'utf8' : 'utf8mb4'));

        $dsn = $driver === 'pgsql'
            ? sprintf('pgsql:host=%s;port=%d;dbname=%s', $host, $port, $database)
            : sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $database, $charset);

        return new PDO($dsn, (string) ($connection['username'] ?? ''), (string) ($connection['password'] ?? ''), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT => 5,
        ]);
    }

    /** 机器人消息必须绑定一个管理员作为操作人；优先配置创建人，否则取最早的管理员。 */
    private function actor(RobotOrderBot $bot): AdminUser
    {
        $admin = $bot->created_by_admin_id
            ? AdminUser::query()->find($bot->created_by_admin_id)
            : null;

        return $admin ?? AdminUser::query()->orderBy('id')->firstOrFail();
    }

    private function campusName(?int $campusId): string
    {
        if (! $campusId) {
            return '';
        }

        return (string) (Campus::query()->find($campusId)?->name ?? '');
    }
}
