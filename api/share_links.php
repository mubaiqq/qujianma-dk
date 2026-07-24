<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_login(true);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') json_response(['code'=>1,'message'=>'仅支持POST'],405);
require_csrf();
$data=request_json();$action=(string)($data['action']??'');$uid=current_user_id();$pdo=db();
function share_url(string $token): string { return rtrim(APP_BASE_URL,'/').'/share.php?t='.rawurlencode($token); }
function active_share_for_user(int $uid): ?array {
    $s=db()->prepare("SELECT l.id,l.expires_at,l.token_ciphertext,COUNT(p.id) pending_count FROM share_links l LEFT JOIN share_link_parcels sp ON sp.share_id=l.id LEFT JOIN parcels p ON p.id=sp.parcel_id AND p.status='pending' WHERE l.user_id=? AND l.revoked_at IS NULL AND l.expires_at>NOW() GROUP BY l.id,l.expires_at,l.token_ciphertext ORDER BY l.id DESC LIMIT 1");
    $s->execute([$uid]);$r=$s->fetch();return $r?:null;
}
function share_payload(array $r): array {
    $token=decrypt_secret((string)($r['token_ciphertext']??''));
    return ['active'=>$token!=='' && (int)($r['pending_count']??0)>0,'url'=>$token!==''?share_url($token):'','expires_at'=>$r['expires_at']??null,'pending_count'=>(int)($r['pending_count']??0)];
}
if($action==='create'){
    $pdo->prepare('UPDATE share_links SET revoked_at=NOW() WHERE user_id=? AND revoked_at IS NULL')->execute([$uid]);
    $parcels=$pdo->prepare("SELECT id FROM parcels WHERE user_id=? AND status='pending' ORDER BY received_at DESC,id DESC");$parcels->execute([$uid]);$ids=array_map('intval',array_column($parcels->fetchAll(),'id'));
    if(!$ids) json_response(['code'=>1,'message'=>'当前没有待取件可分享'],422);
    $token=bin2hex(random_bytes(32));$hash=hash('sha256',$token);$cipher=encrypt_secret($token);
    $pdo->beginTransaction();try{
        $pdo->prepare("INSERT INTO share_links(user_id,token_hash,token_ciphertext,expires_at) VALUES(?,?,?,DATE_ADD(NOW(), INTERVAL 1 DAY))")->execute([$uid,$hash,$cipher]);
        $shareId=(int)$pdo->lastInsertId();$ins=$pdo->prepare('INSERT INTO share_link_parcels(share_id,parcel_id) VALUES(?,?)');
        foreach($ids as $id)$ins->execute([$shareId,$id]);
        $pdo->commit();
        json_response(['code'=>0,'message'=>'分享链接已生成','data'=>['url'=>share_url($token),'expires_at'=>date('Y-m-d H:i:s',time()+86400),'active'=>true,'pending_count'=>count($ids)]]);
    }catch(Throwable $e){$pdo->rollBack();throw $e;}
}
if($action==='status'){
    $r=active_share_for_user($uid);json_response(['code'=>0,'data'=>$r?share_payload($r):['active'=>false,'url'=>'','expires_at'=>null,'pending_count'=>0]]);
}
if($action==='cancel'){
    $pdo->prepare('UPDATE share_links SET revoked_at=NOW() WHERE user_id=? AND revoked_at IS NULL')->execute([$uid]);
    json_response(['code'=>0,'message'=>'已关闭分享链接']);
}
json_response(['code'=>1,'message'=>'未知操作'],400);
