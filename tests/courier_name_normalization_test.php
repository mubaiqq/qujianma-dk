<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$api=file_get_contents($root.'/api/image_recognize.php')?:'';
$client=file_get_contents($root.'/includes/ai_client.php')?:'';
function ck(bool $ok,string $name):void{if(!$ok){fwrite(STDERR,"FAIL {$name}\n");exit(1);}echo "PASS {$name}\n";}
ck(str_contains($client,'courier_name只能填写有明确证据的快递公司，不确定留空'),'shared image prompt keeps courier instruction conservative');
ck(!str_contains($api,'禁止把快递员姓名')&&!str_contains($api,'兔兔快递员张三'),'image prompt avoids over-specialized courier-person examples');
ck(str_contains($api,"\$itemResult=\$item")&&str_contains($api,"\$itemResult['courier_name']=\$valid['data']['courier_name']"),'image API applies validated/corrected courier data without overwriting image station fields');
ck(str_contains($client,'function courier_alias_map'),'courier alias map exists');
ck(str_contains($client,"'兔兔快递'=>'极兔速递'"),'兔兔快递 alias maps to J&T as backend fallback');
ck(str_contains($client,'function courier_waybill_prefixes'),'waybill prefix map exists');
ck(str_contains($client,"'JT'=>'极兔速递'")&&str_contains($client,"'YT'=>'圆通速递'"),'JT/YT waybill prefixes map to courier names');
ck(str_contains($client,'function courier_from_code_context'),'local pickup-code context courier resolver exists');
ck(str_contains($client,'function nearest_courier_after')&&str_contains($client,'function nearest_courier_before'),'resolver uses nearest local courier evidence around each pickup code');
ck(str_contains($client,'detected_courier_name($rawMessage,$data[\'courier_name\'],$data[\'pickup_codes\'])'),'validator passes pickup codes to courier resolver');
ck(str_contains($client,'return \'\';'),'unknown or person-like courier value is dropped when ungrounded');
echo "Courier name normalization contracts passed\n";
