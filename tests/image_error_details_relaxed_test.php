<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$api=file_get_contents($root.'/api/image_recognize.php')?:'';
$client=file_get_contents($root.'/includes/ai_client.php')?:'';
function ck(bool $ok,string $name):void{if(!$ok){fwrite(STDERR,"FAIL {$name}\n");exit(1);}echo "PASS {$name}\n";}
ck(str_contains($api,'function image_recognition_error'),'image API has detailed error responder');
ck(str_contains($api,'error_log(\'pickup image recognize failed'),'image failures are logged server-side');
ck(str_contains($api,"'details'"),'image failure response includes details');
ck(str_contains($api,'validate_image_pickup_result'),'image API uses image-specific relaxed validation');
ck(str_contains($api,'unset($check[\'station_name\'],$check[\'station_address\'],$check[\'matched_station_id\'])'),'image validation relaxes station/address grounding');
ck(str_contains($client,'每个pickup_code必须能在ocr_text中看到'),'image prompt keeps strict code evidence');
ck(str_contains($api,"ai_status='failed'"),'image recognition failures are persisted as failed records when possible');
ck(str_contains($api,'imageFailureMessageId'),'failure response can include saved message id');
echo "Image error details and relaxed validation contracts passed\n";
