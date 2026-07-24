<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$js=file_get_contents($root.'/assets/js/app.js')?:'';
$api=file_get_contents($root.'/api/image_recognize.php')?:'';
function ck(bool $ok,string $name):void{if(!$ok){fwrite(STDERR,"FAIL {$name}\n");exit(1);}echo "PASS {$name}\n";}
ck(str_contains($js,'async function compressImageForAI'),'frontend compresses images before upload');
ck(str_contains($js,'maxSide=1024'),'compression limits longest side to 1024px');
ck(str_contains($js,"canvas.toBlob"),'compression uses canvas blob');
ck(str_contains($js,"'image/jpeg'"),'compression outputs jpeg for AI');
ck(str_contains($js,"fd.append('image',uploadFile"),'frontend uploads compressed file');
ck(!str_contains($js,'原图 ${fileSizeText')&&!str_contains($js,'压缩后 ${fileSizeText'),'frontend hides compression size details from button');
ck(str_contains($api,"'upload_size'"),'server error details include upload size');
ck(str_contains($api,"'mime'"),'server error details include mime');
echo "Image compression timeout contracts passed\n";
