<?php
declare(strict_types=1);
require __DIR__ . '/../includes/config.php';
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/app.php';

$pdo = db();
check($pdo instanceof PDO, true, 'PDO connection available');
$tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
foreach (['users','login_tokens','api_tokens','incoming_messages','stations','parcels'] as $table) {
    check(in_array($table, $tables, true), true, "table {$table} exists");
}
$userId = (int) $pdo->query("SELECT id FROM users WHERE username='admin'")->fetchColumn();
check($userId > 0, true, 'initial admin exists');
$stmt = $pdo->prepare('SELECT token_ciphertext FROM api_tokens WHERE user_id=? AND revoked_at IS NULL');
$stmt->execute([$userId]);
$encrypted = (string) $stmt->fetchColumn();
check(strlen(decrypt_secret($encrypted)) >= 32, true, 'API token decrypts for owner page');

function check(mixed $actual, mixed $expected, string $name): void
{
    static $failed = 0;
    if ($actual !== $expected) {
        fwrite(STDERR, "FAIL {$name}\n");
        $failed++;
        register_shutdown_function(static function () use (&$failed): void { if ($failed > 0) exit(1); });
    } else echo "PASS {$name}\n";
}
