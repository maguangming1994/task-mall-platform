<?php

declare(strict_types=1);

/**
 * 外部订单库结构探测脚本（只读，不修改任何数据）
 *
 * 用途：外部系统数据库只能内网访问，无法从本地直连。把本文件放到能访问该库的
 * 服务器上执行一次，输出订单相关表及字段，用于生成订单机器人的查询语句。
 *
 * 用法：
 *   export EXTERNAL_DB_PASSWORD='密码'
 *   php inspect-external-db.php --host=10.0.0.5 --port=3306 --database=shop_db --username=readonly
 *
 * 也可直接把参数换成环境变量：
 *   EXTERNAL_DB_HOST / EXTERNAL_DB_PORT / EXTERNAL_DB_DATABASE / EXTERNAL_DB_USERNAME / EXTERNAL_DB_PASSWORD
 *
 * 可选：--table=orders 指定只输出某张表的字段。
 */

$options = [];
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--([a-z_]+)=(.*)$/', $arg, $matches)) {
        $options[$matches[1]] = $matches[2];
    }
}

$host = $options['host'] ?? getenv('EXTERNAL_DB_HOST') ?: '';
$port = (int) ($options['port'] ?? getenv('EXTERNAL_DB_PORT') ?: 3306);
$database = $options['database'] ?? getenv('EXTERNAL_DB_DATABASE') ?: '';
$username = $options['username'] ?? getenv('EXTERNAL_DB_USERNAME') ?: '';
$password = $options['password'] ?? getenv('EXTERNAL_DB_PASSWORD') ?: '';
$onlyTable = $options['table'] ?? null;

if ($host === '' || $database === '' || $username === '') {
    fwrite(STDERR, "缺少连接参数。用法：php inspect-external-db.php --host=... --port=3306 --database=... --username=... \n");
    fwrite(STDERR, "密码通过 EXTERNAL_DB_PASSWORD 环境变量提供，避免进入命令历史。\n");
    exit(2);
}

try {
    $pdo = new PDO(
        sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $port, $database),
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT => 8,
        ]
    );
} catch (Throwable $e) {
    fwrite(STDERR, '连接失败：'.$e->getMessage()."\n");
    exit(1);
}

echo "数据库：{$database} @ {$host}:{$port}\n";
echo str_repeat('=', 60)."\n\n";

$tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
sort($tables);

if ($onlyTable !== null) {
    $tables = array_values(array_filter($tables, fn (string $table): bool => $table === $onlyTable));
}

$keywords = ['order', 'trade', 'pay', 'bill', 'receipt', 'purchase', '订单'];
$related = array_values(array_filter($tables, function (string $table) use ($keywords): bool {
    $lower = strtolower($table);
    foreach ($keywords as $keyword) {
        if (strpos($lower, $keyword) !== false) {
            return true;
        }
    }

    return false;
}));

echo "全部表（".count($tables)." 张）：\n";
foreach ($tables as $table) {
    echo '  - '.$table."\n";
}

echo "\n订单相关表（".count($related)." 张）：\n";
foreach ($related as $table) {
    echo str_repeat('-', 60)."\n";
    echo "表：{$table}\n";
    try {
        $columns = $pdo->query('SHOW COLUMNS FROM `'.$table.'`')->fetchAll();
        foreach ($columns as $column) {
            $extra = [];
            if (($column['Key'] ?? '') !== '') {
                $extra[] = $column['Key'];
            }
            if (($column['Extra'] ?? '') !== '') {
                $extra[] = $column['Extra'];
            }
            $extraText = $extra === [] ? '' : ' ['.implode(', ', $extra).']';
            echo sprintf("  %-28s %-24s %s%s\n", $column['Field'], $column['Type'], $column['Null'] === 'YES' ? 'NULL' : 'NOT NULL', $extraText);
        }
    } catch (Throwable $e) {
        echo '  读取失败：'.$e->getMessage()."\n";
    }
}

echo "\n提示：如需确认某张表的具体字段，可加 --table=表名 再跑一次。\n";