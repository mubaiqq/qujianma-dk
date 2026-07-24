<?php
declare(strict_types=1);
require __DIR__.'/../includes/ai_recognition.php';

$fail=0;
function fb_ck(bool $ok,string $name):void{global $fail;echo($ok?'PASS ':'FAIL ').$name."\n";if(!$ok)$fail++;}

$pdo=db();
$username='fallback_'.bin2hex(random_bytes(4));
$password=password_hash('Fallback-test-123',PASSWORD_DEFAULT);
$pdo->prepare('INSERT INTO users(username,password_hash) VALUES(?,?)')->execute([$username,$password]);
$userId=(int)$pdo->lastInsertId();
$messageId=0;
try{
    $raw='【兔喜生活】您的极兔速递包裹已到达火车站店，取件地址：通达小区55号，取件码3-4-400946';
    $fingerprint=hash('sha256','fallback-test-'.$username);
    $pdo->prepare("INSERT INTO incoming_messages(user_id,sender,raw_sender,raw_message,received_at,request_fingerprint,parse_status,ai_status) VALUES(?,'测试','测试',?,NOW(),?,'needs_review','pending')")->execute([$userId,$raw,$fingerprint]);
    $messageId=(int)$pdo->lastInsertId();
    $result=process_message_with_ai($messageId,$userId);
    fb_ck(($result['status']??'')==='created','no AI configuration falls back to local recognition');
    fb_ck(($result['recognition_source']??'')==='local','fallback reports local source');
    fb_ck(($result['codes']??[])===['3-4-400946'],'fallback stores local pickup code');
    $q=$pdo->prepare('SELECT ai_status,ai_model,ai_error,parse_status FROM incoming_messages WHERE id=?');$q->execute([$messageId]);$message=$q->fetch(PDO::FETCH_ASSOC);
    fb_ck(($message['ai_status']??'')==='success','fallback persists successful status');
    fb_ck(($message['ai_model']??'')==='local-rule-v1','fallback records local engine model');
    fb_ck(str_contains((string)($message['ai_error']??''),'未配置AI'),'fallback records reason without treating result as failure');
    $q=$pdo->prepare('SELECT pickup_code,needs_review FROM parcels WHERE message_id=?');$q->execute([$messageId]);$parcel=$q->fetch(PDO::FETCH_ASSOC);
    fb_ck(($parcel['pickup_code']??'')==='3-4-400946','fallback creates parcel');
}finally{
    $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$userId]);
}
exit($fail?1:0);
