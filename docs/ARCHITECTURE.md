# 取件助手 V1 技术架构

> 后续开发请先阅读 [`DEVELOPMENT_HANDOFF.md`](./DEVELOPMENT_HANDOFF.md)。该文档记录当前线上状态、AI流程、文件职责、测试命令、排障步骤和已知待办；本文仅保留早期架构摘要。

## 总体结构

- Nginx + PHP-FPM 提供网页与 JSON API。
- PHP 8.3 + PDO 访问 MySQL 8.0。
- Vanilla JavaScript 实现单页三 Tab、局部刷新和操作反馈。
- Cookie-only 登录，不使用 PHP Session。
- 快捷指令 Token 与网页登录 Token 完全分离。

## 请求路径

1. 快捷指令调用 `/api/ingest.php`。
2. API Token 解析出 `user_id`，客户端不能指定用户。
3. 请求解析层兼容已验证的 POST JSON `txt + phone` 以及旧方式。
4. 号码标准化、指纹去重、短信解析在数据库事务中完成。
5. 原始短信写入 `incoming_messages`，解析结果写入 `parcels`。
6. 网页从 `/api/parcels.php` 获取当前用户数据。

## 文件职责

- `includes/config.php`：数据库和加密配置，不应公开。
- `includes/db.php`：PDO 单例。
- `includes/auth.php`：Cookie-only 登录和当前用户。
- `includes/api_auth.php`：快捷指令 Token 鉴权。
- `includes/sms_parser.php`：纯函数解析器。
- `includes/app.php`：通用响应、CSRF、输入和 Token 加解密。
- `api/ingest.php`：接收、去重、解析、入库。
- `api/parcels.php`：列表、单件取出、恢复。
- `api/stations.php`：驿站全部取出。
- `api/account.php`：修改密码。
- `api/tokens.php`：API Token 查看、重新生成。
- `index.php`：App Shell。
- `login.php`：登录页。

## 数据一致性

- 接收短信在事务中完成：短信、驿站、包裹要么一起成功，要么全部回滚。
- 指纹唯一索引承担最终去重，应用层先查只用于友好返回。
- 批量取出由服务器根据 `user_id + station_id + pending` 更新，不接收任意 ID 数组。
- 所有业务表查询必须包含 `user_id`。

## 安全约束

- 登录 Cookie 保存随机明文，数据库仅保存 SHA-256 哈希。
- API Token 使用 SHA-256 鉴权，并使用 AES-256-GCM 密文保存以供所属用户查看。
- 所有 JSON 写操作校验 CSRF Header。
- HTML 输出统一转义；原始短信详情使用 `textContent` 渲染。
- Nginx 禁止访问 `includes/`、`database/`、`tests/`、`docs/`、备份和隐藏文件。
