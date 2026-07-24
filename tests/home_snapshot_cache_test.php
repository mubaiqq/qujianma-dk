<?php
declare(strict_types=1);
$r=dirname(__DIR__);$html=file_get_contents($r.'/index.php')?:'';$js=file_get_contents($r.'/assets/js/app.js')?:'';
function ck(bool $v,string $m):void{if(!$v){fwrite(STDERR,"FAIL $m\n");exit(1);}echo "PASS $m\n";}
ck(str_contains($html,'userId:'),'page exposes current user id for isolated cache key');
ck(str_contains($js,"HOME_SNAPSHOT_PREFIX='pickup:home:v1:'"),'home snapshot has versioned private prefix');
ck(str_contains($js,'window.PICKUP.userId'),'snapshot key is scoped to current user');
ck(str_contains($js,'readHomeSnapshot()'),'startup reads cached home snapshot');
ck(str_contains($js,'writeHomeSnapshot(items)'),'successful server data persists snapshot');
ck(str_contains($js,'homeItemsSignature(items)===homeItemsSignature(homeItems)'),'unchanged server data skips DOM work');
ck(str_contains($js,'localStorage.removeItem(homeSnapshotKey())'),'logout clears current user snapshot');
ck(substr_count($js,'writeHomeSnapshot(homeItems)')>=2,'pickup mutations update snapshot immediately');
ck(str_contains($js,'hydrateHomeSnapshot();loadHome({incremental:homeItems.length>0}).catch'),'cached list survives a failed silent refresh');
ck(str_contains($js,'hydrateHomeSnapshot();loadHome({incremental:homeItems.length>0})'),'cached list renders before silent network refresh');
echo "Home snapshot cache contracts passed\n";
