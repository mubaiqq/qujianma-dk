<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$html=file_get_contents($root.'/index.php')?:'';
$js=file_get_contents($root.'/assets/js/app.js')?:'';
$api=file_get_contents($root.'/api/image_recognize.php')?:'';
$css=file_get_contents($root.'/assets/css/app.css')?:'';
function ck(bool $ok,string $name):void{if(!$ok){fwrite(STDERR,"FAIL {$name}\n");exit(1);}echo "PASS {$name}\n";}
ck(str_contains($html,'相册最多5张'),'album button advertises max 5 images');
ck(str_contains($js,'let selectedImageFiles=[]'),'frontend stores multiple selected image files');
ck(str_contains($js,"setAttribute('multiple','multiple')"),'album picker enables multi-select');
ck(str_contains($js,'files.length>5'),'frontend limits image batch to five');
ck(str_contains($js,'AI 正在识别 ${i+1}/${selectedImageFiles.length}'),'frontend shows batch progress');
ck(str_contains($js,'for(let i=0;i<selectedImageFiles.length;i++)'),'frontend uploads selected images sequentially');
ck(str_contains($js,'maxSide=1024')&&str_contains($js,'quality=.62'),'frontend compresses images smaller than before');
ck(str_contains($api,'图片不能超过6MB'),'server image limit reduced to 6MB');
ck(str_contains($css,'.image-preview-grid'),'multi-image preview grid styled');
echo "Multi image recognition contracts passed\n";
