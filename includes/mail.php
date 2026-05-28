<?php
/**
 * 邮件发送函数
 * 所有配置从数据库 settings 表读取，无硬编码密钥
 */

function getMailConfig() {
    return [
        'api_key'    => getSetting('verify_api_key', ''),
        'from_email' => getSetting('verify_from_email', ''),
        'from_name'  => getSetting('verify_from_name', '邮件系统'),
        'enabled'    => getSetting('verify_enabled', '0'),
    ];
}

function isVerifyMailConfigured() {
    $cfg = getMailConfig();
    return !empty($cfg['api_key']) && !empty($cfg['from_email']) && $cfg['enabled'] === '1';
}

/**
 * 通过 Resend API 发送邮件
 * @param string|array $to 收件人
 * @param string $subject 主题
 * @param string $html HTML内容
 * @param string|null $apiKey API Key
 * @param string|null $from 发件人
 * @param array $options 附加选项：cc, bcc, attachments
 * @return array ['success' => bool, 'message_id' => string|null, 'error' => string|null, 'detail' => string|null]
 */
function sendEmail($to, $subject, $html, $apiKey = null, $from = null, $options = []) {
    // 参数优先于系统配置
    if (empty($apiKey)) {
        $cfg = getMailConfig();
        $apiKey = $cfg['api_key'];
    }
    if (empty($from)) {
        $cfg = isset($cfg) ? $cfg : getMailConfig();
        $from = $cfg['from_name'] . ' <' . $cfg['from_email'] . '>';
    }

    if (empty($apiKey)) {
        return ['success' => false, 'message_id' => null, 'error' => '未配置 API Key', 'detail' => '请在后台设置中配置 Resend API Key'];
    }

    if (is_string($to)) {
        $to = array_filter(array_map('trim', explode(',', $to)));
    }

    $url = 'https://api.resend.com/emails';
    $data = [
        'from'    => $from,
        'to'      => $to,
        'subject' => $subject,
        'html'    => $html,
    ];

    // CC/BCC 支持
    if (!empty($options['cc'])) {
        $cc = is_array($options['cc']) ? $options['cc'] : array_filter(array_map('trim', explode(',', $options['cc'])));
        if (!empty($cc)) $data['cc'] = $cc;
    }
    if (!empty($options['bcc'])) {
        $bcc = is_array($options['bcc']) ? $options['bcc'] : array_filter(array_map('trim', explode(',', $options['bcc'])));
        if (!empty($bcc)) $data['bcc'] = $bcc;
    }

    // 附件支持（Resend API 格式：[{filename, content(base64)}]）
    if (!empty($options['attachments']) && is_array($options['attachments'])) {
        $data['attachments'] = $options['attachments'];
    }

    $options = [
        'http' => [
            'header'  => [
                'Authorization: Bearer ' . $apiKey,
                'Content-Type: application/json',
            ],
            'method'  => 'POST',
            'content' => json_encode($data),
            'timeout' => 30,
            'ignore_errors' => true,
        ],
    ];

    $context  = stream_context_create($options);
    $response = @file_get_contents($url, false, $context);

    // 获取 HTTP 状态码
    $httpCode = 0;
    $respHeaders = function_exists("http_get_last_response_headers") ? http_get_last_response_headers() : ($http_response_header ?? []); if (is_array($respHeaders)) {
        foreach ($respHeaders as $header) {
            if (preg_match('#^HTTP/\d+\.\d+\s+(\d+)#', $header, $m)) {
                $httpCode = (int)$m[1];
                break;
            }
        }
    }

    // 日志记录（不含敏感信息）
    // 网络层失败
    if ($response === false) {
        $error = error_get_last();
        $detail = $error['message'] ?? '未知网络错误';
        if (stripos($detail, 'ssl') !== false || stripos($detail, 'certificate') !== false) {
            $detail = 'SSL 证书验证失败';
        } elseif (stripos($detail, 'timed out') !== false) {
            $detail = '连接超时，请检查网络';
        } elseif (stripos($detail, 'refused') !== false) {
            $detail = '连接被拒绝';
        }
        return ['success' => false, 'message_id' => null, 'error' => '网络请求失败', 'detail' => $detail];
    }

    // 成功 (2xx)
    if ($httpCode >= 200 && $httpCode < 300) {
        $result = json_decode($response, true);
        if (isset($result['id'])) {
            return ['success' => true, 'message_id' => $result['id'], 'error' => null, 'detail' => null];
        }
        // 2xx 但没有 id，异常情况
        return ['success' => false, 'message_id' => null, 'error' => '响应异常', 'detail' => 'API 返回成功但无邮件ID'];
    }

    // API 错误 — 解析响应
    $result = json_decode($response, true);
    if (!$result) {
        // 响应为空或非 JSON
        $raw = trim($response);
        if (empty($raw)) {
            return ['success' => false, 'message_id' => null, 'error' => "HTTP $httpCode", 'detail' => "服务器返回 $httpCode 错误（空响应），请检查 API Key 和发件域名是否正确"];
        }
        return ['success' => false, 'message_id' => null, 'error' => "HTTP $httpCode", 'detail' => '响应: ' . substr($raw, 0, 200)];
    }

    // 提取错误信息
    $errorMsg = $result['message'] ?? $result['error']['message'] ?? $result['name'] ?? '未知错误';

    // 根据状态码给出中文提示
    $detail = null;
    switch ($httpCode) {
        case 400:
            $detail = stripos($errorMsg, 'invalid') !== false ? 'API Key 无效，请检查是否正确' : $errorMsg;
            break;
        case 401:
            $detail = 'API Key 无效或已过期';
            break;
        case 403:
            $detail = '没有权限：发件域名可能未在 Resend 验证';
            break;
        case 422:
            $detail = '参数错误：' . $errorMsg;
            break;
        case 429:
            $detail = '发送频率超限，请稍后再试';
            break;
        default:
            $detail = "HTTP $httpCode: $errorMsg";
    }

    return ['success' => false, 'message_id' => null, 'error' => $errorMsg, 'detail' => $detail];
}

/**
 * 发送邮件并自动重试（指数退避）
 * @param int $maxRetries 最大重试次数
 * @return array 同 sendEmail，额外包含 retry_count
 */
function sendEmailWithRetry($to, $subject, $html, $apiKey = null, $from = null, $options = [], $maxRetries = 3) {
    $retryDelays = [2, 4, 8]; // 指数退避间隔（秒）
    $lastResult = null;
    $retryCount = 0;

    for ($attempt = 0; $attempt <= $maxRetries; $attempt++) {
        $lastResult = sendEmail($to, $subject, $html, $apiKey, $from, $options);

        if ($lastResult['success']) {
            $lastResult['retry_count'] = $retryCount;
            return $lastResult;
        }

        // 如果还有重试机会
        if ($attempt < $maxRetries) {
            $delay = $retryDelays[$attempt] ?? 8;
            sleep($delay);
            $retryCount++;
        }
    }

    $lastResult['retry_count'] = $retryCount;
    return $lastResult;
}

function generateVerifyCode($length = 6) {
    $code = '';
    for ($i = 0; $i < $length; $i++) {
        $code .= random_int(0, 9);
    }
    return $code;
}

/**
 * 发送验证码邮件（简洁模板，降低垃圾邮件风险）
 */
function sendVerifyCodeEmail($email, $code, $purpose = 'register') {
    $siteName = getSetting('site_name', '邮件系统');

    // 使用配置的发件邮箱
    $cfg = getMailConfig();
    $from = $siteName . ' <' . $cfg['from_email'] . '>';

    $purposeText = $purpose === 'reset' ? '重置密码' : '注册账号';

    $html = '<!DOCTYPE html>
<html lang="zh-CN">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"></head>
<body style="margin:0;padding:0;background:#f5f7fa;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Helvetica Neue,Arial,sans-serif;">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#f5f7fa;padding:32px 0;">
<tr><td align="center">
<table width="480" cellpadding="0" cellspacing="0" style="background:#ffffff;border-radius:8px;overflow:hidden;border:1px solid #e5e7eb;">
  <tr><td style="padding:28px 32px;border-bottom:1px solid #f1f5f9;">
    <h1 style="margin:0;color:#111827;font-size:18px;font-weight:600;">' . htmlspecialchars($siteName) . '</h1>
  </td></tr>
  <tr><td style="padding:28px 32px;">
    <p style="margin:0 0 20px;color:#374151;font-size:15px;line-height:1.6;">你好，</p>
    <p style="margin:0 0 24px;color:#374151;font-size:15px;line-height:1.6;">你正在进行<strong>' . htmlspecialchars($siteName) . '</strong>的' . $purposeText . '操作，验证码如下：</p>
    <table width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 24px;">
      <tr><td style="background:#f9fafb;border:1px solid #e5e7eb;border-radius:6px;padding:20px;text-align:center;">
        <p style="margin:0;font-size:32px;font-weight:700;letter-spacing:6px;color:#111827;font-family:monospace;">' . $code . '</p>
      </td></tr>
    </table>
    <p style="margin:0 0 8px;color:#6b7280;font-size:14px;line-height:1.6;">验证码 10 分钟内有效，请尽快使用。</p>
    <p style="margin:0;color:#6b7280;font-size:14px;line-height:1.6;">如果这不是你的操作，请忽略此邮件。</p>
  </td></tr>
  <tr><td style="padding:16px 32px;border-top:1px solid #f1f5f9;">
    <p style="margin:0;color:#9ca3af;font-size:12px;line-height:1.5;">
      © ' . date('Y') . ' ' . htmlspecialchars($siteName) . '
    </p>
  </td></tr>
</table>
</td></tr>
</table>
</body>
</html>';

    return sendEmail($email, '【' . $siteName . '】验证码：' . $code, $html, null, $from);
}

function saveVerifyCode($email, $code, $ttl = 600) {
    $db = getDB();
    if (!$db) return false;
    $db->prepare("DELETE FROM verification_codes WHERE email = ? AND used = 0")->execute([$email]);
    $expiresAt = date('Y-m-d H:i:s', time() + $ttl);
    return $db->prepare("INSERT INTO verification_codes (email, code, expires_at) VALUES (?, ?, ?)")->execute([$email, $code, $expiresAt]);
}

function verifyCode($email, $code) {
    $db = getDB();
    if (!$db) return false;
    $stmt = $db->prepare("SELECT id FROM verification_codes WHERE email = ? AND code = ? AND used = 0 AND expires_at > datetime('now') ORDER BY id DESC LIMIT 1");
    $stmt->execute([$email, $code]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) return false;
    $db->prepare("UPDATE verification_codes SET used = 1 WHERE id = ?")->execute([$row['id']]);
    return true;
}

function isEmailRegistered($email) {
    $db = getDB();
    if (!$db) return false;
    $stmt = $db->prepare("SELECT COUNT(*) FROM admins WHERE email = ?");
    $stmt->execute([$email]);
    return $stmt->fetchColumn() > 0;
}

// ==================== 违禁词检测 ====================

/**
 * 获取违禁词列表（从数据库读取）
 * @return array
 */
function getBannedWords() {
    $raw = getSetting('banned_words', '');
    if (empty($trim = trim($raw))) {
        // 默认违禁词
        return ['赌博', '代开发票', '刷单', '网赚', '兼职日结', '境外博彩', '色情', '毒品', '枪支', '洗钱'];
    }
    $words = preg_split('/[,\n\r]+/', $trim);
    return array_values(array_filter(array_map('trim', $words)));
}

/**
 * 检测文本是否包含违禁词
 * @param string $text 待检测文本
 * @return array ['hit' => bool, 'words' => ['匹配到的词', ...]]
 */
function checkBannedWords($text) {
    $banned = getBannedWords();
    if (empty($banned)) return ['hit' => false, 'words' => []];

    $hits = [];
    $lower = mb_strtolower($text);
    foreach ($banned as $word) {
        if (empty($word)) continue;
        if (mb_strpos($lower, mb_strtolower($word)) !== false) {
            $hits[] = $word;
        }
    }
    return ['hit' => !empty($hits), 'words' => $hits];
}

/**
 * 标记日志为违禁待审核
 */
function flagEmailLog($logId, $reason = '') {
    $db = getDB();
    if (!$db) return;
    $db->prepare('UPDATE email_logs SET flagged = 1, flag_status = ?, error_msg = ? WHERE id = ?')->execute(['pending', $reason, $logId]);
}

/**
 * 处理违禁邮件（管理员操作）
 */
function reviewFlaggedLog($logId, $action) {
    $db = getDB();
    if (!$db) return;
    $status = ($action === 'approve') ? 'approved' : 'blocked';
    $db->prepare('UPDATE email_logs SET flag_status = ? WHERE id = ?')->execute([$status, $logId]);
}
