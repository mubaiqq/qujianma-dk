# 取件助手 HTTP 接口文档

> 面向 Android、iOS、桌面端及其他第三方客户端开发者。本文档按当前 `main` 分支源码整理；服务端时区为 `Asia/Shanghai`。

## 1. 基础约定

### 1.1 Base URL

自行部署后，将下方地址替换为你的站点：

```text
https://your-domain.com
```

除图片上传接口外，请求体默认使用：

```http
Content-Type: application/json
Accept: application/json
```

所有 JSON 响应均为 UTF-8，接口会返回 `Cache-Control: no-store`。客户端必须同时检查 **HTTP 状态码**和 JSON 中的 `code`。

### 1.2 通用响应

成功响应通常为：

```json
{
  "code": 0,
  "message": "操作成功",
  "data": {}
}
```

失败响应通常为：

```json
{
  "code": 1,
  "message": "参数错误"
}
```

短信接收接口还会提供机器可读的 `status`：

```json
{
  "code": 1,
  "status": "unauthorized",
  "message": "API Token缺失"
}
```

### 1.3 常见 HTTP 状态码

| 状态码 | 含义 |
|---:|---|
| 200 | 请求完成；业务结果继续看 `code` / `status` |
| 400 | JSON 格式错误、未知操作 |
| 401 | 未登录，或 API Token 缺失/失效 |
| 403 | CSRF 校验失败或无管理员权限 |
| 404 | 当前用户下的资源不存在，或状态已经变化 |
| 405 | HTTP 方法不支持 |
| 409 | 数据冲突，例如用户名/驿站重名、资源不能删除 |
| 413 | 短信或图片超过大小限制 |
| 422 | 参数或业务校验失败 |
| 500 | 服务端存储或内部错误 |
| 503 | Web Push 服务端发送失败 |

### 1.4 字段与时间

- MySQL 时间通常为 `YYYY-MM-DD HH:mm:ss`，时区 `Asia/Shanghai`。
- `server_received_at` 在短信接收响应中为 ISO 8601，例如 `2026-07-24T21:30:00+08:00`。
- PHP PDO 取出的数值字段可能以 JSON 字符串返回。Android 客户端建议对 ID、计数、`age_hours` 等字段做兼容解析，不要只接受 JSON number。
- 响应可能在后续版本新增字段；客户端反序列化时应忽略未知字段。

---

## 2. 认证设计

当前系统有两套认证，作用不同。

### 2.1 Cookie 登录认证

用于包裹、驿站、AI 配置、通知、分享等用户接口。

登录或注册成功后，服务端通过 `Set-Cookie` 下发登录 Cookie：

- Cookie 名：由服务端 `COOKIE_NAME` 配置决定，默认示例为 `pickup_login`
- 有效期：365 天；每次有效访问会顺延
- 属性：`Secure; HttpOnly; SameSite=Lax; Path=/`
- 支持多设备同时登录

Android 推荐使用 OkHttp `CookieJar` 持久化 Cookie。由于 Cookie 是 `Secure`，生产站点必须使用 HTTPS。

### 2.2 CSRF

所有使用 Cookie 认证的写接口，除登录和注册外，都要求请求头：

```http
X-CSRF-Token: <csrf>
```

当前服务端没有独立的“获取当前用户/CSRF”JSON 接口。登录后可请求主页 `/`，从 HTML 中解析：

```html
window.PICKUP={csrf:"...",username:"...",userId:1,...}
```

> **原生 App 注意：** 这是当前 Web 端协议的兼容方式，不是理想的原生 App API。若要长期维护 Android/iOS 客户端，建议后续新增 `/api/session.php`，以 JSON 返回当前用户和 CSRF；在该接口落地前，不要自行计算 CSRF。

Cookie + CSRF 示例：

```bash
curl -c cookies.txt \
  -H 'Content-Type: application/json' \
  -d '{"action":"login","username":"demo","password":"password123"}' \
  https://your-domain.com/api/account.php

curl -b cookies.txt https://your-domain.com/ > home.html
# 从 window.PICKUP.csrf 取得 csrf 后：
curl -b cookies.txt \
  -H 'Content-Type: application/json' \
  -H 'X-CSRF-Token: <csrf>' \
  -d '{"action":"mark_picked","id":123}' \
  https://your-domain.com/api/parcels.php
```

### 2.3 API Token 认证

目前 API Token **只用于短信接收接口** `GET/POST /api/ingest.php`，不能替代 Cookie 调用包裹列表等其他接口。

推荐请求头：

```http
Authorization: Bearer <api-token>
```

兼容查询参数：

```text
/api/ingest.php?k=<api-token>
```

Token 原文只应保存在安全存储中。Android 推荐使用 Keystore/EncryptedSharedPreferences，不要写入普通日志或崩溃报告。

---

## 3. 接口总览

| 模块 | 方法 | 路径 | 认证 | CSRF |
|---|---|---|---|---|
| 版本 | GET | `/api/version.php` | 无 | 否 |
| 账号 | POST | `/api/account.php` | 视 action 而定 | 改密/退出需要 |
| API Token | GET/POST | `/api/tokens.php` | Cookie | POST 需要 |
| 短信接收 | GET/POST | `/api/ingest.php` | API Token | 否 |
| 手动短信 | POST | `/api/manual_ingest.php` | Cookie | 是 |
| 图片识别 | POST | `/api/image_recognize.php` | Cookie | 是 |
| 包裹 | GET/POST | `/api/parcels.php` | Cookie | POST 需要 |
| 驿站批量取件 | POST | `/api/stations.php` | Cookie | 是 |
| 我的驿站 | GET/POST | `/api/my_stations.php` | Cookie | POST 需要 |
| AI 配置 | GET/POST | `/api/ai_settings.php` | Cookie | POST 需要 |
| AI 状态 | GET | `/api/ai_status.php` | Cookie | 否 |
| 重试识别 | POST | `/api/retry_ai.php` | Cookie | 是 |
| 通知 | GET/POST | `/api/notifications.php` | Cookie | POST 需要 |
| 分享链接 | POST | `/api/share_links.php` | Cookie | 是 |
| 分享取件 | POST | `/share.php?t=...` | 分享 Token | 否 |

---

## 4. 公开接口

### 4.1 获取版本

```http
GET /api/version.php
```

无需登录。

响应：

```json
{
  "code": 0,
  "version": "2026.07.24.18",
  "asset_version": "20260724-admin-dashboard-1"
}
```

`version` 用于 App 提示后端版本变化；`asset_version` 主要用于 Web 静态资源缓存。

---

## 5. 账号与会话

所有账号操作共用：

```http
POST /api/account.php
Content-Type: application/json
```

### 5.1 注册

无需登录；如果当前已有登录 Cookie，会返回 409。

```json
{
  "action": "register",
  "username": "demo_user",
  "password": "password123",
  "confirm_password": "password123"
}
```

规则：

- 用户名 3～30 个字符
- 仅中文、字母、数字、下划线、短横线
- 密码 8～72 字节

成功时服务端同时创建登录 Cookie 和一条 API Token：

```json
{"code":0,"message":"注册成功"}
```

### 5.2 登录

```json
{
  "action": "login",
  "username": "demo_user",
  "password": "password123"
}
```

成功：

```json
{"code":0,"message":"登录成功"}
```

### 5.3 修改密码

需要 Cookie + CSRF。

```json
{
  "action": "change_password",
  "old_password": "password123",
  "new_password": "new-password-123",
  "confirm_password": "new-password-123"
}
```

成功后删除该用户所有登录 Token，因此所有设备都会退出：

```json
{
  "code": 0,
  "message": "密码修改成功，所有设备已退出登录",
  "data": {"logged_out": true}
}
```

### 5.4 退出当前设备

需要 Cookie + CSRF。

```json
{"action":"logout"}
```

只删除当前 Cookie 对应的登录 Token。

---

## 6. API Token 管理

### 6.1 获取当前 Token

```http
GET /api/tokens.php
Cookie: ...
```

响应：

```json
{
  "code": 0,
  "data": {
    "id": 1,
    "name": "我的 iPhone",
    "token_prefix": "0123abcd",
    "last_used_at": null,
    "created_at": "2026-07-24 20:00:00",
    "url": "https://your-domain.com/api/ingest.php?k=<token>",
    "token": "<完整 token>"
  }
}
```

尚无 Token 时 `data` 为 `null`。

> 此接口会返回完整 Token，客户端不得记录响应正文。

### 6.2 重新生成 Token

需要 Cookie + CSRF。旧 Token 会立即失效。

```http
POST /api/tokens.php
```

```json
{"action":"regenerate"}
```

响应：

```json
{
  "code": 0,
  "message": "API连接已重新生成",
  "data": {
    "url": "https://your-domain.com/api/ingest.php?k=<new-token>",
    "token": "<new-token>"
  }
}
```

---

## 7. 短信接收与识别

### 7.1 接收短信（推荐原生 App 使用）

```http
POST /api/ingest.php
Authorization: Bearer <api-token>
Content-Type: application/json
```

请求：

```json
{
  "message": "【兔喜】您的中通快递已到春晖路驿站，取件码 3-2-801",
  "sender": "+86100123",
  "received_at": "2026-07-24T20:15:00+08:00"
}
```

字段：

| 字段 | 必填 | 说明 |
|---|---|---|
| `message` | 是 | 短信正文，最多 4000 字；也兼容 `text`、`txt`、`sms`、`content` |
| `sender` | 否 | 发送方；也兼容 `from`、`phone` |
| `received_at` | 否 | 可由 `DateTimeImmutable` 解析的时间；也兼容 `date`。无效或缺省时使用服务器时间 |

请求正文总大小不能超过 16 KiB。

成功识别：

```json
{
  "code": 0,
  "status": "created",
  "message": "AI识别并添加成功",
  "data": {
    "message_id": 101,
    "sender": "+86100123",
    "codes": ["3-2-801"],
    "ai_status": "created",
    "server_received_at": "2026-07-24T20:15:01+08:00"
  }
}
```

可能的成功业务状态：

| `status` | 含义 |
|---|---|
| `created` | 已生成一个或多个取件码；来源可能是 AI，也可能是本地规则降级 |
| `duplicate` | 同一用户下相同发送方、正文和接收时间指纹已存在 |
| `not_pickup` | 原文已保存，但判定不是取件短信 |
| `failed` | 原文已保存，AI和本地规则均未成功生成取件码 |
| `no_config` | 原文已保存；未配置 AI，且本地规则未识别成功 |

注意：这些业务状态通常仍返回 HTTP 200 且 `code=0`，不能只根据 `code` 判断是否新增了包裹。

重复响应示例：

```json
{
  "code": 0,
  "status": "duplicate",
  "message": "该短信已接收过",
  "data": {"message_id":101,"ai_status":"success"}
}
```

兼容形式：

- `GET /api/ingest.php?k=<token>&txt=<短信>&sender=<发送方>`
- GET 时也兼容请求头 `txt: <短信>`
- POST 表单
- POST 纯文本正文
- JSON 即使未附 `Content-Type`，只要正文以 `{` 或 `[` 开头也会尝试解析

### 7.2 手动提交短信

```http
POST /api/manual_ingest.php
```

需要 Cookie + CSRF。

```json
{"message":"您的包裹已到测试驿站，请凭 A1-100 取件"}
```

成功：

```json
{
  "code": 0,
  "status": "created",
  "message": "添加成功",
  "data": {"message_id":102,"codes":["A1-100"]}
}
```

此接口在识别失败、无 AI 配置且本地规则未命中、或不是取件短信时，会以 HTTP 422、`code=1` 返回，但短信原文仍已保存。

### 7.3 图片识别

```http
POST /api/image_recognize.php
Content-Type: multipart/form-data
Cookie: ...
X-CSRF-Token: ...
```

表单字段：

| 字段 | 类型 | 说明 |
|---|---|---|
| `image` | File | 必填；JPG、PNG、WebP、HEIC/HEIF；最大 6 MiB |

每次请求上传一张图。一张图可识别多个包裹，客户端若选择多图，应逐张调用。

成功：

```json
{
  "code": 0,
  "status": "created",
  "message": "图片识别添加成功",
  "data": {
    "message_ids": [103,104],
    "codes": ["A-101","B-202"],
    "created_codes": ["A-101","B-202"],
    "item_count": 2,
    "duplicate_count": 0
  }
}
```

全部重复时：

```json
{
  "code": 0,
  "status": "duplicate",
  "message": "这张图片里的取件码已经识别添加过",
  "data": {
    "message_ids": [103],
    "codes": [],
    "created_codes": [],
    "item_count": 1,
    "duplicate_count": 1
  }
}
```

失败响应可能带诊断信息和已保存的失败记录 ID：

```json
{
  "code": 1,
  "message": "图片识别失败：模型没有返回可核验的图片文字",
  "data": {
    "details": {"stage":"image_recognition","mime":"image/jpeg"},
    "message_id": 105
  }
}
```

### 7.4 重试失败的 AI 识别

```http
POST /api/retry_ai.php
```

需要 Cookie + CSRF。只允许重试当前用户 `ai_status` 为 `failed` 或 `no_config` 的消息。

```json
{"message_id":105}
```

成功响应中的 `data` 为识别结果，可能包含：

```json
{
  "status": "created",
  "codes": ["A-101"],
  "station_id": 12,
  "recognition_source": "ai"
}
```

`recognition_source` 可能为 `ai`、`local` 或 `none`。

---

## 8. 包裹接口

### 8.1 首页待取列表

```http
GET /api/parcels.php?view=home
```

需要 Cookie。接口固定返回待取件，`status` 查询参数在 `view=home` 下当前不会改变过滤条件。

```json
{
  "code": 0,
  "data": {
    "items": [
      {
        "id": "123",
        "pickup_code": "3-2-801",
        "courier_name": "中通快递",
        "status": "pending",
        "needs_review": "0",
        "received_at": "2026-07-24 20:15:00",
        "age_hours": "2",
        "picked_up_at": null,
        "station_id": "12",
        "station_name": "兔喜生活",
        "station_address": "春晖路 100 号",
        "message_id": "101",
        "sender": "+86100123",
        "raw_message": "短信原文",
        "server_received_at": "2026-07-24 20:15:01",
        "ai_status": "success",
        "ai_error": "",
        "ai_model": "model-name"
      }
    ],
    "unparsed_count": 0
  }
}
```

建议 Android 每 10 秒静默刷新：以 `id` 为主键比较，有变化时局部增删改；无变化不要重建列表。

### 8.2 识别记录

```http
GET /api/parcels.php?view=records&period=this_month&status=all
```

参数：

- `period`: `today`、`yesterday`、`this_month`、`last_month`、`all`；非法值回退 `this_month`
- `status`: `pending`、`picked_up`、`all`

响应：

```json
{
  "code": 0,
  "data": {
    "items": [],
    "count": 0,
    "period": "this_month",
    "unparsed_count": 0
  }
}
```

没有生成包裹的短信仍会出现在记录中，此时典型字段为：

```json
{
  "id": "0",
  "pickup_code": "",
  "courier_name": "",
  "status": "source_only",
  "message_id": "105",
  "ai_status": "failed",
  "ai_error": "错误原因"
}
```

### 8.3 标记已取

```http
POST /api/parcels.php
```

需要 Cookie + CSRF。

```json
{"action":"mark_picked","id":123}
```

只允许 `pending → picked_up`。

### 8.4 恢复待取

```json
{"action":"undo_picked","id":123}
```

只允许 `picked_up → pending`。状态不匹配时返回 404：

```json
{"code":1,"message":"记录不存在或状态已变化"}
```

### 8.5 驿站全部取出

```http
POST /api/stations.php
```

需要 Cookie + CSRF。

```json
{"action":"mark_all_picked","station_id":12}
```

响应：

```json
{
  "code": 0,
  "message": "已全部取出",
  "data": {"station":"兔喜生活","count":3}
}
```

---

## 9. 我的驿站

### 9.1 列表

```http
GET /api/my_stations.php
```

响应的 `data` 直接为数组：

```json
{
  "code": 0,
  "data": [
    {
      "id": "12",
      "name": "兔喜生活",
      "address": "春晖路 100 号",
      "courier_names": "中通快递,圆通快递",
      "is_manual": "1",
      "use_count": "8",
      "last_used_at": "2026-07-24 20:15:00",
      "created_at": "2026-07-01 10:00:00",
      "parcel_count": "8",
      "pending_count": "2"
    }
  ]
}
```

### 9.2 新建或编辑

```http
POST /api/my_stations.php
```

需要 Cookie + CSRF。

```json
{
  "action": "save",
  "id": 12,
  "name": "兔喜生活",
  "address": "春晖路 100 号",
  "courier_names": "中通快递, 圆通快递"
}
```

- 新建时省略 `id` 或传 `0`
- 名称和地址必填
- `courier_names` 支持中文逗号、顿号，服务端统一保存为英文逗号分隔
- 成功响应的 `data` 是更新后的完整驿站数组

### 9.3 删除

```json
{"action":"delete","id":12}
```

若仍有待取件，返回 HTTP 409。

---

## 10. AI 配置

AI 服务需兼容 OpenAI API。每个用户的配置独立存储，API Key 加密保存；列表只返回脱敏提示。

### 10.1 配置列表

```http
GET /api/ai_settings.php
```

```json
{
  "code": 0,
  "data": [
    {
      "id": "1",
      "display_name": "我的模型",
      "base_url": "https://api.example.com/v1",
      "api_key_hint": "sk-****abcd",
      "model_name": "vision-model",
      "is_active": "1",
      "last_test_status": "success",
      "last_test_message": "连接正常",
      "last_tested_at": "2026-07-24 20:00:00",
      "created_at": "2026-07-24 19:00:00"
    }
  ]
}
```

### 10.2 获取模型列表

```http
POST /api/ai_settings.php
```

需要 Cookie + CSRF。

新配置：

```json
{
  "action":"fetch_models",
  "base_url":"https://api.example.com/v1",
  "api_key":"sk-..."
}
```

编辑已有配置且不想重新传 Key：

```json
{
  "action":"fetch_models",
  "id":1,
  "base_url":"https://api.example.com/v1",
  "api_key":""
}
```

响应：

```json
{"code":0,"message":"模型获取成功","data":{"models":["model-a","model-b"]}}
```

### 10.3 测试连接

请求字段与 `fetch_models` 相同，另可传 `model_name`：

```json
{
  "action":"test",
  "id":1,
  "base_url":"https://api.example.com/v1",
  "api_key":"",
  "model_name":"model-a"
}
```

### 10.4 保存配置

新建：

```json
{
  "action":"save",
  "display_name":"我的模型",
  "base_url":"https://api.example.com/v1",
  "api_key":"sk-...",
  "model_name":"model-a"
}
```

编辑时传 `id`；`api_key` 留空表示保留原 Key：

```json
{
  "action":"save",
  "id":1,
  "display_name":"我的模型",
  "base_url":"https://api.example.com/v1",
  "api_key":"",
  "model_name":"model-a"
}
```

首个配置会自动设为启用。

### 10.5 切换启用配置

```json
{"action":"select","id":1}
```

同一用户同一时间只有一个启用配置。

### 10.6 删除配置

```json
{"action":"delete","id":2}
```

正在使用的配置不能删除，需先切换其他配置。

### 10.7 AI 状态摘要

```http
GET /api/ai_status.php
```

统计最近 7 天：

```json
{
  "code": 0,
  "data": {
    "counts": {
      "pending_count": "0",
      "failed_count": "1",
      "no_config_count": "0"
    },
    "provider": {
      "display_name": "我的模型",
      "model_name": "model-a"
    }
  }
}
```

未启用配置时 `provider` 为 `null`。没有任何消息时，聚合计数可能为 `null`，客户端应按 0 处理。

---

## 11. Web Push 通知

该接口实现的是标准 Web Push 订阅，更适合 PWA/浏览器。原生 Android 若需要 FCM，需要另建 FCM 设备 Token 接口；不能直接把 FCM registration token 当作这里的订阅对象。

### 11.1 获取通知状态

```http
GET /api/notifications.php
```

```json
{
  "code": 0,
  "data": {
    "vapid_public_key": "<public-key>",
    "preferences": {
      "new_pending_enabled": true,
      "daily_enabled": false,
      "daily_time": "20:00",
      "timezone": "Asia/Shanghai"
    },
    "device_count": 1,
    "devices": [
      {
        "endpoint_hash": "...",
        "last_success_at": null,
        "created_at": "2026-07-24 20:00:00"
      }
    ]
  }
}
```

### 11.2 注册 Web Push 订阅

```json
{
  "action":"subscribe",
  "subscription": {
    "endpoint":"https://push-service.example/subscription/...",
    "keys": {
      "p256dh":"...",
      "auth":"..."
    }
  }
}
```

### 11.3 注销当前订阅

```json
{
  "action":"unsubscribe",
  "endpoint":"https://push-service.example/subscription/..."
}
```

### 11.4 真实服务器测试推送

```json
{"action":"test_push"}
```

成功：

```json
{"code":0,"message":"服务器测试通知已发送","data":{"sent":1,"failed":0}}
```

### 11.5 保存通知偏好

```json
{
  "action":"save_preferences",
  "new_pending_enabled":true,
  "daily_enabled":true,
  "daily_time":"20:00"
}
```

`daily_time` 必须为 24 小时制 `HH:mm`；时区目前固定保存为 `Asia/Shanghai`。

---

## 12. 分享接口

### 12.1 创建 24 小时分享链接

```http
POST /api/share_links.php
```

需要 Cookie + CSRF。

```json
{"action":"create"}
```

创建新链接时会先撤销用户之前所有未撤销链接，并把当前所有待取包裹加入分享快照：

```json
{
  "code": 0,
  "message": "分享链接已生成",
  "data": {
    "url": "https://your-domain.com/share.php?t=<token>",
    "expires_at": "2026-07-25 20:00:00",
    "active": true,
    "pending_count": 3
  }
}
```

### 12.2 查询状态

虽然是读取操作，当前接口仍使用 POST 且要求 CSRF：

```json
{"action":"status"}
```

无有效分享时：

```json
{
  "code": 0,
  "data": {
    "active": false,
    "url": "",
    "expires_at": null,
    "pending_count": 0
  }
}
```

### 12.3 取消分享

```json
{"action":"cancel"}
```

取消后该用户所有未撤销链接失效。

### 12.4 分享页标记已取

分享链接中的 `t` 是唯一认证凭据，无需 Cookie/CSRF：

```http
POST /share.php?t=<share-token>
Content-Type: application/json
```

```json
{"id":123}
```

服务端只允许操作该分享链接内、仍为 `pending` 的包裹。

> `GET /share.php?t=...` 返回 HTML 分享页，不是 JSON 列表接口。如果原生 App 需要读取分享详情，应后续增加专用 JSON 接口，而不是解析 HTML。

---

## 13. Android 接入建议

### 13.1 推荐客户端组件

- OkHttp：网络与 CookieJar
- Retrofit：接口声明
- Kotlinx Serialization / Moshi：JSON
- Room：待取列表本地缓存
- Android Keystore：API Token 等敏感信息
- WorkManager：定时同步；前台页面可按 10 秒静默轮询

### 13.2 数据类兼容策略

后端部分 ID/计数来自 PDO，可能序列化成字符串。建议自定义宽容反序列化器：

```kotlin
@Serializable
data class ParcelDto(
    @Serializable(with = FlexibleLongSerializer::class)
    val id: Long,
    val pickup_code: String,
    val status: String,
    val picked_up_at: String? = null
)
```

### 13.3 登录流程

1. `POST /api/account.php` 登录。
2. 持久化服务端 Cookie。
3. 当前版本请求 `/` 并提取 `window.PICKUP.csrf`。
4. 将 CSRF 放入所有 Cookie 写接口的 `X-CSRF-Token`。
5. 收到 401 时回到登录页；收到 403 且提示页面验证失效时，重新获取 CSRF 后最多重试一次。

### 13.4 同步和状态冲突

- 包裹操作成功后立即更新本地状态，再静默拉取首页和记录页校准。
- `mark_picked` / `undo_picked` 返回 404 时，通常表示其他设备已修改状态，应直接重新拉取，不要无限重试。
- 首页轮询使用包裹 `id` 做增量对比，无变化不更新 UI。
- `message_id` 是短信/图片识别源记录 ID；`id` 是包裹 ID，两者不要混用。

### 13.5 安全日志

以下字段不得写入日志、埋点或崩溃报告：

- 登录 Cookie
- `X-CSRF-Token`
- API Token 和带 `?k=` 的完整 URL
- AI API Key
- 分享 URL 中的 `t`
- 短信原文、取件码（除非用户明确同意）

---

## 14. 当前原生 App API 的限制

这是从现有 PWA 后端开放出来的接口，开发原生客户端时应注意：

1. **缺少 JSON 会话接口**：当前必须从主页 HTML 获取 CSRF 和用户信息。
2. **API Token 权限有限**：只能提交短信，不能读取或修改包裹。
3. **分享详情是 HTML**：没有公开的分享 JSON 列表接口。
4. **通知是 Web Push**：没有 FCM/APNs 原生设备接口。
5. **没有分页/游标**：记录列表可能随数据增长变大。
6. **没有显式 API 版本前缀**：当前路径为 `/api/*.php`，客户端升级前应关注仓库变更。
7. **没有统一错误枚举**：除短信接收接口部分 `status` 外，其他错误主要依赖中文 `message`；客户端不应基于完整中文文案编写复杂业务分支。

后续若扩展原生客户端，建议优先新增：

- `GET /api/session.php`：当前用户 + CSRF
- `/api/v1/`：稳定版本化 API
- Bearer App Token + scope：原生 App 完整认证
- 分享详情 JSON API
- FCM/APNs 设备注册 API
- 游标分页、增量同步版本号与标准错误码

---

## 15. 源码索引

| 功能 | 服务端文件 |
|---|---|
| JSON、CSRF、加解密 | `includes/app.php` |
| Cookie 登录 | `includes/auth.php` |
| API Token | `includes/api_auth.php` |
| 账号 | `api/account.php` |
| 短信接收 | `api/ingest.php` |
| 包裹 | `api/parcels.php` |
| 驿站 | `api/stations.php`、`api/my_stations.php` |
| AI | `api/ai_settings.php`、`includes/ai_recognition.php` |
| 图片识别 | `api/image_recognize.php` |
| 通知 | `api/notifications.php`、`includes/push.php` |
| 分享 | `api/share_links.php`、`share.php` |

如果接口行为与本文档存在差异，以同一提交版本的服务端源码为准，并请提交 Issue 或同步更新本文档。
