<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$js=file_get_contents($root.'/assets/js/app.js')?:'';
$css=file_get_contents($root.'/assets/css/app.css')?:'';
function ck(bool $ok,string $name):void{if(!$ok){fwrite(STDERR,"FAIL {$name}\n");exit(1);}echo "PASS {$name}\n";}
ck(str_contains($js,'record-time-stack'),'record card uses stacked time block');
ck(str_contains($js,'record-time received'),'received time has dedicated class');
ck(str_contains($js,'record-time picked'),'picked time has dedicated class');
ck(str_contains($js,"x.status==='picked_up'&&x.picked_up_at"),'picked time only renders for picked records');
ck(str_contains($js,'取件 ${esc(fmt(x.picked_up_at))}'),'picked row labels pickup time');
ck(str_contains($js,'收到 ${esc(fmt(x.received_at))}'),'received row labels received time');
ck(str_contains($js,'x.picked_up_at'),'record signature tracks picked time changes');
ck(str_contains($css,'.record-time-stack'),'record time stack styled');
ck(str_contains($css,'.record-time.received'),'received time color is distinct');
ck(str_contains($css,'.record-time.picked'),'picked time color is distinct');
echo "Record dual time contracts passed\n";
