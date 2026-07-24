<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$html=file_get_contents($root.'/index.php')?:'';
$js=file_get_contents($root.'/assets/js/app.js')?:'';
$css=file_get_contents($root.'/assets/css/app.css')?:'';
function ck(bool $ok,string $name):void{if(!$ok){fwrite(STDERR,"FAIL {$name}\n");exit(1);}echo "PASS {$name}\n";}
ck(str_contains($js,'record-picked'),'picked records get darker card class');
ck(str_contains($css,'.record-item.record-picked'),'picked record card has dedicated muted style');
ck(str_contains($css,'.record-item.record-picked .record-code'),'picked record code is visually toned down');
ck(str_contains($html,'id="actionPopup"'),'body-level action popup exists');
ck(str_contains($html,'data-action="manual"')&&str_contains($html,'手动录入'),'popup has manual action');
ck(str_contains($html,'data-action="image"')&&str_contains($html,'照片识别'),'popup has image action');
ck(str_contains($html,'data-action="share"')&&str_contains($html,'分享取件码'),'popup has share action placeholder');
ck(str_contains($css,'.action-popup{position:fixed'),'popup is fixed at body level');
ck(str_contains($css,'.action-popup-arrow'),'popup has arrow indicator');
ck(str_contains($js,'positionActionPopup()'),'popup position follows plus button');
ck(str_contains($js,"openManualAddSheet()"),'manual action reuses existing manual sheet');
ck(str_contains($js,"case 'image':openImageRecognizeSheet()"),'image action opens image sheet');
echo "Popup and picked style contracts passed\n";
