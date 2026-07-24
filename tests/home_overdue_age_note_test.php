<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$api=file_get_contents($root.'/api/parcels.php')?:'';
$js=file_get_contents($root.'/assets/js/app.js')?:'';
$css=file_get_contents($root.'/assets/css/app.css')?:'';
function ck(bool $ok,string $name):void{if(!$ok){fwrite(STDERR,"FAIL {$name}\n");exit(1);}echo "PASS {$name}\n";}
ck(str_contains($api,'TIMESTAMPDIFF(HOUR,p.received_at,NOW()) age_hours'),'home API returns parcel age hours');
ck(str_contains($js,'function ageNote'),'frontend computes age note');
ck(str_contains($js,'已到达超过48小时，请留意'),'frontend lightly warns over 48h arrivals');
ck(str_contains($js,'已到达超过3天，请尽快核实'),'frontend escalates over 3d arrivals');
ck(str_contains($js,'parcel-age-note'),'frontend renders age note');
ck(str_contains($css,'.parcel-age-note'),'age note is styled');
echo "Home overdue age note contracts passed\n";
