<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$ai=file_get_contents($root.'/includes/ai_client.php')?:'';
$image=file_get_contents($root.'/api/image_recognize.php')?:'';
function ck(bool $ok,string $name):void{if(!$ok){fwrite(STDERR,"FAIL {$name}\n");exit(1);}echo "PASS {$name}\n";}
ck(str_contains($ai,'function disable_ai_thinking_options'),'AI client exposes unified disable-thinking options');
ck(str_contains($ai,"'thinking' => ['type' => 'disabled']"),'AI client sends thinking disabled option');
ck(str_contains($ai,"'reasoning_effort' => 'minimal'"),'AI client sends minimal reasoning effort');
ck(str_contains($ai,'disable_ai_thinking_options()'),'text recognition payload applies disable-thinking options');
ck(str_contains($image,'disable_ai_thinking_options()'),'image recognition payload applies disable-thinking options');
ck(str_contains($ai,'不要进行深度思考'),'text system prompt explicitly asks no deep thinking');
ck(str_contains($image,'不要进行深度思考'),'image system prompt explicitly asks no deep thinking');
echo "AI thinking disabled contracts passed\n";
