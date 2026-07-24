#!/usr/bin/env bash
set -euo pipefail

# ============================================================
#  取件助手 (Express Pickup) - 一键部署脚本
#  兼容 Ubuntu 22.04 / 24.04
# ============================================================

RED='\033[0;31m'; GREEN='\033[0;32m'; YELLOW='\033[1;33m'; NC='\033[0m'
info()  { echo -e "${GREEN}[✓]${NC} $*"; }
warn()  { echo -e "${YELLOW}[!]${NC} $*"; }
error() { echo -e "${RED}[✗]${NC} $*"; exit 1; }

SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
INSTALL_DIR="${INSTALL_DIR:-$SCRIPT_DIR}"
DOMAIN="${DOMAIN:-}"
DB_NAME="express_pickup"
DB_USER="express_pickup"
DB_PASS=""
APP_KEY_HEX=""
VAPID_PUBLIC=""
VAPID_PRIVATE=""

# ---- 交互式收集配置 ----
collect_config() {
    echo ""
    echo "=========================================="
    echo "  取件助手 部署向导"
    echo "=========================================="
    echo ""

    if [ -z "$DOMAIN" ]; then
        read -rp "请输入域名 (如 pickup.example.com): " DOMAIN
    fi
    [ -z "$DOMAIN" ] && error "域名不能为空"

    DB_PASS=$(openssl rand -base64 18 | tr -dc 'a-zA-Z0-9' | head -c 20)
    APP_KEY_HEX=$(openssl rand -hex 32)

    echo ""
    info "配置信息："
    echo "  域名:     $DOMAIN"
    echo "  安装目录: $INSTALL_DIR"
    echo "  数据库:   $DB_NAME / $DB_USER"
    echo ""
    read -rp "确认开始部署？(y/N) " confirm
    [[ "$confirm" =~ ^[Yy]$ ]] || exit 0
}

# ---- 系统依赖 ----
install_deps() {
    info "更新软件源..."
    apt-get update -qq

    info "安装系统依赖..."
    apt-get install -y -qq nginx php8.3-fpm php8.3-mysql php8.3-mbstring \
        php8.3-xml php8.3-curl php8.3-gmp php8.3-intl \
        mysql-server curl unzip certbot python3-certbot-nginx >/dev/null

    # 确保 PHP-FPM 运行
    systemctl enable php8.3-fpm
    systemctl start php8.3-fpm

    info "系统依赖安装完成"
}

# ---- MySQL 数据库 ----
setup_mysql() {
    info "配置 MySQL 数据库..."

    # 确保 MySQL 运行
    systemctl enable mysql
    systemctl start mysql

    mysql -u root <<EOF
CREATE DATABASE IF NOT EXISTS $DB_NAME CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
CREATE USER IF NOT EXISTS '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';
GRANT ALL PRIVILEGES ON $DB_NAME.* TO '$DB_USER'@'localhost';
FLUSH PRIVILEGES;
EOF

    info "导入数据库表结构..."
    mysql -u "$DB_USER" -p"$DB_PASS" "$DB_NAME" < "$INSTALL_DIR/database/install.sql"

    # 运行迁移脚本
    for migration in "$INSTALL_DIR"/database/migrate_*.sql; do
        [ -f "$migration" ] && mysql -u "$DB_USER" -p"$DB_PASS" "$DB_NAME" < "$migration" 2>/dev/null || true
    done

    info "数据库配置完成"
}

# ---- 生成配置文件 ----
generate_config() {
    info "生成配置文件..."

    # 生成 VAPID 密钥
    if [ -f "$INSTALL_DIR/vendor/autoload.php" ]; then
        VAPID_KEYS=$(php -r "
            require '$INSTALL_DIR/vendor/autoload.php';
            \$keys = Minishlink\WebPush\VAPID::createVapidKeys();
            echo json_encode(\$keys);
        " 2>/dev/null || echo "")
        if [ -n "$VAPID_KEYS" ]; then
            VAPID_PUBLIC=$(echo "$VAPID_KEYS" | php -r "echo json_decode(file_get_contents('php://stdin'))->publicKey;")
            VAPID_PRIVATE=$(echo "$VAPID_KEYS" | php -r "echo json_decode(file_get_contents('php://stdin'))->privateKey;")
        fi
    fi

    # 如果 VAPID 生成失败，用占位符
    [ -z "$VAPID_PUBLIC" ] && VAPID_PUBLIC="PLEASE_REGENERATE_VAPID_KEYS"
    [ -z "$VAPID_PRIVATE" ] && VAPID_PRIVATE="PLEASE_REGENERATE_VAPID_KEYS"

    cat > "$INSTALL_DIR/includes/config.php" <<PHPCONFIG
<?php
declare(strict_types=1);
const DB_HOST = 'localhost';
const DB_NAME = '$DB_NAME';
const DB_USER = '$DB_USER';
const DB_PASS = '$DB_PASS';
const APP_KEY_HEX = '$APP_KEY_HEX';
const APP_BASE_URL = 'https://$DOMAIN';
const COOKIE_NAME = 'pickup_login';
const VAPID_PUBLIC_KEY = '$VAPID_PUBLIC';
const VAPID_PRIVATE_KEY = '$VAPID_PRIVATE';
const VAPID_SUBJECT = APP_BASE_URL;
PHPCONFIG

    chmod 600 "$INSTALL_DIR/includes/config.php"
    info "配置文件已生成"
}

# ---- 安装 Composer 依赖 ----
install_composer_deps() {
    info "安装 Composer 依赖..."
    cd "$INSTALL_DIR"

    if [ ! -f vendor/autoload.php ]; then
        php composer.phar install --no-dev --optimize-autoloader --no-interaction 2>/dev/null || {
            warn "composer.phar 失败，尝试下载最新版..."
            curl -sS https://getcomposer.org/installer | php
            php composer.phar install --no-dev --optimize-autoloader --no-interaction
        }
    else
        php composer.phar install --no-dev --optimize-autoloader --no-interaction 2>/dev/null || true
    fi

    info "Composer 依赖安装完成"
}

# ---- Nginx 配置 ----
setup_nginx() {
    info "配置 Nginx..."

    cat > /etc/nginx/sites-available/express-pickup <<NGINX
server {
    listen 80;
    listen [::]:80;
    server_name $DOMAIN;

    root $INSTALL_DIR;
    index index.php;

    client_max_body_size 32k;

    location ^~ /.well-known/acme-challenge/ {
        allow all;
        try_files \$uri =404;
    }

    location ^~ /includes/ { deny all; }
    location ^~ /database/ { deny all; }
    location ^~ /data/ { deny all; }
    location ^~ /docs/ { deny all; }
    location ^~ /tests/ { deny all; }
    location ^~ /scripts/ { deny all; }
    location ^~ /deploy/ { deny all; }
    location ~ /\. { deny all; }

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location ~ \.php\$ {
        try_files \$uri =404;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }
}
NGINX

    ln -sf /etc/nginx/sites-available/express-pickup /etc/nginx/sites-enabled/
    rm -f /etc/nginx/sites-enabled/default

    nginx -t || error "Nginx 配置检测失败"
    systemctl reload nginx

    info "Nginx 配置完成"
}

# ---- 目录权限 ----
setup_permissions() {
    info "设置目录权限..."

    mkdir -p "$INSTALL_DIR/data"
    chown -R www-data:www-data "$INSTALL_DIR/data"
    chmod 750 "$INSTALL_DIR/data"

    # 确保日志目录
    mkdir -p /var/log
    touch /var/log/express-pickup-daily-push.log
    chown www-data:www-data /var/log/express-pickup-daily-push.log

    info "权限设置完成"
}

# ---- Cron 定时任务 ----
setup_cron() {
    info "配置定时任务..."

    CRON_FILE="/etc/cron.d/express-pickup"
    cat > "$CRON_FILE" <<CRON
# 取件助手 - 每日推送通知
* * * * * www-data flock -n $INSTALL_DIR/data/express-pickup-daily-push.lock /usr/bin/php $INSTALL_DIR/bin/send_daily_notifications.php >> /var/log/express-pickup-daily-push.log 2>&1
CRON
    chmod 644 "$CRON_FILE"

    info "定时任务配置完成"
}

# ---- 生成初始管理员 ----
create_admin() {
    info "生成管理员账户..."

    ADMIN_USER="admin"
    ADMIN_PASS=$(openssl rand -base64 12 | tr -dc 'a-zA-Z0-9' | head -c 16)
    ADMIN_PASS_HASH=$(php -r "echo password_hash('$ADMIN_PASS', PASSWORD_BCRYPT);")

    mysql -u "$DB_USER" -p"$DB_PASS" "$DB_NAME" -e \
        "INSERT IGNORE INTO users(username, password_hash) VALUES('$ADMIN_USER', '$ADMIN_PASS_HASH');"

    # 保存凭据
    CRED_FILE="$INSTALL_DIR/.initial_credentials"
    cat > "$CRED_FILE" <<CREDS
username=$ADMIN_USER
password=$ADMIN_PASS
CREDS
    chmod 600 "$CRED_FILE"
    chown www-data:www-data "$CRED_FILE"

    echo ""
    echo "=========================================="
    echo "  管理员账户（仅显示一次）"
    echo "=========================================="
    echo "  用户名: $ADMIN_USER"
    echo "  密  码: $ADMIN_PASS"
    echo "=========================================="
    echo ""
    warn "请立即登录并修改密码！此信息保存在 $CRED_FILE"
}

# ---- SSL 证书 ----
setup_ssl() {
    echo ""
    read -rp "是否申请 Let's Encrypt SSL 证书？(y/N) " ssl_confirm
    if [[ "$ssl_confirm" =~ ^[Yy]$ ]]; then
        info "申请 SSL 证书..."
        certbot --nginx -d "$DOMAIN" --non-interactive --agree-tos --register-unsafely-without-email || {
            warn "SSL 证书申请失败，可稍后手动运行: certbot --nginx -d $DOMAIN"
        }
    else
        warn "跳过 SSL 配置，可稍后运行: certbot --nginx -d $DOMAIN"
    fi
}

# ---- 完成 ----
finish() {
    echo ""
    echo "=========================================="
    echo "  部署完成！"
    echo "=========================================="
    echo ""
    echo "  访问地址: https://$DOMAIN"
    echo ""
    echo "  数据库:   $DB_NAME / $DB_USER"
    echo "  密码:     $DB_PASS"
    echo ""
    echo "  安装目录: $INSTALL_DIR"
    echo "  配置文件: $INSTALL_DIR/includes/config.php"
    echo "  日志文件: /var/log/express-pickup-daily-push.log"
    echo ""
    echo "  如需重新生成 VAPID 密钥："
    echo "  php -r \"require 'vendor/autoload.php';"
    echo "    \\\$k=Minishlink\WebPush\VAPID::createVapidKeys();"
    echo "    echo json_encode(\\\$k);\""
    echo ""
    warn "请立即登录并修改初始密码！"
    echo ""
}

# ---- 主流程 ----
main() {
    [ "$(id -u)" -ne 0 ] && error "请使用 root 或 sudo 运行此脚本"

    collect_config
    install_deps
    install_composer_deps
    setup_mysql
    generate_config
    setup_nginx
    setup_permissions
    setup_cron
    create_admin
    setup_ssl
    finish
}

main "$@"
