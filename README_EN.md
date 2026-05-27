# 📧 Resend Mail Sender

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

A lightweight email sending management system built with PHP + SQLite. Supports email registration, admin panel, banned words review, and user permission control. No MySQL required — just drop and go.

## ✨ Features

### User Side
- 🚀 **One-click deploy** — copy files and run
- 📧 **Email registration** — verification code registration, custom sender domain
- ✉️ **Email sending** — fast HTML email via Resend API
- 🔒 **Privacy protection** — AES encrypted API key storage for logged-in users

### Admin Panel
- 📊 **Dashboard** — global sending statistics, pending review alerts
- 👥 **User management** — add/delete users, set roles, reset passwords
- 🚫 **Banned words review** — auto-detect sensitive words, admin approves or blocks
- 📋 **Send logs** — view all users' full email content
- ⚙️ **System settings** — site name, verification email config, banned words, custom footer

## 🔒 Security

| Feature | Description |
|---------|-------------|
| **AES-256-CBC encryption** | Military-grade API key encryption |
| **PBKDF2 key derivation** | 100K iterations + random salt |
| **Zero-knowledge architecture** | Admin cannot view user API keys |
| **bcrypt password hashing** | Irreversible password storage |
| **Banned words blocking** | Sensitive emails blocked, admin review required |

## 📁 Project Structure

```
resend-mail/
├── index.php              # Frontend email sender
├── setup.php              # Installation wizard
├── register.php           # Email registration
├── reset.php              # Password reset
├── router.php             # PHP built-in server router
├── includes/
│   ├── db.php             # Database layer
│   ├── auth.php           # Auth + AES encryption
│   ├── mail.php           # Email sending + banned words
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

### Local Development

```bash
cd resend-mail
php -S 0.0.0.0:8080 router.php
# Open http://localhost:8080
```

### How to Use

1. Visit site → **Installation wizard** → Create admin
2. Login to admin → **Settings** → Configure Resend API Key + sender domain
3. Users visit `/register.php` → Email verification registration
4. Logged-in users send emails from the frontend
5. Banned words auto-blocked → Admin reviews and approves/blocks

## 🤝 Contributing

1. Fork → Create branch → Commit → Push → Pull Request

## 📄 License

[MIT License](LICENSE)

---

<p align="center">If you find this helpful, give it a ⭐ Star!</p>
