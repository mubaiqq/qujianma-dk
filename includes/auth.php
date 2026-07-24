<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';

$GLOBALS['_pickup_user'] = null;

function cookie_options(int $expires): array
{
    return ['expires' => $expires, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax'];
}

function init_auth(): void
{
    $raw = trim((string) ($_COOKIE[COOKIE_NAME] ?? ''));
    if ($raw === '') return;
    $hash = hash('sha256', $raw);
    $stmt = db()->prepare('SELECT u.id,u.username FROM login_tokens t JOIN users u ON u.id=t.user_id WHERE t.token_hash=? AND t.expires_at>NOW() LIMIT 1');
    $stmt->execute([$hash]);
    $user = $stmt->fetch();
    if (!$user) {
        setcookie(COOKIE_NAME, '', cookie_options(time() - 3600));
        return;
    }
    $GLOBALS['_pickup_user'] = $user;
    $expires = date('Y-m-d H:i:s', time() + 365 * 86400);
    db()->prepare('UPDATE login_tokens SET expires_at=?,last_used_at=NOW() WHERE token_hash=?')->execute([$expires, $hash]);
    setcookie(COOKIE_NAME, $raw, cookie_options(time() + 365 * 86400));
}

function current_user(): ?array { return $GLOBALS['_pickup_user']; }
function current_user_id(): int { return (int) ($GLOBALS['_pickup_user']['id'] ?? 0); }
function is_logged_in(): bool { return current_user_id() > 0; }
function require_login(bool $json = false): void
{
    if (is_logged_in()) return;
    if ($json) json_response(['code' => 1, 'message' => '请先登录'], 401);
    header('Location: /login.php');
    exit;
}

function require_admin(bool $json = false): void
{
    require_login($json);
    if (current_user_id() === 1) return;
    if ($json) json_response(['code' => 1, 'message' => '无管理员权限'], 403);
    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>无权访问</title></head><body><main style="font-family:system-ui;padding:40px;text-align:center"><h1>403</h1><p>当前账号无管理员权限</p><a href="/">返回取件助手</a></main></body></html>';
    exit;
}

function create_login_token(int $userId): void
{
    $raw = bin2hex(random_bytes(32));
    $expires = date('Y-m-d H:i:s', time() + 365 * 86400);
    db()->prepare('INSERT INTO login_tokens(user_id,token_hash,expires_at,last_used_at) VALUES(?,?,?,NOW())')
        ->execute([$userId, hash('sha256', $raw), $expires]);
    setcookie(COOKIE_NAME, $raw, cookie_options(time() + 365 * 86400));
}

function logout_current_device(): void
{
    $raw = trim((string) ($_COOKIE[COOKIE_NAME] ?? ''));
    if ($raw !== '') db()->prepare('DELETE FROM login_tokens WHERE token_hash=?')->execute([hash('sha256', $raw)]);
    setcookie(COOKIE_NAME, '', cookie_options(time() - 3600));
    $GLOBALS['_pickup_user'] = null;
}

init_auth();
