<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$css=file_get_contents($root.'/assets/css/app.css')?:'';
$share=file_get_contents($root.'/share.php')?:'';
function ck(bool $ok,string $name):void{if(!$ok){fwrite(STDERR,"FAIL {$name}\n");exit(1);}echo "PASS {$name}\n";}
ck(str_contains($css,'.record-item.record-picked{background:rgb(241 241 241 / 68%);border-color:rgb(245 245 245 / 75%)}'),'picked card uses requested light gray colors');
ck(!str_contains($share,'<img src="/assets/images/couriers/");'),'sanity');
ck(str_contains($share,'onerror="this.remove();this.nextElementSibling.style.display=\\\'grid\\\'"'),'share logo fallback only shows on image error');
ck(str_contains($share,'style="display:none"'),'share fallback icon hidden below real logo');
echo "Picked color and share logo fallback contracts passed\n";
