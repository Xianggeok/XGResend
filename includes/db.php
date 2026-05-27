<?php
/**
 * 数据库连接层 - SQLite
 */

function getDbPath() {
    return __DIR__ . '/../data/site.db';
}

function isInstalled() {
    return file_exists(getDbPath());
}

function getDB() {
    $dbPath = getDbPath();
    if (!file_exists($dbPath)) return null;
    try {
        $db = new PDO('sqlite:' . $dbPath);
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('PRAGMA journal_mode=WAL');
        $db->exec('PRAGMA foreign_keys=ON');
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
            subject TEXT,
            content TEXT,
            status TEXT DEFAULT 'pending',
            flagged INTEGER DEFAULT 0,
            flag_status TEXT DEFAULT NULL,
            message_id TEXT,
            error_msg TEXT,
            is_anonymous INTEGER DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES admins(id) ON DELETE SET NULL
        )
    ");

    return $db;
}
