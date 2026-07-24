# 取件助手：宝塔部署说明

适用：宝塔面板 + Nginx + PHP 8.3 + MySQL 8.0。

## 一、宝塔准备

1. 在宝塔新建网站，选择 PHP 8.3。
2. 新建一个 MySQL 8.0 数据库，记住数据库名、用户名和密码。
3. 配置域名与 HTTPS；本站的 Cookie、PWA 和 Web Push 都需要 HTTPS。
4. 网站目录里如果有宝塔默认 `index.html`，先删除。
5. 上传 `express-pickup-baota-*.tar.gz` 到网站根目录并解压，确保 `index.php` 就在网站根目录，不要多套一层目录。

需要的 PHP 扩展：`pdo_mysql`、`mbstring`、`curl`、`openssl`、`json`、`fileinfo`；建议额外安装 `gmp` 提升 Web Push 性能。

## 二、填写配置

```bash
cd /www/wwwroot/你的站点目录
cp config.example.php includes/config.php
```

在宝塔文件管理器编辑 `includes/config.php`，只需要先填写：

```php
const DB_HOST = '127.0.0.1';
const DB_NAME = '宝塔数据库名';
const DB_USER = '宝塔数据库用户';
const DB_PASS = '宝塔数据库密码';
const APP_BASE_URL = 'https://你的域名';
```

以下三项可以保持 `AUTO_GENERATE`，部署脚本会首次生成并写回配置：

```php
APP_KEY_HEX
VAPID_PUBLIC_KEY
VAPID_PRIVATE_KEY
```

> 已上线后不要更换 `APP_KEY_HEX`，否则既有用户保存的 API Token 和 AI Key 将无法解密。

## 三、一键部署

在宝塔终端进入网站根目录：

```bash
chmod +x deploy.sh
sudo bash deploy.sh
```

脚本会自动：

- 检查 PHP 8.3、MySQL 客户端和 PHP 扩展；
- 检查项目关键文件与 Composer 依赖；
- 自动生成应用加密密钥和 Web Push VAPID 密钥；
- 连接你在宝塔创建的数据库；
- 导入 `database/install.sql` 完整结构；
- 幂等执行 `database/migrate_*.sql`，可用于重复部署和升级；
- 验证全部核心数据表；
- 空数据库创建 ID=1 的 `admin` 管理员；
- 设置 `data/`、配置文件和脚本权限；
- 安装每分钟执行的通知定时任务；
- 实际加载 PHP 和数据库，确认运行链路正常。

部署成功后，首次管理员密码保存在：

```text
.initial_credentials
```

查看后立即登录改密，并删除该文件。

只检查、不修改数据库和定时任务：

```bash
bash deploy.sh --check
```

## 四、宝塔 Nginx 安全配置

打开宝塔：网站 → 设置 → 配置文件，把 `deploy/nginx-security.conf` 中内容复制到当前站点的 `server { ... }` 内，然后保存。它会禁止公网访问数据库脚本、配置、测试、日志和部署文件。

不要让网站根目录再套一层 `express-pickup/`。访问 `/` 应由 `index.php` 处理。

## 五、定时任务

root 运行 `deploy.sh` 后会写入：

```text
/etc/cron.d/express-pickup-notifications
```

任务每分钟扫描一次：

- 用户自己设置时间的每日待取提醒；
- 每天下午 18:00 后的 24/48/72 小时逾期提醒。

日志在项目目录：

```text
data/notifications.log
```

如果宝塔环境不允许写 `/etc/cron.d`，脚本会打印一条命令。到宝塔“计划任务 → Shell 脚本 → 每分钟”添加即可。

## 六、部署后检查

```bash
bash deploy.sh --check
```

然后访问：

```text
https://你的域名/
```

- 使用 `.initial_credentials` 登录；
- 立即修改管理员密码；
- “我的 → 大模型设置”由每个用户自己配置；
- “我的 → 消息订阅”先做真实服务器推送测试；
- ID=1 自动拥有“我的 → 管理后台”。

## 七、升级

上传新部署包前先备份数据库和 `includes/config.php`。覆盖文件时保留：

```text
includes/config.php
data/
.initial_credentials（如果还没处理）
```

然后重复运行：

```bash
sudo bash deploy.sh
```

脚本不会清空用户数据，不会修改已有管理员密码；只补全数据库结构、依赖、权限和定时任务。
