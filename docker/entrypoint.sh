#!/usr/bin/env bash
set -Eeuo pipefail

APP_DIR=/var/www/html
STATE_DIR=/var/lib/qujianma
DB_MODE="${DB_MODE:-embedded}"
mkdir -p "$STATE_DIR" "$APP_DIR/data" /run/mysqld
chown -R www-data:www-data "$STATE_DIR" "$APP_DIR/data"

if [[ "$DB_MODE" == embedded ]]; then
  export START_EMBEDDED_DB=true
  chown -R mysql:mysql /var/lib/mysql /run/mysqld
  if [[ ! -d /var/lib/mysql/mysql ]]; then
    echo '[qujianma] 初始化内置 MariaDB...'
    mariadb-install-db --user=mysql --datadir=/var/lib/mysql --skip-test-db >/dev/null
  fi
  /usr/sbin/mariadbd --user=mysql --skip-networking=0 --bind-address=127.0.0.1 &
  bootstrap_pid=$!
  trap 'kill "$bootstrap_pid" 2>/dev/null || true' EXIT
  for _ in $(seq 1 60); do mariadb-admin ping --silent >/dev/null 2>&1 && break; sleep 1; done
  mariadb-admin ping --silent >/dev/null 2>&1 || { echo '[qujianma] MariaDB 启动失败' >&2; exit 1; }

  php "$APP_DIR/docker/generate-config.php"
  DB_NAME_V="${DB_NAME:-qujianma}"; DB_USER_V="${DB_USER:-qujianma}"
  DB_PASS_V="$(php -r 'require "/var/www/html/includes/config.php"; echo DB_PASS;')"
  ROOT_PASS_FILE="$STATE_DIR/mysql_root_password"
  ROOT_PASS="${DB_ROOT_PASSWORD:-}"
  [[ -n "$ROOT_PASS" ]] || [[ ! -s "$ROOT_PASS_FILE" ]] || ROOT_PASS="$(<"$ROOT_PASS_FILE")"
  [[ -n "$ROOT_PASS" ]] || ROOT_PASS="$(openssl rand -hex 16)"
  printf '%s' "$ROOT_PASS" > "$ROOT_PASS_FILE"; chmod 600 "$ROOT_PASS_FILE"

  mariadb --protocol=socket <<SQL
CREATE DATABASE IF NOT EXISTS \`${DB_NAME_V//\`/\`\`}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '${DB_USER_V//\'/\'\'}'@'127.0.0.1' IDENTIFIED BY '${DB_PASS_V//\'/\'\'}';
ALTER USER '${DB_USER_V//\'/\'\'}'@'127.0.0.1' IDENTIFIED BY '${DB_PASS_V//\'/\'\'}';
GRANT ALL PRIVILEGES ON \`${DB_NAME_V//\`/\`\`}\`.* TO '${DB_USER_V//\'/\'\'}'@'127.0.0.1';
FLUSH PRIVILEGES;
SQL
  php "$APP_DIR/docker/init-database.php"
  mariadb-admin shutdown >/dev/null
  wait "$bootstrap_pid" || true
  trap - EXIT
else
  export START_EMBEDDED_DB=false
  php "$APP_DIR/docker/generate-config.php"
  echo '[qujianma] 等待外部 MySQL/MariaDB...'
  for _ in $(seq 1 60); do php -r 'require "/var/www/html/includes/config.php"; try{$p=new PDO("mysql:host=".DB_HOST.";port=".DB_PORT,DB_USER,DB_PASS);exit(0);}catch(Throwable){exit(1);}' && break; sleep 2; done
  php "$APP_DIR/docker/init-database.php"
fi

cat > /etc/cron.d/qujianma-notifications <<EOF
* * * * * www-data flock -n $APP_DIR/data/express-pickup-daily-push.lock /usr/local/bin/php $APP_DIR/bin/send_daily_notifications.php >> /proc/1/fd/1 2>> /proc/1/fd/2
EOF
chmod 0644 /etc/cron.d/qujianma-notifications

chown -R www-data:www-data "$APP_DIR/data" "$STATE_DIR"
chmod 0750 "$APP_DIR/data" "$STATE_DIR"

echo '[qujianma] 启动完成，容器内监听 80，默认宿主机端口 8077'
exec /usr/bin/supervisord -c /etc/supervisor/supervisord.conf
