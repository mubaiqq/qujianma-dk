<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$install=file_get_contents($root.'/database/install.sql')?:'';
$migration=$root.'/database/migrate_share_links.sql';
$api=$root.'/api/share_links.php';
$page=$root.'/share.php';
$html=file_get_contents($root.'/index.php')?:'';
$js=file_get_contents($root.'/assets/js/app.js')?:'';
$css=file_get_contents($root.'/assets/css/app.css')?:'';
function ck(bool $ok,string $name):void{if(!$ok){fwrite(STDERR,"FAIL {$name}\n");exit(1);}echo "PASS {$name}\n";}
ck(str_contains($install,'CREATE TABLE IF NOT EXISTS share_links'),'fresh install includes share_links');
ck(str_contains($install,'token_ciphertext TEXT NOT NULL'),'fresh install stores encrypted share token for status reuse');
ck(is_file($migration),'share link migration exists');
if(is_file($migration)){$m=file_get_contents($migration)?:'';ck(str_contains($m,'CREATE TABLE IF NOT EXISTS share_links'),'migration creates share_links idempotently');ck(str_contains($m,'token_ciphertext'),'migration adds encrypted share token column');}
ck(is_file($api),'share link API exists');
if(is_file($api)){$src=file_get_contents($api)?:'';ck(str_contains($src,"\$action==='create'"),'API creates share link');ck(str_contains($src,"\$action==='status'"),'API returns existing active share link');ck(str_contains($src,"\$action==='cancel'"),'API cancels share links');ck(str_contains($src,"DATE_ADD(NOW(), INTERVAL 1 DAY)"),'share links expire after one day');ck(str_contains($src,'hash(\'sha256\''),'API stores token hash');ck(str_contains($src,'encrypt_secret($token)'),'API stores encrypted token for reopen display');ck(str_contains($src,'decrypt_secret'),'API can display active link later');ck(str_contains($src,'status=\'pending\''),'API shares pending parcels only');}
ck(is_file($page),'public share page exists');
if(is_file($page)){$src=file_get_contents($page)?:'';ck(str_contains($src,'noindex,nofollow'),'share page is noindex');ck(str_contains($src,'token_hash'),'share page resolves token hash');ck(str_contains($src,"status='pending'"),'share page only displays pending parcels');ck(str_contains($src,'data-public-pick'),'share page supports marking picked');ck(str_contains($src,'station-group'),'share page reuses home-like station groups');ck(str_contains($src,'id="copyAllCodes"'),'share page has copy all codes');ck(str_contains($src,'已到达超过48小时'),'share page lightly warns >48h arrivals');}
ck(str_contains($html,'id="shareSheet"'),'share sheet exists');
ck(str_contains($html,'id="shareStatusHint"'),'share sheet shows existing share status');
ck(str_contains($html,'id="shareLinkInput"'),'share sheet displays generated link');
ck(str_contains($html,'id="copyShareLink"'),'share sheet has one tap copy');
ck(str_contains($html,'id="cancelShareLink"'),'share sheet can cancel all shares');
ck(str_contains($js,"case 'share':openShareSheet()"),'popup share action opens share sheet');
ck(str_contains($js,"action:'status'"),'frontend loads existing active share');
ck(str_contains($js,"api('/api/share_links.php'"),'frontend calls share API');
ck(str_contains($js,'navigator.clipboard.writeText'),'frontend copies link in one tap');
ck(str_contains($css,'.share-link-box'),'share link UI styled');
echo "Share link contracts passed\n";
