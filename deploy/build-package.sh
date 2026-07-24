#!/usr/bin/env bash
set -Eeuo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
OUT_DIR="${1:-$ROOT/dist}"
VERSION="$(php -r 'require $argv[1]; echo APP_VERSION;' "$ROOT/includes/version.php")"
NAME="express-pickup-baota-${VERSION}"
STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT
mkdir -p "$STAGE/$NAME" "$OUT_DIR"

# 只复制运行和部署必需内容；明确排除生产配置、用户数据、备份、测试、旧 .bak 和凭据。
for item in admin api assets bin database deploy includes vendor android.php guide.php index.php login.php share.php service-worker.js manifest.webmanifest favicon.ico composer.json composer.lock composer.phar config.example.php deploy.sh DEPLOY-BAOTA.md; do
  [[ -e "$ROOT/$item" ]] || { echo "missing: $item" >&2; exit 1; }
  cp -a "$ROOT/$item" "$STAGE/$NAME/"
done
rm -f "$STAGE/$NAME/includes/config.php"
find "$STAGE/$NAME" -type f \( -name '*.bak*' -o -name '*.log' -o -name '*.lock' -o -name '.initial_credentials' \) -delete
mkdir -p "$STAGE/$NAME/data"
printf '%s\n' 'deny all;' > "$STAGE/$NAME/data/.htaccess"
chmod 755 "$STAGE/$NAME/deploy.sh"

tar -C "$STAGE/$NAME" -czf "$OUT_DIR/${NAME}.tar.gz" .
sha256sum "$OUT_DIR/${NAME}.tar.gz" > "$OUT_DIR/${NAME}.tar.gz.sha256"
printf '%s\n' "$OUT_DIR/${NAME}.tar.gz"
