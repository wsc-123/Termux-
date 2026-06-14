<?php
declare(strict_types=1);

require __DIR__ . '/common.php';
require __DIR__ . '/common_db.php';

const ADMIN_MESSAGES_FLASH_SESSION_KEY = 'admin_messages_flash';
const ADMIN_MESSAGES_LIMIT = 200;

start_session_if_needed();

if (!is_admin_logged_in()) {
    header('Location: admin.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $_SESSION[ADMIN_MESSAGES_FLASH_SESSION_KEY] = [
            'type' => 'error',
            'text' => '请求已过期，请刷新后重试。',
        ];
        header('Location: admin_messages.php');
        exit;
    }

    $messageId = (int) ($_POST['message_id'] ?? 0);
    $action = (string) ($_POST['action'] ?? '');

    if ($messageId <= 0) {
        $_SESSION[ADMIN_MESSAGES_FLASH_SESSION_KEY] = [
            'type' => 'error',
            'text' => '留言编号无效。',
        ];
        header('Location: admin_messages.php');
        exit;
    }

    try {
        $db = guestbook_open_db();

        if ($action === 'set_visibility') {
            $visible = (int) ($_POST['visible'] ?? -1);
            if ($visible !== 0 && $visible !== 1) {
                throw new RuntimeException('显示状态无效。');
            }

            if (!guestbook_set_visibility($db, $messageId, $visible)) {
                throw new RuntimeException('没有找到这条留言，可能已被其他会话处理。');
            }

            $_SESSION[ADMIN_MESSAGES_FLASH_SESSION_KEY] = [
                'type' => 'success',
                'text' => $visible === 1 ? '留言已设为公开。' : '留言已隐藏。',
            ];
        } elseif ($action === 'delete_message') {
            if (!guestbook_delete_message($db, $messageId)) {
                throw new RuntimeException('没有找到这条留言，可能已被删除。');
            }

            $_SESSION[ADMIN_MESSAGES_FLASH_SESSION_KEY] = [
                'type' => 'success',
                'text' => '留言已删除。',
            ];
        } else {
            throw new RuntimeException('未知操作。');
        }
    } catch (Throwable $e) {
        $_SESSION[ADMIN_MESSAGES_FLASH_SESSION_KEY] = [
            'type' => 'error',
            'text' => $e->getMessage() !== '' ? $e->getMessage() : '操作失败，请稍后重试。',
        ];
    }

    header('Location: admin_messages.php');
    exit;
}

$flash = null;
if (isset($_SESSION[ADMIN_MESSAGES_FLASH_SESSION_KEY]) && is_array($_SESSION[ADMIN_MESSAGES_FLASH_SESSION_KEY])) {
    $flash = $_SESSION[ADMIN_MESSAGES_FLASH_SESSION_KEY];
}
unset($_SESSION[ADMIN_MESSAGES_FLASH_SESSION_KEY]);

$csrfToken = ensure_csrf_token();
$stats = [
    'total' => 0,
    'visible_total' => 0,
    'hidden_total' => 0,
];
$messages = [];
$pageError = '';

try {
    $db = guestbook_open_db();
    $stats = guestbook_fetch_admin_stats($db);
    $messages = guestbook_fetch_admin_messages($db, ADMIN_MESSAGES_LIMIT);
} catch (Throwable $e) {
    $pageError = '留言数据暂时不可用，请稍后刷新重试。';
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>留言管理</title>
    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            padding: 24px;
            background: #f2f6f8;
            color: #13293d;
            font-family: "Microsoft YaHei", "PingFang SC", sans-serif;
        }

        .container {
            max-width: 1280px;
            margin: 0 auto;
            background: #fff;
            border-radius: 24px;
            padding: 28px;
            box-shadow: 0 18px 40px rgba(14, 40, 54, 0.08);
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            margin-bottom: 24px;
        }

        h1 {
            margin: 0;
            font-size: 32px;
        }

        p {
            margin: 8px 0 0;
            color: #627d98;
        }

        .toolbar {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
        }

        .toolbar a,
        .toolbar button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border: none;
            border-radius: 999px;
            padding: 11px 18px;
            background: #143642;
            color: #fff;
            font-size: 14px;
            cursor: pointer;
            text-decoration: none;
        }

        .toolbar a.secondary,
        .toolbar button.secondary {
            background: #d9e7ef;
            color: #143642;
        }

        .toolbar button.danger {
            background: #b42318;
        }

        .toolbar a:hover,
        .toolbar button:hover {
            background: #0f2a33;
        }

        .toolbar a.secondary:hover,
        .toolbar button.secondary:hover {
            background: #c4d9e5;
        }

        .toolbar button.danger:hover {
            background: #8f1c13;
        }

        .flash,
        .error-panel {
            margin-bottom: 18px;
            padding: 14px 16px;
            border-radius: 16px;
        }

        .flash.success {
            background: #e7f8ef;
            color: #0d7a45;
        }

        .flash.error,
        .error-panel {
            background: #ffe9e7;
            color: #b42318;
        }

        .stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }

        .stat-card {
            padding: 20px;
            border-radius: 18px;
            background: linear-gradient(135deg, #1f5673 0%, #3d8b9f 100%);
            color: #fff;
        }

        .stat-card h2 {
            margin: 0 0 10px;
            font-size: 14px;
            font-weight: 500;
            opacity: 0.88;
        }

        .stat-card strong {
            font-size: 34px;
        }

        .panel-head {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            margin-bottom: 18px;
            flex-wrap: wrap;
        }

        .hint {
            margin: 0;
            color: #627d98;
            font-size: 14px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            overflow: hidden;
            border-radius: 16px;
            border: 1px solid #d6e1e8;
        }

        th,
        td {
            padding: 14px 16px;
            text-align: left;
            vertical-align: top;
            border-bottom: 1px solid #e7eef2;
            word-break: break-word;
        }

        th {
            background: #f7fafc;
            font-size: 14px;
        }

        .empty {
            padding: 40px 16px;
            text-align: center;
            color: #5b7183;
        }

        .message-content {
            margin: 0;
            white-space: pre-wrap;
            line-height: 1.75;
        }

        .message-image-link {
            display: inline-block;
            margin-top: 12px;
        }

        .message-image {
            display: block;
            width: min(220px, 100%);
            border-radius: 16px;
            border: 1px solid #d6e1e8;
            background: #fff;
        }

        .meta {
            display: grid;
            gap: 6px;
            color: #52677a;
            font-size: 13px;
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            padding: 6px 10px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
        }

        .status-badge.visible {
            background: #e7f8ef;
            color: #0d7a45;
        }

        .status-badge.hidden {
            background: #fce6cc;
            color: #9a5300;
        }

        .actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }

        .actions form {
            margin: 0;
        }

        .actions button {
            border: none;
            border-radius: 999px;
            padding: 9px 14px;
            background: #143642;
            color: #fff;
            font-size: 13px;
            cursor: pointer;
        }

        .actions button.secondary {
            background: #d9e7ef;
            color: #143642;
        }

        .actions button.danger {
            background: #b42318;
        }

        .actions button:hover {
            background: #0f2a33;
        }

        .actions button.secondary:hover {
            background: #c4d9e5;
        }

        .actions button.danger:hover {
            background: #8f1c13;
        }

        .nickname {
            font-weight: 700;
            color: #143642;
        }

        .contact {
            margin-top: 6px;
            color: #52677a;
            font-size: 13px;
        }

        @media (max-width: 900px) {
            body {
                padding: 16px;
            }

            .container {
                padding: 18px;
            }

            .header {
                align-items: flex-start;
                flex-direction: column;
            }

            table,
            thead,
            tbody,
            tr,
            th,
            td {
                display: block;
            }

            thead {
                display: none;
            }

            tr {
                border-bottom: 1px solid #e7eef2;
                padding: 12px 0;
            }

            td {
                border-bottom: none;
                padding-top: 8px;
                padding-bottom: 8px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <div>
                <h1>留言管理</h1>
                <p>管理公开显示的留言，可隐藏、重新公开，或直接删除。</p>
            </div>
            <div class="toolbar">
                <a href="admin.php" class="secondary">访问统计</a>
                <button type="button" class="secondary" onclick="window.location.reload()">刷新页面</button>
                <button type="button" class="danger" id="logoutButton">退出登录</button>
            </div>
        </div>

        <?php if (is_array($flash) && !empty($flash['text'])): ?>
            <div class="flash <?php echo ($flash['type'] ?? '') === 'success' ? 'success' : 'error'; ?>">
                <?php echo htmlspecialchars((string) $flash['text'], ENT_QUOTES, 'UTF-8'); ?>
            </div>
        <?php endif; ?>

        <?php if ($pageError !== ''): ?>
            <div class="error-panel"><?php echo htmlspecialchars($pageError, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>

        <div class="stats">
            <div class="stat-card">
                <h2>留言总数</h2>
                <strong><?php echo $stats['total']; ?></strong>
            </div>
            <div class="stat-card">
                <h2>公开留言</h2>
                <strong><?php echo $stats['visible_total']; ?></strong>
            </div>
            <div class="stat-card">
                <h2>隐藏留言</h2>
                <strong><?php echo $stats['hidden_total']; ?></strong>
            </div>
        </div>

        <div class="panel-head">
            <p class="hint">
                当前展示最近 <?php echo ADMIN_MESSAGES_LIMIT; ?> 条留言。
                <?php if ($stats['total'] > ADMIN_MESSAGES_LIMIT): ?>
                    更早的留言未显示在本页中。
                <?php endif; ?>
            </p>
        </div>

        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>时间 / 状态</th>
                    <th>昵称 / 联系方式</th>
                    <th>留言内容</th>
                    <th>来源信息</th>
                    <th>操作</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($messages) === 0): ?>
                    <tr>
                        <td colspan="6" class="empty">暂无留言记录</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($messages as $message): ?>
                        <tr>
                            <td><?php echo $message['id']; ?></td>
                            <td>
                                <div><?php echo htmlspecialchars($message['created_at_text'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <div style="margin-top: 8px;">
                                    <span class="status-badge <?php echo $message['visible'] === 1 ? 'visible' : 'hidden'; ?>">
                                        <?php echo $message['visible'] === 1 ? '公开中' : '已隐藏'; ?>
                                    </span>
                                </div>
                            </td>
                            <td>
                                <div class="nickname"><?php echo htmlspecialchars($message['nickname'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <?php if ($message['contact'] !== ''): ?>
                                    <div class="contact"><?php echo htmlspecialchars($message['contact'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <p class="message-content"><?php echo htmlspecialchars($message['content'], ENT_QUOTES, 'UTF-8'); ?></p>
                                <?php if ($message['image_url'] !== ''): ?>
                                    <a class="message-image-link" href="<?php echo htmlspecialchars($message['image_url'], ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer">
                                        <img class="message-image" src="<?php echo htmlspecialchars($message['image_url'], ENT_QUOTES, 'UTF-8'); ?>" alt="留言配图">
                                    </a>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="meta">
                                    <div><strong>IP:</strong> <?php echo htmlspecialchars($message['ip'] !== '' ? $message['ip'] : '-', ENT_QUOTES, 'UTF-8'); ?></div>
                                    <div><strong>UA:</strong> <?php echo htmlspecialchars($message['ua'] !== '' ? $message['ua'] : '-', ENT_QUOTES, 'UTF-8'); ?></div>
                                </div>
                            </td>
                            <td>
                                <div class="actions">
                                    <form method="post">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                                        <input type="hidden" name="action" value="set_visibility">
                                        <input type="hidden" name="message_id" value="<?php echo $message['id']; ?>">
                                        <input type="hidden" name="visible" value="<?php echo $message['visible'] === 1 ? '0' : '1'; ?>">
                                        <button type="submit" class="secondary"><?php echo $message['visible'] === 1 ? '隐藏' : '公开'; ?></button>
                                    </form>
                                    <form method="post" onsubmit="return window.confirm('确定删除这条留言吗？此操作不可恢复。');">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                                        <input type="hidden" name="action" value="delete_message">
                                        <input type="hidden" name="message_id" value="<?php echo $message['id']; ?>">
                                        <button type="submit" class="danger">删除</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <form id="logoutForm" method="post" action="admin.php" hidden>
        <input type="hidden" name="logout" value="1">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
    </form>

    <script>
        document.getElementById('logoutButton').addEventListener('click', function() {
            if (window.confirm('确定要退出登录吗？')) {
                document.getElementById('logoutForm').submit();
            }
        });
    </script>
</body>
</html>
