<?php
/**
 * 注册页
 * step=1: 邮箱验证（默认）
 * step=2: 设置用户名和密码（验证通过后跳转）
 */
header('Content-Type: text/html; charset=utf-8');
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/mail.php';

if (!isInstalled()) { header('Location: /setup.php'); exit; }
if (isLoggedIn()) { header('Location: /admin/'); exit; }

$siteName = getSetting('site_name', '邮件系统');
$step = isset($_GET['step']) ? (int)$_GET['step'] : 1;

// 检查验证码配置
if (!isVerifyMailConfigured()) {
    echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>注册</title>
    <style>*{margin:0;padding:0;box-sizing:border-box;font-family:system-ui,sans-serif;}
    body{min-height:100vh;background:linear-gradient(135deg,#0f172a,#1e293b,#334155);display:flex;align-items:center;justify-content:center;padding:20px;}
    .card{max-width:400px;background:rgba(255,255,255,0.95);border-radius:24px;padding:40px;text-align:center;box-shadow:0 25px 50px rgba(0,0,0,0.3);}
    h2{color:#1e293b;margin-bottom:12px;} p{color:#64748b;margin-bottom:20px;}
    a{color:#3b82f6;text-decoration:none;font-weight:600;}</style></head>
    <body><div class="card">
    <h2>📧 暂未开放注册</h2>
    <p>管理员尚未配置邮箱验证码服务，请联系管理员开启注册功能。</p>
    <a href="/admin/login.php">← 返回登录</a>
    </div></body></html>';
    exit;
}

// ===== 第二步：检查 session 中的验证状态 =====
if ($step === 2) {
    $verifiedEmail = $_SESSION['verified_email'] ?? null;
    $verifiedAt = $_SESSION['verified_at'] ?? 0;

    // 验证状态不存在或超过 10 分钟
    if (!$verifiedEmail || (time() - $verifiedAt) > 600) {
        header('Location: /register.php');
        exit;
    }

    // 检查是否已注册（防重复提交）
    if (isEmailRegistered($verifiedEmail)) {
        unset($_SESSION['verified_email'], $_SESSION['verified_at']);
        header('Location: /admin/login.php?registered=1');
        exit;
    }

    $message = '';
    $messageType = '';

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        requireCsrf(); // CSRF 验证
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $password2 = $_POST['password2'] ?? '';

        if (empty($username) || empty($password)) {
            $message = '用户名和密码不能为空'; $messageType = 'error';
        } elseif (strlen($username) < 3) {
            $message = '用户名至少 3 个字符'; $messageType = 'error';
        } elseif (strlen($password) < 6) {
            $message = '密码至少 6 个字符'; $messageType = 'error';
        } elseif ($password !== $password2) {
            $message = '两次输入的密码不一致'; $messageType = 'error';
        } else {
            $db = getDB();
            $hash = password_hash($password, PASSWORD_DEFAULT);
            try {
                $stmt = $db->prepare('INSERT INTO admins (username, email, password, role) VALUES (?, ?, ?, ?)');
                $stmt->execute([$username, $verifiedEmail, $hash, 'user']);
                // 清除验证状态
                unset($_SESSION['verified_email'], $_SESSION['verified_at']);
                header('Location: /admin/login.php?registered=1');
                exit;
            } catch (Exception $e) {
                $message = strpos($e->getMessage(), 'username') !== false ? '用户名已被占用' : '注册失败';
                $messageType = 'error';
            }
        }
    }
    ?>
    <!DOCTYPE html>
    <html lang="zh-CN">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>注册 — 设置账号</title>
        <style>
            * { margin: 0; padding: 0; box-sizing: border-box; font-family: system-ui, -apple-system, sans-serif; }
            body { min-height: 100vh; background: linear-gradient(135deg, #0f172a 0%, #1e293b 50%, #334155 100%); display: flex; align-items: center; justify-content: center; padding: 20px; }
            .card { max-width: 440px; width: 100%; background: rgba(255,255,255,0.95); border-radius: 24px; padding: 40px; box-shadow: 0 25px 50px rgba(0,0,0,0.3); }
            .logo { text-align: center; margin-bottom: 28px; }
            .logo .icon { width: 56px; height: 56px; background: linear-gradient(135deg, #22c55e, #16a34a); border-radius: 14px; display: inline-flex; align-items: center; justify-content: center; font-size: 24px; color: white; margin-bottom: 12px; }
            h1 { font-size: 1.4rem; color: #1e293b; }
            .error { background: #fef2f2; color: #dc2626; border: 1px solid #fecaca; padding: 10px 14px; border-radius: 10px; font-size: 0.9rem; margin-bottom: 16px; }
            .success { background: #f0fdf4; color: #16a34a; border: 1px solid #bbf7d0; padding: 10px 14px; border-radius: 10px; font-size: 0.9rem; margin-bottom: 16px; display: flex; align-items: center; gap: 8px; }
            .form-group { margin-bottom: 16px; }
            .form-group label { display: block; font-weight: 600; font-size: 0.9rem; color: #334155; margin-bottom: 6px; }
            .form-control { width: 100%; padding: 12px 16px; border: 2px solid #e2e8f0; border-radius: 12px; font-size: 0.95rem; outline: none; transition: all 0.2s; }
            .form-control:focus { border-color: #3b82f6; box-shadow: 0 0 0 3px rgba(59,130,246,0.15); }
            .btn { width: 100%; padding: 14px; background: linear-gradient(135deg, #22c55e, #16a34a); color: white; border: none; border-radius: 12px; font-size: 1rem; font-weight: 600; cursor: pointer; transition: all 0.2s; }
            .btn:hover { transform: translateY(-1px); box-shadow: 0 8px 20px rgba(34,197,94,0.3); }
            .hint { font-size: 0.8rem; color: #94a3b8; margin-top: 4px; }
            .footer { text-align: center; margin-top: 20px; font-size: 0.85rem; color: #94a3b8; }
            .footer a { color: #3b82f6; text-decoration: none; }
            @media (max-width: 600px) {
                .card { padding: 24px 18px; border-radius: 18px; }
                h1 { font-size: 1.2rem; }
                .form-control { padding: 11px 14px; font-size: 0.9rem; }
                .btn { padding: 13px 18px; font-size: 0.95rem; }
                .btn-code { padding: 11px 14px; font-size: 0.85rem; min-width: 100px; }
            }
            .step-bar { display: flex; justify-content: center; gap: 8px; margin-bottom: 24px; }
            .step-dot { width: 32px; height: 4px; border-radius: 2px; background: #e2e8f0; }
            .step-dot.done { background: #22c55e; }
            .step-dot.active { background: #3b82f6; }
        </style>
    </head>
    <body>
        <div class="card">
            <div class="logo">
                <div class="icon">👤</div>
                <h1>设置账号信息</h1>
            </div>
            <div class="step-bar">
                <div class="step-dot done"></div>
                <div class="step-dot active"></div>
            </div>

            <div class="success">✅ 邮箱 <?= htmlspecialchars($verifiedEmail) ?> 已验证</div>

            <?php if ($message): ?><div class="<?= $messageType ?>"><?= htmlspecialchars($message) ?></div><?php endif; ?>

            <form method="POST">
                <?= csrfField() ?>
                <div class="form-group">
                    <label>👤 用户名</label>
                    <input type="text" name="username" class="form-control" placeholder="至少 3 个字符" required minlength="3" autofocus value="<?= htmlspecialchars($username ?? '') ?>">
                    <div class="hint">用于登录后台</div>
                </div>
                <div class="form-group">
                    <label>🔒 密码</label>
                    <input type="password" name="password" class="form-control" placeholder="至少 6 个字符" required minlength="6">
                    <div class="hint">同时用于加密你的 API Key</div>
                </div>
                <div class="form-group">
                    <label>🔒 确认密码</label>
                    <input type="password" name="password2" class="form-control" placeholder="再次输入密码" required>
                </div>
                <button type="submit" class="btn">🎉 完成注册</button>
            </form>
        </div>
    </body>
    </html>
    <?php
    exit;
}

// ===== 第一步：邮箱验证 =====
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>注册 — 邮箱验证</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: system-ui, -apple-system, sans-serif; }
        body { min-height: 100vh; background: linear-gradient(135deg, #0f172a 0%, #1e293b 50%, #334155 100%); display: flex; align-items: center; justify-content: center; padding: 20px; }
        .card { max-width: 440px; width: 100%; background: rgba(255,255,255,0.95); border-radius: 24px; padding: 40px; box-shadow: 0 25px 50px rgba(0,0,0,0.3); }
        .logo { text-align: center; margin-bottom: 28px; }
        .logo .icon { width: 56px; height: 56px; background: linear-gradient(135deg, #3b82f6, #8b5cf6); border-radius: 14px; display: inline-flex; align-items: center; justify-content: center; font-size: 24px; color: white; margin-bottom: 12px; }
        h1 { font-size: 1.4rem; color: #1e293b; }
        .error { background: #fef2f2; color: #dc2626; border: 1px solid #fecaca; padding: 10px 14px; border-radius: 10px; font-size: 0.9rem; margin-bottom: 16px; }
        .form-group { margin-bottom: 16px; }
        .form-group label { display: block; font-weight: 600; font-size: 0.9rem; color: #334155; margin-bottom: 6px; }
        .form-control { width: 100%; padding: 12px 16px; border: 2px solid #e2e8f0; border-radius: 12px; font-size: 0.95rem; outline: none; transition: all 0.2s; }
        .form-control:focus { border-color: #3b82f6; box-shadow: 0 0 0 3px rgba(59,130,246,0.15); }
        .input-row { display: flex; gap: 10px; }
        .input-row .form-control { flex: 1; }
        .btn { width: 100%; padding: 14px; background: linear-gradient(135deg, #3b82f6, #8b5cf6); color: white; border: none; border-radius: 12px; font-size: 1rem; font-weight: 600; cursor: pointer; transition: all 0.2s; }
        .btn:hover { transform: translateY(-1px); box-shadow: 0 8px 20px rgba(59,130,246,0.3); }
        .btn:disabled { opacity: 0.6; cursor: not-allowed; transform: none; }
        .btn-code { padding: 12px 20px; background: #3b82f6; color: white; border: none; border-radius: 12px; font-size: 0.9rem; font-weight: 600; cursor: pointer; white-space: nowrap; min-width: 120px; }
        .btn-code:disabled { background: #94a3b8; cursor: not-allowed; }
        .hint { font-size: 0.8rem; color: #94a3b8; margin-top: 4px; }
        .footer { text-align: center; margin-top: 20px; font-size: 0.85rem; color: #94a3b8; }
        .footer a { color: #3b82f6; text-decoration: none; }
        @media (max-width: 600px) {
            .card { padding: 24px 18px; border-radius: 18px; }
            h1 { font-size: 1.2rem; }
            .form-control { padding: 11px 14px; font-size: 0.9rem; }
            .btn { padding: 13px 18px; font-size: 0.95rem; }
        }
        .step-bar { display: flex; justify-content: center; gap: 8px; margin-bottom: 24px; }
        .step-dot { width: 32px; height: 4px; border-radius: 2px; background: #e2e8f0; }
        .step-dot.active { background: #3b82f6; }
    </style>
</head>
<body>
    <div class="card">
        <div class="logo">
            <div class="icon">📧</div>
            <h1>注册账号</h1>
        </div>
        <div class="step-bar">
            <div class="step-dot active"></div>
            <div class="step-dot"></div>
        </div>

        <div id="msg" style="display:none" class="error"></div>

        <div class="form-group">
            <label>📧 邮箱地址</label>
            <input type="email" id="emailInput" class="form-control" placeholder="you@example.com" required>
            <div class="hint" id="emailHint">注册后可用于登录</div>
        </div>

        <div class="form-group">
            <label>🔢 验证码</label>
            <div class="input-row">
                <input type="text" id="codeInput" class="form-control" placeholder="6 位数字" maxlength="6">
                <button type="button" class="btn-code" id="sendBtn" onclick="sendCode()">获取验证码</button>
            </div>
            <div class="hint" id="codeHint">请输入邮箱收到的验证码</div>
        </div>

        <button type="button" class="btn" id="nextBtn" onclick="verifyAndNext()">下一步 — 设置账号 →</button>

        <div class="footer">已有账号？<a href="/admin/login.php">去登录</a></div>
    </div>

    <script>
        function showError(msg) {
            const el = document.getElementById('msg');
            el.textContent = msg; el.style.display = 'block';
        }
        function hideError() {
            document.getElementById('msg').style.display = 'none';
        }
        function sendCode() {
            const email = document.getElementById('emailInput').value.trim();
            const btn = document.getElementById('sendBtn');
            const hint = document.getElementById('emailHint');
            hideError();
            if (!email || !email.includes('@')) { hint.textContent = '❌ 请输入有效邮箱'; hint.style.color = '#dc2626'; return; }
            btn.disabled = true; btn.textContent = '发送中...'; hint.textContent = '正在发送...'; hint.style.color = '#3b82f6';
            fetch('/includes/verify.php', { method: 'POST', headers: {'Content-Type': 'application/x-www-form-urlencoded'}, body: 'action=send&email=' + encodeURIComponent(email) })
            .then(r => r.json()).then(data => {
                if (data.ok) {
                    hint.textContent = '✅ ' + data.msg; hint.style.color = '#16a34a';
                    let c = 60; btn.textContent = c + 's';
                    const t = setInterval(() => { c--; btn.textContent = c + 's'; if (c <= 0) { clearInterval(t); btn.disabled = false; btn.textContent = '获取验证码'; } }, 1000);
                } else { hint.textContent = '❌ ' + data.msg; hint.style.color = '#dc2626'; btn.disabled = false; btn.textContent = '获取验证码'; }
            }).catch(() => { hint.textContent = '❌ 网络错误'; hint.style.color = '#dc2626'; btn.disabled = false; btn.textContent = '获取验证码'; });
        }
        function verifyAndNext() {
            const email = document.getElementById('emailInput').value.trim();
            const code = document.getElementById('codeInput').value.trim();
            const btn = document.getElementById('nextBtn');
            hideError();
            if (!email || !email.includes('@')) { showError('请输入有效的邮箱地址'); return; }
            if (!code || code.length !== 6) { showError('请输入 6 位验证码'); return; }
            btn.disabled = true; btn.textContent = '验证中...';
            fetch('/includes/verify.php', { method: 'POST', headers: {'Content-Type': 'application/x-www-form-urlencoded'}, body: 'action=verify&email=' + encodeURIComponent(email) + '&code=' + encodeURIComponent(code) })
            .then(r => r.json()).then(data => {
                if (data.ok) {
                    // 验证成功，跳转第二步
                    window.location.href = '/register.php?step=2';
                } else {
                    showError(data.msg);
                    btn.disabled = false; btn.textContent = '下一步 — 设置账号 →';
                }
            }).catch(() => { showError('网络错误，请重试'); btn.disabled = false; btn.textContent = '下一步 — 设置账号 →'; });
        }
        document.getElementById('codeInput').addEventListener('keydown', function(e) { if (e.key === 'Enter') verifyAndNext(); });
    </script>
</body>
</html>
