#!/usr/bin/env bash
set -Eeuo pipefail

# 取件助手宝塔部署脚本 v2026.07.24.1
# 用法：bash deploy.sh       安装/升级
#       bash deploy.sh --check  仅检查，不改数据库和定时任务

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
CHECK_ONLY=0
[[ "${1:-}" == "--check" ]] && CHECK_ONLY=1
PHP_BIN="${PHP_BIN:-$(command -v php || true)}"
[[ -n "$PHP_BIN" ]] || for candidate in /www/server/php/83/bin/php /www/server/php/84/bin/php; do [[ -x "$candidate" ]] && PHP_BIN="$candidate" && break; done
MYSQL_BIN="${MYSQL_BIN:-$(command -v mysql || true)}"
[[ -n "$MYSQL_BIN" ]] || for candidate in /www/server/mysql/bin/mysql /usr/local/mysql/bin/mysql; do [[ -x "$candidate" ]] && MYSQL_BIN="$candidate" && break; done
CRON_FILE="/etc/cron.d/express-pickup-notifications"
LOG_FILE="${APP_DIR}/data/notifications.log"
CONFIG_FILE="${APP_DIR}/includes/config.php"

ok(){ printf '\033[32m[✓]\033[0m %s\n' "$*"; }
info(){ printf '\033[36m[→]\033[0m %s\n' "$*"; }
warn(){ printf '\033[33m[!]\033[0m %s\n' "$*"; }
die(){ printf '\033[31m[✗]\033[0m %s\n' "$*" >&2; exit 1; }

printf '\n取件助手宝塔部署脚本 v2026.07.24.1\n目录：%s\n模式：%s\n\n' "$APP_DIR" "$([[ $CHECK_ONLY -eq 1 ]] && echo 仅检查 || echo 安装/升级)"

[[ -n "$PHP_BIN" ]] || die '未找到 PHP CLI，请在宝塔安装 PHP 8.3 并启用命令行版本'
[[ -n "$MYSQL_BIN" ]] || die '未找到 mysql 客户端，请在宝塔安装 MySQL 8.0 客户端'
PHP_VERSION="$($PHP_BIN -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')"
$PHP_BIN -r 'exit(version_compare(PHP_VERSION,"8.3.0",">=")?0:1);' || die "PHP 版本过低：${PHP_VERSION}，需要 8.3+"
for ext in pdo_mysql mbstring curl openssl json fileinfo; do $PHP_BIN -r "exit(extension_loaded('$ext')?0:1);" || die "缺少 PHP 扩展：$ext"; done
ok "PHP ${PHP_VERSION} 与必要扩展正常"

for f in index.php includes/db.php database/install.sql bin/send_daily_notifications.php composer.json; do [[ -f "$APP_DIR/$f" ]] || die "部署包不完整，缺少 $f"; done
[[ -f "$CONFIG_FILE" ]] || die '缺少 includes/config.php。请复制 config.example.php 到 includes/config.php，并填写数据库与网站地址'

# 禁止把模板占位值带入生产环境。
$PHP_BIN -r 'require $argv[1]; $bad=[]; foreach(["DB_NAME","DB_USER","DB_PASS","APP_BASE_URL"] as $c){if(!defined($c)||trim((string)constant($c))===""||str_contains((string)constant($c),"请修改")||str_contains((string)constant($c),"your-domain"))$bad[]=$c;} if($bad){fwrite(STDERR,"未配置：".implode(", ",$bad).PHP_EOL);exit(1);}' "$CONFIG_FILE" || die '请先完成 includes/config.php 中的数据库和域名配置'
ok '配置文件基础字段完整'

cd "$APP_DIR"
if [[ ! -f vendor/autoload.php ]]; then
  info '安装 Composer 依赖'
  if [[ -f composer.phar ]]; then "$PHP_BIN" composer.phar install --no-dev --prefer-dist --optimize-autoloader --no-interaction; 
  elif command -v composer >/dev/null; then composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction;
  else die 'vendor 不完整且未找到 composer/composer.phar'; fi
fi
$PHP_BIN -r 'require "vendor/autoload.php"; exit(class_exists("Minishlink\\WebPush\\WebPush")?0:1);' || die 'Web Push Composer 依赖不完整'
ok 'Composer 运行依赖正常'

if [[ $CHECK_ONLY -eq 0 ]]; then
  # APP_KEY/VAPID 可在模板中保留 AUTO_GENERATE，由部署脚本首次生成；已存在值永不覆盖。
  "$PHP_BIN" "$APP_DIR/bin/finalize_config.php" "$CONFIG_FILE"
  ok '应用加密密钥与 Web Push 密钥已就绪'
fi

# 用 PHP 读取常量后 Base64 传给 Shell，避免密码中的特殊字符被解释。
eval "$($PHP_BIN -r 'require $argv[1]; foreach(["DB_HOST","DB_NAME","DB_USER","DB_PASS","APP_BASE_URL"] as $c){echo $c."_B64=".base64_encode((string)constant($c)).PHP_EOL;}' "$CONFIG_FILE")"
dec(){ printf '%s' "$1" | base64 -d; }
DB_HOST_V="$(dec "$DB_HOST_B64")"; DB_NAME_V="$(dec "$DB_NAME_B64")"; DB_USER_V="$(dec "$DB_USER_B64")"; DB_PASS_V="$(dec "$DB_PASS_B64")"; APP_URL_V="$(dec "$APP_BASE_URL_B64")"
MYSQL=("$MYSQL_BIN" "--protocol=TCP" "-h" "$DB_HOST_V" "-u" "$DB_USER_V" "--default-character-set=utf8mb4")
export MYSQL_PWD="$DB_PASS_V"
"${MYSQL[@]}" -Nse 'SELECT VERSION()' "$DB_NAME_V" >/dev/null || die '数据库连接失败，请检查 includes/config.php、宝塔数据库权限和数据库是否已创建'
ok "数据库连接成功：${DB_NAME_V}"

if [[ $CHECK_ONLY -eq 0 ]]; then
  info '导入完整结构并执行幂等迁移'
  TMP_SQL="$(mktemp)"; trap 'rm -f "${TMP_SQL:-}"' EXIT
  # 宝塔已经创建数据库；移除 install.sql 中 CREATE DATABASE/USE，直接导入当前配置的目标库，避免要求 CREATE DATABASE 权限。
  sed -e '/^CREATE DATABASE IF NOT EXISTS express_pickup /d' -e '/^USE express_pickup;/d' database/install.sql > "$TMP_SQL"
  # 已有站点升级前先做一份数据库备份；全新空库跳过。
  EXISTING_TABLES="$("${MYSQL[@]}" -Nse "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='${DB_NAME_V//\'/\'\'}'" 2>/dev/null || echo 0)"
  if [[ "$EXISTING_TABLES" != "0" ]]; then
    MYSQLDUMP_BIN="${MYSQLDUMP_BIN:-$(command -v mysqldump || true)}"
    [[ -n "$MYSQLDUMP_BIN" ]] || [[ ! -x /www/server/mysql/bin/mysqldump ]] || MYSQLDUMP_BIN=/www/server/mysql/bin/mysqldump
    if [[ -n "$MYSQLDUMP_BIN" ]]; then
      BACKUP_DIR="$APP_DIR/data/deploy-backups"; mkdir -p "$BACKUP_DIR"
      DUMP_RAW="$(mktemp)"
      if "$MYSQLDUMP_BIN" --protocol=TCP -h "$DB_HOST_V" -u "$DB_USER_V" --single-transaction --no-tablespaces --default-character-set=utf8mb4 "$DB_NAME_V" > "$DUMP_RAW"; then
        gzip -c "$DUMP_RAW" > "$BACKUP_DIR/db-before-deploy-$(date +%Y%m%d_%H%M%S).sql.gz"
        rm -f "$DUMP_RAW"
        ok '已有数据库已在 data/deploy-backups 中备份'
      else
        rm -f "$DUMP_RAW"
        die '已有数据库自动备份失败，已停止升级，原数据库未执行结构变更'
      fi
    else
      warn '未找到 mysqldump，无法自动备份已有数据库；继续前请确认宝塔已有数据库备份'
    fi
  fi
  "${MYSQL[@]}" "$DB_NAME_V" < "$TMP_SQL"
  for migration in database/migrate_*.sql; do
    [[ -f "$migration" ]] || continue
    info "迁移：$(basename "$migration")"
    sed -e '/^USE express_pickup;/d' "$migration" | "${MYSQL[@]}" "$DB_NAME_V"
  done
fi

for table in users login_tokens api_tokens ai_providers incoming_messages stations parcels notification_preferences push_subscriptions share_links share_link_parcels; do
  found="$("${MYSQL[@]}" -Nse "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='${DB_NAME_V//\'/\'\'}' AND table_name='${table//\'/\'\'}'" 2>/dev/null)"
  [[ "$found" == "1" ]] || die "数据库结构缺少表：$table"
done
ok '数据库完整结构验证通过（含 notification_preferences）'

if [[ $CHECK_ONLY -eq 0 ]]; then
  # 空数据库创建 ID=1 管理员；已有用户时绝不改变身份或密码。
  USER_COUNT="$("${MYSQL[@]}" -Nse 'SELECT COUNT(*) FROM users' "$DB_NAME_V")"
  if [[ "$USER_COUNT" == "0" ]]; then
    ADMIN_PASS="$($PHP_BIN -r 'echo bin2hex(random_bytes(8));')"
    ADMIN_HASH="$($PHP_BIN -r 'echo password_hash($argv[1],PASSWORD_DEFAULT);' "$ADMIN_PASS")"
    "$MYSQL_BIN" --protocol=TCP -h "$DB_HOST_V" -u "$DB_USER_V" "$DB_NAME_V" --execute="INSERT INTO users(id,username,password_hash) VALUES(1,'admin','${ADMIN_HASH//\'/\'\'}')"
    umask 077; printf 'username=admin\npassword=%s\n' "$ADMIN_PASS" > "$APP_DIR/.initial_credentials"
    warn "已创建 ID=1 管理员。初始凭据保存在 ${APP_DIR}/.initial_credentials，请登录后立即改密"
  else
    ok "保留现有 ${USER_COUNT} 个用户，不修改管理员和密码"
  fi

  WEB_USER="${WEB_USER:-$(stat -c '%U' "$APP_DIR/index.php" 2>/dev/null || echo www)}"
  [[ "$WEB_USER" != root ]] || WEB_USER="$(id www >/dev/null 2>&1 && echo www || echo www-data)"
  id "$WEB_USER" >/dev/null 2>&1 || WEB_USER="$(id www-data >/dev/null 2>&1 && echo www-data || id -un)"
  mkdir -p "$APP_DIR/data"; touch "$LOG_FILE"
  chown -R "$WEB_USER":"$(id -gn "$WEB_USER")" "$APP_DIR/data"
  chmod 750 "$APP_DIR/data"; chmod 640 "$CONFIG_FILE"; chmod 600 "$APP_DIR/.initial_credentials" 2>/dev/null || true
  find "$APP_DIR" -type d -not -path "$APP_DIR/data*" -exec chmod 755 {} +
  find "$APP_DIR" -type f -not -path "$APP_DIR/data/*" -not -path "$CONFIG_FILE" -not -name '.initial_credentials' -exec chmod 644 {} +
  chmod 755 "$APP_DIR/deploy.sh"
  ok "文件权限已设置（运行用户：$WEB_USER）"

  CRON_LINE="* * * * * $WEB_USER flock -n $APP_DIR/data/express-pickup-daily-push.lock $PHP_BIN $APP_DIR/bin/send_daily_notifications.php >> $LOG_FILE 2>&1"
  if [[ $EUID -eq 0 && -d /etc/cron.d ]]; then
    printf '# 取件助手：每日/逾期 Web Push 扫描\n%s\n' "$CRON_LINE" > "$CRON_FILE"; chmod 644 "$CRON_FILE"
    ok "定时任务已安装：$CRON_FILE"
  else
    warn '当前不是 root，无法写入 /etc/cron.d。请在宝塔【计划任务 → Shell脚本 → 每分钟】添加：'
    printf '%s\n' "flock -n $APP_DIR/data/express-pickup-daily-push.lock $PHP_BIN $APP_DIR/bin/send_daily_notifications.php >> $LOG_FILE 2>&1"
  fi
fi

$PHP_BIN -l index.php >/dev/null; $PHP_BIN -l admin/index.php >/dev/null; $PHP_BIN -l bin/send_daily_notifications.php >/dev/null
$PHP_BIN -r 'require "includes/db.php"; echo db()->query("SELECT COUNT(*) FROM users")->fetchColumn();' >/dev/null
ok 'PHP 与真实数据库运行检查通过'

printf '\n\033[32m部署检查完成。\033[0m\n网站：%s\n目录：%s\n' "$APP_URL_V" "$APP_DIR"
printf '宝塔 Nginx 请加入：deploy/nginx-security.conf（把 root 保持为当前网站目录）。\n'
printf '再次检查：bash deploy.sh --check\n\n'
