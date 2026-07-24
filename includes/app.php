<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';

function json_response(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function request_json(): array
{
    $raw = file_get_contents('php://input') ?: '';
    if ($raw === '') return [];
    try {
        $data = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        json_response(['code' => 1, 'message' => 'JSON格式错误'], 400);
    }
    return is_array($data) ? $data : [];
}

function encrypt_secret(string $value): string
{
    $key = hex2bin(APP_KEY_HEX);
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($value, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
    if ($cipher === false) throw new RuntimeException('加密失败');
    return base64_encode($iv . $tag . $cipher);
}

function decrypt_secret(string $value): string
{
    $raw = base64_decode($value, true);
    if ($raw === false || strlen($raw) < 29) return '';
    $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', hex2bin(APP_KEY_HEX), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    return $plain === false ? '' : $plain;
}

function csrf_token(): string
{
    $raw = (string) ($_COOKIE[COOKIE_NAME] ?? '');
    return hash_hmac('sha256', 'pickup-csrf', $raw, true) !== '' ? hash_hmac('sha256', 'pickup-csrf', $raw) : '';
}

function require_csrf(): void
{
    $provided = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if ($provided === '' || !hash_equals(csrf_token(), $provided)) {
        json_response(['code' => 1, 'message' => '页面验证已失效，请刷新后重试'], 403);
    }
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
