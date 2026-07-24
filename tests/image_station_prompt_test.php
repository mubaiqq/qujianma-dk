<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/ai_client.php';
function ck(bool $ok,string $name):void{if(!$ok){fwrite(STDERR,"FAIL {$name}\n");exit(1);}echo "PASS {$name}\n";}
$prompt=build_image_pickup_prompt([]);
ck(str_contains($prompt,'先复用近期驿站再新增'),'image prompt has explicit station reuse rule');
ck(str_contains($prompt,'同一个小区、社区、道路或街道内，同一品牌'),'prompt matches same brand in same area');
ck(str_contains($prompt,'门牌号没有明确冲突'),'prompt tolerates address aliases without door conflict');
ck(str_contains($prompt,'品牌不同、明确门牌号不同、区域不同'),'prompt rejects conflicting station evidence');
ck(str_contains($prompt,'历史驿站只能用于匹配'),'prompt prevents history from inventing current facts');
ck(str_contains($prompt,'同一视觉区块'),'prompt prevents cross-item field mixing');
echo "Image station matching prompt contracts passed\n";
