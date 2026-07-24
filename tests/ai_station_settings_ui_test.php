<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$js=file_get_contents($root.'/assets/js/app.js');
$css=file_get_contents($root.'/assets/css/app.css');
$api=file_get_contents($root.'/api/my_stations.php');
$ai=file_get_contents($root.'/includes/ai_recognition.php');
$index=file_get_contents($root.'/index.php');
function settings_check(bool $ok,string $name):void{if(!$ok){fwrite(STDERR,"FAIL {$name}\n");exit(1);}echo "PASS {$name}\n";}
settings_check(str_contains($js,'name="model_name" id="modelField"'),'model uses one original field');
settings_check(str_contains($js,'replaceModelFieldWithSelect(field,models'),'fetched models replace original field with select');
settings_check(!str_contains($js,'id="modelSelect"'),'no second model field rendered');
settings_check(str_contains($js,'provider-mark'),'provider list uses refined brand mark');
settings_check(str_contains($js,'provider-icon-action'),'model list uses compact icon actions');
settings_check(str_contains($css,'.provider-mark'),'provider mark has dedicated styling');
settings_check(str_contains($js,'id="stationForm"'),'station add/edit form exists');
settings_check(str_contains($js,'data-edit-station'),'station list exposes edit action');
settings_check(str_contains($api,"\$_SERVER['REQUEST_METHOD']!=='POST'"),'stations API accepts writes');
settings_check(str_contains($api,"\$action==='save'"),'stations API saves records');
settings_check(str_contains($api,'WHERE id=? AND user_id=?'),'station writes are owner scoped');
settings_check(str_contains($ai,'s.is_manual DESC'),'manual stations are prioritized for AI');
settings_check(str_contains($ai,"COALESCE(NULLIF(s.courier_names,''),"),'manual courier hints reach AI');
settings_check(str_contains($index,'APP_ASSET_VERSION'),'settings cache version active');
echo "All AI and station settings contract tests passed\n";
