<?php

declare(strict_types=1);

/**
 * AI LAB HUB — тест Рівня 12 «Міст» (Глава 4, Етап N) без БД:
 * 12.1 unit і 12.5 usability («Дошка майстрів»), 12.2 integration і 12.4 performance (таблиця), 12.3 acceptance
 * («Книга вимог», violated). Генератори, незалежна перевірка відповіді з того, що бачить гравець, публічний вигляд без
 * відповідей, правильні й хибні дії, детермінованість; світ (уся Глава 4 грається, після 12.5 — 13.1 Глави 5).
 *   php tests/bugville-bridge-tests.php
 * Лише CLI.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../app/bugville/bv-scene-play.php';
require_once __DIR__ . '/../app/bugville/bv-world.php';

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
        'table_scene' => ['bv_table_clean', 'bv_scene_table_act']][$r['type']];
    $c = $fn[0]($r, $op, $in);

    return $c === null ? [null, $st] : $fn[1]($r, $st, $op, $c);
}

$N = 400;
$sum1 = ['found' => 1, 'total' => 1, 'missing' => 0, 'useless' => 0, 'min_found' => 1];

// ---------- 12.1 unit, 12.5 usability ----------
foreach ([1201 => ['board_unit', 'unit', 'together', 'unit', BV_BOARD_UNIT_ALONE], 1205 => ['board_usability', 'bug', 'ux', 'usability', BV_BOARD_USABILITY_BUGS]]
    as $mid => [$gen, $p1, $p2, $word, $firstPool]) {
    echo "\n== {$mid} {$gen} ({$N} варіантів) ==\n";
    $bad = ['shape' => 0, 'leak' => 0, 'pool' => 0, 'solve' => 0, 'wrong' => 0, 'det' => 0];
    for ($i = 0; $i < $N; $i++) {
        $r = bv_scene_rules($gen, "t{$mid}-{$i}", $mid);
        if ($r !== bv_scene_rules($gen, "t{$mid}-{$i}", $mid)) {
            $bad['det']++;
        }
        $cnt = array_count_values($r['answer']);
        if (count($r['cards']) !== 6 || count(array_unique(array_column($r['cards'], 'text'))) !== 6 || ($cnt[$p1] ?? 0) < 2 || ($cnt[$p2] ?? 0) < 2) {
            $bad['shape']++;
        }
        if (str_contains(json_encode(bv_scene_public($r), JSON_UNESCAPED_UNICODE), '"answer"')) {
            $bad['leak']++;
        }
        foreach ($r['cards'] as $k => $c) {   // незалежно: картка зі списку першого стовпця ↔ відповідь першого стовпця
            if (in_array($c['text'], $firstPool, true) !== ($r['answer'][$k] === $p1)) {
                $bad['pool']++;
            }
        }
        [$x] = play($r, bv_scene_initial_state($r), 'board', ['at' => array_values($r['answer'])]);
        if (($x['result'] ?? '') !== 'bug' || !str_contains($x['bug']['say'] ?? '', $word)) {
            $bad['solve']++;
        }
        $at = $r['answer'];
        $a = (int) array_search($p1, $at, true);
        $b = (int) array_search($p2, $at, true);
        [$at[$a], $at[$b]] = [$at[$b], $at[$a]];
        [$x] = play($r, bv_scene_initial_state($r), 'board', ['at' => $at]);
        if (($x['result'] ?? '') !== 'useless' || count($x['cards_wrong'] ?? []) !== 2) {
            $bad['wrong']++;
        }
    }
    foreach ($bad as $k => $v) {
        check($v === 0, "{$mid}: {$k} — хиб: {$v}");
    }
    check(trim(bv_scene_explain($sum1, 'board_scene', $r)) !== '' && str_contains(bv_scene_explain($sum1, 'board_scene', $r), $mid === 1201 ? 'окремо' : 'зручною'), "{$mid}: розбір");
}

// ---------- 12.2 integration ----------
echo "\n== 1202 table_integration ({$N} варіантів) ==\n";
$bad = ['shape' => 0, 'leak' => 0, 'rule' => 0, 'solve' => 0, 'wrong' => 0, 'det' => 0];
$titles = [];
for ($i = 0; $i < $N; $i++) {
    $r = bv_scene_rules('table_integration', "t1202-{$i}", 1202);
    if ($r !== bv_scene_rules('table_integration', "t1202-{$i}", 1202)) {
        $bad['det']++;
    }
    if (count($r['rows']) !== 7 || count($r['cols']) !== 3) {
        $bad['shape']++;
    }
    if (str_contains(json_encode(bv_scene_public($r), JSON_UNESCAPED_UNICODE), '"cells"')) {
        $bad['leak']++;
    }
    // Незалежно: що мало б показати табло для кожного рядка.
    $wrong = [];
    foreach ($r['rows'] as $k => [, $sent, $shown]) {
        $want = match (true) {
            preg_match('/^Рівень води: (\d+) см$/u', $sent, $m) === 1 => bv_table_m((int) $m[1]),
            preg_match('/^Вітер: (\d+) м\/с$/u', $sent, $m) === 1 => "Вітер {$m[1]} м/с",
            preg_match('/^Людей на мосту: (\d+)$/u', $sent, $m) === 1 => "На мосту {$m[1]} людей",
            default => '?',
        };
        if ($want !== $shown) {
            $wrong[] = $k;
        }
    }
    $bugRow = $r['bug_defs'][0]['cells'][0][0];
    $titles[$r['bug_defs'][0]['card']['title']] = true;
    if ($wrong !== [$bugRow]) {
        $bad['rule']++;
    }
    [$x] = play($r, bv_scene_initial_state($r), 'check', [[$bugRow, 2]]);
    if (($x['result'] ?? '') !== 'bug' || !str_contains($x['bug']['say'] ?? '', 'integration')) {
        $bad['solve']++;
    }
    [$x] = play($r, bv_scene_initial_state($r), 'check', [[($bugRow + 1) % 7, 2]]);
    if (($x['result'] ?? '') !== 'useless') {
        $bad['wrong']++;
    }
}
foreach ($bad as $k => $v) {
    check($v === 0, "1202: {$k} — хиб: {$v}");
}
check(count($titles) === 3, '1202: трапляються всі три непорозуміння — см як м, кома, км/год (' . count($titles) . ')');

// ---------- 12.4 performance ----------
echo "\n== 1204 table_performance ({$N} варіантів) ==\n";
$bad = ['shape' => 0, 'rule' => 0, 'solve' => 0, 'outside' => 0, 'det' => 0, 'slow' => 0];
for ($i = 0; $i < $N; $i++) {
    $r = bv_scene_rules('table_performance', "t1204-{$i}", 1204);
    if ($r !== bv_scene_rules('table_performance', "t1204-{$i}", 1204)) {
        $bad['det']++;
    }
    preg_match('/до (\d+) людей, табло оновлюється не довше ніж за (\d+) с/u', $r['caption'], $m);
    [$limit, $t] = [(int) $m[1], (float) $m[2]];
    $viol = [];
    $outside = [];
    foreach ($r['rows'] as $k => [$n, $sec]) {
        $sec = (float) str_replace(',', '.', $sec);
        if ((int) $n <= $limit && $sec > $t) {
            $viol[] = $k;
        }
        if ((int) $n > $limit) {
            $outside[] = $k;
            if ($sec <= $t) {
                $bad['slow']++;   // за межею — справді повільніше (пастка для неуважних)
            }
        }
    }
    if (count($r['rows']) < 6 || count($outside) !== 2) {
        $bad['shape']++;
    }
    $bugRow = $r['bug_defs'][0]['cells'][0][0];
    if ($viol !== [$bugRow]) {
        $bad['rule']++;
    }
    [$x] = play($r, bv_scene_initial_state($r), 'check', [[$bugRow, 1]]);
    if (($x['result'] ?? '') !== 'bug' || !str_contains($x['bug']['say'] ?? '', 'performance')) {
        $bad['solve']++;
    }
    [$x] = play($r, bv_scene_initial_state($r), 'check', [[$outside[0], 1]]);
    if (($x['result'] ?? '') !== 'useless') {
        $bad['outside']++;
    }
}
foreach ($bad as $k => $v) {
    check($v === 0, "1204: {$k} — хиб: {$v}");
}
check(str_contains(bv_scene_explain($sum1, 'table_scene', $r), 'межах') && str_contains(bv_scene_explain($sum1, 'table_scene', ['kind' => 'integration']), 'одиниці'), '1202 / 1204: розбори');

// ---------- 12.3 acceptance ----------
echo "\n== 1203 spec_acceptance ({$N} варіантів) ==\n";
$bad = ['shape' => 0, 'leak' => 0, 'solve' => 0, 'wrong' => 0, 'det' => 0, 'why' => 0];
$brokenSeen = [];
for ($i = 0; $i < $N; $i++) {
    $r = bv_scene_rules('spec_acceptance', "t1203-{$i}", 1203);
    if ($r !== bv_scene_rules('spec_acceptance', "t1203-{$i}", 1203)) {
        $bad['det']++;
    }
    if (count($r['reqs']) !== 5 || count($r['facts']) !== 6 || $r['mode'] !== 'violated' || count(array_unique($r['reqs'])) !== 5) {
        $bad['shape']++;
    }
    $pub = bv_scene_public($r);
    if (str_contains(json_encode($pub, JSON_UNESCAPED_UNICODE), '"answer"') || str_contains(json_encode($pub, JSON_UNESCAPED_UNICODE), '"why"') || $pub['select'] !== 'one') {
        $bad['leak']++;
    }
    $p = $r['answer']['pick'];
    $brokenSeen[mb_substr($r['reqs'][$p], 0, 12)] = true;
    [$x] = play($r, bv_scene_initial_state($r), 'spec', ['pick' => $p]);
    if (($x['result'] ?? '') !== 'bug' || !str_contains($x['bug']['say'] ?? '', 'acceptance')) {
        $bad['solve']++;
    }
    [$x] = play($r, bv_scene_initial_state($r), 'spec', ['pick' => ($p + 1) % 5]);
    if (($x['result'] ?? '') !== 'useless') {
        $bad['wrong']++;
    }
    if (!str_contains($x['text'] ?? '', 'виконано')) {
        $bad['why']++;
    }
}
foreach ($bad as $k => $v) {
    check($v === 0, "1203: {$k} — хиб: {$v}");
}
check(count($brokenSeen) === 6, '1203: невиконаною буває кожна з 6 умов (' . count($brokenSeen) . ')');
check(str_contains(bv_scene_explain($sum1, 'spec_scene', $r), 'Замовник'), '1203: розбір');

// ---------- світ ----------
echo "\n== Світ ==\n";
bv_register_world_missions();
$ch4 = array_filter(bv_world_missions(), static fn($m) => $m['chapter'] === 4);
check(count($ch4) === 15 && array_filter(array_keys($ch4), static fn($id) => !bv_world_playable($id)) === [], 'уся Глава 4 (15 місій) грається');
check(bv_world_next_playable(1105) === 1201 && bv_world_next_playable(1205) === 1301, 'після 11.5 — 12.1; після 12.5 — 13.1 (Глава 5)');

echo "\nУсього перевірок: {$total}, хибних: {$fails}\n";
exit($fails === 0 ? 0 : 1);
