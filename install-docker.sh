#!/usr/bin/env bash
set -Eeuo pipefail
VERSION='2026.07.24.1'
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$ROOT"
echo "取件助手 Docker 一键部署 v${VERSION}"
command -v docker >/dev/null 2>&1 || { echo '未安装 Docker，请先安装 Docker Engine。' >&2; exit 1; }
docker compose version >/dev/null 2>&1 || { echo '缺少 docker compose 插件。' >&2; exit 1; }
[[ -f .env ]] || { cp .env.example .env; echo '已生成 .env，可按需修改域名或外部数据库。'; }
docker compose up -d --build
for _ in $(seq 1 90); do
  status="$(docker inspect --format '{{if .State.Health}}{{.State.Health.Status}}{{else}}starting{{end}}' qujianma 2>/dev/null || true)"
  [[ "$status" == healthy ]] && break
  [[ "$status" == unhealthy ]] && { docker compose logs --tail=100; exit 1; }
  sleep 2
done
[[ "$(docker inspect --format '{{.State.Health.Status}}' qujianma 2>/dev/null || true)" == healthy ]] || { docker compose logs --tail=100; echo '等待健康检查超时' >&2; exit 1; }
echo
echo '部署成功：http://服务器IP:8077'
echo '首次管理员凭据：docker exec qujianma cat /var/lib/qujianma/initial_credentials'
echo '修改域名或数据库：编辑 .env 后重新执行本脚本'
