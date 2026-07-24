# 取件助手 Docker 版（qujianma-dk）

取件助手的单容器 Docker 版本。镜像内同时运行 PHP 8.3、Nginx、定时任务和 MariaDB，默认映射宿主机端口 **8077**，无需先安装或配置数据库。

## 特点

- 一个容器直接部署完整应用
- 默认内置 MariaDB，首次启动自动初始化
- 自动生成数据库密码、应用加密密钥和 Web Push VAPID 密钥
- 自动创建数据库结构并幂等执行升级脚本
- 自动创建 ID=1 的 `admin` 管理员
- 数据库、应用密钥和首次凭据都保存在 Docker Volume
- 支持切换到外部 MySQL 8.0 / MariaDB 10.6+
- 容器健康检查同时验证 HTTP 和真实数据库连接
- 默认 `restart: unless-stopped`

## 一键部署

服务器已安装 Docker 和 Docker Compose 的情况下：

```bash
git clone https://github.com/mubaiqq/qujianma-dk.git
cd qujianma-dk
chmod +x install-docker.sh
./install-docker.sh
```

访问：

```text
http://服务器IP:8077
```

查看首次管理员账号：

```bash
docker exec qujianma cat /var/lib/qujianma/initial_credentials
```

登录后请立即修改密码。也可以不用脚本，直接运行：

```bash
cp .env.example .env
docker compose up -d --build
```

## 域名与反向代理

编辑 `.env`：

```dotenv
PORT=8077
APP_BASE_URL=https://pickup.example.com
```

然后重新执行：

```bash
./install-docker.sh
```

项目不会自动修改 Nginx、宝塔、Certbot 或 SSL。请自行把域名反向代理到：

```text
http://127.0.0.1:8077
```

Web Push、Secure Cookie 和 PWA 的完整能力需要 HTTPS。

## 默认内置数据库

默认配置无需填写数据库信息：

```dotenv
DB_MODE=embedded
```

持久化卷：

- `qujianma_data`：MariaDB 数据
- `qujianma_app`：数据库密码、APP_KEY、VAPID 密钥和初始管理员凭据

升级或重建容器不会清空数据。不要随意执行 `docker compose down -v`，`-v` 会删除持久化卷。

## 切换外部数据库

编辑 `.env`：

```dotenv
DB_MODE=external
DB_HOST=你的数据库地址
DB_PORT=3306
DB_NAME=qujianma
DB_USER=qujianma
DB_PASSWORD=数据库密码
APP_BASE_URL=https://你的域名
```

外部数据库账号需要对目标数据库拥有建表和升级权限，然后运行：

```bash
./install-docker.sh
```

当前应用的数据访问层使用 PDO MySQL，因此支持 MySQL/MariaDB。若需 PostgreSQL、SQLite 等其他数据库，需要进一步改写 SQL 方言和数据访问层，不能只改一个环境变量。

## 常用命令

```bash
# 查看状态
docker compose ps

# 查看日志
docker compose logs -f --tail=200

# 重启
docker compose restart

# 更新代码并重建
git pull
./install-docker.sh

# 停止（保留数据）
docker compose down

# 查看健康检查
docker inspect --format '{{json .State.Health}}' qujianma
```

## 数据备份

内置数据库备份：

```bash
docker exec qujianma sh -c 'mariadb-dump -u root qujianma' > qujianma-backup.sql
```

应用状态卷也应定期备份，尤其是 `/var/lib/qujianma/secrets.json`。丢失 `APP_KEY_HEX` 后，既有用户保存的 API Token 和 AI Key 将无法解密。

## 配置说明

完整示例见 [`.env.example`](.env.example)。常用变量：

| 变量 | 默认值 | 说明 |
|---|---|---|
| `PORT` | `8077` | 宿主机端口 |
| `APP_BASE_URL` | `http://localhost:8077` | 用户实际访问地址 |
| `DB_MODE` | `embedded` | `embedded` 或 `external` |
| `DB_HOST` | `127.0.0.1` | 外部数据库地址 |
| `DB_PORT` | `3306` | 数据库端口 |
| `DB_NAME` | `qujianma` | 数据库名 |
| `DB_USER` | `qujianma` | 数据库用户 |
| `DB_PASSWORD` | 自动生成 | 内置模式可留空；外部模式必填 |
| `APP_KEY_HEX` | 自动生成 | 应用 AES 密钥，生成后持久化 |
| `VAPID_PUBLIC_KEY` | 自动生成 | Web Push 公钥 |
| `VAPID_PRIVATE_KEY` | 自动生成 | Web Push 私钥 |

## 接口与开发文档

- [HTTP 接口文档](docs/API.md)
- [识别数据规范](docs/recognition-standard-v1.md)
- [项目架构](docs/ARCHITECTURE.md)

## 测试

```bash
php tests/docker_contract_test.php
php tests/parser_test.php
php tests/ai_client_test.php
```

Docker 端到端验证：

```bash
docker compose up -d --build
curl http://127.0.0.1:8077/api/version.php
docker inspect --format '{{.State.Health.Status}}' qujianma
```

## 安全说明

- `includes/config.php` 在容器启动时生成，不进入 Git。
- `.env`、生产密钥、数据库数据和初始管理员密码不进入 Git。
- 不要把 8077 直接暴露到不可信网络；推荐通过 HTTPS 反向代理访问。
- API Token、分享 Token、Cookie、短信原文和取件码不得写入公开日志。

## 开源协议

[MIT License](LICENSE)
