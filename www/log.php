<?php
declare(strict_types=1);

require __DIR__ . '/common.php';

if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true)) {
    json_response(['status' => 'error', 'message' => '请求方法不支持'], 405);
}

$visitRecord = [
    'ip' => get_client_ip(),
    'time' => date('Y-m-d H:i:s'),
    'userAgent' => normalize_text($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown', 255),
    'referer' => normalize_text($_SERVER['HTTP_REFERER'] ?? 'Direct', 255),
];

if (is_monitoring_visit($visitRecord)) {
    json_response(['status' => 'success', 'ignored' => true]);
}

if (!append_visit_record($visitRecord)) {
    json_response(['status' => 'error', 'message' => '记录访问失败'], 500);
}

json_response(['status' => 'success']);
