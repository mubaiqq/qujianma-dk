<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$api=file_get_contents($root.'/api/parcels.php');
$js=file_get_contents($root.'/assets/js/app.js');
$css=file_get_contents($root.'/assets/css/app.css');
$index=file_get_contents($root.'/index.php');
function check_home_ui(bool $ok,string $name):void{if(!$ok){fwrite(STDERR,"FAIL {$name}\n");exit(1);}echo "PASS {$name}\n";}
check_home_ui(str_contains($api,"station_address"),'home API returns station address');
check_home_ui(str_contains($js,'address:x.station_address'),'station address is grouped');
check_home_ui(str_contains($js,'station-address'),'station address renders below station name');
check_home_ui(str_contains($js,'station-count'),'station pending count renders at right');
check_home_ui(str_contains($js,'aria-label="全部取出'),'bulk action has icon-only accessible label');
check_home_ui(!str_contains($js,'>全部取出</button>'),'bulk action has no visible text label');
check_home_ui(str_contains($css,'.pending-total{min-width:auto;height:34px'),'top pending badge is compact pill');
check_home_ui(str_contains($css,'.station-count{'),'station count has dedicated style');
check_home_ui(str_contains($css,'.all-picked{width:38px;height:38px'),'bulk action is small circle');
check_home_ui(str_contains($css,'.check-button{position:relative;width:40px;height:40px'),'parcel action keeps a usable touch target');
check_home_ui(str_contains($css,'.check-button:before{content:"";position:absolute;inset:4px'),'parcel action draws a smaller visible circle');
check_home_ui(str_contains($css,'.parcel-row{min-height:68px'),'parcel rows are denser');
check_home_ui(str_contains($css,'.app-header{height:82px;padding:calc(2px + env(safe-area-inset-top)) 18px 9px'),'header top whitespace is extra compact');
check_home_ui(str_contains($css,'@media(max-width:420px){.login-body{background:var(--bg);padding:24px 18px}.login-wrap{padding:30px 20px;border-radius:27px}.app-header{height:82px'),'mobile rule keeps extra compact header');
check_home_ui(str_contains($index,'APP_ASSET_VERSION'),'current UI cache version is active');
echo "All compact home UI contract tests passed\n";
