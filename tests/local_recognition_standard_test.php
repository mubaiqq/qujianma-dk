<?php
declare(strict_types=1);
require __DIR__.'/../includes/sms_parser.php';
require __DIR__.'/../includes/ai_client.php';

$fail=0;
function local_ck(bool $ok,string $name):void{global $fail;echo($ok?'PASS ':'FAIL ').$name."\n";if(!$ok)$fail++;}

$stations=[['id'=>39,'name'=>'兔喜生活+','address'=>'通达小区55号（原火车站代收点）曲靖罗平火车站店','courier_names'=>'极兔速递']];
$sms='【兔喜快递超市代收点】您的极兔速递包裹已到，取件地址：通达小区55号（原火车站菜鸟驿站），取件码8-2-2886，请及时领取';
$result=build_local_pickup_result($sms,'2026-07-24 18:47:42',$stations);
local_ck(($result['is_pickup_message']??false)===true,'local result recognizes pickup message');
local_ck(($result['pickup_codes']??[])===['8-2-2886'],'local result extracts exact pickup code');
local_ck(($result['station_name']??'')==='兔喜快递超市代收点','local result uses leading station brand');
local_ck(($result['station_address']??'')==='通达小区55号（原火车站菜鸟驿站）','local result extracts pickup address');
local_ck(($result['courier_name']??'')==='极兔速递','local result canonicalizes courier');
local_ck(($result['matched_station_id']??null)===39,'local result reuses same-brand same-area station');
local_ck(($result['pickup_time']??'')==='2026-07-24 18:47:42','local result falls back to receive time');

$verification=build_local_pickup_result('登录验证码123456，5分钟内有效','2026-07-24 18:00:00',[]);
local_ck(($verification['is_pickup_message']??true)===false,'local result rejects login verification code');
local_ck(($verification['pickup_codes']??['bad'])===[],'local result never invents code');

$waybill=build_local_pickup_result('极兔速递JT5507514037103，手机号17806906373，您的包裹运输中','2026-07-24 18:00:00',[]);
local_ck(($waybill['is_pickup_message']??true)===false,'local result rejects waybill and phone without pickup label');

$momStations=[['id'=>48,'name'=>'妈妈驿站代收点','address'=>'罗平县客运北站客车进站口对面圆通速递妈妈驿站','courier_names'=>'圆通速递']];
$momSms='【妈妈驿站】取货码C-4-1250，您有申通快递包裹，已到罗平县客运北站客车进站口对面圆通速递妈妈驿站';
$mom=build_local_pickup_result($momSms,'2026-07-24 19:21:09',$momStations);
local_ck(($mom['station_address']??'')==='罗平县客运北站客车进站口对面圆通速递妈妈驿站','local result treats long 已到 location as station address');
local_ck(($mom['matched_station_id']??null)===48,'local result merges station alias when current 已到 location equals known address');
$momWithBadDuplicate=$momStations;
$momWithBadDuplicate[]=['id'=>49,'name'=>'妈妈驿站','address'=>'','courier_names'=>'申通快递'];
$momRanked=build_local_pickup_result($momSms,'2026-07-24 19:21:09',$momWithBadDuplicate);
local_ck(($momRanked['matched_station_id']??null)===48,'address-backed alias outranks exact-name station with empty address');
$aiMissingAddress=['is_pickup_message'=>true,'matched_station_id'=>null,'station_name'=>'妈妈驿站','station_address'=>'','pickup_codes'=>['C-4-1250'],'courier_name'=>'申通快递','pickup_time'=>'','confidence'=>0.9];
$aiMissingValidated=validate_ai_pickup_result($aiMissingAddress,$momSms,$momStations);
local_ck(($aiMissingValidated['data']['station_address']??'')==='罗平县客运北站客车进站口对面圆通速递妈妈驿站','validator fills missing AI address from conservative local evidence');
local_ck(($aiMissingValidated['data']['matched_station_id']??null)===48,'filled AI address reuses known station');
$aiShortAddress=$aiMissingAddress;$aiShortAddress['station_address']='罗平县客运北站';
$aiShortValidated=validate_ai_pickup_result($aiShortAddress,$momSms,$momStations);
local_ck(($aiShortValidated['data']['station_address']??'')==='罗平县客运北站客车进站口对面圆通速递妈妈驿站','validator replaces truncated AI address with fuller local evidence');

local_ck(normalize_new_station_name('兔喜生活+')==='兔喜生活','new station name removes decorative trailing plus');
local_ck(normalize_new_station_name('兔喜快递超市代收点')==='兔喜快递超市','new station name removes redundant generic suffix only');
local_ck(normalize_new_station_address('通达小区55号（原火车站代收点）曲靖罗平火车站店')==='通达小区55号 曲靖罗平火车站店','new station address removes parenthesized old-name note but keeps useful location');
local_ck(normalize_new_station_address('幸福路12号（东门旁）')==='幸福路12号（东门旁）','new station address keeps useful landmark note');
local_ck(normalize_new_station_address('罗平县客运北站客车进站口对面圆通速递妈妈驿站')==='罗平县客运北站客车进站口对面圆通速递妈妈驿站','new station address preserves full useful address');
$newDisplay=normalize_new_station_display(['station_name'=>'兔喜生活+','station_address'=>'通达小区55号（原火车站代收点）曲靖罗平火车站店','matched_station_id'=>null]);
local_ck(($newDisplay['station_name']??'')==='兔喜生活'&&($newDisplay['station_address']??'')==='通达小区55号 曲靖罗平火车站店','new unmatched station gets normalized display fields');
$existingDisplay=normalize_new_station_display(['station_name'=>'兔喜生活+','station_address'=>'通达小区55号（原火车站代收点）曲靖罗平火车站店','matched_station_id'=>39]);
local_ck(($existingDisplay['station_name']??'')==='兔喜生活+','matched station keeps stored display identity');

$spec=pickup_recognition_standard();
local_ck(str_contains($spec,'宁可漏识别，也不要错识别'),'shared standard is conservative');
local_ck(str_contains($spec,'同一个小区、社区、道路或街道内，同一品牌'),'shared standard defines station reuse');
local_ck(str_contains(build_pickup_prompt($sms,'2026-07-24 18:47:42',$stations),$spec),'text prompt embeds shared standard');
local_ck(str_contains(build_image_pickup_prompt($stations),$spec),'image prompt embeds shared standard');
local_ck(str_contains(build_image_pickup_prompt($stations),'同一视觉区块'),'image prompt prevents cross-item field mixing');

exit($fail?1:0);
