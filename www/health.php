<?php
declare(strict_types=1);

/*
 * 健康检查端点 —— 公开访问，外部监控（UptimeRobot 等）使用
 *
 * 所有关键项 up → HTTP 200 + {"status":"ok",...}
 * 任一关键项 down → HTTP 503 + {"status":"degraded",...}
 *
 * 关键项：sqlite / mqtt / tunnel
 * 其它：php（能跑到这一步默认 up）
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

require_once __DIR__ . DIRECTORY_SEPARATOR . 'common_db.php';

$checks = [
    'php' => 'up',
    'sqlite' => 'down',
    'mqtt' => 'down',
    'tunnel' => 'down',
];

// 1. SQLite —— 只读打开，跑 SELECT 1，不触碰 schema 不写 WAL
try {
    $dbPath = guestbook_db_path();
    if (is_file($dbPath)) {
        $db = new PDO('sqlite:' . $dbPath, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => 2,
        ]);
        $row = $db->query('SELECT 1')->fetch(PDO::FETCH_NUM);
        if ($row && (int) $row[0] === 1) {
            $checks['sqlite'] = 'up';
        }
        $db = null;
    }
} catch (Throwable $e) {
    // keep down
}

// 2. MQTT broker —— 仅探活 TCP 1883，不发握手
$mqttHandle = @fsockopen('127.0.0.1', 1883, $errno, $errstr, 2);
if ($mqttHandle) {
    fclose($mqttHandle);
    $checks['mqtt'] = 'up';
}

// 3. Cloudflared tunnel —— 查 ready 端点，readyConnections > 0 才算 up
$ctx = stream_context_create([
    'http' => [
        'timeout' => 2,
        'ignore_errors' => true,
        'header' => "Connection: close\r\n",
    ],
]);
$readyBody = @file_get_contents('http://127.0.0.1:20241/ready', false, $ctx);
if (is_string($readyBody) && $readyBody !== '') {
    $ready = json_decode($readyBody, true);
    if (is_array($ready) && (int) ($ready['readyConnections'] ?? 0) > 0) {
        $checks['tunnel'] = 'up';
    }
}

$criticalKeys = ['sqlite', 'mqtt', 'tunnel'];
$ok = true;
foreach ($criticalKeys as $key) {
    if (($checks[$key] ?? 'down') !== 'up') {
        $ok = false;
        break;
    }
}

http_response_code($ok ? 200 : 503);

echo json_encode(
    [
        'status' => $ok ? 'ok' : 'degraded',
        'checks' => $checks,
        'time' => time(),
    ],
    JSON_UNESCAPED_SLASHES
);
