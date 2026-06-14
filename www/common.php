<?php
declare(strict_types=1);

const APP_DATA_DIR = __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'data';
const MESSAGES_FILE = APP_DATA_DIR . DIRECTORY_SEPARATOR . 'messages.json';
const VISITS_FILE = APP_DATA_DIR . DIRECTORY_SEPARATOR . 'visits.log';
const DEFAULT_ADMIN_PASSWORD_SALT = '';
const DEFAULT_ADMIN_PASSWORD_HASH = '';
const DEFAULT_ADMIN_PASSWORD_ITERATIONS = 120000;
const ADMIN_CSRF_SESSION_KEY = 'admin_csrf_token';
const ADMIN_LOGIN_SESSION_KEY = 'admin_logged_in';

function start_session_if_needed(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
}

function json_response(array $payload, int $statusCode = 200): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function ensure_app_data_dir(): void
{
    if (!is_dir(APP_DATA_DIR)) {
        mkdir(APP_DATA_DIR, 0775, true);
    }
}

function normalize_text(?string $value, int $maxLength = 500): string
{
    $value = $value ?? '';
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', ' ', $value) ?? '';
    $value = preg_replace('/\s+/u', ' ', trim($value)) ?? '';

    if ($maxLength > 0 && mb_strlen($value, 'UTF-8') > $maxLength) {
        $value = mb_substr($value, 0, $maxLength, 'UTF-8');
    }

    return $value;
}

function get_client_ip(): string
{
    $cfIp = trim((string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''));
    if ($cfIp !== '') {
        return normalize_text($cfIp, 64);
    }

    $forwarded = trim((string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''));
    if ($forwarded !== '') {
        $parts = explode(',', $forwarded);
        return normalize_text(trim($parts[0]), 64);
    }

    return normalize_text($_SERVER['REMOTE_ADDR'] ?? 'unknown', 64);
}

function translate_user_agent(?string $userAgent): string
{
    $userAgent = normalize_text($userAgent, 500);
    if ($userAgent === '' || strcasecmp($userAgent, 'unknown') === 0) {
        return '未知浏览器信息';
    }

    $parts = [];
    $system = '系统：未知系统';
    $systemDetails = [];

    if (preg_match('/Windows NT 10\.0/i', $userAgent)) {
        $system = '系统：Windows 10/11';
    } elseif (preg_match('/Windows NT 6\.3/i', $userAgent)) {
        $system = '系统：Windows 8.1';
    } elseif (preg_match('/Windows NT 6\.2/i', $userAgent)) {
        $system = '系统：Windows 8';
    } elseif (preg_match('/Windows NT 6\.1/i', $userAgent)) {
        $system = '系统：Windows 7';
    } elseif (preg_match('/Android\s+([0-9._]+)/i', $userAgent, $matches)) {
        $system = '系统：Android ' . str_replace('_', '.', $matches[1]);
    } elseif (preg_match('/(?:iPhone|CPU) OS\s+([0-9_]+)/i', $userAgent, $matches)) {
        $system = '系统：iOS ' . str_replace('_', '.', $matches[1]);
    } elseif (preg_match('/Mac OS X\s+([0-9_]+)/i', $userAgent, $matches)) {
        $system = '系统：macOS ' . str_replace('_', '.', $matches[1]);
    } elseif (stripos($userAgent, 'Linux') !== false) {
        $system = '系统：Linux';
    }

    if (stripos($userAgent, 'Win64') !== false || stripos($userAgent, 'WOW64') !== false) {
        $systemDetails[] = '64 位';
    }
    if (stripos($userAgent, 'x64') !== false) {
        $systemDetails[] = 'x64 架构';
    }
    if (stripos($userAgent, 'ARM64') !== false || stripos($userAgent, 'AArch64') !== false) {
        $systemDetails[] = 'ARM64 架构';
    }

    if ($systemDetails !== []) {
        $system .= '（' . implode('，', array_values(array_unique($systemDetails))) . '）';
    }
    $parts[] = $system;

    if (stripos($userAgent, 'Mobile') !== false) {
        $parts[] = '设备：移动设备';
    } elseif (stripos($userAgent, 'Tablet') !== false || stripos($userAgent, 'iPad') !== false) {
        $parts[] = '设备：平板设备';
    } else {
        $parts[] = '设备：电脑或桌面浏览器';
    }

    $browser = '浏览器：未知浏览器';
    if (preg_match('/EdgA?\/([0-9.]+)/i', $userAgent, $matches) || preg_match('/EdgiOS\/([0-9.]+)/i', $userAgent, $matches)) {
        $browser = '浏览器：Microsoft Edge ' . $matches[1];
    } elseif (preg_match('/OPR\/([0-9.]+)/i', $userAgent, $matches) || preg_match('/Opera\/([0-9.]+)/i', $userAgent, $matches)) {
        $browser = '浏览器：Opera ' . $matches[1];
    } elseif (preg_match('/SamsungBrowser\/([0-9.]+)/i', $userAgent, $matches)) {
        $browser = '浏览器：三星浏览器 ' . $matches[1];
    } elseif (preg_match('/CriOS\/([0-9.]+)/i', $userAgent, $matches) || preg_match('/Chrome\/([0-9.]+)/i', $userAgent, $matches)) {
        $browser = '浏览器：Google Chrome ' . $matches[1];
    } elseif (preg_match('/FxiOS\/([0-9.]+)/i', $userAgent, $matches) || preg_match('/Firefox\/([0-9.]+)/i', $userAgent, $matches)) {
        $browser = '浏览器：Mozilla Firefox ' . $matches[1];
    } elseif (preg_match('/Version\/([0-9.]+).*Safari\//i', $userAgent, $matches)) {
        $browser = '浏览器：Safari ' . $matches[1];
    } elseif (preg_match('/MSIE\s+([0-9.]+)/i', $userAgent, $matches) || preg_match('/Trident\/.*rv:([0-9.]+)/i', $userAgent, $matches)) {
        $browser = '浏览器：Internet Explorer ' . $matches[1];
    }
    $parts[] = $browser;

    $compat = [];
    if (preg_match('/Mozilla\/([0-9.]+)/i', $userAgent, $matches)) {
        $compat[] = 'Mozilla 兼容标识 ' . $matches[1];
    }
    if (preg_match('/AppleWebKit\/([0-9.]+)/i', $userAgent, $matches)) {
        $compat[] = 'WebKit/Blink 兼容标识 ' . $matches[1];
    }
    if (stripos($userAgent, 'KHTML, like Gecko') !== false) {
        $compat[] = 'KHTML 类 Gecko 兼容标识';
    }
    if (preg_match('/Chrome\/([0-9.]+)/i', $userAgent, $matches)) {
        $compat[] = 'Chromium/Chrome 内核 ' . $matches[1];
    }
    if (preg_match('/Safari\/([0-9.]+)/i', $userAgent, $matches)) {
        $compat[] = 'Safari 兼容标识 ' . $matches[1];
    }
    if (preg_match('/Gecko\/([0-9.]+)/i', $userAgent, $matches) && stripos($userAgent, 'like Gecko') === false) {
        $compat[] = 'Gecko 渲染引擎 ' . $matches[1];
    }

    if ($compat !== []) {
        $parts[] = '内核/兼容：' . implode('、', array_values(array_unique($compat)));
    }

    return implode('；', $parts);
}

function is_monitoring_visit(array $visit): bool
{
    $userAgent = strtolower(normalize_text((string) ($visit['userAgent'] ?? ''), 500));
    if ($userAgent === '') {
        return false;
    }

    $monitoringAgents = [
        'uptimerobot',
        'jiankongbao',
        'jian kong bao',
        'cloudwise',
        'statuscake',
        'pingdom',
        'site24x7',
        'better uptime',
        'betterstack',
        'healthchecks',
        'hetrixtools',
        'freshping',
        'cron-job.org',
        'checkly',
    ];

    foreach ($monitoringAgents as $needle) {
        if (strpos($userAgent, $needle) !== false) {
            return true;
        }
    }

    $scriptAgents = [
        'curl/',
        'wget/',
        'python-requests',
        'go-http-client',
        'apache-httpclient',
        'libwww-perl',
        'headlesschrome',
    ];

    foreach ($scriptAgents as $needle) {
        if (strpos($userAgent, $needle) !== false) {
            return true;
        }
    }

    return false;
}

function is_admin_logged_in(): bool
{
    start_session_if_needed();
    return !empty($_SESSION[ADMIN_LOGIN_SESSION_KEY]);
}

function require_admin_json(bool $requireCsrf = false): void
{
    if (!is_admin_logged_in()) {
        json_response(['error' => '未授权访问'], 401);
    }

    if ($requireCsrf) {
        $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!verify_csrf_token($token)) {
            json_response(['error' => '请求已被拒绝'], 403);
        }
    }
}

function verify_admin_password(string $password): bool
{
    $password = trim($password);

    $envHash = getenv('ADMIN_PASSWORD_HASH');
    if (is_string($envHash) && $envHash !== '') {
        return password_verify($password, $envHash);
    }

    $envPassword = getenv('ADMIN_PASSWORD');
    if (is_string($envPassword) && $envPassword !== '') {
        return hash_equals($envPassword, $password);
    }

    if (DEFAULT_ADMIN_PASSWORD_SALT === '' || DEFAULT_ADMIN_PASSWORD_HASH === '') {
        return false;
    }

    $salt = base64_decode(DEFAULT_ADMIN_PASSWORD_SALT, true);
    if ($salt === false) {
        return false;
    }

    $hash = hash_pbkdf2('sha256', $password, $salt, DEFAULT_ADMIN_PASSWORD_ITERATIONS, 32, true);
    return hash_equals(DEFAULT_ADMIN_PASSWORD_HASH, base64_encode($hash));
}

function ensure_csrf_token(): string
{
    start_session_if_needed();

    if (empty($_SESSION[ADMIN_CSRF_SESSION_KEY])) {
        $_SESSION[ADMIN_CSRF_SESSION_KEY] = bin2hex(random_bytes(16));
    }

    return $_SESSION[ADMIN_CSRF_SESSION_KEY];
}

function verify_csrf_token(?string $token): bool
{
    start_session_if_needed();
    $sessionToken = $_SESSION[ADMIN_CSRF_SESSION_KEY] ?? '';

    if (!is_string($sessionToken) || $sessionToken === '') {
        return false;
    }

    return is_string($token) && $token !== '' && hash_equals($sessionToken, $token);
}

function read_json_array_file(string $path): array
{
    if (!file_exists($path)) {
        return [];
    }

    $handle = fopen($path, 'rb');
    if ($handle === false) {
        return [];
    }

    $content = '';

    try {
        if (!flock($handle, LOCK_SH)) {
            return [];
        }

        $content = stream_get_contents($handle) ?: '';
        flock($handle, LOCK_UN);
    } finally {
        fclose($handle);
    }

    if (trim($content) === '') {
        return [];
    }

    $data = json_decode($content, true);
    return is_array($data) ? $data : [];
}

function append_message_record(array $message): bool
{
    ensure_app_data_dir();

    $handle = fopen(MESSAGES_FILE, 'c+');
    if ($handle === false) {
        return false;
    }

    try {
        if (!flock($handle, LOCK_EX)) {
            return false;
        }

        $content = stream_get_contents($handle) ?: '';
        $messages = [];

        if (trim($content) !== '') {
            $decoded = json_decode($content, true);
            if (is_array($decoded)) {
                $messages = $decoded;
            }
        }

        array_unshift($messages, $message);

        $json = json_encode($messages, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            return false;
        }

        rewind($handle);
        if (!ftruncate($handle, 0)) {
            return false;
        }

        $written = fwrite($handle, $json);
        fflush($handle);
        flock($handle, LOCK_UN);

        return $written !== false;
    } finally {
        fclose($handle);
    }
}

function delete_message_record(string $messageId): ?bool
{
    ensure_app_data_dir();

    $handle = fopen(MESSAGES_FILE, 'c+');
    if ($handle === false) {
        return null;
    }

    try {
        if (!flock($handle, LOCK_EX)) {
            return null;
        }

        $content = stream_get_contents($handle) ?: '';
        $messages = [];

        if (trim($content) !== '') {
            $decoded = json_decode($content, true);
            if (is_array($decoded)) {
                $messages = $decoded;
            }
        }

        $found = false;
        $filtered = [];

        foreach ($messages as $message) {
            if (($message['id'] ?? '') === $messageId) {
                $found = true;
                continue;
            }

            $filtered[] = $message;
        }

        if (!$found) {
            flock($handle, LOCK_UN);
            return false;
        }

        $json = json_encode($filtered, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            return null;
        }

        rewind($handle);
        if (!ftruncate($handle, 0)) {
            return null;
        }

        $written = fwrite($handle, $json);
        fflush($handle);
        flock($handle, LOCK_UN);

        return $written !== false;
    } finally {
        fclose($handle);
    }
}

function append_visit_record(array $visit): bool
{
    ensure_app_data_dir();

    $line = json_encode($visit, JSON_UNESCAPED_UNICODE);
    if ($line === false) {
        return false;
    }

    return file_put_contents(VISITS_FILE, $line . PHP_EOL, FILE_APPEND | LOCK_EX) !== false;
}

function read_visit_records(): array
{
    if (!file_exists(VISITS_FILE)) {
        return [];
    }

    $handle = fopen(VISITS_FILE, 'rb');
    if ($handle === false) {
        return [];
    }

    $visits = [];

    try {
        if (!flock($handle, LOCK_SH)) {
            return [];
        }

        while (($line = fgets($handle)) !== false) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }

            $visit = json_decode($line, true);
            if (is_array($visit)) {
                $visits[] = $visit;
            }
        }

        flock($handle, LOCK_UN);
    } finally {
        fclose($handle);
    }

    return $visits;
}

function clear_visit_records(): bool
{
    if (!file_exists(VISITS_FILE)) {
        return true;
    }

    return unlink(VISITS_FILE);
}
