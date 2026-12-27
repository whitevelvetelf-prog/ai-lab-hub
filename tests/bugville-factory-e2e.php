<?php

declare(strict_types=1);

/**
 * AI LAB HUB — наскрізний тест Глави 5, Етап R (Рівень 15 «Фабрика», місії 15.1–15.5, екран після глави) через HTTP.
 *   php tests/bugville-factory-e2e.php [http://ai-lab-hub.test]
 * Гість чесно проходить Глави 1–4 і Рівні 13–14 (bugville-unlock-helper), далі для кожної місії: сторінка й JSON без відповідей,
 * сміттєвий ввід, «здати» до знахідки, хибна дія з поясненням, правильні дії, зірки, закритий токен. Тестові спроби видаляються. Лише CLI.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$base = rtrim($argv[1] ?? 'http://ai-lab-hub.test', '/');
/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../app/bugville/bv-scene-play.php';
require_once __DIR__ . '/../app/bugville/bv-i18n.php';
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
$leak = '/"answer"|"kinds"|bug_defs|"show"|"cells"|"why"|"order_say"|"swap_pairs"/';

try {
    echo "1. Гість проходить Глави 1–4 і Рівні 13–14\n";
    $played = bvt_unlock($base, $jar, $pdo, 1501);
    check($played >= 70, "пройдено місій: {$played}");
    $home = bvt_http($jar, $base . '/bugville-classic.php?ch=5')['body'];
    check(str_contains($home, 'bugville-mission.php?m=1501') && !str_contains($home, 'bugville-mission.php?m=1502'), 'карта Глави 5: 15.1 відкрита, 15.2 закрита');
    check(!str_contains($home, 'bvh-reveal5-h'), 'екрана після глави ще немає');

    $gens = [1501 => 'board_robot', 1502 => 'board_script', 1503 => 'spec_assert', 1504 => 'table_flaky', 1505 => 'table_pipeline'];
    $types = [1501 => 'board_scene', 1502 => 'board_scene', 1503 => 'spec_scene', 1504 => 'table_scene', 1505 => 'table_scene'];
    $n = 2;
    foreach ($gens as $mid => $gen) {
        echo "{$n}. Місія {$mid}\n";
        $n++;
        $page = bvt_http($jar, $base . '/bugville-mission.php?m=' . $mid);
        $csrf = $csrfOf($page['body']);
        check($page['code'] === 200 && !preg_match('/bug_defs|"answer"|"kinds"|"goal"|seed/i', $page['body']), "сторінка {$mid} відкривається, без правил варіанта");
        $call = static fn(array $d) => bvt_http($jar, $base . '/bv-api.php', json_encode($d), ['Content-Type: application/json', 'X-CSRF-Token: ' . $csrf, 'Origin: ' . $base]);
        $st = $call(['action' => 'start', 'mission' => $mid]);
        $tok = (string) ($st['json']['token'] ?? '');
        $GLOBALS['BVT_TOKENS'][] = $tok;
        $sc = $st['json']['scene'] ?? [];
        check($tok !== '' && ($sc['type'] ?? '') === $types[$mid], "start {$mid} → " . ($sc['type'] ?? '?') . ' (' . ($sc['mode'] ?? '?') . ')');
        check(!preg_match($leak, $st['body']), 'JSON старту без відповідей');
        $r = bv_scene_rules($gen, $seedOf($tok), $mid);
        $act = static fn(string $op, mixed $in) => $call(['action' => 'scene_act', 'token' => $tok, 'op' => $op, 'input' => $in])['json'];
        $moves = bvt_moves($r);

        [$junkOp, $junkIn] = match ($r['type']) {
            'board_scene' => ['board', ['at' => array_fill(0, count($r['cards']), 'zzz')]],
            'spec_scene' => ['spec', ['x' => 1]],
            default => ['check', [[99, 99]]],
        };
        $junk = $act($junkOp, $junkIn);
        check(($junk['ok'] ?? true) === false && ($junk['error'] ?? '') === 'too_long', 'сміттєвий ввід відхилено');
        $early = $call(['action' => 'scene_finish', 'token' => $tok])['json'];
        check(($early['error'] ?? '') === 'not_enough', 'здати до знахідки — not_enough');

        switch ($r['type']) {
            case 'board_scene':   // робота для людини — роботові; розмита картка — серед кроків
                $at = array_values($r['answer']);
                $i = (int) array_search($mid === 1501 ? 'robot' : 'p5', $at, true);
                $j = (int) array_search($mid === 1501 ? 'hand' : 'aside', $at, true);
                [$at[$i], $at[$j]] = [$at[$j], $at[$i]];
                $w = $act('board', ['at' => $at]);
                break;
            case 'table_scene':
                $w = $act('check', [[$r['bug_defs'][0]['cells'][0][0] === 0 ? 1 : 0, 0]]);
                break;
            default:   // автотест із точною перевіркою
                $w = $act('spec', ['pick' => ($r['answer']['pick'] + 1) % 5]);
        }
        if ($w !== null) {
            $wj = json_encode($w, JSON_UNESCAPED_UNICODE);
            check(($w['reaction']['result'] ?? '') === 'useless' && ($w['found'] ?? 1) === 0 && trim((string) ($w['reaction']['text'] ?? '')) !== '',
                'хибна дія: майстер не прийняв і пояснив — ' . mb_substr((string) ($w['reaction']['text'] ?? ''), 0, 60));
            check(!preg_match($leak, $wj), 'реакція не розкриває відповідей');
        }

        foreach ($moves as [$op, $in]) {
            $ok = $act($op, $in);
        }
        $need = count($r['bugs']);
        check(($ok['can_submit'] ?? false) === true && ($ok['found'] ?? 0) === $need, 'правильні дії → знайдено ' . ($ok['found'] ?? 0) . " з {$need}");
        check(trim((string) ($ok['reaction']['bug']['say'] ?? '')) !== '', 'картка знахідки з поясненням: ' . mb_substr((string) ($ok['reaction']['bug']['title'] ?? ''), 0, 40));
        $fin = $call(['action' => 'scene_finish', 'token' => $tok])['json'];
        check(($fin['ok'] ?? false) === true && (int) ($fin['stars'] ?? 0) >= 1 && trim((string) ($fin['explain'] ?? '')) !== '',
            'здано: ' . (int) ($fin['stars'] ?? 0) . ' зірки, розбір: ' . mb_substr((string) ($fin['explain'] ?? ''), 0, 50));
        $again = $act($moves[0][0], $moves[0][1]);
        check(($again['ok'] ?? true) === false, 'після здачі токен закрито');
        $mp = bvt_http($jar, $base . '/bugville-mission.php?m=' . $mid)['body'];
        check(str_contains($mp, bv_world_missions()[$mid]['word']), 'сторінка місії згадує слово «' . bv_world_missions()[$mid]['word'] . '»');
    }
    echo "{$n}. Рівень 15 і Главу 5 пройдено\n";
    $home = bvt_http($jar, $base . '/bugville-classic.php?ch=5')['body'];
    check(substr_count($home, 'class="bvh-again" href="bugville-mission.php?m=15') === 5, 'усі 5 місій Фабрики — «Ще раз»');
    check(str_contains($home, 'bvh-reveal5-h') && str_contains($home, 'QA engineer'), 'екран після глави: «Тепер ви бачите, що відбувається за екраном», QA engineer');
    // Екрани після всіх пройдених глав і привітання мають англійську (сторінка гостя без прогресу їх не показує).
    $GLOBALS['BV_TR_LOG'] = [];
    foreach (['bugville-classic.php?ch=1', 'bugville-classic.php?ch=2', 'bugville-classic.php?ch=3', 'bugville-classic.php?ch=4', 'bugville-classic.php?ch=5', 'bugville-classic.php?tab=rating', 'bugville-words.php',
        'bugville-mission.php?m=1505', 'bugville-workshop.php', 'bugville-exam.php?e=115'] as $c) {
        bv_tr_html(bvt_http($jar, $base . '/' . $c)['body'], 'en');
    }
    $miss = array_diff(array_keys($GLOBALS['BV_TR_LOG']), bv_tr_js_literals());   // уривки рядків скрипта — у bugville-js-en-tests
    check($miss === [], 'місто з пройденими главами: усе має англійську' . ($miss === [] ? '' : ' — бракує ' . count($miss) . ': ' . implode(' | ', $miss)));
    $ex = bvt_http($jar, $base . '/bugville-exam.php?e=115');
    check($ex['code'] === 200 && str_contains($ex['body'], 'Фабрика'), 'сторінка іспиту e=115 — «Фабрика»');
} catch (Throwable $e) {
    check(false, 'виняток: ' . $e->getMessage());
} finally {
    bvt_cleanup($pdo);
    @unlink($jar);
}

echo "\nУсього перевірок: {$total}, хибних: {$fails}\n";
exit($fails === 0 ? 0 : 1);
