<?php
declare(strict_types=1);

require __DIR__ . '/common.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_response(['status' => 'error', 'message' => '请求方法不支持'], 405);
}

require_admin_json(true);

if (!clear_visit_records()) {
    json_response(['status' => 'error', 'message' => '清空日志失败'], 500);
}

json_response(['status' => 'success', 'message' => '日志已清空']);
