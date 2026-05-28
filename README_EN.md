# 📧 XGResend — Lightweight Email Sending System

<p align="center">
  <img src="https://img.shields.io/badge/PHP-8.0+-777BB4?style=flat-square&logo=php&logoColor=white" alt="PHP">
  <img src="https://img.shields.io/badge/SQLite-3-003B57?style=flat-square&logo=sqlite&logoColor=white" alt="SQLite">
  <img src="https://img.shields.io/badge/Encryption-AES--256--CBC-green?style=flat-square" alt="Encryption">
  <img src="https://img.shields.io/badge/License-MIT-blue?style=flat-square" alt="License">
</p>

<p align="center">
  <a href="README.md">中文</a> | <strong>English</strong>
</p>

---

A lightweight email sending management system built with PHP + SQLite. Sends emails via [Resend API](https://resend.com) with support for email registration, admin panel, banned words review, attachments, drafts, scheduled sending, and more. No MySQL required — just drop and go.

## ✨ Features

### User Side
- 🚀 **One-click deploy** — copy files and run, no database setup needed
- 📧 **Email registration** — verification code registration, custom sender domain
- ✉️ **Email sending** — fast HTML email via Resend API
- 📋 **CC/BCC** — carbon copy and blind carbon copy support
- 📎 **File attachments** — multi-file upload (max 5 files, ≤10MB each), auto Base64 encoded
- 👀 **Send preview** — confirmation modal before sending to prevent accidents
- 💾 **Draft auto-save** — auto-saves every 30s + on blur (AJAX), persists across refreshes
- ⏰ **Scheduled sending** — pick a future time, cron job sends automatically
- 🔒 **Privacy protection** — AES encrypted API key storage for logged-in users

### Admin Panel
- 📊 **Dashboard** — global sending statistics, pending review alerts, quick action buttons
- 👥 **User management** — add/delete users, set roles, reset passwords
- 🚫 **Banned words review** — auto-detect sensitive words, admin approves or blocks
- 📋 **Send logs** — view all users' full email content with CC/BCC, attachment count, retry count
- ⏰ **Scheduled email management** — view/cancel scheduled emails with status filters and pagination
- ⚙️ **System settings** — site name, verification email config, banned words, cron token, custom footer

## 🔒 Security

| Feature | Description |
|---------|-------------|
| **AES-256-CBC encryption** | Military-grade API key encryption |
| **PBKDF2 key derivation** | 100K iterations + random salt |
| **Zero-knowledge architecture** | Admin cannot view user API keys |
| **bcrypt password hashing** | Irreversible password storage |
| **CSRF protection** | Token validation on all form operations |
| **Login rate limiting** | Locked for 15 minutes after 5 failed attempts |
| **Verification hardening** | Digits-only format, single-use enforcement |
| **Banned words blocking** | Sensitive emails blocked, admin review required |

## 📁 Project Structure

```
XGResend/
├── index.php              # Frontend email sender (attachments/preview/drafts/scheduled)
├── setup.php              # Installation wizard
├── register.php           # Email registration
├── reset.php              # Password reset
├── draft.php              # Draft CRUD API
├── cron.php               # Scheduled emails + failure retry (CLI/Web)
├── scheduled.php          # Scheduled email management page
├── router.php             # PHP built-in server router
├── includes/
│   ├── db.php             # Database layer (SQLite + auto-upgrade)
│   ├── auth.php           # Auth + AES encryption + CSRF + rate limiting
│   ├── mail.php           # Email sending + CC/BCC/attachments + retry + banned words
│   └── verify.php         # Verification code API
├── admin/
│   ├── index.php          # Dashboard
│   ├── login.php          # Admin login
│   ├── settings.php       # System settings
│   ├── review.php         # Banned words review
│   ├── logs.php           # Send logs
│   └── logout.php         # Logout
└── data/
    └── .htaccess          # Database directory protection
```

## 🚀 Quick Start

### Requirements

- PHP 8.0+
- PHP extensions: `pdo_sqlite`, `openssl`, `mbstring`
- A [Resend API Key](https://resend.com)

### Local Development

```bash
cd XGResend
php -S 0.0.0.0:8080 router.php
# Open http://localhost:8080
```

### Production Deployment

Upload files to your web server root, ensure the `data/` directory is writable, then visit the site.

### How to Use

1. Visit site → **Installation wizard** → Create admin
2. Login to admin → **Settings** → Configure Resend API Key + sender domain
3. Users visit `/register.php` → Email verification registration
4. Logged-in users send emails (with attachments, CC/BCC, scheduled sending)
5. Banned words auto-blocked → Admin reviews and approves/blocks

### Configure Cron (Scheduled Emails + Failure Retry)

```bash
# Run every minute
* * * * * php /path/to/cron.php

# Or via Web (configure Cron Token in admin settings first)
# https://your-domain.com/cron.php?token=***
```


## 🤝 Contributing

1. Fork → Create branch → Commit → Push → Pull Request

## 📄 License

[MIT License](LICENSE)

---

<p align="center">If you find this helpful, give it a ⭐ Star!</p>
