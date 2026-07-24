<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$auth=file_get_contents($root.'/includes/auth.php')?:'';
$index=is_file($root.'/admin/index.php')?(file_get_contents($root.'/admin/index.php')?:''):'';
$detail=is_file($root.'/admin/user.php')?(file_get_contents($root.'/admin/user.php')?:''):'';
$css=is_file($root.'/admin/admin.css')?(file_get_contents($root.'/admin/admin.css')?:''):'';
function ck(bool $ok,string $name):void{if(!$ok){fwrite(STDERR,"FAIL {$name}\n");exit(1);}echo "PASS {$name}\n";}
ck(str_contains($auth,'function require_admin'),'auth exposes admin guard');
ck(str_contains($auth,'current_user_id() === 1'),'admin identity is bound only to user id 1');
ck(str_contains($index,'require_admin()'),'admin dashboard requires admin guard');
ck(str_contains($detail,'require_admin()'),'admin detail requires admin guard');
ck(str_contains($index,'COUNT(*) FROM users'),'dashboard counts all users');
ck(str_contains($index,"COUNT(*) FROM parcels WHERE user_id=u.id"),'dashboard shows per-user parcel counts');
ck(str_contains($index,"status='pending'"),'dashboard shows pending counts');
ck(str_contains($index,'COUNT(*) FROM stations WHERE user_id=u.id'),'dashboard shows station counts');
ck(str_contains($index,'FROM ai_providers WHERE user_id=u.id'),'dashboard reports AI configuration');
ck(str_contains($detail,'WHERE u.id=?'),'detail loads one requested user safely');
ck(str_contains($detail,'COUNT(*) total_parcels'),'detail exposes parcel total');
ck(str_contains($detail,'COUNT(*) total_stations'),'detail exposes station total');
ck(str_contains($detail,'active_ai_count'),'detail exposes active AI state');
ck(str_contains($index,'用户管理')&&str_contains($detail,'用户详情'),'admin pages have clear titles');
$main=file_get_contents($root.'/index.php')?:'';
ck(str_contains($main,"<?php if((int)\$user['id']===1):?>")&&str_contains($main,"location.href='/admin/'"),'main profile exposes admin entry only to user id 1');
ck(str_contains($css,'@media')&&str_contains($css,'.admin-user-list'),'admin UI includes responsive mobile layout');
ck(!str_contains($index,'api_key_ciphertext')&&!str_contains($detail,'api_key_ciphertext'),'admin pages never query secret AI keys');
