<?php
declare(strict_types=1);

function check(bool $ok,string $name): void
{
    if(!$ok){fwrite(STDERR,"FAIL {$name}\n");exit(1);}
    echo "PASS {$name}\n";
}

$index=file_get_contents(__DIR__.'/../index.php')?:'';
$js=file_get_contents(__DIR__.'/../assets/js/app.js')?:'';
$css=file_get_contents(__DIR__.'/../assets/css/app.css')?:'';
$apiPath=__DIR__.'/../api/manual_ingest.php';

check(is_file($apiPath),'manual ingest API exists');
$api=file_get_contents($apiPath)?:'';
check(str_contains($api,'require_login(true)'),'manual API requires web login');
check(str_contains($api,'require_csrf()'),'manual API requires CSRF');
check(str_contains($api,'process_message_with_ai'),'manual API triggers AI recognition');
check(str_contains($api,'"manual\\n"'),'manual source is fingerprinted separately');
check(str_contains($index,'id="manualAddButton"'),'home header has add button');
check(str_contains($index,'id="manualAddSheet"'),'manual add sheet exists');
check(str_contains($index,'name="message"'),'manual SMS textarea exists');
check(str_contains($js,"'/api/manual_ingest.php'"),'frontend posts to manual API');
check(str_contains($js,"✓ 添加成功"),'button shows visible success state');
check(str_contains($css,'.manual-add-button'),'manual add button styled');
check(str_contains($css,'textarea'),'textarea mobile font style exists');
echo "All manual add contract tests passed\n";
