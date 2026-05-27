<?php
// 页面编码
header('Content-Type: text/html; charset=utf-8');

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/mail.php';

// 未安装则跳转安装向导
if (!isInstalled()) {
    header('Location: /setup.php');
    exit;
}

$siteName = getSetting('site_name', 'Resend 邮件系统');
$isLoggedIn = isLoggedIn();
$apiKeyFromAccount = '';

// 登录用户尝试从账户加载已保存的 API Key
if ($isLoggedIn) {
    $apiKeyFromAccount = getUserApiKey($_SESSION['admin_id']);
    if ($apiKeyFromAccount === false) $apiKeyFromAccount = '';
}

// 初始化变量
$message      = '';
$messageType  = '';
$oldInput     = [];

// 处理表单提交
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $apiKey    = trim($_POST['api_key'] ?? '');
    $fromName  = trim($_POST['from_name'] ?? '');
    $fromEmail = trim($_POST['from_email'] ?? '');
    $toEmail   = trim($_POST['to_email'] ?? '');
    $subject   = trim($_POST['subject'] ?? '');
    $content   = trim($_POST['content'] ?? '');

    // 登录用户如果没填 API Key，使用账户中保存的
    if (empty($apiKey) && $isLoggedIn && !empty($apiKeyFromAccount)) {
        $apiKey = $apiKeyFromAccount;
    }

    $oldInput = [
        'from_name'  => $fromName,
        'from_email' => $fromEmail,
        'to_email'   => $toEmail,
        'subject'    => $subject,
        'content'    => $content,
    ];

    if (empty($apiKey) || empty($fromEmail) || empty($toEmail) || empty($subject) || empty($content)) {
        $reasons = [];
        if (empty($apiKey)) $reasons[] = 'API Key';
        if (empty($fromEmail)) $reasons[] = '发件邮箱';
        if (empty($toEmail)) $reasons[] = '收件邮箱';
        if (empty($subject)) $reasons[] = '邮件主题';
        if (empty($content)) $reasons[] = '邮件内容';
        $message     = '以下必填字段不能为空：' . implode('、', $reasons);
        $messageType = 'error';
    } else {
        $toEmails = array_filter(array_map('trim', explode(',', $toEmail)));
        if (empty($toEmails)) {
            $message     = '至少需要一个有效的收件人邮箱！';
            $messageType = 'error';
        } else {
            $from = $fromEmail;
            if ($fromName !== '') {
                $from = "$fromName <$fromEmail>";
            }

            // 记录到数据库
            $db = getDB();
            $userId = $isLoggedIn ? $_SESSION['admin_id'] : null;
            $logStmt = $db->prepare('INSERT INTO email_logs (user_id, from_name, from_email, to_email, subject, content, status, is_anonymous) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            $logStmt->execute([$userId, $fromName, $fromEmail, $toEmail, $subject, $content, 'pending', $isLoggedIn ? 0 : 1]);
            $logId = $db->lastInsertId();

            // 违禁词检测
            $banCheck = checkBannedWords($subject . ' ' . $content);
            if ($banCheck['hit']) {
                // 不发送，存入数据库等待管理员审核
                $banWords = implode(', ', $banCheck['words']);
                $db->prepare('UPDATE email_logs SET status=?, flagged=1, flag_status=?, error_msg=?, content=?, from_name=?, from_email=? WHERE id=?')
                    ->execute(['pending', 'pending', '违禁词: ' . $banWords, $content, $fromName, $fromEmail, $logId]);
                $message     = '⏳ 你的邮件包含敏感词（' . htmlspecialchars($banWords) . '），已提交管理员审核，通过后将自动发送。';
                $messageType = 'error';
            } else {

            // 调用统一发送函数
            $result = sendEmail($toEmails, $subject, $content, $apiKey, $fromName !== '' ? "$fromName <$fromEmail>" : $fromEmail);

            if ($result['success']) {
                $message     = '✅ 邮件发送成功！邮件ID：' . htmlspecialchars($result['message_id']);
                $messageType = 'success';
                $oldInput = ['from_name' => '', 'from_email' => '', 'to_email' => '', 'subject' => '', 'content' => ''];
                $db->prepare('UPDATE email_logs SET status=?, message_id=? WHERE id=?')->execute(['success', $result['message_id'], $logId]);
            } else {
                $msg = '❌ 发送失败：' . htmlspecialchars($result['error']);
                if (!empty($result['detail'])) {
                    $msg .= '<br><span style="font-weight:400;font-size:0.85rem;">' . htmlspecialchars($result['detail']) . '</span>';
                }
                $message  = $msg;
                $messageType = 'error';
                $db->prepare('UPDATE email_logs SET status=?, error_msg=? WHERE id=?')->execute(['failed', $result['error'] . ($result['detail'] ? ' - ' . $result['detail'] : ''), $logId]);
            }

            } // end banned words check
        }
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($siteName) ?></title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: system-ui, -apple-system, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif; }
        body { min-height: 100vh; background: linear-gradient(145deg, #f6f9fc 0%, #e9f1f8 100%); display: flex; align-items: center; justify-content: center; padding: 20px; }
        .card { max-width: 800px; width: 100%; background: rgba(255,255,255,0.8); backdrop-filter: blur(10px); -webkit-backdrop-filter: blur(10px); border-radius: 32px; box-shadow: 0 30px 60px rgba(0,0,0,0.1), 0 10px 30px rgba(0,113,227,0.1); padding: 40px; border: 1px solid rgba(255,255,255,0.5); }
        h1 { font-size: 2.2rem; font-weight: 600; color: #1e293b; margin-bottom: 8px; letter-spacing: -0.02em; }
        .subhead { color: #475569; margin-bottom: 32px; font-size: 1rem; border-left: 4px solid #0071e3; padding-left: 16px; background: rgba(0,113,227,0.04); border-radius: 0 8px 8px 0; line-height: 1.5; }
        .user-bar { display: flex; align-items: center; justify-content: space-between; margin-bottom: 16px; padding: 10px 16px; background: rgba(59,130,246,0.06); border-radius: 12px; font-size: 0.9rem; }
        .user-bar a { color: #3b82f6; text-decoration: none; font-weight: 500; }
        .user-bar a:hover { text-decoration: underline; }
        .message { margin: 24px 0; padding: 16px 20px; border-radius: 20px; font-weight: 500; display: flex; align-items: center; gap: 8px; animation: slideIn 0.3s ease; }
        @keyframes slideIn { from { opacity: 0; transform: translateY(-10px); } to { opacity: 1; transform: translateY(0); } }
        .success { background: #e6f7ec; color: #0a7143; border: 1px solid #b3e6cc; }
        .error { background: #fff1f0; color: #b91c1c; border: 1px solid #ffccc7; }
        .form-grid { display: flex; flex-direction: column; gap: 24px; }
        .form-row { display: flex; gap: 20px; flex-wrap: wrap; }
        .form-group { display: flex; flex-direction: column; flex: 1; min-width: 200px; }
        .form-group label { font-weight: 600; font-size: 0.95rem; margin-bottom: 6px; color: #334155; display: flex; align-items: center; gap: 6px; }
        .form-control { width: 100%; padding: 14px 18px; font-size: 1rem; border: 2px solid #e2e8f0; border-radius: 20px; background: white; transition: all 0.2s ease; outline: none; }
        .form-control:focus { border-color: #0071e3; box-shadow: 0 0 0 4px rgba(0,113,227,0.2); }
        .form-control.invalid { border-color: #d93025; }
        textarea.form-control { resize: vertical; min-height: 160px; line-height: 1.6; }
        .hint { font-size: 0.85rem; color: #64748b; margin-top: 6px; display: flex; align-items: center; gap: 4px; }
        button { background: #0071e3; color: white; border: none; padding: 16px 24px; font-size: 1.2rem; font-weight: 600; border-radius: 40px; cursor: pointer; transition: all 0.2s ease; box-shadow: 0 8px 20px rgba(0,113,227,0.3); border: 1px solid rgba(255,255,255,0.2); margin-top: 12px; letter-spacing: 0.5px; display: flex; align-items: center; justify-content: center; gap: 10px; }
        button:hover:not(:disabled) { background: #005bbf; transform: translateY(-2px); box-shadow: 0 15px 30px rgba(0,113,227,0.4); }
        button:active:not(:disabled) { transform: translateY(1px); box-shadow: 0 5px 15px rgba(0,113,227,0.3); }
        button:disabled { opacity: 0.7; cursor: not-allowed; filter: grayscale(0.2); }
        .footer-note { margin-top: 32px; text-align: center; font-size: 0.9rem; color: #64748b; border-top: 1px dashed #cbd5e1; padding-top: 24px; }
        .footer-note a { color: #0071e3; text-decoration: none; transition: color 0.2s; }
        .footer-note a:hover { text-decoration: underline; color: #005bbf; }
        @media (max-width: 600px) {
            .card { padding: 20px 16px; border-radius: 20px; }
            h1 { font-size: 1.5rem; }
            .subhead { font-size: 0.85rem; padding-left: 12px; }
            .form-row { flex-direction: column; gap: 12px; }
            .form-control { padding: 12px 14px; font-size: 0.9rem; border-radius: 14px; }
            button { padding: 14px 20px; font-size: 1rem; border-radius: 30px; }
            .user-bar { flex-direction: column; gap: 8px; text-align: center; font-size: 0.85rem; }
            .footer-note { font-size: 0.8rem; padding-top: 16px; margin-top: 20px; }
            .footer-note div { flex-direction: column; gap: 8px; }
            .message { padding: 12px 14px; font-size: 0.85rem; }
        }
    </style>
</head>
<body>
    <div class="card">
        <h1>✉️ <?= htmlspecialchars($siteName) ?></h1>
        <div class="subhead">输入邮件信息，即可快速发送 HTML 邮件</div>

        <?php if ($isLoggedIn): ?>
            <div class="user-bar">
                <span>👤 已登录：<?= htmlspecialchars($_SESSION['admin_username']) ?></span>
                <span>
                    <a href="/admin/">仪表盘</a> ·
                    <a href="/admin/settings.php">设置</a> ·
                    <a href="/admin/logout.php">退出</a>
                </span>
            </div>
        <?php endif; ?>

        <?php if ($message): ?>
            <div class="message <?= $messageType ?>">
                <span><?= $message ?></span>
            </div>
        <?php endif; ?>

        <form method="POST" id="emailForm">
            <div class="form-grid">
                <!-- API Key -->
                <div class="form-group">
                    <label>🔑 Resend API Key <span style="color: #d93025;">*</span></label>
                    <?php if ($isLoggedIn && !empty($apiKeyFromAccount)): ?>
                        <input type="password" name="api_key" class="form-control"
                               value="<?= htmlspecialchars($apiKeyFromAccount) ?>"
                               placeholder="已从你的账户加载">
                        <div class="hint">✅ 已自动加载</div>
                    <?php else: ?>
                        <input type="password" name="api_key" class="form-control"
                               placeholder="re_xxxxxxxxxxxxx" required>
                        <div class="hint"><?= $isLoggedIn ? '留空则使用账户保存的 Key' : '以 re_ 开头，本网页不会保存您的 API Key' ?></div>
                    <?php endif; ?>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label>📤 显示名称（可选）</label>
                        <input type="text" name="from_name" class="form-control"
                               placeholder="客服中心"
                               value="<?= htmlspecialchars($oldInput['from_name'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label>📧 邮箱地址 <span style="color: #d93025;">*</span></label>
                        <input type="email" name="from_email" class="form-control"
                               placeholder="mail@your-domain.com" required
                               value="<?= htmlspecialchars($oldInput['from_email'] ?? '') ?>">
                        <div class="hint">必须为 Resend 验证的域名</div>
                    </div>
                </div>

                <div class="form-group">
                    <label>📥 收件人邮箱 <span style="color: #d93025;">*</span></label>
                    <input type="text" name="to_email" class="form-control"
                           placeholder="user@example.com, friend@domain.com" required
                           value="<?= htmlspecialchars($oldInput['to_email'] ?? '') ?>">
                    <div class="hint">多个邮箱请用英文逗号分隔</div>
                </div>

                <div class="form-group">
                    <label>📝 邮件主题 <span style="color: #d93025;">*</span></label>
                    <input type="text" name="subject" class="form-control"
                           placeholder="邮件标题" required
                           value="<?= htmlspecialchars($oldInput['subject'] ?? '') ?>">
                </div>

                <div class="form-group">
                    <label>🖋️ 邮件内容 (支持HTML) <span style="color: #d93025;">*</span></label>
                    <textarea name="content" class="form-control"
                              placeholder="<h1>标题</h1><p>正文内容</p>" required><?= htmlspecialchars($oldInput['content'] ?? '') ?></textarea>
                    <div class="hint">可直接编写 HTML 标签，将原样发送</div>
                </div>

                <button type="submit" id="submitBtn">
                    <span>📨 发送邮件</span>
                </button>
            </div>
        </form>

        <div class="footer-note">
            <div>⚡ 由 <a href="https://resend.com" target="_blank" rel="noopener noreferrer">Resend</a> 驱动 · <a href="/admin/login.php">后台管理</a></div>
            <?php $footerHtml = getSetting('footer_html', ''); if ($footerHtml): ?>
            <div style="margin-top: 12px;"><?= $footerHtml ?></div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        (function() {
            const form = document.getElementById('emailForm');
            const submitBtn = document.getElementById('submitBtn');
            function validateRequired() {
                let allValid = true;
                document.querySelectorAll('.form-control[required]').forEach(field => {
                    if (!field.value.trim()) { field.classList.add('invalid'); allValid = false; }
                    else { field.classList.remove('invalid'); }
                });
                return allValid;
            }
            document.querySelectorAll('.form-control[required]').forEach(field => {
                field.addEventListener('blur', function() {
                    if (!this.value.trim()) this.classList.add('invalid');
                    else this.classList.remove('invalid');
                });
            });
            form.addEventListener('submit', function(e) {
                if (!validateRequired()) { e.preventDefault(); alert('请填写所有必填字段（带 * 标记）'); return; }
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<span>⏳ 发送中…</span>';
            });
        })();
    </script>
</body>
</html>
