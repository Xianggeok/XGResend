<?php
/**
 * 后台仪表盘 — 管理员看全部用户统计 + 违禁词警告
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

// 个人统计
$mySent = $db->prepare("SELECT COUNT(*) FROM email_logs WHERE user_id=? AND status='success'"); $mySent->execute([$userId]); $mySent = $mySent->fetchColumn();
$myFailed = $db->prepare("SELECT COUNT(*) FROM email_logs WHERE user_id=? AND status='failed'"); $myFailed->execute([$userId]); $myFailed = $myFailed->fetchColumn();
$myTotal = $db->prepare("SELECT COUNT(*) FROM email_logs WHERE user_id=?"); $myTotal->execute([$userId]); $myTotal = $myTotal->fetchColumn();

// 管理员：全部用户统计
$allUserStats = [];
$flaggedLogs = [];
$totalFlagged = 0;
if ($isAdmin) {
    $allUserStats = $db->query("
        SELECT a.id, a.username, a.email, a.role, a.enabled,
            COALESCE(s.cnt, 0) as sent,
            COALESCE(f.cnt, 0) as failed,
            COALESCE(t.cnt, 0) as total
        FROM admins a
        LEFT JOIN (SELECT user_id, COUNT(*) as cnt FROM email_logs WHERE status='success' GROUP BY user_id) s ON s.user_id = a.id
        LEFT JOIN (SELECT user_id, COUNT(*) as cnt FROM email_logs WHERE status='failed' GROUP BY user_id) f ON f.user_id = a.id
        LEFT JOIN (SELECT user_id, COUNT(*) as cnt FROM email_logs GROUP BY user_id) t ON t.user_id = a.id
        ORDER BY a.id
    ")->fetchAll(PDO::FETCH_ASSOC);

    // 匿名发送统计
    $anonTotal = $db->query("SELECT COUNT(*) FROM email_logs WHERE is_anonymous = 1")->fetchColumn();
    $anonSent = $db->query("SELECT COUNT(*) FROM email_logs WHERE is_anonymous = 1 AND status='success'")->fetchColumn();

    // 违禁词警告
    $totalFlagged = $db->query("SELECT COUNT(*) FROM email_logs WHERE flagged = 1 AND flag_status = 'pending'")->fetchColumn();
    $flaggedLogs = $db->query("
        SELECT l.*, a.username
        FROM email_logs l
        LEFT JOIN admins a ON a.id = l.user_id
        WHERE l.flagged = 1
        ORDER BY l.id DESC
        LIMIT 20
    ")->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>后台管理 — <?= htmlspecialchars($siteName) ?></title>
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
        .nav-right .user { font-size: 0.85rem; color: #64748b; }
        .nav-right .btn-logout { padding: 6px 14px; background: #fee2e2; color: #dc2626; border: none; border-radius: 8px; font-size: 0.85rem; cursor: pointer; text-decoration: none; }
        .container { max-width: 1100px; margin: 0 auto; padding: 24px; }
        .page-header { margin-bottom: 24px; }
        .page-header h2 { font-size: 1.5rem; }
        .page-header p { color: #64748b; font-size: 0.9rem; margin-top: 4px; }
        .stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 16px; margin-bottom: 28px; }
        .stat-card { background: white; border-radius: 16px; padding: 20px; box-shadow: 0 1px 3px rgba(0,0,0,0.06); border: 1px solid #f1f5f9; }
        .stat-card .label { font-size: 0.85rem; color: #94a3b8; margin-bottom: 4px; }
        .stat-card .value { font-size: 1.8rem; font-weight: 700; }
        .stat-card .value.green { color: #22c55e; } .stat-card .value.red { color: #ef4444; } .stat-card .value.blue { color: #3b82f6; } .stat-card .value.orange { color: #f59e0b; }
        .alert { padding: 14px 18px; border-radius: 12px; font-size: 0.9rem; margin-bottom: 20px; display: flex; align-items: center; gap: 10px; }
        .alert.warn { background: #fffbeb; color: #92400e; border: 1px solid #fde68a; }
        .alert.danger { background: #fef2f2; color: #dc2626; border: 1px solid #fecaca; }
        .panel { background: white; border-radius: 16px; box-shadow: 0 1px 3px rgba(0,0,0,0.06); border: 1px solid #f1f5f9; overflow: hidden; margin-bottom: 20px; }
        .panel-header { padding: 16px 24px; border-bottom: 1px solid #f1f5f9; font-weight: 600; font-size: 1rem; display: flex; align-items: center; gap: 8px; }
        .panel-header .count { background: #f1f5f9; color: #64748b; padding: 2px 10px; border-radius: 20px; font-size: 0.8rem; }
        .panel-header .count.danger { background: #fee2e2; color: #dc2626; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 12px 16px; text-align: left; font-size: 0.85rem; border-bottom: 1px solid #f8fafc; }
        th { color: #94a3b8; font-weight: 600; font-size: 0.8rem; text-transform: uppercase; background: #fafbfc; }
        .badge { padding: 3px 10px; border-radius: 20px; font-size: 0.75rem; font-weight: 600; }
        .badge.admin { background: #fef3c7; color: #d97706; } .badge.user { background: #e0e7ff; color: #4338ca; }
        .badge.active { background: #dcfce7; color: #16a34a; } .badge.disabled { background: #fee2e2; color: #dc2626; }
        .badge.success { background: #dcfce7; color: #16a34a; } .badge.failed { background: #fee2e2; color: #dc2626; } .badge.flagged { background: #fef2f2; color: #dc2626; }
        .empty { padding: 40px; text-align: center; color: #94a3b8; }
        .empty .icon { font-size: 2rem; margin-bottom: 8px; }
        .quick-actions { display: flex; gap: 12px; margin-bottom: 24px; flex-wrap: wrap; }
        .quick-btn { padding: 10px 20px; background: white; border: 1px solid #e2e8f0; border-radius: 10px; font-size: 0.9rem; color: #334155; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; }
        .quick-btn:hover { border-color: #3b82f6; color: #3b82f6; background: #eff6ff; }
        .flagged-detail { font-size: 0.8rem; color: #94a3b8; margin-top: 4px; }
        @media (max-width: 600px) {
            .navbar { padding: 0 12px; height: 48px; }
            .nav-links { display: none; }
            .nav-brand { font-size: 0.95rem; }
            .container { padding: 12px; }
            .page-header h2 { font-size: 1.2rem; }
            .page-header p { font-size: 0.8rem; }
            .stats { grid-template-columns: 1fr 1fr; gap: 10px; }
            .stat-card { padding: 14px; }
            .stat-card .value { font-size: 1.4rem; }
            .quick-actions { gap: 8px; }
            .quick-btn { padding: 8px 14px; font-size: 0.8rem; }
            .panel { border-radius: 12px; overflow-x: auto; }
            .panel-header { padding: 12px 16px; font-size: 0.9rem; }
            table { font-size: 0.8rem; }
            th, td { padding: 8px 10px; white-space: nowrap; }
            .alert { padding: 10px 14px; font-size: 0.8rem; }
        }
    </style>
</head>
<body>
    <nav class="navbar">
        <a href="/admin/" class="nav-brand">📧 <span><?= htmlspecialchars($siteName) ?></span></a>
        <div class="nav-links">
            <a href="/admin/" class="active">仪表盘</a>
            <a href="/admin/settings.php">设置</a>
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
        <div class="page-header">
            <h2>📊 仪表盘</h2>
            <p>欢迎回来，<?= htmlspecialchars($admin['username']) ?>！上次登录：<?= $admin['last_login'] ? htmlspecialchars($admin['last_login']) : '首次登录' ?></p>
        </div>

        <?php if (!$hasKey): ?>
            <div class="alert warn">⚠️ 你还没有配置 API Key。<a href="/admin/settings.php" style="color:#92400e;font-weight:600;">去配置 →</a></div>
        <?php endif; ?>

        <?php if ($isAdmin && $totalFlagged > 0): ?>
            <div class="alert danger">🚨 有 <strong><?= $totalFlagged ?></strong> 条邮件待审核 <a href="/admin/review.php" style="color:#dc2626;font-weight:600;">去处理 →</a></div>
        <?php endif; ?>

        <div class="quick-actions">
            <a href="/" class="quick-btn">✉️ 发送邮件</a>
            <a href="/admin/settings.php" class="quick-btn">⚙️ 系统设置</a>
            <a href="/admin/settings.php#api-key" class="quick-btn">🔑 API Key 管理</a>
            <?php if ($isAdmin): ?>
                <a href="/admin/settings.php#users" class="quick-btn">👥 用户管理</a>
                <a href="/admin/settings.php#banned-words" class="quick-btn">🚫 违禁词配置</a>
            <?php endif; ?>
        </div>

        <!-- 个人统计 -->
        <div class="stats">
            <div class="stat-card"><div class="label">我的成功</div><div class="value green"><?= $mySent ?></div></div>
            <div class="stat-card"><div class="label">我的失败</div><div class="value red"><?= $myFailed ?></div></div>
            <div class="stat-card"><div class="label">我的总计</div><div class="value blue"><?= $myTotal ?></div></div>
            <?php if ($isAdmin): ?>
                <div class="stat-card"><div class="label">匿名发送</div><div class="value orange"><?= $anonSent ?> / <?= $anonTotal ?></div></div>
                <div class="stat-card"><div class="label">待审核</div><div class="value red"><?= $totalFlagged ?></div></div>
            <?php endif; ?>
        </div>

        <?php if ($isAdmin): ?>

        <!-- 全部用户发送统计 -->
        <div class="panel">
            <div class="panel-header">👥 全部用户发送统计 <span class="count"><?= count($allUserStats) ?> 人</span></div>
            <table>
                <thead>
                    <tr><th>用户名</th><th>邮箱</th><th>角色</th><th>状态</th><th>成功</th><th>失败</th><th>总计</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($allUserStats as $u): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($u['username']) ?></strong></td>
                        <td><?= $u['email'] ? htmlspecialchars($u['email']) : '<span style="color:#94a3b8">-</span>' ?></td>
                        <td><span class="badge <?= $u['role'] ?>"><?= $u['role'] === 'admin' ? '管理员' : '用户' ?></span></td>
                        <td><span class="badge <?= $u['enabled'] ? 'active' : 'disabled' ?>"><?= $u['enabled'] ? '正常' : '禁用' ?></span></td>
                        <td style="color:#22c55e;font-weight:600;"><?= $u['sent'] ?></td>
                        <td style="color:#ef4444;"><?= $u['failed'] ?></td>
                        <td><strong><?= $u['total'] ?></strong></td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if ($anonTotal > 0): ?>
                    <tr style="background:#fffbeb;">
                        <td><em>匿名用户</em></td>
                        <td><span style="color:#94a3b8">未登录</span></td>
                        <td>-</td>
                        <td>-</td>
                        <td style="color:#22c55e;"><?= $anonSent ?></td>
                        <td style="color:#ef4444;"><?= $anonTotal - $anonSent ?></td>
                        <td><strong><?= $anonTotal ?></strong></td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- 违禁词审核 -->
        <div class="panel">
            <div class="panel-header">🚫 违禁词审核 <?php if ($totalFlagged > 0): ?><span class="count danger"><?= $totalFlagged ?> 待处理</span><?php endif; ?></div>
            <?php if ($totalFlagged > 0): ?>
                <div style="padding:24px;text-align:center;">
                    <div style="font-size:2rem;margin-bottom:12px;">⚠️</div>
                    <p style="color:#64748b;margin-bottom:16px;">有 <?= $totalFlagged ?> 条邮件触发了违禁词检测，需要你审核处理</p>
                    <a href="/admin/review.php" style="display:inline-block;padding:12px 28px;background:linear-gradient(135deg,#ef4444,#dc2626);color:white;border-radius:10px;text-decoration:none;font-weight:600;font-size:0.95rem;">查看并处理 →</a>
                </div>
            <?php else: ?>
                <div class="empty"><div class="icon">✅</div><div>暂无待处理的违禁邮件</div></div>
            <?php endif; ?>
        </div>

        <?php endif; ?>

        <!-- 我的最近记录 -->
        <?php
        $myLogs = $db->prepare("SELECT * FROM email_logs WHERE user_id=? ORDER BY id DESC LIMIT 10");
        $myLogs->execute([$userId]);
        $myLogs = $myLogs->fetchAll(PDO::FETCH_ASSOC);
        ?>
        <div class="panel">
            <div class="panel-header">📋 我的发送记录</div>
            <?php if (empty($myLogs)): ?>
                <div class="empty"><div class="icon">📭</div><div>暂无发送记录</div></div>
            <?php else: ?>
                <table>
                    <thead><tr><th>收件人</th><th>主题</th><th>状态</th><th>时间</th></tr></thead>
                    <tbody>
                        <?php foreach ($myLogs as $log): ?>
                        <tr>
                            <td><?= htmlspecialchars($log['to_email']) ?></td>
                            <td><?= htmlspecialchars(mb_strimwidth($log['subject'], 0, 30, '...')) ?></td>
                            <td><span class="badge <?= ($log['flag_status'] ?? '') === 'blocked' ? 'flagged' : $log['status'] ?>"><?= ($log['flag_status'] ?? '') === 'blocked' ? '已拦截' : ($log['status'] === 'success' ? '成功' : ($log['status'] === 'failed' ? '失败' : '待发送')) ?></span></td>
                            <td><?= htmlspecialchars($log['created_at']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
