<?php
header('Content-Type: text/html; charset=utf-8');
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/mail.php';

if (!isInstalled()) { header('Location: /setup.php'); exit; }

$siteName = getSetting('site_name', 'Resend 邮件系统');
$isLoggedIn = isLoggedIn();
$apiKeyFromAccount = '';
if ($isLoggedIn) {
    $apiKeyFromAccount = getUserApiKey($_SESSION['admin_id']);
    if ($apiKeyFromAccount === false) $apiKeyFromAccount = '';
}

$message = ''; $messageType = ''; $oldInput = [];
$csrfToken = function_exists('generateCsrfToken') ? generateCsrfToken() : '';

// ============ 处理表单提交 ============
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['_form_submit'])) {
    if (function_exists('requireCsrf')) requireCsrf();

    $apiKey    = trim($_POST['api_key'] ?? '');
    $fromName  = trim($_POST['from_name'] ?? '');
    $fromEmail = trim($_POST['from_email'] ?? '');
    $toEmail   = trim($_POST['to_email'] ?? '');
    $ccEmail   = trim($_POST['cc_email'] ?? '');
    $bccEmail  = trim($_POST['bcc_email'] ?? '');
    $subject   = trim($_POST['subject'] ?? '');
    $content   = trim($_POST['content'] ?? '');
    $sendAt    = trim($_POST['send_at'] ?? '');

    if (empty($apiKey) && $isLoggedIn && !empty($apiKeyFromAccount)) $apiKey = $apiKeyFromAccount;

    $oldInput = compact('fromName','fromEmail','toEmail','ccEmail','bccEmail','subject','content','sendAt');

    // 验证
    if (empty($apiKey) || empty($fromEmail) || empty($toEmail) || empty($subject) || empty($content)) {
        $reasons = [];
        if (empty($apiKey)) $reasons[] = 'API Key';
        if (empty($fromEmail)) $reasons[] = '发件邮箱';
        if (empty($toEmail)) $reasons[] = '收件邮箱';
        if (empty($subject)) $reasons[] = '邮件主题';
        if (empty($content)) $reasons[] = '邮件内容';
        $message = '以下必填字段不能为空：' . implode('、', $reasons);
        $messageType = 'error';
    } else {
        $db = getDB();
        $userId = $isLoggedIn ? $_SESSION['admin_id'] : null;

        // 处理附件
        $attachments = [];
        $uploadError = '';
        if (!empty($_FILES['attachment_files']['name'][0])) {
            $fileCount = count($_FILES['attachment_files']['name']);
            if ($fileCount > 5) {
                $uploadError = '最多上传 5 个附件';
            } else {
                for ($i = 0; $i < $fileCount; $i++) {
                    $fname = $_FILES['attachment_files']['name'][$i];
                    $fsize = $_FILES['attachment_files']['size'][$i];
                    $ftmp  = $_FILES['attachment_files']['tmp_name'][$i];
                    $ferr  = $_FILES['attachment_files']['error'][$i];

                    if ($ferr !== UPLOAD_ERR_OK) { $uploadError = "文件 $fname 上传失败"; break; }
                    if ($fsize > 10 * 1024 * 1024) { $uploadError = "文件 $fname 超过 10MB 限制"; break; }
                    $attachments[] = [
                        'filename' => $fname,
                        'content'  => base64_encode(file_get_contents($ftmp)),
                    ];
                }
            }
        }

        if ($uploadError) {
            $message = '❌ ' . $uploadError;
            $messageType = 'error';
        } else {
            // 记录日志
            $logStmt = $db->prepare('INSERT INTO email_logs (user_id, from_name, from_email, to_email, cc, bcc, subject, content, status, is_anonymous, attachment_count) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
            $logStmt->execute([$userId, $fromName, $fromEmail, $toEmail, $ccEmail, $bccEmail, $subject, $content, 'pending', $isLoggedIn ? 0 : 1, count($attachments)]);
            $logId = $db->lastInsertId();

            // 违禁词检测
            $banCheck = checkBannedWords($subject . ' ' . $content);
            if ($banCheck['hit']) {
                $banWords = implode(', ', $banCheck['words']);
                $db->prepare('UPDATE email_logs SET flagged=1, flag_status=?, error_msg=? WHERE id=?')
                    ->execute(['pending', '违禁词: ' . $banWords, $logId]);
                $message = '⏳ 你的邮件包含敏感词（' . htmlspecialchars($banWords) . '），已提交管理员审核，通过后将自动发送。';
                $messageType = 'error';
            } else {
                // 构建发件人
                $from = $fromName !== '' ? "$fromName <$fromEmail>" : $fromEmail;

                // 构建选项
                $options = [];
                if (!empty($ccEmail)) $options['cc'] = $ccEmail;
                if (!empty($bccEmail)) $options['bcc'] = $bccEmail;
                if (!empty($attachments)) $options['attachments'] = $attachments;

                // 定时发送
                $isScheduled = false;
                if (!empty($sendAt)) {
                    $sendAtTs = strtotime($sendAt);
                    if ($sendAtTs !== false && $sendAtTs > time()) {
                        $isScheduled = true;
                    }
                }

                if ($isScheduled) {
                    // 存入定时队列（使用系统 key 来后续发送）
                    $db->prepare('INSERT INTO scheduled_emails (log_id, user_id, send_at) VALUES (?,?,?)')
                        ->execute([$logId, $userId, date('Y-m-d H:i:s', $sendAtTs)]);
                    $message = '⏰ 邮件已安排在 ' . date('Y-m-d H:i', $sendAtTs) . ' 定时发送！';
                    $messageType = 'success';
                    $oldInput = array_fill_keys(array_keys($oldInput), '');
                } else {
                    // 立即发送（带重试）
                    $result = sendEmailWithRetry($toEmail, $subject, $content, $apiKey, $from, $options, 3);
                    if ($result['success']) {
                        $retryInfo = !empty($result['retry_count']) ? '（重试 ' . $result['retry_count'] . ' 次后成功）' : '';
                        $message = '✅ 邮件发送成功！邮件ID：' . htmlspecialchars($result['message_id']) . $retryInfo;
                        $messageType = 'success';
                        $oldInput = array_fill_keys(array_keys($oldInput), '');
                        $db->prepare('UPDATE email_logs SET status=?, message_id=?, retry_count=? WHERE id=?')
                            ->execute(['success', $result['message_id'], $result['retry_count'] ?? 0, $logId]);
                    } else {
                        $msg = '❌ 发送失败：' . htmlspecialchars($result['error']);
                        if (!empty($result['detail'])) $msg .= '<br><span style="font-weight:400;font-size:0.85rem;">' . htmlspecialchars($result['detail']) . '</span>';
                        $message = $msg;
                        $messageType = 'error';
                        $db->prepare('UPDATE email_logs SET status=?, error_msg=?, retry_count=? WHERE id=?')
                            ->execute(['failed', $result['error'] . ($result['detail'] ? ' - ' . $result['detail'] : ''), $result['retry_count'] ?? 0, $logId]);
                    }
                }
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
    <title><?= htmlspecialchars($siteName) ?></title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: system-ui, -apple-system, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif; }
        body { min-height: 100vh; background: linear-gradient(145deg, #f6f9fc 0%, #e9f1f8 100%); display: flex; align-items: center; justify-content: center; padding: 20px; }
        .card { max-width: 800px; width: 100%; background: rgba(255,255,255,0.8); backdrop-filter: blur(10px); border-radius: 32px; box-shadow: 0 30px 60px rgba(0,0,0,0.1), 0 10px 30px rgba(0,113,227,0.1); padding: 40px; border: 1px solid rgba(255,255,255,0.5); }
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
        button, .btn { background: #0071e3; color: white; border: none; padding: 16px 24px; font-size: 1.2rem; font-weight: 600; border-radius: 40px; cursor: pointer; transition: all 0.2s ease; box-shadow: 0 8px 20px rgba(0,113,227,0.3); margin-top: 12px; letter-spacing: 0.5px; display: inline-flex; align-items: center; justify-content: center; gap: 10px; text-decoration: none; }
        button:hover:not(:disabled) { background: #005bbf; transform: translateY(-2px); box-shadow: 0 15px 30px rgba(0,113,227,0.4); }
        button:active:not(:disabled) { transform: translateY(1px); }
        button:disabled { opacity: 0.7; cursor: not-allowed; }
        .footer-note { margin-top: 32px; text-align: center; font-size: 0.9rem; color: #64748b; border-top: 1px dashed #cbd5e1; padding-top: 24px; }
        .footer-note a { color: #0071e3; text-decoration: none; }
        .footer-note a:hover { text-decoration: underline; }

        /* CC/BCC toggle */
        .cc-toggle { font-size: 0.85rem; color: #3b82f6; cursor: pointer; user-select: none; margin-bottom: 4px; }
        .cc-toggle:hover { text-decoration: underline; }
        .cc-bcc-row { display: none; }
        .cc-bcc-row.show { display: flex; }

        /* Attachment */
        .file-list { margin-top: 8px; }
        .file-item { display: inline-flex; align-items: center; gap: 6px; background: #f1f5f9; border-radius: 8px; padding: 4px 12px; margin: 4px 4px 4px 0; font-size: 0.85rem; }
        .file-item .remove { cursor: pointer; color: #ef4444; font-weight: bold; }

        /* Schedule */
        .schedule-toggle { display: flex; align-items: center; gap: 10px; padding: 12px 16px; background: #fefce8; border: 1px solid #fde68a; border-radius: 14px; font-size: 0.9rem; }
        .schedule-toggle input[type="checkbox"] { width: 18px; height: 18px; }
        .schedule-datetime { display: none; margin-top: 8px; }
        .schedule-datetime.show { display: block; }

        /* Preview Modal */
        .modal-overlay { display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.5); z-index: 9999; align-items: center; justify-content: center; padding: 20px; }
        .modal-overlay.show { display: flex; }
        .modal { background: white; border-radius: 20px; max-width: 600px; width: 100%; max-height: 80vh; overflow-y: auto; padding: 32px; box-shadow: 0 25px 50px rgba(0,0,0,0.2); }
        .modal h2 { font-size: 1.3rem; margin-bottom: 20px; }
        .modal .field { margin-bottom: 12px; }
        .modal .field .label { font-size: 0.8rem; color: #94a3b8; font-weight: 600; text-transform: uppercase; }
        .modal .field .value { font-size: 0.95rem; color: #1e293b; margin-top: 2px; word-break: break-all; }
        .modal .field .value.content-preview { background: #f8fafc; padding: 12px; border-radius: 10px; max-height: 200px; overflow-y: auto; font-size: 0.85rem; line-height: 1.5; white-space: pre-wrap; }
        .modal-actions { display: flex; gap: 12px; margin-top: 24px; justify-content: flex-end; }
        .modal-actions .btn-cancel { background: #f1f5f9; color: #475569; box-shadow: none; }
        .modal-actions .btn-cancel:hover { background: #e2e8f0; }
        .modal-actions .btn-confirm { background: #0071e3; }

        /* Draft indicator */
        .draft-status { font-size: 0.8rem; color: #94a3b8; text-align: right; margin-top: -16px; margin-bottom: 8px; min-height: 20px; }
        .draft-status.saving { color: #f59e0b; }
        .draft-status.saved { color: #22c55e; }

        @media (max-width: 600px) {
            .card { padding: 20px 16px; border-radius: 20px; }
            h1 { font-size: 1.5rem; }
            .subhead { font-size: 0.85rem; padding-left: 12px; }
            .form-row { flex-direction: column; gap: 12px; }
            .form-control { padding: 12px 14px; font-size: 0.9rem; border-radius: 14px; }
            button, .btn { padding: 14px 20px; font-size: 1rem; border-radius: 30px; }
            .user-bar { flex-direction: column; gap: 8px; text-align: center; font-size: 0.85rem; }
            .footer-note { font-size: 0.8rem; padding-top: 16px; margin-top: 20px; }
            .message { padding: 12px 14px; font-size: 0.85rem; }
            .modal { padding: 20px; border-radius: 14px; }
            .modal h2 { font-size: 1.1rem; }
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
                <a href="/scheduled.php">定时邮件</a> ·
                <a href="/admin/settings.php">设置</a> ·
                <a href="/admin/logout.php">退出</a>
            </span>
        </div>
        <?php endif; ?>

        <?php if ($message): ?>
        <div class="message <?= $messageType ?>"><?= $message ?></div>
        <?php endif; ?>

        <form method="POST" id="emailForm" enctype="multipart/form-data">
            <input type="hidden" name="_form_submit" value="1">
            <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">

            <div class="form-grid">
                <!-- API Key -->
                <div class="form-group">
                    <label>🔑 Resend API Key <span style="color:#d93025;">*</span></label>
                    <?php if ($isLoggedIn && !empty($apiKeyFromAccount)): ?>
                    <input type="password" name="api_key" class="form-control" value="<?= htmlspecialchars($apiKeyFromAccount) ?>" placeholder="已从你的账户加载">
                    <div class="hint">✅ 已自动加载</div>
                    <?php else: ?>
                    <input type="password" name="api_key" class="form-control" placeholder="re_xxxxxxxxxxxxx" required>
                    <div class="hint"><?= $isLoggedIn ? '留空则使用账户保存的 Key' : '以 re_ 开头，本网页不会保存您的 API Key' ?></div>
                    <?php endif; ?>
                </div>

                <!-- From -->
                <div class="form-row">
                    <div class="form-group">
                        <label>📤 显示名称（可选）</label>
                        <input type="text" name="from_name" class="form-control" placeholder="客服中心" value="<?= htmlspecialchars($oldInput['fromName'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label>📧 发件邮箱 <span style="color:#d93025;">*</span></label>
                        <input type="email" name="from_email" class="form-control" placeholder="mail@your-domain.com" required value="<?= htmlspecialchars($oldInput['fromEmail'] ?? '') ?>">
                        <div class="hint">必须为 Resend 验证的域名</div>
                    </div>
                </div>

                <!-- To -->
                <div class="form-group">
                    <label>📥 收件人邮箱 <span style="color:#d93025;">*</span></label>
                    <input type="text" name="to_email" class="form-control" placeholder="user@example.com, friend@domain.com" required value="<?= htmlspecialchars($oldInput['toEmail'] ?? '') ?>">
                    <div class="hint">多个邮箱请用英文逗号分隔</div>
                </div>

                <!-- CC / BCC -->
                <div>
                    <span class="cc-toggle" id="ccToggle" onclick="toggleCcBcc()">+ 添加抄送 / 密送</span>
                    <div class="cc-bcc-row form-row" id="ccBccRow">
                        <div class="form-group">
                            <label>📋 抄送 (CC)</label>
                            <input type="text" name="cc_email" class="form-control" placeholder="cc@example.com" value="<?= htmlspecialchars($oldInput['ccEmail'] ?? '') ?>">
                            <div class="hint">多个邮箱用英文逗号分隔</div>
                        </div>
                        <div class="form-group">
                            <label>🔒 密送 (BCC)</label>
                            <input type="text" name="bcc_email" class="form-control" placeholder="bcc@example.com" value="<?= htmlspecialchars($oldInput['bccEmail'] ?? '') ?>">
                            <div class="hint">收件人互相看不到密送地址</div>
                        </div>
                    </div>
                </div>

                <!-- Subject -->
                <div class="form-group">
                    <label>📝 邮件主题 <span style="color:#d93025;">*</span></label>
                    <input type="text" name="subject" class="form-control" placeholder="邮件标题" required value="<?= htmlspecialchars($oldInput['subject'] ?? '') ?>">
                </div>

                <!-- Content -->
                <div class="form-group">
                    <label>🖋️ 邮件内容 (支持HTML) <span style="color:#d93025;">*</span></label>
                    <textarea name="content" class="form-control" placeholder="<h1>标题</h1><p>正文内容</p>" required><?= htmlspecialchars($oldInput['content'] ?? '') ?></textarea>
                    <div class="hint">可直接编写 HTML 标签，将原样发送</div>
                </div>

                <!-- Attachment -->
                <div class="form-group">
                    <label>📎 附件（可选，最多5个，每个≤10MB）</label>
                    <input type="file" name="attachment_files[]" id="fileInput" multiple style="display:none;" onchange="updateFileList()">
                    <div style="display:flex;gap:8px;align-items:center;">
                        <button type="button" onclick="document.getElementById('fileInput').click()" style="background:#f1f5f9;color:#475569;padding:10px 18px;font-size:0.9rem;border-radius:12px;box-shadow:none;margin-top:0;">📎 选择文件</button>
                        <span id="fileCount" style="font-size:0.85rem;color:#94a3b8;">未选择文件</span>
                    </div>
                    <div class="file-list" id="fileList"></div>
                </div>

                <!-- Schedule -->
                <div class="schedule-toggle">
                    <input type="checkbox" id="scheduleCheck" onchange="toggleSchedule()">
                    <label for="scheduleCheck">⏰ 定时发送</label>
                    <input type="datetime-local" name="send_at" id="scheduleTime" class="form-control" style="display:none;flex:1;padding:8px 12px;border-radius:10px;" value="<?= htmlspecialchars($oldInput['sendAt'] ?? '') ?>">
                </div>

                <!-- Draft status -->
                <div class="draft-status" id="draftStatus"></div>

                <!-- Buttons -->
                <div style="display:flex;gap:12px;flex-wrap:wrap;">
                    <button type="button" onclick="showPreview()" style="background:#f1f5f9;color:#475569;box-shadow:none;flex:0 0 auto;">
                        👀 预览
                    </button>
                    <button type="submit" id="submitBtn" style="flex:1;">
                        <span>📨 发送邮件</span>
                    </button>
                </div>
            </div>
        </form>

        <div class="footer-note">
            <div>⚡ 由 <a href="https://resend.com" target="_blank" rel="noopener noreferrer">Resend</a> 驱动 · <a href="/admin/login.php">后台管理</a></div>
            <?php $footerHtml = getSetting('footer_html', ''); if ($footerHtml): ?>
            <div style="margin-top:12px;"><?= $footerHtml ?></div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Preview Modal -->
    <div class="modal-overlay" id="previewModal">
        <div class="modal">
            <h2>📧 邮件预览</h2>
            <div class="field"><div class="label">发件人</div><div class="value" id="pvFrom"></div></div>
            <div class="field"><div class="label">收件人</div><div class="value" id="pvTo"></div></div>
            <div class="field" id="pvCcWrap" style="display:none;"><div class="label">抄送</div><div class="value" id="pvCc"></div></div>
            <div class="field" id="pvBccWrap" style="display:none;"><div class="label">密送</div><div class="value" id="pvBcc"></div></div>
            <div class="field"><div class="label">主题</div><div class="value" id="pvSubject"></div></div>
            <div class="field"><div class="label">附件</div><div class="value" id="pvAttachments">无</div></div>
            <div class="field"><div class="label">内容预览</div><div class="value content-preview" id="pvContent"></div></div>
            <div class="modal-actions">
                <button type="button" class="btn btn-cancel" onclick="closePreview()">返回修改</button>
                <button type="button" class="btn btn-confirm" onclick="confirmSend()">✅ 确认发送</button>
            </div>
        </div>
    </div>

    <script>
    // === CC/BCC Toggle ===
    function toggleCcBcc() {
        const row = document.getElementById('ccBccRow');
        const toggle = document.getElementById('ccToggle');
        if (row.classList.contains('show')) {
            row.classList.remove('show');
            toggle.textContent = '+ 添加抄送 / 密送';
        } else {
            row.classList.add('show');
            toggle.textContent = '- 隐藏抄送 / 密送';
        }
    }
    // 如果有旧输入，显示 CC/BCC
    <?php if (!empty($oldInput['ccEmail'] ?? '') || !empty($oldInput['bccEmail'] ?? '')): ?>
    document.getElementById('ccBccRow').classList.add('show');
    document.getElementById('ccToggle').textContent = '- 隐藏抄送 / 密送';
    <?php endif; ?>

    // === Attachment ===
    function updateFileList() {
        const input = document.getElementById('fileInput');
        const list = document.getElementById('fileList');
        const count = document.getElementById('fileCount');
        list.innerHTML = '';
        if (input.files.length === 0) {
            count.textContent = '未选择文件';
            return;
        }
        if (input.files.length > 5) {
            alert('最多上传 5 个附件！');
            input.value = '';
            count.textContent = '未选择文件';
            return;
        }
        count.textContent = input.files.length + ' 个文件已选择';
        for (let i = 0; i < input.files.length; i++) {
            const f = input.files[i];
            const sizeMB = (f.size / 1024 / 1024).toFixed(2);
            if (f.size > 10 * 1024 * 1024) {
                alert('文件 ' + f.name + ' 超过 10MB 限制！');
                input.value = '';
                count.textContent = '未选择文件';
                list.innerHTML = '';
                return;
            }
            const div = document.createElement('div');
            div.className = 'file-item';
            div.innerHTML = '📄 ' + f.name + ' <span style="color:#94a3b8;">(' + sizeMB + ' MB)</span>';
            list.appendChild(div);
        }
    }

    // === Schedule Toggle ===
    function toggleSchedule() {
        const time = document.getElementById('scheduleTime');
        if (document.getElementById('scheduleCheck').checked) {
            time.style.display = 'block';
            // 默认设为1小时后
            const d = new Date(Date.now() + 3600000);
            const pad = n => String(n).padStart(2,'0');
            time.value = d.getFullYear() + '-' + pad(d.getMonth()+1) + '-' + pad(d.getDate()) + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes());
        } else {
            time.style.display = 'none';
        }
    }

    // === Preview Modal ===
    function showPreview() {
        const form = document.getElementById('emailForm');
        const api = form.api_key.value;
        const fromName = form.from_name.value;
        const fromEmail = form.from_email.value;
        const to = form.to_email.value;
        const cc = form.cc_email ? form.cc_email.value : '';
        const bcc = form.bcc_email ? form.bcc_email.value : '';
        const subject = form.subject.value;
        const content = form.content.value;

        if (!api || !fromEmail || !to || !subject || !content) {
            alert('请先填写所有必填字段！');
            return;
        }

        document.getElementById('pvFrom').textContent = fromName ? fromName + ' <' + fromEmail + '>' : fromEmail;
        document.getElementById('pvTo').textContent = to;
        document.getElementById('pvSubject').textContent = subject;
        document.getElementById('pvContent').textContent = content;

        document.getElementById('pvCcWrap').style.display = cc ? 'block' : 'none';
        document.getElementById('pvCc').textContent = cc || '';
        document.getElementById('pvBccWrap').style.display = bcc ? 'block' : 'none';
        document.getElementById('pvBcc').textContent = bcc || '';

        // 附件
        const input = document.getElementById('fileInput');
        if (input.files.length > 0) {
            let names = [];
            for (let i = 0; i < input.files.length; i++) names.push(input.files[i].name);
            document.getElementById('pvAttachments').textContent = names.join(', ');
        } else {
            document.getElementById('pvAttachments').textContent = '无';
        }

        document.getElementById('previewModal').classList.add('show');
    }

    function closePreview() {
        document.getElementById('previewModal').classList.remove('show');
    }

    function confirmSend() {
        closePreview();
        const btn = document.getElementById('submitBtn');
        btn.disabled = true;
        btn.innerHTML = '<span>⏳ 发送中…</span>';
        document.getElementById('emailForm').submit();
    }

    // 关闭弹窗点背景
    document.getElementById('previewModal').addEventListener('click', function(e) {
        if (e.target === this) closePreview();
    });

    // === Draft Auto-save ===
    let draftTimer = null;
    let lastDraftContent = '';
    let draftId = 0;

    function getDraftData() {
        const f = document.getElementById('emailForm');
        return {
            draft_id: draftId,
            to_email: f.to_email.value,
            cc_email: f.cc_email ? f.cc_email.value : '',
            bcc_email: f.bcc_email ? f.bcc_email.value : '',
            subject: f.subject.value,
            content: f.content.value,
        };
    }

    function draftChanged() {
        const d = getDraftData();
        const key = d.to_email + '|' + d.cc_email + '|' + d.bcc_email + '|' + d.subject + '|' + d.content;
        return key !== lastDraftContent;
    }

    function saveDraft() {
        if (!draftChanged()) return;
        const d = getDraftData();
        if (!d.to_email && !d.subject && !d.content) return;

        const status = document.getElementById('draftStatus');
        status.textContent = '💾 保存草稿中...';
        status.className = 'draft-status saving';

        const fd = new FormData();
        fd.append('action', 'save');
        fd.append('_csrf_token', '<?= htmlspecialchars($csrfToken) ?>');
        fd.append('draft_id', d.draft_id);
        fd.append('to_email', d.to_email);
        fd.append('cc', d.cc_email);
        fd.append('bcc', d.bcc_email);
        fd.append('subject', d.subject);
        fd.append('content', d.content);

        fetch('/draft.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                if (data.ok && data.draft_id) {
                    draftId = data.draft_id;
                    lastDraftContent = d.to_email + '|' + d.cc_email + '|' + d.bcc_email + '|' + d.subject + '|' + d.content;
                    status.textContent = '✅ 草稿已保存';
                    status.className = 'draft-status saved';
                    setTimeout(() => { if (status.textContent === '✅ 草稿已保存') status.textContent = ''; }, 3000);
                }
            })
            .catch(() => {
                status.textContent = '';
                status.className = 'draft-status';
            });
    }

    // 每30秒自动保存
    setInterval(saveDraft, 30000);
    // 失焦时也保存
    document.querySelectorAll('#emailForm .form-control').forEach(el => {
        el.addEventListener('blur', () => { setTimeout(saveDraft, 500); });
    });

    // === Form Submit ===
    document.getElementById('emailForm').addEventListener('submit', function(e) {
        const btn = document.getElementById('submitBtn');
        // 如果不是通过 confirmSend 提交的（预览模式）
        if (!btn.disabled) {
            e.preventDefault();
            showPreview();
            return;
        }
    });
    </script>
</body>
</html>
