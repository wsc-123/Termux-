<?php
declare(strict_types=1);

function wecom_data_dir(): string
{
    return dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'data';
}

function wecom_load_config(): array
{
    $path = wecom_data_dir() . DIRECTORY_SEPARATOR . 'wecom_config.php';
    if (!is_file($path)) {
        throw new RuntimeException('Missing config: ' . $path);
    }

    $config = require $path;
    if (!is_array($config)) {
        throw new RuntimeException('Invalid wecom_config.php');
    }

    return $config;
}

function wecom_log(string $message): void
{
    $dir = wecom_data_dir();
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }

    $line = date('Y-m-d H:i:s') . ' ' . $message . PHP_EOL;
    @file_put_contents($dir . DIRECTORY_SEPARATOR . 'wecom.log', $line, FILE_APPEND | LOCK_EX);
}

function wecom_required_string(array $config, string $key): string
{
    $value = trim((string) ($config[$key] ?? ''));
    if ($value === '') {
        throw new RuntimeException('Missing config key: ' . $key);
    }

    return $value;
}

function wecom_verify_signature(string $token, string $timestamp, string $nonce, string $encrypted, string $signature): bool
{
    $parts = [$token, $timestamp, $nonce, $encrypted];
    sort($parts, SORT_STRING);

    return hash_equals(sha1(implode('', $parts)), $signature);
}

function wecom_aes_key(string $encodingAesKey): string
{
    $key = base64_decode($encodingAesKey . '=', true);
    if (!is_string($key) || strlen($key) !== 32) {
        throw new RuntimeException('Invalid EncodingAESKey');
    }

    return $key;
}

function wecom_remove_pkcs7_padding(string $text): string
{
    if ($text === '') {
        throw new RuntimeException('Empty decrypted payload');
    }

    $pad = ord(substr($text, -1));
    if ($pad < 1 || $pad > 32) {
        throw new RuntimeException('Invalid PKCS7 padding');
    }

    return substr($text, 0, -$pad);
}

function wecom_add_pkcs7_padding(string $text): string
{
    $blockSize = 32;
    $pad = $blockSize - (strlen($text) % $blockSize);
    if ($pad === 0) {
        $pad = $blockSize;
    }

    return $text . str_repeat(chr($pad), $pad);
}

function wecom_decrypt(string $encrypted, string $encodingAesKey, string $receiveId): string
{
    $key = wecom_aes_key($encodingAesKey);
    $ciphertext = base64_decode($encrypted, true);
    if (!is_string($ciphertext)) {
        throw new RuntimeException('Invalid encrypted base64 payload');
    }

    $plain = openssl_decrypt(
        $ciphertext,
        'AES-256-CBC',
        $key,
        OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING,
        substr($key, 0, 16)
    );
    if (!is_string($plain)) {
        throw new RuntimeException('AES decrypt failed');
    }

    $plain = wecom_remove_pkcs7_padding($plain);
    if (strlen($plain) < 20) {
        throw new RuntimeException('Decrypted payload is too short');
    }

    $lengthBytes = substr($plain, 16, 4);
    $unpacked = unpack('Nlength', $lengthBytes);
    $messageLength = (int) ($unpacked['length'] ?? 0);
    $message = substr($plain, 20, $messageLength);
    $actualReceiveId = substr($plain, 20 + $messageLength);

    if ($message === '' || $actualReceiveId !== $receiveId) {
        throw new RuntimeException('ReceiveId mismatch or empty message');
    }

    return $message;
}

function wecom_encrypt(string $message, string $encodingAesKey, string $receiveId): string
{
    $key = wecom_aes_key($encodingAesKey);
    $plain = random_bytes(16) . pack('N', strlen($message)) . $message . $receiveId;
    $ciphertext = openssl_encrypt(
        wecom_add_pkcs7_padding($plain),
        'AES-256-CBC',
        $key,
        OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING,
        substr($key, 0, 16)
    );
    if (!is_string($ciphertext)) {
        throw new RuntimeException('AES encrypt failed');
    }

    return base64_encode($ciphertext);
}

function wecom_xml_escape(string $value): string
{
    return htmlspecialchars($value, ENT_XML1 | ENT_COMPAT, 'UTF-8');
}

function wecom_build_text_reply_xml(string $toUser, string $fromUser, string $content): string
{
    return '<xml>'
        . '<ToUserName><![CDATA[' . $toUser . ']]></ToUserName>'
        . '<FromUserName><![CDATA[' . $fromUser . ']]></FromUserName>'
        . '<CreateTime>' . time() . '</CreateTime>'
        . '<MsgType><![CDATA[text]]></MsgType>'
        . '<Content><![CDATA[' . str_replace(']]>', ']]]]><![CDATA[>', wecom_truncate_bytes($content, 1800)) . ']]></Content>'
        . '</xml>';
}

function wecom_encrypt_reply_xml(array $config, string $plainXml, string $timestamp, string $nonce): string
{
    $token = wecom_required_string($config, 'token');
    $corpId = wecom_required_string($config, 'corp_id');
    $encodingAesKey = wecom_required_string($config, 'encoding_aes_key');
    $encrypted = wecom_encrypt($plainXml, $encodingAesKey, $corpId);
    $parts = [$token, $timestamp, $nonce, $encrypted];
    sort($parts, SORT_STRING);
    $signature = sha1(implode('', $parts));

    return '<xml>'
        . '<Encrypt><![CDATA[' . $encrypted . ']]></Encrypt>'
        . '<MsgSignature><![CDATA[' . $signature . ']]></MsgSignature>'
        . '<TimeStamp>' . wecom_xml_escape($timestamp) . '</TimeStamp>'
        . '<Nonce><![CDATA[' . $nonce . ']]></Nonce>'
        . '</xml>';
}

function wecom_xml_to_array(string $xml): array
{
    $previous = libxml_use_internal_errors(true);
    $node = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    if (!$node instanceof SimpleXMLElement) {
        throw new RuntimeException('Invalid XML payload');
    }

    $result = [];
    foreach ($node->children() as $key => $value) {
        $result[$key] = trim((string) $value);
    }

    return $result;
}

function wecom_http_json_request(string $url, string $method, ?array $payload, array $headers = [], int $timeout = 15): array
{
    $body = null;
    $headerLines = array_merge(['Accept: application/json'], $headers);

    if ($payload !== null) {
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($body)) {
            throw new RuntimeException('Failed to encode JSON request');
        }
        $headerLines[] = 'Content-Type: application/json';
        $headerLines[] = 'Content-Length: ' . strlen($body);
    }

    $context = stream_context_create([
        'http' => [
            'method' => $method,
            'timeout' => $timeout,
            'ignore_errors' => true,
            'header' => implode("\r\n", $headerLines) . "\r\n",
            'content' => $body ?? '',
        ],
    ]);

    $responseBody = @file_get_contents($url, false, $context);
    if (!is_string($responseBody)) {
        throw new RuntimeException('HTTP request failed: ' . $url);
    }

    $status = 0;
    foreach ($http_response_header ?? [] as $line) {
        if (preg_match('/^HTTP\/\S+\s+(\d+)/', $line, $matches)) {
            $status = (int) $matches[1];
        }
    }

    $json = json_decode($responseBody, true);
    if (!is_array($json)) {
        throw new RuntimeException('Invalid JSON response from: ' . $url);
    }

    return ['status' => $status, 'json' => $json, 'body' => $responseBody];
}

function wecom_get_access_token(array $config): string
{
    $cachePath = wecom_data_dir() . DIRECTORY_SEPARATOR . 'wecom_access_token.json';
    if (is_file($cachePath)) {
        $cache = json_decode((string) @file_get_contents($cachePath), true);
        if (is_array($cache) && time() < (int) ($cache['expires_at'] ?? 0) - 120) {
            $token = trim((string) ($cache['access_token'] ?? ''));
            if ($token !== '') {
                return $token;
            }
        }
    }

    $corpId = rawurlencode(wecom_required_string($config, 'corp_id'));
    $secret = rawurlencode(wecom_required_string($config, 'secret'));
    $url = 'https://qyapi.weixin.qq.com/cgi-bin/gettoken?corpid=' . $corpId . '&corpsecret=' . $secret;
    $result = wecom_http_json_request($url, 'GET', null, [], 10);
    $json = $result['json'];

    if ((int) ($json['errcode'] ?? -1) !== 0) {
        throw new RuntimeException('WeCom gettoken failed: ' . ($json['errmsg'] ?? 'unknown'));
    }

    $token = trim((string) ($json['access_token'] ?? ''));
    if ($token === '') {
        throw new RuntimeException('WeCom gettoken returned empty token');
    }

    @file_put_contents($cachePath, json_encode([
        'access_token' => $token,
        'expires_at' => time() + (int) ($json['expires_in'] ?? 7200),
    ], JSON_UNESCAPED_SLASHES), LOCK_EX);
    @chmod($cachePath, 0600);

    return $token;
}

function wecom_truncate_bytes(string $text, int $maxBytes = 1800): string
{
    if (strlen($text) <= $maxBytes) {
        return $text;
    }

    $suffix = "\n...(已截断)";
    $limit = max(1, $maxBytes - strlen($suffix));
    if (function_exists('mb_strcut')) {
        return rtrim(mb_strcut($text, 0, $limit, 'UTF-8')) . $suffix;
    }

    return rtrim(substr($text, 0, $limit)) . $suffix;
}

function wecom_send_text(array $config, string $toUser, string $content): void
{
    $toUser = trim($toUser);
    if ($toUser === '') {
        throw new RuntimeException('Cannot send message without ToUser');
    }

    $token = wecom_get_access_token($config);
    $url = 'https://qyapi.weixin.qq.com/cgi-bin/message/send?access_token=' . rawurlencode($token);
    $payload = [
        'touser' => $toUser,
        'msgtype' => 'text',
        'agentid' => (int) ($config['agent_id'] ?? 0),
        'text' => ['content' => wecom_truncate_bytes($content)],
        'safe' => 0,
    ];

    $result = wecom_http_json_request($url, 'POST', $payload, [], 10);
    $json = $result['json'];
    if ((int) ($json['errcode'] ?? -1) !== 0) {
        throw new RuntimeException('WeCom send failed: ' . ($json['errmsg'] ?? 'unknown'));
    }
}

function wecom_enqueue_job(array $message): string
{
    $dir = wecom_data_dir() . DIRECTORY_SEPARATOR . 'wecom_jobs';
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }

    $name = date('Ymd-His') . '-' . bin2hex(random_bytes(6)) . '.json';
    $path = $dir . DIRECTORY_SEPARATOR . $name;
    $payload = json_encode($message, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($payload) || file_put_contents($path, $payload, LOCK_EX) === false) {
        throw new RuntimeException('Failed to enqueue WeCom job');
    }
    @chmod($path, 0600);

    return $path;
}

function wecom_start_worker(string $jobPath): void
{
    if (!function_exists('shell_exec')) {
        throw new RuntimeException('shell_exec is disabled; cannot start worker');
    }

    $php = getenv('WECOM_PHP_CLI') ?: '/data/data/com.termux/files/usr/bin/php';
    $worker = __DIR__ . DIRECTORY_SEPARATOR . 'worker.php';
    $command = escapeshellarg($php) . ' ' . escapeshellarg($worker) . ' ' . escapeshellarg($jobPath) . ' >/dev/null 2>&1 &';
    shell_exec($command);
}

function wecom_allowed_user(array $config, string $userId): bool
{
    $allowed = $config['allowed_users'] ?? [];
    if (!is_array($allowed) || $allowed === []) {
        return true;
    }

    return in_array($userId, array_map('strval', $allowed), true);
}

function wecom_help_text(): string
{
    return implode("\n", [
        '企业微信服务器助手已连接。',
        '',
        '可用指令：',
        '/help 查看帮助',
        '/status 查看服务器概况',
        '/mem 查看内存',
        '/disk 查看磁盘',
        '/health 查看站点健康检查',
        '/model 查看当前 AI 模型',
        '/ask 你的问题 调用 DeepSeek',
        '',
        '直接发送普通文本也会交给 DeepSeek。',
    ]);
}

function wecom_model_text(array $config): string
{
    return '当前模型：' . (string) ($config['deepseek_model'] ?? '未配置');
}

function wecom_safe_user_id(string $userId): string
{
    $safe = preg_replace('/[^a-zA-Z0-9_.-]/', '_', $userId);
    return is_string($safe) && $safe !== '' ? $safe : 'unknown';
}

function wecom_ai_dir(): string
{
    $dir = wecom_data_dir() . DIRECTORY_SEPARATOR . 'wecom_ai';
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }

    return $dir;
}

function wecom_ai_state_path(string $userId): string
{
    return wecom_ai_dir() . DIRECTORY_SEPARATOR . wecom_safe_user_id($userId) . '.json';
}

function wecom_write_ai_state(string $userId, array $state): void
{
    $payload = json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($payload)) {
        throw new RuntimeException('Failed to encode AI state');
    }

    $path = wecom_ai_state_path($userId);
    if (file_put_contents($path, $payload, LOCK_EX) === false) {
        throw new RuntimeException('Failed to write AI state');
    }
    @chmod($path, 0600);
}

function wecom_read_ai_state(string $userId): ?array
{
    $path = wecom_ai_state_path($userId);
    if (!is_file($path)) {
        return null;
    }

    $state = json_decode((string) file_get_contents($path), true);
    return is_array($state) ? $state : null;
}

function wecom_last_ai_text(string $userId): string
{
    $state = wecom_read_ai_state($userId);
    if ($state === null) {
        return '还没有可查看的 AI 回复。发送 /ask 你的问题 后，再发送 /last 查看结果。';
    }

    $status = (string) ($state['status'] ?? '');
    $question = trim((string) ($state['question'] ?? ''));
    if ($status === 'pending') {
        return 'AI 还在思考中。请稍后再发送 /last。' . ($question !== '' ? "\n\n问题：" . $question : '');
    }
    if ($status === 'error') {
        return '上一次 AI 请求失败：' . (string) ($state['error'] ?? '未知错误');
    }
    if ($status === 'done') {
        $answer = trim((string) ($state['answer'] ?? ''));
        if ($answer === '') {
            return '上一次 AI 回复为空。';
        }

        return ($question !== '' ? "问题：" . $question . "\n\n" : '') . $answer;
    }

    return 'AI 状态异常，请重新发送问题。';
}

function wecom_queue_ai_question(array $config, string $fromUser, string $question): string
{
    if (trim((string) ($config['deepseek_api_key'] ?? '')) === '') {
        return 'DeepSeek API Key 还没有配置。请编辑 ~/data/wecom_config.php 的 deepseek_api_key。';
    }

    $question = trim($question);
    if ($question === '') {
        return '请在 /ask 后面加上问题，例如：/ask 你是什么模型';
    }

    wecom_write_ai_state($fromUser, [
        'status' => 'pending',
        'question' => $question,
        'model' => (string) ($config['deepseek_model'] ?? ''),
        'created_at' => time(),
        'updated_at' => time(),
    ]);

    $jobPath = wecom_enqueue_job([
        'job_type' => 'ai_result',
        'FromUserName' => $fromUser,
        'question' => $question,
        'created_at' => time(),
    ]);
    wecom_start_worker($jobPath);

    return '已收到，正在思考。完成后我会自动发给你；如果没收到，可发送 /last 查看结果。';
}

function wecom_direct_ask_ai(array $config, string $question): string
{
    try {
        return wecom_ask_ai($config, $question);
    } catch (Throwable $e) {
        wecom_log('ai direct error: ' . $e->getMessage());
        return 'AI 回复超时或暂时失败，请稍后再试。';
    }
}

function wecom_shell_output(string $command): string
{
    if (!function_exists('shell_exec')) {
        return 'shell_exec 不可用';
    }

    $output = shell_exec($command . ' 2>&1');
    return trim((string) $output);
}

function wecom_local_health(): string
{
    $context = stream_context_create([
        'http' => [
            'timeout' => 3,
            'ignore_errors' => true,
            'header' => "Connection: close\r\n",
        ],
    ]);
    $body = @file_get_contents('http://127.0.0.1:8080/health.php', false, $context);

    return is_string($body) && $body !== '' ? $body : 'health.php 无响应';
}

function wecom_memory_text(): string
{
    return wecom_shell_output('free -h');
}

function wecom_disk_text(): string
{
    return wecom_shell_output('df -h /data/data/com.termux/files/home /data/data/com.termux/files/usr');
}

function wecom_status_text(): string
{
    $parts = [
        "系统:\n" . wecom_shell_output('uname -a'),
        "内存:\n" . wecom_memory_text(),
        "磁盘:\n" . wecom_disk_text(),
        "健康检查:\n" . wecom_local_health(),
    ];

    return implode("\n\n", $parts);
}

function wecom_deepseek_endpoint(array $config): string
{
    $base = rtrim((string) ($config['deepseek_api_base'] ?? 'https://api.deepseek.com'), '/');
    if (preg_match('~/chat/completions$~', $base) === 1) {
        return $base;
    }
    if (preg_match('~/v1$~', $base) !== 1) {
        $base .= '/v1';
    }

    return $base . '/chat/completions';
}

function wecom_ask_ai(array $config, string $question): string
{
    $apiKey = trim((string) ($config['deepseek_api_key'] ?? ''));
    if ($apiKey === '') {
        return 'DeepSeek API Key 还没有配置。请编辑 ~/data/wecom_config.php 的 deepseek_api_key。';
    }

    $payload = [
        'model' => (string) ($config['deepseek_model'] ?? 'deepseek-chat'),
        'messages' => [
            [
                'role' => 'system',
                'content' => '你是运行在用户私人 Termux 服务器上的中文助手。回答要直接、准确、简洁。不要执行或编造服务器命令结果。',
            ],
            ['role' => 'user', 'content' => $question],
        ],
        'temperature' => (float) ($config['deepseek_temperature'] ?? 0.7),
        'max_tokens' => (int) ($config['deepseek_max_tokens'] ?? 1200),
    ];

    $result = wecom_http_json_request(
        wecom_deepseek_endpoint($config),
        'POST',
        $payload,
        ['Authorization: Bearer ' . $apiKey],
        (int) ($config['deepseek_timeout'] ?? 45)
    );
    $json = $result['json'];

    if (isset($json['error'])) {
        $message = is_array($json['error']) ? (string) ($json['error']['message'] ?? 'unknown') : (string) $json['error'];
        throw new RuntimeException('DeepSeek error: ' . $message);
    }

    $content = (string) ($json['choices'][0]['message']['content'] ?? '');
    return $content !== '' ? $content : 'DeepSeek 没有返回内容。';
}

function wecom_handle_text(array $config, string $fromUser, string $text): string
{
    if (!wecom_allowed_user($config, $fromUser)) {
        return '当前企业微信用户未在服务器助手白名单中。';
    }

    $text = trim($text);
    if ($text === '') {
        return wecom_help_text();
    }

    $lower = function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
    if (in_array($lower, ['/help', 'help', '帮助', '菜单'], true)) {
        return wecom_help_text();
    }
    if (in_array($lower, ['/mem', 'mem', 'memory', '内存'], true)) {
        return wecom_memory_text();
    }
    if (in_array($lower, ['/disk', 'disk', 'df', '磁盘'], true)) {
        return wecom_disk_text();
    }
    if (in_array($lower, ['/health', 'health', '健康'], true)) {
        return wecom_local_health();
    }
    if (in_array($lower, ['/status', 'status', '状态'], true)) {
        return wecom_status_text();
    }
    if (in_array($lower, ['/model'], true)) {
        return wecom_model_text($config);
    }
    if (in_array($lower, ['/last', 'last', '查看结果', '上次回复'], true)) {
        return wecom_last_ai_text($fromUser);
    }

    if (preg_match('/^\/(ask|ai)\s+(.+)$/isu', $text, $matches) === 1) {
        return wecom_direct_ask_ai($config, trim($matches[2]));
    }
    if (preg_match('/^\/(ask|ai)$/iu', $text) === 1) {
        return '请在 /ask 后面加上问题，例如：/ask 你是什么模型';
    }

    if (str_starts_with($text, '/')) {
        return "未知指令。\n\n" . wecom_help_text();
    }

    return wecom_direct_ask_ai($config, $text);
}

function wecom_can_reply_passively(array $config, array $message): bool
{
    if ((string) ($message['MsgType'] ?? '') !== 'text') {
        return true;
    }

    $text = trim((string) ($message['Content'] ?? ''));
    $lower = function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
    $quickCommands = [
        '',
        '/help',
        'help',
        '帮助',
        '菜单',
        '/mem',
        'mem',
        'memory',
        '内存',
        '/disk',
        'disk',
        'df',
        '磁盘',
        '/health',
        'health',
        '健康',
        '/status',
        'status',
        '状态',
        '/model',
        '/last',
        'last',
        '查看结果',
        '上次回复',
    ];

    if (in_array($lower, $quickCommands, true)) {
        return true;
    }

    if (str_starts_with($text, '/') && preg_match('/^\/(ask|ai)(?:\s+|$)/iu', $text) !== 1) {
        return true;
    }

    return true;
}

function wecom_passive_reply(array $config, array $message, string $timestamp, string $nonce): string
{
    $fromUser = trim((string) ($message['FromUserName'] ?? ''));
    $toUser = trim((string) ($message['ToUserName'] ?? wecom_required_string($config, 'corp_id')));
    if ($fromUser === '') {
        throw new RuntimeException('Cannot reply without FromUserName');
    }

    if ((string) ($message['MsgType'] ?? '') !== 'text') {
        $content = '目前只支持文本消息。发送 /help 查看可用指令。';
    } else {
        $content = wecom_handle_text($config, $fromUser, (string) ($message['Content'] ?? ''));
    }

    $plainXml = wecom_build_text_reply_xml($fromUser, $toUser, $content);
    return wecom_encrypt_reply_xml($config, $plainXml, $timestamp, $nonce);
}

function wecom_process_job(string $jobPath): void
{
    $config = wecom_load_config();
    $payload = json_decode((string) file_get_contents($jobPath), true);
    if (!is_array($payload)) {
        throw new RuntimeException('Invalid job payload');
    }

    if ((string) ($payload['job_type'] ?? '') === 'ai_result') {
        $fromUser = trim((string) ($payload['FromUserName'] ?? ''));
        $question = trim((string) ($payload['question'] ?? ''));
        if ($fromUser === '' || $question === '') {
            throw new RuntimeException('Invalid AI job payload');
        }

        try {
            $answer = wecom_ask_ai($config, $question);
            wecom_write_ai_state($fromUser, [
                'status' => 'done',
                'question' => $question,
                'answer' => $answer,
                'model' => (string) ($config['deepseek_model'] ?? ''),
                'created_at' => (int) ($payload['created_at'] ?? time()),
                'updated_at' => time(),
            ]);
            if ((bool) ($config['auto_push_ai_result'] ?? false)) {
                try {
                    wecom_send_text($config, $fromUser, ($question !== '' ? "问题：" . $question . "\n\n" : '') . $answer);
                    wecom_log('ai result pushed to=' . $fromUser);
                } catch (Throwable $sendError) {
                    wecom_log('ai result push failed: ' . $sendError->getMessage());
                }
            }
        } catch (Throwable $e) {
            wecom_write_ai_state($fromUser, [
                'status' => 'error',
                'question' => $question,
                'error' => $e->getMessage(),
                'model' => (string) ($config['deepseek_model'] ?? ''),
                'created_at' => (int) ($payload['created_at'] ?? time()),
                'updated_at' => time(),
            ]);
        }

        return;
    }

    $fromUser = trim((string) ($payload['FromUserName'] ?? ''));
    $msgType = trim((string) ($payload['MsgType'] ?? ''));
    $messageId = trim((string) ($payload['MsgId'] ?? ''));
    $processedPath = '';
    if ($messageId !== '') {
        $processedDir = wecom_data_dir() . DIRECTORY_SEPARATOR . 'wecom_processed';
        if (!is_dir($processedDir)) {
            mkdir($processedDir, 0775, true);
        }
        $processedPath = $processedDir . DIRECTORY_SEPARATOR . preg_replace('/[^a-zA-Z0-9_.-]/', '_', $messageId);
        $handle = @fopen($processedPath, 'x');
        if ($handle === false) {
            wecom_log('duplicate message skipped msgid=' . $messageId);
            return;
        }
        fclose($handle);
    }

    try {
        if ($msgType !== 'text') {
            wecom_send_text($config, $fromUser, '目前只支持文本消息。发送 /help 查看可用指令。');
            return;
        }

        $reply = wecom_handle_text($config, $fromUser, (string) ($payload['Content'] ?? ''));
        wecom_send_text($config, $fromUser, $reply);
    } catch (Throwable $e) {
        if ($processedPath !== '') {
            @unlink($processedPath);
        }
        throw $e;
    }
}
