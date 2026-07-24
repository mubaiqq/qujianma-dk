<?php
declare(strict_types=1);
$root=dirname(__DIR__);$js=file_get_contents($root.'/assets/js/app.js');$css=file_get_contents($root.'/assets/css/app.css');$api=file_get_contents($root.'/api/my_stations.php');$index=file_get_contents($root.'/index.php');
function ux(bool $ok,string $name):void{if(!$ok){fwrite(STDERR,"FAIL {$name}\n");exit(1);}echo "PASS {$name}\n";}
ux(str_contains($js,'id="aiProviderForm" class="compact-settings-form hidden"'),'AI form starts collapsed');
ux(str_contains($js,'id="addProviderButton"'),'AI has compact add button');
ux(str_contains($js,'switchModelFieldToManual'),'model dropdown can return to manual input');
ux(str_contains($js,'id="manualModelButton"'),'manual model action exists');
ux(str_contains($js,'provider-icon-action'),'provider actions are compact icons');
ux(str_contains($js,'id="stationForm" class="compact-settings-form hidden"'),'station form starts collapsed');
ux(str_contains($js,'id="addStationButton"'),'station has plus add button');
ux(str_contains($js,'data-delete-station'),'eligible station exposes delete action');
ux(str_contains($api,'pending_count'),'stations API returns pending usage');
ux(str_contains($api,"\$action==='delete'"),'stations API supports delete');
ux(str_contains($api,"status='pending'"),'delete checks current pending parcels');
ux(str_contains($api,'DELETE FROM stations WHERE id=? AND user_id=?'),'delete is owner scoped');
ux(str_contains($index,'APP_ASSET_VERSION'),'new cache version active');
ux(str_contains($css,'.settings-toolbar'),'compact settings toolbar styled');
echo "All compact settings UX contracts passed\n";
