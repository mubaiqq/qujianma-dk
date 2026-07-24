# 取件助手 - 部署文档

> 版本: V1.0.0 | 最后更新: 2026-07-24

## 📋 目录

- [项目简介](#项目简介)
- [系统要求](#系统要求)
- [一键部署](#一键部署)
- [手动部署](#手动部署)
- [配置说明](#配置说明)
- [iOS 快捷指令接入](#ios-快捷指令接入)
- [Web Push 推送通知](#web-push-推送通知)
- [日常运维](#日常运维)
- [安全说明](#安全说明)
- [故障排查](#故障排查)

---

## 项目简介

取件助手是一个短信取件码识别与管理工具，核心功能：

- 📱 **短信解析** — 自动识别快递短信中的取件码、驿站名称、快递公司
- 🤖 **AI 识别** — 支持接入 OpenAI 兼容 API，用大模型识别复杂短信
- 📦 **包裹管理** — 按驿站分组、一键取出、状态追踪
- 🔔 **推送通知** — Web Push 实时通知 + 每日汇总推送
- 🔐 **多用户** — Cookie-only 永久登录，数据完全隔离
- 📲 **PWA** — 支持添加到主屏幕，原生 App 体验

---

## 系统要求

| 组件 | 最低版本 |
|------|---------|
| Ubuntu | 22.04+ |
| PHP | 8.3+ (fpm, mysql, mbstring, curl, gmp) |
| MySQL | 8.0+ |
| Nginx | 1.18+ |
| Composer | 2.x (已内置 composer.phar) |

---

## 一键部署

```bash
# 1. 解压部署包
tar xzf express-pickup-v1.0.0.tar.gz
cd express-pickup

# 2. 执行部署脚本（需 root）
sudo bash setup.sh
```

脚本会交互式询问域名，自动完成：
- ✅ 安装系统依赖 (PHP 8.3, MySQL, Nginx)
- ✅ 创建数据库并导入表结构
- ✅ 生成配置文件 (含随机密钥)
- ✅ 安装 Composer 依赖
- ✅ 配置 Nginx (含目录安全限制)
- ✅ 设置目录权限
- ✅ 配置定时任务 (每日推送)
- ✅ 创建管理员账户
- ✅ 可选申请 SSL 证书

部署完成后会显示管理员账户密码，请**立即登录并修改密码**。

---

## 手动部署

如果需要更精细的控制，可按以下步骤手动操作：

### 1. 安装系统依赖

```bash
apt update
apt install -y nginx php8.3-fpm php8.3-mysql php8.3-mbstring \
    php8.3-xml php8.3-curl php8.3-gmp php8.3-intl \
    mysql-server curl certbot python3-certbot-nginx
```

### 2. 创建数据库

```bash
mysql -u root <<EOF
CREATE DATABASE express_pickup CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
CREATE USER 'express_pickup'@'localhost' IDENTIFIED BY '你的密码';
GRANT ALL PRIVILEGES ON express_pickup.* TO 'express_pickup'@'localhost';
FLUSH PRIVILEGES;
EOF

# 导入表结构
mysql -u express_pickup -p express_pickup < database/install.sql

# 执行迁移（可选，如需AI识别和驿站管理功能）
mysql -u express_pickup -p express_pickup < database/migrate_ai.sql
mysql -u express_pickup -p express_pickup < database/migrate_station_settings.sql
mysql -u express_pickup -p express_pickup < database/migrate_notifications.sql
```

### 3. 配置应用

```bash
# 复制配置模板
cp config.example.php includes/config.php

# 编辑配置
vim includes/config.php
```

修改以下配置项：
- `DB_PASS` — 数据库密码
- `APP_KEY_HEX` — 用 `openssl rand -hex 32` 生成
- `APP_BASE_URL` — 你的域名，如 `https://pickup.example.com`
- `VAPID_PUBLIC_KEY` / `VAPID_PRIVATE_KEY` — Web Push 密钥

生成 VAPID 密钥：
```bash
php -r "require 'vendor/autoload.php';
  \$k = Minishlink\WebPush\VAPID::createVapidKeys();
  echo json_encode(\$k);"
```

### 4. 安装 Composer 依赖

```bash
php composer.phar install --no-dev --optimize-autoloader
```

### 5. 配置 Nginx

```bash
# 复制配置（修改域名和路径）
cp nginx-pickup.conf /etc/nginx/sites-available/express-pickup
vim /etc/nginx/sites-available/express-pickup

# 启用站点
ln -sf /etc/nginx/sites-available/express-pickup /etc/nginx/sites-enabled/
rm -f /etc/nginx/sites-enabled/default
nginx -t && systemctl reload nginx
```

### 6. 设置权限

```bash
mkdir -p data
chown -R www-data:www-data data
chmod 750 data

# 配置文件不要公开
chmod 600 includes/config.php
```

### 7. 配置定时任务

```bash
cat > /etc/cron.d/express-pickup <<'EOF'
* * * * * www-data flock -n /path/to/express-pickup/data/express-pickup-daily-push.lock /usr/bin/php /path/to/express-pickup/bin/send_daily_notifications.php >> /var/log/express-pickup-daily-push.log 2>&1
EOF
chmod 644 /etc/cron.d/express-pickup
```

### 8. 创建管理员

```bash
php -r "
require 'includes/config.php';
require 'includes/db.php';
\$hash = password_hash('你的密码', PASSWORD_BCRYPT);
db()->prepare('INSERT INTO users(username,password_hash) VALUES(?,?)')
  ->execute(['admin', \$hash]);
echo '管理员创建成功';
"
```

### 9. 申请 SSL

```bash
certbot --nginx -d your-domain.com
```

---

## 配置说明

### includes/config.php

| 常量 | 说明 |
|------|------|
| `DB_HOST` | MySQL 主机，通常 `localhost` |
| `DB_NAME` | 数据库名 `express_pickup` |
| `DB_USER` | 数据库用户 |
| `DB_PASS` | 数据库密码 |
| `APP_KEY_HEX` | AES-256-GCM 加密密钥 (64位hex) |
| `APP_BASE_URL` | 网站完整 URL |
| `COOKIE_NAME` | 登录 Cookie 名称 |
| `VAPID_PUBLIC_KEY` | Web Push 公钥 |
| `VAPID_PRIVATE_KEY` | Web Push 私钥 |
| `VAPID_SUBJECT` | Web Push 主题（通常同 APP_BASE_URL） |

### 数据库表

| 表名 | 说明 |
|------|------|
| `users` | 用户账户 |
| `login_tokens` | 登录 Token (Cookie-only) |
| `api_tokens` | 快捷指令 API Token |
| `ai_providers` | AI 识别配置（每用户独立） |
| `incoming_messages` | 原始短信记录 |
| `stations` | 驿站信息 |
| `parcels` | 包裹/取件码 |
| `notification_preferences` | 通知偏好设置 |
| `push_subscriptions` | Web Push 订阅 |

---

## iOS 快捷指令接入

1. 登录取件助手网页
2. 进入「设置 → API Token」页面
3. 创建新 Token，复制 Token 值
4. 在 iOS 快捷指令中配置：
   - URL: `https://your-domain.com/api/ingest.php`
   - Method: `POST`
   - Header: `Authorization: Bearer <你的Token>`
   - Body: `{"txt": "短信内容", "phone": "发送号码"}`

---

## Web Push 推送通知

支持两种通知：

1. **新包裹通知** — 收到取件码时即时推送
2. **每日汇总** — 每天定时推送未取包裹提醒

用户在「设置」页面开启通知并授权浏览器通知权限即可。

---

## 日常运维

### 查看日志

```bash
# 每日推送日志
tail -f /var/log/express-pickup-daily-push.log

# PHP 错误日志
tail -f /var/log/php8.3-fpm.log

# Nginx 日志
tail -f /var/log/nginx/error.log
```

### 备份数据库

```bash
mysqldump -u express_pickup -p express_pickup > backup_$(date +%Y%m%d).sql
```

### 更新部署

```bash
# 1. 备份数据库
mysqldump -u express_pickup -p express_pickup > backup_$(date +%Y%m%d).sql

# 2. 替换文件（保留 config.php 和 data/ 目录）
# 3. 更新依赖
php composer.phar install --no-dev --optimize-autoloader

# 4. 执行新迁移（如有）
mysql -u express_pickup -p express_pickup < database/migrate_xxx.sql

# 5. 重启 PHP-FPM
systemctl restart php8.3-fpm
```

### 修改管理员密码

登录后进入「设置 → 账户安全」修改密码。

---

## 安全说明

- 🔐 Cookie Token 使用 SHA-256 哈希存储，数据库不存明文
- 🔑 API Token 使用 AES-256-GCM 加密存储
- 🛡️ 所有 JSON 写操作校验 CSRF Token
- 🚫 Nginx 禁止访问 `includes/`、`database/`、`data/` 等敏感目录
- 👤 每用户数据完全隔离，所有查询必须携带 `user_id`
- 📝 配置文件权限 600，仅 Web 服务器可读

---

## 故障排查

### 短信接收失败

```bash
# 检查 API 是否可达
curl -X POST https://your-domain.com/api/ingest.php \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"txt":"【菜鸟驿站】您的快递已到，取件码1-2-3，请在19:00前取件"}'

# 检查 PHP 错误日志
tail -20 /var/log/php8.3-fpm.log
```

### 推送通知不工作

```bash
# 检查 cron 是否运行
systemctl status cron

# 手动执行推送脚本
php bin/send_daily_notifications.php

# 检查 VAPID 密钥配置
grep VAPID includes/config.php
```

### 页面 502 错误

```bash
# 检查 PHP-FPM
systemctl status php8.3-fpm
systemctl restart php8.3-fpm

# 检查 socket 文件
ls -la /run/php/php8.3-fpm.sock
```

### 数据库连接失败

```bash
# 测试数据库连接
mysql -u express_pickup -p express_pickup -e "SELECT 1;"

# 检查 MySQL 状态
systemctl status mysql
```

---

## 文件结构

```
express-pickup/
├── api/                    # API 接口
│   ├── account.php         # 账户管理
│   ├── ai_settings.php     # AI 识别配置
│   ├── ai_status.php       # AI 状态查询
│   ├── ingest.php          # 短信接收入口
│   ├── manual_ingest.php   # 手动添加取件码
│   ├── my_stations.php     # 我的驿站
│   ├── notifications.php   # 通知管理
│   ├── parcels.php         # 包裹列表/操作
│   ├── retry_ai.php        # 重试 AI 识别
│   ├── stations.php        # 驿站操作
│   └── tokens.php          # API Token 管理
├── assets/                 # 静态资源
│   ├── css/app.css         # 样式
│   ├── icons/              # PWA 图标
│   ├── images/couriers/    # 快递公司 Logo
│   ├── js/
│   │   ├── app.js          # 主逻辑
│   │   └── login.js        # 登录页
│   └── vendor/fontawesome/ # Font Awesome
├── bin/                    # 定时脚本
│   └── send_daily_notifications.php
├── database/               # 数据库脚本
│   ├── install.sql         # 全量建表
│   └── migrate_*.sql       # 增量迁移
├── data/                   # 运行时数据（不公开）
├── docs/                   # 开发文档
├── includes/               # PHP 核心（不公开）
│   ├── ai_client.php       # AI API 客户端
│   ├── ai_recognition.php  # AI 识别逻辑
│   ├── api_auth.php        # API Token 鉴权
│   ├── app.php             # 通用工具函数
│   ├── auth.php            # Cookie 登录
│   ├── bootstrap.php       # 快捷指令引导
│   ├── config.php          # 配置（需自建）
│   ├── db.php              # 数据库连接
│   ├── push.php            # Web Push
│   └── sms_parser.php      # 短信解析器
├── scripts/                # 维护脚本
├── tests/                  # 测试文件
├── vendor/                 # Composer 依赖
├── composer.json           # Composer 配置
├── composer.lock           # 依赖锁定
├── composer.phar           # Composer 二进制
├── config.example.php      # 配置模板
├── favicon.ico             # 网站图标
├── index.php               # 主页面
├── login.php               # 登录页面
├── manifest.webmanifest    # PWA 清单
├── nginx-pickup.conf       # Nginx 配置示例
├── service-worker.js       # Service Worker
└── setup.sh                # 一键部署脚本
```

---

## 许可证

MIT License
