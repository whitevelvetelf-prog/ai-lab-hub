<?php

declare(strict_types=1);

/**
 * AI LAB HUB — наскрізний тест Глави 4, Етап N (Рівень 12 «Міст», місії 12.1–12.5) через HTTP.
 *   php tests/bugville-bridge-e2e.php [http://ai-lab-hub.test]
 * Гість чесно проходить Глави 1–3 і Рівні 10–11 (bugville-unlock-helper), далі для кожної місії: сторінка й JSON без
 * відповідей, сміттєвий ввід, «здати» до знахідки, хибна дія з поясненням, правильні дії, зірки, закритий токен.
 * Після 12.5 — підсумковий екран Глави 4 (слово test design). Тестові спроби видаляються. Лише CLI.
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

$jar = (string) tempnam(sys_get_temp_dir(), 'bvt');
$csrfOf = static fn(string $html) => preg_match('/name="csrf-token" content="([a-f0-9]{64})"/', $html, $m) === 1 ? $m[1] : '';
$seedOf = static fn(string $tok) => (string) $pdo->query('SELECT seed FROM bv_attempts WHERE token = ' . $pdo->quote($tok))->fetchColumn();

try {
    echo "1. Гість проходить Глави 1–3 і Рівні 10–11\n";
    $played = bvt_unlock($base, $jar, $pdo, 1201);
    check($played >= 55, "пройдено місій: {$played}");
    $home = bvt_http($jar, $base . '/bugville-classic.php?ch=4')['body'];
    check(str_contains($home, 'bugville-mission.php?m=1201') && !str_contains($home, 'bugville-mission.php?m=1202') && !str_contains($home, 'bvh-reveal4-h'), 'карта Глави 4: 12.1 відкрита, 12.2 закрита, підсумкового екрана ще немає');

    $gens = [1201 => 'board_unit', 1202 => 'table_integration', 1203 => 'spec_acceptance', 1204 => 'table_performance', 1205 => 'board_usability'];
    $types = [1201 => 'board_scene', 1202 => 'table_scene', 1203 => 'spec_scene', 1204 => 'table_scene', 1205 => 'board_scene'];
    $n = 2;
    foreach ($gens as $mid => $gen) {
        echo "{$n}. Місія {$mid}\n";
        $n++;
        $page = bvt_http($jar, $base . '/bugville-mission.php?m=' . $mid);
        $csrf = $csrfOf($page['body']);
        check($page['code'] === 200 && !preg_match('/bug_defs|"answer"|"kinds"|"cells"|seed|plan_|imp_/i', $page['body']), "сторінка {$mid} відкривається, без правил варіанта");
        $call = static fn(array $d) => bvt_http($jar, $base . '/bv-api.php', json_encode($d), ['Content-Type: application/json', 'X-CSRF-Token: ' . $csrf, 'Origin: ' . $base]);
        $st = $call(['action' => 'start', 'mission' => $mid]);
        $tok = (string) ($st['json']['token'] ?? '');
        $GLOBALS['BVT_TOKENS'][] = $tok;
        $sc = $st['json']['scene'] ?? [];
        check($tok !== '' && ($sc['type'] ?? '') === $types[$mid], "start {$mid} → " . ($sc['type'] ?? '?') . ' (' . ($sc['mode'] ?? '?') . ')');
        check(!preg_match('/"answer"|"kinds"|bug_defs|"show"|"cells"|"ok":\d|plan_|imp_/', $st['body']), 'JSON старту без відповідей');
        $r = bv_scene_rules($gen, $seedOf($tok), $mid);
        $act = static fn(string $op, mixed $in) => $call(['action' => 'scene_act', 'token' => $tok, 'op' => $op, 'input' => $in])['json'];
        $moves = bvt_moves($r);

        [$junkOp, $junkIn] = match ($r['type']) {
            'board_scene' => ['board', ['at' => array_fill(0, count($r['cards']), 'zzz')]],
            'table_scene' => ['check', [[99, 99]]],
            default => ['spec', ['pick' => 'x']],
        };
        $junk = $act($junkOp, $junkIn);
        check(($junk['ok'] ?? true) === false && ($junk['error'] ?? '') === 'too_long', 'сміттєвий ввід відхилено');
        $early = $call(['action' => 'scene_finish', 'token' => $tok])['json'];
        check(($early['error'] ?? '') === 'not_enough', 'здати до знахідки — not_enough');

        switch ($r['type']) {
            case 'board_scene':
                $at = $r['answer'];
                $p1 = $mid === 1201 ? 'unit' : 'bug';
                $a = (int) array_search($p1, $at, true);
                $b = (int) array_search($p1 === 'unit' ? 'together' : 'ux', $at, true);
                [$at[$a], $at[$b]] = [$at[$b], $at[$a]];
                $w = $act('board', ['at' => $at]);
                break;
            case 'table_scene':
                $row = $r['bug_defs'][0]['cells'][0][0];
                $w = $act('check', [[($row + 1) % (count($r['rows']) - 1), 0]]);
                break;
            default:
                $w = $act('spec', ['pick' => ($r['answer']['pick'] + 1) % 5]);
        }
        $wj = json_encode($w, JSON_UNESCAPED_UNICODE);
        check(($w['reaction']['result'] ?? '') === 'useless' && ($w['found'] ?? 1) === 0 && trim((string) ($w['reaction']['text'] ?? '')) !== '',
            'хибна дія: майстер не прийняв і пояснив — ' . mb_substr((string) ($w['reaction']['text'] ?? ''), 0, 60));
        check(!preg_match('/"answer"|"kinds"|"cells"|plan_|imp_/', $wj), 'реакція не розкриває відповідей');

        foreach ($moves as [$op, $in]) {
            $ok = $act($op, $in);
        }
        check(($ok['can_submit'] ?? false) === true && ($ok['found'] ?? 0) === 1, 'правильні дії → знайдено ' . ($ok['found'] ?? 0) . ' з 1');
        check(trim((string) ($ok['reaction']['bug']['say'] ?? '')) !== '', 'картка знахідки з поясненням: ' . mb_substr((string) ($ok['reaction']['bug']['title'] ?? ''), 0, 40));
        $fin = $call(['action' => 'scene_finish', 'token' => $tok])['json'];
        check(($fin['ok'] ?? false) === true && (int) ($fin['stars'] ?? 0) >= 1 && trim((string) ($fin['explain'] ?? '')) !== '',
            'здано: ' . (int) ($fin['stars'] ?? 0) . ' зірки, розбір: ' . mb_substr((string) ($fin['explain'] ?? ''), 0, 50));
        $again = $act($moves[0][0], $moves[0][1]);
        check(($again['ok'] ?? true) === false, 'після здачі токен закрито');
    }
    echo "{$n}. Глава 4 пройдена\n";
    $home = bvt_http($jar, $base . '/bugville-classic.php?ch=4')['body'];
    check(substr_count($home, 'class="bvh-again" href="bugville-mission.php?m=12') === 5, 'усі 5 місій Мосту — «Ще раз»');
    check(str_contains($home, 'bvh-reveal4-h') && str_contains($home, 'test design'), 'підсумковий екран Глави 4 зі словом test design');
    $h3 = bvt_http($jar, $base . '/bugville-classic.php?ch=3')['body'];
    check(!str_contains($h3, 'bvh-reveal4-h'), 'на сторінці Глави 3 підсумку Глави 4 немає');
} catch (Throwable $e) {
    check(false, 'виняток: ' . $e->getMessage());
} finally {
    bvt_cleanup($pdo);
    @unlink($jar);
}

echo "\nУсього перевірок: {$total}, хибних: {$fails}\n";
exit($fails === 0 ? 0 : 1);
