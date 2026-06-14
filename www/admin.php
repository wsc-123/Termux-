<?php
declare(strict_types=1);

require __DIR__ . '/common.php';

start_session_if_needed();

$loginError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    $password = (string) ($_POST['password'] ?? '');

    if (verify_admin_password($password)) {
        session_regenerate_id(true);
        $_SESSION[ADMIN_LOGIN_SESSION_KEY] = true;
        ensure_csrf_token();
        header('Location: admin.php');
        exit;
    }

    $loginError = '密码错误，请重试';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['logout'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $loginError = '退出失败，请刷新页面后重试';
    } else {
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }

        session_destroy();
        header('Location: admin.php');
        exit;
    }
}

$isLoggedIn = is_admin_logged_in();

if (!$isLoggedIn):
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>后台登录</title>
    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            background: linear-gradient(135deg, #143642 0%, #386fa4 100%);
            color: #13293d;
            font-family: "Microsoft YaHei", "PingFang SC", sans-serif;
        }

        .login-card {
            width: min(100%, 420px);
            padding: 32px;
            border-radius: 18px;
            background: rgba(255, 255, 255, 0.95);
            box-shadow: 0 24px 60px rgba(6, 32, 51, 0.25);
        }

        h1 {
            margin: 0 0 12px;
            font-size: 30px;
        }

        p {
            margin: 0 0 24px;
            color: #4f6473;
        }

        label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
        }

        input[type="password"] {
            width: 100%;
            padding: 14px 16px;
            border: 1px solid #b8c6d1;
            border-radius: 12px;
            font-size: 16px;
        }

        input[type="password"]:focus {
            outline: 2px solid #77a6d1;
            border-color: #77a6d1;
        }

        button {
            width: 100%;
            margin-top: 18px;
            padding: 14px 16px;
            border: none;
            border-radius: 12px;
            background: #143642;
            color: #fff;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
        }

        button:hover {
            background: #0f2a33;
        }

        .error {
            margin-bottom: 16px;
            padding: 12px 14px;
            border-radius: 12px;
            background: #ffe9e7;
            color: #b42318;
        }
    </style>
</head>
<body>
    <div class="login-card">
        <h1>后台管理</h1>
        <p>请输入管理密码以查看访问统计和留言管理。</p>
        <?php if ($loginError !== ''): ?>
            <div class="error"><?php echo htmlspecialchars($loginError, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>
        <form method="post">
            <label for="password">管理密码</label>
            <input id="password" name="password" type="password" required autofocus>
            <button type="submit" name="login" value="1">登录</button>
        </form>
    </div>
</body>
</html>
<?php
exit;
endif;

$csrfToken = ensure_csrf_token();
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>后台管理</title>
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
            max-width: 1180px;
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
        button {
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

        .toolbar a:hover,
        button:hover {
            background: #0f2a33;
        }

        .toolbar a.secondary {
            background: #d9e7ef;
            color: #143642;
        }

        .toolbar a.secondary:hover {
            background: #c4d9e5;
        }

        button.danger {
            background: #b42318;
        }

        button.danger:hover {
            background: #8f1c13;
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

        .panel {
            display: none;
        }

        .panel.active {
            display: block;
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

        @media (max-width: 768px) {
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

            td {
                border-bottom: none;
                padding-top: 8px;
                padding-bottom: 8px;
            }

            tr {
                border-bottom: 1px solid #e7eef2;
                padding: 10px 0;
            }
        }
    </style>
</head>
<body data-csrf-token="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
    <div class="container">
        <div class="header">
            <div>
                <h1>后台管理</h1>
                <p>查看访问统计，也可以进入留言管理。</p>
            </div>
            <div class="toolbar">
                <a href="admin_messages.php" class="secondary">留言管理</a>
                <button type="button" id="refreshButton">刷新当前页面</button>
                <button type="button" class="danger" id="logoutButton">退出登录</button>
            </div>
        </div>


        <section id="visitsPanel" class="panel active">
            <div class="stats">
                <div class="stat-card">
                    <h2>总访问次数</h2>
                    <strong id="totalVisits">0</strong>
                </div>
                <div class="stat-card">
                    <h2>独立访客数</h2>
                    <strong id="uniqueVisitors">0</strong>
                </div>
                <div class="stat-card">
                    <h2>今日访问</h2>
                    <strong id="todayVisits">0</strong>
                </div>
            </div>
            <div class="toolbar" style="margin-bottom: 18px;">
                <button type="button" id="clearLogsButton" class="danger">清空日志</button>
            </div>
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>访问时间</th>
                        <th>IP 地址</th>
                        <th>来源</th>
                        <th>浏览器信息（中文）</th>
                    </tr>
                </thead>
                <tbody id="visitsBody">
                    <tr><td colspan="5" class="empty">加载中...</td></tr>
                </tbody>
            </table>
        </section>
    </div>

    <form id="logoutForm" method="post" hidden>
        <input type="hidden" name="logout" value="1">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
    </form>

    <script>
        const csrfToken = document.body.dataset.csrfToken;

        function createCell(text) {
            const cell = document.createElement('td');
            cell.textContent = text;
            return cell;
        }

        async function requestJson(url, options = {}) {
            const response = await fetch(url, options);
            const data = await response.json();

            if (!response.ok) {
                throw new Error(data.message || data.error || '请求失败');
            }

            return data;
        }

        async function loadVisits() {
            const tbody = document.getElementById('visitsBody');

            try {
                const data = await requestJson('get_visits.php');
                document.getElementById('totalVisits').textContent = String(data.total ?? 0);
                document.getElementById('uniqueVisitors').textContent = String(data.unique ?? 0);
                document.getElementById('todayVisits').textContent = String(data.today ?? 0);

                tbody.innerHTML = '';
                const visits = Array.isArray(data.visits) ? data.visits : [];

                if (visits.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="5" class="empty">暂无访问记录</td></tr>';
                    return;
                }

                visits.forEach((visit, index) => {
                    const row = document.createElement('tr');
                    row.appendChild(createCell(String(index + 1)));
                    row.appendChild(createCell(visit.time || ''));
                    row.appendChild(createCell(visit.ip || ''));
                    row.appendChild(createCell(visit.referer || ''));
                    row.appendChild(createCell(visit.userAgentTranslated || visit.userAgent || ''));
                    tbody.appendChild(row);
                });
            } catch (error) {
                console.error(error);
                tbody.innerHTML = '<tr><td colspan="5" class="empty">加载访问记录失败</td></tr>';
            }
        }

        async function clearLogs() {
            if (!window.confirm('确定要清空所有访问日志吗？此操作不可恢复。')) {
                return;
            }

            try {
                const data = await requestJson('clear_logs.php', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-Token': csrfToken
                    }
                });

                window.alert(data.message || '日志已清空');
                loadVisits();
            } catch (error) {
                window.alert(error.message || '清空日志失败');
            }
        }

        document.getElementById('refreshButton').addEventListener('click', loadVisits);
        document.getElementById('clearLogsButton').addEventListener('click', clearLogs);
        document.getElementById('logoutButton').addEventListener('click', () => {
            if (window.confirm('确定要退出登录吗？')) {
                document.getElementById('logoutForm').submit();
            }
        });

        loadVisits();
        window.setInterval(loadVisits, 30000);
    </script>
</body>
</html>
