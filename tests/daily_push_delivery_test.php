<?php
declare(strict_types=1);
$r=dirname(__DIR__);$cron=file_get_contents($r.'/deploy/express-pickup-notifications.cron')?:'';$api=file_get_contents($r.'/api/notifications.php')?:'';$js=file_get_contents($r.'/assets/js/app.js')?:'';$worker=file_get_contents($r.'/bin/send_daily_notifications.php')?:'';
function ck(bool $v,string $m):void{if(!$v){fwrite(STDERR,"FAIL $m\n");exit(1);}echo "PASS $m\n";}
ck(str_contains($cron,'data/express-pickup-daily-push.lock'),'cron uses a project-owned lock path');
ck(str_contains($api,"action==='test_push'"),'notification API supports a real server push test');
ck(str_contains($api,'send_push_to_user($uid'),'server test targets current user only');
ck(str_contains($api,"'sent'"),'server test reports delivery count');
ck(str_contains($js,"action:'test_push'"),'test button requests real server push');
ck(!str_contains($js,"registration.showNotification('取件助手测试消息'"),'test button no longer reports local-only notification as success');
ck(str_contains($worker,"error_log('daily push user='"),'daily worker records per-user delivery result');
echo "Daily push delivery contracts passed\n";
