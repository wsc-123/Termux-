<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . DIRECTORY_SEPARATOR . 'wecom_lib.php';

function wecom_test_pad(string $text): string
{
    $blockSize = 32;
    $pad = $blockSize - (strlen($text) % $blockSize);
    if ($pad === 0) {
        $pad = $blockSize;
    }

    return $text . str_repeat(chr($pad), $pad);
}

function wecom_test_encrypt_echo(string $echo, string $encodingAesKey, string $receiveId): string
{
    return wecom_encrypt($echo, $encodingAesKey, $receiveId);
}

$config = wecom_load_config();
$token = wecom_required_string($config, 'token');
$corpId = wecom_required_string($config, 'corp_id');
$encodingAesKey = wecom_required_string($config, 'encoding_aes_key');

$echo = 'wecom-selftest-' . time();
$encrypted = wecom_test_encrypt_echo($echo, $encodingAesKey, $corpId);
$timestamp = (string) time();
$nonce = bin2hex(random_bytes(8));
$parts = [$token, $timestamp, $nonce, $encrypted];
sort($parts, SORT_STRING);
$signature = sha1(implode('', $parts));
$url = 'http://127.0.0.1:8080/wechat/callback.php?msg_signature=' . rawurlencode($signature)
    . '&timestamp=' . rawurlencode($timestamp)
    . '&nonce=' . rawurlencode($nonce)
    . '&echostr=' . rawurlencode($encrypted);

$context = stream_context_create([
    'http' => [
        'timeout' => 8,
        'ignore_errors' => true,
        'header' => "Connection: close\r\n",
    ],
]);
$body = file_get_contents($url, false, $context);
if ($body !== $echo) {
    echo "SELFTEST_FAIL\n";
    echo "expected=$echo\n";
    echo "actual=" . (is_string($body) ? $body : '<false>') . "\n";
    exit(1);
}

echo "SELFTEST_OK\n";
