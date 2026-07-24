<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/app.php';
require_once __DIR__.'/../includes/auth.php';
require_login(true);
$uid=current_user_id();$pdo=db();
function station_rows(int $uid):array{$s=db()->prepare("SELECT s.id,s.name,s.address,s.courier_names,s.is_manual,s.use_count,s.last_used_at,s.created_at,COUNT(p.id) parcel_count,SUM(CASE WHEN p.status='pending' THEN 1 ELSE 0 END) pending_count FROM stations s LEFT JOIN parcels p ON p.station_id=s.id AND p.user_id=s.user_id WHERE s.user_id=? GROUP BY s.id,s.name,s.address,s.courier_names,s.is_manual,s.use_count,s.last_used_at,s.created_at ORDER BY s.is_manual DESC,COALESCE(s.last_used_at,s.created_at) DESC,s.id DESC");$s->execute([$uid]);return $s->fetchAll();}
if($_SERVER['REQUEST_METHOD']==='GET')json_response(['code'=>0,'data'=>station_rows($uid)]);
if($_SERVER['REQUEST_METHOD']!=='POST')json_response(['code'=>1,'message'=>'仅支持GET或POST'],405);
require_csrf();$data=request_json();$action=(string)($data['action']??'');
if($action==='save'){
 $id=(int)($data['id']??0);$name=trim((string)($data['name']??''));$address=trim((string)($data['address']??''));$couriers=trim((string)($data['courier_names']??''));
 $name=mb_substr($name,0,120);$address=mb_substr($address,0,255);$couriers=mb_substr((string)preg_replace('/\s*[,，、]+\s*/u',',',$couriers),0,255);
 if($name===''||$address==='')json_response(['code'=>1,'message'=>'请填写驿站名称和地址'],422);
 $norm=mb_strtolower((string)preg_replace('/[\s　]+/u','',$name));
 try{
  if($id){$s=$pdo->prepare('UPDATE stations SET name=?,normalized_name=?,address=?,courier_names=?,is_manual=1 WHERE id=? AND user_id=?');$s->execute([$name,$norm,$address,$couriers,$id,$uid]);if($s->rowCount()===0){$exists=$pdo->prepare('SELECT id FROM stations WHERE id=? AND user_id=?');$exists->execute([$id,$uid]);if(!$exists->fetchColumn())json_response(['code'=>1,'message'=>'驿站不存在'],404);}}
  else{$pdo->prepare('INSERT INTO stations(user_id,name,normalized_name,address,courier_names,is_manual,use_count,last_used_at) VALUES(?,?,?,?,?,1,0,NULL)')->execute([$uid,$name,$norm,$address,$couriers]);}
 }catch(PDOException $e){if((string)$e->getCode()==='23000')json_response(['code'=>1,'message'=>'已存在同名驿站'],409);throw $e;}
 json_response(['code'=>0,'message'=>'保存成功','data'=>station_rows($uid)]);
}
if($action==='delete'){
 $id=(int)($data['id']??0);if($id<1)json_response(['code'=>1,'message'=>'驿站参数错误'],422);
 $check=$pdo->prepare("SELECT s.id,(SELECT COUNT(*) FROM parcels p WHERE p.station_id=s.id AND p.user_id=s.user_id AND p.status='pending') pending_count FROM stations s WHERE s.id=? AND s.user_id=?");$check->execute([$id,$uid]);$station=$check->fetch();
 if(!$station)json_response(['code'=>1,'message'=>'驿站不存在'],404);
 if((int)$station['pending_count']>0)json_response(['code'=>1,'message'=>'该驿站还有未取件，暂时不能删除'],409);
 $pdo->prepare('DELETE FROM stations WHERE id=? AND user_id=?')->execute([$id,$uid]);
 json_response(['code'=>0,'message'=>'驿站已删除','data'=>station_rows($uid)]);
}
json_response(['code'=>1,'message'=>'未知操作'],400);
