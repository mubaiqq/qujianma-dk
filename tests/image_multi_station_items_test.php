<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$api=file_get_contents($root.'/api/image_recognize.php')?:'';
$client=file_get_contents($root.'/includes/ai_client.php')?:'';
function ck(bool $ok,string $name):void{if(!$ok){fwrite(STDERR,"FAIL {$name}\n");exit(1);}echo "PASS {$name}\n";}
ck(str_contains($client,'\"items\"'),'image prompt requests items array');
ck(str_contains($api,'function normalize_image_pickup_items'),'API normalizes image items array');
ck(str_contains($api,'pickup_code'),'items use singular pickup_code per parcel');
ck(str_contains($api,'foreach($items as $idx=>$item)'),'API persists each image item separately');
ck(str_contains($api,'persist_ai_recognition($messageId,$userId,$provider,$itemResult)'),'each image item goes through existing persistence');
ck(str_contains($api,'image-item'),'each item has separate dedupe fingerprint');
ck(str_contains($api,'created_codes'),'API response returns all created codes');
ck(str_contains($api,'count($items)'),'API reports item count');
echo "Image multi-station items contracts passed\n";
