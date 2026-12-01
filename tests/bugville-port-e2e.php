<?php

declare(strict_types=1);

/**
 * AI LAB HUB — наскрізний тест Глави 4, Етап L (Рівень 10 «Порт», місії 10.1–10.5) через HTTP.
 *   php tests/bugville-port-e2e.php [http://ai-lab-hub.test]
 * Гість чесно проходить Глави 1–3 (bugville-unlock-helper), далі для кожної місії: сторінка й JSON без відповідей,
 * сміттєвий ввід, «здати» до знахідки, хибна дія з поясненням, правильні дії, зірки, закритий токен.
 * Карта Глави 4: привітання шляху Middle, будинки Порт / Обсерваторія / Міст, Рівні 11–12 «скоро», іспит Порту — e=110.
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

$jar = (string) tempnam(sys_get_temp_dir(), 'bvt');
$csrfOf = static fn(string $html) => preg_match('/name="csrf-token" content="([a-f0-9]{64})"/', $html, $m) === 1 ? $m[1] : '';
$seedOf = static fn(string $tok) => (string) $pdo->query('SELECT seed FROM bv_attempts WHERE token = ' . $pdo->quote($tok))->fetchColumn();

try {
    echo "1. Гість проходить Глави 1–3\n";
    $played = bvt_unlock($base, $jar, $pdo, 1001);
    check($played >= 45, "пройдено місій: {$played}");
    $home = bvt_http($jar, $base . '/bugville.php')['body'];
    check(str_contains($home, 'bugville.php?ch=4') && str_contains($home, 'Планування перевірок'), 'вкладка «Глава 4. Планування перевірок»');
    check(str_contains($home, 'шляху Middle') && str_contains($home, 'bugville-mission.php?m=1001'), 'привітання шляху Middle й кнопка до 10.1');
    check(str_contains($home, 'Порт') && str_contains($home, 'Обсерваторія') && str_contains($home, 'Міст'), 'будинки Порт / Обсерваторія / Міст');
    check(!str_contains($home, 'bugville-mission.php?m=1002') && !str_contains($home, 'bugville-mission.php?m=1101'), '10.2 закрита, Рівень 11 — без посилань');
    // Пул іспиту Порту (9110) зʼявиться в Етапі O; до того — «готується», і жодного посилання на Junior (e=10) з картки Порту.
    check(str_contains($home, 'Іспит рівня — готується') && !str_contains($home, 'bugville-exam.php?e=10"'), 'іспит Порту готується (9010 лишається за Junior)');
    check(!preg_match('~Глава 4\. Планування перевірок <span class="bvh-chip is-muted">скоро~u', $home), 'Глави 4 немає серед «скоро»');
    $ex = bvt_http($jar, $base . '/bugville-exam.php?e=110');
    check($ex['code'] === 200 && str_contains($ex['body'], 'Порт'), 'сторінка іспиту e=110 — «Порт»');
    $ex10 = bvt_http($jar, $base . '/bugville-exam.php?e=10');
    check($ex10['code'] === 200 && str_contains($ex10['body'], 'Junior'), 'e=10 — як і раніше підсумковий Junior');

    $gens = [1001 => 'table_decision', 1002 => 'state_ferry', 1003 => 'spec_pairs', 1004 => 'board_guess', 1005 => 'board_usecase'];
    $types = [1001 => 'table_scene', 1002 => 'state_scene', 1003 => 'spec_scene', 1004 => 'board_scene', 1005 => 'board_scene'];
    $n = 2;
    foreach ($gens as $mid => $gen) {
        echo "{$n}. Місія {$mid}\n";
        $n++;
        $page = bvt_http($jar, $base . '/bugville-mission.php?m=' . $mid);
        $csrf = $csrfOf($page['body']);
        check($page['code'] === 200 && !preg_match('/bug_defs|"answer"|"kinds"|"combos"|"cells"|seed|wrong_target/i', $page['body']), "сторінка {$mid} відкривається, без правил варіанта");
        $call = static fn(array $d) => bvt_http($jar, $base . '/bv-api.php', json_encode($d), ['Content-Type: application/json', 'X-CSRF-Token: ' . $csrf, 'Origin: ' . $base]);
        $st = $call(['action' => 'start', 'mission' => $mid]);
        $tok = (string) ($st['json']['token'] ?? '');
        $GLOBALS['BVT_TOKENS'][] = $tok;
        $sc = $st['json']['scene'] ?? [];
        check($tok !== '' && ($sc['type'] ?? '') === $types[$mid], "start {$mid} → " . ($sc['type'] ?? '?') . ' (' . ($sc['mode'] ?? '?') . ')');
        check(!preg_match('/"answer"|"kinds"|bug_defs|"show"|"cells"|"combos"|"bug":|illegal|wrong_target/', $st['body']), 'JSON старту без відповідей');
        $r = bv_scene_rules($gen, $seedOf($tok), $mid);
        $act = static fn(string $op, mixed $in) => $call(['action' => 'scene_act', 'token' => $tok, 'op' => $op, 'input' => $in])['json'];
        $moves = bvt_moves($r);

        [$junkOp, $junkIn] = match ($r['type']) {
            'spec_scene' => ['spec', ['picks' => [0, 0]]],
            'board_scene' => ['board', ['at' => array_fill(0, count($r['cards']), 'zzz')]],
            'table_scene' => ['check', [[99, 99]]],
            default => ['press', ['a' => 'fly']],
        };
        $junk = $act($junkOp, $junkIn);
        check(($junk['ok'] ?? true) === false && ($junk['error'] ?? '') === 'too_long', 'сміттєвий ввід відхилено');
        $early = $call(['action' => 'scene_finish', 'token' => $tok])['json'];
        check(($early['error'] ?? '') === 'not_enough', 'здати до знахідки — not_enough');

        switch ($mid) {
            case 1001:
                $row = $r['bug_defs'][0]['cells'][0][0];
                $w = $act('check', [[($row + 1) % 8, 3]]);
                break;
            case 1002:   // кнопка, якої біля причалу немає (і це не поломка), — «Це поломка!» хибне
                $ref = $r['bug']['from'] === 'dock' && $r['bug']['action'] === 'moor' ? 'cancel' : 'moor';
                $p = $act('press', ['a' => $ref]);
                check(str_contains((string) ($p['reaction']['text'] ?? ''), 'Не можна') && ($p['reaction']['now'] ?? '') === 'Біля причалу', 'пульт відмовив: «Не можна», стан той самий');
                $w = $act('flag', []);
                break;
            case 1003:
                $w = $act('spec', ['picks' => array_slice($moves[0][1]['picks'], 0, 5)]);
                break;
            default:
                $at = $r['answer'];
                $a = (int) array_search($mid === 1004 ? 'first' : 'm1', $at, true);
                $b = (int) array_search($mid === 1004 ? 'later' : 'a1', $at, true);
                [$at[$a], $at[$b]] = [$at[$b], $at[$a]];
                $w = $act('board', ['at' => $at]);
        }
        $wj = json_encode($w, JSON_UNESCAPED_UNICODE);
        check(($w['reaction']['result'] ?? '') === 'useless' && ($w['found'] ?? 1) === 0 && trim((string) ($w['reaction']['text'] ?? '')) !== '',
            'хибна дія: майстер не прийняв і пояснив — ' . mb_substr((string) ($w['reaction']['text'] ?? ''), 0, 60));
        check(!preg_match('/"answer"|"kinds"|"combos"|"cells"|wrong_target|illegal/', $wj), 'реакція не розкриває відповідей');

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
        $mp = bvt_http($jar, $base . '/bugville-mission.php?m=' . $mid)['body'];
        check(str_contains($mp, 'data-word') || str_contains($mp, bv_world_missions()[$mid]['word']), "сторінка місії згадує слово «" . bv_world_missions()[$mid]['word'] . '»');
    }
    echo "{$n}. Рівень 10 пройдено\n";
    $home = bvt_http($jar, $base . '/bugville.php?ch=4')['body'];
    check(substr_count($home, 'class="bvh-again" href="bugville-mission.php?m=10') === 5, 'усі 5 місій Порту — «Ще раз»');
    check(str_contains($home, 'bugville-mission.php?m=1101') && !str_contains($home, 'bugville-mission.php?m=1201'), 'відкрито 11.1, Рівень 12 ще будується');
    $words = bvt_http($jar, $base . '/bugville-words.php')['body'];
    check($words !== '' && http_response_code() !== 500, 'Книга слів відкривається');
} catch (Throwable $e) {
    check(false, 'виняток: ' . $e->getMessage());
} finally {
    bvt_cleanup($pdo);
    @unlink($jar);
}

echo "\nУсього перевірок: {$total}, хибних: {$fails}\n";
exit($fails === 0 ? 0 : 1);
