<?php
declare(strict_types=1);
$r=dirname(__DIR__);$html=file_get_contents($r.'/index.php');$css=file_get_contents($r.'/assets/css/app.css');
function ck(bool $v,string $n):void{if(!$v){fwrite(STDERR,"FAIL $n\n");exit(1);}echo "PASS $n\n";}
ck(str_contains($css,'.bottom-nav.pressing .tab-indicator:before{width:116px;height:78px'),'pressed glass visibly exceeds outer pill');
ck(str_contains($css,'.bottom-nav.dragging .tab-indicator:before{width:116px;height:78px'),'dragged glass keeps oversize height');
ck(str_contains($css,'0%{width:116px;height:78px'),'release starts continuously from oversize state');
ck(!str_contains($css,'contain:layout paint'),'oversize glass is not paint-clipped');
ck(str_contains($css,'overflow:visible'),'outer pill permits visible oversize glass');
ck(str_contains($html,'<meta name="theme-color" content="#f2f5f9">'),'browser status bar restores original background color');
ck(str_contains($html,'apple-mobile-web-app-status-bar-style" content="default"'),'iOS standalone status bar is declared');
ck(str_contains($css,'html{background:#f2f5f9'),'document backdrop restores original background');
ck(str_contains($css,'.app-body{background:#f2f5f9}'),'page restores original background');
ck(str_contains($css,'.app-body:before{content:"";position:fixed'),'original decorative background is restored');
ck(!str_contains($css,'radial-gradient(circle at 82% 110px'),'top-right blue glow is removed');
ck(str_contains($css,'radial-gradient(circle at 5% 26%'),'lower-left decorative glow remains');
echo "Status bar and larger tab contracts passed\n";
