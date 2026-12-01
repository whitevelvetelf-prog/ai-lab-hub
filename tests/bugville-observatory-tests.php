<?php

declare(strict_types=1);

/**
 * AI LAB HUB — тест Рівня 11 «Обсерваторія» (Глава 4, Етап M) без БД:
 * 11.1 risk («Дошка майстрів», 4 поля «ймовірність × шкода»), 11.2 impact і 11.4 plan («Скринька звітів», build),
 * 11.3 estimate і 11.5 exit (таблиця). Генератори, незалежна перевірка відповіді з того, що бачить гравець, публічний
 * вигляд без відповідей, правильні й хибні дії з поясненнями, детермінованість; світ (1101–1105 граються).
 *   php tests/bugville-observatory-tests.php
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
    $fn = ['board_scene' => ['bv_board_clean', 'bv_scene_board_act'], 'report_scene' => ['bv_report_clean', 'bv_scene_report_act'],
        'table_scene' => ['bv_table_clean', 'bv_scene_table_act']][$r['type']];
    $c = $fn[0]($r, $op, $in);

    return $c === null ? [null, $st] : $fn[1]($r, $st, $op, $c);
}

$N = 400;

// ---------- 11.1 risk ----------
echo "\n== 1101 board_risk ({$N} варіантів) ==\n";
$bad = ['shape' => 0, 'leak' => 0, 'tags' => 0, 'solve' => 0, 'wrong' => 0, 'det' => 0];
for ($i = 0; $i < $N; $i++) {
    $r = bv_scene_rules('board_risk', "t1101-{$i}", 1101);
    if ($r !== bv_scene_rules('board_risk', "t1101-{$i}", 1101)) {
        $bad['det']++;
    }
    $cnt = array_count_values($r['answer']);
    if (count($r['cards']) !== 6 || count(array_unique(array_column($r['cards'], 'text'))) !== 6 || count($cnt) !== 4 || count($r['places']) !== 4) {
        $bad['shape']++;
    }
    $js = json_encode(bv_scene_public($r), JSON_UNESCAPED_UNICODE);
    if (str_contains($js, '"answer"') || str_contains($js, '"kinds"')) {
        $bad['leak']++;
    }
    // Незалежно: поле картки виводиться з її двох позначок.
    foreach ($r['cards'] as $k => $c) {
        $often = in_array($c['tags'][0], BV_BOARD_RISK_OFTEN, true) ? 'h' : (in_array($c['tags'][0], BV_BOARD_RISK_RARE, true) ? 'l' : '?');
        $harm = array_values(array_filter(BV_BOARD_RISK_PARTS, static fn($p) => $p[0] === $c['text']))[0][1] ?? null;
        if ($often . ($harm ? 'h' : 'l') !== $r['answer'][$k]) {
            $bad['tags']++;
        }
    }
    [$x] = play($r, bv_scene_initial_state($r), 'board', ['at' => array_values($r['answer'])]);
    if (($x['result'] ?? '') !== 'bug' || !str_contains($x['bug']['say'] ?? '', 'Risk')) {
        $bad['solve']++;
    }
    $at = $r['answer'];
    $a = (int) array_search('hh', $at, true);
    $b = (int) array_search('ll', $at, true);
    [$at[$a], $at[$b]] = [$at[$b], $at[$a]];
    [$x] = play($r, bv_scene_initial_state($r), 'board', ['at' => $at]);
    if (($x['result'] ?? '') !== 'useless' || count($x['cards_wrong'] ?? []) !== 2 || !str_contains($x['text'], 'позначка')) {
        $bad['wrong']++;
    }
}
foreach ($bad as $k => $v) {
    check($v === 0, "1101: {$k} — хиб: {$v}");
}

// ---------- 11.2 impact, 11.4 plan ----------
foreach ([1102 => ['report_impact', 3, 'impact'], 1104 => ['report_plan', 5, 'test plan']] as $mid => [$gen, $nSlots, $word]) {
    echo "\n== {$mid} {$gen} ({$N} варіантів) ==\n";
    $bad = ['shape' => 0, 'leak' => 0, 'solve' => 0, 'wrong' => 0, 'empty' => 0, 'det' => 0, 'facts' => 0];
    $okTexts = [];
    for ($i = 0; $i < $N; $i++) {
        $r = bv_scene_rules($gen, "t{$mid}-{$i}", $mid);
        if ($r !== bv_scene_rules($gen, "t{$mid}-{$i}", $mid)) {
            $bad['det']++;
        }
        if (count($r['slots']) !== $nSlots || array_filter($r['slots'], static fn($s) => count($s['options']) !== 3 || count(array_unique($s['options'])) !== 3) !== []
            || $r['mode'] !== 'build') {
            $bad['shape']++;
        }
        $js = json_encode(bv_scene_public($r), JSON_UNESCAPED_UNICODE);
        if (str_contains($js, '"ok"') || str_contains($js, '"kinds"') || str_contains($js, 'plan_') || str_contains($js, 'imp_')) {
            $bad['leak']++;
        }
        $right = array_combine(array_column($r['slots'], 'key'), array_column($r['slots'], 'ok'));
        $okTexts[$r['slots'][0]['options'][$r['slots'][0]['ok']]] = true;
        if ($mid === 1104) {   // кожна правильна картка (крім «коли закінчуємо») спирається на лист обсерваторії
            $letter = mb_strtolower(implode(' ', $r['facts']));
            foreach (array_slice($r['slots'], 0, 4) as $s) {
                $t = mb_strtolower($s['options'][$s['ok']]);
                $t = (string) preg_replace('/^(на |у |лише на )/u', '', $t);
                foreach (preg_split('/,? (?:і|та) /u', $t) as $piece) {
                    if (!str_contains($letter, trim($piece))) {
                        $bad['facts']++;
                    }
                }
            }
        }
        [$x] = play($r, bv_scene_initial_state($r), 'build', $right);
        if (($x['result'] ?? '') !== 'bug' || !str_contains($x['bug']['say'] ?? '', $word)) {
            $bad['solve']++;
        }
        foreach ($r['slots'] as $s) {
            $w = $right;
            $w[$s['key']] = ($s['ok'] + 1) % 3;
            [$x] = play($r, bv_scene_initial_state($r), 'build', $w);
            if (($x['result'] ?? '') !== 'useless' || ($x['slots_wrong'] ?? []) !== [$s['label']] || mb_strlen($x['text']) < 40) {
                $bad['wrong']++;
            }
        }
        $w = $right;
        $w[$r['slots'][0]['key']] = null;
        [$x] = play($r, bv_scene_initial_state($r), 'build', $w);
        if (($x['result'] ?? '') !== 'info') {
            $bad['empty']++;
        }
    }
    foreach ($bad as $k => $v) {
        check($v === 0, "{$mid}: {$k} — хиб: {$v}");
    }
    check(count($okTexts) >= 2, "{$mid}: правильна відповідь першого поля різна в різних варіантах (" . count($okTexts) . ')');
    check(play($r, bv_scene_initial_state($r), 'build', ['zzz' => 0])[0] === null, "{$mid}: чуже поле — сміття");
    check(str_contains(bv_scene_explain(['found' => 1, 'total' => 1, 'missing' => 0, 'useless' => 0, 'min_found' => 1], 'report_scene', $r), $mid === 1102 ? 'Шкоду' : 'плані'),
        "{$mid}: розбір");
}

// ---------- 11.3 estimate, 11.5 exit ----------
echo "\n== 1103 table_estimate ({$N} варіантів) ==\n";
$bad = ['shape' => 0, 'leak' => 0, 'rule' => 0, 'solve' => 0, 'wrong' => 0, 'det' => 0];
$kinds = [];
for ($i = 0; $i < $N; $i++) {
    $r = bv_scene_rules('table_estimate', "t1103-{$i}", 1103);
    if ($r !== bv_scene_rules('table_estimate', "t1103-{$i}", 1103)) {
        $bad['det']++;
    }
    $rows = $r['rows'];
    $last = count($rows) - 1;
    if (count($rows) !== 6 || $rows[$last][0] !== 'Усього' || !str_starts_with($rows[0][0], 'Підготовка')) {
        $bad['shape']++;
    }
    if (str_contains(json_encode(bv_scene_public($r), JSON_UNESCAPED_UNICODE), '"cells"')) {
        $bad['leak']++;
    }
    // Незалежно: хибний рядок — той, де n × m ≠ разом, або підготовка 0, або сума не сходиться.
    $wrong = [];
    for ($k = 0; $k < $last; $k++) {
        if ((int) $rows[$k][1] * (int) $rows[$k][2] !== (int) $rows[$k][3] || ($k === 0 && (int) $rows[0][3] !== 30)) {
            $wrong[] = $k;
        }
    }
    if ($wrong === [] && array_sum(array_map(static fn($x) => (int) $x[3], array_slice($rows, 0, $last))) !== (int) $rows[$last][3]) {
        $wrong[] = $last;
    }
    $bugRow = $r['bug_defs'][0]['cells'][0][0];
    $kinds[$bugRow === 0 ? 'prep' : ($bugRow === $last ? 'sum' : 'mul')] = true;
    if ($wrong !== [$bugRow]) {
        $bad['rule']++;
    }
    [$x] = play($r, bv_scene_initial_state($r), 'check', [[$bugRow, 3]]);
    if (($x['result'] ?? '') !== 'bug' || !str_contains($x['bug']['say'] ?? '', 'estimate')) {
        $bad['solve']++;
    }
    [$x] = play($r, bv_scene_initial_state($r), 'check', [[($bugRow + 1) % 6, 0]]);
    if (($x['result'] ?? '') !== 'useless') {
        $bad['wrong']++;
    }
}
foreach ($bad as $k => $v) {
    check($v === 0, "1103: {$k} — хиб: {$v}");
}
check(count($kinds) === 3, '1103: трапляються всі три помилки — множення, сума, забута підготовка');

echo "\n== 1105 table_exit ({$N} варіантів) ==\n";
$bad = ['shape' => 0, 'leak' => 0, 'rule' => 0, 'solve' => 0, 'wrong' => 0, 'det' => 0];
$crit = [];
for ($i = 0; $i < $N; $i++) {
    $r = bv_scene_rules('table_exit', "t1105-{$i}", 1105);
    if ($r !== bv_scene_rules('table_exit', "t1105-{$i}", 1105)) {
        $bad['det']++;
    }
    if (count($r['rows']) !== 5 || array_filter($r['rows'], static fn($x) => $x[3] !== 'так ✓') !== []) {
        $bad['shape']++;
    }
    if (str_contains(json_encode(bv_scene_public($r), JSON_UNESCAPED_UNICODE), '"cells"')) {
        $bad['leak']++;
    }
    // Незалежно: «потрібно» проти «зараз».
    $unmet = [];
    foreach ($r['rows'] as $k => [$c, $need, $now]) {
        $met = match (true) {
            preg_match('/^усі (\d+)$/u', $need, $m) === 1 => $now === "{$m[1]} з {$m[1]}",
            preg_match('/^не більше (\d+)$/u', $need, $m) === 1 => (int) $now <= (int) $m[1],
            $need === '0' => $now === '0',
            default => $now === $need,
        };
        if (!$met) {
            $unmet[] = $k;
        }
        $crit[$c] = true;
    }
    $bugRow = $r['bug_defs'][0]['cells'][0][0];
    if ($unmet !== [$bugRow]) {
        $bad['rule']++;
    }
    [$x] = play($r, bv_scene_initial_state($r), 'check', [[$bugRow, 2]]);
    if (($x['result'] ?? '') !== 'bug' || !str_contains($x['bug']['say'] ?? '', 'exit criteria')) {
        $bad['solve']++;
    }
    [$x] = play($r, bv_scene_initial_state($r), 'check', [[($bugRow + 1) % 5, 3]]);
    if (($x['result'] ?? '') !== 'useless') {
        $bad['wrong']++;
    }
}
foreach ($bad as $k => $v) {
    check($v === 0, "1105: {$k} — хиб: {$v}");
}
check(count($crit) === 6, '1105: трапляються всі 6 умов (' . count($crit) . ')');
$sum = ['found' => 1, 'total' => 1, 'missing' => 0, 'useless' => 0, 'min_found' => 1];
check(str_contains(bv_scene_explain($sum, 'table_scene', $r), 'Умови завершення') && str_contains(bv_scene_explain($sum, 'table_scene', ['kind' => 'estimate']), 'підготовку'),
    '1103 / 1105: розбори');

// ---------- світ ----------
echo "\n== Світ ==\n";
bv_register_world_missions();
check(array_filter([1101, 1102, 1103, 1104, 1105], static fn($id) => !bv_world_playable($id)) === [], '1101–1105 граються');
check(array_filter([1201, 1205], static fn($id) => bv_world_playable($id)) === [], 'Рівень 12 — «скоро»');
check(bv_world_next_playable(1005) === 1101 && bv_world_next_playable(1105) === null, 'після 10.5 — 11.1; після 11.5 — нічого');

echo "\nУсього перевірок: {$total}, хибних: {$fails}\n";
exit($fails === 0 ? 0 : 1);
