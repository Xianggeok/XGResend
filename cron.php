<?php
/**
 * 定时邮件发送 + 失败重试 cron 脚本
 * 
 * 使用方法：
 *   每分钟调用一次：* * * * * php /path/to/cron.php
 *   或通过 web 访问：https://your-domain.com/cron.php?token=YOUR_SECRET_TOKEN
 * 
 * 可选参数：
 *   --max=N     每次最多处理 N 封邮件（默认 50）
 *   --retry     同时重试失败的邮件
 */

// Web 访问需要 token 验证
if (php_sapi_name() !== 'cli') {
    header('Content-Type: text/plain; charset=utf-8');
    $token = $_GET['token'] ?? '';
    $cronToken = getenv('CRON_TOKEN') ?: '';
    if (empty($cronToken)) {
        // 从数据库读取
        require_once __DIR__ . '/includes/db.php';
        if (isInstalled()) {
            $cronToken = getSetting('cron_token', '');
        }
    }
    if (empty($cronToken) || !hash_equals($cronToken, $token)) {
        http_response_code(403);
        echo "Forbidden\n";
        exit;
    }
}

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/mail.php';

if (!isInstalled()) {
    echo "未安装\n";
    exit;
}

$db = getDB();
if (!$db) {
    echo "数据库错误\n";
    exit;
}

$maxPerRun = 50;
$doRetry = false;

// CLI 参数解析
if (php_sapi_name() === 'cli') {
    foreach ($argv as $arg) {
        if (strpos($arg, '--max=') === 0) $maxPerRun = (int)substr($arg, 6);
        if ($arg === '--retry') $doRetry = true;
    }
} else {
    if (isset($_GET['retry'])) $doRetry = true;
}

$processed = 0;
$success = 0;
$failed = 0;

// === 1. 处理定时发送的邮件 ===
$stmt = $db->prepare("
    SELECT se.*, el.to_email, el.cc, el.bcc, el.subject, el.content, el.from_name, el.from_email, el.attachment_count
    FROM scheduled_emails se
    JOIN email_logs el ON el.id = se.log_id
    WHERE se.status = 'pending' AND se.send_at <= datetime('now')
    ORDER BY se.send_at ASC
    LIMIT ?
");
$stmt->execute([$maxPerRun]);
$pending = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($pending as $job) {
    $processed++;
    
    // 获取用户的 API Key
    $apiKey = null;
    if (!empty($job['api_key_encrypted']) && !empty($job['api_key_salt']) && !empty($job['api_key_iv'])) {
        // 需要解密，但 cron 没有用户密码，使用明文存储的 key（如果有）
        // 实际方案：在安排定时邮件时，将加密的 key 存在 scheduled_emails 表中
        // 这里我们使用 verify_api_key（系统配置的 key）作为 fallback
        $apiKey = getSetting('verify_api_key', '');
    }
    
    if (empty($apiKey)) {
        // 用户的 API Key 需要密码解密，cron 中无法获取，使用系统配置的 Key
        $apiKey = getSetting('verify_api_key', '');
    }
    
    if (empty($apiKey)) {
        $db->prepare("UPDATE scheduled_emails SET status='failed', last_error='无可用 API Key' WHERE id=?")->execute([$job['id']]);
        $failed++;
        continue;
    }
    
    // 构建发件人
    $from = '';
    if (!empty($job['from_name']) && !empty($job['from_email'])) {
        $from = $job['from_name'] . ' <' . $job['from_email'] . '>';
    }
    
    // 附件（从 email_logs 中重新获取附件文件）
    $attachments = [];
    // 注意：临时附件文件可能已清理，定时邮件不支持附件（需要持久化存储）
    // TODO: 将附件持久化存储
    
    // 发送
    $options = [];
    if (!empty($job['cc'])) $options['cc'] = $job['cc'];
    if (!empty($job['bcc'])) $options['bcc'] = $job['bcc'];
    
    $result = sendEmailWithRetry($job['to_email'], $job['subject'], $job['content'], $apiKey, $from, $options, 3);
    
    if ($result['success']) {
        $db->prepare("UPDATE scheduled_emails SET status='sent', retry_count=? WHERE id=?")
            ->execute([$result['retry_count'], $job['id']]);
        $db->prepare("UPDATE email_logs SET status='success', message_id=?, retry_count=? WHERE id=?")
            ->execute([$result['message_id'], $result['retry_count'], $job['log_id']]);
        $success++;
    } else {
        $retryCount = $job['retry_count'] + 1;
        $maxRetries = $job['max_retries'];
        $newStatus = $retryCount >= $maxRetries ? 'failed' : 'pending';
        
        $db->prepare("UPDATE scheduled_emails SET status=?, retry_count=?, last_error=? WHERE id=?")
            ->execute([$newStatus, $retryCount, $result['error'], $job['id']]);
        
        if ($newStatus === 'failed') {
            $db->prepare("UPDATE email_logs SET status='failed', error_msg=? WHERE id=?")
                ->execute([$result['error'], $job['log_id']]);
            $failed++;
        }
    }
}

// === 2. 重试失败的邮件（可选）===
if ($doRetry) {
    $retryStmt = $db->prepare("
        SELECT se.*, el.to_email, el.cc, el.bcc, el.subject, el.content, el.from_name, el.from_email
        FROM scheduled_emails se
        JOIN email_logs el ON el.id = se.log_id
        WHERE se.status = 'pending' AND se.retry_count > 0 AND se.send_at <= datetime('now')
        ORDER BY se.send_at ASC
        LIMIT ?
    ");
    $retryStmt->execute([$maxPerRun - $processed]);
    $retries = $retryStmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($retries as $job) {
        $processed++;
        $apiKey = getSetting('verify_api_key', '');
        if (empty($apiKey)) continue;
        
        $from = '';
        if (!empty($job['from_name']) && !empty($job['from_email'])) {
            $from = $job['from_name'] . ' <' . $job['from_email'] . '>';
        }
        
        $options = [];
        if (!empty($job['cc'])) $options['cc'] = $job['cc'];
        if (!empty($job['bcc'])) $options['bcc'] = $job['bcc'];
        
        $result = sendEmailWithRetry($job['to_email'], $job['subject'], $job['content'], $apiKey, $from, $options, 2);
        
        if ($result['success']) {
            $db->prepare("UPDATE scheduled_emails SET status='sent' WHERE id=?")->execute([$job['id']]);
            $db->prepare("UPDATE email_logs SET status='success', message_id=? WHERE id=?")
                ->execute([$result['message_id'], $job['log_id']]);
            $success++;
        } else {
            $db->prepare("UPDATE scheduled_emails SET last_error=? WHERE id=?")->execute([$result['error'], $job['id']]);
            $failed++;
        }
    }
}

$msg = "处理完成: $processed 封, 成功 $success, 失败 $failed";
if (php_sapi_name() === 'cli') {
    echo $msg . "\n";
} else {
    echo $msg . "\n";
}
