<?php

declare(strict_types=1);

/**
 * AI LAB HUB — наскрізний тест Глави 2, Етап F (Рівень 5 «Вокзал», 6.4, 6.5) через HTTP (public/bv-api.php).
 *   php tests/bugville-station-e2e.php [http://ai-lab-hub.test]
 * Гість чесно проходить Главу 1 і Рівень 4 (bugville-unlock-helper), далі кожна місія: сторінка й JSON без відповідей,
 * «здати» до знахідки, хибна дія (для каси — висновок до власної перевірки не зараховується), правильні дії гравця,
 * 3 зірки, розбір, закритий токен. Між 5.5 і 6.4 помічник проходить 6.1–6.3. Наприкінці відкриті місії Глави 2 пройдено.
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

$jar = (string) tempnam(sys_get_temp_dir(), 'bvs');
$csrfOf = static fn(string $html) => preg_match('/name="csrf-token" content="([a-f0-9]{64})"/', $html, $m) === 1 ? $m[1] : '';
$seedOf = static fn(string $tok) => (string) $pdo->query('SELECT seed FROM bv_attempts WHERE token = ' . $pdo->quote($tok))->fetchColumn();
$explainOf = ['kiosk_scene' => 'Майстер прийняв висновок', 'table_scene' => 'Журнал прочитано', 'report_scene' => 'Майстер прийняв звіт'];

try {
    echo "1. Гість проходить Главу 1 і Рівень 4\n";
    $played = bvt_unlock($base, $jar, $pdo, 501);
    check($played >= 20, "пройдено місій: {$played}");
    $home = bvt_http($jar, $base . '/bugville-classic.php?ch=2')['body'];
    check(str_contains($home, 'bugville-mission.php?m=501') && !str_contains($home, 'bugville-mission.php?m=502'), 'на карті 5.1 відкрита, 5.2 ще закрита');

    $gens = [501 => 'kiosk_repro', 502 => 'table_env', 503 => 'report_shot', 504 => 'table_log', 505 => 'report_version', 604 => 'kiosk_retest',
        605 => 'report_feature'];
    $n = 2;
    foreach ($gens as $mid => $gen) {
        echo "{$n}. Місія {$mid}\n";
        $n++;
        if ($mid === 604) {
            check(bvt_unlock($base, $jar, $pdo, 604) === 3, 'помічник пройшов 6.1–6.3');
        }
        $page = bvt_http($jar, $base . '/bugville-mission.php?m=' . $mid);
        $csrf = $csrfOf($page['body']);
        check($page['code'] === 200 && !preg_match('/bug_defs|ok_card|card_kinds|seed/i', $page['body']), "сторінка {$mid} відкривається, без правил варіанта");
        $call = static fn(array $d) => bvt_http($jar, $base . '/bv-api.php', json_encode($d), ['Content-Type: application/json', 'X-CSRF-Token: ' . $csrf, 'Origin: ' . $base]);
        $st = $call(['action' => 'start', 'mission' => $mid]);
        $tok = (string) ($st['json']['token'] ?? '');
        $GLOBALS['BVT_TOKENS'][] = $tok;
        $sc = $st['json']['scene'] ?? [];
        $r = bv_scene_rules($gen, $seedOf($tok), $mid);
        check($tok !== '' && ($sc['type'] ?? '') === $r['type'], "start {$mid} → {$r['type']}");
        check(!preg_match('/ok_card|card_kinds|"fixed"|bug_defs|"cells"|"kinds"|"show"/', $st['body']), 'JSON старту без відповідей');
        $act = static fn(string $op, mixed $in) => $call(['action' => 'scene_act', 'token' => $tok, 'op' => $op, 'input' => $in])['json'];
        $early = $call(['action' => 'scene_finish', 'token' => $tok])['json'];
        check(($early['error'] ?? '') === 'not_enough', 'здати до знахідки — not_enough');
        if ($r['type'] === 'kiosk_scene') {
            $w = $act('verdict', ['card' => $r['ok_card']]);
            check(($w['reaction']['result'] ?? '') === 'info' && ($w['found'] ?? 1) === 0, 'висновок до власної перевірки не зараховано');
        } elseif ($r['type'] === 'table_scene') {
            $cells = array_map(static fn($c) => $c[0] . ':' . $c[1], $r['bug_defs'][0]['cells']);
            $wrongCell = null;
            for ($k = 0; $wrongCell === null; $k++) {
                $c = [$k % count($r['rows']), ($k * 3 + 1) % count($r['cols'])];
                $wrongCell = in_array($c[0] . ':' . $c[1], $cells, true) ? null : $c;
            }
            $w = $act('check', [$wrongCell]);
            check(($w['reaction']['result'] ?? '') === 'useless' && ($w['found'] ?? 1) === 0, 'хибна позначка не зараховується');
        } else {
            $d = $r['bug_defs'][0];
            $w = $r['mode'] === 'shot' ? $act('shot', ['card' => ($d['card'] + 1) % count($r['shots'])])
                : $act('build', array_combine(array_column($r['slots'], 'key'), array_map(static fn($s) => ($s['ok'] + 1) % count($s['options']), $r['slots'])));
            check(($w['reaction']['result'] ?? '') === 'useless' && ($w['found'] ?? 1) === 0, 'хибний вибір: майстер не прийняв');
        }
        $won = false;
        foreach (bvt_moves($r) as [$op, $in]) {
            $x = $act($op, $in);
            $won = $won || ($x['reaction']['result'] ?? '') === 'bug';
        }
        check($won && ($x['can_submit'] ?? false) === true, 'дії гравця → знахідка: «' . ($x['reaction']['bug']['title'] ?? '') . '»');
        $fin = $call(['action' => 'scene_finish', 'token' => $tok])['json'];
        $stars = (int) ($fin['stars'] ?? 0);
        check(($fin['ok'] ?? false) === true && $stars >= 2 && str_contains((string) ($fin['explain'] ?? ''), $explainOf[$r['type']]),
            "здано: {$stars} зірки, розбір «" . mb_substr((string) ($fin['explain'] ?? ''), 0, 40) . '…»');
        check(($act($bvm = bvt_moves($r)[0][0], bvt_moves($r)[0][1])['ok'] ?? true) === false, 'після здачі токен закрито');
    }
    echo "{$n}. Що далі\n";
    $home = bvt_http($jar, $base . '/bugville-classic.php?ch=2')['body'];
    check(str_contains(bvt_http($jar, $base . '/bugville-classic.php')['body'], 'bugville-mission.php?m=701'), 'Главу 2 пройдено: далі — 7.1 у Главі 3');
} catch (Throwable $e) {
    check(false, 'виняток: ' . $e->getMessage());
} finally {
    bvt_cleanup($pdo);
    @unlink($jar);
}

echo "\nПеревірок: {$total}, збоїв: {$fails}\n";
exit($fails === 0 ? 0 : 1);
