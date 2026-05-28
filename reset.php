<?php
/**
 * 忘记密码 — 通过邮箱验证码重置密码
 * step=1: 输入邮箱（默认）
 * step=2: 输入验证码
 * step=3: 设置新密码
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
    echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>重置密码</title>
    <style>*{margin:0;padding:0;box-sizing:border-box;font-family:system-ui,sans-serif;}
    body{min-height:100vh;background:linear-gradient(135deg,#0f172a,#1e293b,#334155);display:flex;align-items:center;justify-content:center;padding:20px;}
    .card{max-width:400px;background:rgba(255,255,255,0.95);border-radius:24px;padding:40px;text-align:center;box-shadow:0 25px 50px rgba(0,0,0,0.3);}
    h2{color:#1e293b;margin-bottom:12px;} p{color:#64748b;margin-bottom:20px;}
    a{color:#3b82f6;text-decoration:none;font-weight:600;}</style></head>
    <body><div class="card">
    <h2>📧 验证码服务未配置</h2>
    <p>管理员尚未配置邮箱验证码服务，请联系管理员。</p>
    <a href="/admin/login.php">← 返回登录</a>
    </div></body></html>';
    exit;
}

// ===== 第二步：检查 session 中的验证状态 =====
if ($step === 2) {
    $verifiedEmail = $_SESSION['verified_email'] ?? null;
    $verifiedAt = $_SESSION['verified_at'] ?? 0;
    $verifiedMode = $_SESSION['verified_mode'] ?? '';

    if (!$verifiedEmail || (time() - $verifiedAt) > 600 || $verifiedMode !== 'reset') {
        header('Location: /reset.php');
        exit;
    }
}

// ===== 第三步：重置密码 =====
if ($step === 3) {
    $verifiedEmail = $_SESSION['verified_email'] ?? null;
    $verifiedAt = $_SESSION['verified_at'] ?? 0;
    $verifiedMode = $_SESSION['verified_mode'] ?? '';

    if (!$verifiedEmail || (time() - $verifiedAt) > 600 || $verifiedMode !== 'reset') {
        header('Location: /reset.php');
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        requireCsrf(); // CSRF 验证
        $newPwd = $_POST['new_password'] ?? '';
        $newPwd2 = $_POST['new_password2'] ?? '';

        if (strlen($newPwd) < 6) {
            $error = '密码至少 6 个字符';
        } elseif ($newPwd !== $newPwd2) {
            $error = '两次密码不一致';
        } else {
            $db = getDB();
            $hash = password_hash($newPwd, PASSWORD_DEFAULT);
            // 更新密码，清除加密的 API Key（旧密码丢失无法解密）
            $db->prepare('UPDATE admins SET password = ?, encrypted_key = NULL, key_salt = NULL, key_iv = NULL WHERE email = ?')
               ->execute([$hash, $verifiedEmail]);

            // 清除验证 session
            unset($_SESSION['verified_email'], $_SESSION['verified_at'], $_SESSION['verified_mode']);

            header('Location: /admin/login.php?reset=1');
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>重置密码 — <?= htmlspecialchars($siteName) ?></title>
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
        .btn:disabled { opacity: 0.6; cursor: not-allowed; transform: none; box-shadow: none; }
        .footer { text-align: center; margin-top: 20px; font-size: 0.85rem; color: #94a3b8; }
        .footer a { color: #3b82f6; text-decoration: none; }
        .footer a:hover { text-decoration: underline; }
        @media (max-width: 600px) {
            .card { padding: 28px 20px; border-radius: 18px; }
            h1 { font-size: 1.2rem; }
            .form-control { padding: 11px 14px; font-size: 0.9rem; }
            .btn { padding: 13px 18px; font-size: 0.95rem; }
        }
    </style>
</head>
<body>
    <div class="card">
        <div class="logo">
            <div class="icon">🔑</div>
            <h1>重置密码</h1>
        </div>

        <?php if ($step === 1): ?>
            <!-- 第一步：输入邮箱 -->
            <?php if (!empty($error)): ?><div class="error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
            <form method="POST" id="emailForm">
            <?= csrfField() ?>
                <div class="form-group">
                    <label>注册邮箱</label>
                    <input type="email" name="email" id="resetEmail" class="form-control" placeholder="输入注册时的邮箱" required autofocus>
                </div>
                <div class="form-group">
                    <label>验证码</label>
                    <div style="display:flex;gap:10px;">
                        <input type="text" name="code" class="form-control" placeholder="6位验证码" required maxlength="6" pattern="\d{6}" style="flex:1;">
                        <button type="button" id="sendBtn" class="btn" style="width:auto;padding:12px 18px;white-space:nowrap;" onclick="sendCode()">发送验证码</button>
                    </div>
                </div>
                <div id="msg" style="margin-bottom:16px;font-size:0.85rem;"></div>
                <button type="submit" class="btn">验证</button>
            </form>
            <div class="footer">
                <a href="/admin/login.php">← 返回登录</a>
            </div>

            <script>
            function sendCode() {
                const email = document.getElementById('resetEmail').value.trim();
                if (!email) { alert('请先输入邮箱'); return; }
                const btn = document.getElementById('sendBtn');
                const msg = document.getElementById('msg');
                btn.disabled = true;
                btn.textContent = '发送中...';

                fetch('/includes/verify.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                    body: 'action=send&email=' + encodeURIComponent(email) + '&mode=reset'
                })
                .then(r => r.json())
                .then(d => {
                    msg.style.color = d.ok ? '#16a34a' : '#dc2626';
                    msg.textContent = d.msg;
                    if (d.ok) {
                        let s = 60;
                        const iv = setInterval(() => {
                            btn.textContent = s + 's';
                            if (--s < 0) { clearInterval(iv); btn.textContent = '发送验证码'; btn.disabled = false; }
                        }, 1000);
                    } else {
                        btn.textContent = '发送验证码';
                        btn.disabled = false;
                    }
                })
                .catch(() => {
                    msg.style.color = '#dc2626';
                    msg.textContent = '网络错误，请重试';
                    btn.textContent = '发送验证码';
                    btn.disabled = false;
                });
            }

            document.getElementById('emailForm').addEventListener('submit', function(e) {
                e.preventDefault();
                const email = document.getElementById('resetEmail').value.trim();
                const code = this.querySelector('[name="code"]').value.trim();
                const msg = document.getElementById('msg');

                fetch('/includes/verify.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                    body: 'action=verify&email=' + encodeURIComponent(email) + '&code=' + encodeURIComponent(code) + '&mode=reset'
                })
                .then(r => r.json())
                .then(d => {
                    if (d.ok) {
                        window.location.href = '/reset.php?step=3';
                    } else {
                        msg.style.color = '#dc2626';
                        msg.textContent = d.msg;
                    }
                })
                .catch(() => {
                    msg.style.color = '#dc2626';
                    msg.textContent = '网络错误，请重试';
                });
            });
            </script>

        <?php elseif ($step === 3): ?>
            <!-- 第三步：设置新密码 -->
            <?php if (!empty($error)): ?><div class="error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
            <p style="color:#64748b;font-size:0.9rem;margin-bottom:20px;">为 <strong><?= htmlspecialchars($verifiedEmail) ?></strong> 设置新密码</p>
            <form method="POST">
                <?= csrfField() ?>
                <div class="form-group">
                    <label>新密码</label>
                    <input type="password" name="new_password" class="form-control" placeholder="至少 6 个字符" required minlength="6" autofocus>
                </div>
                <div class="form-group">
                    <label>确认新密码</label>
                    <input type="password" name="new_password2" class="form-control" placeholder="再次输入密码" required>
                    <div class="hint">重置后需重新设置 API Key（旧密码丢失无法解密）</div>
                </div>
                <button type="submit" class="btn">重置密码</button>
            </form>
            <div class="footer">
                <a href="/admin/login.php">← 返回登录</a>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>
