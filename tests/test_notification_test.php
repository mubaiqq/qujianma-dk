<?php
declare(strict_types=1);
$r=dirname(__DIR__);$html=file_get_contents($r.'/index.php');$js=file_get_contents($r.'/assets/js/app.js');$sw=file_get_contents($r.'/service-worker.js');$css=file_get_contents($r.'/assets/css/app.css');
function ck(bool $v,string $n):void{if(!$v){fwrite(STDERR,"FAIL $n\n");exit(1);}echo "PASS $n\n";}
ck(str_contains($html,'id="testNotificationButton"'),'subscription sheet has test notification button');
ck(str_contains($html,'id="notificationHint"'),'subscription sheet has capability guidance');
ck(str_contains($js,"Notification.requestPermission()"),'button requests notification permission from user gesture');
ck(!str_contains($js,"registration.showNotification('取件助手测试消息'"),'local-only test handler is removed');
ck(str_contains($js,"action:'test_push'"),'test notification uses real server push');
ck(str_contains($js,"matchMedia('(display-mode: standalone)').matches"),'iOS guidance detects Home Screen mode');
ck(str_contains($js,"b.querySelector('span').textContent='✓ 服务器推送已发送'"),'button shows server success state');
ck(str_contains($js,"b.querySelector('span').textContent='✗ 测试失败'"),'button shows failure state');
ck(str_contains($sw,"self.addEventListener('notificationclick'"),'notification click opens app');
ck(str_contains($css,'.notification-test-button'),'test notification button is styled');
ck(str_contains($html,'APP_ASSET_VERSION'),'assets are cache-busted');
echo "Test notification contracts passed\n";
