<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';

function request_api_token(): string
{
    $url = trim((string) ($_GET['k'] ?? ''));
    if ($url !== '') return $url;
    $header = trim((string) ($_SERVER['HTTP_AUTHORIZATION'] ?? ''));
    return preg_match('/^Bearer\s+(.+)$/i', $header, $m) ? trim($m[1]) : '';
}

function require_api_user(): array
{
    $token = request_api_token();
    if ($token === '') json_response(['code' => 1, 'status' => 'unauthorized', 'message' => 'API Token缺失'], 401);
    $stmt = db()->prepare('SELECT t.id AS token_id,t.user_id,u.username FROM api_tokens t JOIN users u ON u.id=t.user_id WHERE t.token_hash=? AND t.revoked_at IS NULL LIMIT 1');
    $stmt->execute([hash('sha256', $token)]);
    $row = $stmt->fetch();
    if (!$row) json_response(['code' => 1, 'status' => 'unauthorized', 'message' => 'API Token错误或已失效'], 401);
    db()->prepare('UPDATE api_tokens SET last_used_at=NOW() WHERE id=?')->execute([(int) $row['token_id']]);
    return $row;
}
