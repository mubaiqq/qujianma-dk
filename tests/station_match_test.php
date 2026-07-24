<?php
declare(strict_types=1);
require __DIR__.'/../includes/ai_client.php';

$fail=0;function ck(bool $ok,string $name):void{global $fail;echo($ok?'PASS ':'FAIL ').$name."\n";if(!$ok)$fail++;}
$sms='【兔喜生活】您有包裹已到达火车站店，取件码为3-4-400946，地址:通达小区55号（原火车站菜鸟驿站）';
$wrong=['is_pickup_message'=>true,'matched_station_id'=>2,'station_name'=>'欢猫驿站','station_address'=>'通达小区63号韵达超市','pickup_codes'=>['3-4-400946'],'courier_name'=>'兔喜生活','pickup_time'=>'2026-07-23 22:35:43','confidence'=>.98];
$stations=[['id'=>2,'name'=>'欢猫驿站','address'=>'通达小区63号韵达超市','courier_names'=>'中国邮政']];
$r=validate_ai_pickup_result($wrong,$sms,$stations);
ck($r['ok']===false,'reject matched station whose address conflicts with explicit SMS address');
$oldPolicy=$wrong;$oldPolicy['matched_station_id']=null;$oldPolicy['station_name']='火车站店';$oldPolicy['station_address']='通达小区55号';
$r2=validate_ai_pickup_result($oldPolicy,$sms,$stations);
ck($r2['ok']===true&&($r2['data']['station_name']??'')==='兔喜生活','validator normalizes model station name to authoritative leading label');
$good=$oldPolicy;$good['station_name']='兔喜生活';$good['courier_name']='';
$r3=validate_ai_pickup_result($good,$sms,$stations);
ck($r3['ok']===true,'accept leading bracket station name');
ck(leading_station_name($sms)==='兔喜生活','extract leading station label');
ck(leading_station_name('【申通快递】包裹已到妈妈驿站，凭B-10取货')===null,'courier bracket is not station name');
ck(leading_courier_name('【申通快递】包裹已到妈妈驿站，凭B-10取货')==='申通快递','extract leading courier label');
ck(detected_courier_name('【妈妈驿站】取货码B-24，您有京东快递包裹，已到客运站对面圆通速递妈妈驿站')==='京东快递','package courier outranks courier words inside station address');
$fallbackStations=[
 ['id'=>7,'name'=>'城南驿站','address'=>'通达小区55号','courier_names'=>'申通快递,圆通速递'],
 ['id'=>8,'name'=>'另一驿站','address'=>'通达小区55号','courier_names'=>'中国邮政'],
];
ck(resolve_station_match_id(['station_name'=>'临时称呼','station_address'=>'通达小区55号','courier_name'=>'申通快递'], '您的包裹已到通达小区55号，申通快递，取件码A-1', $fallbackStations)===7,'no leading station matches same address and courier');
ck(resolve_station_match_id(['station_name'=>'临时称呼','station_address'=>'通达小区55号','courier_name'=>'京东快递'], '您的包裹已到通达小区55号，京东快递，取件码A-1', $fallbackStations)===null,'address alone cannot merge without same courier');
ck(resolve_station_match_id(['station_name'=>'兔喜生活','station_address'=>'通达小区55号','courier_name'=>'申通快递'], $sms, $fallbackStations)===null,'leading station disables address courier fallback');
$aliasStations=[['id'=>32,'name'=>'妈妈驿站代收点','address'=>'罗平县客运北站客车进站口对面圆通速递妈妈驿站','courier_names'=>'圆通快递']];
$aliasSms='【妈妈驿站】取货码C-4-1250，您有申通快递包裹，已到罗平县客运北站客车进站口对面圆通速递妈妈驿站';
ck(resolve_station_match_id(['station_name'=>'妈妈驿站','station_address'=>'罗平县客运北站客车进站口对面圆通速递妈妈驿站','courier_name'=>'申通快递'], $aliasSms, $aliasStations)===32,'leading station with same exact address reuses existing station despite display-name suffix');
$tuxiStations=[['id'=>39,'name'=>'兔喜生活+','address'=>'通达小区55号（原火车站代收点）曲靖罗平火车站店','courier_names'=>'极兔速递']];
$tuxiSms='【兔喜快递超市代收点】极兔速递，地址：通达小区55号（原火车站菜鸟驿站），取件码8-2-2886';
$tuxiData=['station_name'=>'兔喜快递超市代收点','station_address'=>'通达小区55号（原火车站菜鸟驿站）','courier_name'=>'极兔速递','pickup_codes'=>['8-2-2886']];
ck(resolve_station_match_id($tuxiData,$tuxiSms,$tuxiStations)===39,'same Tuxi brand and same community door number reuses station despite alias and address suffix differences');
$differentDoor=$tuxiData;$differentDoor['station_address']='通达小区56号（原火车站菜鸟驿站）';
ck(resolve_station_match_id($differentDoor,str_replace('55号','56号',$tuxiSms),$tuxiStations)===null,'different explicit door number never reuses station');
$differentBrand=$tuxiData;$differentBrand['station_name']='菜鸟驿站';
ck(resolve_station_match_id($differentBrand,str_replace('兔喜快递超市代收点','菜鸟驿站',$tuxiSms),$tuxiStations)===null,'same community and door number does not merge a different station brand');
$prompt=build_pickup_prompt($sms,'2026-07-23 22:35:43',$stations);
ck(str_contains($prompt,'短信开头【】中的名称是驿站候选'),'prompt treats leading label as station candidate');
ck(str_contains($prompt,'同一个小区、社区、道路或街道内，同一品牌'),'prompt allows same-brand same-area reuse');
exit($fail?1:0);
