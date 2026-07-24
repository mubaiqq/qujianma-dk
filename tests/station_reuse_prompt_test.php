<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/ai_client.php';
function ck(bool $ok,string $name):void{if(!$ok){fwrite(STDERR,"FAIL {$name}\n");exit(1);}echo "PASS {$name}\n";}
$text=build_pickup_prompt('短信','2026-07-24 00:00:00',[]);
$image=build_image_pickup_prompt([]);
foreach(['text'=>$text,'image'=>$image] as $type=>$prompt){
    ck(str_contains($prompt,'先复用近期驿站再新增'),"$type prompt asks station reuse first");
    ck(str_contains($prompt,'同一个小区、社区、道路或街道内，同一品牌'),"$type prompt reuses same-brand station in same area");
    ck(str_contains($prompt,'门牌号没有明确冲突'),"$type prompt allows address aliases without door conflict");
    ck(str_contains($prompt,'品牌不同、明确门牌号不同、区域不同'),"$type prompt preserves conflict boundary");
}
echo "Station reuse prompt contracts passed\n";
