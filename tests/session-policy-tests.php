<?php

declare(strict_types=1);

/**
 * Тести політики сесій (app/session-policy.php, app/auth.php, cron/sessions-gc.php).
 *   php tests/session-policy-tests.php [http://ai-lab-hub.test]
 * Без адреси — лише модульні тести; з адресою — ще й перевірка кукі сесії на живих сторінках.
 */

require_once __DIR__ . '/../app/session-policy.php';

$pass = 0;
$fail = 0;
$ok = static function (bool $cond, string $name) use (&$pass, &$fail): void {
    if ($cond) {
        $pass++;
        echo "  OK   $name\n";
    } else {
        $fail++;
        echo "  FAIL $name\n";
    }
};

echo "Боти за User-Agent\n";
$bots = [
    '', 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; GPTBot/1.2; +https://openai.com/gptbot)',
    'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)', 'Mozilla/5.0 (compatible; bingbot/2.0)',
    'Mozilla/5.0 (compatible; AhrefsBot/7.0)', 'facebookexternalhit/1.1', 'curl/8.4.0', 'python-requests/2.31',
    'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/120.0 Safari/537.36',
    'TelegramBot (like TwitterBot)', 'Mozilla/5.0 (compatible; ClaudeBot/1.0)',
];
foreach ($bots as $ua) {
    $ok(session_is_bot_ua($ua), 'бот: ' . ($ua === '' ? '(порожній)' : substr($ua, 0, 60)));
}
$people = [
    'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36',
    'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1',
    'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_6) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Safari/605.1.15',
    'Mozilla/5.0 (Linux; Android 14; SM-S918B) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Mobile Safari/537.36',
    'Mozilla/5.0 (X11; Ubuntu; Linux x86_64; rv:133.0) Gecko/20100101 Firefox/133.0',
];
foreach ($people as $ua) {
    $ok(!session_is_bot_ua($ua), 'людина: ' . substr($ua, 0, 60));
}

echo "Коли сесію не заводити\n";
$gpt = 'Mozilla/5.0 (compatible; GPTBot/1.2)';
$chrome = $people[0];
$ok(session_should_skip(['REQUEST_METHOD' => 'GET', 'HTTP_USER_AGENT' => $gpt], [], 'PHPSESSID'), 'бот, GET, без кукі → без сесії');
$ok(session_should_skip(['REQUEST_METHOD' => 'HEAD', 'HTTP_USER_AGENT' => $gpt], [], 'PHPSESSID'), 'бот, HEAD, без кукі → без сесії');
$ok(!session_should_skip(['REQUEST_METHOD' => 'GET'], [], 'PHPSESSID'), 'порожній User-Agent, GET → сесія (власні скрипти й тести)');
$ok(!session_should_skip(['REQUEST_METHOD' => 'GET', 'HTTP_USER_AGENT' => $gpt], ['PHPSESSID' => 'abc'], 'PHPSESSID'), 'бот із кукі сесії → сесія як завжди');
$ok(session_should_skip(['REQUEST_METHOD' => 'GET', 'HTTP_USER_AGENT' => $gpt], ['PHPSESSID' => ''], 'PHPSESSID'), 'порожня кукі сесії вважається відсутньою');
$ok(!session_should_skip(['REQUEST_METHOD' => 'POST', 'HTTP_USER_AGENT' => $gpt], [], 'PHPSESSID'), 'бот, POST → сесія (форми не ламаємо)');
$ok(!session_should_skip(['REQUEST_METHOD' => 'GET', 'HTTP_USER_AGENT' => $chrome], [], 'PHPSESSID'), 'людина, GET, без кукі → сесія');

echo "Цінні файли сесій\n";
$ok(session_file_is_valuable('user_id|i:5;role|s:5:"admin";'), 'user_id на початку');
$ok(session_file_is_valuable('lang|s:2:"uk";user_id|i:5;'), 'user_id після іншого ключа');
$ok(session_file_is_valuable('promo|a:1:{s:1:"x";i:1;}bv_guest|a:2:{s:2:"xp";i:10;s:1:"l";i:1;}'), 'bv_guest після масиву');
$ok(!session_file_is_valuable('lang|s:2:"uk";geo_ip_cc|s:2:"UA";ad_popup|a:0:{}'), 'анонімна сесія без входу');
$ok(!session_file_is_valuable('msg|s:12:"xuser_id|abc";'), 'user_id| усередині рядка — не вхід');
$ok(!session_file_is_valuable('promo|a:1:{s:7:"user_id";i:3;}'), 'вкладений ключ user_id — не вхід');

echo "Прибирання (тимчасова тека)\n";
$dir = sys_get_temp_dir() . '/alh-sess-test-' . bin2hex(random_bytes(4));
mkdir($dir, 0700, true);
$now = time();
$mk = static function (string $name, string $data, int $ageSec) use ($dir, $now): void {
    file_put_contents($dir . '/' . $name, $data);
    touch($dir . '/' . $name, $now - $ageSec);
};
$mk('sess_anon_old', 'lang|s:2:"uk";', 4 * 86400);
$mk('sess_anon_fresh', 'lang|s:2:"uk";', 2 * 86400);
$mk('sess_user_old', 'user_id|i:7;', 20 * 86400);
$mk('sess_guest_old', 'bv_guest|a:1:{s:2:"xp";i:5;}', 10 * 86400);
$mk('sess_empty_old', '', 2 * 3600);
$mk('sess_empty_fresh', '', 600);
$mk('not_a_session.txt', 'x', 30 * 86400);
$s = session_gc_anonymous($dir, $now);
$left = array_values(array_diff(scandir($dir), ['.', '..']));
sort($left);
$ok($s['deleted'] === 2, 'видалено 2 (стара анонімна + старий порожній), отримано ' . $s['deleted']);
$ok($left === ['not_a_session.txt', 'sess_anon_fresh', 'sess_empty_fresh', 'sess_guest_old', 'sess_user_old'], 'лишилися вхід, гість, свіжі й чужий файл');
$ok($s['kept_valuable'] === 2 && $s['kept_fresh'] === 2 && $s['errors'] === 0 && $s['scanned'] === 6, 'лічильники: ' . json_encode($s));
$s2 = session_gc_anonymous($dir . '/missing', $now);
$ok($s2['errors'] === 1 && $s2['deleted'] === 0, 'немає теки — помилка в лічильнику, без винятку');
array_map('unlink', glob($dir . '/*'));
rmdir($dir);

$base = rtrim($argv[1] ?? '', '/');
if ($base !== '') {
    echo "Живий сайт: $base\n";
    $get = static function (string $url, string $ua, string $method = 'GET', ?string $cookie = null): array {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_USERAGENT => $ua,
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_NOBODY => $method === 'HEAD', CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => $cookie !== null ? ['Cookie: ' . $cookie] : []]);
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, '');
        }
        $raw = (string) curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $hsize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);
        $headers = substr($raw, 0, $hsize);
        preg_match('~^Set-Cookie:\s*PHPSESSID=([^;]+)~mi', $headers, $m);

        return ['code' => $code, 'sid' => $m[1] ?? null, 'body' => substr($raw, $hsize)];
    };
    foreach (['/', '/catalog.php', '/donate.php', '/login.php', '/bugville.php'] as $p) {
        $r = $get($base . $p, $gpt);
        $ok($r['code'] === 200 && $r['sid'] === null, "GPTBot $p: 200 без кукі сесії (код {$r['code']})");
        $ok(!preg_match('~Fatal error|Warning:|Notice:|Deprecated:~', $r['body']), "GPTBot $p: без помилок PHP");
    }
    $r = $get($base . '/login.php', $chrome);
    $ok($r['code'] === 200 && $r['sid'] !== null, 'Chrome /login.php: кукі сесії ставиться');
    $sid = $r['sid'];
    if ($sid !== null) {
        $r2 = $get($base . '/login.php', $gpt, 'GET', 'PHPSESSID=' . $sid);
        $ok($r2['code'] === 200, 'бот з наявною кукі сесії: сторінка 200');
    }
    $r = $get($base . '/login.php', 'curl/8.4.0', 'POST');
    $ok($r['sid'] !== null, 'POST без кукі (навіть від curl) — сесія стартує');
}

echo "\nУсього: " . ($pass + $fail) . ", провалено: $fail\n";
exit($fail > 0 ? 1 : 0);
