<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$js=file_get_contents($root.'/assets/js/app.js');
$css=file_get_contents($root.'/assets/css/app.css');
$index=file_get_contents($root.'/index.php');
function logo_check(bool $ok,string $name):void{if(!$ok){fwrite(STDERR,"FAIL {$name}\n");exit(1);}echo "PASS {$name}\n";}
$expected=['debang.webp','jindong.webp','jt.webp','sf.webp','st.webp','yt.webp','yunda.webp','yz.webp','zt.webp'];
foreach($expected as $file)logo_check(is_file($root.'/assets/images/couriers/'.$file),'optimized logo exists: '.$file);
logo_check(str_contains($js,"'京东快递':'jindong'"),'JD courier maps to logo');
logo_check(str_contains($js,"'极兔速递':'jt'"),'J&T courier maps to logo');
logo_check(str_contains($js,"'申通快递':'st'"),'STO courier maps to logo');
logo_check(str_contains($js,"'圆通速递':'yt'"),'YTO courier maps to logo');
logo_check(str_contains($js,"'中通快递':'zt'"),'ZTO courier maps to logo');
logo_check(str_contains($js,"'中国邮政':'yz'"),'China Post maps to logo');
logo_check(str_contains($js,'function courierLogo'),'logo helper exists');
logo_check(str_contains($js,'class="courier-logo"'),'logo renders before parcel info');
logo_check(str_contains($js,'courier-logo-fallback'),'unknown courier has fallback');
logo_check(str_contains($css,'.courier-logo{width:36px;height:36px;flex:0 0 36px;display:grid;place-items:center;border-radius:0;background:transparent'),'all logos use one fixed non-rounded container');
logo_check(str_contains($css,'.courier-logo img{width:32px;height:32px;object-fit:contain;object-position:center;display:block;border-radius:0'),'all logo images use fixed size and contain without cropping');
logo_check(!str_contains($css,'.courier-logo img{width:100%;height:100%;object-fit:cover'),'logo images are not enlarged with cover');
logo_check(str_contains($index,'APP_ASSET_VERSION'),'uniform logo asset cache version active');
echo "All courier logo UI tests passed\n";
