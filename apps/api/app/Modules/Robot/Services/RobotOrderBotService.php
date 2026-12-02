<?php

namespace App\Modules\Robot\Services;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Campus\Models\Campus;
use App\Modules\Order\Models\Order;
use App\Modules\Robot\Models\RobotOrderBot;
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
    public const DEFAULT_TEMPLATE = "【新订单】\n订单号：{order_no}\n金额：{amount}\n商品：{items}\n买家：{buyer}\n学校：{campus}\n时间：{paid_at}\n详情：{link}";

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
        $target = collect($bot->robot_targets ?? [])->firstWhere('target_id', $targetId);
        $group = is_array($target) ? collect($target['groups'] ?? [])->firstWhere('group_id', $groupId) : null;
        if (! is_array($target) || ! is_array($group)) {
            throw new \InvalidArgumentException('机器人或群不属于当前订单机器人配置。');
        }

        $text = $this->render($bot, $this->sampleVariables($bot));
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
        $query = trim((string) $bot->external_query);
        if ($query === '' || ! filled($bot->external_connection['database'] ?? null)) {
            throw new \RuntimeException('外部数据库或查询语句未配置完整。');
        }

        $pdo = $this->externalPdo($bot);
        $isFull = $bot->sync_mode === RobotOrderBot::SYNC_FULL;
        $fromId = $isFull ? 0 : (int) $bot->last_order_id;
        $stmt = $pdo->prepare($query);
        $stmt->execute([':last_id' => $fromId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if ($rows === []) {
            $bot->forceFill([
                'last_synced_at' => now(),
                'last_error' => null,
                'sync_mode' => $isFull ? RobotOrderBot::SYNC_INCREMENTAL : $bot->sync_mode,
            ])->save();

            return 0;
        }

        $sent = 0;
        $lastId = $fromId;
        foreach ($rows as $row) {
            $orderId = (int) ($row['id'] ?? 0);
            if ($orderId <= 0) {
                continue;
            }
            $orderRef = (string) ($row['order_no'] ?? $orderId);
            $text = $this->render($bot, $this->externalVariables($row, $bot));
            $sent += $this->sendTextToTargets($bot, $text, 'external:'.$orderRef);
            $lastId = $orderId;
        }

        $bot->forceFill([
            'last_order_id' => $lastId,
            'last_synced_at' => now(),
            'last_error' => null,
            'dispatched_total' => (int) $bot->dispatched_total + $sent,
            'sync_mode' => $isFull ? RobotOrderBot::SYNC_INCREMENTAL : $bot->sync_mode,
        ])->save();

        return $sent;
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
                $this->messages->sendGroupText($admin, [
                    'device_id' => (string) ($target['device_id'] ?? ''),
                    'wxid' => (string) ($target['wxid'] ?? ''),
                    'group_id' => $groupKey,
                    'group_name' => $group['group_name'] ?? null,
                    'message' => $text,
                ], 'order-bot:'.$bot->public_id.':'.$orderRef.':'.$groupKey, [
                    'trigger_type' => 'ORDER_BOT',
                    'order_bot_id' => $bot->id,
                ]);
                $count++;
            }
        }

        return $count;
    }

    /** 本系统订单模板变量。 */
    public function orderVariables(Order $order): array
    {
        $order->loadMissing(['items', 'user']);
        $cash = (int) $order->paid_wallet_amount + (int) $order->paid_external_amount;
        $items = $order->items
            ->map(fn ($item): string => trim($item->product_name.' '.($item->sku_name ?? '')).' × '.$item->quantity)
            ->implode('、');

        return [
            'order_no' => (string) $order->order_no,
            'amount' => '￥'.number_format($cash / 100, 2, '.', ''),
            'points' => (string) ((int) $order->paid_points),
            'status' => (string) $order->status,
            'buyer' => (string) ($order->user?->nickname ?? '未知用户'),
            'items' => $items !== '' ? $items : '—',
            'campus' => $this->campusName($order->campus_id),
            'paid_at' => $order->paid_at?->format('Y-m-d H:i') ?? now()->format('Y-m-d H:i'),
            'link' => rtrim((string) config('app.url'), '/').'/admin/orders?order_no='.urlencode((string) $order->order_no),
        ];
    }

    /**
     * 外部库查询结果行转模板变量。约定列别名：
     * id、order_no、amount、status、buyer、items、created_at。
     */
    public function externalVariables(array $row, ?RobotOrderBot $bot = null): array
    {
        $rawAmount = $row['amount'] ?? null;
        // 外部库金额单位可配：yuan（元，如 14.50）或 cents（分，如 1450）
        $unit = (string) ($bot?->template_config['amount_unit'] ?? 'yuan');
        $amount = $rawAmount === null
            ? '—'
            : '￥'.number_format($unit === 'cents' ? ((float) $rawAmount) / 100 : (float) $rawAmount, 2, '.', '');

        return [
            'order_no' => (string) ($row['order_no'] ?? $row['id'] ?? ''),
            'amount' => $amount,
            'points' => (string) ($row['points'] ?? 0),
            'status' => (string) ($row['status'] ?? ''),
            'buyer' => (string) ($row['buyer'] ?? ''),
            'items' => $this->externalItems($row),
            'campus' => (string) ($row['campus'] ?? ''),
            'paid_at' => (string) ($row['created_at'] ?? now()->format('Y-m-d H:i')),
            'link' => (string) ($row['link'] ?? ''),
        ];
    }

    /**
     * 外部订单商品摘要：优先用 SQL 返回的 items 别名；
     * 否则尝试从 data 字段的 PHP 序列化内容里取 cart 的商品名。
     */
    private function externalItems(array $row): string
    {
        $items = trim((string) ($row['items'] ?? ''));
        if ($items !== '') {
            return $items;
        }

        $raw = (string) ($row['data'] ?? '');
        if ($raw === '' || strpos($raw, 'a:') !== 0) {
            return '—';
        }

        $parsed = @unserialize($raw, ['allowed_classes' => false]);
        if (! is_array($parsed) || ! isset($parsed['cart']) || ! is_array($parsed['cart'])) {
            return '—';
        }

        $titles = [];
        foreach ($parsed['cart'] as $item) {
            if (! is_array($item) || ! isset($item['title'])) {
                continue;
            }
            $title = trim((string) $item['title']);
            if ($title === '') {
                continue;
            }
            $num = (int) ($item['num'] ?? $item['number'] ?? 1);
            $titles[] = $num > 1 ? $title.' × '.$num : $title;
        }

        return $titles === [] ? '—' : implode('、', array_slice($titles, 0, 10));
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

    /** 预览用样例数据。 */
    public function sampleVariables(RobotOrderBot $bot): array
    {
        if ($bot->source_type === RobotOrderBot::SOURCE_EXTERNAL) {
            return $this->externalVariables([
                'id' => 1,
                'order_no' => 'SAMPLE202612020001',
                'amount' => 99.9,
                'status' => 'paid',
                'buyer' => '张三',
                'items' => '示例商品 A × 1、示例商品 B × 2',
                'created_at' => now()->format('Y-m-d H:i'),
                'link' => 'https://example.com/admin/orders?order_no=SAMPLE202612020001',
            ], $bot);
        }

        return [
            'order_no' => 'SAMPLE202612020001',
            'amount' => '￥99.90',
            'points' => '0',
            'status' => 'paid',
            'buyer' => '张三',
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

    private function intervalElapsed(RobotOrderBot $bot): bool
    {
        // 调度器每分钟触发一次；间隔小于 60 秒没有意义
        $interval = max(60, (int) ($bot->sync_interval_seconds ?: 60));

        return $bot->last_synced_at === null || $bot->last_synced_at->diffInSeconds(now()) >= $interval;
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
