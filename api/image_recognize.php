<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/ai_recognition.php';

require_login(true);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') json_response(['code'=>1,'message'=>'仅支持POST'],405);
require_csrf();

$userId = current_user_id();
$provider = active_ai_provider($userId);
if (!$provider) json_response(['code'=>1,'message'=>'请先配置并启用支持图片/多模态的大模型'],422);

function image_recognition_error(string $message, array $details=[], int $status=422, ?int $imageFailureMessageId=null): never
{
    $safeDetails=[];
    foreach($details as $key=>$value){
        if(is_scalar($value)) $safeDetails[$key]=mb_substr((string)$value,0,300);
    }
    error_log('pickup image recognize failed: '.json_encode(['message'=>$message,'details'=>$safeDetails,'message_id'=>$imageFailureMessageId], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    json_response(['code'=>1,'message'=>'图片识别失败：'.mb_substr($message,0,240),'data'=>['details'=>$safeDetails,'message_id'=>$imageFailureMessageId]],$status);
}

function validate_image_pickup_result(array $data,string $ocrText): array
{
    $check=$data;
    unset($check['station_name'],$check['station_address'],$check['matched_station_id']);
    $check['station_name']='';
    $check['station_address']='';
    $check['matched_station_id']=null;
    return validate_ai_pickup_result($check,$ocrText,[]);
}


function normalize_image_pickup_items(array $result,string $ocrText): array
{
    $items=[];
    if(isset($result['items'])&&is_array($result['items'])){
        foreach($result['items'] as $row){
            if(!is_array($row))continue;
            $code=$row['pickup_code']??($row['code']??null);
            if($code===null&&isset($row['pickup_codes'])&&is_array($row['pickup_codes'])&&count($row['pickup_codes'])===1)$code=$row['pickup_codes'][0];
            if($code===null)continue;
            $items[]=[
                'is_pickup_message'=>true,
                'matched_station_id'=>isset($row['matched_station_id'])&&is_numeric($row['matched_station_id'])?(int)$row['matched_station_id']:null,
                'station_name'=>(string)($row['station_name']??''),
                'station_address'=>(string)($row['station_address']??''),
                'pickup_codes'=>[(string)$code],
                'pickup_code'=>(string)$code,
                'courier_name'=>(string)($row['courier_name']??''),
                'pickup_time'=>(string)($row['pickup_time']??($result['pickup_time']??'')),
                'confidence'=>(float)($row['confidence']??($result['confidence']??0)),
                'ocr_text'=>$ocrText,
            ];
        }
    }
    if(!$items&&!empty($result['pickup_codes'])&&is_array($result['pickup_codes'])){
        foreach($result['pickup_codes'] as $code){
            $items[]=[
                'is_pickup_message'=>true,
                'matched_station_id'=>isset($result['matched_station_id'])&&is_numeric($result['matched_station_id'])?(int)$result['matched_station_id']:null,
                'station_name'=>(string)($result['station_name']??''),
                'station_address'=>(string)($result['station_address']??''),
                'pickup_codes'=>[(string)$code],
                'pickup_code'=>(string)$code,
                'courier_name'=>(string)($result['courier_name']??''),
                'pickup_time'=>(string)($result['pickup_time']??''),
                'confidence'=>(float)($result['confidence']??0),
                'ocr_text'=>$ocrText,
            ];
        }
    }
    return $items;
}

function build_image_item_raw_message(array $data): string
{
    $lines=[];
    if(trim((string)($data['station_name']??''))!=='')$lines[]='【'.trim((string)$data['station_name']).'】';
    if(trim((string)($data['courier_name']??''))!=='')$lines[]=trim((string)$data['courier_name']);
    if(trim((string)($data['station_address']??''))!=='')$lines[]='地址：'.trim((string)$data['station_address']);
    if(!empty($data['pickup_codes'])&&is_array($data['pickup_codes']))$lines[]='取件码：'.implode('，',array_map('strval',$data['pickup_codes']));
    if(trim((string)($data['pickup_time']??''))!=='')$lines[]='时间：'.trim((string)$data['pickup_time']);
    return trim(implode("
",$lines));
}


$file = $_FILES['image'] ?? null;
if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    json_response(['code'=>1,'message'=>'请上传需要识别的图片'],422);
}
$tmp = (string)($file['tmp_name'] ?? '');
$size = (int)($file['size'] ?? 0);
if ($tmp === '' || !is_uploaded_file($tmp)) json_response(['code'=>1,'message'=>'图片上传无效'],422);
if ($size <= 0 || $size > 6 * 1024 * 1024) json_response(['code'=>1,'message'=>'图片不能超过6MB'],413);

$mime = '';
if (function_exists('finfo_open')) {
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    if ($finfo) { $mime = (string)finfo_file($finfo, $tmp); finfo_close($finfo); }
}
if ($mime === '') {
    $head = file_get_contents($tmp, false, null, 0, 16) ?: '';
    if (str_starts_with($head, "\xFF\xD8\xFF")) $mime = 'image/jpeg';
    elseif (str_starts_with($head, "\x89PNG")) $mime = 'image/png';
    elseif (str_starts_with($head, 'RIFF') && str_contains($head, 'WEBP')) $mime = 'image/webp';
}
$allowed = ['image/jpeg','image/png','image/webp','image/heic','image/heif'];
if (!in_array($mime, $allowed, true)) json_response(['code'=>1,'message'=>'仅支持 JPG、PNG、WebP 或 HEIC 图片'],422);

$bytes=null;$ocrText='';$result=[];$imageFailureMessageId=null;
try {
    $bytes = file_get_contents($tmp);
    if ($bytes === false) throw new RuntimeException('图片读取失败');
    $dataUrl = 'data:image/' . preg_replace('/^image\//','',$mime) . ';base64,' . base64_encode($bytes);
    $stations = recent_user_stations($userId, 20);
    $prompt = build_image_pickup_prompt($stations);
    $payload = [
        'model' => $provider['model_name'],
        'messages' => [
            ['role'=>'system','content'=>'你只能输出符合要求的JSON。不要进行深度思考，不要输出思考过程。'],
            ['role'=>'user','content'=>[
                ['type'=>'text','text'=>$prompt],
                ['type'=>'image_url','image_url'=>['url'=>$dataUrl]],
            ]],
        ],
        'temperature' => 0,
        'max_tokens' => 1200,
        'response_format' => ['type'=>'json_object'],
    ] + disable_ai_thinking_options();
    $response = openai_request('POST', openai_endpoint((string)$provider['base_url'], 'chat/completions'), (string)$provider['api_key'], $payload, 45);
    $content = $response['choices'][0]['message']['content'] ?? null;
    if (!is_string($content)) throw new RuntimeException('模型没有返回内容');
    $result = extract_json_object($content);
    $ocrText = trim((string)($result['ocr_text'] ?? ''));
    if ($ocrText === '') throw new RuntimeException('模型没有返回可核验的图片文字');
    if (($result['is_pickup_message'] ?? true) === false) json_response(['code'=>1,'message'=>'图片已识别，但AI判断不是取件信息','data'=>['ocr_text'=>$ocrText]],422);
    $items=normalize_image_pickup_items($result,$ocrText);
    if(!$items) throw new RuntimeException('模型没有返回可添加的取件码明细');
    $created_codes=[];$message_ids=[];$duplicate=0;$pdo=db();$receivedAt=date('Y-m-d H:i:s');$imageHash=hash('sha256',$bytes);
    foreach($items as $idx=>$item){
        $valid=validate_image_pickup_result($item,$ocrText);
        if(!$valid['ok']) throw new RuntimeException('第'.($idx+1).'个取件码无效：'.(string)$valid['error']);
        if(!$valid['is_pickup_message']) continue;
        $itemResult=$item;
        $itemResult['pickup_codes']=$valid['data']['pickup_codes']??$item['pickup_codes'];
        $itemResult['courier_name']=$valid['data']['courier_name']??($item['courier_name']??'');
        $itemResult['pickup_time']=$valid['data']['pickup_time']??($item['pickup_time']??'');
        $itemResult['confidence']=$valid['data']['confidence']??($item['confidence']??0);
        foreach($itemResult['pickup_codes'] as $code){ if(!is_string($code)&&!is_numeric($code)) throw new RuntimeException('取件码类型无效'); }
        $codeKey=implode(',',array_map('strval',$itemResult['pickup_codes']));
        $fingerprint=hash('sha256',"image-item\n".$imageHash."\n".$idx."\n".$codeKey);
        $pdo->beginTransaction();
        try{
            $check=$pdo->prepare('SELECT id,ai_status FROM incoming_messages WHERE user_id=? AND request_fingerprint=?');$check->execute([$userId,$fingerprint]);$existing=$check->fetch();
            if($existing){$pdo->commit();$duplicate++;$message_ids[]=(int)$existing['id'];continue;}
            $rawMessage=build_image_item_raw_message($itemResult);
            $stmt=$pdo->prepare("INSERT INTO incoming_messages(user_id,sender,raw_sender,raw_message,received_at,request_fingerprint,parse_status,ai_status,ai_provider_id,ai_model,ai_result_json,client_ip) VALUES(?,'图片识别','图片识别',?,?,?,'needs_review','pending',?,?,?,?)");
            $stmt->execute([$userId,$rawMessage,$receivedAt,$fingerprint,$provider['id'],$provider['model_name'],json_encode($itemResult,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),(string)($_SERVER['REMOTE_ADDR']??'')]);
            $messageId=(int)$pdo->lastInsertId();$imageFailureMessageId=$messageId;$pdo->commit();
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
        $persisted=persist_ai_recognition($messageId,$userId,$provider,$itemResult);
        $created_codes=array_merge($created_codes,$persisted['codes']??$itemResult['pickup_codes']??[]);
        $message_ids[]=$messageId;
    }
    if(!$created_codes&&$duplicate>0) json_response(['code'=>0,'status'=>'duplicate','message'=>'这张图片里的取件码已经识别添加过','data'=>['message_ids'=>$message_ids,'codes'=>[],'created_codes'=>[],'item_count'=>count($items),'duplicate_count'=>$duplicate]]);
    json_response(['code'=>0,'status'=>'created','message'=>'图片识别添加成功','data'=>['message_ids'=>$message_ids,'codes'=>$created_codes,'created_codes'=>$created_codes,'item_count'=>count($items),'duplicate_count'=>$duplicate]]);
} catch (Throwable $e) {
    if(isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    if($imageFailureMessageId===null && $bytes!==null){
        try{
            $fingerprint=hash('sha256',"image-failed\n".hash('sha256',$bytes));
            $raw=$ocrText!==''?$ocrText:'图片识别失败（未取得OCR文字）';
            $stmt=db()->prepare("INSERT INTO incoming_messages(user_id,sender,raw_sender,raw_message,received_at,request_fingerprint,parse_status,ai_status,ai_provider_id,ai_model,ai_result_json,ai_error,ai_processed_at,client_ip) VALUES(?,'图片识别','图片识别',?,NOW(),?,'needs_review','failed',?,?,?,?,NOW(),?) ON DUPLICATE KEY UPDATE ai_status='failed',ai_error=VALUES(ai_error),ai_processed_at=NOW(),id=LAST_INSERT_ID(id)");
            $stmt->execute([$userId,$raw,$fingerprint,$provider['id']??null,$provider['model_name']??'',json_encode($result,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),mb_substr($e->getMessage(),0,500),(string)($_SERVER['REMOTE_ADDR']??'')]);
            $imageFailureMessageId=(int)db()->lastInsertId();
        }catch(Throwable $ignored){}
    }
    image_recognition_error($e->getMessage(), ['stage'=>'image_recognition','ocr_text_preview'=>$ocrText,'model'=>$provider['model_name']??'','result_keys'=>implode(',',array_keys(is_array($result)?$result:[])),'upload_size'=>(string)$size,'mime'=>$mime], 422, $imageFailureMessageId);
}
