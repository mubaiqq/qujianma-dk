<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/app.php';
require_once __DIR__ . '/../includes/api_auth.php';
require_once __DIR__ . '/../includes/sms_parser.php';
require_once __DIR__ . '/../includes/ai_recognition.php';

function is_duplicate_key(Throwable $error): bool
{
    return $error instanceof PDOException && (string)$error->getCode()==='23000' && str_contains($error->getMessage(),'uq_message_fingerprint');
}

$method=(string)($_SERVER['REQUEST_METHOD']??'');if(!in_array($method,['GET','POST'],true)){header('Allow: GET, POST');json_response(['code'=>1,'status'=>'method_not_allowed','message'=>'仅支持GET或POST提交短信'],405);}
$apiUser=require_api_user();$userId=(int)$apiUser['user_id'];$rawBody=file_get_contents('php://input')?:'';if(strlen($rawBody)>16384)json_response(['code'=>1,'status'=>'too_large','message'=>'请求内容过长'],413);
$data=[];
if($method==='GET'){$data=array_diff_key($_GET,['k'=>true]);$headerText=trim((string)($_SERVER['HTTP_TXT']??''));if($headerText!==''&&empty($data['txt'])&&empty($data['text'])&&empty($data['message']))$data['txt']=$headerText;}
else{$contentType=strtolower((string)($_SERVER['CONTENT_TYPE']??''));$trimmed=ltrim($rawBody);$looksJson=$trimmed!==''&&in_array($trimmed[0],['{','['],true);if(str_contains($contentType,'json')||$looksJson){try{$decoded=json_decode($rawBody,true,32,JSON_THROW_ON_ERROR);if(is_array($decoded))$data=$decoded;}catch(JsonException){if(str_contains($contentType,'json'))json_response(['code'=>1,'status'=>'invalid_json','message'=>'JSON格式错误'],400);}}if($data===[]&&$_POST!==[])$data=$_POST;if($data===[]&&trim($rawBody)!=='')$data['message']=trim($rawBody);}
$message=trim((string)($data['message']??$data['text']??$data['txt']??$data['sms']??$data['content']??''));$rawSender=trim((string)($data['sender']??$data['from']??$data['phone']??''));$sender=normalize_sender($rawSender);$receivedInput=trim((string)($data['received_at']??$data['date']??''));if($message==='')json_response(['code'=>1,'status'=>'missing_message','message'=>'没有收到短信正文，请传入txt字段'],422);if(mb_strlen($message)>4000)json_response(['code'=>1,'status'=>'too_large','message'=>'短信正文不能超过4000字'],413);
try{$receivedAt=$receivedInput!==''?(new DateTimeImmutable($receivedInput))->format('Y-m-d H:i:s'):date('Y-m-d H:i:s');}catch(Exception){$receivedAt=date('Y-m-d H:i:s');}
$normalized=normalize_sms_text($message);$fingerprintTime=$receivedInput!==''?$receivedAt:substr($receivedAt,0,16);$fingerprint=hash('sha256',$sender."\n".$normalized."\n".$fingerprintTime);$pdo=db();
try{$pdo->beginTransaction();$check=$pdo->prepare('SELECT id,ai_status FROM incoming_messages WHERE user_id=? AND request_fingerprint=?');$check->execute([$userId,$fingerprint]);$existing=$check->fetch();if($existing){$pdo->commit();json_response(['code'=>0,'status'=>'duplicate','message'=>'该短信已接收过','data'=>['message_id'=>(int)$existing['id'],'ai_status'=>$existing['ai_status']]]);}
$stmt=$pdo->prepare("INSERT INTO incoming_messages(user_id,sender,raw_sender,raw_message,received_at,request_fingerprint,parse_status,ai_status,client_ip) VALUES(?,?,?,?,?,?,'needs_review','pending',?)");$stmt->execute([$userId,mb_substr($sender,0,120),mb_substr($rawSender,0,120),$message,$receivedAt,$fingerprint,(string)($_SERVER['REMOTE_ADDR']??'')]);$messageId=(int)$pdo->lastInsertId();$pdo->commit();}
catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();if(is_duplicate_key($error)){$check=$pdo->prepare('SELECT id,ai_status FROM incoming_messages WHERE user_id=? AND request_fingerprint=?');$check->execute([$userId,$fingerprint]);$existing=$check->fetch();if($existing)json_response(['code'=>0,'status'=>'duplicate','message'=>'该短信已接收过','data'=>['message_id'=>(int)$existing['id'],'ai_status'=>$existing['ai_status']]]);}error_log('pickup source save error: '.$error->getMessage());json_response(['code'=>1,'status'=>'storage_error','message'=>'短信原文保存失败'],500);}

$result=process_message_with_ai($messageId,$userId);$messages=['created'=>'AI识别并添加成功','not_pickup'=>'原始短信已保存，AI判断不是取件短信','failed'=>'原始短信已保存，AI识别失败','no_config'=>'原始短信已保存，请先配置大模型'];
json_response(['code'=>0,'status'=>$result['status'],'message'=>$messages[$result['status']]??'原始短信已保存','data'=>['message_id'=>$messageId,'sender'=>$sender,'codes'=>$result['codes']??[],'ai_status'=>$result['status'],'server_received_at'=>date(DATE_ATOM)]]);
