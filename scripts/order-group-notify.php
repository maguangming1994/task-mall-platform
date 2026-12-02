<?php

declare(strict_types=1);

/**
 * 订单 → 企业微信群机器人 推送脚本
 *
 * 用途：外部系统不允许改代码时，通过轮询其数据库发现新订单并推送到企业微信群。
 *
 * 使用方式：
 *   php order-group-notify.php --init      首次运行，记录当前最大订单 id 作为基线，不推送历史订单
 *   php order-group-notify.php --dry-run   只打印将要推送的内容，不真正发送、不推进游标
 *   php order-group-notify.php             正常轮询一次：推送新订单并推进游标
 *   php order-group-notify.php --limit=10  本次最多推送 10 条（默认取配置 max_per_run）
 *
 * 部署：用计划任务每分钟执行一次
 *   Linux crontab:  * * * * * php /path/to/order-group-notify.php >> /path/to/order-group-notify.cron.log 2>&1
 *   Windows 任务计划程序: 程序 php.exe，参数 order-group-notify.php，触发器每 1 分钟
 *
 * 依赖：PHP 7.4+（PDO + pdo_mysql；curl 或 allow_url_fopen 二者其一）
 */

const EXIT_OK = 0;
const EXIT_ERROR = 1;
const EXIT_USAGE = 2;

/**
 * 读取配置：优先 --config=path，否则同目录 order-group-notify.json
 */
function load_config(array $argv): array
{
    $dir = __DIR__;
    $path = $dir . '/order-group-notify.json';

    foreach ($argv as $arg) {
        if (strpos($arg, '--config=') === 0) {
            $path = substr($arg, 9);
        }
    }

    if (! is_file($path)) {
        fwrite(STDERR, "找不到配置文件：{$path}\n");
        fwrite(STDERR, "请先复制 order-group-notify.example.json 为 order-group-notify.json 并填写数据库与机器人信息。\n");
        exit(EXIT_USAGE);
    }

    $config = json_decode((string) file_get_contents($path), true);
    if (! is_array($config)) {
        fwrite(STDERR, "配置文件不是合法 JSON：{$path}\n");
        exit(EXIT_USAGE);
    }

    $config['_path'] = $path;
    $config['_dir'] = dirname($path);

    return $config;
}

function usage(): void
{
    fwrite(STDOUT, <<<TXT
订单 → 企业微信群机器人 推送脚本

用法：
  php order-group-notify.php [--init] [--dry-run] [--limit=N] [--config=配置文件路径]

参数：
  --init          记录当前最大订单 id 作为基线，不推送任何订单（首次部署必跑一次）
  --dry-run       打印推送内容但不真正发送，也不推进游标
  --limit=N       本次最多推送 N 条，覆盖配置中的 max_per_run
  --config=PATH   指定配置文件，默认同目录 order-group-notify.json
  -h, --help      显示本帮助

TXT
    );
}

function log_line(string $file, string $level, string $message): void
{
    $line = sprintf("[%s] [%s] %s\n", date('Y-m-d H:i:s'), $level, $message);
    @file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
}

function read_state(string $file): array
{
    if (! is_file($file)) {
        return ['last_order_id' => 0];
    }
    $state = json_decode((string) file_get_contents($file), true);
    if (! is_array($state) || ! isset($state['last_order_id'])) {
        return ['last_order_id' => 0];
    }
    return $state;
}

function write_state(string $file, array $state): void
{
    @file_put_contents($file, json_encode($state, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
}

function connect(array $db): PDO
{
    if (! empty($db['dsn'])) {
        $dsn = (string) $db['dsn'];
    } else {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $db['host'] ?? '127.0.0.1',
            (int) ($db['port'] ?? 3306),
            $db['database'] ?? '',
            $db['charset'] ?? 'utf8mb4'
        );
    }

    return new PDO($dsn, (string) ($db['username'] ?? ''), (string) ($db['password'] ?? ''), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}

/** 手机号中间四位打码 */
function mask_phone(?string $phone): string
{
    $phone = trim((string) $phone);
    if ($phone === '') {
        return '';
    }
    if (preg_match('/^(\d{3})\d{4}(\d{4})$/', $phone, $m)) {
        return $m[1] . '****' . $m[2];
    }
    return $phone;
}

/** 金额格式化：分 → 元（配置 amount_in_cents=true 时） */
function format_amount($value, bool $inCents): string
{
    if ($value === null || $value === '') {
        return '—';
    }
    $amount = $inCents ? ((float) $value) / 100 : (float) $value;
    return number_format($amount, 2, '.', '');
}

/** 单条订单的 markdown 内容 */
function build_markdown(array $row, array $config): string
{
    $amount = format_amount($row['amount'] ?? $row['total_amount'] ?? null, (bool) ($config['amount_in_cents'] ?? false));
    $phone = mask_phone($row['phone'] ?? $row['buyer_phone'] ?? null);
    $buyer = trim((string) ($row['buyer'] ?? $row['buyer_name'] ?? ''));

    $buyerLine = $buyer !== '' ? $buyer : '未知买家';
    if ($phone !== '') {
        $buyerLine .= '（' . $phone . '）';
    }

    $items = trim((string) ($row['items'] ?? $row['product_title'] ?? ''));
    if ($items !== '' && mb_strlen($items) > 120) {
        $items = mb_substr($items, 0, 120) . '…';
    }

    $orderNo = (string) ($row['order_no'] ?? $row['id'] ?? '');

    $lines = [];
    $lines[] = '## ' . ($config['msg_title'] ?? '🛒 新订单提醒');
    $lines[] = '';
    $lines[] = '> 订单号：' . $orderNo;
    $lines[] = '> 下单时间：' . (string) ($row['created_at'] ?? $row['created_time'] ?? '');
    if ($items !== '') {
        $lines[] = '> 商品：' . $items;
    }
    $lines[] = '> 实付金额：<font color="warning">￥' . $amount . '</font>';
    $lines[] = '> 买家：' . $buyerLine;
    if (! empty($row['status'])) {
        $lines[] = '> 状态：' . (string) $row['status'];
    }

    $adminUrl = (string) ($config['admin_order_url'] ?? '');
    if ($adminUrl !== '') {
        $url = str_replace(
            ['{order_no}', '{id}'],
            [$orderNo, (string) ($row['id'] ?? '')],
            $adminUrl
        );
        $lines[] = '';
        $lines[] = '[查看订单详情](' . $url . ')';
    }

    return implode("\n", $lines);
}

/** 发送到企业微信群机器人；返回 true 表示成功 */
function send_to_wecom(string $keyOrUrl, string $markdown, int $timeout, bool $verifySsl = true): bool
{
    $url = strpos($keyOrUrl, 'http') === 0
        ? $keyOrUrl
        : 'https://qyapi.weixin.qq.com/cgi-bin/webhook/send?key=' . rawurlencode($keyOrUrl);

    $payload = json_encode([
        'msgtype' => 'markdown',
        'markdown' => ['content' => $markdown],
    ], JSON_UNESCAPED_UNICODE);

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_SSL_VERIFYPEER => $verifySsl,
            CURLOPT_SSL_VERIFYHOST => $verifySsl ? 2 : 0,
        ]);
        $body = curl_exec($ch);
        $error = curl_error($ch);
        if (PHP_VERSION_ID < 80000) {
            curl_close($ch);
        }

        if ($body === false) {
            fwrite(STDERR, "发送失败（curl）：{$error}\n");
            return false;
        }
    } else {
        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/json\r\n",
                'content' => $payload,
                'timeout' => $timeout,
                'ignore_errors' => true,
            ],
            'ssl' => [
                'verify_peer' => $verifySsl,
                'verify_peer_name' => $verifySsl,
            ],
        ]);
        $body = @file_get_contents($url, false, $context);
        if ($body === false) {
            fwrite(STDERR, "发送失败（stream）：无法请求机器人接口\n");
            return false;
        }
    }

    $result = json_decode((string) $body, true);
    if (! is_array($result)) {
        fwrite(STDERR, "机器人返回非 JSON：{$body}\n");
        return false;
    }
    if ((int) ($result['errcode'] ?? -1) !== 0) {
        fwrite(STDERR, sprintf(
            "机器人返回错误 errcode=%s errmsg=%s\n",
            (string) ($result['errcode'] ?? '?'),
            (string) ($result['errmsg'] ?? '?')
        ));
        return false;
    }

    return true;
}

function main(array $argv): int
{
    $mode = 'run';
    $dryRun = false;
    $limitOverride = null;

    foreach (array_slice($argv, 1) as $arg) {
        if ($arg === '--init') {
            $mode = 'init';
        } elseif ($arg === '--dry-run') {
            $dryRun = true;
        } elseif ($arg === '--help' || $arg === '-h') {
            usage();
            return EXIT_OK;
        } elseif (strpos($arg, '--limit=') === 0) {
            $limitOverride = max(1, (int) substr($arg, 8));
        } elseif (strpos($arg, '--config=') === 0) {
            // 已由 load_config 处理
        } else {
            fwrite(STDERR, "未知参数：{$arg}\n");
            usage();
            return EXIT_USAGE;
        }
    }

    $config = load_config($argv);
    $dir = $config['_dir'];
    $statePath = $config['state_file'] ?? ($dir . '/order-group-notify.state.json');
    $logPath = $config['log_file'] ?? ($dir . '/order-group-notify.log');
    $timeout = (int) ($config['timeout_seconds'] ?? 8);

    try {
        $pdo = connect($config['db'] ?? []);
    } catch (Throwable $e) {
        log_line($logPath, 'ERROR', '数据库连接失败：' . $e->getMessage());
        fwrite(STDERR, '数据库连接失败：' . $e->getMessage() . "\n");
        return EXIT_ERROR;
    }

    // --init：只记录基线，避免首次运行把历史订单全部推送到群里
    if ($mode === 'init') {
        $table = (string) ($config['table'] ?? '');
        if ($table === '') {
            fwrite(STDERR, "--init 需要在配置里提供 table（订单表名，取最大 id 用）\n");
            return EXIT_USAGE;
        }
        $maxId = (int) $pdo->query("SELECT MAX(id) AS max_id FROM {$table}")->fetchColumn();
        write_state($statePath, ['last_order_id' => $maxId, 'initialized_at' => date('c')]);
        log_line($logPath, 'INFO', "初始化完成，基线 last_order_id={$maxId}");
        fwrite(STDOUT, "初始化完成，基线 last_order_id={$maxId}（不会推送历史订单）\n");
        return EXIT_OK;
    }

    $state = read_state($statePath);
    $lastId = (int) ($state['last_order_id'] ?? 0);
    $limit = $limitOverride ?? (int) ($config['max_per_run'] ?? 5);
    $limit = max(1, $limit);

    $query = (string) ($config['query'] ?? '');
    if ($query === '') {
        fwrite(STDERR, "配置缺少 query（用于检索新订单的 SQL，必须包含 :last_id 占位符）\n");
        return EXIT_USAGE;
    }

    try {
        $stmt = $pdo->prepare($query);
        $stmt->execute([':last_id' => $lastId]);
        $rows = $stmt->fetchAll();
    } catch (Throwable $e) {
        log_line($logPath, 'ERROR', '查询订单失败：' . $e->getMessage());
        fwrite(STDERR, '查询订单失败：' . $e->getMessage() . "\n");
        return EXIT_ERROR;
    }

    if ($rows === []) {
        log_line($logPath, 'INFO', "无新订单（last_order_id={$lastId}）");
        return EXIT_OK;
    }

    $total = count($rows);
    $batch = array_slice($rows, 0, $limit);
    $sent = 0;
    $newLastId = $lastId;

    foreach ($batch as $row) {
        $orderId = (int) ($row['id'] ?? 0);
        if ($orderId <= 0) {
            log_line($logPath, 'WARN', '订单行缺少 id 字段，已跳过：' . json_encode($row, JSON_UNESCAPED_UNICODE));
            continue;
        }

        $markdown = build_markdown($row, $config);

        if ($dryRun) {
            fwrite(STDOUT, "--- 订单 {$orderId}（dry-run，不发送）---\n{$markdown}\n\n");
            $newLastId = $orderId;
            $sent++;
            continue;
        }

        if (! send_to_wecom(
            (string) ($config['wecom_webhook_key'] ?? ''),
            $markdown,
            $timeout,
            (bool) ($config['verify_ssl'] ?? true)
        )) {
            log_line($logPath, 'ERROR', "订单 {$orderId} 推送失败，游标停留在 {$newLastId}，下次重试");
            write_state($statePath, ['last_order_id' => $newLastId, 'updated_at' => date('c')]);
            return EXIT_ERROR;
        }

        $sent++;
        $newLastId = $orderId;
        log_line($logPath, 'INFO', "订单 {$orderId} 推送成功");
    }

    if (! $dryRun) {
        write_state($statePath, ['last_order_id' => $newLastId, 'updated_at' => date('c')]);
    }

    $remaining = $total - count($batch);
    $summary = ($dryRun ? '[dry-run] ' : '') . "本次推送 {$sent} 条，游标 {$lastId} → {$newLastId}";
    if ($remaining > 0) {
        $summary .= "，还有 {$remaining} 条待下一轮推送";
    }
    log_line($logPath, 'INFO', $summary);
    fwrite(STDOUT, $summary . "\n");

    return EXIT_OK;
}

exit(main($argv));