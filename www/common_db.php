<?php
declare(strict_types=1);

const GUESTBOOK_IMAGE_MAX_BYTES = 5242880;
const GUESTBOOK_UPLOAD_MAX_TOTAL_BYTES = 104857600;
const GUESTBOOK_UPLOAD_URL_PREFIX = 'uploads/guestbook/';

function guestbook_json_response(int $status, array $payload): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');

    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function guestbook_start_session(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start([
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
        ]);
    }
}

function guestbook_rotate_captcha(): string
{
    guestbook_start_session();

    $left = random_int(2, 9);
    $right = random_int(1, 9);
    $question = $left . ' + ' . $right . ' = ?';

    $_SESSION['guestbook_captcha_answer'] = (string) ($left + $right);
    $_SESSION['guestbook_captcha_question'] = $question;

    return $question;
}

function guestbook_current_captcha(): string
{
    guestbook_start_session();

    if (!isset($_SESSION['guestbook_captcha_question'])) {
        return guestbook_rotate_captcha();
    }

    return (string) $_SESSION['guestbook_captcha_question'];
}

function guestbook_verify_captcha(string $answer): bool
{
    guestbook_start_session();

    if (!isset($_SESSION['guestbook_captcha_answer'])) {
        return false;
    }

    return hash_equals((string) $_SESSION['guestbook_captcha_answer'], trim($answer));
}

function guestbook_data_dir(): string
{
    return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'data';
}

function guestbook_db_path(): string
{
    return guestbook_data_dir() . DIRECTORY_SEPARATOR . 'guestbook.db';
}

function guestbook_uploads_dir(): string
{
    return __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'guestbook';
}

function guestbook_open_db(): PDO
{
    $dataDir = guestbook_data_dir();
    if (!is_dir($dataDir)) {
        mkdir($dataDir, 0775, true);
    }

    $db = new PDO('sqlite:' . guestbook_db_path());
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $db->exec('PRAGMA journal_mode = WAL');
    $db->exec('PRAGMA busy_timeout = 5000');

    guestbook_init_schema($db);

    return $db;
}

function guestbook_init_schema(PDO $db): void
{
    $db->exec(
        'CREATE TABLE IF NOT EXISTS messages (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            nickname TEXT NOT NULL,
            content TEXT NOT NULL,
            contact TEXT,
            ip TEXT,
            ua TEXT,
            created_at INTEGER NOT NULL,
            visible INTEGER NOT NULL DEFAULT 1
        )'
    );

    guestbook_ensure_messages_column($db, 'image_path', 'TEXT');

    $db->exec('CREATE INDEX IF NOT EXISTS idx_messages_created ON messages(created_at DESC)');
    $db->exec('CREATE INDEX IF NOT EXISTS idx_messages_ip_created ON messages(ip, created_at DESC)');
}

function guestbook_ensure_messages_column(PDO $db, string $column, string $definition): void
{
    $stmt = $db->query('PRAGMA table_info(messages)');

    foreach ($stmt->fetchAll() as $row) {
        if ((string) ($row['name'] ?? '') === $column) {
            return;
        }
    }

    $db->exec(sprintf('ALTER TABLE messages ADD COLUMN %s %s', $column, $definition));
}

function guestbook_normalize_text(string $value): string
{
    $normalized = preg_replace("/\r\n?|\r/", "\n", trim($value));

    return $normalized === null ? trim($value) : $normalized;
}

function guestbook_char_length(string $value): int
{
    if ($value == '') {
        return 0;
    }

    if (preg_match_all('/./us', $value, $matches) === false) {
        return strlen($value);
    }

    return count($matches[0]);
}

function guestbook_get_client_ip(): string
{
    $cfIp = trim((string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''));
    if ($cfIp !== '') {
        return $cfIp;
    }

    $forwarded = trim((string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''));
    if ($forwarded !== '') {
        $parts = explode(',', $forwarded);
        return trim($parts[0]);
    }

    return trim((string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
}

function guestbook_blocked_terms(): array
{
    return [
        'telegram',
        't.me',
        '博彩',
        '刷单',
        '代发',
        '贷款',
        '加v',
        'vx:',
    ];
}

function guestbook_contains_blocked_term(string $value): bool
{
    $lowered = function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);

    foreach (guestbook_blocked_terms() as $term) {
        $needle = function_exists('mb_strtolower') ? mb_strtolower($term, 'UTF-8') : strtolower($term);

        if ($needle !== '' && strpos($lowered, $needle) !== false) {
            return true;
        }
    }

    return false;
}

function guestbook_truncate(string $value, int $maxBytes): string
{
    if (strlen($value) <= $maxBytes) {
        return $value;
    }

    return substr($value, 0, $maxBytes);
}

function guestbook_format_file_size(int $bytes): string
{
    if ($bytes >= 1048576) {
        $megabytes = $bytes / 1048576;
        return number_format($megabytes, $megabytes >= 10 ? 0 : 1) . ' MB';
    }

    if ($bytes >= 1024) {
        return (string) max(1, (int) round($bytes / 1024)) . ' KB';
    }

    return (string) max(0, $bytes) . ' B';
}

function guestbook_uploads_total_bytes(): int
{
    $uploadDir = guestbook_uploads_dir();
    if (!is_dir($uploadDir)) {
        return 0;
    }

    $total = 0;

    try {
        foreach (new DirectoryIterator($uploadDir) as $fileInfo) {
            if ($fileInfo->isDot() || !$fileInfo->isFile()) {
                continue;
            }

            $total += max(0, $fileInfo->getSize());
        }
    } catch (UnexpectedValueException) {
        return 0;
    }

    return $total;
}

function guestbook_public_image_url(string $relativePath): string
{
    $relativePath = str_replace('\\', '/', trim($relativePath));

    if ($relativePath === '' || strpos($relativePath, GUESTBOOK_UPLOAD_URL_PREFIX) !== 0 || strpos($relativePath, '..') !== false) {
        return '';
    }

    return $relativePath;
}

function guestbook_uploaded_image_size_text(string $relativePath): string
{
    $publicPath = guestbook_public_image_url($relativePath);
    if ($publicPath === '') {
        return '';
    }

    $filePath = __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $publicPath);
    $size = @filesize($filePath);
    if (!is_int($size) || $size <= 0) {
        return '';
    }

    return guestbook_format_file_size($size);
}

function guestbook_store_uploaded_image(?array $file): string
{
    if (!is_array($file) || !isset($file['error'])) {
        return '';
    }

    $error = (int) $file['error'];
    if ($error === UPLOAD_ERR_NO_FILE) {
        return '';
    }

    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        throw new RuntimeException('图片不能超过 5MB。');
    }

    if ($error !== UPLOAD_ERR_OK) {
        throw new RuntimeException('图片上传失败，请重试。');
    }

    $tmpName = (string) ($file['tmp_name'] ?? '');
    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        throw new RuntimeException('图片上传失败，请重试。');
    }

    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0) {
        throw new RuntimeException('上传的图片为空。');
    }

    if ($size > GUESTBOOK_IMAGE_MAX_BYTES) {
        throw new RuntimeException('图片不能超过 5MB。');
    }

    $imageInfo = @getimagesize($tmpName);
    $mime = is_array($imageInfo) ? strtolower((string) ($imageInfo['mime'] ?? '')) : '';
    $extensions = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
    ];

    if (!isset($extensions[$mime])) {
        throw new RuntimeException('只能上传 JPG、PNG、GIF 或 WebP 图片。');
    }

    $uploadDir = guestbook_uploads_dir();
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true) && !is_dir($uploadDir)) {
        throw new RuntimeException('图片目录创建失败，请稍后重试。');
    }

    if (guestbook_uploads_total_bytes() + $size > GUESTBOOK_UPLOAD_MAX_TOTAL_BYTES) {
        throw new RuntimeException('留言图片空间已满，请联系站长清理后再上传。');
    }

    $fileName = date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $extensions[$mime];
    $targetPath = $uploadDir . DIRECTORY_SEPARATOR . $fileName;

    if (!move_uploaded_file($tmpName, $targetPath)) {
        throw new RuntimeException('图片保存失败，请稍后重试。');
    }

    return GUESTBOOK_UPLOAD_URL_PREFIX . $fileName;
}

function guestbook_delete_uploaded_image(string $relativePath): void
{
    $relativePath = str_replace('\\', '/', trim($relativePath));

    if ($relativePath === '' || strpos($relativePath, GUESTBOOK_UPLOAD_URL_PREFIX) !== 0 || strpos($relativePath, '..') !== false) {
        return;
    }

    $filePath = __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
    if (is_file($filePath)) {
        @unlink($filePath);
    }
}

function guestbook_public_message(array $row): array
{
    $createdAt = (int) ($row['created_at'] ?? 0);
    $imagePath = (string) ($row['image_path'] ?? '');
    $imageUrl = guestbook_public_image_url($imagePath);

    return [
        'id' => (int) ($row['id'] ?? 0),
        'nickname' => (string) ($row['nickname'] ?? ''),
        'content' => (string) ($row['content'] ?? ''),
        'contact' => (string) ($row['contact'] ?? ''),
        'image_url' => $imageUrl,
        'image_size_text' => $imageUrl !== '' ? guestbook_uploaded_image_size_text($imagePath) : '',
        'created_at' => $createdAt,
        'created_at_text' => date('Y-m-d H:i', $createdAt),
    ];
}

function guestbook_admin_message(array $row): array
{
    $createdAt = (int) ($row['created_at'] ?? 0);

    return [
        'id' => (int) ($row['id'] ?? 0),
        'nickname' => (string) ($row['nickname'] ?? ''),
        'content' => (string) ($row['content'] ?? ''),
        'contact' => (string) ($row['contact'] ?? ''),
        'image_url' => guestbook_public_image_url((string) ($row['image_path'] ?? '')),
        'ip' => (string) ($row['ip'] ?? ''),
        'ua' => (string) ($row['ua'] ?? ''),
        'visible' => (int) ($row['visible'] ?? 0),
        'created_at' => $createdAt,
        'created_at_text' => date('Y-m-d H:i:s', $createdAt),
    ];
}

function guestbook_fetch_admin_stats(PDO $db): array
{
    $row = $db->query(
        'SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN visible = 1 THEN 1 ELSE 0 END) AS visible_total,
            SUM(CASE WHEN visible = 0 THEN 1 ELSE 0 END) AS hidden_total
         FROM messages'
    )->fetch();

    return [
        'total' => (int) ($row['total'] ?? 0),
        'visible_total' => (int) ($row['visible_total'] ?? 0),
        'hidden_total' => (int) ($row['hidden_total'] ?? 0),
    ];
}

function guestbook_fetch_public_messages(PDO $db, int $limit = 10): array
{
    $limit = max(1, min($limit, 100));

    $stmt = $db->prepare(
        'SELECT id, nickname, content, contact, image_path, created_at
         FROM messages
         WHERE visible = 1
         ORDER BY created_at DESC, id DESC
         LIMIT :limit'
    );
    $stmt->bindValue(':limit', $limit + 1, PDO::PARAM_INT);
    $stmt->execute();

    $rows = $stmt->fetchAll();
    $hasMore = count($rows) > $limit;

    if ($hasMore) {
        array_pop($rows);
    }

    $messages = [];
    foreach ($rows as $row) {
        $messages[] = guestbook_public_message($row);
    }

    return [
        'messages' => $messages,
        'has_more' => $hasMore,
    ];
}

function guestbook_fetch_admin_messages(PDO $db, int $limit = 200): array
{
    $limit = max(1, min($limit, 500));

    $stmt = $db->prepare(
        'SELECT id, nickname, content, contact, image_path, ip, ua, created_at, visible
         FROM messages
         ORDER BY created_at DESC, id DESC
         LIMIT :limit'
    );
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();

    $messages = [];
    foreach ($stmt->fetchAll() as $row) {
        $messages[] = guestbook_admin_message($row);
    }

    return $messages;
}

function guestbook_set_visibility(PDO $db, int $id, int $visible): bool
{
    $stmt = $db->prepare('UPDATE messages SET visible = :visible WHERE id = :id');
    $stmt->execute([
        ':visible' => $visible,
        ':id' => $id,
    ]);

    return $stmt->rowCount() > 0;
}

function guestbook_delete_message(PDO $db, int $id): bool
{
    $findStmt = $db->prepare('SELECT image_path FROM messages WHERE id = :id');
    $findStmt->execute([
        ':id' => $id,
    ]);

    $row = $findStmt->fetch();
    if ($row === false) {
        return false;
    }

    $stmt = $db->prepare('DELETE FROM messages WHERE id = :id');
    $stmt->execute([
        ':id' => $id,
    ]);

    if ($stmt->rowCount() <= 0) {
        return false;
    }

    guestbook_delete_uploaded_image((string) ($row['image_path'] ?? ''));

    return true;
}
