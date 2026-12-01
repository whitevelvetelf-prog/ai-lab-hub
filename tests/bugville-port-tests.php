<?php

declare(strict_types=1);

/**
 * AI LAB HUB — тест Рівня 10 «Порт» (Глава 4, Етап L) без БД:
 * 10.1 decision (таблиця рішень), 10.2 state («Карта станів», пульт порому), 10.3 pairs («Книга вимог»),
 * 10.4 guess і 10.5 usecase («Дошка майстрів»). Генератори, публічний вигляд без відповідей, правильні й хибні дії
 * з поясненнями, сміття, детермінованість; світ (1001–1005 граються, 1101+ — «скоро»), слова, номери іспитів.
 *   php tests/bugville-port-tests.php
 * Лише CLI.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../app/bugville/bv-scene-play.php';
require_once __DIR__ . '/../app/bugville/bv-world.php';
require_once __DIR__ . '/../app/bugville/bv-words.php';
require_once __DIR__ . '/../app/bugville/bv-exam.php';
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

function play(array $r, array $st, string $op, mixed $in): array
{
    $fn = ['board_scene' => ['bv_board_clean', 'bv_scene_board_act'], 'spec_scene' => ['bv_spec_clean', 'bv_scene_spec_act'],
        'table_scene' => ['bv_table_clean', 'bv_scene_table_act'], 'state_scene' => ['bv_state_clean', 'bv_scene_state_act']][$r['type']];
    $c = $fn[0]($r, $op, $in);

    return $c === null ? [null, $st] : $fn[1]($r, $st, $op, $c);
}

$N = 400;

// ---------- 10.1 decision ----------
echo "\n== 1001 table_decision ({$N} варіантів) ==\n";
$bad = ['shape' => 0, 'leak' => 0, 'rule' => 0, 'solve' => 0, 'wrong' => 0, 'det' => 0];
$rowsSeen = [];
for ($i = 0; $i < $N; $i++) {
    $r = bv_scene_rules('table_decision', "t1001-{$i}", 1001);
    if ($r !== bv_scene_rules('table_decision', "t1001-{$i}", 1001)) {
        $bad['det']++;
    }
    if (count($r['rows']) !== 8 || count($r['cols']) !== 4 || count($r['bugs']) !== 1 || $r['kind'] !== 'decision') {
        $bad['shape']++;
    }
    $js = json_encode(bv_scene_public($r), JSON_UNESCAPED_UNICODE);
    if (str_contains($js, 'bug_defs') || str_contains($js, '"cells"') || str_contains($js, 'За правилами')) {
        $bad['leak']++;
    }
    // Незалежна перевірка: рахуємо знижку за правилами з підпису й шукаємо єдиний хибний рядок.
    preg_match('/клубу — знижка (\d+)%, у вихідні — (\d+)%\. Дитина — (\d+)%/u', $r['caption'], $m);
    $wrongRows = [];
    foreach ($r['rows'] as $k => [$club, $we, $child, $disc]) {
        $want = max($club === 'так' ? ($we === 'так' ? (int) $m[2] : (int) $m[1]) : 0, $child === 'так' ? (int) $m[3] : 0);
        if ((int) $disc !== $want) {
            $wrongRows[] = $k;
        }
    }
    $bugRow = $r['bug_defs'][0]['cells'][0][0];
    if ($wrongRows !== [$bugRow]) {
        $bad['rule']++;
    }
    $rowsSeen[$bugRow] = true;
    [$x] = play($r, bv_scene_initial_state($r), 'check', [[$bugRow, 3]]);
    if (($x['result'] ?? '') !== 'bug' || !str_contains($x['bug']['say'] ?? '', 'decision table')) {
        $bad['solve']++;
    }
    [$x, $st] = play($r, bv_scene_initial_state($r), 'check', [[($bugRow + 1) % 8, 3]]);
    if (($x['result'] ?? '') !== 'useless' || (int) $st['u'] !== 1) {
        $bad['wrong']++;
    }
}
foreach ($bad as $k => $v) {
    check($v === 0, "1001: {$k} — хиб: {$v}");
}
check(count($rowsSeen) === 7, '1001: хибним буває кожен рядок, крім «ні · ні · ні» (' . count($rowsSeen) . ' з 7)');
$sum = bv_scene_summary($r, play($r, bv_scene_initial_state($r), 'check', [[$bugRow, 0]])[1]);
check(str_contains(bv_scene_explain($sum, 'table_scene', $r), 'Таблиця рішень'), '1001: розбір про таблицю рішень');

// ---------- 10.2 state ----------
echo "\n== 1002 state_ferry ({$N} варіантів) ==\n";
$bad = ['shape' => 0, 'leak' => 0, 'path' => 0, 'solve' => 0, 'refuse' => 0, 'legal' => 0, 'noflag' => 0, 'det' => 0, 'once' => 0];
$kinds = [];
for ($i = 0; $i < $N; $i++) {
    $r = bv_scene_rules('state_ferry', "t1002-{$i}", 1002);
    if ($r !== bv_scene_rules('state_ferry', "t1002-{$i}", 1002)) {
        $bad['det']++;
    }
    $kinds[$r['bug']['kind'] . ':' . $r['bug']['from'] . ':' . $r['bug']['action']] = true;
    $pub = bv_scene_public($r);
    $js = json_encode($pub, JSON_UNESCAPED_UNICODE);
    if (count($pub['schema']) !== 5 || count($pub['actions']) !== 5 || $pub['type'] !== 'state_scene' || $pub['start'] !== 'Біля причалу') {
        $bad['shape']++;
    }
    if (str_contains($js, '"bug"') || str_contains($js, 'bug_defs') || str_contains($js, 'illegal') || str_contains($js, 'wrong_target')) {
        $bad['leak']++;
    }
    // Флаг до будь-якого натискання — підказка, без штрафу.
    [$x, $st] = play($r, bv_scene_initial_state($r), 'flag', []);
    if (($x['result'] ?? '') !== 'info' || (int) ($st['wr'] ?? 0) !== 0) {
        $bad['noflag']++;
    }
    // Правильний шлях: дійти до стану, натиснути кнопку з поломкою, «Це поломка!».
    $st = bv_scene_initial_state($r);
    foreach (bvt_state_path('dock', $r['bug']['from']) as $a) {
        [$x, $st] = play($r, $st, 'press', ['a' => $a]);
    }
    if (($st['st'] ?? 'dock') !== $r['bug']['from']) {
        $bad['path']++;
    }
    [$x, $st] = play($r, $st, 'press', ['a' => $r['bug']['action']]);
    [$x, $st] = play($r, $st, 'flag', []);
    if (($x['result'] ?? '') !== 'bug' || !str_contains($x['bug']['say'] ?? '', 'state') || bv_scene_summary($r, $st)['found'] !== 1) {
        $bad['solve']++;
    }
    [$x2] = play($r, $st, 'flag', []);
    if (($x2['result'] ?? '') !== 'info') {
        $bad['once']++;
    }
    // Відмова (кнопки немає на схемі й це не поломка) → «Це поломка!» хибне, з поясненням «правильно відмовив».
    $st = bv_scene_initial_state($r);
    $refAct = $r['bug']['from'] === 'dock' && $r['bug']['action'] === 'moor' ? 'unload' : 'moor';   // «Причалити» біля причалу
    if ($r['bug']['from'] === 'dock' && $r['bug']['action'] === $refAct) {
        $refAct = 'cancel';
    }
    [$x, $st] = play($r, $st, 'press', ['a' => $refAct]);
    [$x, $st] = play($r, $st, 'flag', []);
    if (($x['result'] ?? '') !== 'useless' || !str_contains($x['text'], 'правильно відмовив') || ($st['st'] ?? '') !== 'dock' || (int) $st['wr'] !== 1) {
        $bad['refuse']++;
    }
    // Дозволений перехід за схемою (якщо він не поломковий) → хибне «Це поломка!» з поясненням «є на схемі».
    if (!($r['bug']['from'] === 'dock' && $r['bug']['action'] === 'open')) {
        [$x, $st] = play($r, bv_scene_initial_state($r), 'press', ['a' => 'open']);
        [$x, $st] = play($r, $st, 'flag', []);
        if (($x['result'] ?? '') !== 'useless' || !str_contains($x['text'], 'є на схемі')) {
            $bad['legal']++;
        }
    }
}
foreach ($bad as $k => $v) {
    check($v === 0, "1002: {$k} — хиб: {$v}");
}
check(count($kinds) === count(BV_STATE_BUGS), '1002: трапляються всі ' . count(BV_STATE_BUGS) . ' поломок (' . count($kinds) . ')');
// Кожна поломка відрізняється від схеми: illegal — дії немає; wrong_target — веде в інший стан.
$schemaOk = true;
foreach (BV_STATE_BUGS as [$k, $f, $a, $t]) {
    $want = bv_state_target($f, $a);
    $schemaOk = $schemaOk && ($k === 'illegal' ? $want === null : ($want !== null && $want !== $t));
}
check($schemaOk, '1002: кожна поломка справді суперечить схемі');
check(play($r, bv_scene_initial_state($r), 'press', ['a' => 'fly'])[0] === null, '1002: невідома кнопка — сміття');
check(play($r, bv_scene_initial_state($r), 'press', ['a' => 'open', 'x' => 1])[0] === null, '1002: зайвий ключ — сміття');
check(play($r, bv_scene_initial_state($r), 'flag', ['a' => 'open'])[0] === null, '1002: «Це поломка!» з даними — сміття');
check(play($r, bv_scene_initial_state($r), 'board', ['at' => []])[0]['result'] === 'info', '1002: чужа дія — підказка');
// Блок після 6 хибних «Це поломка!».
$st = bv_scene_initial_state($r);
$locked = false;
for ($k = 0; $k < 7; $k++) {
    [$x, $st] = play($r, $st, 'press', ['a' => $r['bug']['from'] === 'dock' && $r['bug']['action'] === 'unload' ? 'cancel' : 'unload']);
    [$x, $st] = play($r, $st, 'flag', []);
    $locked = $locked || ($x['locked'] ?? false);
}
check($locked && ($x['result'] ?? '') === 'info', '1002: після 6 хибних «Це поломка!» пульт заблоковано');
$sum = bv_scene_summary($r, $st);
check(str_contains(bv_scene_explain($sum, 'state_scene', $r), 'Схема станів'), '1002: розбір про схему станів');

// ---------- 10.3 pairs ----------
echo "\n== 1003 spec_pairs ({$N} варіантів) ==\n";
$bad = ['shape' => 0, 'leak' => 0, 'solve' => 0, 'miss' => 0, 'many' => 0, 'all' => 0, 'det' => 0];
for ($i = 0; $i < $N; $i++) {
    $r = bv_scene_rules('spec_pairs', "t1003-{$i}", 1003);
    if ($r !== bv_scene_rules('spec_pairs', "t1003-{$i}", 1003)) {
        $bad['det']++;
    }
    if (count($r['values']) !== 12 || count(array_unique($r['values'])) !== 12 || $r['mode'] !== 'pairs' || count($r['reqs']) !== 4) {
        $bad['shape']++;
    }
    $pub = bv_scene_public($r);
    $js = json_encode($pub, JSON_UNESCAPED_UNICODE);
    if (str_contains($js, 'combos') || str_contains($js, '"answer"') || $pub['pairs_min'] !== 6 || $pub['select'] !== 'none') {
        $bad['leak']++;
    }
    $good = bvt_pairs_pick($r['answer']['combos']);
    [$x] = play($r, bv_scene_initial_state($r), 'spec', ['picks' => $good]);
    if (count($good) !== 6 || ($x['result'] ?? '') !== 'bug' || !str_contains($x['bug']['say'] ?? '', 'pairwise')) {
        $bad['solve']++;
    }
    [$x] = play($r, bv_scene_initial_state($r), 'spec', ['picks' => array_slice($good, 0, 5)]);
    if (($x['result'] ?? '') !== 'useless' || !str_contains($x['text'], 'Не трапляється')) {
        $bad['miss']++;
    }
    $plus = array_values(array_diff(range(0, 11), $good));
    [$x] = play($r, bv_scene_initial_state($r), 'spec', ['picks' => array_merge($good, [$plus[0]])]);
    if (($x['result'] ?? '') !== 'useless' || !str_contains($x['text'], 'Усі пари є') || !in_array($plus[0], $x['values_wrong'] ?? [], true)) {
        $bad['many']++;
    }
    [$x] = play($r, bv_scene_initial_state($r), 'spec', ['picks' => range(0, 11)]);
    if (($x['result'] ?? '') !== 'useless') {
        $bad['all']++;
    }
}
foreach ($bad as $k => $v) {
    check($v === 0, "1003: {$k} — хиб: {$v}");
}
// Будь-який інший покривний набір із 6 рядків теж приймається (не одна «правильна» відповідь).
$r = bv_scene_rules('spec_pairs', 't1003-alt', 1003);
$alt = [];
foreach ($r['answer']['combos'] as $k => [$t, $b, $p]) {
    if ($p === ($t + $b + 1) % 2) {
        $alt[] = $k;
    }
}
check(play($r, bv_scene_initial_state($r), 'spec', ['picks' => $alt])[0]['result'] === 'bug', '1003: інший набір із 6 рядків, що покриває всі пари, теж прийнято');
check(play($r, bv_scene_initial_state($r), 'spec', ['picks' => [0, 0]])[0] === null, '1003: повтор рядка — сміття');
check(play($r, bv_scene_initial_state($r), 'spec', ['picks' => [12]])[0] === null, '1003: рядок поза межами — сміття');
check(play($r, bv_scene_initial_state($r), 'spec', ['picks' => []])[0]['result'] === 'info', '1003: порожній вибір — підказка');
check(str_contains(bv_scene_explain(['found' => 1, 'total' => 1, 'missing' => 0, 'useless' => 0, 'min_found' => 1], 'spec_scene', $r), 'пара значень'), '1003: розбір про пари');

// ---------- 10.4 guess, 10.5 usecase ----------
foreach ([1004 => ['board_guess', 6, 'guess', 'first'], 1005 => ['board_usecase', 7, 'use case', 'm1']] as $mid => [$gen, $nCards, $word, $place]) {
    echo "\n== {$mid} {$gen} ({$N} варіантів) ==\n";
    $bad = ['shape' => 0, 'leak' => 0, 'solve' => 0, 'wrong' => 0, 'det' => 0, 'log' => 0];
    for ($i = 0; $i < $N; $i++) {
        $r = bv_scene_rules($gen, "t{$mid}-{$i}", $mid);
        if ($r !== bv_scene_rules($gen, "t{$mid}-{$i}", $mid)) {
            $bad['det']++;
        }
        if (count($r['cards']) !== $nCards || count(array_unique(array_column($r['cards'], 'text'))) !== $nCards || $r['mode'] !== 'columns') {
            $bad['shape']++;
        }
        $js = json_encode(bv_scene_public($r), JSON_UNESCAPED_UNICODE);
        if (str_contains($js, '"answer"') || str_contains($js, '"kinds"') || str_contains($js, '"past"')) {
            $bad['leak']++;
        }
        if ($mid === 1004) {   // три «перші» картки — ті, про які є запис у журналі
            $logText = implode(' ', $r['facts']);
            foreach ($r['cards'] as $k => $c) {
                $key = array_search($c['text'], array_column(BV_BOARD_GUESS, 1), true);
                $hist = array_column(BV_BOARD_GUESS, 0)[$key];
                if (str_contains($logText, $hist) !== ($r['answer'][$k] === 'first')) {
                    $bad['log']++;
                }
            }
        }
        [$x] = play($r, bv_scene_initial_state($r), 'board', ['at' => array_values($r['answer'])]);
        if (($x['result'] ?? '') !== 'bug' || !str_contains($x['bug']['say'] ?? '', $word)) {
            $bad['solve']++;
        }
        $at = $r['answer'];
        $a = (int) array_search($place, $at, true);
        $b = (int) array_search($mid === 1004 ? 'later' : 'a1', $at, true);
        [$at[$a], $at[$b]] = [$at[$b], $at[$a]];
        [$x] = play($r, bv_scene_initial_state($r), 'board', ['at' => $at]);
        if (($x['result'] ?? '') !== 'useless' || count($x['cards_wrong'] ?? []) !== 2 || mb_strlen($x['text']) < 30) {
            $bad['wrong']++;
        }
    }
    foreach ($bad as $k => $v) {
        check($v === 0, "{$mid}: {$k} — хиб: {$v}");
    }
    check(play($r, bv_scene_initial_state($r), 'board', ['at' => array_fill(0, $nCards, $place)])[0] === null, "{$mid}: більше карток, ніж місць, — сміття");
    check(str_contains(bv_scene_explain(['found' => 1, 'total' => 1, 'missing' => 0, 'useless' => 0, 'min_found' => 1], 'board_scene', $r), $mid === 1004 ? 'Досвід' : 'Сценарій'),
        "{$mid}: розбір");
}

// ---------- світ, слова, іспити ----------
echo "\n== Світ ==\n";
bv_register_world_missions();
$ms = bv_world_missions();
check(array_filter([1001, 1002, 1003, 1004, 1005], static fn($id) => !bv_world_playable($id)) === [], '1001–1005 граються');
check(array_filter([1101, 1105, 1201, 1205], static fn($id) => bv_world_playable($id)) === [], '1101+ і 1201+ — «скоро»');
check(bv_world_next_playable(905) === 1001 && bv_world_next_playable(1005) === null, 'після 9.5 — 10.1; після 10.5 — нічого');
$ch4 = bv_world()[3];
check($ch4['status'] === 'open' && $ch4['access'] === 'free' && array_column($ch4['levels'], 'title') === ['Порт', 'Обсерваторія', 'Міст'], 'Глава 4 відкрита, безкоштовна, рівні Порт / Обсерваторія / Міст');
$words = array_map(static fn($id) => $ms[$id]['word'], array_filter(array_keys($ms), static fn($id) => $id >= 1001));
check(count($words) === 15 && count(array_unique($words)) === 15, 'Глава 4: 15 різних слів');
check(array_filter($words, static fn($w) => !isset(BV_WORDS[$w]) || !isset(BV_WORD_EXAMPLES[$w])) === [], 'кожне слово має вимову, значення й приклад');
check(array_intersect($words, array_map(static fn($id) => $ms[$id]['word'], array_filter(array_keys($ms), static fn($id) => $id < 1001))) === [], 'слова не повторюють глав 1–3');
check(array_filter($words, static fn($w) => preg_match('/^[a-z]+(?: [a-z]+)?$/', $w) !== 1 || strlen($w) > 32) === [], 'ключі слів проходять перевірку API (словосполучення — з пробілом)');
check(count(bv_words_content()) === 60, 'запасна Книга слів: 60 слів');
check(bv_exam_id(9) === 9009 && bv_exam_id(10) === 9110 && bv_exam_id(12) === 9112 && BV_EXAM_FINAL === 9010, 'іспити: рівень 9 → 9009, 10 → 9110, 12 → 9112; 9010 — Junior');
check(bv_exam_param(9110) === 110 && bv_exam_param(BV_EXAM_FINAL) === 10, 'сторінка іспиту: e=110 — Порт, e=10 — Junior');
check((bv_exam_level(9110)['title'] ?? '') === 'Порт' && (bv_exam_level(9010)['final'] ?? false) === true, 'bv_exam_level: 9110 — Порт, 9010 — підсумковий');

echo "\nУсього перевірок: {$total}, хибних: {$fails}\n";
exit($fails === 0 ? 0 : 1);
