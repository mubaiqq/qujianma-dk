<?php
declare(strict_types=1);

$sql = file_get_contents(__DIR__ . '/../database/install.sql');
if ($sql === false) {
    fwrite(STDERR, "FAIL install.sql readable\n");
    exit(1);
}

$required = [
    'CREATE TABLE IF NOT EXISTS ai_providers' => 'fresh install creates ai_providers',
    "ai_status ENUM('legacy','pending','success','not_pickup','failed','no_config')" => 'fresh install includes incoming AI status',
    'ai_provider_id BIGINT UNSIGNED NULL' => 'fresh install links incoming message to provider',
    'ai_result_json JSON NULL' => 'fresh install stores validated AI result',
    "address VARCHAR(255) NOT NULL DEFAULT ''" => 'fresh install includes station address',
    "courier_names VARCHAR(255) NOT NULL DEFAULT ''" => 'fresh install includes station courier hints',
    'is_manual TINYINT(1) NOT NULL DEFAULT 0' => 'fresh install marks user managed stations',
    'use_count INT UNSIGNED NOT NULL DEFAULT 0' => 'fresh install includes station usage count',
    "pickup_time_text VARCHAR(80) NOT NULL DEFAULT ''" => 'fresh install includes pickup time text',
];

$failed = false;
foreach ($required as $needle => $name) {
    if (!str_contains($sql, $needle)) {
        fwrite(STDERR, "FAIL {$name}\n");
        $failed = true;
    } else {
        echo "PASS {$name}\n";
    }
}

if ($failed) {
    exit(1);
}
