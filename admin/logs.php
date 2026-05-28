<?php
/**
 * 发送记录查看页（管理员）
 * 可查看所有用户发送的邮件内容
 */
header('Content-Type: text/html; charset=utf-8');
require_once __DIR__ . '/../includes/auth.php';

if (!isInstalled()) { header('Location: /setup.php'); exit; }
requireAdmin();

$db = getDB();
$admin = getAdminUser();
$siteName = getSetting('site_name', '邮件系统');

// 筛选
$filterUser = $_GET['user'] ?? '';
$filterStatus = $_GET['status'] ?? '';
$search = $_GET['q'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

// 构建查询
$where = ['1=1'];
$params = [];
if ($filterUser !== '') {
    if ($filterUser === 'anon') {
        $where[] = 'l.is_anonymous = 1';
    } else {
        $where[] = 'l.user_id = ?';
        $params[] = (int)$filterUser;
    }
}
if ($filterStatus !== '' && in_array($filterStatus, ['success', 'failed', 'pending'])) {
    $where[] = 'l.status = ?';
    $params[] = $filterStatus;
}
if ($search !== '') {
    $where[] = '(l.subject LIKE ? OR l.to_email LIKE ? OR l.content LIKE ?)';
    $escapedSearch = escapeLike($search);
    $params[] = "%$escapedSearch%";
    $params[] = "%$escapedSearch%";
    $params[] = "%$escapedSearch%";
}
$whereSql = implode(' AND ', $where);

// 总数
$countStmt = $db->prepare("SELECT COUNT(*) FROM email_logs l WHERE $whereSql");
$countStmt->execute($params);
$total = $countStmt->fetchColumn();
$totalPages = max(1, ceil($total / $perPage));

// 查询
$stmt = $db->prepare("
    SELECT l.*, a.username
    FROM email_logs l
    LEFT JOIN admins a ON a.id = l.user_id
    WHERE $whereSql
    ORDER BY l.id DESC
    LIMIT $perPage OFFSET $offset
");
$stmt->execute($params);
$logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 用户列表（用于筛选）
$users = $db->query('SELECT id, username FROM admins ORDER BY username')->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>发送记录 — <?= htmlspecialchars($siteName) ?></title>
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
        .page-header { margin-bottom: 20px; }
        .page-header h2 { font-size: 1.5rem; }
        .filter-bar { background: white; border-radius: 12px; padding: 16px 20px; margin-bottom: 20px; box-shadow: 0 1px 3px rgba(0,0,0,0.06); border: 1px solid #f1f5f9; display: flex; gap: 12px; flex-wrap: wrap; align-items: end; }
        .filter-bar .field label { display: block; font-size: 0.75rem; color: #94a3b8; margin-bottom: 4px; font-weight: 600; }
        .filter-bar select, .filter-bar input { padding: 8px 12px; border: 2px solid #e2e8f0; border-radius: 8px; font-size: 0.85rem; outline: none; }
        .filter-bar select:focus, .filter-bar input:focus { border-color: #3b82f6; }
        .filter-bar .btn { padding: 8px 16px; background: #3b82f6; color: white; border: none; border-radius: 8px; font-size: 0.85rem; font-weight: 600; cursor: pointer; }
        .filter-bar .btn-ghost { background: white; color: #64748b; border: 1px solid #e2e8f0; }
        .panel { background: white; border-radius: 16px; box-shadow: 0 1px 3px rgba(0,0,0,0.06); border: 1px solid #f1f5f9; overflow: hidden; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 12px 16px; text-align: left; font-size: 0.85rem; border-bottom: 1px solid #f8fafc; }
        th { color: #94a3b8; font-weight: 600; font-size: 0.8rem; text-transform: uppercase; background: #fafbfc; }
        .badge { padding: 3px 10px; border-radius: 20px; font-size: 0.75rem; font-weight: 600; }
        .badge.success { background: #dcfce7; color: #16a34a; } .badge.failed { background: #fee2e2; color: #dc2626; }
        .badge.pending { background: #fef3c7; color: #d97706; } .badge.blocked { background: #fee2e2; color: #dc2626; }
        .badge.approved { background: #dcfce7; color: #16a34a; }
        .content-toggle { color: #3b82f6; cursor: pointer; font-size: 0.8rem; font-weight: 600; border: none; background: none; }
        .content-toggle:hover { text-decoration: underline; }
        .content-box { display: none; margin-top: 8px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px; font-size: 0.8rem; line-height: 1.6; max-height: 200px; overflow-y: auto; word-break: break-all; }
        .content-box.show { display: block; }
        .empty { padding: 60px 20px; text-align: center; color: #94a3b8; }
        .empty .icon { font-size: 2.5rem; margin-bottom: 10px; }
        .pagination { display: flex; justify-content: center; gap: 6px; margin-top: 20px; }
        .pagination a, .pagination span { padding: 6px 12px; border-radius: 8px; font-size: 0.85rem; text-decoration: none; color: #64748b; border: 1px solid #e2e8f0; }
        .pagination span.current { background: #3b82f6; color: white; border-color: #3b82f6; }
        .pagination a:hover { background: #f1f5f9; }
        .total-info { font-size: 0.85rem; color: #94a3b8; margin-bottom: 12px; }
        @media (max-width: 600px) {
            .navbar { padding: 0 12px; height: 48px; }
            .nav-links { display: none; }
            .container { padding: 12px; }
            .filter-bar { padding: 12px; gap: 8px; }
            .filter-bar select, .filter-bar input { width: 100%; }
            th, td { padding: 8px 10px; font-size: 0.8rem; }
            table { font-size: 0.8rem; }
        }
    </style>
</head>
<body>
    <nav class="navbar">
        <a href="/admin/" class="nav-brand">📧 <span><?= htmlspecialchars($siteName) ?></span></a>
        <div class="nav-links">
            <a href="/admin/">仪表盘</a>
            <a href="/admin/settings.php">设置</a>
            <a href="/admin/review.php">审核</a>
            <a href="/admin/logs.php" class="active">记录</a>
            <a href="/scheduled.php">定时</a>
            <a href="/" target="_blank">前台</a>
        </div>
        <div class="nav-right">
            <span style="font-size:0.85rem;color:#64748b;">👤 <?= htmlspecialchars($admin['username']) ?></span>
            <a href="/admin/logout.php" class="btn-logout">退出</a>
        </div>
    </nav>

    <div class="container">
        <div class="page-header"><h2>📋 发送记录</h2></div>

        <form class="filter-bar" method="GET">
            <div class="field">
                <label>用户</label>
                <select name="user">
                    <option value="">全部用户</option>
                    <option value="anon" <?= $filterUser === 'anon' ? 'selected' : '' ?>>匿名</option>
                    <?php foreach ($users as $u): ?>
                        <option value="<?= $u['id'] ?>" <?= $filterUser == $u['id'] ? 'selected' : '' ?>><?= htmlspecialchars($u['username']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label>状态</label>
                <select name="status">
                    <option value="">全部状态</option>
                    <option value="success" <?= $filterStatus === 'success' ? 'selected' : '' ?>>成功</option>
                    <option value="failed" <?= $filterStatus === 'failed' ? 'selected' : '' ?>>失败</option>
                    <option value="pending" <?= $filterStatus === 'pending' ? 'selected' : '' ?>>待审核</option>
                </select>
            </div>
            <div class="field">
                <label>搜索</label>
                <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="主题/收件人/内容">
            </div>
            <button type="submit" class="btn">筛选</button>
            <a href="/admin/logs.php" class="btn btn-ghost">重置</a>
        </form>

        <div class="total-info">共 <?= $total ?> 条记录</div>

        <?php if (empty($logs)): ?>
            <div class="panel"><div class="empty"><div class="icon">📭</div><div>暂无记录</div></div></div>
        <?php else: ?>
            <div class="panel">
                <table>
                    <thead>
                        <tr><th>时间</th><th>发送者</th><th>收件人</th><th>抄送/密送</th><th>主题</th><th>附件</th><th>重试</th><th>状态</th><th>内容</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($logs as $i => $log): ?>
                        <tr>
                            <td style="white-space:nowrap;font-size:0.8rem;"><?= htmlspecialchars($log['created_at']) ?></td>
                            <td><?= $log['username'] ? htmlspecialchars($log['username']) : '<em style="color:#94a3b8">匿名</em>' ?></td>
                            <td style="max-width:120px;overflow:hidden;text-overflow:ellipsis;word-break:break-all;"><?= htmlspecialchars($log['to_email']) ?></td>
                            <td style="font-size:0.8rem;max-width:100px;">
                                <?php
                                $ccBcc = [];
                                if (!empty($log['cc'])) $ccBcc[] = 'CC:' . htmlspecialchars($log['cc']);
                                if (!empty($log['bcc'])) $ccBcc[] = 'BCC:' . htmlspecialchars($log['bcc']);
                                echo $ccBcc ? implode('<br>', $ccBcc) : '<span style="color:#cbd5e1;">-</span>';
                                ?>
                            </td>
                            <td><?= htmlspecialchars(mb_strimwidth($log['subject'], 0, 25, '...')) ?></td>
                            <td style="text-align:center;"><?= $log['attachment_count'] > 0 ? '📎' . $log['attachment_count'] : '<span style="color:#cbd5e1;">-</span>' ?></td>
                            <td style="text-align:center;"><?= $log['retry_count'] > 0 ? '<span style="color:#f59e0b;">×' . $log['retry_count'] . '</span>' : '<span style="color:#cbd5e1;">-</span>' ?></td>
                            <td>
                                <?php
                                $flagStatus = $log['flag_status'] ?? '';
                                if ($flagStatus === 'pending') echo '<span class="badge pending">待审核</span>';
                                elseif ($flagStatus === 'blocked') echo '<span class="badge blocked">已拦截</span>';
                                elseif ($log['status'] === 'success') echo '<span class="badge success">成功</span>';
                                elseif ($log['status'] === 'failed') echo '<span class="badge failed">失败</span>';
                                else echo '<span class="badge pending">' . $log['status'] . '</span>';
                                ?>
                            </td>
                            <td>
                                <?php if (!empty($log['content'])): ?>
                                    <button class="content-toggle" onclick="toggleContent(this)">展开</button>
                                    <div class="content-box"><?= htmlspecialchars($log['content']) ?></div>
                                <?php else: ?>
                                    <span style="color:#94a3b8;font-size:0.8rem;">-</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- 分页 -->
            <?php if ($totalPages > 1): ?>
            <div class="pagination">
                <?php if ($page > 1): ?>
                    <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>">← 上一页</a>
                <?php endif; ?>
                <?php
                $start = max(1, $page - 3);
                $end = min($totalPages, $page + 3);
                for ($p = $start; $p <= $end; $p++):
                ?>
                    <?php if ($p === $page): ?>
                        <span class="current"><?= $p ?></span>
                    <?php else: ?>
                        <a href="?<?= http_build_query(array_merge($_GET, ['page' => $p])) ?>"><?= $p ?></a>
                    <?php endif; ?>
                <?php endfor; ?>
                <?php if ($page < $totalPages): ?>
                    <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>">下一页 →</a>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <script>
        function toggleContent(btn) {
            const box = btn.nextElementSibling;
            if (box.classList.contains('show')) {
                box.classList.remove('show');
                btn.textContent = '展开';
            } else {
                box.classList.add('show');
                btn.textContent = '收起';
            }
        }
    </script>
</body>
</html>
