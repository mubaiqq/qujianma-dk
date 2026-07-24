<?php
declare(strict_types=1);
$r=dirname(__DIR__);$html=file_get_contents($r.'/index.php');$login=file_get_contents($r.'/login.php');$icon=$r.'/assets/icons/apple-touch-icon-v2.png';
function ck(bool $v,string $n):void{if(!$v){fwrite(STDERR,"FAIL $n\n");exit(1);}echo "PASS $n\n";}
ck(is_file($icon),'new touch icon filename bypasses iOS cache');
if(is_file($icon)){$cmd='python3 -c '.escapeshellarg('from PIL import Image; import sys; im=Image.open(sys.argv[1]).convert("RGBA"); assert im.size==(180,180); assert im.getchannel("A").getextrema()==(255,255); assert all(im.getpixel(p)[3]==255 for p in [(0,0),(179,0),(0,179),(179,179)])').' '.escapeshellarg($icon);exec($cmd,$out,$code);ck($code===0,'touch icon is fully opaque edge-to-edge');}
ck(str_contains($html,'apple-touch-icon-v2.png'),'app uses uncached opaque touch icon');
ck(str_contains($login,'apple-touch-icon-v2.png'),'login uses uncached opaque touch icon');
echo "Touch icon contracts passed\n";
