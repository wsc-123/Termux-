<?php
declare(strict_types=1);

require dirname(__DIR__) . '/common_db.php';

try {
    $limit = (int) ($_GET['limit'] ?? 30);
    $limit = max(1, min($limit, 100));

    $db = guestbook_open_db();
    $result = guestbook_fetch_public_messages($db, $limit);

    guestbook_json_response(200, [
        'ok' => true,
        'messages' => $result['messages'],
        'has_more' => $result['has_more'],
    ]);
} catch (Throwable $e) {
    guestbook_json_response(500, [
        'ok' => false,
        'error' => '留言列表暂时不可用，请稍后再试。',
    ]);
}
