<?php
/**
 * 数据库连接层 - SQLite
 */

function getDbPath() {
    return __DIR__ . '/../data/site.db';
}

function isInstalled() {
    // 双重检查：数据库文件存在 且 settings 表中有 installed_at
    $path = getDbPath();
    if (!file_exists($path)) return false;
    try {
        $db = new PDO('sqlite:' . $path);
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $stmt = $db->query("SELECT value FROM settings WHERE key = 'installed_at'");
        return $stmt->fetchColumn() !== false;
    } catch (Exception $e) {
        return false;
    }
}

// 单例数据库连接
$_db_instance = null;

function getDB() {
    global $_db_instance;
    if ($_db_instance !== null) return $_db_instance;

    $dbPath = getDbPath();
    if (!file_exists($dbPath)) return null;
    try {
        $db = new PDO('sqlite:' . $dbPath);
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->setAttribute(PDO::ATTR_TIMEOUT, 10);
        $db->exec('PRAGMA journal_mode=WAL');
        $db->exec('PRAGMA foreign_keys=ON');
        $db->exec('PRAGMA busy_timeout=5000');
        $_db_instance = $db;
        return $db;
    } catch (PDOException $e) {
        return null;
    }
}

function initDatabase($dbPath) {
    $db = new PDO('sqlite:' . $dbPath);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->exec('PRAGMA journal_mode=WAL');
    $db->exec('PRAGMA foreign_keys=ON');

    // 用户表
    $db->exec("
        CREATE TABLE IF NOT EXISTS admins (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT NOT NULL UNIQUE,
            email TEXT UNIQUE,
            password TEXT NOT NULL,
            role TEXT DEFAULT 'user',
            enabled INTEGER DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            last_login DATETIME
        )
    ");

    // 用户加密 API Key 表
    $db->exec("
        CREATE TABLE IF NOT EXISTS user_api_keys (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL UNIQUE,
            encrypted_key TEXT NOT NULL,
            key_salt TEXT NOT NULL,
            key_iv TEXT NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES admins(id) ON DELETE CASCADE
        )
    ");

    // 邮箱验证码表
    $db->exec("
        CREATE TABLE IF NOT EXISTS verification_codes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            email TEXT NOT NULL,
            code TEXT NOT NULL,
            purpose TEXT DEFAULT 'register',
            expires_at DATETIME NOT NULL,
            used INTEGER DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )
    ");

    // 站点配置表
    $db->exec("
        CREATE TABLE IF NOT EXISTS settings (
            key TEXT PRIMARY KEY,
            value TEXT
        )
    ");

    // 邮件发送日志
    $db->exec("
        CREATE TABLE IF NOT EXISTS email_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER,
            from_name TEXT,
            from_email TEXT,
            to_email TEXT,
            cc TEXT,
            bcc TEXT,
            subject TEXT,
            content TEXT,
            status TEXT DEFAULT 'pending',
            flagged INTEGER DEFAULT 0,
            flag_status TEXT DEFAULT NULL,
            message_id TEXT,
            error_msg TEXT,
            is_anonymous INTEGER DEFAULT 0,
            attachment_count INTEGER DEFAULT 0,
            retry_count INTEGER DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES admins(id) ON DELETE SET NULL
        )
    ");

    // 登录尝试记录（限速用）
    $db->exec("
        CREATE TABLE IF NOT EXISTS login_attempts (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            identifier TEXT NOT NULL,
            success INTEGER DEFAULT 0,
            attempted_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )
    ");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_login_attempts ON login_attempts(identifier, attempted_at)");

    // 草稿表
    $db->exec("
        CREATE TABLE IF NOT EXISTS drafts (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER,
            session_id TEXT,
            to_email TEXT,
            cc TEXT,
            bcc TEXT,
            subject TEXT,
            content TEXT,
            attachments_meta TEXT,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )
    ");

    // 定时邮件表
    $db->exec("
        CREATE TABLE IF NOT EXISTS scheduled_emails (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            log_id INTEGER,
            user_id INTEGER,
            send_at DATETIME NOT NULL,
            status TEXT DEFAULT 'pending',
            retry_count INTEGER DEFAULT 0,
            max_retries INTEGER DEFAULT 3,
            last_error TEXT,
            api_key_encrypted TEXT,
            api_key_salt TEXT,
            api_key_iv TEXT,
            from_info TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (log_id) REFERENCES email_logs(id)
        )
    ");

    // 为 email_logs 添加 cc 和 bcc 字段（向后兼容）
    $columns = [];
    try {
        $cols = $db->query("PRAGMA table_info(email_logs)")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($cols as $col) {
            $columns[] = $col['name'];
        }
    } catch (Exception $e) {
        // 表还不存在，initDB 会创建
    }
    if (!in_array('cc', $columns)) {
        $db->exec("ALTER TABLE email_logs ADD COLUMN cc TEXT");
    }
    if (!in_array('bcc', $columns)) {
        $db->exec("ALTER TABLE email_logs ADD COLUMN bcc TEXT");
    }
    if (!in_array('attachment_count', $columns)) {
        $db->exec("ALTER TABLE email_logs ADD COLUMN attachment_count INTEGER DEFAULT 0");
    }
    if (!in_array('retry_count', $columns)) {
        $db->exec("ALTER TABLE email_logs ADD COLUMN retry_count INTEGER DEFAULT 0");
    }

    // 清理过期验证码
    $db->exec("DELETE FROM verification_codes WHERE expires_at < datetime('now', '-1 day') AND used = 1");

    return $db;
}
