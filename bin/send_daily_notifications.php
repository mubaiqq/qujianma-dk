<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/push.php';
$pdo=db();
$rows=$pdo->query("SELECT np.user_id,(SELECT COUNT(*) FROM parcels p WHERE p.user_id=np.user_id AND p.status='pending') pending_count FROM notification_preferences np WHERE np.daily_enabled=1 AND np.daily_time<=CURTIME() AND (np.last_daily_sent_date IS NULL OR np.last_daily_sent_date<CURDATE()) AND EXISTS(SELECT 1 FROM push_subscriptions ps WHERE ps.user_id=np.user_id)")->fetchAll();
if($rows)error_log('daily push scan '.date('c').' eligible='.count($rows));
foreach($rows as $row){$uid=(int)$row['user_id'];$total=(int)$row['pending_count'];if($row['pending_count']<1)continue;try{$result=send_daily_pending_notification($uid,$total);error_log('daily push user='.$uid.' pending='.$total.' sent='.($result['sent']??0).' failed='.($result['failed']??0));if(($result['sent']??0)>0)$pdo->prepare('UPDATE notification_preferences SET last_daily_sent_date=CURDATE() WHERE user_id=?')->execute([$uid]);}catch(Throwable $e){error_log('pickup daily push error user '.$uid.': '.$e->getMessage());}}

if(date('H:i')>='18:00'){
    $overdue=$pdo->query("SELECT np.user_id,MAX(TIMESTAMPDIFF(HOUR,p.received_at,NOW())) max_hours FROM notification_preferences np JOIN parcels p ON p.user_id=np.user_id AND p.status='pending' WHERE np.new_pending_enabled=1 AND (np.last_overdue_sent_date IS NULL OR np.last_overdue_sent_date<CURDATE()) AND EXISTS(SELECT 1 FROM push_subscriptions ps WHERE ps.user_id=np.user_id) GROUP BY np.user_id HAVING max_hours>=24")->fetchAll();
    if($overdue)error_log('overdue push scan '.date('c').' eligible='.count($overdue));
    foreach($overdue as $row){$uid=(int)$row['user_id'];$hours=(int)$row['max_hours'];try{$result=send_overdue_pending_notification($uid,$hours);error_log('overdue push user='.$uid.' hours='.$hours.' sent='.($result['sent']??0).' failed='.($result['failed']??0));if(($result['sent']??0)>0)$pdo->prepare('UPDATE notification_preferences SET last_overdue_sent_date=CURDATE() WHERE user_id=?')->execute([$uid]);}catch(Throwable $e){error_log('pickup overdue push error user '.$uid.': '.$e->getMessage());}}
}
