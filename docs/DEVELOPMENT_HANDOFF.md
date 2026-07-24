# 取件助手开发接续文档

> 本文是后续开发的第一入口。新会话或新开发者先读本文，再按需阅读 `PRODUCT_REQUIREMENTS.md`、`AI_RECOGNITION_DESIGN.md` 和代码。  
> 最后更新：2026-07-24 03:13 CST  
> 发布状态：V1 已完成线上验收，可作为当前正式发布基线。

## 1. 项目概览

- 产品：面向 iPhone 快捷指令的多用户快递取件助手。
- 线上地址：`https://pickup.mubaiyun.xyz`
- 项目目录：`/home/ubuntu/express-pickup`
- 技术栈：Nginx + PHP 8.3-FPM + MySQL 8 + Vanilla JS/CSS。
- 数据库：`express_pickup`
- 时区：PHP 与 MySQL 均使用 `Asia/Shanghai / +08:00`。
- 登录：Cookie-only，365 天滑动续期，不使用 PHP Session。
- UI：移动端优先、浅色 iOS 风格、Font Awesome、无原生 `alert/prompt/confirm`。

## 2. 当前已实现

### 用户与认证

- 登录页面支持公开注册。
- 注册事务内创建用户、独立 API Token，并自动登录。
- 多设备可同时登录；登录 Token 按设备独立。
- 修改密码会在同一事务中更新密码并删除该用户全部 `login_tokens`，所有设备退出。
- API Token 与网页登录 Token 完全分离；修改密码不会破坏快捷指令。

### 短信接收

入口：`/api/ingest.php`

支持：

- POST JSON：`txt + phone`（推荐，iPhone 当前使用方式）；
- JSON 正文字段：`txt/text/message/sms/content`；
- 发件号码字段：`phone/sender/from`；
- GET 查询参数；
- GET 请求头 `txt`；
- POST 纯文本；
- URL 参数 `k` 或 `Authorization: Bearer` 鉴权。

号码规范化：

- `86...` 手机号转为 `+86...`；
- 已有 `+86` 不重复添加；
- 106 短号和文字发送方保持原样。

接收原则：

1. API Token 唯一确定 `user_id`，请求体不能指定用户；
2. 原始短信先提交到 `incoming_messages`；
3. 使用 `user_id + request_fingerprint` 唯一索引去重；
4. iPhone 并发重复请求返回 `duplicate`，不能返回 500；
5. 保存原文后才调用 AI；AI 失败不能回滚或删除原文。

### AI 识别

- 每个用户可以添加多个 OpenAI 兼容配置；只有一个 `is_active=1`。
- 配置字段：自定义名称、Base URL、加密 Key、模型名。
- 支持 `/models` 自动获取，也支持手工填写模型名。
- iPhone Safari 必须使用显式原生 `<select id="modelSelect">` 展示模型；不要改回动态 `datalist`。
- 测试连接会真实调用模型并验证固定 JSON。
- Key 使用 AES-256-GCM 加密，页面只显示掩码。
- 自定义 Base URL 有 SSRF 防护：拒绝 localhost、私网、保留地址和重定向。

AI固定结果：

```json
{
  "is_pickup_message": true,
  "matched_station_id": null,
  "station_name": "火车站店",
  "station_address": "通达小区55号",
  "pickup_codes": ["3-4-400946"],
  "courier_name": "",
  "pickup_time": "2026-07-23 22:35:43",
  "confidence": 0.95
}
```

只有 `is_pickup_message=true` 且结果通过 PHP 校验才创建 `parcels` 并进入首页。`failed / not_pickup / no_config` 均只保留在记录页。

### 首页、记录、我的

- 首页只查询 `parcels.status='pending'`，按驿站聚合。
- 主页右上角有加号按钮，可打开“手动添加短信”弹层；用户粘贴漏收短信后调用当前模型识别，成功后直接刷新主页。
- 首页采用紧凑信息密度：顶部待取总数为小型胶囊；驿站名称下显示地址；待取件数位于标题右侧；批量取出为双勾圆形图标；单件取件为更小的可见圆形（保留 40px 点击区域）。
- 单件取件采用乐观反馈：点击后立即显示绿色勾选与确认底色，保留约 120ms 后快速滑出，总体约 260ms；网络失败时恢复或重新加载，不允许静默丢失。
- 首页与记录页每 10 秒静默差量同步；无变化不重绘，有变化仅局部增删改，取件/恢复操作会立即同步另一页面。
- 首页待取数据使用按 `user_id` 隔离的 `localStorage` 快照：启动先显示上次成功数据，再静默请求服务器；相同签名不改DOM，退出当前账号时清除其快照。
- 单件勾选为已取；驿站一键全部取出无需二次确认，但必须先呈现按钮成功态和快速退出动画。
- 底部导航为 276×66px 居中液态玻璃药丸，使用唯一共享指示器；按压/拖动放大到 116×78px 并允许略超出外层，9px 内手抖不驱动，超过阈值后跟手，松手才切页并连续缩小回弹。
- 页面顶部与状态栏使用 `#f2f5f9`；顶部右侧蓝色光晕已移除，较低位置的左侧柔和装饰光晕保留。
- 记录页以 `incoming_messages` 为事实源，因此能显示成功、失败、非取件、未配置模型和原文。
- 失败或未配置模型的记录可重新识别。
- “我的”包括：修改密码、API连接、大模型设置、我的驿站、退出。
- “我的驿站”展示名称、地址、使用次数和最后使用时间。

## 3. 核心数据流

```text
iPhone 快捷指令
  -> /api/ingest.php
  -> api_auth.php 校验 Token/用户
  -> 保存 incoming_messages（先提交）
  -> ai_recognition.php 读取当前模型和最近驿站
  -> ai_client.php 请求 /chat/completions
  -> PHP 验证 AI JSON、取件码和驿站证据
  -> 成功：stations + parcels + incoming_messages.ai_status=success
  -> 非取件：ai_status=not_pickup
  -> 无配置：ai_status=no_config
  -> 异常：ai_status=failed
  -> 首页只显示成功生成的 pending parcel
  -> 记录页始终可查看原始短信
```

## 4. 数据表

正式表：

- `users`：用户和密码哈希。
- `login_tokens`：网页登录令牌哈希，多设备并存。
- `api_tokens`：快捷指令 Token；哈希用于认证，密文用于所属用户查看。
- `ai_providers`：用户自己的多个 OpenAI 兼容配置。
- `incoming_messages`：原始短信事实源、AI状态、AI结果和错误。
- `stations`：用户驿站、地址、使用次数、最后使用时间。
- `parcels`：识别成功的取件码和待取/已取状态。

全新安装：

```bash
sudo mysql < /home/ubuntu/express-pickup/database/install.sql
```

`install.sql` 已包含基础表与完整 AI 结构，新服务器不再需要额外执行迁移。已有旧版本升级时才执行：

```bash
sudo mysql express_pickup < /home/ubuntu/express-pickup/database/migrate_ai.sql
```

`migrate_ai.sql`必须保持幂等，可重复执行。

当前线上数据基线（2026-07-23 22:46）：

```text
users=1
incoming_messages=3
parcels=3
stations=3
ai_providers=2
```

当前三个驿站：

```text
妈妈驿站 / 火车站楼梯口下面客车进站口对面 / B-10-6377
欢猫驿站 / 通达小区63号韵达超市 / 8-3-376
兔喜生活 / 通达小区55号 / 3-4-400946
```

## 5. 文件职责

### 页面与前端

- `index.php`：三 Tab App Shell、Sheet/Modal 容器、资源版本号。
- `login.php`：登录/注册页。
- `assets/js/app.js`：主页、记录、设置、AI模型列表、驿站和操作反馈。
- `assets/js/login.js`：登录/注册切换及提交。
- `assets/css/app.css`：iOS风格、底部液态玻璃Tab、Sheet、表单和模型选择器。
- `favicon.ico`：浏览器标签页多尺寸图标，包含 16/24/32/48/64/128/256px。
- `assets/icons/favicon-512.png`：512×512 高清图标源。
- `assets/icons/apple-touch-icon-v2.png`：180×180、全不透明、边到边的 iOS 主屏幕图标；不得重新使用带透明圆角的旧文件，否则可能出现黑边。
- `manifest.webmanifest`：主屏幕Web App身份、独立显示模式、主题色与安装图标；Nginx必须以 `application/manifest+json` 公开返回。
- 正式消息订阅使用标准Web Push：`api/notifications.php`保存用户偏好和设备订阅，`includes/push.php`发送新待取/定时通知，`service-worker.js`处理后台 `push`；系统通过APNs投递，不依赖网页进程常驻。
- 每日定时提醒由 `/etc/cron.d/express-pickup-notifications` 每分钟调用 `bin/send_daily_notifications.php`；锁文件必须使用项目所属用户可写的 `/home/ubuntu/express-pickup/data/express-pickup-daily-push.lock`，不得使用可能被其他用户创建的 `/tmp/express-pickup-daily-push.lock`。待取为0不发送，同一用户同一天最多一次。纯前端计时器在iOS后台会被冻结，不得用来替代服务器定时任务。
- “测试并允许通知”必须按顺序完成：请求系统权限 → 创建Push订阅 → 保存到 `push_subscriptions` → 调用服务器 `test_push` → 只有服务器返回 `sent>0` 才显示成功。禁止用本地 `registration.showNotification()` 冒充后台Push成功。
- 2026-07-24定时提醒未送达根因：旧锁文件由 `www-data` 创建，Cron后来以 `ubuntu` 运行后持续 `flock: Permission denied`；同时旧测试按钮存在重复处理器，只显示本地通知而未可靠登记服务器订阅。已改为项目锁路径、唯一处理器和真实服务器测试。
- 下一阶段版本更新、记录双时间、加号三入口、照片识别及分享卡片设计见 `docs/NEXT_FEATURES_DESIGN.md`。

### 通用后端

- `includes/config.php`：数据库、应用Key和Cookie配置；敏感文件，不得输出内容。
- `includes/db.php`：PDO单例和时区。
- `includes/app.php`：JSON响应、CSRF、HTML转义、AES-GCM加解密。
- `includes/auth.php`：Cookie-only登录。
- `includes/api_auth.php`：快捷指令Token鉴权。
- `includes/sms_parser.php`：旧规则解析及号码规范化；AI主流程仍复用号码规范化。
- `includes/ai_client.php`：OpenAI请求、SSRF限制、提示词、JSON和证据校验。
- `includes/ai_recognition.php`：选择模型、读取近期驿站、落库状态和包裹。

### API

- `api/account.php`：注册、登录、退出、修改密码。
- `api/ingest.php`：多格式短信接收、先存原文、去重、触发AI。
- `api/parcels.php`：首页/记录列表、单件取出、恢复。
- `api/stations.php`：驿站全部取出。
- `api/tokens.php`：查看和轮换快捷指令Token。
- `api/ai_settings.php`：模型配置CRUD、获取模型、测试、选择启用。
- `api/ai_status.php`：首页AI状态行。
- `api/my_stations.php`：我的驿站。
- `api/retry_ai.php`：失败或无配置短信重试。
- `api/manual_ingest.php`：网页登录用户手动粘贴短信，校验登录和CSRF，保存原文后调用AI识别。

### 数据库、文档、测试

- `database/install.sql`：基础表。
- `database/migrate_ai.sql`：AI、地址、统计等增量结构。
- `docs/PRODUCT_REQUIREMENTS.md`：产品需求。
- `docs/AI_RECOGNITION_DESIGN.md`：AI设计。
- `docs/DEVELOPMENT_HANDOFF.md`：本文。
- `tests/ai_client_test.php`：AI客户端和防编造。
- `tests/station_match_test.php`：驿站历史匹配防误合并。
- `tests/model_selector_test.py`：iOS模型下拉结构。
- `tests/parser_test.php`：号码和规则解析。
- `tests/registration_test.php`：注册及Token。
- `tests/password_logout_test.php`：修改密码全设备退出。
- `tests/database_test.php`：数据库基础检查。
- `tests/mock_openai.py`：OpenAI兼容Mock。

- `tests/fresh_install_schema_test.php`：保证完整安装 SQL 包含 AI、驿站地址和取件时间结构。
- `tests/manual_add_contract_test.php`：手动添加页面、API、安全和成功按钮状态契约。
- `tests/manual_add_integration_test.php`：临时用户通过真实HTTPS粘贴短信，验证AI识别、落库、去重和清理。
- `tests/compact_home_ui_test.php`：锁定首页地址、件数位置、图标按钮和紧凑尺寸。
- `tests/ios_tab_bar_test.php`：锁定底部药丸尺寸、116×78px放大、9px防抖、拖动/松手切页、无重影和连续回弹。
- `tests/live_incremental_sync_test.php`：锁定10秒静默差量同步及跨页立即一致。
- `tests/fast_pickup_motion_test.php`：锁定单件先显示120ms勾选反馈、再快速退出。
- `tests/statusbar_larger_tab_test.php`：锁定状态栏色、顶部右侧无蓝色光晕及药丸越界放大。
- `tests/favicon_test.php`：校验多尺寸ICO、高清PNG和页面引用。
- `tests/apple_touch_icon_test.php`：校验iOS图标为180×180全不透明新文件，避免主屏幕黑边。
- `tests/cache_subscription_test.php`：锁定Service Worker、清理缓存和订阅预览行为。

`scripts/maintenance/reprobe_message.php`、`fix_message4.php`、`fix_message4_final.php` 是 2026-07-23 线上纠错的历史一次性脚本，权限为 `600`，仅供审计；它们硬编码了当时的用户和消息 ID，不得作为常规入口直接运行。

## 6. 最重要的业务不变量

1. **原文优先**：任何AI调用前，原始短信必须已提交到数据库。
2. **用户隔离**：任何查询/更新都必须带 `user_id`；AI返回的ID也必须验证归属。
3. **首页纯净**：只有AI成功、取件码有效的记录进入首页。
4. **记录完整**：失败、非取件、未配置和成功记录都保留原文。
5. **取件码不允许编造**：每个AI取件码必须实际出现在原文。
6. **短信开头名称优先**：开头 `【兔喜生活】`、`【欢猫驿站】`默认直接作为驿站名；只有明确的快递公司名（如`【申通快递】`、`【中国邮政】`）才作为快递公司而非驿站。
7. **无开头驿站才回退匹配**：仅当短信开头没有驿站名时，才允许按“地址完全相同 + 快递公司相同”匹配已有驿站；缺少任一条件都不自动合并。
8. **不同门牌不合并**：门牌号不同不得按“附近”或历史频率合并。
9. **密钥不出浏览器**：模型列表接口不得返回完整Key。
10. **登录与API凭证分离**：修改密码撤销全部网页登录，但不撤销快捷指令Token。
11. **操作成功要可见**：按钮先显示绿色成功状态，再延迟跳转或关闭；不要在`finally`覆盖成功态。
12. **iOS输入16px**：所有 input/select 至少16px，避免Safari自动缩放。
13. **不使用原生弹窗**：统一自定义Sheet、Modal、Toast。
14. **静态资源必须版本化**：Nginx 对静态资源使用一年 `immutable`；修改 CSS/JS/图标时必须同时更新URL版本与 `service-worker.js` 的 `CACHE` 键。
15. **iOS主屏幕图标必须全不透明**：Apple Touch Icon 使用未预裁圆角的180×180方形源，由iOS裁切；替换时使用新文件名，旧主屏幕图标需删除后重新添加。
16. **实时列表不做无效重绘**：每10秒静默检查；无变化不动DOM，有变化只局部更新，避免闪烁和滚动跳动。

## 7. AI驿站匹配规则与已知坑

### 历史问题与当前规则

兔喜短信：

```text
【兔喜生活】您有包裹已到达火车站店，取件码为3-4-400946，地址:通达小区55号（原火车站菜鸟驿站）
```

模型受历史驿站影响，错误返回：

```text
matched_station_id=欢猫驿站
address=通达小区63号韵达超市
```

根因是“最近驿站”提示过强，而服务端只验证ID归属，没有验证当前短信中的地点证据。

2026-07-23 23:03 根据实际业务规则调整为：

- `【兔喜生活】`直接作为驿站名称，因此原“火车站店”已改为“兔喜生活”；
- `【欢猫驿站】`直接作为驿站名称；
- `【申通快递】`等明确快递公司标签不作为驿站名；
- 没有开头驿站名时，只有地址完全相同且快递公司相同才复用已有驿站；
- 快递公司优先从“京东快递包裹”等包裹描述中提取，避免把地址里的“圆通速递妈妈驿站”误当本件快递公司；
- 服务端强制执行这些规则，不只依赖模型提示词；
- 相关回归测试在 `tests/station_match_test.php`。

后续修改提示词或验证逻辑时必须先跑这个测试，不能仅靠模型“应该会理解”。

### 设计边界

当前验证是故意偏严格的。如果模型对原文进行较大改写，例如原文“圆通速递妈妈驿站”只返回“妈妈驿站”，子串证据通常能通过；但完全改名会被拒绝。若以后需要别名，应增加显式 `station_aliases` 表或人工确认流程，不要放宽到纯语义猜测。

## 8. 开发工作流

### 修改前备份

用户要求线上修改前必须建立时间戳备份：

```bash
TS=$(date +%Y%m%d_%H%M%S)
sudo tar -czf "/home/ubuntu/backups/express-pickup-before-change-${TS}.tar.gz" \
  -C /home/ubuntu express-pickup
sudo mysqldump --single-transaction express_pickup | gzip \
  > "/home/ubuntu/backups/express-pickup-db-before-change-${TS}.sql.gz"
sudo chmod 600 /home/ubuntu/backups/express-pickup-*-${TS}*
```

涉及整页主观改版时，先给预览并获得认可后再上线；指定范围修改不得顺手改其他业务。

### TDD流程

1. 使用真实失败短信或请求写最小回归测试；
2. 运行并确认因目标问题失败；
3. 最小实现；
4. 跑专项测试；
5. 跑全量回归；
6. 验证真实HTTP/数据库结果；
7. 若涉及静态资源，同时更新 `index.php` 的版本化URL与 `service-worker.js` 的缓存键；图标应使用新文件名规避 iOS/immutable 缓存。

### 全量检查

```bash
cd /home/ubuntu/express-pickup

for f in $(python3 - <<'PY'
from pathlib import Path
for p in Path('.').rglob('*.php'):
    if '.bak.' not in p.name:
        print(p)
PY
); do php -l "$f" || exit 1; done

node --check assets/js/app.js
node --check assets/js/login.js
php tests/ai_client_test.php
php tests/station_match_test.php
php tests/parser_test.php
php tests/database_test.php
php tests/fresh_install_schema_test.php
php tests/manual_add_contract_test.php
php tests/compact_home_ui_test.php
php tests/ios_tab_bar_test.php
php tests/live_incremental_sync_test.php
php tests/loading_smoothness_test.php
php tests/fast_pickup_motion_test.php
php tests/statusbar_larger_tab_test.php
php tests/favicon_test.php
php tests/apple_touch_icon_test.php
php tests/cache_subscription_test.php
python3 tests/model_selector_test.py
sudo nginx -t
```

注册和修改密码测试会创建临时用户并操作登录Token，运行前先阅读测试文件，运行后确认临时用户已清理：

```bash
php tests/registration_test.php
php tests/password_logout_test.php
```

### 权限坑

`write_file`新建文件可能是`600`，PHP-FPM用户`www-data`无法读取。新增Web PHP文件后检查：

```bash
stat -c '%a %U:%G %n' path/to/file.php
chmod 644 path/to/file.php
```

不要把`includes/config.php`改成公开可读路径，也不要输出其内容。

## 9. 线上排查手册

### “快捷指令发送了但首页没有”

按顺序查：

```bash
sudo tail -n 80 /var/log/nginx/pickup_access.log
sudo journalctl -u php8.3-fpm --since '30 minutes ago' --no-pager
sudo mysql -e "USE express_pickup;
SELECT id,user_id,received_at,ai_status,ai_error,raw_message
FROM incoming_messages ORDER BY id DESC LIMIT 10;"
```

判断：

- Nginx无请求：快捷指令或网络问题；
- HTTP 401：Token错误/失效；
- 有 `incoming_messages` 无 `parcels`：看 `ai_status/ai_error`；
- `no_config`：用户没有启用模型；
- `failed`：模型连接、JSON或证据校验失败；
- `not_pickup`：模型认为非取件短信；
- `success`但首页无：检查 `parcels.status`、用户归属和前端请求。

注意：日志输出时必须隐藏URL中的`k`和短信内容，禁止把Token或Key粘贴到总结。

### 驿站合并错误

```sql
SELECT m.id,m.raw_message,m.ai_result_json,p.pickup_code,
       s.id station_id,s.name,s.address
FROM incoming_messages m
LEFT JOIN parcels p ON p.message_id=m.id
LEFT JOIN stations s ON s.id=p.station_id
ORDER BY m.id DESC;
```

确认模型返回的`matched_station_id`是否有当前短信证据。修复现有数据前必须先做数据库备份，并优先写可审计的一次性修复脚本。

### 模型列表已返回但手机无法选择

- 后端`/models`可能正常；检查前端是否使用原生`select#modelSelect`；
- 不要依赖动态`datalist`；
- 检查 `index.php` 的JS缓存版本；
- 运行 `python3 tests/model_selector_test.py`。

## 10. 安全与隐私

- 所有密码、API Token、模型Key、数据库凭据、Cookie都按 `[REDACTED]` 处理。
- 不在日志、文档、聊天总结中写真实Token或Key。
- `includes/config.php`、`.initial_credentials`不得通过Web访问。
- Nginx必须禁止`includes/`、`database/`、`tests/`、`docs/`、`data/`、隐藏文件和备份。
- 用户模型Key只加密存储和服务端解密；列表仅返回`api_key_hint`。
- 自定义AI URL继续保持SSRF防护；测试环境私网开关只能用于本地测试，不能在PHP-FPM生产环境开启。
- 原始短信包含个人信息，查询、详情和重试必须校验`user_id`。

## 11. 当前待改进事项

这些不是当前阻塞项。下一阶段四项具体设计、技术取舍和验收要点见 `NEXT_FEATURES_DESIGN.md`，推荐先做记录双时间和统一版本更新机制，再做加号扩展。其他后续开发优先考虑：

1. 为AI识别增加真正的后台队列/重试任务；当前请求内同步调用，快捷指令会等待模型。
2. 增加管理员可控的宽松限流，防止开放注册后滥用模型接口，但不得误拦正常快捷指令。
3. 增加驿站别名/人工合并机制；不要靠放宽AI证据校验来合并。
4. 增加单条短信“重新识别并修正已有包裹”的正式管理接口，替代一次性脚本。
5. 对`ai_status=pending`的异常中断记录增加恢复扫描。
6. 为所有API补充统一集成测试和响应Schema。
7. 审核并安全删除或轮换历史 `.initial_credentials`。

## 12. 当前发布基线与最近备份

### V1 正式基线（2026-07-24）

- 线上地址：`https://pickup.mubaiyun.xyz`
- 页面资源：`app.css/app.js?v=20260724-tab-16`
- Service Worker缓存：`pickup-static-20260724-tab-16`
- 浏览器图标：`/favicon.ico?v=20260724-icon-1`
- iOS主屏幕图标：`/assets/icons/apple-touch-icon-v2.png?v=20260724-icon-2`
- 发布验收：底部液态玻璃导航、状态栏衔接、单件勾选反馈、10秒差量同步、缓存清理、高清ICO及iOS无黑边图标均已通过自动测试和线上实测。
- 注意：已添加到iOS主屏幕的旧图标不会自动更新，必须删除旧快捷方式并重新“添加到主屏幕”。

### 最近备份

```text
/home/ubuntu/backups/express-pickup-before-docs-release-20260724_031313.tar.gz
/home/ubuntu/backups/express-pickup-before-check-feedback-favicon-20260724_030131.tar.gz
/home/ubuntu/backups/express-pickup-before-visible-oversize-white-bg-20260724_024811.tar.gz
/home/ubuntu/backups/express-pickup-before-ai-recognition-20260723_220417.tar.gz
/home/ubuntu/backups/express-pickup-db-before-data-clear-20260723_222851.sql.gz
/home/ubuntu/backups/express-pickup-before-station-match-fix-20260723_223802.tar.gz
/home/ubuntu/backups/express-pickup-db-before-station-match-fix-20260723_223802.sql.gz
```

恢复数据库前先停止写入并另做当前备份，不要直接覆盖。

## 13. 新会话接手清单

1. 阅读本文与 `AI_RECOGNITION_DESIGN.md`。
2. 检查当前线上数据库状态和最新三条短信，不假设文档计数仍然最新。
3. 检查Nginx、PHP-FPM、MySQL状态。
4. 修改前创建源码和数据库双备份。
5. 对目标问题写失败测试。
6. 修改最小范围。
7. 跑专项与全量回归。
8. 通过真实HTTP、数据库和手机关键流程验证。
9. 更新本文的“当前待改进事项”和关键不变量（仅当架构真正变化）。
