<?php
// Docker 配置契约测试：先于 Docker 实现编写。
declare(strict_types=1);

$root = dirname(__DIR__);
function check_docker(bool $ok, string $message): void {
    if (!$ok) { fwrite(STDERR, "FAIL {$message}\n"); exit(1); }
    echo "PASS {$message}\n";
}

$required = [
    'Dockerfile',
    'compose.yaml',
    '.dockerignore',
    'docker/entrypoint.sh',
    'docker/nginx.conf',
    'docker/supervisord.conf',
    'docker/healthcheck.php',
    'docker/init-database.php',
    'docker/generate-config.php',
    'install-docker.sh',
];
foreach ($required as $file) check_docker(is_file($root . '/' . $file), "{$file} exists");

$compose = file_get_contents($root . '/compose.yaml');
$dockerfile = file_get_contents($root . '/Dockerfile');
$entrypoint = file_get_contents($root . '/docker/entrypoint.sh');
$config = file_get_contents($root . '/docker/generate-config.php');
$init = file_get_contents($root . '/docker/init-database.php');
$health = file_get_contents($root . '/docker/healthcheck.php');
$installer = file_get_contents($root . '/install-docker.sh');

check_docker(str_contains($compose, '${PORT:-8077}:80'), 'compose publishes host port 8077');
check_docker(str_contains($compose, 'qujianma_data:/var/lib/mysql'), 'compose persists embedded database');
check_docker(str_contains($compose, 'qujianma_app:/var/lib/qujianma'), 'compose persists app secrets and credentials');
check_docker(str_contains($compose, 'restart: unless-stopped'), 'compose enables restart policy');
check_docker(str_contains($dockerfile, 'mariadb-server'), 'image contains embedded MariaDB');
check_docker(str_contains($dockerfile, 'pdo_mysql'), 'image contains PDO MySQL support');
check_docker(str_contains($dockerfile, 'HEALTHCHECK'), 'image defines health check');
check_docker(str_contains($entrypoint, 'DB_MODE'), 'entrypoint supports database mode switch');
check_docker(str_contains($config, "env_value('DB_HOST'"), 'config generator supports external DB host');
check_docker(str_contains($config, "env_value('APP_BASE_URL'"), 'config generator supports public base URL');
check_docker(str_contains($init, 'database/install.sql'), 'database initializer loads complete schema');
check_docker(str_contains($init, "database/migrate_*.sql"), 'database initializer applies migrations');
check_docker(str_contains($init, 'apply_migration_cli'), 'database initializer supports DELIMITER migrations');
check_docker(str_contains($init, "str_replace('utf8mb4_0900_ai_ci', 'utf8mb4_unicode_ci'"), 'database initializer normalizes MySQL collation for MariaDB');
check_docker(str_contains($health, 'SELECT 1'), 'health check verifies real database connection');
check_docker(strpos(file_get_contents($root . '/docker/nginx.conf'), 'location ~ ^/(?:includes') < strpos(file_get_contents($root . '/docker/nginx.conf'), 'location ~ \\.php$'), 'Nginx denies sensitive PHP paths before PHP handler');
check_docker(str_contains($installer, 'docker compose up -d --build'), 'installer performs one-command build and start');
check_docker(!str_contains($installer, 'certbot'), 'installer does not configure SSL automatically');

echo "All Docker contract tests passed\n";
