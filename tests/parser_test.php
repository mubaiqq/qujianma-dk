<?php
declare(strict_types=1);

require __DIR__ . '/../includes/sms_parser.php';

$failures = 0;
function check(mixed $actual, mixed $expected, string $name): void {
    global $failures;
    if ($actual !== $expected) {
        $failures++;
        fwrite(STDERR, "FAIL {$name}\nExpected: " . var_export($expected, true) . "\nActual:   " . var_export($actual, true) . "\n");
    } else {
        echo "PASS {$name}\n";
    }
}

check(normalize_sender('8613715100971'), '+8613715100971', '86 prefix receives plus');
check(normalize_sender('+8613715100971'), '+8613715100971', 'existing plus remains');
check(normalize_sender(' 8613715100971 '), '+8613715100971', 'outer spaces trimmed');
check(normalize_sender('10690001'), '10690001', '106 service number unchanged');
check(normalize_sender('兔喜生活'), '兔喜生活', 'named sender unchanged');
check(normalize_sender(''), '', 'empty sender unchanged');

$sample = '【兔喜生活】您有包裹已到达火车站店，取件码为3-4-400946，地址:通达小区55号（原火车站菜鸟驿站）';
$result = parse_pickup_sms($sample);
check($result['codes'], ['3-4-400946'], 'real Tuxi code parsed');
check($result['station'], '火车站店', 'real Tuxi station parsed');
check($result['status'], 'parsed', 'real Tuxi sample parsed status');

$multi = parse_pickup_sms('您的包裹已到达城北驿站，取件码：A1-2056、3-2-6518，请及时领取');
check($multi['codes'], ['A1-2056', '3-2-6518'], 'multiple codes parsed');
check($multi['station'], '城北驿站', 'station before code parsed');

$verify = parse_pickup_sms('验证码123456，用于登录，5分钟内有效，请勿泄露');
check($verify['status'], 'ignored', 'login verification SMS ignored');
check($verify['codes'], [], 'verification digits not pickup code');

$review = parse_pickup_sms('【兔喜生活】您的包裹已经到店，请尽快领取');
check($review['status'], 'needs_review', 'pickup semantic without code needs review');
check($review['codes'], [], 'review message has no invented code');

$huanmao = parse_pickup_sms('【欢猫驿站】您的中国邮政包裹已到通达小区63号韵达超市，请凭8-3-376取件');
check($huanmao['codes'], ['8-3-376'], 'code after 请凭 parsed');
check($huanmao['station'], '通达小区63号韵达超市', 'station before 请凭 parsed');
check($huanmao['status'], 'parsed', 'Huanmao sample directly parsed');

$shentong = parse_pickup_sms('【申通快递】包裹已到火车站楼梯口下面客车进站口对面圆通速递妈妈驿站，凭B-10-6377取货');
check($shentong['codes'], ['B-10-6377'], 'code after 凭 parsed');
check($shentong['station'], '火车站楼梯口下面客车进站口对面圆通速递妈妈驿站', 'long station before 凭 parsed');
check($shentong['status'], 'parsed', 'Shentong sample directly parsed');

$xss = parse_pickup_sms('<script>alert(1)</script> 取件码为X-100');
check($xss['codes'], ['X-100'], 'parser handles HTML-shaped raw text');

if ($failures > 0) {
    fwrite(STDERR, "\n{$failures} test(s) failed\n");
    exit(1);
}
echo "\nAll parser tests passed\n";
