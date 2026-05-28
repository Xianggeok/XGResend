<?php
/**
 * 违禁词审核页面（管理员）
 */
header('Content-Type: text/html; charset=utf-8');
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/mail.php';

if (!isInstalled()) { header('Location: /setup.php'); exit; }
requireAdmin();

$db = getDB();
$admin = getAdminUser();
$siteName = getSetting('site_name', '邮件系统');

// 处理审核操作
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf(); // CSRF 验证
    $logId = (int)($_POST['log_id'] ?? 0);
    $action = $_POST['review_action'] ?? '';
    if ($logId && in_array($action, ['approve', 'block'])) {
        if ($action === 'approve') {
            // 获取日志详情
            $log = $db->query("SELECT * FROM email_logs WHERE id = $logId AND flag_status = 'pending'")->fetch(PDO::FETCH_ASSOC);
            if ($log) {
                // 获取用户的 API Key
                $apiKey = '';
                if ($log['user_id']) {
                    // 需要用用户的密码解密，但我们没有。改用系统 Key。
                    // 存储时已经保存了 from 信息，用系统 Key 发送
                    $apiKey = getSetting('verify_api_key', '');
                }
                if (empty($apiKey)) {
                    $apiKey = getSetting('verify_api_key', '');
                }
                $from = $log['from_name'] ? ($log['from_name'] . ' <' . $log['from_email'] . '>') : $log['from_email'];
                $toArr = array_filter(array_map('trim', explode(',', $log['to_email'])));

                $result = sendEmail($toArr, $log['subject'], $log['content'] ?? '', $apiKey, $from);
                if ($result['success']) {
                    $db->prepare("UPDATE email_logs SET flag_status='approved', status='success', message_id=? WHERE id=?")->execute([$result['message_id'], $logId]);
                } else {
                    $db->prepare("UPDATE email_logs SET flag_status='approved', status='failed', error_msg=? WHERE id=?")->execute(['审核通过但发送失败: ' . $result['error'], $logId]);
                }
            }
        } else {
            reviewFlaggedLog($logId, $action);
        }
    }
    header('Location: /admin/review.php');
    exit;
}

$filter = $_GET['filter'] ?? 'pending';
if (!in_array($filter, ['pending', 'all', 'approved', 'blocked'])) $filter = 'pending';

// 统计
$pendingCount = $db->query("SELECT COUNT(*) FROM email_logs WHERE flagged = 1 AND flag_status = 'pending'")->fetchColumn();
$approvedCount = $db->query("SELECT COUNT(*) FROM email_logs WHERE flagged = 1 AND flag_status = 'approved'")->fetchColumn();
$blockedCount = $db->query("SELECT COUNT(*) FROM email_logs WHERE flagged = 1 AND flag_status = 'blocked'")->fetchColumn();

// 查询
$where = 'l.flagged = 1';
$allowedFilters = ['pending', 'all', 'approved', 'blocked'];
if ($filter !== 'all' && in_array($filter, $allowedFilters)) {
    $filterStmt = $filter; // 已通过白名单校验
    $where .= ' AND l.flag_status = ' . $db->quote($filterStmt);
}
$logs = $db->query("
    SELECT l.*, a.username
    FROM email_logs l
    LEFT JOIN admins a ON a.id = l.user_id
    WHERE $where
    ORDER BY l.id DESC
    LIMIT 50
")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>违禁词审核 — <?= htmlspecialchars($siteName) ?></title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: system-ui, -apple-system, sans-serif; }
        body { min-height: 100vh; background: #f1f5f9; color: #1e293b; }
        .navbar { background: white; border-bottom: 1px solid #e2e8f0; padding: 0 24px; display: flex; align-items: center; height: 56px; position: sticky; top: 0; z-index: 100; box-shadow: 0 1px 3px rgba(0,0,0,0.05); }
        .nav-brand { font-weight: 700; font-size: 1.1rem; display: flex; align-items: center; gap: 8px; text-decoration: none; color: #1e293b; }
        .nav-brand span { background: linear-gradient(135deg, #3b82f6, #8b5cf6); -webkit-background-clip: text; -webkit-text-fill-color: transparent; }
        .nav-links { display: flex; gap: 4px; margin-left: 32px; }
        .nav-links a { padding: 8px 16px; border-radius: 8px; font-size: 0.9rem; color: #64748b; text-decoration: none; }
        .nav-links a:hover, .nav-links a.active { background: #f1f5f9; color: #1e293b; }
        .nav-right { margin-left: auto; display: flex; align-items: center; gap: 16px; }
        .nav-right .btn-logout { padding: 6px 14px; background: #fee2e2; color: #dc2626; border: none; border-radius: 8px; font-size: 0.85rem; cursor: pointer; text-decoration: none; }
        .container { max-width: 1000px; margin: 0 auto; padding: 24px; }
        .page-header { margin-bottom: 24px; }
        .page-header h2 { font-size: 1.5rem; }
        .filter-bar { display: flex; gap: 8px; margin-bottom: 20px; flex-wrap: wrap; }
        .filter-btn { padding: 8px 18px; border-radius: 20px; font-size: 0.85rem; font-weight: 600; border: 2px solid #e2e8f0; background: white; color: #64748b; cursor: pointer; text-decoration: none; transition: all 0.15s; }
        .filter-btn:hover { border-color: #3b82f6; color: #3b82f6; }
        .filter-btn.active { background: #3b82f6; color: white; border-color: #3b82f6; }
        .filter-btn .num { display: inline-block; background: rgba(255,255,255,0.3); padding: 1px 7px; border-radius: 10px; font-size: 0.75rem; margin-left: 4px; }
        .filter-btn.active .num { background: rgba(255,255,255,0.3); }
        .card { background: white; border-radius: 16px; box-shadow: 0 1px 3px rgba(0,0,0,0.06); border: 1px solid #f1f5f9; margin-bottom: 16px; overflow: hidden; }
        .card-header { padding: 16px 20px; display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #f1f5f9; }
        .card-header .meta { font-size: 0.85rem; color: #64748b; display: flex; gap: 16px; flex-wrap: wrap; }
        .card-header .meta strong { color: #1e293b; }
        .card-header .status { padding: 4px 12px; border-radius: 20px; font-size: 0.75rem; font-weight: 600; }
        .status.pending { background: #fef3c7; color: #d97706; }
        .status.approved { background: #dcfce7; color: #16a34a; }
        .status.blocked { background: #fee2e2; color: #dc2626; }
        .card-body { padding: 16px 20px; }
        .card-body .field { margin-bottom: 10px; }
        .card-body .field-label { font-size: 0.8rem; color: #94a3b8; margin-bottom: 3px; }
        .card-body .field-value { font-size: 0.9rem; color: #1e293b; word-break: break-all; }
        .card-body .content-preview { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 14px; font-size: 0.85rem; line-height: 1.6; max-height: 300px; overflow-y: auto; color: #334155; }
        .card-body .content-preview .banned-word { background: #fee2e2; color: #dc2626; padding: 1px 4px; border-radius: 3px; font-weight: 600; }
        .card-actions { padding: 12px 20px; border-top: 1px solid #f1f5f9; display: flex; gap: 10px; }
        .btn { padding: 8px 20px; border-radius: 8px; font-size: 0.85rem; font-weight: 600; border: none; cursor: pointer; transition: all 0.15s; }
        .btn-approve { background: #dcfce7; color: #16a34a; }
        .btn-approve:hover { background: #bbf7d0; }
        .btn-block { background: #fee2e2; color: #dc2626; }
        .btn-block:hover { background: #fecaca; }
        .empty { padding: 60px 20px; text-align: center; color: #94a3b8; }
        .empty .icon { font-size: 3rem; margin-bottom: 12px; }
        .empty .text { font-size: 1.1rem; }
        @media (max-width: 600px) {
            .navbar { padding: 0 12px; height: 48px; }
            .nav-links { display: none; }
            .container { padding: 12px; }
            .page-header h2 { font-size: 1.2rem; }
            .filter-bar { gap: 6px; }
            .filter-btn { padding: 6px 12px; font-size: 0.8rem; }
            .card-header { flex-direction: column; align-items: flex-start; gap: 8px; padding: 12px 16px; }
            .card-body { padding: 12px 16px; }
            .card-actions { padding: 10px 16px; }
        }
    </style>
</head>
<body>
    <nav class="navbar">
        <a href="/admin/" class="nav-brand">📧 <span><?= htmlspecialchars($siteName) ?></span></a>
        <div class="nav-links">
            <a href="/admin/">仪表盘</a>
            <a href="/admin/settings.php">设置</a>
            <a href="/admin/review.php" class="active">审核</a>
            <a href="/admin/logs.php">记录</a>
            <a href="/" target="_blank">前台</a>
        </div>
        <div class="nav-right">
            <span style="font-size:0.85rem;color:#64748b;">👤 <?= htmlspecialchars($admin['username']) ?></span>
            <a href="/admin/logout.php" class="btn-logout">退出</a>
        </div>
    </nav>

    <div class="container">
        <div class="page-header">
            <h2>🚫 违禁词审核</h2>
        </div>

        <div class="filter-bar">
            <a href="?filter=pending" class="filter-btn <?= $filter === 'pending' ? 'active' : '' ?>">⏳ 待处理 <span class="num"><?= $pendingCount ?></span></a>
            <a href="?filter=all" class="filter-btn <?= $filter === 'all' ? 'active' : '' ?>">全部 <span class="num"><?= $pendingCount + $approvedCount + $blockedCount ?></span></a>
            <a href="?filter=approved" class="filter-btn <?= $filter === 'approved' ? 'active' : '' ?>">✅ 已放行 <span class="num"><?= $approvedCount ?></span></a>
            <a href="?filter=blocked" class="filter-btn <?= $filter === 'blocked' ? 'active' : '' ?>">🚫 已拦截 <span class="num"><?= $blockedCount ?></span></a>
        </div>

        <?php if (empty($logs)): ?>
            <div class="empty">
                <div class="icon"><?= $filter === 'pending' ? '✅' : '📭' ?></div>
                <div class="text"><?= $filter === 'pending' ? '暂无待处理的违禁邮件，一切正常！' : '暂无记录' ?></div>
            </div>
        <?php else: ?>
            <?php foreach ($logs as $log): ?>
            <div class="card">
                <div class="card-header">
                    <div class="meta">
                        <span>发送者：<strong><?= $log['username'] ? htmlspecialchars($log['username']) : '匿名' ?></strong></span>
                        <span>收件人：<strong><?= htmlspecialchars($log['to_email']) ?></strong></span>
                        <span>时间：<?= htmlspecialchars($log['created_at']) ?></span>
                    </div>
                    <span class="status <?= $log['flag_status'] ?>"><?= $log['flag_status'] === 'pending' ? '⏳ 待处理' : ($log['flag_status'] === 'approved' ? '✅ 已放行' : '🚫 已拦截') ?></span>
                </div>
                <div class="card-body">
                    <div class="field">
                        <div class="field-label">主题</div>
                        <div class="field-value"><?= htmlspecialchars($log['subject']) ?></div>
                    </div>
                    <?php
                    // 从 error_msg 中提取违禁词
                    $bannedWordsStr = str_replace('违禁词: ', '', $log['error_msg'] ?? '');
                    $bannedWordsArr = array_filter(array_map('trim', explode(',', $bannedWordsStr)));
                    ?>
                    <div class="field">
                        <div class="field-label">触发词</div>
                        <div class="field-value">
                            <?php foreach ($bannedWordsArr as $w): ?>
                                <span class="status blocked" style="font-size:0.8rem;"><?= htmlspecialchars($w) ?></span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="field">
                        <div class="field-label">邮件内容</div>
                        <div class="content-preview">
                            <?php
                            $content = $log['content'] ?? '';
                            if (empty($content)) {
                                // 如果没有存内容，显示主题
                                $content = $log['subject'] ?? '(内容未记录)';
                            }
                            // 高亮违禁词
                            $highlighted = htmlspecialchars($content);
                            foreach ($bannedWordsArr as $w) {
                                $highlighted = str_ireplace(htmlspecialchars($w), '<span class="banned-word">' . htmlspecialchars($w) . '</span>', $highlighted);
                            }
                            echo $highlighted;
                            ?>
                        </div>
                    </div>
                    <div class="field">
                        <div class="field-label">邮件状态</div>
                        <div class="field-value">
                            <span class="status <?= $log['status'] ?>"><?= $log['status'] === 'success' ? '已发送' : ($log['status'] === 'failed' ? '发送失败' : '待发送') ?></span>
                        </div>
                    </div>
                </div>
                <?php if ($log['flag_status'] === 'pending'): ?>
                <div class="card-actions">
                    <form method="POST" style="display:inline;">
                        <input type="hidden" name="log_id" value="<?= $log['id'] ?>">
                        <input type="hidden" name="review_action" value="approve">
                        <?= csrfField() ?>
                        <button type="submit" class="btn btn-approve">✅ 放行（正常邮件）</button>
                    </form>
                    <form method="POST" style="display:inline;">
                        <input type="hidden" name="log_id" value="<?= $log['id'] ?>">
                        <input type="hidden" name="review_action" value="block">
                        <?= csrfField() ?>
                        <button type="submit" class="btn btn-block">🚫 拦截（确认违禁）</button>
                    </form>
                </div>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</body>
</html>
