<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/app.php';
require_once __DIR__ . '/ai_client.php';
require_once __DIR__ . '/push.php';

function active_ai_provider(int $userId): ?array
{
    $stmt=db()->prepare('SELECT * FROM ai_providers WHERE user_id=? AND is_active=1 ORDER BY id DESC LIMIT 1');$stmt->execute([$userId]);$row=$stmt->fetch();
    if(!$row)return null;$row['api_key']=decrypt_secret((string)$row['api_key_ciphertext']);return $row;
}

function recent_user_stations(int $userId,int $limit=20): array
{
    $limit=max(1,min(50,$limit));$stmt=db()->prepare("SELECT s.id,s.name,s.address,s.use_count,s.last_used_at,s.is_manual,COALESCE(NULLIF(s.courier_names,''),COALESCE(GROUP_CONCAT(DISTINCT NULLIF(p.courier_name,'') ORDER BY p.courier_name SEPARATOR ','),'')) courier_names FROM stations s LEFT JOIN parcels p ON p.station_id=s.id AND p.user_id=s.user_id WHERE s.user_id=? GROUP BY s.id,s.name,s.address,s.courier_names,s.is_manual,s.use_count,s.last_used_at,s.created_at ORDER BY s.is_manual DESC,COALESCE(s.last_used_at,s.created_at) DESC LIMIT {$limit}");$stmt->execute([$userId]);return $stmt->fetchAll();
}

function persist_ai_recognition(int $messageId,int $userId,array $provider,array $result): array
{
    $pdo=db();$rawMessage=(string)$pdo->query('SELECT raw_message FROM incoming_messages WHERE id='.(int)$messageId)->fetchColumn();$knownStations=recent_user_stations($userId,50);$valid=validate_ai_pickup_result($result,$rawMessage,$knownStations);
    if(!$valid['ok'])throw new RuntimeException((string)$valid['error']);
    if(!$valid['is_pickup_message']){
        $pdo->prepare("UPDATE incoming_messages SET ai_status='not_pickup',parse_status='ignored',ai_provider_id=?,ai_model=?,ai_result_json=?,ai_error='',ai_processed_at=NOW(),ai_attempts=ai_attempts+1 WHERE id=? AND user_id=?")->execute([$provider['id'],$provider['model_name'],json_encode($result,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),$messageId,$userId]);
        return ['status'=>'not_pickup','codes'=>[]];
    }
    $data=$valid['data'];
    $data=normalize_new_station_display($data);
    $pdo->beginTransaction();
    try{
        $stationId=null;
        if($data['matched_station_id']){$s=$pdo->prepare('SELECT id,name,address FROM stations WHERE id=? AND user_id=?');$s->execute([$data['matched_station_id'],$userId]);$station=$s->fetch();if($station)$stationId=(int)$station['id'];}
        if(!$stationId){$name=$data['station_name']!==''?$data['station_name']:($data['station_address']!==''?$data['station_address']:'未识别驿站');$norm=mb_strtolower((string)preg_replace('/[\s　]+/u','',$name));$pdo->prepare('INSERT INTO stations(user_id,name,normalized_name,address,use_count,last_used_at) VALUES(?,?,?,?,0,NULL) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id),name=VALUES(name),address=IF(VALUES(address)<>\'\',VALUES(address),address)')->execute([$userId,$name,$norm,$data['station_address']]);$stationId=(int)$pdo->lastInsertId();}
        $st=$pdo->prepare('INSERT IGNORE INTO parcels(user_id,message_id,station_id,pickup_code,courier_name,pickup_time_text,status,needs_review,received_at) SELECT user_id,id,?,?,?,?,\'pending\',0,received_at FROM incoming_messages WHERE id=? AND user_id=?');
        $created=0;foreach($data['pickup_codes'] as $code){$st->execute([$stationId,$code,$data['courier_name'],$data['pickup_time'],$messageId,$userId]);$created+=$st->rowCount();}
        $pdo->prepare('UPDATE stations SET use_count=use_count+?,last_used_at=(SELECT received_at FROM incoming_messages WHERE id=?) WHERE id=? AND user_id=?')->execute([max(1,$created),$messageId,$stationId,$userId]);
        $pdo->prepare("UPDATE incoming_messages SET ai_status='success',parse_status='parsed',ai_provider_id=?,ai_model=?,ai_result_json=?,parse_result_json=?,ai_error='',ai_processed_at=NOW(),ai_attempts=ai_attempts+1 WHERE id=? AND user_id=?")->execute([$provider['id'],$provider['model_name'],json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),$messageId,$userId]);
        $pdo->commit();send_new_pending_notification($userId,$created);return ['status'=>'created','codes'=>$data['pickup_codes'],'station_id'=>$stationId];
    }catch(Throwable $e){$pdo->rollBack();throw $e;}
}

function process_with_local_fallback(int $messageId,int $userId,string $reason,?array $failedProvider=null): array
{
    $pdo=db();$st=$pdo->prepare('SELECT raw_message,received_at FROM incoming_messages WHERE id=? AND user_id=?');$st->execute([$messageId,$userId]);$message=$st->fetch();if(!$message)throw new RuntimeException('短信不存在');
    $local=build_local_pickup_result((string)$message['raw_message'],(string)$message['received_at'],recent_user_stations($userId));
    if(!$local['is_pickup_message']){
        $status=$failedProvider?'failed':'no_config';
        $pdo->prepare("UPDATE incoming_messages SET ai_status=?,parse_status='needs_review',ai_provider_id=?,ai_model='local-rule-v1',ai_result_json=?,ai_error=?,ai_processed_at=NOW(),ai_attempts=ai_attempts+1 WHERE id=? AND user_id=?")->execute([$status,$failedProvider['id']??null,json_encode($local,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),mb_substr($reason,0,500),$messageId,$userId]);
        return ['status'=>$status,'codes'=>[],'error'=>$reason,'recognition_source'=>'local'];
    }
    $localProvider=['id'=>null,'model_name'=>'local-rule-v1'];
    $result=persist_ai_recognition($messageId,$userId,$localProvider,$local);
    $pdo->prepare("UPDATE incoming_messages SET ai_provider_id=?,ai_model='local-rule-v1',ai_error=? WHERE id=? AND user_id=?")->execute([$failedProvider['id']??null,mb_substr($reason,0,500),$messageId,$userId]);
    $result['recognition_source']='local';$result['fallback_reason']=$reason;
    return $result;
}

function process_message_with_ai(int $messageId,int $userId): array
{
    $provider=active_ai_provider($userId);$pdo=db();
    if(!$provider)return process_with_local_fallback($messageId,$userId,'未配置AI，已使用本地规则识别');
    $st=$pdo->prepare('SELECT raw_message,received_at FROM incoming_messages WHERE id=? AND user_id=?');$st->execute([$messageId,$userId]);$message=$st->fetch();if(!$message)throw new RuntimeException('短信不存在');
    try{$result=recognize_pickup_with_ai($provider['base_url'],$provider['api_key'],$provider['model_name'],$message['raw_message'],$message['received_at'],recent_user_stations($userId));$saved=persist_ai_recognition($messageId,$userId,$provider,$result);$saved['recognition_source']='ai';return $saved;}
    catch(PDOException $e){throw $e;}
    catch(Throwable $e){
        try{return process_with_local_fallback($messageId,$userId,'AI不可用：'.$e->getMessage().'；已尝试本地规则识别',$provider);}
        catch(Throwable $fallbackError){$error=$e->getMessage().'；本地识别失败：'.$fallbackError->getMessage();$pdo->prepare("UPDATE incoming_messages SET ai_status='failed',ai_provider_id=?,ai_model=?,ai_error=?,ai_processed_at=NOW(),ai_attempts=ai_attempts+1 WHERE id=? AND user_id=?")->execute([$provider['id'],$provider['model_name'],mb_substr($error,0,500),$messageId,$userId]);return ['status'=>'failed','codes'=>[],'error'=>$error,'recognition_source'=>'none'];}
    }
}
