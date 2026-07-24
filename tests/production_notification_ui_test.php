<?php
declare(strict_types=1);
$r=dirname(__DIR__);$html=file_get_contents($r.'/index.php')?:'';$js=file_get_contents($r.'/assets/js/app.js')?:'';$css=file_get_contents($r.'/assets/css/app.css')?:'';
function ck(bool $v,string $n):void{if(!$v){fwrite(STDERR,"FAIL $n\n");exit(1);}echo "PASS $n\n";}
ck(str_contains($html,'id="testNotificationButton"'),'top test button remains');
ck(str_contains($html,'请在系统提示中选择“允许”'),'permission guidance is explicit');
ck(str_contains($html,'轻量运行')&&str_contains($html,'尽量不要划掉后台'),'lightweight background guidance is visible');
ck(str_contains($html,'name="new_pending_enabled"'),'new pending reminder toggle exists');
ck(str_contains($html,'name="daily_enabled"'),'daily reminder toggle exists');
ck(str_contains($html,'name="daily_time"'),'daily reminder time control exists');
ck(str_contains($html,'id="saveNotificationSettings"'),'settings have explicit save button');
ck(str_contains($js,'pushManager.subscribe'),'frontend creates real Push subscription');
ck(str_contains($js,"'/api/notifications.php'"),'frontend uses notification preferences API');
ck(str_contains($js,"action:'save_preferences'"),'frontend saves reminder preferences');
ck(str_contains($js,"action:'unsubscribe'"),'frontend can disable this device');
ck(str_contains($css,'.subscription-toggle'),'subscription toggles are styled');
echo "Production notification UI contracts passed\n";
