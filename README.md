# 📧 XGResend — 轻量级邮件发送系统

<p align="center">
  <img src="https://img.shields.io/badge/PHP-8.0+-777BB4?style=flat-square&logo=php&logoColor=white" alt="PHP">
  <img src="https://img.shields.io/badge/SQLite-3-003B57?style=flat-square&logo=sqlite&logoColor=white" alt="SQLite">
  <img src="https://img.shields.io/badge/Encryption-AES--256--CBC-green?style=flat-square" alt="Encryption">
  <img src="https://img.shields.io/badge/License-MIT-blue?style=flat-square" alt="License">
</p>

<p align="center">
  <strong>中文</strong> | <a href="README_EN.md">English</a>
</p>

---

一个基于 PHP + SQLite 的轻量级邮件发送管理系统。通过 [Resend API](https://resend.com) 发送邮件，支持邮箱注册、后台管理、违禁词审核、用户权限控制、附件、草稿、定时发送等。无需 MySQL，开箱即用。

## ✨ 功能特性

### 用户端
- 🚀 **一键部署** — 复制文件即可运行，无需数据库配置
- 📧 **邮箱注册** — 验证码注册，支持自定义发件域名
- ✉️ **邮件发送** — 通过 Resend API 快速发送 HTML 邮件
- 📋 **CC/BCC** — 支持抄送和密送
- 📎 **附件上传** — 多文件上传（最多 5 个，单文件 ≤ 10MB），自动 Base64 编码发送
- 👀 **发送预览** — 发送前弹窗确认，防止误操作
- 💾 **草稿自动保存** — 每 30 秒自动保存 + 失焦保存（AJAX），刷新不丢失
- ⏰ **定时发送** — 选择未来时间，cron 定时任务自动发送
- 🔒 **隐私保护** — 未登录用户不存储 API Key，登录用户 AES 加密存储

### 管理后台
- 📊 **仪表盘** — 全部用户发送统计、待审核提醒、快捷入口
- 👥 **用户管理** — 添加/删除用户、设置角色、重置密码
- 🚫 **违禁词审核** — 自动检测敏感词，管理员审核后决定放行或拦截
- 📋 **发送记录** — 查看所有用户发送的邮件全文内容，含 CC/BCC、附件数量、重试次数
- ⏰ **定时邮件管理** — 查看/取消定时邮件，支持状态筛选和分页
- ⚙️ **系统设置** — 站点名称、验证码邮件配置、违禁词管理、Cron Token、自定义底部显示

## 🔒 安全设计

| 特性 | 说明 |
|------|------|
| **AES-256-CBC 加密** | 用户 API Key 军用级加密存储 |
| **PBKDF2 密钥派生** | 10 万次迭代 + 随机 Salt |
| **零知识架构** | 管理员无法查看用户 API Key 明文 |
| **bcrypt 密码哈希** | 登录密码不可逆存储 |
| **CSRF 防护** | 所有表单操作 Token 验证 |
| **登录限速** | 连续失败 5 次锁定 15 分钟 |
| **验证码加固** | 纯数字格式、使用后立即失效 |
| **违禁词拦截** | 含敏感词的邮件不发送，需管理员审核 |

## 📁 项目结构

```
XGResend/
├── index.php              # 前台邮件发送页（含附件/预览/草稿/定时）
├── setup.php              # 安装向导
├── register.php           # 邮箱注册
├── reset.php              # 忘记密码
├── draft.php              # 草稿 CRUD API
├── cron.php               # 定时邮件 + 失败重试（CLI/Web）
├── scheduled.php          # 定时邮件管理页面
├── router.php             # PHP 内置服务器路由
├── includes/
│   ├── db.php             # 数据库层（SQLite + 自动升级）
│   ├── auth.php           # 认证层 + AES 加密 + CSRF + 限速
│   ├── mail.php           # 邮件发送 + CC/BCC/附件 + 重试 + 违禁词检测
│   └── verify.php         # 验证码 API
├── admin/
│   ├── index.php          # 仪表盘
│   ├── login.php          # 管理员登录
│   ├── settings.php       # 系统设置
│   ├── review.php         # 违禁词审核
│   ├── logs.php           # 发送记录
│   └── logout.php         # 退出
└── data/
    └── .htaccess          # 数据库目录保护
```

## 🚀 快速开始

### 环境要求

- PHP 8.0+
- PHP 扩展：`pdo_sqlite`、`openssl`、`mbstring`
- 一个 [Resend API Key](https://resend.com)

### 本地运行

```bash
cd XGResend
php -S 0.0.0.0:8080 router.php
# 浏览器访问 http://localhost:8080
```

### 生产部署

将文件上传到 Web 服务器根目录，确保 `data/` 目录可写，然后访问网站即可。

### 使用流程

1. 访问网站 → 自动进入 **安装向导** → 创建管理员
2. 登录后台 → **设置** → 配置 Resend API Key + 发件域名
3. 用户访问 `/register.php` → 邮箱验证码注册
4. 登录用户在前台发邮件（支持附件、CC/BCC、定时发送）
5. 含违禁词的邮件自动拦截 → 管理员审核放行或拦截

### 配置 Cron（定时邮件 + 失败重试）

```bash
# 每分钟执行一次
* * * * * php /path/to/cron.php

# 或通过 Web 调用（需在后台设置中配置 Cron Token）
# https://your-domain.com/cron.php?token=***
```


## 🤝 贡献

1. Fork → 创建分支 → 提交 → Push → Pull Request

## 📄 开源协议

[MIT License](LICENSE)

---

<p align="center">如果对你有帮助，请给个 ⭐ Star！</p>
