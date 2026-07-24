<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_login(true);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_response(['code' => 1, 'message' => '仅支持POST'], 405);
require_csrf(); $data=request_json();
if (($data['action'] ?? '') !== 'mark_all_picked') json_response(['code'=>1,'message'=>'未知操作'],400);
$stationId=(int)($data['station_id']??0); if($stationId<1)json_response(['code'=>1,'message'=>'驿站参数错误'],422);
$pdo=db(); $pdo->beginTransaction();
try{
 $nameStmt=$pdo->prepare('SELECT name FROM stations WHERE id=? AND user_id=?');$nameStmt->execute([$stationId,current_user_id()]);$name=$nameStmt->fetchColumn();
 if($name===false)throw new RuntimeException('驿站不存在');
 $stmt=$pdo->prepare("UPDATE parcels SET status='picked_up',picked_up_at=NOW() WHERE user_id=? AND station_id=? AND status='pending'");$stmt->execute([current_user_id(),$stationId]);$count=$stmt->rowCount();$pdo->commit();
 json_response(['code'=>0,'message'=>'已全部取出','data'=>['station'=>$name,'count'=>$count]]);
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();json_response(['code'=>1,'message'=>$e->getMessage()],404);}
