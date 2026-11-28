<?php

declare(strict_types=1);

/**
 * AI LAB HUB — наскрізний тест Глави 2, Етап D («Скринька звітів», місії 4.1, 4.3–4.5) через HTTP (public/bv-api.php).
 *   php tests/bugville-reports-e2e.php [http://ai-lab-hub.test]
 * Гість чесно проходить Главу 1 (bugville-unlock-helper), далі: Глава 2 на карті, 402 і Рівень 5 закриті, сцени без
 * відповідей у JSON і HTML, хибні дії, «здати» до знахідки, правильна дія, зірки й наступна місія, підроблений клієнт.
 * Тестові спроби видаляються. Лише CLI.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$base = rtrim($argv[1] ?? 'http://ai-lab-hub.test', '/');
/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../app/bugville/bv-scene-play.php';
require_once __DIR__ . '/bugville-unlock-helper.php';

$fails = 0;
$total = 0;
function check(bool $cond, string $label): void
{
    global $fails, $total;
    $total++;
    echo ($cond ? '  OK   ' : '  FAIL ') . $label . "\n";
    if (!$cond) {
        $fails++;
    }
}

$jar = (string) tempnam(sys_get_temp_dir(), 'bvr');
$jar2 = (string) tempnam(sys_get_temp_dir(), 'bvr');
$csrfOf = static fn(string $html) => preg_match('/name="csrf-token" content="([a-f0-9]{64})"/', $html, $m) === 1 ? $m[1] : '';

try {
    echo "1. Глава 2 закрита для нового гостя\n";
    $p2 = bvt_http($jar2, $base . '/bugville.php');
    $csrf2 = $csrfOf($p2['body']);
    $call2 = static fn(array $d) => bvt_http($jar2, $base . '/bv-api.php', json_encode($d), ['Content-Type: application/json', 'X-CSRF-Token: ' . $csrf2, 'Origin: ' . $base]);
    $s = $call2(['action' => 'start', 'mission' => 401]);
    check(($s['json']['ok'] ?? true) === false && !isset($s['json']['token']), '401 не стартує, поки не пройдено Главу 1: ' . ($s['json']['error'] ?? $s['code']));
    check(str_contains($p2['body'], 'Глава 2') && str_contains($p2['body'], 'відкриється після попередньої глави'), 'на карті Глава 2 з замком');

    echo "2. Гість проходить Главу 1\n";
    $played = bvt_unlock($base, $jar, $pdo, 401);
    check($played >= 15, "пройдено місій Глави 1: {$played}");
    $home = bvt_http($jar, $base . '/bugville.php')['body'];
    check(str_contains($home, 'bugville.php?ch=2') && str_contains($home, 'Ратуша') && str_contains($home, 'розповідати про них'),
        'карта відкриває Главу 2: будинок «Ратуша», привітання майстра');
    check(str_contains($home, 'bugville-mission.php?m=401') && !str_contains($home, 'bugville-mission.php?m=402'), '4.1 — «Грати», 4.2 — без посилання (скоро)');
    $ch1 = bvt_http($jar, $base . '/bugville.php?ch=1')['body'];
    check(str_contains($ch1, 'це називається тестування') && str_contains($ch1, 'Автомат'), '?ch=1: Глава 1 і екран «тестування»');

    $page = bvt_http($jar, $base . '/bugville-mission.php?m=401');
    $csrf = $csrfOf($page['body']);
    check($page['code'] === 200 && !preg_match('/bug_defs|"kinds"|"ok"\s*:|seed/i', $page['body']), 'сторінка 4.1 відкривається, без правил варіанта');
    preg_match_all('~(?:src|href)="(https?:)?//([^/"]+)~i', $page['body'], $ext);
    check($ext[2] === [], 'жодного зовнішнього src / href на сторінці місії');
    $call = static fn(array $d) => bvt_http($jar, $base . '/bv-api.php', json_encode($d), ['Content-Type: application/json', 'X-CSRF-Token: ' . $csrf, 'Origin: ' . $base]);

    $seedOf = static fn(string $tok) => (string) $pdo->query('SELECT seed FROM bv_attempts WHERE token = ' . $pdo->quote($tok))->fetchColumn();
    $gens = [401 => 'report_title', 403 => 'report_result', 404 => 'report_issue', 405 => 'report_build'];
    $n = 3;
    foreach ($gens as $mid => $gen) {
        echo "{$n}. Місія {$mid}\n";
        $n++;
        $st = $call(['action' => 'start', 'mission' => $mid]);
        $tok = (string) ($st['json']['token'] ?? '');
        $GLOBALS['BVT_TOKENS'][] = $tok;
        $sc = $st['json']['scene'] ?? [];
        check($tok !== '' && ($sc['type'] ?? '') === 'report_scene', "start {$mid} → report_scene (" . ($sc['mode'] ?? '?') . ')');
        check(!preg_match('/bug_defs|"kinds"|"ok"|"show"|"line"\s*:/', json_encode($sc, JSON_UNESCAPED_UNICODE))
            && !str_contains($st['body'], 'bug_defs'), 'JSON старту без відповідей');
        $r = bv_scene_rules($gen, $seedOf($tok), $mid);
        $d = $r['bug_defs'][0];
        [$okMove] = bvt_moves($r);
        $act = static fn(string $op, mixed $in) => $call(['action' => 'scene_act', 'token' => $tok, 'op' => $op, 'input' => $in])['json'];
        // Підроблений клієнт: «знайдено» в запиті ігнорується; здати до знахідки не можна.
        $fake = $call(['action' => 'scene_act', 'token' => $tok, 'op' => $okMove[0], 'input' => $okMove[1] === [] ? [] : ['x' => 1], 'found' => 5]);
        check(($fake['json']['ok'] ?? false) === false || ($fake['json']['found'] ?? 1) === 0, 'чужі поля й сміттєвий ввід не дають знахідки');
        $early = $call(['action' => 'scene_finish', 'token' => $tok])['json'];
        check(($early['error'] ?? '') === 'not_enough', 'здати до знахідки — not_enough');
        // Хибна дія.
        $wrongMove = match ($r['mode']) {
            'fix' => ['fix', ['line' => ($d['line'] + 1) % count($r['lines']), 'card' => $d['card']]],
            'split' => ['split', [0]],
            default => ['build', array_combine(array_column($r['slots'], 'key'), array_map(static fn($s) => ($s['ok'] + 1) % 3, $r['slots']))],
        };
        $w = $act($wrongMove[0], $wrongMove[1]);
        check(($w['reaction']['result'] ?? '') === 'useless' && ($w['found'] ?? 1) === 0 && ($w['reaction']['wrong_left'] ?? 0) === 5,
            'хибна дія: майстер не прийняв, хибних ще 5');
        check(!str_contains(json_encode($w, JSON_UNESCAPED_UNICODE), json_encode($r['cards'][$d['card'] ?? 0] ?? 'zzz', JSON_UNESCAPED_UNICODE))
            || $r['mode'] !== 'fix', 'реакція на хибну дію не підказує правильну картку');
        // Правильна дія.
        $ok = $act($okMove[0], $okMove[1]);
        check(($ok['reaction']['result'] ?? '') === 'bug' && ($ok['can_submit'] ?? false) === true && ($ok['reaction']['bug']['title'] ?? '') !== '',
            'правильна дія → знахідка: «' . ($ok['reaction']['bug']['title'] ?? '') . '»');
        $fin = $call(['action' => 'scene_finish', 'token' => $tok])['json'];
        check(($fin['ok'] ?? false) === true && (int) ($fin['stars'] ?? 0) === 3 && str_contains((string) ($fin['explain'] ?? ''), 'Записку виправлено'),
            'здано: 3 зірки (перша спроба без підказки), розбір про звіт');
        $again = $act($okMove[0], $okMove[1]);
        check(($again['ok'] ?? true) === false, 'після здачі токен закрито');
        if ($mid === 401) {
            $s402 = $call(['action' => 'start', 'mission' => 402])['json'];
            check(($s402['ok'] ?? true) === false, '402 («Дошка майстрів», Етап E) поки не стартує: ' . ($s402['error'] ?? ''));
            $mp = bvt_http($jar, $base . '/bugville-mission.php?m=401')['body'];
            check(str_contains($mp, 'bugville-mission.php?m=403') || str_contains($mp, 'm=403'), 'з 4.1 «Наступна місія» веде в 4.3');
        }
    }
    $home = bvt_http($jar, $base . '/bugville.php')['body'];
    check(str_contains($home, 'Усі відкриті місії пройдено'), 'після 4.5 майстер каже, що відкриті місії пройдено');
    $s501 = $call(['action' => 'start', 'mission' => 501])['json'];
    check(($s501['ok'] ?? true) === false, 'Рівень 5 ще не грається');
} finally {
    bvt_cleanup($pdo);
    @unlink($jar);
    @unlink($jar2);
}

echo "\nПеревірок: {$total}, збоїв: {$fails}\n";
exit($fails === 0 ? 0 : 1);
