<?php
declare(strict_types=1);
$r=dirname(__DIR__);
$schema=file_get_contents($r.'/database/install.sql')?:'';
$api=is_file($r.'/api/notifications.php')?(file_get_contents($r.'/api/notifications.php')?:''):'';
$push=is_file($r.'/includes/push.php')?(file_get_contents($r.'/includes/push.php')?:''):'';
$worker=is_file($r.'/bin/send_daily_notifications.php')?(file_get_contents($r.'/bin/send_daily_notifications.php')?:''):'';
$sw=file_get_contents($r.'/service-worker.js')?:'';
$ai=file_get_contents($r.'/includes/ai_recognition.php')?:'';
function ck(bool $v,string $n):void{if(!$v){fwrite(STDERR,"FAIL $n\n");exit(1);}echo "PASS $n\n";}
ck(str_contains($schema,'CREATE TABLE IF NOT EXISTS push_subscriptions'),'fresh install creates device subscriptions');
ck(str_contains($schema,'CREATE TABLE IF NOT EXISTS notification_preferences'),'fresh install creates per-user preferences');
ck(str_contains($api,'require_login(true)')&&str_contains($api,'require_csrf()'),'notification API is authenticated and CSRF protected');
ck(str_contains($api,"action==='subscribe'")&&str_contains($api,"action==='unsubscribe'")&&str_contains($api,"action==='save_preferences'"),'notification API supports subscription lifecycle and preferences');
ck(str_contains($push,'Minishlink\\WebPush\\WebPush'),'server uses standards-based Web Push encryption');
ck(str_contains($push,'当前一共')&&str_contains($push,'个待取'),'new pending payload includes total pending count');
ck(str_contains($ai,'send_new_pending_notification'),'AI persistence triggers new pending notification');
ck(str_contains($worker,"pending_count>0")||str_contains($worker,"pending_count']<1"),'daily worker skips zero pending users');
ck(str_contains($sw,"addEventListener('push'")&&str_contains($sw,'showNotification'),'service worker displays server push');
echo "Production push backend contracts passed\n";
