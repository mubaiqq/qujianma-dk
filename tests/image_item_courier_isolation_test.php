<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$api=file_get_contents($root.'/api/image_recognize.php')?:'';
function ck(bool $ok,string $name):void{if(!$ok){fwrite(STDERR,"FAIL {$name}\n");exit(1);}echo "PASS {$name}\n";}
ck(str_contains($api,'function build_image_item_raw_message'),'API builds per-item raw message');
ck(str_contains($api,'build_image_item_raw_message($itemResult)'),'persist uses per-item raw message');
ck(!str_contains($api,'$lines[]=\'图片OCR原文：\';'),'successful image item raw does not include full OCR text');
ck(str_contains($api,"'ocr_text'=>\$ocrText"),'full OCR remains in ai_result_json');
echo "Image per-item courier isolation contracts passed\n";
