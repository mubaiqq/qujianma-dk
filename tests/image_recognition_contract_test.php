<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$html=file_get_contents($root.'/index.php')?:'';
$js=file_get_contents($root.'/assets/js/app.js')?:'';
$css=file_get_contents($root.'/assets/css/app.css')?:'';
$api=$root.'/api/image_recognize.php';
function ck(bool $ok,string $name):void{if(!$ok){fwrite(STDERR,"FAIL {$name}\n");exit(1);}echo "PASS {$name}\n";}
ck(str_contains($html,'id="imageRecognizeSheet"'),'image recognition sheet exists');
ck(str_contains($html,'当前启用的大模型需要支持图片/多模态输入'),'sheet declares multimodal requirement');
ck(str_contains($html,'id="uploadCamera"')&&str_contains($html,'拍照'),'camera choice exists');
ck(str_contains($html,'id="uploadAlbum"')&&str_contains($html,'相册'),'album choice exists');
ck(str_contains($html,'id="imageInput"')&&str_contains($html,'accept="image/*"'),'image input accepts images');
ck(str_contains($html,'id="imagePreview"'),'image preview exists');
ck(!str_contains($html,'id="imageResultForm"'),'image recognition no longer requires second confirmation form');
ck(str_contains($js,"setAttribute('capture','environment')"),'camera adds capture dynamically');
ck(str_contains($js,"removeAttribute('capture')"),'album removes capture');
ck(str_contains($js,'FormData()')&&str_contains($js,"append('image'"),'frontend uploads FormData image');
ck(str_contains($js,"fetch('/api/image_recognize.php'"),'frontend calls image recognize API');
ck(!str_contains($js,'confirmImageResult'),'frontend does not ask for second confirmation');
ck(str_contains($js,'loadHome({incremental:true})'),'frontend refreshes home after direct image add');
ck(str_contains($css,'.image-choice-buttons'),'camera and album choices are styled');
ck(is_file($api),'image recognize API exists');
if(is_file($api)){
    $src=file_get_contents($api)?:'';
    ck(str_contains($src,'$_FILES[\'image\']'),'API reads uploaded image');
    ck(str_contains($src,'finfo_open(FILEINFO_MIME_TYPE)'),'API validates real MIME');
    ck(str_contains($src,'data:image'),'API builds data URL for vision model');
    ck(str_contains($src,"'image_url'"),'API uses OpenAI-compatible image_url content');
    ck(str_contains($src,'active_ai_provider'),'API uses current user active AI provider');
    ck(str_contains($src,'validate_ai_pickup_result'),'API validates recognized result against OCR evidence');
    ck(str_contains($src,'persist_ai_recognition'),'API persists recognized parcels directly');
    ck(str_contains($src,'foreach')&&str_contains($src,'pickup_codes'),'API supports multiple pickup codes');
}
echo "Image recognition contracts passed\n";
