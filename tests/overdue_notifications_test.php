<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$install=file_get_contents($root.'/database/install.sql')?:'';
$migration=file_get_contents($root.'/database/migrate_notifications.sql')?:'';
$push=file_get_contents($root.'/includes/push.php')?:'';
$worker=file_get_contents($root.'/bin/send_daily_notifications.php')?:'';
function ck(bool $ok,string $name):void{if(!$ok){fwrite(STDERR,"FAIL {$name}\n");exit(1);}echo "PASS {$name}\n";}
ck(str_contains($install,'last_overdue_sent_date DATE NULL'),'fresh install tracks daily overdue reminder idempotency');
ck(str_contains($migration,'last_overdue_sent_date'),'migration adds overdue reminder idempotency column');
ck(str_contains($push,'function send_overdue_pending_notification'),'push helper supports overdue package reminder');
ck(str_contains($push,'24小时')&&str_contains($push,'48小时')&&str_contains($push,'3天'),'overdue helper has 24h/48h/3d wording');
ck(str_contains($worker,"date('H:i')>='18:00'"),'worker only checks overdue reminders after 18:00');
ck(str_contains($worker,'MAX(TIMESTAMPDIFF(HOUR,p.received_at,NOW())) max_hours'),'worker prioritizes the oldest pending parcel');
ck(str_contains($worker,'HAVING max_hours>=24'),'worker only reminds users with parcels over 24h');
ck(str_contains($worker,'last_overdue_sent_date<CURDATE()'),'worker sends overdue reminder at most once per day');
ck(str_contains($worker,'send_overdue_pending_notification'),'worker sends overdue notification');
echo "Overdue notification contracts passed\n";
