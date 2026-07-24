<?php
declare(strict_types=1);
$r=dirname(__DIR__);$index=file_get_contents($r.'/index.php');$login=file_get_contents($r.'/login.php');
function ck(bool $v,string $n):void{if(!$v){fwrite(STDERR,"FAIL $n\n");exit(1);}echo "PASS $n\n";}
ck(is_file($r.'/favicon.ico') && filesize($r.'/favicon.ico')>10000,'multi-size favicon ico exists');
ck(is_file($r.'/assets/icons/favicon-512.png'),'high-resolution favicon png exists');
ck(is_file($r.'/assets/icons/apple-touch-icon.png'),'apple touch icon exists');
ck(str_contains($index,'rel="icon" href="/favicon.ico?v=20260724-icon-1"'),'app page links favicon');
ck(str_contains($login,'rel="icon" href="/favicon.ico?v=20260724-icon-1"'),'login page links favicon');
ck(str_contains($index,'rel="apple-touch-icon"'),'app page links touch icon');
echo "Favicon contracts passed\n";
