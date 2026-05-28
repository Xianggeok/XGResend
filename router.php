<?php
/**
 * PHP 内置服务器路由 + 安全头
 * 使用方法: php -S 0.0.0.0:8080 router.php
 */

// 安全响应头
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('X-XSS-Protection: 1; mode=block');
header('Referrer-Policy: strict-origin-when-cross-origin');

$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));

// 屏蔽敏感文件（verify.php 是公开 API，允许访问）
$blocked = ['/config.php', '/includes/db.php', '/includes/auth.php', '/includes/mail.php'];
if (in_array($uri, $blocked)) {
    http_response_code(403);
    echo '403 Forbidden';
    return true;
}

// 屏蔽 data 目录和所有日志文件
if (strpos($uri, '/data/') === 0 || preg_match('/\.log$/', $uri)) {
    http_response_code(403);
    echo '403 Forbidden';
    return true;
}

// 屏蔽隐藏文件
if (preg_match('/\/\./', $uri)) {
    http_response_code(403);
    echo '403 Forbidden';
    return true;
}

// 静态文件直接返回
if ($uri !== '/' && file_exists(__DIR__ . $uri) && !is_dir(__DIR__ . $uri)) {
    return false;
}

// 目录请求找 index.php
if ($uri !== '/' && is_dir(__DIR__ . $uri)) {
    $index = rtrim($uri, '/') . '/index.php';
    if (file_exists(__DIR__ . $index)) {
        require __DIR__ . $index;
        return true;
    }
}

// 默认路由
$file = __DIR__ . $uri;
if ($uri === '/' || !file_exists($file)) {
    $file = __DIR__ . '/index.php';
}

require $file;
return true;
