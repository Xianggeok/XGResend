<?php
/**
 * 验证码 API（AJAX 接口）
 */
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/mail.php';

if (!isInstalled()) {
    echo json_encode(['ok' => false, 'msg' => '系统未安装']);
    exit;
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';

if ($action === 'send') {
    $email = trim($_POST['email'] ?? '');
    $mode = trim($_POST['mode'] ?? 'register'); // register 或 reset

    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['ok' => false, 'msg' => '请输入有效的邮箱地址']);
        exit;
    }

    if (!isVerifyMailConfigured()) {
        echo json_encode(['ok' => false, 'msg' => '管理员尚未配置验证码邮件服务']);
        exit;
    }

    if ($mode === 'reset') {
        // 重置密码：邮箱必须已注册
        if (!isEmailRegistered($email)) {
            echo json_encode(['ok' => false, 'msg' => '该邮箱未注册']);
            exit;
        }
    } else {
        // 注册：邮箱不能已注册
        if (isEmailRegistered($email)) {
            echo json_encode(['ok' => false, 'msg' => '该邮箱已被注册']);
            exit;
        }
    }

    $db = getDB();
    $recent = $db->prepare("SELECT COUNT(*) FROM verification_codes WHERE email = ? AND created_at > datetime('now', '-60 seconds')");
    $recent->execute([$email]);
    if ($recent->fetchColumn() > 0) {
        echo json_encode(['ok' => false, 'msg' => '验证码发送过于频繁，请 60 秒后重试']);
        exit;
    }

    $code = generateVerifyCode();
    $result = sendVerifyCodeEmail($email, $code, $mode);

    if ($result['success']) {
        saveVerifyCode($email, $code);
        echo json_encode(['ok' => true, 'msg' => '验证码已发送到 ' . $email . '，请查收']);
    } else {
        $msg = '发送失败：' . $result['error'];
        if (!empty($result['detail'])) {
            $msg .= '（' . $result['detail'] . '）';
        }
        echo json_encode(['ok' => false, 'msg' => $msg]);
    }
    exit;
}

if ($action === 'verify') {
    $email = trim($_POST['email'] ?? '');
    $code = trim($_POST['code'] ?? '');
    $mode = trim($_POST['mode'] ?? 'register');

    if (empty($email) || empty($code)) {
        echo json_encode(['ok' => false, 'msg' => '邮箱和验证码不能为空']);
        exit;
    }

    // 验证码错误次数限制（每个邮箱 10 分钟内最多 10 次错误）
    $db = getDB();
    if ($db) {
        $attemptStmt = $db->prepare("SELECT COUNT(*) FROM verification_codes WHERE email = ? AND used = 1 AND created_at > datetime('now', '-10 minutes')");
        $attemptStmt->execute([$email]);
        if ($attemptStmt->fetchColumn() >= 10) {
            echo json_encode(['ok' => false, 'msg' => '验证码尝试次数过多，请 10 分钟后重新获取']);
            exit;
        }
    }

    if (verifyCode($email, $code)) {
        $_SESSION['verified_email'] = $email;
        $_SESSION['verified_at'] = time();
        $_SESSION['verified_mode'] = $mode;
        echo json_encode(['ok' => true, 'msg' => '验证成功']);
    } else {
        echo json_encode(['ok' => false, 'msg' => '验证码错误或已过期']);
    }
    exit;
}

echo json_encode(['ok' => false, 'msg' => '未知操作']);
