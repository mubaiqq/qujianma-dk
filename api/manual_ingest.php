<?php
declare(strict_types=1);

require_once __DIR__.'/../includes/app.php';
require_once __DIR__.'/../includes/auth.php';
require_once __DIR__.'/../includes/sms_parser.php';
require_once __DIR__.'/../includes/ai_recognition.php';

require_login(true);
if(($_SERVER['REQUEST_METHOD']??'')!=='POST')json_response(['code'=>1,'message'=>'仅支持POST'],405);
require_csrf();
$data=request_json();
$message=trim((string)($data['message']??''));
if($message==='')json_response(['code'=>1,'message'=>'请粘贴短信内容'],422);
if(mb_strlen($message)>4000)json_response(['code'=>1,'message'=>'短信正文不能超过4000字'],413);

$userId=current_user_id();
$receivedAt=date('Y-m-d H:i:s');
$normalized=normalize_sms_text($message);
$fingerprint=hash('sha256',"manual\n".$normalized);
$pdo=db();

try{
    $pdo->beginTransaction();
    $check=$pdo->prepare('SELECT id,ai_status FROM incoming_messages WHERE user_id=? AND request_fingerprint=?');
    $check->execute([$userId,$fingerprint]);
    $existing=$check->fetch();
    if($existing){
        $pdo->commit();
        json_response(['code'=>0,'status'=>'duplicate','message'=>'这条短信已经手动添加过','data'=>['message_id'=>(int)$existing['id'],'ai_status'=>$existing['ai_status']]]);
    }
    $stmt=$pdo->prepare("INSERT INTO incoming_messages(user_id,sender,raw_sender,raw_message,received_at,request_fingerprint,parse_status,ai_status,client_ip) VALUES(?,'','','',?,?,'needs_review','pending',?)");
    $stmt->execute([$userId,$receivedAt,$fingerprint,(string)($_SERVER['REMOTE_ADDR']??'')]);
    $messageId=(int)$pdo->lastInsertId();
    $pdo->prepare('UPDATE incoming_messages SET raw_message=? WHERE id=? AND user_id=?')->execute([$message,$messageId,$userId]);
    $pdo->commit();
}catch(Throwable $error){
    if($pdo->inTransaction())$pdo->rollBack();
    error_log('pickup manual source save error: '.$error->getMessage());
    json_response(['code'=>1,'message'=>'短信原文保存失败'],500);
}

$result=process_message_with_ai($messageId,$userId);
if($result['status']==='failed')json_response(['code'=>1,'message'=>'短信已保存，但AI识别失败：'.($result['error']??'未知错误'),'data'=>['message_id'=>$messageId]],422);
if($result['status']==='no_config')json_response(['code'=>1,'message'=>'短信已保存，请先配置并启用大模型','data'=>['message_id'=>$messageId]],422);
if($result['status']==='not_pickup')json_response(['code'=>1,'message'=>'短信已保存，但AI判断不是取件短信','data'=>['message_id'=>$messageId]],422);
json_response(['code'=>0,'status'=>'created','message'=>'添加成功','data'=>['message_id'=>$messageId,'codes'=>$result['codes']??[]]]);
