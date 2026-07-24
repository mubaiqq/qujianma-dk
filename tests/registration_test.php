<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/app.php';
require_once __DIR__ . '/../includes/auth.php';

function check(bool $ok, string $name): void
{
    if (!$ok) { fwrite(STDERR, "FAIL {$name}\n"); exit(1); }
    echo "PASS {$name}\n";
}

$suffix = bin2hex(random_bytes(4));
$username = 'reg_' . $suffix;
$password = 'Register_' . $suffix;
$payload = json_encode(['action' => 'register', 'username' => $username, 'password' => $password, 'confirm_password' => $password], JSON_UNESCAPED_UNICODE);

$command = 'curl --noproxy "*" -sS -c /tmp/pickup-register-cookie -X POST https://pickup.mubaiyun.xyz/api/account.php -H ' . escapeshellarg('Content-Type: application/json') . ' --data-binary ' . escapeshellarg($payload);
$response = shell_exec($command);
$data = json_decode((string) $response, true);
check(is_array($data) && ($data['code'] ?? 1) === 0, 'public registration succeeds');

$stmt = db()->prepare('SELECT id FROM users WHERE username=?');
$stmt->execute([$username]);
$userId = (int) $stmt->fetchColumn();
check($userId > 0, 'registered user stored');

$tokenStmt = db()->prepare('SELECT token_hash,token_ciphertext FROM api_tokens WHERE user_id=? AND revoked_at IS NULL');
$tokenStmt->execute([$userId]);
$token = $tokenStmt->fetch();
check(is_array($token) && strlen((string) $token['token_hash']) === 64, 'registered user receives API token');
check(strlen(decrypt_secret((string) $token['token_ciphertext'])) >= 32, 'registered user API token is usable');

$duplicate = shell_exec($command);
$duplicateData = json_decode((string) $duplicate, true);
check(is_array($duplicateData) && ($duplicateData['code'] ?? 0) === 1, 'duplicate username rejected');

db()->prepare('DELETE FROM users WHERE id=?')->execute([$userId]);
@unlink('/tmp/pickup-register-cookie');
echo "All registration tests passed\n";
