<?php
/**
 * 后台登录（支持邮箱或用户名登录）
 */
header('Content-Type: text/html; charset=utf-8');
require_once __DIR__ . '/../includes/auth.php';

if (!isInstalled()) { header('Location: /setup.php'); exit; }
if (isLoggedIn()) { header('Location: /admin/'); exit; }

$siteName = getSetting('site_name', 'Resend 邮件系统');
$error = '';
$success = '';

if (isset($_GET['registered'])) {
    $success = '注册成功！请登录';
}
if (isset($_GET['reset'])) {
    $success = '密码重置成功！请用新密码登录';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf(); // CSRF 验证
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    // 支持邮箱或用户名登录
    if (login($username, $password)) {
        header('Location: /admin/');
        exit;
    } else {
        // 尝试用邮箱查找用户名再登录
        $db = getDB();
        if ($db) {
            $stmt = $db->prepare('SELECT username FROM admins WHERE email = ?');
            $stmt->execute([$username]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row && login($row['username'], $password)) {
                header('Location: /admin/');
                exit;
            }
        }
        if (!checkLoginRateLimit($username)) {
            $error = '登录尝试次数过多，请 15 分钟后重试';
        } else {
            $error = '用户名/邮箱或密码错误';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>登录 — <?= htmlspecialchars($siteName) ?></title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: system-ui, -apple-system, sans-serif; }
        body { min-height: 100vh; background: linear-gradient(135deg, #0f172a 0%, #1e293b 50%, #334155 100%); display: flex; align-items: center; justify-content: center; padding: 20px; }
        .card { max-width: 400px; width: 100%; background: rgba(255,255,255,0.95); border-radius: 24px; padding: 40px; box-shadow: 0 25px 50px rgba(0,0,0,0.3); }
        .logo { text-align: center; margin-bottom: 28px; }
        .logo .icon { width: 56px; height: 56px; background: linear-gradient(135deg, #3b82f6, #8b5cf6); border-radius: 14px; display: inline-flex; align-items: center; justify-content: center; font-size: 24px; color: white; margin-bottom: 12px; }
        h1 { font-size: 1.4rem; color: #1e293b; }
        .error { background: #fef2f2; color: #dc2626; border: 1px solid #fecaca; padding: 10px 14px; border-radius: 10px; font-size: 0.9rem; margin-bottom: 16px; }
        .success { background: #f0fdf4; color: #16a34a; border: 1px solid #bbf7d0; padding: 10px 14px; border-radius: 10px; font-size: 0.9rem; margin-bottom: 16px; }
        .form-group { margin-bottom: 18px; }
        .form-group label { display: block; font-weight: 600; font-size: 0.9rem; color: #334155; margin-bottom: 6px; }
        .form-group .hint { font-size: 0.8rem; color: #94a3b8; margin-top: 4px; }
        .form-control { width: 100%; padding: 12px 16px; border: 2px solid #e2e8f0; border-radius: 12px; font-size: 0.95rem; outline: none; transition: all 0.2s; }
        .form-control:focus { border-color: #3b82f6; box-shadow: 0 0 0 3px rgba(59,130,246,0.15); }
        .btn { width: 100%; padding: 14px; background: linear-gradient(135deg, #3b82f6, #8b5cf6); color: white; border: none; border-radius: 12px; font-size: 1rem; font-weight: 600; cursor: pointer; transition: all 0.2s; }
        .btn:hover { transform: translateY(-1px); box-shadow: 0 8px 20px rgba(59,130,246,0.3); }
        .footer { text-align: center; margin-top: 20px; font-size: 0.85rem; color: #94a3b8; }
        .footer a { color: #3b82f6; text-decoration: none; }
        .footer a:hover { text-decoration: underline; }
        @media (max-width: 600px) {
            .card { padding: 28px 20px; border-radius: 18px; }
            h1 { font-size: 1.2rem; }
            .form-control { padding: 11px 14px; font-size: 0.9rem; }
            .btn { padding: 13px 18px; font-size: 0.95rem; }
        }
        .footer-links { display: flex; justify-content: center; gap: 16px; margin-top: 12px; }
    </style>
</head>
<body>
    <div class="card">
        <div class="logo">
            <div class="icon">🔐</div>
            <h1>后台管理登录</h1>
        </div>
        <?php if ($error): ?><div class="error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
        <?php if ($success): ?><div class="success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
        <form method="POST">
            <?= csrfField() ?>
            <div class="form-group">
                <label>用户名或邮箱</label>
                <input type="text" name="username" class="form-control" placeholder="输入用户名或邮箱" required autofocus>
            </div>
            <div class="form-group">
                <label>密码</label>
                <input type="password" name="password" class="form-control" placeholder="请输入密码" required>
                <div class="hint" style="text-align:right;margin-top:6px;"><a href="/reset.php">忘记密码？</a></div>
            </div>
            <button type="submit" class="btn">登 录</button>
        </form>
        <div class="footer">
            <div class="footer-links">
                <a href="/">← 返回前台</a>
                <a href="/register.php">📧 邮箱注册</a>
            </div>
        </div>
    </div>
</body>
</html>
