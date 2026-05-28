<?php
/**
 * 后台设置 — 个人设置 + 管理员配置
 */
header('Content-Type: text/html; charset=utf-8');
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/mail.php';

if (!isInstalled()) { header('Location: /setup.php'); exit; }
requireLogin();

$db = getDB();
$admin = getAdminUser();
$userId = $_SESSION['admin_id'];
$isAdmin = ($admin['role'] === 'admin');
$siteName = getSetting('site_name', '邮件系统');
$hasKey = hasUserApiKey($userId);

$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isAdmin()) {
    requireCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'footer') {
        setSetting('footer_html', $_POST['footer_html'] ?? '');
        $success = '底部显示已保存';
    }

    if ($action === 'api_save') {
        $apiKey = trim($_POST['api_key'] ?? '');
        if (!empty($apiKey) && preg_match('/^[·•.]+$/', $apiKey)) {
            $apiKey = '';
        }
        if (empty($apiKey)) {
            $message = '请输入 API Key'; $messageType = 'error';
        } else {
            $password = $_SESSION['_login_password'] ?? '';
            if (empty($password)) {
                $message = '会话已过期，请重新登录'; $messageType = 'error';
            } else {
                saveUserApiKey($userId, $apiKey, $password);
                $hasKey = true;
                unset($_SESSION['_decrypted_api_key']);
                $message = 'API Key 已加密保存'; $messageType = 'success';
            }
        }
    } elseif ($action === 'api_delete') {
        deleteUserApiKey($userId);
        $hasKey = false;
        $message = 'API Key 已删除'; $messageType = 'success';
    } elseif ($action === 'password') {
        $oldPwd = $_POST['old_password'] ?? '';
        $newPwd = $_POST['new_password'] ?? '';
        $newPwd2 = $_POST['new_password2'] ?? '';
        if (empty($oldPwd) || empty($newPwd)) {
            $message = '请填写所有密码字段'; $messageType = 'error';
        } elseif (strlen($newPwd) < 6) {
            $message = '新密码至少 6 个字符'; $messageType = 'error';
        } elseif ($newPwd !== $newPwd2) {
            $message = '两次输入的新密码不一致'; $messageType = 'error';
        } else {
            $stmt = $db->prepare('SELECT password FROM admins WHERE id = ?');
            $stmt->execute([$userId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!password_verify($oldPwd, $row['password'])) {
                $message = '当前密码错误'; $messageType = 'error';
            } else {
                if ($hasKey) {
                    reEncryptApiKey($userId, $oldPwd, $newPwd);
                }
                $hash = password_hash($newPwd, PASSWORD_DEFAULT);
                $db->prepare('UPDATE admins SET password = ? WHERE id = ?')->execute([$hash, $userId]);
                $_SESSION['_login_password'] = $newPwd;
                $_SESSION['_login_password_time'] = time();
                $message = '密码已修改' . ($hasKey ? '，API Key 已重新加密' : ''); $messageType = 'success';
            }
        }
    }
    elseif ($action === 'site' && $isAdmin) {
        $newName = trim($_POST['site_name'] ?? '');
        if (!empty($newName)) {
            setSetting('site_name', $newName);
            $siteName = $newName;
            $message = '站点名称已更新'; $messageType = 'success';
        }
    }
    elseif ($action === 'footer' && $isAdmin) {
        setSetting('footer_html', $_POST['footer_html'] ?? '');
        $message = '页脚内容已保存'; $messageType = 'success';
    }
    elseif ($action === 'verify_mail' && $isAdmin) {
        $vk = trim($_POST['verify_api_key'] ?? '');
        $ve = trim($_POST['verify_from_email'] ?? '');
        $vn = trim($_POST['verify_from_name'] ?? '');
        $ven = isset($_POST['verify_enabled']) ? '1' : '0';
        setSetting('verify_api_key', $vk);
        setSetting('verify_from_email', $ve);
        setSetting('verify_from_name', $vn);
        setSetting('verify_enabled', $ven);
        $message = '验证码邮件配置已保存'; $messageType = 'success';
    }
    elseif ($action === 'banned_words' && $isAdmin) {
        $words = trim($_POST['banned_words'] ?? '');
        setSetting('banned_words', $words);
        $count = count(getBannedWords());
        $message = '违禁词已保存（共 ' . $count . ' 个）'; $messageType = 'success';
    }
    elseif ($action === 'cron_settings' && $isAdmin) {
        $token = trim($_POST['cron_token'] ?? '');
        setSetting('cron_token', $token);
        $message = $token ? 'Cron Token 已保存' : 'Cron Token 已清空（仅 CLI 可调用）';
        $messageType = 'success';
    }
    elseif ($action === 'add_user' && $isAdmin) {
        $newUser = trim($_POST['new_username'] ?? '');
        $newEmail = trim($_POST['new_email'] ?? '');
        $newPwd = $_POST['new_password'] ?? '';
        $newRole = $_POST['new_role'] ?? 'user';
        if (empty($newUser) || empty($newPwd)) {
            $message = '用户名和密码不能为空'; $messageType = 'error';
        } elseif (strlen($newUser) < 3) {
            $message = '用户名至少 3 个字符'; $messageType = 'error';
        } elseif (strlen($newPwd) < 6) {
            $message = '密码至少 6 个字符'; $messageType = 'error';
        } elseif (!in_array($newRole, ['admin', 'user'])) {
            $message = '无效的角色'; $messageType = 'error';
        } else {
            try {
                $hash = password_hash($newPwd, PASSWORD_DEFAULT);
                $stmt = $db->prepare('INSERT INTO admins (username, email, password, role) VALUES (?, ?, ?, ?)');
                $stmt->execute([$newUser, $newEmail ?: null, $hash, $newRole]);
                $message = "用户 $newUser 添加成功"; $messageType = 'success';
            } catch (Exception $e) {
                $message = '添加失败：' . (strpos($e->getMessage(), 'username') !== false ? '用户名已存在' : (strpos($e->getMessage(), 'email') !== false ? '邮箱已被使用' : $e->getMessage()));
                $messageType = 'error';
            }
        }
    }
    elseif ($action === 'toggle_user' && $isAdmin) {
        $uid = (int)($_POST['uid'] ?? 0);
        if ($uid && $uid !== $userId) {
            $db->prepare('UPDATE admins SET enabled = NOT enabled WHERE id = ?')->execute([$uid]);
            $message = '用户状态已更新'; $messageType = 'success';
        }
    }
    elseif ($action === 'delete_user' && $isAdmin) {
        $uid = (int)($_POST['uid'] ?? 0);
        if ($uid && $uid !== $userId) {
            $db->prepare('DELETE FROM admins WHERE id = ?')->execute([$uid]);
            $message = '用户已删除'; $messageType = 'success';
        }
    }
    elseif ($action === 'reset_user_pwd' && $isAdmin) {
        $uid = (int)($_POST['uid'] ?? 0);
        $newPwd = $_POST['reset_password'] ?? '';
        if ($uid && strlen($newPwd) >= 6) {
            $hash = password_hash($newPwd, PASSWORD_DEFAULT);
            $db->prepare('UPDATE admins SET password = ? WHERE id = ?')->execute([$hash, $uid]);
            $message = '密码已重置'; $messageType = 'success';
        } else {
            $message = '密码至少 6 个字符'; $messageType = 'error';
        }
    }
}

$hasKey = hasUserApiKey($userId);
$allUsers = $isAdmin ? getAllUsers() : [];
$verifyCfg = $isAdmin ? getMailConfig() : [];
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>系统设置 — <?= htmlspecialchars($siteName) ?></title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: system-ui, -apple-system, sans-serif; }
        body { min-height: 100vh; background: #f1f5f9; color: #1e293b; }
        .navbar { background: white; border-bottom: 1px solid #e2e8f0; padding: 0 24px; display: flex; align-items: center; height: 56px; position: sticky; top: 0; z-index: 100; box-shadow: 0 1px 3px rgba(0,0,0,0.05); }
        .nav-brand { font-weight: 700; font-size: 1.1rem; display: flex; align-items: center; gap: 8px; text-decoration: none; color: #1e293b; }
        .nav-brand span { background: linear-gradient(135deg, #3b82f6, #8b5cf6); -webkit-background-clip: text; -webkit-text-fill-color: transparent; }
        .nav-links { display: flex; gap: 4px; margin-left: 32px; }
        .nav-links a { padding: 8px 16px; border-radius: 8px; font-size: 0.9rem; color: #64748b; text-decoration: none; transition: all 0.15s; }
        .nav-links a:hover, .nav-links a.active { background: #f1f5f9; color: #1e293b; }
        .nav-right { margin-left: auto; display: flex; align-items: center; gap: 16px; }
        .nav-right .user { font-size: 0.85rem; color: #64748b; }
        .nav-right .btn-logout { padding: 6px 14px; background: #fee2e2; color: #dc2626; border: none; border-radius: 8px; font-size: 0.85rem; cursor: pointer; text-decoration: none; }
        .container { max-width: 800px; margin: 0 auto; padding: 24px; }
        .page-header { margin-bottom: 24px; }
        .page-header h2 { font-size: 1.5rem; }
        .message { padding: 12px 16px; border-radius: 12px; font-size: 0.9rem; margin-bottom: 20px; font-weight: 500; }
        .message.success { background: #f0fdf4; color: #16a34a; border: 1px solid #bbf7d0; }
        .message.error { background: #fef2f2; color: #dc2626; border: 1px solid #fecaca; }
        .panel { background: white; border-radius: 16px; padding: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.06); border: 1px solid #f1f5f9; margin-bottom: 20px; }
        .panel h3 { font-size: 1.05rem; color: #1e293b; margin-bottom: 16px; display: flex; align-items: center; gap: 8px; }
        .form-group { margin-bottom: 16px; }
        .form-group label { display: block; font-weight: 600; font-size: 0.9rem; color: #334155; margin-bottom: 6px; }
        .form-group .hint { font-size: 0.8rem; color: #94a3b8; margin-top: 4px; }
        .form-control { width: 100%; padding: 11px 14px; border: 2px solid #e2e8f0; border-radius: 10px; font-size: 0.95rem; outline: none; transition: all 0.2s; background: white; }
        .form-control:focus { border-color: #3b82f6; box-shadow: 0 0 0 3px rgba(59,130,246,0.15); }
        select.form-control { appearance: auto; }
        .btn { padding: 10px 24px; background: linear-gradient(135deg, #3b82f6, #8b5cf6); color: white; border: none; border-radius: 10px; font-size: 0.9rem; font-weight: 600; cursor: pointer; transition: all 0.2s; }
        .btn:hover { transform: translateY(-1px); box-shadow: 0 4px 12px rgba(59,130,246,0.3); }
        .btn-danger { background: linear-gradient(135deg, #ef4444, #dc2626); }
        .btn-sm { padding: 6px 14px; font-size: 0.8rem; border-radius: 8px; }
        .btn-outline { background: white; color: #3b82f6; border: 2px solid #3b82f6; }
        .btn-outline:hover { background: #eff6ff; }
        .btn-group { display: flex; gap: 10px; flex-wrap: wrap; }
        .badge { padding: 3px 10px; border-radius: 20px; font-size: 0.75rem; font-weight: 600; }
        .badge.admin { background: #fef3c7; color: #d97706; }
        .badge.user { background: #e0e7ff; color: #4338ca; }
        .badge.active { background: #dcfce7; color: #16a34a; }
        .badge.disabled { background: #fee2e2; color: #dc2626; }
        .security-note { background: #f0f9ff; border: 1px solid #bae6fd; border-radius: 10px; padding: 14px 16px; font-size: 0.85rem; color: #0369a1; margin-bottom: 16px; line-height: 1.6; }
        .info-row { display: flex; justify-content: space-between; align-items: center; padding: 10px 0; border-bottom: 1px solid #f1f5f9; font-size: 0.9rem; }
        .info-row:last-child { border-bottom: none; }
        .info-row .label { color: #64748b; }
        .info-row .value { font-weight: 500; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 10px 12px; text-align: left; font-size: 0.85rem; border-bottom: 1px solid #f1f5f9; }
        th { color: #94a3b8; font-weight: 600; font-size: 0.8rem; text-transform: uppercase; background: #fafbfc; }
        .inline-form { display: inline; }
        .checkbox-label { display: flex; align-items: center; gap: 8px; font-size: 0.9rem; cursor: pointer; }
        .checkbox-label input { width: 18px; height: 18px; }

        /* 用户管理表单对齐 */
        .add-user-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
            margin-bottom: 12px;
        }
        .add-user-grid .form-group { margin-bottom: 0; }
        .add-user-actions {
            display: grid;
            grid-template-columns: 1fr 1fr auto;
            gap: 12px;
            align-items: end;
        }
        .add-user-actions .form-group { margin-bottom: 0; }

        /* 目录导航 */
        .toc { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 24px; }
        .toc a { padding: 6px 14px; background: white; border: 1px solid #e2e8f0; border-radius: 20px; font-size: 0.82rem; color: #64748b; text-decoration: none; transition: all 0.15s; }
        .toc a:hover { border-color: #3b82f6; color: #3b82f6; background: #eff6ff; }

        @media (max-width: 600px) {
            .navbar { padding: 0 12px; height: 48px; }
            .nav-links { display: none; }
            .nav-brand { font-size: 0.95rem; }
            .container { padding: 12px; }
            .page-header h2 { font-size: 1.2rem; }
            .panel { padding: 16px; border-radius: 12px; }
            .panel h3 { font-size: 0.95rem; }
            .form-control { padding: 10px 12px; font-size: 0.9rem; }
            .btn { padding: 10px 18px; font-size: 0.85rem; }
            .info-row { flex-direction: column; align-items: flex-start; gap: 4px; }
            table { font-size: 0.8rem; }
            th, td { padding: 8px 10px; white-space: nowrap; }
            .btn-sm { padding: 4px 10px; font-size: 0.75rem; }
            .security-note { font-size: 0.8rem; padding: 10px 12px; }
            .add-user-grid { grid-template-columns: 1fr; }
            .add-user-actions { grid-template-columns: 1fr 1fr; }
            .toc { gap: 6px; }
            .toc a { font-size: 0.75rem; padding: 5px 10px; }
        }
    </style>
</head>
<body>
    <nav class="navbar">
        <a href="/admin/" class="nav-brand">📧 <span><?= htmlspecialchars($siteName) ?></span></a>
        <div class="nav-links">
            <a href="/admin/">仪表盘</a>
            <a href="/admin/settings.php" class="active">设置</a>
            <a href="/admin/review.php">审核</a>
            <a href="/admin/logs.php">记录</a>
            <a href="/scheduled.php">定时</a>
            <a href="/" target="_blank">前台</a>
        </div>
        <div class="nav-right">
            <span class="user">👤 <?= htmlspecialchars($admin['username']) ?> <?= $isAdmin ? '<span class="badge admin">管理员</span>' : '' ?></span>
            <a href="/admin/logout.php" class="btn-logout">退出</a>
        </div>
    </nav>

    <div class="container">
        <div class="page-header"><h2>⚙️ 系统设置</h2></div>

        <?php if ($message): ?>
            <div class="message <?= $messageType ?>"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <!-- 目录导航 -->
        <div class="toc">
            <a href="#api-key">🔑 API Key</a>
            <a href="#password">🔒 修改密码</a>
            <?php if ($isAdmin): ?>
            <a href="#site">🏠 站点</a>
            <a href="#footer">📎 页脚</a>
            <a href="#verify-mail">📬 验证码</a>
            <a href="#banned-words">🚫 违禁词</a>
            <a href="#cron">⏰ Cron</a>
            <a href="#users">👥 用户管理</a>
            <a href="#system">ℹ️ 系统信息</a>
            <?php endif; ?>
        </div>

        <!-- ====== 个人设置 ====== -->

        <!-- 1. 我的 API Key -->
        <div class="panel" id="api-key">
            <h3>🔑 我的 API Key</h3>
            <div class="security-note">
                🔒 使用你的登录密码通过 AES-256 加密存储，管理员无法查看明文。改密码时自动重新加密。
            </div>
            <div class="info-row" style="margin-bottom:16px;">
                <span class="label">当前状态</span>
                <span class="badge <?= $hasKey ? 'active' : 'disabled' ?>"><?= $hasKey ? '已配置' : '未配置' ?></span>
            </div>
            <form method="POST">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="api_save">
                <div class="form-group">
                    <label><?= $hasKey ? '更换 API Key' : '设置 API Key' ?></label>
                    <input type="password" name="api_key" class="form-control" placeholder="re_xxxxxxxxxxxxx" <?= $hasKey ? '' : 'required' ?>>
                </div>
                <div class="btn-group">
                    <button type="submit" class="btn">💾 <?= $hasKey ? '更新' : '保存' ?></button>
                    <?php if ($hasKey): ?>
                        <button type="submit" class="btn btn-danger" onclick="this.form.elements['action'].value='api_delete';return confirm('确定删除？')">🗑️ 删除</button>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <!-- 2. 修改密码 -->
        <div class="panel" id="password">
            <h3>🔒 修改密码</h3>
            <form method="POST">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="password">
                <div class="form-group"><label>当前密码</label><input type="password" name="old_password" class="form-control" required></div>
                <div class="form-group"><label>新密码</label><input type="password" name="new_password" class="form-control" required minlength="6"><div class="hint">至少 6 个字符</div></div>
                <div class="form-group"><label>确认新密码</label><input type="password" name="new_password2" class="form-control" required></div>
                <button type="submit" class="btn">修改密码</button>
            </form>
        </div>

        <?php if ($isAdmin): ?>

        <!-- ====== 站点配置 ====== -->

        <!-- 3. 站点设置 -->
        <div class="panel" id="site">
            <h3>🏠 站点设置</h3>
            <form method="POST">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="site">
                <div class="form-group"><label>站点名称</label><input type="text" name="site_name" class="form-control" value="<?= htmlspecialchars($siteName) ?>"></div>
                <button type="submit" class="btn">保存</button>
            </form>
        </div>

        <!-- 4. 自定义底部 -->
        <div class="panel" id="footer">
            <h3>📎 自定义底部显示</h3>
            <form method="POST">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="footer">
                <div class="form-group">
                    <label>底部 HTML 内容</label>
                    <textarea name="footer_html" class="form-control" rows="4" placeholder="支持 HTML 代码，留空则不显示"><?= htmlspecialchars(getSetting('footer_html', '')) ?></textarea>
                    <div class="hint">支持 HTML 标签（a, img, div, span 等），留空则页面底部不显示任何额外内容</div>
                </div>
                <button type="submit" class="btn">保存</button>
            </form>
        </div>

        <!-- ====== 邮件与安全 ====== -->

        <!-- 5. 验证码邮件配置 -->
        <div class="panel" id="verify-mail">
            <h3>📬 验证码邮件配置</h3>
            <div class="security-note">
                配置后用户可通过邮箱验证码注册。需要一个 Resend API Key 和已验证的发件域名。
            </div>
            <form method="POST">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="verify_mail">
                <div class="form-group">
                    <label class="checkbox-label">
                        <input type="checkbox" name="verify_enabled" value="1" <?= ($verifyCfg['enabled'] ?? '') === '1' ? 'checked' : '' ?>>
                        启用邮箱注册验证码
                    </label>
                </div>
                <div class="form-group">
                    <label>Resend API Key</label>
                    <input type="password" name="verify_api_key" class="form-control" value="<?= htmlspecialchars($verifyCfg['api_key'] ?? '') ?>" placeholder="re_xxxxxxxxxxxxx">
                </div>
                <div class="form-group">
                    <label>发件邮箱</label>
                    <input type="text" name="verify_from_email" class="form-control" value="<?= htmlspecialchars($verifyCfg['from_email'] ?? '') ?>" placeholder="mail@eley.top">
                    <div class="hint">完整邮箱地址，需在 Resend 中验证该域名。避免使用 noreply@ 前缀</div>
                </div>
                <div class="form-group">
                    <label>发件人名称</label>
                    <input type="text" name="verify_from_name" class="form-control" value="<?= htmlspecialchars($verifyCfg['from_name'] ?? '邮件系统') ?>">
                </div>
                <button type="submit" class="btn">保存配置</button>
            </form>
        </div>

        <!-- 6. 违禁词检测 -->
        <div class="panel" id="banned-words">
            <h3>🚫 违禁词检测</h3>
            <div class="security-note">
                配置违禁词后，发送邮件时会自动检测主题和内容。包含违禁词的邮件将被拦截并记录，管理员可在仪表盘查看。
            </div>
            <form method="POST">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="banned_words">
                <div class="form-group">
                    <label>违禁词列表</label>
                    <textarea name="banned_words" class="form-control" rows="4" placeholder="每行一个词，或用逗号分隔&#10;例如：赌博、代开发票、刷单"><?= htmlspecialchars(getSetting('banned_words', '')) ?></textarea>
                    <div class="hint">支持逗号或换行分隔，不区分大小写</div>
                </div>
                <div class="info-row" style="margin-bottom:16px;">
                    <span class="label">当前违禁词数量</span>
                    <span class="value"><?= count(getBannedWords()) ?> 个</span>
                </div>
                <button type="submit" class="btn">保存</button>
            </form>
        </div>

        <!-- 7. 定时邮件 Cron -->
        <div class="panel" id="cron">
            <h3>⏰ 定时邮件 (Cron)</h3>
            <div class="security-note">
                定时邮件功能需要 cron 脚本定期运行。配置方式：<br>
                <code style="background:#e0f2fe;padding:2px 6px;border-radius:4px;">* * * * * php /path/to/cron.php</code><br>
                或通过 Web 调用：<code style="background:#e0f2fe;padding:2px 6px;border-radius:4px;">https://your-domain.com/cron.php?token=YOUR_TOKEN</code>
            </div>
            <form method="POST">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="cron_settings">
                <div class="form-group">
                    <label>Cron 访问 Token</label>
                    <div style="display:flex;gap:8px;align-items:center;">
                        <input type="text" name="cron_token" class="form-control" value="<?= htmlspecialchars(getSetting('cron_token', '')) ?>" placeholder="留空则禁用 Web Cron 访问" style="flex:1;">
                        <button type="button" class="btn btn-sm btn-outline" onclick="this.form.cron_token.value=Array.from({length:32},()=>Math.random().toString(36)[2]).join('')">🎲 生成</button>
                    </div>
                    <div class="hint">设置 Token 后可通过 Web 定时调用 cron.php。留空则仅允许 CLI 方式调用。</div>
                </div>
                <button type="submit" class="btn">保存</button>
            </form>
        </div>

        <!-- ====== 用户管理 ====== -->

        <!-- 8. 用户管理 -->
        <div class="panel" id="users">
            <h3>👥 用户管理</h3>

            <!-- 添加用户 -->
            <form method="POST" style="margin-bottom:20px;padding-bottom:20px;border-bottom:1px solid #f1f5f9;">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="add_user">
                <div class="add-user-grid">
                    <div class="form-group"><label>用户名</label><input type="text" name="new_username" class="form-control" placeholder="用户名" required minlength="3"></div>
                    <div class="form-group"><label>邮箱（可选）</label><input type="email" name="new_email" class="form-control" placeholder="user@example.com"></div>
                </div>
                <div class="add-user-actions">
                    <div class="form-group"><label>密码</label><input type="password" name="new_password" class="form-control" placeholder="至少 6 位" required minlength="6"></div>
                    <div class="form-group"><label>角色</label>
                        <select name="new_role" class="form-control">
                            <option value="user">普通用户</option>
                            <option value="admin">管理员</option>
                        </select>
                    </div>
                    <button type="submit" class="btn" style="margin-bottom:0;">➕ 添加</button>
                </div>
            </form>

            <!-- 用户列表 -->
            <table>
                <thead>
                    <tr><th>用户名</th><th>邮箱</th><th>角色</th><th>状态</th><th>操作</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($allUsers as $u): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($u['username']) ?></strong></td>
                        <td><?= $u['email'] ? htmlspecialchars($u['email']) : '<span style="color:#94a3b8">-</span>' ?></td>
                        <td><span class="badge <?= $u['role'] ?>"><?= $u['role'] === 'admin' ? '管理员' : '用户' ?></span></td>
                        <td><span class="badge <?= $u['enabled'] ? 'active' : 'disabled' ?>"><?= $u['enabled'] ? '正常' : '禁用' ?></span></td>
                        <td>
                            <?php if ((int)$u['id'] !== $userId): ?>
                                <form class="inline-form" method="POST" style="display:inline">
                                    <input type="hidden" name="action" value="toggle_user">
                                    <input type="hidden" name="uid" value="<?= $u['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline"><?= $u['enabled'] ? '禁用' : '启用' ?></button>
                                </form>
                                <form class="inline-form" method="POST" style="display:inline" onsubmit="return confirm('重置密码？')">
                                    <input type="hidden" name="action" value="reset_user_pwd">
                                    <input type="hidden" name="uid" value="<?= $u['id'] ?>">
                                    <input type="hidden" name="reset_password" value="<?= $randomPwd = generateRandomPassword() ?>">
                                    <button type="submit" class="btn btn-sm btn-outline">重置密码</button>
                                </form>
                                <form class="inline-form" method="POST" style="display:inline" onsubmit="return confirm('确定删除用户 <?= htmlspecialchars($u['username']) ?>？')">
                                    <input type="hidden" name="action" value="delete_user">
                                    <input type="hidden" name="uid" value="<?= $u['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-danger">删除</button>
                                </form>
                            <?php else: ?>
                                <span style="color:#94a3b8;font-size:0.8rem;">当前用户</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- ====== 系统 ====== -->

        <!-- 9. 系统信息 -->
        <div class="panel" id="system">
            <h3>ℹ️ 系统信息</h3>
            <div class="info-row"><span class="label">PHP 版本</span><span class="value"><?= PHP_VERSION ?></span></div>
            <div class="info-row"><span class="label">安装时间</span><span class="value"><?= getSetting('installed_at', '-') ?></span></div>
            <div class="info-row"><span class="label">数据库</span><span class="value">SQLite</span></div>
            <div class="info-row"><span class="label">数据库大小</span><span class="value"><?= round(filesize(getDbPath()) / 1024, 1) ?> KB</span></div>
            <div class="info-row"><span class="label">加密方式</span><span class="value">AES-256-CBC + PBKDF2</span></div>
            <div class="info-row"><span class="label">注册验证码</span><span class="value"><?= isVerifyMailConfigured() ? '<span style="color:#16a34a">已启用</span>' : '<span style="color:#dc2626">未启用</span>' ?></span></div>
        </div>

        <?php endif; ?>
    </div>
</body>
</html>
