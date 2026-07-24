<?php
declare(strict_types=1);

function normalize_sender(mixed $sender): string
{
    $value = trim((string) $sender);
    if ($value !== '' && !str_starts_with($value, '+') && preg_match('/^86\d+$/', $value) === 1) {
        return '+' . $value;
    }
    return $value;
}

function normalize_sms_text(string $text): string
{
    $text = str_replace(["\u{200B}", "\u{FEFF}", "\r"], ['', '', ''], $text);
    $text = strtr($text, ['：' => ':', '，' => ',', '；' => ';', '（' => '(', '）' => ')']);
    return trim((string) preg_replace('/[ \t]+/u', ' ', $text));
}

function extract_local_pickup_codes(string $text): array
{
    $codes=[];
    if(preg_match_all('/(?:(?:取件码|取货码|提货码|领取码|取件号|货架号)(?:为|是)?\s*[:：]?\s*|(?:请)?凭\s*)([A-Z0-9][A-Z0-9\-]*(?:\s*[、,，]\s*[A-Z0-9][A-Z0-9\-]*)*)/iu',$text,$matches)){
        foreach($matches[1] as $group)foreach(preg_split('/\s*[、,，]\s*/u',trim($group))?:[] as $code){
            $code=strtoupper(trim($code));
            if($code===''||preg_match('/^(?=.*[0-9])[A-Z0-9]+(?:-[A-Z0-9]+)*$/',$code)!==1)continue;
            if(preg_match('/^1\d{10}$/',$code)===1)continue;
            if(preg_match('/^(?:JT|YT|SF|STO?|ZTO|YD|JD|DPK)[0-9A-Z]{8,}$/i',$code)===1)continue;
            $codes[]=$code;
        }
    }
    return array_values(array_unique($codes));
}

function extract_local_station_address(string $text): string
{
    $patterns=[
        '/(?:取件地址|领取地址|驿站地址|地址)\s*[:：]\s*([^,，。;；\n]{3,120})/u',
        '/(?:请到|前往)\s*([^,，。;；\n]{3,120}?)(?=取件|领取|凭码|$)/u',
        '/(?:已到达|已送达|已到|到达|送达|存放于|暂存于)\s*([^,，。;；\n]{3,120})/u',
    ];
    foreach($patterns as $pattern)if(preg_match($pattern,$text,$m)===1){
        $value=trim($m[1]);
        $value=(string)preg_replace('/(?:取件码|取货码|提货码|领取码|请及时|请尽快).*$/u','',$value);
        if($value!=='')return trim($value);
    }
    return '';
}

function parse_pickup_sms(string $raw): array
{
    $text = normalize_sms_text($raw);
    $ignored = preg_match('/(?:验证码|登录码|校验码|动态码|支付码).{0,12}[0-9]{4,8}/u', $text) === 1
        && preg_match('/(?:取件码|取货码|提货码|领取码|凭码|取件号|货架号)/u', $text) !== 1;
    if ($ignored) {
        return ['status' => 'ignored', 'codes' => [], 'station' => '', 'address'=>'', 'courier' => '', 'confidence' => 0, 'normalized_text' => $text];
    }

    $codes = extract_local_pickup_codes($text);

    $station = '';
    $patterns = [
        '/(?:已|包裹已)?到达([^,，。;；]{2,30}?)(?=,|，|。|;|；|取件码|取货码|提货码|凭码|取件号|请凭)/u',
        '/(?:存放于|请到)([^,，。;；]{2,30}?)(?=,|，|。|;|；|取件码|取货码|提货码|凭码|取件号|请凭)/u',
        '/(?:包裹|快递)已到([^,，。;；]{2,40}?)(?=,|，|。|;|；|取件码|取货码|提货码|凭码|取件号|请凭)/u',
    ];
    foreach ($patterns as $pattern) {
        if (preg_match($pattern, $text, $match) === 1) {
            $candidate = trim($match[1], " \t\n\r\0\x0B:：");
            $candidate = preg_replace('/^(?:了|至|到)/u', '', $candidate) ?? $candidate;
            if ($candidate !== '') {
                $station = $candidate;
                break;
            }
        }
    }

    $address=extract_local_station_address($raw);
    $courier = '';
    foreach (['顺丰速运','顺丰快递','中通快递','圆通速递','圆通快递','申通快递','韵达快递','极兔速递','极兔快递','中国邮政','邮政快递','京东快递','德邦快递'] as $name) {
        if (str_contains($text, $name)) {
            $courier = $name;
            break;
        }
    }
    if($courier==='')foreach(['顺丰','中通','圆通','申通','韵达','极兔','邮政','京东','德邦'] as $name)if(str_contains($text,$name)){$courier=$name;break;}

    $hasPickupSemantic = preg_match('/(?:包裹|快递|取件|领取|驿站|丰巢|兔喜|菜鸟|已到|待取)/u', $text) === 1;
    $status = $codes !== [] && $hasPickupSemantic ? 'parsed' : ($hasPickupSemantic ? 'needs_review' : 'ignored');
    $confidence = $status==='parsed' ? (($station !== ''||$address!=='') ? 95 : 85) : ($status === 'needs_review' ? 40 : 0);

    return [
        'status' => $status,
        'codes' => $codes,
        'station' => $station,
        'address' => $address,
        'courier' => $courier,
        'confidence' => $confidence,
        'normalized_text' => $text,
    ];
}
