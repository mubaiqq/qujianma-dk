<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$index=file_get_contents($root.'/index.php')?:'';
$js=file_get_contents($root.'/assets/js/app.js')?:'';
$sw=file_get_contents($root.'/service-worker.js')?:'';
$versionFile=$root.'/includes/version.php';
$apiFile=$root.'/api/version.php';
function ck(bool $ok,string $name):void{if(!$ok){fwrite(STDERR,"FAIL {$name}\n");exit(1);}echo "PASS {$name}\n";}
ck(is_file($versionFile),'single version source file exists');
if(is_file($versionFile)){require $versionFile;ck(defined('APP_VERSION')&&preg_match('/^\d{4}\.\d{2}\.\d{2}\.\d+$/',APP_VERSION)===1,'app version is date build number');}
ck(is_file($apiFile),'public version API exists');
ck(str_contains($index,"require_once __DIR__ . '/includes/version.php'"),'index loads version source');
ck(str_contains($index,'appVersion:'),'index exposes current app version');
ck(str_contains($index,'assetVersion:'),'index exposes asset version');
ck(str_contains($index,'APP_ASSET_VERSION'),'asset URLs use unified asset version');
ck(str_contains($js,"fetch('/api/version.php?"),'frontend checks uncached version API');
ck(str_contains($js,'showUpdateModal'),'frontend has custom update modal');
ck(str_contains($js,'pickup-static-'),'update clears app static caches only');
ck(str_contains($js,"key.startsWith('pickup:')"),'update clears only pickup localStorage namespace');
ck(str_contains($js,'controllerchange'),'service worker update refresh uses controllerchange');
ck(str_contains($sw,"case 'SKIP_WAITING'"),'service worker supports skip waiting message');
ck(str_contains($sw,'APP_CACHE_NAME'),'service worker cache derives from version constant');
echo "Version update contracts passed\n";
