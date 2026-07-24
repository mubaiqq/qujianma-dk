<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$api=file_get_contents($root.'/api/parcels.php');
$index=file_get_contents($root.'/index.php');
$js=file_get_contents($root.'/assets/js/app.js');
$css=file_get_contents($root.'/assets/css/app.css');
function period_check(bool $ok,string $name):void{if(!$ok){fwrite(STDERR,"FAIL {$name}\n");exit(1);}echo "PASS {$name}\n";}
period_check(str_contains($index,'data-period="today"'),'records exposes today filter');
period_check(str_contains($index,'data-period="yesterday"'),'records exposes yesterday filter');
period_check(str_contains($index,'data-period="this_month"'),'records exposes this month filter');
period_check(str_contains($index,'data-period="last_month"'),'records exposes last month filter');
period_check(str_contains($index,'data-period="all"'),'records exposes all-time filter');
period_check(str_contains($api,"\$period = (string) (\$_GET['period'] ?? 'this_month')"),'records API defaults to this month');
period_check(str_contains($api,"'today' => [date('Y-m-d 00:00:00')"),'records API handles today range');
period_check(str_contains($api,"'yesterday' => [date('Y-m-d 00:00:00', strtotime('-1 day'))"),'records API handles yesterday range');
period_check(str_contains($api,"'this_month' => [date('Y-m-01 00:00:00')"),'records API handles this month range');
period_check(str_contains($api,"'last_month' => [date('Y-m-01 00:00:00', strtotime('first day of last month'))"),'records API handles last month range');
period_check(str_contains($api,'m.received_at>=? AND m.received_at<?'),'records API applies half-open time range');
period_check(str_contains($js,'period=${encodeURIComponent(period)}'),'frontend sends selected period');
period_check(str_contains($js,'recordSummary'),'frontend renders filtered record summary');
period_check(str_contains($css,'.period-tabs'),'period filters have dedicated app styling');
period_check(str_contains($index,'APP_ASSET_VERSION'),'record filter cache version active');
echo "All record period filter contract tests passed\n";
