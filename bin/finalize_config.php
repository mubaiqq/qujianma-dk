<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$file=$argv[1]??(__DIR__.'/../includes/config.php');
if(!is_file($file)){fwrite(STDERR,"config not found\n");exit(1);}
$content=(string)file_get_contents($file);
$replace=function(string $constant,string $value)use(&$content):void{
    $encoded=str_replace(['\\',"'"],["\\\\","\\'"],$value);
    $pattern="/const\\s+".preg_quote($constant,'/')."\\s*=\\s*'[^']*';/";
    $content=(string)preg_replace($pattern,"const {$constant} = '{$encoded}';",$content,1,$count);
    if($count!==1)throw new RuntimeException("missing constant {$constant}");
};
if(str_contains($content,"const APP_KEY_HEX = 'AUTO_GENERATE';"))$replace('APP_KEY_HEX',bin2hex(random_bytes(32)));
if(str_contains($content,"const VAPID_PUBLIC_KEY = 'AUTO_GENERATE';")||str_contains($content,"const VAPID_PRIVATE_KEY = 'AUTO_GENERATE';")){
    require __DIR__.'/../vendor/autoload.php';
    $keys=Minishlink\WebPush\VAPID::createVapidKeys();
    $replace('VAPID_PUBLIC_KEY',(string)$keys['publicKey']);
    $replace('VAPID_PRIVATE_KEY',(string)$keys['privateKey']);
}
file_put_contents($file,$content,LOCK_EX);
require $file;
if(!preg_match('/^[a-f0-9]{64}$/i',(string)APP_KEY_HEX)){fwrite(STDERR,"APP_KEY_HEX must be 64 hex characters\n");exit(1);}
if((string)VAPID_PUBLIC_KEY===''||(string)VAPID_PRIVATE_KEY===''){fwrite(STDERR,"VAPID keys missing\n");exit(1);}
echo "application secrets ready\n";
