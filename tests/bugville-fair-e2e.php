<?php

declare(strict_types=1);

/**
 * AI LAB HUB — наскрізний тест Глави 3, Етап I (Рівень 8 «Ярмарок», місії 8.1–8.5) через HTTP (public/bv-api.php).
 *   php tests/bugville-fair-e2e.php [http://ai-lab-hub.test]
 * Гість чесно проходить Глави 1–2 і Рівень 7 (bugville-unlock-helper), далі для кожної місії: сторінка й JSON без
 * відповідей, сміттєвий ввід, «здати» до знахідки, хибна дія з поясненням, правильні дії, 3 зірки, закритий токен.
 * Рівень 9 не стартує. Тестові спроби видаляються. Лише CLI.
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

$jar = (string) tempnam(sys_get_temp_dir(), 'bvf');
$csrfOf = static fn(string $html) => preg_match('/name="csrf-token" content="([a-f0-9]{64})"/', $html, $m) === 1 ? $m[1] : '';
$seedOf = static fn(string $tok) => (string) $pdo->query('SELECT seed FROM bv_attempts WHERE token = ' . $pdo->quote($tok))->fetchColumn();

try {
    echo "1. Гість проходить Глави 1–2 і Рівень 7\n";
    $played = bvt_unlock($base, $jar, $pdo, 801);
    check($played >= 35, "пройдено місій: {$played}");
    $home = bvt_http($jar, $base . '/bugville-classic.php?ch=3')['body'];
    check(str_contains($home, 'bugville-mission.php?m=801') && !str_contains($home, 'bugville-mission.php?m=802'), 'карта Глави 3: 8.1 відкрита, 8.2 закрита');

    $gens = [801 => 'board_smoke', 802 => 'board_regression', 803 => 'run_cases', 804 => 'run_explore', 805 => 'report_summary'];
    $types = [801 => 'board_scene', 802 => 'board_scene', 803 => 'run_scene', 804 => 'run_scene', 805 => 'report_scene'];
    $n = 2;
    foreach ($gens as $mid => $gen) {
        echo "{$n}. Місія {$mid}\n";
        $n++;
        $page = bvt_http($jar, $base . '/bugville-mission.php?m=' . $mid);
        $csrf = $csrfOf($page['body']);
        check($page['code'] === 200 && !preg_match('/bug_defs|"answer"|"kinds"|"status":|bug_kinds|seed/i', $page['body']), "сторінка {$mid} відкривається, без правил варіанта");
        $call = static fn(array $d) => bvt_http($jar, $base . '/bv-api.php', json_encode($d), ['Content-Type: application/json', 'X-CSRF-Token: ' . $csrf, 'Origin: ' . $base]);
        $st = $call(['action' => 'start', 'mission' => $mid]);
        $tok = (string) ($st['json']['token'] ?? '');
        $GLOBALS['BVT_TOKENS'][] = $tok;
        $sc = $st['json']['scene'] ?? [];
        check($tok !== '' && ($sc['type'] ?? '') === $types[$mid], "start {$mid} → " . ($sc['type'] ?? '?') . ' (' . ($sc['mode'] ?? '?') . ')');
        check(!preg_match('/"answer"|"kinds"|bug_defs|"show"|"status"|bug_kinds|kid_off|"ok":\d/', $st['body']), 'JSON старту без відповідей');
        $r = bv_scene_rules($gen, $seedOf($tok), $mid);
        $act = static fn(string $op, mixed $in) => $call(['action' => 'scene_act', 'token' => $tok, 'op' => $op, 'input' => $in])['json'];
        $moves = bvt_moves($r);

        $junkOp = ['board_scene' => 'board', 'run_scene' => 'run', 'report_scene' => 'build'][$r['type']];
        $junk = $act($junkOp, $r['type'] === 'run_scene' ? ['a' => ['x'], 'c' => '1'] : ($r['type'] === 'board_scene' ? ['at' => array_fill(0, count($r['cards']), 'zzz')] : ['count' => 99, 'verdict' => 0, 'next' => 0]));
        check(($junk['ok'] ?? true) === false && ($junk['error'] ?? '') === 'too_long', 'сміттєвий ввід відхилено');
        $early = $call(['action' => 'scene_finish', 'token' => $tok])['json'];
        check(($early['error'] ?? '') === 'not_enough', 'здати до знахідки — not_enough');

        // Хибна дія
        if ($r['type'] === 'board_scene') {
            $at = $r['answer'];
            $a = (int) array_search($mid === 801 ? 'smoke' : 'again', $at, true);
            $b = (int) array_search($mid === 801 ? 'later' : 'skip', $at, true);
            [$at[$a], $at[$b]] = [$at[$b], $at[$a]];
            $w = $act('board', ['at' => $at]);
        } elseif ($r['type'] === 'report_scene') {
            $right = $moves[0][1];
            $right['verdict'] = ($right['verdict'] + 1) % 3;
            $w = $act('build', $right);
        } elseif ($r['mode'] === 'run') {
            $pre = $act('mark', ['marks' => $r['status']]);
            check(str_contains((string) ($pre['reaction']['text'] ?? ''), 'Спершу виконайте'), 'позначки без виконаних кроків не приймаються');
            foreach (array_slice($moves, 0, -1) as [$op, $in]) {
                $x = $act($op, $in);
            }
            check(($x['reaction']['result'] ?? '') === 'info' && ($x['reaction']['ran'] ?? 0) === 4 && str_starts_with((string) ($x['reaction']['text'] ?? ''), 'Каса:'),
                'кроки 4 тест-кейсів виконано на касі');
            $wrong = $r['status'];
            $wrong[0] = $wrong[0] === 'pass' ? 'fail' : 'pass';
            $w = $act('mark', ['marks' => $wrong]);
        } else {
            $act('run', ['a' => '1', 'c' => '0']);
            $w = $act('flag', []);
        }
        $wj = json_encode($w, JSON_UNESCAPED_UNICODE);
        check(($w['reaction']['result'] ?? '') === 'useless' && ($w['found'] ?? 1) === 0 && trim((string) ($w['reaction']['text'] ?? '')) !== '',
            'хибна дія: майстер не прийняв і пояснив');
        check(!preg_match('/"answer"|"status"|bug_kinds/', $wj), 'реакція не розкриває відповідей');

        foreach ($r['type'] === 'run_scene' && $r['mode'] === 'run' ? [end($moves)] : $moves as [$op, $in]) {
            $ok = $act($op, $in);
        }
        check(($ok['can_submit'] ?? false) === true && ($ok['found'] ?? 0) === count($r['bugs']), 'правильні дії → знайдено ' . ($ok['found'] ?? 0) . ' з ' . count($r['bugs']));
        $fin = $call(['action' => 'scene_finish', 'token' => $tok])['json'];
        check(($fin['ok'] ?? false) === true && (int) ($fin['stars'] ?? 0) === 3 && trim((string) ($fin['explain'] ?? '')) !== '',
            'здано: 3 зірки, розбір: ' . mb_substr((string) ($fin['explain'] ?? ''), 0, 40));
        $again = $act($moves[0][0], $moves[0][1]);
        check(($again['ok'] ?? true) === false, 'після здачі токен закрито');
    }
    echo "{$n}. Що далі\n";
    $page = bvt_http($jar, $base . '/bugville-classic.php?ch=3');
    $csrf = $csrfOf($page['body']);
    $s = bvt_http($jar, $base . '/bv-api.php', json_encode(['action' => 'start', 'mission' => 901]),
        ['Content-Type: application/json', 'X-CSRF-Token: ' . $csrf, 'Origin: ' . $base])['json'];
    check(($s['ok'] ?? false) === true && ($s['scene']['type'] ?? '') === 'spec_scene', '9.1 відкрилася після 8.5: ' . ($s['error'] ?? ($s['scene']['type'] ?? '')));
} catch (Throwable $e) {
    check(false, 'виняток: ' . $e->getMessage());
} finally {
    bvt_cleanup($pdo);
    @unlink($jar);
}

echo "\nПеревірок: {$total}, збоїв: {$fails}\n";
exit($fails === 0 ? 0 : 1);
