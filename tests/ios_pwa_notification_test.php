<?php
declare(strict_types=1);
$r=dirname(__DIR__);$html=file_get_contents($r.'/index.php');$js=file_get_contents($r.'/assets/js/app.js');$manifest=$r.'/manifest.webmanifest';
function ck(bool $v,string $n):void{if(!$v){fwrite(STDERR,"FAIL $n\n");exit(1);}echo "PASS $n\n";}
ck(is_file($manifest),'web app manifest exists');
if(is_file($manifest)){$m=json_decode(file_get_contents($manifest),true);ck(($m['display']??'')==='standalone','manifest declares standalone display');ck(($m['id']??'')==='/'&&($m['start_url']??'')==='/', 'manifest has stable app identity');ck(count($m['icons']??[])>=2,'manifest exposes install icons');}
ck(str_contains($html,'rel="manifest" href="/manifest.webmanifest?v=20260724-pwa-1"'),'app links versioned manifest');
ck(str_contains($js,'navigator.standalone===true'),'iOS standalone detection has navigator fallback');
ck(str_contains($js,"let stage="),'notification test tracks failure stage');
ck(str_contains($js,"error?.name"),'notification failure displays concrete error name');
ck(str_contains($js,"pushManager:'PushManager'in window")&&str_contains($js,"serviceWorker:'serviceWorker'in navigator"),'notification capabilities are diagnosed before server push');
ck(str_contains($html,'id="notificationDiagnostic"'),'notification sheet exposes diagnostic details');
echo "iOS PWA contracts passed\n";
