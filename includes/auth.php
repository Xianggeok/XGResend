<?php
/**
 * 认证层 + API Key 加密存储
 *
 * 核心安全设计：
 * - 用户的 API Key 用 AES-256-CBC 加密
 * - 加密密钥由用户密码通过 PBKDF2 派生
 * - 管理员无法解密，只有用户登录输入密码后才能解密
 * - 改密码时自动用新密码重新加密
 */

require_once __DIR__ . '/db.php';

session_start();

// ==================== 认证函数 ====================

function requireLogin() {
    if (!isset($_SESSION['admin_id'])) {
        header('Location: /admin/login.php');
        exit;
    }
    $db = getDB();
    if (!$db) {
        session_destroy();
        header('Location: /setup.php');
        exit;
    }
    $stmt = $db->prepare('SELECT id FROM admins WHERE id = ?');
    $stmt->execute([$_SESSION['admin_id']]);
    if (!$stmt->fetch()) {
        session_destroy();
        header('Location: /admin/login.php');
        exit;
    }
}

function isLoggedIn() {
    return isset($_SESSION['admin_id']);
}

function getAdminUser() {
    if (!isset($_SESSION['admin_id'])) return null;
    $db = getDB();
    if (!$db) return null;
    $stmt = $db->prepare('SELECT id, username, email, role, enabled, created_at, last_login FROM admins WHERE id = ?');
    $stmt->execute([$_SESSION['admin_id']]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

function isAdmin() {
    $user = getAdminUser();
    return $user && $user['role'] === 'admin';
}

function requireAdmin() {
    requireLogin();
    if (!isAdmin()) {
        http_response_code(403);
        echo '<h1>403 Forbidden</h1><p>需要管理员权限</p>';
        exit;
    }
}

function getAllUsers() {
    $db = getDB();
    if (!$db) return [];
    return $db->query('SELECT id, username, email, role, enabled, created_at, last_login FROM admins ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
}

function login($username, $password) {
    $db = getDB();
    if (!$db) return false;

    $stmt = $db->prepare('SELECT id, username, password FROM admins WHERE username = ?');
    $stmt->execute([$username]);
    $admin = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($admin && password_verify($password, $admin['password'])) {
        $_SESSION['admin_id'] = $admin['id'];
        $_SESSION['admin_username'] = $admin['username'];

        // 将密码临时存入 session，用于解密 API Key（登出时清除）
        $_SESSION['_login_password'] = $password;

        // 更新最后登录时间
        $update = $db->prepare('UPDATE admins SET last_login = CURRENT_TIMESTAMP WHERE id = ?');
        $update->execute([$admin['id']]);
        return true;
    }
    return false;
}

function logout() {
    // 安全清除 session 中的敏感数据
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    session_destroy();
    header('Location: /admin/login.php');
    exit;
}

// ==================== 设置函数（非敏感） ====================

function getSetting($key, $default = '') {
    $db = getDB();
    if (!$db) return $default;
    $stmt = $db->prepare('SELECT value FROM settings WHERE key = ?');
    $stmt->execute([$key]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ? $row['value'] : $default;
}

function setSetting($key, $value) {
    $db = getDB();
    if (!$db) return false;
    $stmt = $db->prepare('INSERT OR REPLACE INTO settings (key, value) VALUES (?, ?)');
    return $stmt->execute([$key, $value]);
}

// ==================== API Key 加密/解密 ====================

/**
 * 从用户密码派生加密密钥
 * 使用 PBKDF2 + SHA256，256位输出
 */
function deriveKeyFromPassword($password, $salt) {
    return hash_pbkdf2('sha256', $password, $salt, 100000, 32, true);
}

/**
 * 加密 API Key
 * @param string $apiKey   明文 API Key
 * @param string $password 用户密码（明文，仅在登录时存在于内存）
 * @return array ['encrypted' => ..., 'salt' => ..., 'iv' => ...]
 */
function encryptApiKey($apiKey, $password) {
    $salt = random_bytes(16);
    $iv = random_bytes(16); // AES-256-CBC 需要 16 字节 IV
    $key = deriveKeyFromPassword($password, $salt);

    $encrypted = openssl_encrypt($apiKey, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);

    return [
        'encrypted' => base64_encode($encrypted),
        'salt'      => base64_encode($salt),
        'iv'        => base64_encode($iv),
    ];
}

/**
 * 解密 API Key
 * @param string $encryptedBase64  base64编码的密文
 * @param string $saltBase64       base64编码的salt
 * @param string $ivBase64         base64编码的IV
 * @param string $password         用户密码（明文）
 * @return string|false 解密后的 API Key 或失败返回 false
 */
function decryptApiKey($encryptedBase64, $saltBase64, $ivBase64, $password) {
    $salt = base64_decode($saltBase64);
    $iv = base64_decode($ivBase64);
    $encrypted = base64_decode($encryptedBase64);
    $key = deriveKeyFromPassword($password, $salt);

    return openssl_decrypt($encrypted, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
}

/**
 * 保存用户的加密 API Key
 */
function saveUserApiKey($userId, $apiKey, $password) {
    $db = getDB();
    if (!$db) return false;

    $result = encryptApiKey($apiKey, $password);

    $stmt = $db->prepare('
        INSERT INTO user_api_keys (user_id, encrypted_key, key_salt, key_iv, updated_at)
        VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP)
        ON CONFLICT(user_id) DO UPDATE SET
            encrypted_key = excluded.encrypted_key,
            key_salt = excluded.key_salt,
            key_iv = excluded.key_iv,
            updated_at = CURRENT_TIMESTAMP
    ');
    return $stmt->execute([
        $userId,
        $result['encrypted'],
        $result['salt'],
        $result['iv']
    ]);
}

/**
 * 获取用户的 API Key（解密后）
 * 需要用户的密码才能解密
 * @return string|false
 */
function getUserApiKey($userId) {
    // 优先从 session 缓存读取
    if (isset($_SESSION['_decrypted_api_key'])) {
        return $_SESSION['_decrypted_api_key'];
    }

    // session 中没有密码则无法解密
    if (!isset($_SESSION['_login_password'])) {
        return false;
    }

    $db = getDB();
    if (!$db) return false;

    $stmt = $db->prepare('SELECT encrypted_key, key_salt, key_iv FROM user_api_keys WHERE user_id = ?');
    $stmt->execute([$userId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) return false;

    $apiKey = decryptApiKey($row['encrypted_key'], $row['key_salt'], $row['key_iv'], $_SESSION['_login_password']);
    if ($apiKey === false) return false;

    // 缓存到 session，避免重复解密
    $_SESSION['_decrypted_api_key'] = $apiKey;
    return $apiKey;
}

/**
 * 用户是否已配置 API Key
 */
function hasUserApiKey($userId) {
    $db = getDB();
    if (!$db) return false;
    $stmt = $db->prepare('SELECT COUNT(*) FROM user_api_keys WHERE user_id = ?');
    $stmt->execute([$userId]);
    return $stmt->fetchColumn() > 0;
}

/**
 * 删除用户的 API Key
 */
function deleteUserApiKey($userId) {
    $db = getDB();
    if (!$db) return false;
    unset($_SESSION['_decrypted_api_key']);
    $stmt = $db->prepare('DELETE FROM user_api_keys WHERE user_id = ?');
    return $stmt->execute([$userId]);
}

/**
 * 改密码时重新加密 API Key
 * @param int    $userId
 * @param string $oldPassword 旧密码（明文）
 * @param string $newPassword 新密码（明文）
 * @return bool
 */
function reEncryptApiKey($userId, $oldPassword, $newPassword) {
    $db = getDB();
    if (!$db) return false;

    $stmt = $db->prepare('SELECT encrypted_key, key_salt, key_iv FROM user_api_keys WHERE user_id = ?');
    $stmt->execute([$userId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) return true; // 没有 API Key，不需要处理

    // 用旧密码解密
    $apiKey = decryptApiKey($row['encrypted_key'], $row['key_salt'], $row['key_iv'], $oldPassword);
    if ($apiKey === false) return false;

    // 用新密码重新加密
    $result = encryptApiKey($apiKey, $newPassword);
    $update = $db->prepare('UPDATE user_api_keys SET encrypted_key=?, key_salt=?, key_iv=?, updated_at=CURRENT_TIMESTAMP WHERE user_id=?');
    $update->execute([$result['encrypted'], $result['salt'], $result['iv'], $userId]);

    // 更新 session 缓存
    $_SESSION['_decrypted_api_key'] = $apiKey;
    $_SESSION['_login_password'] = $newPassword;

    return true;
}
