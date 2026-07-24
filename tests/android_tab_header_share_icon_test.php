<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$css=file_get_contents($root.'/assets/css/app.css')?:'';
$html=file_get_contents($root.'/index.php')?:'';
$share=file_get_contents($root.'/share.php')?:'';
function ck(bool $ok,string $name):void{if(!$ok){fwrite(STDERR,"FAIL {$name}\n");exit(1);}echo "PASS {$name}\n";}
ck(!str_contains($css,'.bottom-nav{width:calc(100% - 20px);bottom:calc(8px + env(safe-area-inset-bottom))}'),'mobile media query does not override bottom nav width/bottom');
ck(str_contains($css,'.bottom-nav{--tab-x:0px;position:fixed;z-index:40;left:50%;bottom:calc(10px + env(safe-area-inset-bottom));transform:translateX(-50%);width:276px'),'bottom nav keeps fixed centered pill');
$pendingPos=strpos($html,'<div class="pending-total"');
$plusPos=strpos($html,'id="manualAddButton"');
ck($pendingPos!==false&&$plusPos!==false&&$pendingPos<$plusPos,'pending total appears before plus button in header');
ck(str_contains($share,'function share_courier_logo'),'share page has courier logo helper');
ck(str_contains($share,'assets/images/couriers'),'share page uses courier logo assets');
ck(str_contains($share,'share_courier_logo((string)$x[\'courier_name\'])'),'share rows render real courier logos');
echo "Android tab/header/share icon contracts passed\n";
