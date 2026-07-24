<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Shanghai');

const API_TOKEN_SHA256 = 'fc1a241b14530fb8ead37b84c4840d636146d44745f922048a3b562abf2bedf7';
const GET_API_KEY_SHA256 = 'a3bd480bc132b06f6a49472b93be1cc0422ecf5cdf7b4539e4dbf7c09a2bc832';
const VIEW_KEY = '548d60bd93f6966c8a7231482e0c9318a9a8b8107becf8b3';
const DATA_DIR = __DIR__ . '/../data';
const DATA_FILE = DATA_DIR . '/messages.jsonl';

function json_response(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function request_headers_safe(): array
{
    $allowed = ['CONTENT_TYPE', 'HTTP_USER_AGENT', 'HTTP_X_SHORTCUT_NAME'];
    $result = [];
    foreach ($allowed as $name) {
        if (!empty($_SERVER[$name])) {
            $result[$name] = mb_substr((string) $_SERVER[$name], 0, 300);
        }
    }
    return $result;
}

function get_bearer_token(): string
{
    $header = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
    if (preg_match('/^Bearer\s+(.+)$/i', trim($header), $match)) {
        return trim($match[1]);
    }
    return '';
}

function normalize_payload(string $raw): array
{
    $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
    $data = [];

    // 快捷指令有时不附带 Content-Type，但正文仍是 JSON；先按 JSON 外观尝试解析。
    $looksLikeJson = $raw !== '' && in_array($raw[0], ['{', '['], true);
    if (str_contains($contentType, 'application/json') || $looksLikeJson) {
        try {
            $decoded = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            if (str_contains($contentType, 'application/json')) {
                json_response(['code' => 1, 'status' => 'invalid_json', 'message' => 'JSON格式错误'], 400);
            }
            $decoded = null;
        }
        if (is_array($decoded)) {
            $data = $decoded;
        } elseif ($raw !== '' && !str_contains($contentType, 'application/json')) {
            $data['message'] = $raw;
        }
    } elseif (!empty($_POST)) {
        $data = $_POST;
    } elseif ($raw !== '') {
        // 兼容快捷指令直接把“短信”作为请求正文发送的方式。
        $data['message'] = $raw;
    }

    $message = trim((string) ($data['message'] ?? $data['text'] ?? $data['txt'] ?? $data['sms'] ?? $data['content'] ?? ''));
    if ($message === '' && $raw !== '' && !str_contains($contentType, 'json')) {
        $message = trim($raw);
    }

    return [
        'message' => $message,
        'sender' => trim((string) ($data['sender'] ?? $data['from'] ?? $data['phone'] ?? '')),
        'received_at' => trim((string) ($data['received_at'] ?? $data['date'] ?? '')),
        'shortcut_name' => trim((string) ($data['shortcut_name'] ?? '')),
        'all_fields' => $data,
    ];
}
