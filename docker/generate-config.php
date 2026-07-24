<?php
declare(strict_types=1);

function env_value(string $name, string $default = ''): string {
    $value = getenv($name);
    return $value === false || trim($value) === '' ? $default : trim($value);
}
function php_const(string $name, string $value): string {
    return "const {$name} = " . var_export($value, true) . ";\n";
}

$stateDir = '/var/lib/qujianma';
$configFile = '/var/www/html/includes/config.php';
@mkdir($stateDir, 0750, true);

$secretsFile = $stateDir . '/secrets.json';
$secrets = is_file($secretsFile) ? json_decode((string) file_get_contents($secretsFile), true) : [];
if (!is_array($secrets)) $secrets = [];

$appKey = env_value('APP_KEY_HEX', (string)($secrets['app_key_hex'] ?? ''));
if (!preg_match('/^[a-f0-9]{64}$/i', $appKey)) $appKey = bin2hex(random_bytes(32));

$vapidPublic = env_value('VAPID_PUBLIC_KEY', (string)($secrets['vapid_public_key'] ?? ''));
$vapidPrivate = env_value('VAPID_PRIVATE_KEY', (string)($secrets['vapid_private_key'] ?? ''));
if ($vapidPublic === '' || $vapidPrivate === '') {
    require '/var/www/html/vendor/autoload.php';
    $keys = Minishlink\WebPush\VAPID::createVapidKeys();
    $vapidPublic = $keys['publicKey'];
    $vapidPrivate = $keys['privateKey'];
}

$dbMode = strtolower(env_value('DB_MODE', 'embedded'));
if (!in_array($dbMode, ['embedded', 'external'], true)) {
    fwrite(STDERR, "DB_MODE must be embedded or external\n"); exit(1);
}
$dbPassword = env_value('DB_PASSWORD', (string)($secrets['db_password'] ?? ''));
if ($dbMode === 'embedded' && $dbPassword === '') $dbPassword = bin2hex(random_bytes(16));
if ($dbMode === 'external' && $dbPassword === '') {
    fwrite(STDERR, "DB_PASSWORD is required when DB_MODE=external\n"); exit(1);
}

$state = [
    'app_key_hex' => $appKey,
    'vapid_public_key' => $vapidPublic,
    'vapid_private_key' => $vapidPrivate,
    'db_password' => $dbPassword,
];
file_put_contents($secretsFile, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n", LOCK_EX);
chmod($secretsFile, 0600);

$content = "<?php\ndeclare(strict_types=1);\n";
$content .= php_const('DB_HOST', env_value('DB_HOST', $dbMode === 'embedded' ? '127.0.0.1' : ''));
$content .= php_const('DB_PORT', env_value('DB_PORT', '3306'));
$content .= php_const('DB_NAME', env_value('DB_NAME', 'qujianma'));
$content .= php_const('DB_USER', env_value('DB_USER', 'qujianma'));
$content .= php_const('DB_PASS', $dbPassword);
$content .= php_const('APP_KEY_HEX', $appKey);
$content .= php_const('APP_BASE_URL', rtrim(env_value('APP_BASE_URL', 'http://localhost:8077'), '/'));
$content .= php_const('COOKIE_NAME', 'pickup_login');
$content .= php_const('VAPID_PUBLIC_KEY', $vapidPublic);
$content .= php_const('VAPID_PRIVATE_KEY', $vapidPrivate);
$content .= "const VAPID_SUBJECT = APP_BASE_URL;\n";
file_put_contents($configFile, $content, LOCK_EX);
chmod($configFile, 0640);
chown($configFile, 'www-data');

echo "config generated ({$dbMode})\n";
