<?php
declare(strict_types=1);
$r=dirname(__DIR__);
$html=file_get_contents($r.'/index.php');
function ck(bool $value,string $name):void{if(!$value){fwrite(STDERR,"FAIL $name\n");exit(1);}echo "PASS $name\n";}
ck(!str_contains($html,'enableIosSplash'),'splash feature switch is removed');
ck(!str_contains($html,'apple-touch-startup-image'),'Apple startup image links are removed');
ck(!is_dir($r.'/assets/splash'),'splash asset directory is removed');
ck(!is_file($r.'/tests/ios_splash_toggle_test.php'),'obsolete splash toggle test is removed');
echo "No-splash contracts passed\n";
