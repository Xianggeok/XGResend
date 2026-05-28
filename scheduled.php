<?php
/**
 * 定时邮件管理页面
 */
header('Content-Type: text/html; charset=utf-8');
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/mail.php';

if (!isInstalled()) { header('Location: /setup.php'); exit; }
requireLogin();

$db = getDB();
$admin = getAdminUser();
$siteName = getSetting('site_name', '邮件系统');
$isAdmin = ($admin['role'] === 'admin');

// 处理取消操作
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_id'])) {
    requireCsrf();
    $cancelId = (int)$_POST['cancel_id'];
    if ($isAdmin) {
        $db->prepare("UPDATE scheduled_emails SET status='cancelled' WHERE id=? AND status='pending'")->execute([$cancelId]);
        $db->prepare("UPDATE email_logs SET status='cancelled' WHERE id=(SELECT log_id FROM scheduled_emails WHERE id=?)")->execute([$cancelId]);
    } else {
        $db->prepare("UPDATE scheduled_emails SET status='cancelled' WHERE id=? AND user_id=? AND status='pending'")->execute([$cancelId, $_SESSION['admin_id']]);
    }
    header('Location: /scheduled.php?cancelled=1');
    exit;
}

// 查询定时邮件
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;
$filter = $_GET['filter'] ?? 'all';

$where = ['1=1'];
$params = [];
if (!$isAdmin) {
    $where[] = 'se.user_id = ?';
    $params[] = $_SESSION['admin_id'];
}
if ($filter === 'pending') {
    $where[] = "se.status = 'pending'";
} elseif ($filter === 'sent') {
    $where[] = "se.status = 'sent'";
} elseif ($filter === 'failed') {
    $where[] = "se.status = 'failed'";
}
$whereSql = implode(' AND ', $where);

$countStmt = $db->prepare("SELECT COUNT(*) FROM scheduled_emails se WHERE $whereSql");
$countStmt->execute($params);
$total = $countStmt->fetchColumn();
$totalPages = max(1, ceil($total / $perPage));

$stmt = $db->prepare("
    SELECT se.*, el.to_email, el.cc, el.bcc, el.subject, el.status as log_status, el.message_id, a.username
    FROM scheduled_emails se
    JOIN email_logs el ON el.id = se.log_id
    LEFT JOIN admins a ON a.id = se.user_id
    WHERE $whereSql
    ORDER BY se.send_at DESC
    LIMIT $perPage OFFSET $offset
");
$stmt->execute($params);
$jobs = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 统计
$stats = [];
foreach (['pending', 'sent', 'failed', 'cancelled'] as $s) {
    $sc = $db->prepare("SELECT COUNT(*) FROM scheduled_emails se WHERE se.status = ?" . (!$isAdmin ? " AND se.user_id = ?" : ""));
    $params2 = $isAdmin ? [$s] : [$s, $_SESSION['admin_id']];
    $sc->execute($params2);
    $stats[$s] = $sc->fetchColumn();
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>定时邮件 — <?= htmlspecialchars($siteName) ?></title>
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
        .container { max-width: 1100px; margin: 0 auto; padding: 24px; }
        .page-header { margin-bottom: 24px; }
        .page-header h2 { font-size: 1.5rem; }
        .page-header p { color: #64748b; font-size: 0.9rem; margin-top: 4px; }
        .success { background: #e6f7ec; color: #0a7143; border: 1px solid #b3e6cc; padding: 12px 16px; border-radius: 12px; margin-bottom: 20px; font-weight: 500; }
        .stats { display: flex; gap: 12px; margin-bottom: 20px; flex-wrap: wrap; }
        .stat { background: white; border-radius: 12px; padding: 14px 20px; border: 1px solid #f1f5f9; min-width: 100px; text-align: center; }
        .stat .num { font-size: 1.5rem; font-weight: 700; }
        .stat .label { font-size: 0.8rem; color: #94a3b8; margin-top: 2px; }
        .stat .num.orange { color: #f59e0b; } .stat .num.green { color: #22c55e; } .stat .num.red { color: #ef4444; } .stat .num.gray { color: #94a3b8; }
        .filters { display: flex; gap: 8px; margin-bottom: 20px; flex-wrap: wrap; }
        .filter-btn { padding: 8px 16px; background: white; border: 1px solid #e2e8f0; border-radius: 20px; font-size: 0.85rem; color: #64748b; text-decoration: none; }
        .filter-btn:hover { border-color: #3b82f6; color: #3b82f6; }
        .filter-btn.active { background: #3b82f6; color: white; border-color: #3b82f6; }
        .panel { background: white; border-radius: 16px; box-shadow: 0 1px 3px rgba(0,0,0,0.06); border: 1px solid #f1f5f9; overflow: hidden; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 12px 16px; text-align: left; font-size: 0.85rem; border-bottom: 1px solid #f8fafc; }
        th { color: #94a3b8; font-weight: 600; font-size: 0.8rem; text-transform: uppercase; background: #fafbfc; }
        .badge { padding: 3px 10px; border-radius: 20px; font-size: 0.75rem; font-weight: 600; display: inline-block; }
        .badge.pending { background: #fef3c7; color: #d97706; } .badge.sent { background: #dcfce7; color: #16a34a; }
        .badge.failed { background: #fee2e2; color: #dc2626; } .badge.cancelled { background: #f1f5f9; color: #64748b; }
        .btn { padding: 6px 14px; border-radius: 8px; font-size: 0.8rem; font-weight: 600; cursor: pointer; border: none; display: inline-flex; align-items: center; gap: 4px; }
        .btn-danger { background: #fee2e2; color: #dc2626; } .btn-danger:hover { background: #fecaca; }
        .empty { padding: 40px; text-align: center; color: #94a3b8; }
        .empty .icon { font-size: 2rem; margin-bottom: 8px; }
        .inline-form { display: inline; }
        .pagination { display: flex; gap: 6px; justify-content: center; margin-top: 20px; }
        .pagination a, .pagination span { padding: 6px 12px; border-radius: 8px; font-size: 0.85rem; text-decoration: none; color: #64748b; border: 1px solid #e2e8f0; }
        .pagination span.current { background: #3b82f6; color: white; border-color: #3b82f6; }
        .pagination a:hover { background: #f1f5f9; }
        @media (max-width: 600px) {
            .navbar { padding: 0 12px; height: 48px; }
            .nav-links { display: none; }
            .container { padding: 12px; }
            .stats { gap: 8px; }
            .stat { padding: 10px 14px; min-width: 70px; }
            .stat .num { font-size: 1.2rem; }
            table { font-size: 0.8rem; }
            th, td { padding: 8px 10px; white-space: nowrap; }
        }
    </style>
</head>
<body>
    <nav class="navbar">
        <a href="/" class="nav-brand">📧 <span><?= htmlspecialchars($siteName) ?></span></a>
        <div class="nav-links">
            <a href="/">发邮件</a>
            <a href="/scheduled.php" class="active">定时邮件</a>
            <?php if ($isAdmin): ?><a href="/admin/">后台</a><?php endif; ?>
        </div>
        <div class="nav-right">
            <span style="font-size:0.85rem;color:#64748b;">👤 <?= htmlspecialchars($admin['username']) ?></span>
            <a href="/admin/logout.php" class="btn-logout">退出</a>
        </div>
    </nav>

    <div class="container">
        <div class="page-header">
            <h2>⏰ 定时邮件</h2>
            <p>查看和管理已安排的定时发送邮件</p>
        </div>

        <?php if (isset($_GET['cancelled'])): ?>
            <div class="success">✅ 定时邮件已取消</div>
        <?php endif; ?>

        <div class="stats">
            <div class="stat"><div class="num orange"><?= $stats['pending'] ?></div><div class="label">待发送</div></div>
            <div class="stat"><div class="num green"><?= $stats['sent'] ?></div><div class="label">已发送</div></div>
            <div class="stat"><div class="num red"><?= $stats['failed'] ?></div><div class="label">失败</div></div>
            <div class="stat"><div class="num gray"><?= $stats['cancelled'] ?></div><div class="label">已取消</div></div>
        </div>

        <div class="filters">
            <a href="?filter=all" class="filter-btn <?= $filter === 'all' ? 'active' : '' ?>">全部</a>
            <a href="?filter=pending" class="filter-btn <?= $filter === 'pending' ? 'active' : '' ?>">待发送</a>
            <a href="?filter=sent" class="filter-btn <?= $filter === 'sent' ? 'active' : '' ?>">已发送</a>
            <a href="?filter=failed" class="filter-btn <?= $filter === 'failed' ? 'active' : '' ?>">失败</a>
        </div>

        <?php if (empty($jobs)): ?>
            <div class="panel"><div class="empty"><div class="icon">📭</div><div>暂无定时邮件</div></div></div>
        <?php else: ?>
            <div class="panel">
                <table>
                    <thead>
                        <tr><th>计划时间</th><th>收件人</th><th>主题</th><th>状态</th><th>重试</th><th>操作</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($jobs as $job): ?>
                        <tr>
                            <td style="white-space:nowrap;"><?= htmlspecialchars($job['send_at']) ?></td>
                            <td><?= htmlspecialchars($job['to_email']) ?></td>
                            <td><?= htmlspecialchars(mb_strimwidth($job['subject'], 0, 30, '...')) ?></td>
                            <td>
                                <span class="badge <?= $job['status'] ?>">
                                    <?php
                                    $labels = ['pending'=>'待发送','sent'=>'已发送','failed'=>'失败','cancelled'=>'已取消'];
                                    echo $labels[$job['status']] ?? $job['status'];
                                    ?>
                                </span>
                                <?php if (!empty($job['last_error'])): ?>
                                    <div style="font-size:0.75rem;color:#ef4444;margin-top:2px;"><?= htmlspecialchars($job['last_error']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= $job['retry_count'] ?> / <?= $job['max_retries'] ?></td>
                            <td>
                                <?php if ($job['status'] === 'pending'): ?>
                                    <form method="POST" class="inline-form" onsubmit="return confirm('确定取消这封定时邮件？')">
                                        <input type="hidden" name="_csrf_token" value="<?= csrfToken() ?>">
                                        <input type="hidden" name="cancel_id" value="<?= $job['id'] ?>">
                                        <button type="submit" class="btn btn-danger">取消</button>
                                    </form>
                                <?php elseif ($job['status'] === 'failed'): ?>
                                    <span style="color:#94a3b8;font-size:0.8rem;">请手动重发</span>
                                <?php else: ?>
                                    <span style="color:#94a3b8;font-size:0.8rem;">-</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($totalPages > 1): ?>
            <div class="pagination">
                <?php if ($page > 1): ?>
                    <a href="?filter=<?= $filter ?>&page=<?= $page-1 ?>">← 上一页</a>
                <?php endif; ?>
                <?php for ($p = max(1, $page-3); $p <= min($totalPages, $page+3); $p++): ?>
                    <?php if ($p === $page): ?>
                        <span class="current"><?= $p ?></span>
                    <?php else: ?>
                        <a href="?filter=<?= $filter ?>&page=<?= $p ?>"><?= $p ?></a>
                    <?php endif; ?>
                <?php endfor; ?>
                <?php if ($page < $totalPages): ?>
                    <a href="?filter=<?= $filter ?>&page=<?= $page+1 ?>">下一页 →</a>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</body>
</html>
