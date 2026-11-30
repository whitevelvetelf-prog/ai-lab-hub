<?php

declare(strict_types=1);

/**
 * AI LAB HUB — тест Рівня 8 «Ярмарок» (Глава 3, Етап I) без БД: дошки 8.1 smoke і 8.2 regression, сцена «Прогін»
 * (run_scene: 8.3 run, 8.4 explore) і звіт 8.5 summary («Скринька звітів», build). Генератори, публічний вигляд без
 * відповідей, правильні й хибні дії з поясненнями, сміття, ліміти, детермінованість; світ (801–805 граються, 9.x — ні).
 *   php tests/bugville-fair-tests.php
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
    $fn = ['run_scene' => ['bv_run_clean', 'bv_scene_run_act'], 'board_scene' => ['bv_board_clean', 'bv_scene_board_act'],
        'report_scene' => ['bv_report_clean', 'bv_scene_report_act']][$r['type']];
    $c = $fn[0]($r, $op, $in);

    return $c === null ? [null, $st] : $fn[1]($r, $st, $op, $c);
}

$N = 400;

// ---------- 8.1, 8.2 ----------
foreach ([801 => 'board_smoke', 802 => 'board_regression'] as $mid => $gen) {
    echo "\n== {$mid} {$gen} ({$N} варіантів) ==\n";
    $bad = ['shape' => 0, 'leak' => 0, 'solve' => 0, 'why' => 0, 'det' => 0];
    $seen = [];
    for ($i = 0; $i < $N; $i++) {
        $r = bv_scene_rules($gen, "fb{$mid}-{$i}", $mid);
        $seen[json_encode(array_column($r['cards'], 'text'), JSON_UNESCAPED_UNICODE)] = true;
        if ($r !== bv_scene_rules($gen, "fb{$mid}-{$i}", $mid)) {
            $bad['det']++;
        }
        $cnt = array_count_values($r['answer']);
        if (count($r['cards']) !== 6 || count(array_unique(array_column($r['cards'], 'text'))) !== 6 || $r['mode'] !== 'columns'
            || ($mid === 801 ? ($cnt['smoke'] ?? 0) !== 3 : ($cnt['again'] ?? 0) !== 3)) {
            $bad['shape']++;
        }
        $js = json_encode(bv_scene_public($r), JSON_UNESCAPED_UNICODE);
        if (str_contains($js, '"answer"') || str_contains($js, '"kinds"')) {
            $bad['leak']++;
        }
        [$x] = play($r, bv_scene_initial_state($r), 'board', ['at' => $r['answer']]);
        if (($x['result'] ?? '') !== 'bug' || ($x['bug']['say'] ?? '') === '') {
            $bad['solve']++;
        }
        $at = $r['answer'];
        $a = (int) array_search($mid === 801 ? 'smoke' : 'again', $at, true);
        $b = (int) array_search($mid === 801 ? 'later' : 'skip', $at, true);
        [$at[$a], $at[$b]] = [$at[$b], $at[$a]];
        [$x] = play($r, bv_scene_initial_state($r), 'board', ['at' => $at]);
        if (($x['result'] ?? '') !== 'useless' || str_contains($x['text'], 'серйозності') || count($x['cards_wrong'] ?? []) !== 2) {
            $bad['why']++;
        }
    }
    foreach ($bad as $k => $v) {
        check($v === 0, "{$mid}: {$k} — хиб: {$v}");
    }
    check(count($seen) >= 60, "{$mid}: різних варіантів " . count($seen));
}
$r = bv_scene_rules('board_smoke', 'cap', 801);
$at = array_fill(0, 6, 'smoke');
check(bv_board_clean($r, 'board', ['at' => $at]) === null, '801: у «Перевірити першим» не більше 3 карток');

// ---------- Каса (чиста функція) ----------
echo "\n== Каса bv_run_buy ==\n";
$k = ['p' => 30, 'c' => 15, 'm' => 5, 'ride' => 'Каруселі', 'kid_off' => false, 'bug_kinds' => []];
check(bv_run_buy($k, 2, 1)['text'] === 'Каса: «Надруковано: 2 дорослі і 1 дитячий. До сплати: 75 грн»', 'чесна каса: 2 дорослі + 1 дитячий = 75 грн');
check(bv_run_buy($k, 0, 0)['refused'] && bv_run_buy($k, 6, 0)['refused'] && bv_run_buy($k, null, 1)['refused'], 'чесна каса відмовляє на 0, 6 і не-число');
check(bv_run_buy($k, 5, 0)['ok'] && bv_run_buy($k, 5, 0)['bugs'] === [], 'межа 5 — можна, без поломок');
$kb = $k;
$kb['bug_kinds'] = ['child_full', 'bulk'];
$x = bv_run_buy($kb, 2, 1);
check($x['bugs'] === ['child_full', 'bulk'] && str_contains($x['text'], '120 грн'), 'дві поломки разом: 2×30 + 30 + 30 = 120 грн');
$kb['bug_kinds'] = ['over', 'zero', 'combo'];
check(bv_run_buy($kb, 6, 0)['bugs'] === ['over'] && bv_run_buy($kb, 7, 0)['refused'] && bv_run_buy($kb, 0, 0)['bugs'] === ['zero']
    && bv_run_buy($kb, 1, 1)['bugs'] === ['combo'] && str_contains(bv_run_buy($kb, 1, 1)['text'], 'Надруковано: 1 дорослий.'), 'over лише на межа+1, zero, combo');
$ko = $k;
$ko['kid_off'] = true;
check(bv_run_buy($ko, 1, 1)['kid_off'] && bv_run_buy($ko, 2, 0)['ok'], 'дитячі недоступні — лише покупки з дитячими');
check(bv_run_int('03') === 3 && bv_run_int('-1') === null && bv_run_int('1.5') === null && bv_run_int('100') === null && bv_run_int(' 4 ') === 4, 'розбір кількості');

// ---------- 8.3 run ----------
echo "\n== 803 run_cases ({$N} варіантів) ==\n";
$bad = ['shape' => 0, 'leak' => 0, 'solve' => 0, 'need_run' => 0, 'why' => 0, 'lock' => 0, 'det' => 0, 'clean' => 0];
$seen = [];
$blockedSeen = 0;
for ($i = 0; $i < $N; $i++) {
    $r = bv_scene_rules('run_cases', "fr-{$i}", 803);
    $seen[json_encode([$r['cases'], $r['kiosk']], JSON_UNESCAPED_UNICODE)] = true;
    if ($r !== bv_scene_rules('run_cases', "fr-{$i}", 803)) {
        $bad['det']++;
    }
    $cnt = array_count_values($r['status']);
    $blockedSeen += ($cnt['blocked'] ?? 0);
    if (count($r['cases']) !== 4 || ($cnt['fail'] ?? 0) !== 1 || ($cnt['blocked'] ?? 0) !== ($r['kiosk']['kid_off'] ? 1 : 0)) {
        $bad['shape']++;
    }
    foreach ($r['cases'] as $j => $cs) {   // статус відповідає тому, що насправді покаже каса
        $res = bv_run_buy($r['kiosk'], $cs['a'], $cs['c']);
        $s = $res['kid_off'] ? 'blocked' : ($res['bugs'] !== [] ? 'fail' : 'pass');
        if ($s !== $r['status'][$j]) {
            $bad['shape']++;
        }
    }
    $js = json_encode(bv_scene_public($r), JSON_UNESCAPED_UNICODE);
    if (preg_match('/"status"|bug_kinds|kid_off|"a":|"p":/', $js)) {
        $bad['leak']++;
    }
    $st = bv_scene_initial_state($r);
    [$x, $st] = play($r, $st, 'mark', ['marks' => $r['status']]);
    if (($x['result'] ?? '') !== 'info' || !str_contains($x['text'], 'Спершу виконайте')) {
        $bad['need_run']++;
    }
    foreach ($r['cases'] as $cs) {
        [$x, $st] = play($r, $st, 'run', ['a' => (string) $cs['a'], 'c' => (string) $cs['c']]);
        if (($x['ran'] ?? null) !== $cs['n']) {
            $bad['need_run']++;
        }
    }
    $wrong = $r['status'];
    $j = $i % 4;
    $wrong[$j] = ['pass' => 'fail', 'fail' => 'pass', 'blocked' => 'pass'][$wrong[$j]];
    [$x, $st2] = play($r, $st, 'mark', ['marks' => $wrong]);
    if (($x['result'] ?? '') !== 'useless' || !str_contains($x['text'], 'Тест-кейс ' . ($j + 1))) {
        $bad['why']++;
    }
    [$x, $st3] = play($r, $st2, 'mark', ['marks' => $r['status']]);
    if (($x['result'] ?? '') !== 'bug' || $st3['f'] !== ['run']) {
        $bad['solve']++;
    }
    for ($n = 0; $n < bv_run_max_wrong(); $n++) {
        [, $st] = play($r, $st, 'mark', ['marks' => $wrong]);
    }
    [$x] = play($r, $st, 'mark', ['marks' => $r['status']]);
    if (($x['locked'] ?? false) !== true) {
        $bad['lock']++;
    }
    foreach ([['run', ['a' => [], 'c' => '1']], ['run', ['a' => '1']], ['run', ['a' => '1234567', 'c' => '1']], ['mark', ['marks' => ['ok', 'pass', 'pass', 'pass']]],
        ['mark', ['marks' => ['pass']]], ['flag', []]] as [$op, $junk]) {
        if (bv_run_clean($r, $op, $junk) !== null) {
            $bad['clean']++;
        }
    }
}
foreach ($bad as $k2 => $v) {
    check($v === 0, "803: {$k2} — хиб: {$v}");
}
check(count($seen) >= 100 && $blockedSeen > $N / 4 && $blockedSeen < $N * 3 / 4, '803: різних варіантів ' . count($seen) . ", із заблокованим кейсом {$blockedSeen}");

// ---------- 8.4 explore ----------
echo "\n== 804 run_explore ({$N} варіантів) ==\n";
$bad = ['shape' => 0, 'find' => 0, 'useless' => 0, 'repeat' => 0, 'limit' => 0, 'leak' => 0];
$tries = [['1', '0'], ['0', '1'], ['1', '1'], ['0', '0'], ['3', '0'], ['2', '1']];
for ($i = 0; $i < $N; $i++) {
    $r = bv_scene_rules('run_explore', "fe-{$i}", 804);
    if (count($r['bugs']) !== 2 || $r['min_found'] !== 2) {
        $bad['shape']++;
    }
    if (str_contains(json_encode(bv_scene_public($r), JSON_UNESCAPED_UNICODE), 'bug_kinds')) {
        $bad['leak']++;
    }
    $st = bv_scene_initial_state($r);
    [$x, $st] = play($r, $st, 'run', ['a' => '1', 'c' => '0']);   // чесна покупка
    [$x, $st] = play($r, $st, 'flag', []);
    if (($x['result'] ?? '') !== 'useless') {
        $bad['useless']++;
    }
    $m = $r['kiosk']['m'];
    foreach (array_merge($tries, [[(string) ($m + 1), '0']]) as [$a, $c]) {
        [$x, $st] = play($r, $st, 'run', ['a' => $a, 'c' => $c]);
        if ($st['lb'] !== []) {
            [$x, $st] = play($r, $st, 'flag', []);
        }
    }
    if (count($st['f']) !== 2) {
        $bad['find']++;
    }
    [$x, $st] = play($r, $st, 'run', ['a' => '0', 'c' => '0']);
    if (in_array('zero', $r['bugs'], true)) {
        [$x] = play($r, $st, 'flag', []);
        if (!str_contains($x['text'] ?? '', 'вже записали')) {
            $bad['repeat']++;
        }
    }
    for ($n = 0; $n < 20; $n++) {
        [$x, $st] = play($r, $st, 'run', ['a' => '1', 'c' => '0']);
    }
    if (($x['buys_left'] ?? -1) !== 0 || !str_contains($x['text'], 'скінчилися')) {
        $bad['limit']++;
    }
}
foreach ($bad as $k2 => $v) {
    check($v === 0, "804: {$k2} — хиб: {$v}");
}

// ---------- 8.5 summary ----------
echo "\n== 805 report_summary ({$N} варіантів) ==\n";
$bad = ['shape' => 0, 'leak' => 0, 'solve' => 0, 'why' => 0];
$seen = [];
for ($i = 0; $i < $N; $i++) {
    $r = bv_scene_rules('report_summary', "fs-{$i}", 805);
    $seen[json_encode($r['facts'], JSON_UNESCAPED_UNICODE)] = true;
    $marks = array_map(static fn($f) => mb_substr($f, 0, 1), $r['facts']);
    $okCount = $r['slots'][0]['options'][$r['slots'][0]['ok']];
    $c = array_count_values($marks);
    if (count($r['slots']) !== 3 || $okCount !== "Пройшли: {$c['✓']}, не пройшли: {$c['✗']}, заблоковано: {$c['⏸']}" || str_contains(implode('', $r['facts']), '{')) {
        $bad['shape']++;
    }
    $js = json_encode(bv_scene_public($r), JSON_UNESCAPED_UNICODE);
    if (str_contains($js, '"ok"') || str_contains($js, '"kinds"')) {
        $bad['leak']++;
    }
    $right = array_combine(array_column($r['slots'], 'key'), array_column($r['slots'], 'ok'));
    [$x] = play($r, bv_scene_initial_state($r), 'build', $right);
    if (($x['result'] ?? '') !== 'bug') {
        $bad['solve']++;
    }
    $w = $right;
    $w['verdict'] = ($w['verdict'] + 1) % 3;
    [$x] = play($r, bv_scene_initial_state($r), 'build', $w);
    if (($x['result'] ?? '') !== 'useless' || ($x['slots_wrong'] ?? []) !== ['Висновок'] || mb_strlen($x['text']) < 40) {
        $bad['why']++;
    }
}
foreach ($bad as $k2 => $v) {
    check($v === 0, "805: {$k2} — хиб: {$v}");
}
check(count($seen) >= 100, '805: різних журналів ' . count($seen));

// ---------- Світ ----------
echo "\n== Світ ==\n";
bv_register_world_missions();
foreach ([801, 802, 803, 804, 805] as $id) {
    check(bv_world_playable($id), "{$id} грається");
}
check(!bv_world_playable(901) && bv_world_next_playable(705) === 801 && bv_world_next_playable(805) === null, '7.5 → 8.1, після 8.5 — поки нічого (Рівень 9 будується)');
$ms = bv_world_missions();
check($ms[803]['scene'] === 'run_scene' && $ms[805]['scene'] === 'report_scene' && $ms[801]['scene'] === 'board_scene', 'типи сцен 801 / 803 / 805');

echo "\n" . ($fails === 0 ? "Усі {$total} перевірок пройдено." : "ПРОВАЛЕНО {$fails} з {$total}.") . "\n";
exit($fails === 0 ? 0 : 1);
