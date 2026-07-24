<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$html=file_get_contents($root.'/index.php')?:'';
$js=file_get_contents($root.'/assets/js/app.js')?:'';
$css=file_get_contents($root.'/assets/css/app.css')?:'';
$guide=file_get_contents($root.'/guide.php')?:'';
$android=file_get_contents($root.'/android.php')?:'';
function ck(bool $ok,string $name):void{if(!$ok){fwrite(STDERR,"FAIL {$name}\n");exit(1);}echo "PASS {$name}\n";}
ck(str_contains($html,'id="platformPrompt"'),'home includes unobtrusive platform prompt');
ck(str_contains($html,'data-open="guide"'),'profile includes usage guide entry');
ck(str_contains($js,'Android/i.test'),'client detects Android');
ck(str_contains($js,'isIosDevice()&&!isStandaloneApp()'),'client only prompts iOS browser users');
ck(str_contains($js,"location.href='/android.php'" )||str_contains($js,"'/android.php'"),'Android action uses reserved download page');
ck(str_contains($js,"target='_blank'")||str_contains($js,"window.open('/android.php','_blank'"),'Android download opens a new tab');
ck(!str_contains($js,'pickup:platform-prompt-dismissed'),'prompt close is page-only and refresh shows it again');
ck(str_contains($js,"setTimeout(()=>box.classList.add('hidden'),180)"),'close hides prompt only for current page');
ck(str_contains($css,'.platform-prompt'),'platform prompt has dedicated compact styling');
ck(str_contains($css,'.platform-prompt{position:fixed'),'platform prompt floats above page instead of occupying layout');
ck(str_contains($css,'top:calc(12px + env(safe-area-inset-top))'),'floating prompt respects device safe area');
ck(str_contains($guide,'使用教程')&&str_contains($guide,'添加到主屏幕'),'guide explains iPhone home-screen installation');
ck(str_contains($guide,'快捷指令')&&str_contains($guide,'照片识别'),'guide covers primary workflows');
ck(str_contains($android,'安卓 App')&&str_contains($android,'正在准备'),'Android reserved page clearly says app is not yet available');
ck(!str_contains($android,'.apk'),'Android page does not advertise a fake APK');
