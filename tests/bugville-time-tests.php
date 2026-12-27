<?php

declare(strict_types=1);

/**
 * AI LAB HUB — час у «Багвілі» завжди за Europe/Kyiv, хоч який пояс у пристрою гравця чи сервера (взимку UTC+2, влітку UTC+3).
 *   php tests/bugville-time-tests.php      (потрібен node; без бази й мережі)
 */

require_once __DIR__ . '/../app/bugville/bv-leaderboard.php';

$bad = 0;
$check = static function (bool $ok, string $what) use (&$bad): void {
    echo ($ok ? '  OK   ' : '  FAIL ') . $what . "\n";
    $bad += $ok ? 0 : 1;
};

foreach (['UTC', 'America/New_York', 'Asia/Tokyo'] as $tz) {
    date_default_timezone_set($tz);
    $w = bv_lb_bounds('2026-12-28');   // понеділок: підсумок тижня 21–27 грудня
    $s = bv_lb_bounds('2027-07-02');
    $m = bv_lb_bounds('2027-04-01');   // у березні переведено годинник
    $check(bv_lb_fmt_time('2026-12-26 22:05:02') === '27.12.2026, 00:05' && bv_lb_fmt_time('2027-06-30 21:05:02') === '01.07.2027, 00:05', "сервер у {$tz}: «Оновлено» 00:05 взимку й улітку");
    $check($w['cutoff'] === '2026-12-27 22:00:00' && $w['periods']['week'] === ['start' => '2026-12-21', 'from' => '2026-12-20 22:00:00'], "сервер у {$tz}: день і тиждень — від півночі за Києвом");
    $check($s['cutoff'] === '2027-07-01 21:00:00' && $s['periods']['month']['from'] === '2027-06-30 21:00:00', "сервер у {$tz}: липень починається о 21:00 UTC (літній час)");
    $check($m['periods']['month']['from'] === '2027-02-28 22:00:00' && $m['cutoff'] === '2027-03-31 21:00:00', "сервер у {$tz}: березень — від зимової півночі до літньої");
}

$game = (string) file_get_contents(__DIR__ . '/../public/assets/js/bugville-places/game.js');
$old = str_replace("\r\n", "\n", (string) file_get_contents(__DIR__ . '/../public/assets/js/bugville.js'));
preg_match('/^const KYIV=.*$/m', $game, $k);
preg_match('/^const kyivTime=.*$/m', $game, $t);
preg_match('/^ {12}function kyivZone\(\).*?^ {12}function localTime\(utc\) \{.*?^ {12}\}/ms', $old, $l);
$js = ($k[0] ?? '') . "\n" . ($t[0] ?? '') . "\n" . ($l[0] ?? '') . "\n"
    . "console.log([kyivTime('2026-12-26 22:05:02','uk'),kyivTime('2027-06-30 21:05:02','uk'),kyivTime('2026-12-26 22:05:02','en'),localTime('2020-01-15 22:30:00'),localTime('2020-07-15 21:30:00')].join('|'))";
$file = (string) tempnam(sys_get_temp_dir(), 'bvt');
file_put_contents($file, $js);
foreach (['UTC', 'America/New_York', 'Asia/Tokyo', 'Europe/Kiev'] as $tz) {
    putenv('TZ=' . $tz);
    $o = explode('|', trim((string) shell_exec('node ' . escapeshellarg($file))));
    $check(count($o) === 5 && str_contains($o[0], '27 грудня') && str_contains($o[0], '00:05') && str_contains($o[1], '1 липня') && str_contains($o[1], '00:05')
        && str_contains($o[2], '27 December') && str_contains($o[2], '00:05'), "пристрій у {$tz}: рейтинг нової гри — 00:05 взимку й улітку");
    $check(($o[3] ?? '') === '16 січня, 00:30' && ($o[4] ?? '') === '16 липня, 00:30', "пристрій у {$tz}: час повтору іспиту — за Києвом");
}
@unlink($file);

echo $bad === 0 ? "PASS\n" : "FAIL {$bad}\n";
exit($bad === 0 ? 0 : 1);
