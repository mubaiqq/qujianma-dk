<?php
declare(strict_types=1);
try {
    require '/var/www/html/includes/db.php';
    db()->query('SELECT 1')->fetchColumn();
    $response = @file_get_contents('http://127.0.0.1/api/version.php');
    if (!is_string($response)) throw new RuntimeException('HTTP endpoint unavailable');
    $json = json_decode($response, true, 8, JSON_THROW_ON_ERROR);
    if (($json['code'] ?? 1) !== 0) throw new RuntimeException('version endpoint unhealthy');
    exit(0);
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
