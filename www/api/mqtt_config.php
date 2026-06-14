<?php
declare(strict_types=1);

$origin = trim((string) ($_SERVER['HTTP_ORIGIN'] ?? ''));
$host = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? '')));
$allowedOrigins = array_filter(array_map('trim', explode(',', getenv('MQTT_ALLOWED_ORIGINS') ?: 'http://127.0.0.1:8080,http://localhost:8080')));
$allowedHosts = array_filter(array_map('trim', explode(',', getenv('MQTT_ALLOWED_HOSTS') ?: '127.0.0.1:8080,localhost:8080')));

if ($origin !== '' && !in_array($origin, $allowedOrigins, true)) {
    http_response_code(403);
    exit;
}

if ($origin === '' && !in_array($host, $allowedHosts, true)) {
    http_response_code(403);
    exit;
}

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

if ($origin !== '') {
    header('Access-Control-Allow-Origin: ' . $origin);
}

echo json_encode([
    'url' => getenv('MQTT_PUBLIC_URL') ?: 'wss://example.com/mqtt',
    'username' => getenv('MQTT_WEB_USER') ?: 'web',
    'password' => getenv('MQTT_WEB_PASS') ?: 'CHANGE_ME',
], JSON_UNESCAPED_SLASHES);
