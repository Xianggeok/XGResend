<?php
/**
 * 安装向导 — 仅创建管理员，不再配置全局 API Key
 */
header('Content-Type: text/html; charset=utf-8');

require_once __DIR__ . '/includes/db.php';

if (isInstalled()) {
    header('Location: /admin/login.php');
    exit;
}

$message = '';
$messageType = '';
$step = isset($_GET['step']) ? (int)$_GET['step'] : 1;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($step === 2) {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $password2 = $_POST['password2'] ?? '';
        $siteName = trim($_POST['site_name'] ?? 'Resend 邮件系统');

        if (empty($username) || empty($password)) {
            $message = '用户名和密码不能为空！';
            $messageType = 'error';
        } elseif (strlen($username) < 3) {
            $message = '用户名至少 3 个字符！';
            $messageType = 'error';
        } elseif (strlen($password) < 6) {
            $message = '密码至少 6 个字符！';
            $messageType = 'error';
        } elseif ($password !== $password2) {
            $message = '两次输入的密码不一致！';
            $messageType = 'error';
        } else {
            try {
                $dbPath = getDbPath();
                $db = initDatabase($dbPath);

                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $db->prepare('INSERT INTO admins (username, password, role) VALUES (?, ?, ?)');
                $stmt->execute([$username, $hash, 'admin']);

                $db->prepare('INSERT INTO settings (key, value) VALUES (?, ?)')->execute(['site_name', $siteName]);
                $db->prepare('INSERT INTO settings (key, value) VALUES (?, ?)')->execute(['installed_at', date('Y-m-d H:i:s')]);

                file_put_contents(__DIR__ . '/config.php', "<?php\n// 安装时间: " . date('Y-m-d H:i:s') . "\n");

                header('Location: /setup.php?step=3');
                exit;
            } catch (Exception $e) {
                $message = '安装失败：' . $e->getMessage();
                $messageType = 'error';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>安装向导</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; }
        body { min-height: 100vh; background: linear-gradient(135deg, #0f172a 0%, #1e293b 50%, #334155 100%); display: flex; align-items: center; justify-content: center; padding: 20px; }
        .card { max-width: 520px; width: 100%; background: rgba(255,255,255,0.95); backdrop-filter: blur(20px); border-radius: 24px; padding: 40px; box-shadow: 0 25px 50px rgba(0,0,0,0.3); }
        .logo { text-align: center; margin-bottom: 32px; }
        .logo .icon { width: 64px; height: 64px; background: linear-gradient(135deg, #3b82f6, #8b5cf6); border-radius: 16px; display: inline-flex; align-items: center; justify-content: center; font-size: 28px; color: white; margin-bottom: 12px; }
        h1 { font-size: 1.6rem; color: #1e293b; text-align: center; margin-bottom: 6px; }
        .subtitle { color: #64748b; text-align: center; font-size: 0.9rem; margin-bottom: 28px; }
        .steps { display: flex; justify-content: center; gap: 8px; margin-bottom: 28px; }
        .step-dot { width: 32px; height: 4px; border-radius: 2px; background: #e2e8f0; transition: background 0.3s; }
        .step-dot.active { background: #3b82f6; }
        .step-dot.done { background: #22c55e; }
        .message { padding: 12px 16px; border-radius: 12px; margin-bottom: 20px; font-size: 0.9rem; font-weight: 500; }
        .message.error { background: #fef2f2; color: #dc2626; border: 1px solid #fecaca; }
        .message.success { background: #f0fdf4; color: #16a34a; border: 1px solid #bbf7d0; }
        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; font-weight: 600; font-size: 0.9rem; color: #334155; margin-bottom: 6px; }
        .form-group .hint { font-size: 0.8rem; color: #94a3b8; margin-top: 4px; }
        .form-control { width: 100%; padding: 12px 16px; border: 2px solid #e2e8f0; border-radius: 12px; font-size: 0.95rem; outline: none; transition: all 0.2s; background: white; }
        .form-control:focus { border-color: #3b82f6; box-shadow: 0 0 0 3px rgba(59,130,246,0.15); }
        .btn { width: 100%; padding: 14px; background: linear-gradient(135deg, #3b82f6, #8b5cf6); color: white; border: none; border-radius: 12px; font-size: 1rem; font-weight: 600; cursor: pointer; transition: all 0.2s; margin-top: 8px; }
        .btn:hover { transform: translateY(-1px); box-shadow: 0 8px 20px rgba(59,130,246,0.3); }
        .done-box { text-align: center; }
        .done-box .check { width: 80px; height: 80px; background: linear-gradient(135deg, #22c55e, #16a34a); border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: 36px; color: white; margin-bottom: 20px; }
        .done-box h2 { font-size: 1.4rem; color: #1e293b; margin-bottom: 8px; }
        .done-box p { color: #64748b; margin-bottom: 24px; line-height: 1.6; }
        .btn-group { display: flex; gap: 12px; }
        .btn-group .btn { flex: 1; }
        .btn-outline { background: white; color: #3b82f6; border: 2px solid #3b82f6; }
        .btn-outline:hover { background: #eff6ff; }
    </style>
</head>
<body>
    <div class="card">
        <div class="logo">
            <div class="icon">📧</div>
            <h1>系统安装向导</h1>
            <div class="subtitle">完成以下步骤来初始化你的邮件系统</div>
        </div>

        <div class="steps">
            <div class="step-dot <?= $step >= 1 ? ($step > 1 ? 'done' : 'active') : '' ?>"></div>
            <div class="step-dot <?= $step >= 2 ? ($step > 2 ? 'done' : 'active') : '' ?>"></div>
            <div class="step-dot <?= $step >= 3 ? 'done' : '' ?>"></div>
        </div>

        <?php if ($message): ?>
            <div class="message <?= $messageType ?>"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <?php if ($step === 1): ?>
            <div style="margin-bottom: 24px;">
                <?php
                $checks = [
                    ['PHP 版本 >= 7.4', version_compare(PHP_VERSION, '7.4.0', '>=')],
                    ['PDO SQLite 扩展', extension_loaded('pdo_sqlite')],
                    ['OpenSSL 扩展', extension_loaded('openssl')],
                    ['Session 支持', extension_loaded('session')],
                    ['JSON 支持', extension_loaded('json')],
                    ['data 目录可写', is_writable(__DIR__ . '/data')],
                ];
                $allOk = true;
                foreach ($checks as [$name, $ok]):
                    if (!$ok) $allOk = false;
                ?>
                <div style="display:flex;align-items:center;gap:10px;padding:10px 0;border-bottom:1px solid #f1f5f9;">
                    <span style="font-size:1.2rem;"><?= $ok ? '✅' : '❌' ?></span>
                    <span style="color:<?= $ok ? '#1e293b' : '#dc2626' ?>;"><?= $name ?></span>
                    <span style="margin-left:auto;font-size:0.8rem;color:#94a3b8;"><?= $ok ? '通过' : '未通过' ?></span>
                </div>
                <?php endforeach; ?>
            </div>
            <?php if ($allOk): ?>
                <a href="/setup.php?step=2" class="btn" style="display:block;text-align:center;text-decoration:none;">下一步 — 创建管理员 →</a>
            <?php else: ?>
                <div class="message error">请先解决以上环境问题再继续安装</div>
            <?php endif; ?>

        <?php elseif ($step === 2): ?>
            <form method="POST" action="/setup.php?step=2">
                <div class="form-group">
                    <label>站点名称</label>
                    <input type="text" name="site_name" class="form-control" value="Resend 邮件系统" placeholder="给你的系统起个名字">
                </div>
                <div class="form-group">
                    <label>管理员用户名 <span style="color:#dc2626">*</span></label>
                    <input type="text" name="username" class="form-control" placeholder="至少 3 个字符" required minlength="3">
                    <div class="hint">用于登录后台的用户名</div>
                </div>
                <div class="form-group">
                    <label>管理员密码 <span style="color:#dc2626">*</span></label>
                    <input type="password" name="password" class="form-control" placeholder="至少 6 个字符" required minlength="6">
                    <div class="hint">同时作为 API Key 的加密密钥，请妥善保管</div>
                </div>
                <div class="form-group">
                    <label>确认密码 <span style="color:#dc2626">*</span></label>
                    <input type="password" name="password2" class="form-control" placeholder="再次输入密码" required>
                </div>
                <button type="submit" class="btn">🎉 完成安装</button>
            </form>

        <?php elseif ($step === 3): ?>
            <div class="done-box">
                <div class="check">✓</div>
                <h2>安装成功！</h2>
                <p>管理员账号已创建。<br>登录后请在 <strong>设置</strong> 中配置你的 Resend API Key。</p>
                <div class="btn-group">
                    <a href="/" class="btn btn-outline" style="text-decoration:none;">访问前台</a>
                    <a href="/admin/login.php" class="btn" style="text-decoration:none;">登录后台</a>
                </div>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>
