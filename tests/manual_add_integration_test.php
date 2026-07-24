<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/app.php';
require_once __DIR__.'/../includes/auth.php';

function check_manual(bool $ok,string $name):void{if(!$ok){fwrite(STDERR,"FAIL {$name}\n");exit(1);}echo "PASS {$name}\n";}
function post_manual(string $url,array $payload,string $cookie='',string $csrf=''):array{
    $parts=['curl','--noproxy','*','-sS'];
    if($cookie!==''){$parts[]='-b';$parts[]=$cookie;$parts[]='-c';$parts[]=$cookie;}
    else{$parts[]='-c';$parts[]='/tmp/manual-add-cookie';}
    $parts[]='-X';$parts[]='POST';$parts[]=$url;$parts[]='-H';$parts[]='Content-Type: application/json';
    if($csrf!==''){$parts[]='-H';$parts[]='X-CSRF-Token: '.$csrf;}
    $parts[]='--data-binary';$parts[]=json_encode($payload,JSON_UNESCAPED_UNICODE);
    return json_decode((string)shell_exec(implode(' ',array_map('escapeshellarg',$parts))),true)?:[];
}

$suffix=bin2hex(random_bytes(4));$username='manual_'.$suffix;$password='Manual_'.$suffix;$cookie='/tmp/manual-add-cookie';@unlink($cookie);$userId=0;
try{
    $registered=post_manual('https://pickup.mubaiyun.xyz/api/account.php',['action'=>'register','username'=>$username,'password'=>$password,'confirm_password'=>$password]);
    check_manual(($registered['code']??1)===0,'temporary user registered');
    $stmt=db()->prepare('SELECT id FROM users WHERE username=?');$stmt->execute([$username]);$userId=(int)$stmt->fetchColumn();check_manual($userId>0,'temporary user stored');
    db()->prepare("INSERT INTO ai_providers(user_id,display_name,base_url,api_key_ciphertext,api_key_hint,model_name,is_active,last_test_status,last_test_message,last_tested_at) SELECT ?,CONCAT(display_name,' test'),base_url,api_key_ciphertext,api_key_hint,model_name,1,last_test_status,last_test_message,last_tested_at FROM ai_providers WHERE user_id=1 AND is_active=1 LIMIT 1")->execute([$userId]);
    check_manual((int)db()->query('SELECT COUNT(*) FROM ai_providers WHERE user_id='.$userId.' AND is_active=1')->fetchColumn()===1,'temporary user has active AI');
    $home=(string)shell_exec("curl --noproxy '*' -sS -b ".escapeshellarg($cookie)." https://pickup.mubaiyun.xyz/");
    preg_match('/window\\.PICKUP=\\{csrf:\"([0-9a-f]+)\"/',$home,$m);check_manual(!empty($m[1]),'CSRF obtained');
    $code='T-'.$suffix;
    $sms='【测试驿站】您的京东快递包裹已到测试路1号，请凭'.$code.'取件';
    $created=post_manual('https://pickup.mubaiyun.xyz/api/manual_ingest.php',['message'=>$sms],$cookie,$m[1]);
    check_manual(($created['code']??1)===0&&($created['status']??'')==='created','manual SMS recognized');
    $parcel=db()->prepare('SELECT p.pickup_code,s.name FROM parcels p JOIN stations s ON s.id=p.station_id WHERE p.user_id=?');$parcel->execute([$userId]);$row=$parcel->fetch();
    check_manual(($row['pickup_code']??'')===$code,'manual pickup code stored');
    check_manual(($row['name']??'')==='测试驿站','manual station stored');
    $duplicate=post_manual('https://pickup.mubaiyun.xyz/api/manual_ingest.php',['message'=>$sms],$cookie,$m[1]);
    check_manual(($duplicate['status']??'')==='duplicate','manual duplicate prevented');
    echo "All manual add integration tests passed\n";
}finally{
    if($userId>0)db()->prepare('DELETE FROM users WHERE id=?')->execute([$userId]);
    @unlink($cookie);
}
