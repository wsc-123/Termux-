<?php
declare(strict_types=1);

require dirname(__DIR__) . '/common_db.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    guestbook_json_response(405, [
        'ok' => false,
        'error' => '只支持 POST 提交。',
        'captcha_question' => guestbook_rotate_captcha(),
    ]);
}

$nickname = guestbook_normalize_text((string) ($_POST['nickname'] ?? ''));
$content = guestbook_normalize_text((string) ($_POST['content'] ?? ''));
$contact = guestbook_normalize_text((string) ($_POST['contact'] ?? ''));
$captcha = (string) ($_POST['captcha'] ?? '');

$captchaOk = guestbook_verify_captcha($captcha);
$nextCaptcha = guestbook_rotate_captcha();

if (!$captchaOk) {
    guestbook_json_response(400, [
        'ok' => false,
        'error' => '验证码不对，请重新计算。',
        'captcha_question' => $nextCaptcha,
    ]);
}

if ($nickname === '' || guestbook_char_length($nickname) > 20) {
    guestbook_json_response(400, [
        'ok' => false,
        'error' => '昵称不能为空，且不能超过 20 个字。',
        'captcha_question' => $nextCaptcha,
    ]);
}

if ($content === '' || guestbook_char_length($content) > 500) {
    guestbook_json_response(400, [
        'ok' => false,
        'error' => '留言不能为空，且不能超过 500 个字。',
        'captcha_question' => $nextCaptcha,
    ]);
}

if ($contact !== '' && guestbook_char_length($contact) > 120) {
    guestbook_json_response(400, [
        'ok' => false,
        'error' => '联系方式太长了，请控制在 120 个字以内。',
        'captcha_question' => $nextCaptcha,
    ]);
}

if (guestbook_contains_blocked_term($nickname) || guestbook_contains_blocked_term($content)) {
    guestbook_json_response(400, [
        'ok' => false,
        'error' => '内容命中过滤词，请调整后再发。',
        'captcha_question' => $nextCaptcha,
    ]);
}

$imagePath = '';

try {
    $db = guestbook_open_db();
    $ip = guestbook_get_client_ip();
    $now = time();

    $minuteStmt = $db->prepare('SELECT COUNT(*) FROM messages WHERE ip = :ip AND created_at >= :since');
    $minuteStmt->execute([
        ':ip' => $ip,
        ':since' => $now - 60,
    ]);

    if ((int) $minuteStmt->fetchColumn() >= 3) {
        guestbook_json_response(429, [
            'ok' => false,
            'error' => '发得有点快了，请 1 分钟后再试。',
            'captcha_question' => $nextCaptcha,
        ]);
    }

    $dayStmt = $db->prepare('SELECT COUNT(*) FROM messages WHERE ip = :ip AND created_at >= :since');
    $dayStmt->execute([
        ':ip' => $ip,
        ':since' => $now - 86400,
    ]);

    if ((int) $dayStmt->fetchColumn() >= 20) {
        guestbook_json_response(429, [
            'ok' => false,
            'error' => '今天的留言次数已到上限，请明天再来。',
            'captcha_question' => $nextCaptcha,
        ]);
    }

    try {
        $imagePath = guestbook_store_uploaded_image($_FILES['image'] ?? null);
    } catch (RuntimeException $e) {
        guestbook_json_response(400, [
            'ok' => false,
            'error' => $e->getMessage() !== '' ? $e->getMessage() : '图片上传失败，请重试。',
            'captcha_question' => $nextCaptcha,
        ]);
    }

    $insert = $db->prepare(
        'INSERT INTO messages (nickname, content, contact, image_path, ip, ua, created_at, visible)
         VALUES (:nickname, :content, :contact, :image_path, :ip, :ua, :created_at, 1)'
    );
    $insert->execute([
        ':nickname' => $nickname,
        ':content' => $content,
        ':contact' => $contact,
        ':image_path' => $imagePath,
        ':ip' => $ip,
        ':ua' => guestbook_truncate((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 255),
        ':created_at' => $now,
    ]);

    guestbook_json_response(200, [
        'ok' => true,
        'message' => guestbook_public_message([
            'id' => (int) $db->lastInsertId(),
            'nickname' => $nickname,
            'content' => $content,
            'contact' => $contact,
            'image_path' => $imagePath,
            'created_at' => $now,
        ]),
        'captcha_question' => $nextCaptcha,
    ]);
} catch (Throwable $e) {
    if ($imagePath !== '') {
        guestbook_delete_uploaded_image($imagePath);
    }

    guestbook_json_response(500, [
        'ok' => false,
        'error' => '留言写入失败，请稍后重试。',
        'captcha_question' => $nextCaptcha,
    ]);
}
