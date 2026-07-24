<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_login(true); $userId=current_user_id();
if($_SERVER['REQUEST_METHOD']==='GET'){
 $stmt=db()->prepare('SELECT id,name,token_ciphertext,token_prefix,last_used_at,created_at FROM api_tokens WHERE user_id=? AND revoked_at IS NULL ORDER BY id DESC LIMIT 1');$stmt->execute([$userId]);$row=$stmt->fetch();
 if(!$row)json_response(['code'=>0,'data'=>null]);$token=decrypt_secret($row['token_ciphertext']);unset($row['token_ciphertext']);$row['url']=APP_BASE_URL.'/api/ingest.php?k='.$token;$row['token']=$token;
 json_response(['code'=>0,'data'=>$row]);
}
if($_SERVER['REQUEST_METHOD']!=='POST')json_response(['code'=>1,'message'=>'仅支持GET或POST'],405);require_csrf();$data=request_json();
if(($data['action']??'')!=='regenerate')json_response(['code'=>1,'message'=>'未知操作'],400);
$token=bin2hex(random_bytes(24));$pdo=db();$pdo->beginTransaction();
try{$pdo->prepare('UPDATE api_tokens SET revoked_at=NOW() WHERE user_id=? AND revoked_at IS NULL')->execute([$userId]);$pdo->prepare('INSERT INTO api_tokens(user_id,name,token_hash,token_ciphertext,token_prefix) VALUES(?,?,?,?,?)')->execute([$userId,'我的 iPhone',hash('sha256',$token),encrypt_secret($token),substr($token,0,8)]);$pdo->commit();json_response(['code'=>0,'message'=>'API连接已重新生成','data'=>['url'=>APP_BASE_URL.'/api/ingest.php?k='.$token,'token'=>$token]]);}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();json_response(['code'=>1,'message'=>'重新生成失败'],500);}
