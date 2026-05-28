<?php
/**
 * 草稿 CRUD API
 * AJAX 接口，返回 JSON
 */
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';

if (!isInstalled()) { jsonResp(['error' => '未安装'], 500); }

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$db = getDB();
if (!$db) { jsonResp(['error' => '数据库错误'], 500); }

$userId = isLoggedIn() ? $_SESSION['admin_id'] : null;
$sessionId = session_id();

// CSRF 检查（仅 POST）
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
}

switch ($action) {
    case 'save':
        saveDraft($db, $userId, $sessionId);
        break;
    case 'load':
        loadDraft($db, $userId, $sessionId);
        break;
    case 'delete':
        deleteDraft($db, $userId, $sessionId);
        break;
    case 'list':
        listDrafts($db, $userId, $sessionId);
        break;
    default:
        jsonResp(['error' => '未知操作'], 400);
}

function saveDraft($db, $userId, $sessionId) {
    $draftId = (int)($_POST['draft_id'] ?? 0);
    $toEmail = trim($_POST['to_email'] ?? '');
    $cc = trim($_POST['cc'] ?? '');
    $bcc = trim($_POST['bcc'] ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $content = trim($_POST['content'] ?? '');
    $attachmentsMeta = trim($_POST['attachments_meta'] ?? '');

    // 空草稿不保存
    if (empty($toEmail) && empty($subject) && empty($content)) {
        jsonResp(['ok' => true, 'skipped' => true]);
    }

    // 限制每个用户/会话最多 10 条草稿
    $where = $userId ? "user_id = ?" : "session_id = ?";
    $param = $userId ?: $sessionId;
    $count = $db->prepare("SELECT COUNT(*) FROM drafts WHERE $where");
    $count->execute([$param]);
    $total = $count->fetchColumn();

    if ($draftId > 0) {
        // 更新现有草稿
        $stmt = $db->prepare("UPDATE drafts SET to_email=?, cc=?, bcc=?, subject=?, content=?, attachments_meta=?, updated_at=CURRENT_TIMESTAMP WHERE id=? AND ($where)");
        $stmt->execute([$toEmail, $cc, $bcc, $subject, $content, $attachmentsMeta, $draftId, $param]);
        jsonResp(['ok' => true, 'draft_id' => $draftId]);
    } else {
        // 新建草稿
        if ($total >= 10) {
            // 删除最旧的草稿
            $db->prepare("DELETE FROM drafts WHERE $where ORDER BY updated_at ASC LIMIT 1")->execute([$param]);
        }
        $stmt = $db->prepare("INSERT INTO drafts (user_id, session_id, to_email, cc, bcc, subject, content, attachments_meta) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$userId, $sessionId, $toEmail, $cc, $bcc, $subject, $content, $attachmentsMeta]);
        jsonResp(['ok' => true, 'draft_id' => $db->lastInsertId()]);
    }
}

function loadDraft($db, $userId, $sessionId) {
    $draftId = (int)($_GET['draft_id'] ?? 0);
    if ($draftId <= 0) { jsonResp(['error' => '缺少 draft_id'], 400); }

    $where = $userId ? "user_id = ?" : "session_id = ?";
    $param = $userId ?: $sessionId;
    $stmt = $db->prepare("SELECT * FROM drafts WHERE id = ? AND $where");
    $stmt->execute([$draftId, $param]);
    $draft = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$draft) { jsonResp(['error' => '草稿不存在'], 404); }
    jsonResp(['ok' => true, 'draft' => $draft]);
}

function deleteDraft($db, $userId, $sessionId) {
    $draftId = (int)($_POST['draft_id'] ?? $_GET['draft_id'] ?? 0);
    if ($draftId <= 0) { jsonResp(['error' => '缺少 draft_id'], 400); }

    $where = $userId ? "user_id = ?" : "session_id = ?";
    $param = $userId ?: $sessionId;
    $db->prepare("DELETE FROM drafts WHERE id = ? AND $where")->execute([$draftId, $param]);
    jsonResp(['ok' => true]);
}

function listDrafts($db, $userId, $sessionId) {
    $where = $userId ? "user_id = ?" : "session_id = ?";
    $param = $userId ?: $sessionId;
    $stmt = $db->prepare("SELECT id, to_email, cc, bcc, subject, substr(content,1,100) as preview, updated_at FROM drafts WHERE $where ORDER BY updated_at DESC LIMIT 10");
    $stmt->execute([$param]);
    $drafts = $stmt->fetchAll(PDO::FETCH_ASSOC);
    jsonResp(['ok' => true, 'drafts' => $drafts]);
}

function jsonResp($data, $code = 200) {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
