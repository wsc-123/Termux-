<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'wecom_lib.php';

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

try {
    $config = wecom_load_config();
    $token = wecom_required_string($config, 'token');
    $corpId = wecom_required_string($config, 'corp_id');
    $encodingAesKey = wecom_required_string($config, 'encoding_aes_key');

    $signature = trim((string) ($_GET['msg_signature'] ?? ''));
    $timestamp = trim((string) ($_GET['timestamp'] ?? ''));
    $nonce = trim((string) ($_GET['nonce'] ?? ''));

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $echoStr = trim((string) ($_GET['echostr'] ?? ''));
        if ($signature === '' || $timestamp === '' || $nonce === '' || $echoStr === '') {
            wecom_log('verify missing params sig=' . ($signature !== '' ? '1' : '0') . ' ts=' . ($timestamp !== '' ? '1' : '0') . ' nonce=' . ($nonce !== '' ? '1' : '0') . ' echo=' . ($echoStr !== '' ? '1' : '0'));
            http_response_code(400);
            echo 'missing params';
            exit;
        }
        if (!wecom_verify_signature($token, $timestamp, $nonce, $echoStr, $signature)) {
            wecom_log('verify bad signature ts=' . $timestamp . ' nonce_len=' . strlen($nonce) . ' echo_len=' . strlen($echoStr));
            http_response_code(403);
            echo 'bad signature';
            exit;
        }

        $plainEcho = wecom_decrypt($echoStr, $encodingAesKey, $corpId);
        wecom_log('verify ok echo_len=' . strlen($plainEcho));
        echo $plainEcho;
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo 'method not allowed';
        exit;
    }

    $rawBody = (string) file_get_contents('php://input');
    $outer = wecom_xml_to_array($rawBody);
    $encrypted = trim((string) ($outer['Encrypt'] ?? ''));
    if ($encrypted === '') {
        wecom_log('post missing Encrypt body_len=' . strlen($rawBody));
        http_response_code(400);
        echo 'missing Encrypt';
        exit;
    }
    if (!wecom_verify_signature($token, $timestamp, $nonce, $encrypted, $signature)) {
        wecom_log('post bad signature ts=' . $timestamp . ' nonce_len=' . strlen($nonce) . ' encrypted_len=' . strlen($encrypted));
        http_response_code(403);
        echo 'bad signature';
        exit;
    }

    $plainXml = wecom_decrypt($encrypted, $encodingAesKey, $corpId);
    $message = wecom_xml_to_array($plainXml);
    $message['received_at'] = time();

    wecom_log('received msgtype=' . ($message['MsgType'] ?? '') . ' from=' . ($message['FromUserName'] ?? ''));
    if (wecom_can_reply_passively($config, $message)) {
        header('Content-Type: application/xml; charset=utf-8', true);
        echo wecom_passive_reply($config, $message, $timestamp, $nonce);
        exit;
    }

    $jobPath = wecom_enqueue_job($message);
    wecom_start_worker($jobPath);

    echo 'success';
} catch (Throwable $e) {
    wecom_log('callback error: ' . $e->getMessage());
    http_response_code(500);
    echo 'error';
}
