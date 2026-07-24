<?php
declare(strict_types=1);
require __DIR__ . '/../includes/ai_client.php';

$fail=0; function ck(mixed $a,mixed $e,string $n):void{global $fail;if($a!==$e){$fail++;fwrite(STDERR,"FAIL $n\nExpected ".var_export($e,true)." got ".var_export($a,true)."\n");}else echo "PASS $n\n";}
ck(normalize_openai_base_url('https://api.example.com/v1/'),'https://api.example.com/v1','normalize base');
ck(openai_endpoint('https://api.example.com/v1','models'),'https://api.example.com/v1/models','models endpoint');
ck(openai_endpoint('https://api.example.com/v1','chat/completions'),'https://api.example.com/v1/chat/completions','chat endpoint');
ck(mask_api_key('sk-1234567890abcdef'),'sk-1••••cdef','mask key');
ck(validate_ai_base_url('https://api.example.com/v1'),true,'public HTTPS allowed');
ck(validate_ai_base_url('http://127.0.0.1:9999/v1'),false,'loopback blocked');
ck(validate_ai_base_url('http://192.168.1.5/v1'),false,'private IP blocked');
$json=extract_json_object("```json\n{\"is_pickup_message\":true,\"pickup_codes\":[\"A-1\"]}\n```");
ck($json['pickup_codes'],['A-1'],'fenced JSON extracted');
$valid=validate_ai_pickup_result(['is_pickup_message'=>true,'matched_station_id'=>null,'station_name'=>'妈妈驿站','station_address'=>'小区门口','pickup_codes'=>['B-10-6377'],'courier_name'=>'申通快递','pickup_time'=>'2026-07-23 21:00:00','confidence'=>0.9],'短信：包裹已到小区门口妈妈驿站，凭B-10-6377取货');
ck($valid['ok'],true,'grounded result valid');
$invented=validate_ai_pickup_result(['is_pickup_message'=>true,'pickup_codes'=>['X-999'],'station_name'=>'驿站'],'短信凭B-10-6377取货');
ck($invented['ok'],false,'invented code rejected');
$prompt=build_pickup_prompt('短信正文','2026-07-23 21:00:00',[['id'=>3,'name'=>'妈妈驿站','address'=>'小区门口']]);
ck(str_contains($prompt,'matched_station_id'),true,'prompt fixed schema');
ck(str_contains($prompt,'妈妈驿站'),true,'prompt recent station context');
if($fail)exit(1);echo "All AI client tests passed\n";
