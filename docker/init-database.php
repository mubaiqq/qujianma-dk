<?php
declare(strict_types=1);

require '/var/www/html/includes/config.php';

$dsn = 'mysql:host=' . DB_HOST . ';port=' . (defined('DB_PORT') ? DB_PORT : '3306') . ';charset=utf8mb4';
$pdo = new PDO($dsn, DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$dbName = str_replace('`', '``', DB_NAME);
$pdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo->exec("USE `{$dbName}`");

function normalized_sql(string $path): string {
    $sql = (string)file_get_contents($path);
    $sql = preg_replace('/^CREATE DATABASE IF NOT EXISTS express_pickup[^;]*;\s*$/mi', '', $sql) ?? $sql;
    $sql = preg_replace('/^USE express_pickup;\s*$/mi', '', $sql) ?? $sql;
    // MySQL 8 专属排序规则在 MariaDB 不存在，统一替换为双方兼容的 utf8mb4_unicode_ci。
    return str_replace('utf8mb4_0900_ai_ci', 'utf8mb4_unicode_ci', $sql);
}
function apply_install_sql(PDO $pdo, string $path): void {
    $pdo->exec(normalized_sql($path));
}
function apply_migration_cli(string $path): void {
    $command = [
        '/usr/bin/mariadb', '--protocol=TCP', '-h', DB_HOST,
        '-P', defined('DB_PORT') ? DB_PORT : '3306', '-u', DB_USER, DB_NAME,
    ];
    $pipes = [];
    $process = proc_open($command, [['pipe','r'], ['pipe','w'], ['pipe','w']], $pipes, null, ['MYSQL_PWD' => DB_PASS]);
    if (!is_resource($process)) throw new RuntimeException('cannot start mariadb client');
    fwrite($pipes[0], normalized_sql($path)); fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]);
    $code = proc_close($process);
    if ($code !== 0) throw new RuntimeException(basename($path) . ' migration failed: ' . trim($stderr . "\n" . $stdout));
}

apply_install_sql($pdo, '/var/www/html/database/install.sql');
foreach (glob('/var/www/html/database/migrate_*.sql') ?: [] as $migration) apply_migration_cli($migration);

$count = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
if ($count === 0) {
    $password = bin2hex(random_bytes(8));
    $stmt = $pdo->prepare('INSERT INTO users(id,username,password_hash) VALUES(1,?,?)');
    $stmt->execute(['admin', password_hash($password, PASSWORD_DEFAULT)]);
    $credentialFile = '/var/lib/qujianma/initial_credentials';
    file_put_contents($credentialFile, "username=admin\npassword={$password}\n", LOCK_EX);
    chmod($credentialFile, 0600);
    echo "initial admin created\n";
}

$required = ['users','login_tokens','api_tokens','ai_providers','incoming_messages','stations','parcels','notification_preferences','push_subscriptions','share_links','share_link_parcels'];
foreach ($required as $table) {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=? AND table_name=?');
    $stmt->execute([DB_NAME, $table]);
    if ((int)$stmt->fetchColumn() !== 1) throw new RuntimeException("missing table: {$table}");
}
echo "database ready\n";
