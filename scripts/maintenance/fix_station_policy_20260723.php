<?php
declare(strict_types=1);
require __DIR__ . '/../../includes/ai_recognition.php';

$pdo=db();
$userId=1;
$messageId=4;
$pdo->beginTransaction();
try{
    $stmt=$pdo->prepare('SELECT raw_message,ai_result_json FROM incoming_messages WHERE id=? AND user_id=? FOR UPDATE');
    $stmt->execute([$messageId,$userId]);
    $message=$stmt->fetch();
    if(!$message)throw new RuntimeException('目标短信不存在');
    $stationName=leading_station_name((string)$message['raw_message']);
    if($stationName!=='兔喜生活')throw new RuntimeException('短信开头名称不符合预期，停止修复');
    $result=json_decode((string)$message['ai_result_json'],true,32,JSON_THROW_ON_ERROR);
    $result['station_name']=$stationName;
    $result['matched_station_id']=null;
    $result['courier_name']=detected_courier_name((string)$message['raw_message'],(string)($result['courier_name']??''));

    $old=$pdo->prepare('SELECT station_id FROM parcels WHERE message_id=? AND user_id=? LIMIT 1');
    $old->execute([$messageId,$userId]);
    $oldStationId=(int)$old->fetchColumn();

    $norm=mb_strtolower((string)preg_replace('/[\s　]+/u','',$stationName));
    $pdo->prepare("INSERT INTO stations(user_id,name,normalized_name,address,use_count,last_used_at) VALUES(?,?,?,?,0,NULL) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id),name=VALUES(name),address=IF(VALUES(address)<>'',VALUES(address),address)")
        ->execute([$userId,$stationName,$norm,(string)($result['station_address']??'')]);
    $newStationId=(int)$pdo->lastInsertId();
    $result['matched_station_id']=$newStationId;

    $pdo->prepare('UPDATE parcels SET station_id=?,courier_name=? WHERE message_id=? AND user_id=?')
        ->execute([$newStationId,$result['courier_name'],$messageId,$userId]);
    $json=json_encode($result,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    $pdo->prepare('UPDATE incoming_messages SET ai_result_json=?,parse_result_json=? WHERE id=? AND user_id=?')
        ->execute([$json,$json,$messageId,$userId]);

    $all=$pdo->prepare('SELECT m.id,m.raw_message,m.ai_result_json FROM incoming_messages m WHERE m.user_id=? FOR UPDATE');
    $all->execute([$userId]);
    foreach($all->fetchAll() as $row){
        $existing=json_decode((string)$row['ai_result_json'],true);
        $courier=detected_courier_name((string)$row['raw_message'],(string)($existing['courier_name']??''));
        if($courier==='')continue;
        $pdo->prepare('UPDATE parcels SET courier_name=? WHERE message_id=? AND user_id=?')->execute([$courier,$row['id'],$userId]);
        if(is_array($existing)){
            $existing['courier_name']=$courier;
            $existingJson=json_encode($existing,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
            $pdo->prepare('UPDATE incoming_messages SET ai_result_json=?,parse_result_json=? WHERE id=? AND user_id=?')->execute([$existingJson,$existingJson,$row['id'],$userId]);
        }
    }
    $pdo->prepare('UPDATE stations s SET use_count=(SELECT COUNT(*) FROM parcels p WHERE p.station_id=s.id),last_used_at=(SELECT MAX(p.received_at) FROM parcels p WHERE p.station_id=s.id) WHERE s.user_id=?')
        ->execute([$userId]);
    if($oldStationId>0&&$oldStationId!==$newStationId){
        $pdo->prepare('DELETE FROM stations WHERE id=? AND user_id=? AND NOT EXISTS(SELECT 1 FROM parcels WHERE station_id=?)')
            ->execute([$oldStationId,$userId,$oldStationId]);
    }
    $pdo->commit();
    echo json_encode(['message_id'=>$messageId,'old_station_id'=>$oldStationId,'new_station_id'=>$newStationId,'station_name'=>$stationName],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),"\n";
}catch(Throwable $e){
    if($pdo->inTransaction())$pdo->rollBack();
    throw $e;
}
