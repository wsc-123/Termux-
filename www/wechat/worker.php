<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . DIRECTORY_SEPARATOR . 'wecom_lib.php';

$jobPath = (string) ($argv[1] ?? '');
if ($jobPath === '' || !is_file($jobPath)) {
    wecom_log('worker missing job path');
    exit(1);
}

try {
    wecom_process_job($jobPath);
    @unlink($jobPath);
} catch (Throwable $e) {
    wecom_log('worker error: ' . $e->getMessage());
    exit(1);
}
