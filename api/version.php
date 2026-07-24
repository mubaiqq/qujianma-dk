<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/version.php';
http_response_code(200);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
echo json_encode(['code'=>0,'version'=>APP_VERSION,'asset_version'=>APP_ASSET_VERSION], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
