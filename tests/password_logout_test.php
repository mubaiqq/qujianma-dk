<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/db.php';

function check(bool $ok, string $name): void {
    if (!$ok) { fwrite(STDERR, "FAIL {$name}\n"); exit(1); }
    echo "PASS {$name}\n";
}
function request(string $url, array $payload, string $cookieFile = '', string $csrf = ''): array {
    $parts = ['curl', '--noproxy', '*', '-sS'];
    if ($cookieFile !== '') { $parts[] = '-b'; $parts[] = $cookieFile; $parts[] = '-c'; $parts[] = $cookieFile; }
    else { $parts[] = '-c'; $parts[] = '/tmp/password-device-a'; }
    $parts[] = '-X'; $parts[] = 'POST'; $parts[] = $url;
    $parts[] = '-H'; $parts[] = 'Content-Type: application/json';
    if ($csrf !== '') { $parts[] = '-H'; $parts[] = 'X-CSRF-Token: ' . $csrf; }
    $parts[] = '--data-binary'; $parts[] = json_encode($payload, JSON_UNESCAPED_UNICODE);
    $cmd = implode(' ', array_map('escapeshellarg', $parts));
    return json_decode((string) shell_exec($cmd), true) ?: [];
}

$suffix = bin2hex(random_bytes(4));
foreach (['/tmp/password-device-a','/tmp/password-device-b'] as $file) @unlink($file);
$username = 'pwd_' . $suffix;
$old = 'OldPassword_' . $suffix;
$new = 'NewPassword_' . $suffix;
$register = request('https://pickup.mubaiyun.xyz/api/account.php', ['action'=>'register','username'=>$username,'password'=>$old,'confirm_password'=>$old]);
check(($register['code'] ?? 1) === 0, 'temporary user registered');

$loginB = request('https://pickup.mubaiyun.xyz/api/account.php', ['action'=>'login','username'=>$username,'password'=>$old], '/tmp/password-device-b');
check(($loginB['code'] ?? 1) === 0, 'second device logged in');
$stmt=db()->prepare('SELECT id FROM users WHERE username=?');$stmt->execute([$username]);$userId=(int)$stmt->fetchColumn();
check((int)db()->query('SELECT COUNT(*) FROM login_tokens WHERE user_id=' . $userId)->fetchColumn() === 2, 'two device tokens exist');

$home=(string)shell_exec("curl --noproxy '*' -sS -b /tmp/password-device-a https://pickup.mubaiyun.xyz/");
preg_match('/window\\.PICKUP=\\{csrf:\"([0-9a-f]+)\"/', $home, $m);
check(!empty($m[1]), 'CSRF obtained');
$changed=request('https://pickup.mubaiyun.xyz/api/account.php', ['action'=>'change_password','old_password'=>$old,'new_password'=>$new,'confirm_password'=>$new], '/tmp/password-device-a', $m[1]);
check(($changed['code'] ?? 1) === 0, 'password changed');
check((int)db()->query('SELECT COUNT(*) FROM login_tokens WHERE user_id=' . $userId)->fetchColumn() === 0, 'all device tokens removed after password change');

foreach (['/tmp/password-device-a','/tmp/password-device-b'] as $file) @unlink($file);
db()->prepare('DELETE FROM users WHERE id=?')->execute([$userId]);
echo "All password logout tests passed\n";
