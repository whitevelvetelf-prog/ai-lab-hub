<?php

declare(strict_types=1);

/**
 * AI LAB HUB — тест Рівня 9 «Вежа» (Глава 3, Етап J, мініпроєкт «Свято Багвіля») без БД:
 * 9.1 unclear («Книга вимог»), 9.2 scope («Дошка майстрів»), 9.3 coverage (таблиця), 9.4 find («Прогін» + звіт про стоп-поломку),
 * 9.5 release («Скринька звітів», build). Генератори, публічний вигляд без відповідей, правильні й хибні дії з поясненнями,
 * сміття, детермінованість; світ (усі 901–905 граються, після 9.5 — нічого).
 *   php tests/bugville-tower-tests.php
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
        'report_scene' => ['bv_report_clean', 'bv_scene_report_act'], 'spec_scene' => ['bv_spec_clean', 'bv_scene_spec_act'],
        'table_scene' => ['bv_table_clean', 'bv_scene_table_act']][$r['type']];
    $c = $fn[0]($r, $op, $in);

    return $c === null ? [null, $st] : $fn[1]($r, $st, $op, $c);
}

$N = 400;

// ---------- 9.1 unclear ----------
echo "\n== 901 spec_unclear ({$N} варіантів) ==\n";
$bad = ['shape' => 0, 'leak' => 0, 'solve' => 0, 'pick' => 0, 'q' => 0, 'partial' => 0, 'det' => 0];
$seen = [];
for ($i = 0; $i < $N; $i++) {
    $r = bv_scene_rules('spec_unclear', "t901-{$i}", 901);
    if ($r !== bv_scene_rules('spec_unclear', "t901-{$i}", 901)) {
        $bad['det']++;
    }
    $seen[json_encode($r['reqs'], JSON_UNESCAPED_UNICODE)] = true;
    if (count($r['reqs']) !== 5 || count($r['slots']) !== 1 || count($r['slots'][0]['options']) !== 3 || $r['mode'] !== 'unclear'
        || count(array_unique($r['reqs'])) !== 5) {
        $bad['shape']++;
    }
    $pub = bv_scene_public($r);
    $js = json_encode($pub, JSON_UNESCAPED_UNICODE);
    if (str_contains($js, '"answer"') || str_contains($js, '"qkinds"') || str_contains($js, '"why"') || $pub['select'] !== 'one') {
        $bad['leak']++;
    }
    $p = $r['answer']['pick'];
    $q = $r['answer']['q'];
    [$x] = play($r, bv_scene_initial_state($r), 'spec', ['pick' => $p, 'slots' => ['q' => $q]]);
    if (($x['result'] ?? '') !== 'bug' || ($x['bug']['say'] ?? '') === '' || !str_contains($x['bug']['say'], 'acceptance criteria')) {
        $bad['solve']++;
    }
    [$x] = play($r, bv_scene_initial_state($r), 'spec', ['pick' => ($p + 1) % 5, 'slots' => ['q' => $q]]);
    if (($x['result'] ?? '') !== 'useless' || !str_contains($x['text'], 'чітке')) {
        $bad['pick']++;
    }
    [$x] = play($r, bv_scene_initial_state($r), 'spec', ['pick' => $p, 'slots' => ['q' => ($q + 1) % 3]]);
    if (($x['result'] ?? '') !== 'useless' || mb_strlen($x['text']) < 60 || ($x['slots_wrong'] ?? []) === []) {
        $bad['q']++;
    }
    [$x, $st] = play($r, bv_scene_initial_state($r), 'spec', ['pick' => $p]);
    if (($x['result'] ?? '') !== 'info' || (int) ($st['wr'] ?? 0) !== 0) {
        $bad['partial']++;
    }
}
foreach ($bad as $k => $v) {
    check($v === 0, "901: {$k} — хиб: {$v}");
}
check(count($seen) >= 150, '901: різних книг ' . count($seen));
$r = bv_scene_rules('spec_unclear', 't901-x', 901);
check(play($r, bv_scene_initial_state($r), 'spec', ['pick' => 9])[0] === null, '901: pick поза межами — сміття');
check(play($r, bv_scene_initial_state($r), 'spec', ['pick' => 0, 'slots' => ['q' => 5]])[0] === null, '901: варіант поза межами — сміття');
check(play($r, bv_scene_initial_state($r), 'spec', ['pick' => 0, 'slots' => ['zz' => 0]])[0] === null, '901: чужий слот — сміття');

// ---------- 9.2 scope ----------
echo "\n== 902 board_scope ({$N} варіантів) ==\n";
$bad = ['shape' => 0, 'leak' => 0, 'solve' => 0, 'why' => 0, 'det' => 0, 'consistent' => 0];
$seen = [];
for ($i = 0; $i < $N; $i++) {
    $r = bv_scene_rules('board_scope', "t902-{$i}", 902);
    if ($r !== bv_scene_rules('board_scope', "t902-{$i}", 902)) {
        $bad['det']++;
    }
    $seen[json_encode(array_column($r['cards'], 'text'), JSON_UNESCAPED_UNICODE)] = true;
    $cnt = array_count_values($r['answer']);
    if (count($r['cards']) !== 7 || count(array_unique(array_column($r['cards'], 'text'))) !== 7 || ($cnt['now'] ?? 0) !== 4 || ($cnt['later'] ?? 0) !== 3) {
        $bad['shape']++;
    }
    // Картки «не цього разу» — з частин, названих у листі в рядку «Не цього разу».
    $outLine = $r['facts'][2];
    foreach ($r['cards'] as $ci => $card) {
        foreach (BV_BOARD_SCOPE as [$name, $checks]) {
            if (in_array($card['text'], $checks, true) && (($r['answer'][$ci] === 'later') !== str_contains($outLine, $name))) {
                $bad['consistent']++;
            }
        }
    }
    $js = json_encode(bv_scene_public($r), JSON_UNESCAPED_UNICODE);
    if (str_contains($js, '"answer"') || str_contains($js, '"kinds"')) {
        $bad['leak']++;
    }
    [$x] = play($r, bv_scene_initial_state($r), 'board', ['at' => $r['answer']]);
    if (($x['result'] ?? '') !== 'bug' || !str_contains($x['bug']['say'] ?? '', 'scope')) {
        $bad['solve']++;
    }
    $at = $r['answer'];
    $a = (int) array_search('now', $at, true);
    $b = (int) array_search('later', $at, true);
    [$at[$a], $at[$b]] = [$at[$b], $at[$a]];
    [$x] = play($r, bv_scene_initial_state($r), 'board', ['at' => $at]);
    if (($x['result'] ?? '') !== 'useless' || count($x['cards_wrong'] ?? []) !== 2) {
        $bad['why']++;
    }
}
foreach ($bad as $k => $v) {
    check($v === 0, "902: {$k} — хиб: {$v}");
}
check(count($seen) >= 100, '902: різних дощок ' . count($seen));

// ---------- 9.3 coverage ----------
echo "\n== 903 table_coverage ({$N} варіантів) ==\n";
$bad = ['shape' => 0, 'leak' => 0, 'solve' => 0, 'wrong' => 0, 'det' => 0, 'hole' => 0];
$seen = [];
$variants = ['A' => 0, 'B' => 0];
for ($i = 0; $i < $N; $i++) {
    $r = bv_scene_rules('table_coverage', "t903-{$i}", 903);
    if ($r !== bv_scene_rules('table_coverage', "t903-{$i}", 903)) {
        $bad['det']++;
    }
    $seen[json_encode($r['rows'], JSON_UNESCAPED_UNICODE)] = true;
    if (count($r['rows']) !== 6 || count($r['cols']) !== 3 || count($r['bug_defs']) !== 1 || $r['min_found'] !== 1) {
        $bad['shape']++;
    }
    $hole = $r['bug_defs'][0]['cells'][0][0];
    $tcs = array_column($r['rows'], 1);
    if ($r['rows'][$hole][1] === '—') {
        $variants['A']++;
        if (count(array_unique($tcs)) !== 6) {
            $bad['hole']++;
        }
    } else {
        $variants['B']++;
        if (count(array_unique($tcs)) !== 5 || in_array('—', $tcs, true)) {
            $bad['hole']++;
        }
    }
    $js = json_encode(bv_scene_public($r), JSON_UNESCAPED_UNICODE);
    if (str_contains($js, '"cells"') || str_contains($js, '"card"')) {
        $bad['leak']++;
    }
    [$x] = play($r, bv_scene_initial_state($r), 'check', [[$hole, 2]]);
    if (($x['result'] ?? '') !== 'bug' || !str_contains($x['bug']['say'] ?? '', 'coverage')) {
        $bad['solve']++;
    }
    [$x] = play($r, bv_scene_initial_state($r), 'check', [[($hole + 1) % 6, 1]]);
    if (($x['result'] ?? '') !== 'useless') {
        $bad['wrong']++;
    }
}
foreach ($bad as $k => $v) {
    check($v === 0, "903: {$k} — хиб: {$v}");
}
check($variants['A'] > 100 && $variants['B'] > 100, "903: обидва види дірки (А {$variants['A']}, Б {$variants['B']})");
check(count($seen) >= 200, '903: різних таблиць ' . count($seen));

// ---------- 9.4 find ----------
echo "\n== 904 run_find ({$N} варіантів) ==\n";
$bad = ['shape' => 0, 'leak' => 0, 'blocker' => 0, 'minor' => 0, 'nobug' => 0, 'early' => 0, 'report' => 0, 'rwrong' => 0, 'det' => 0, 'pub' => 0];
$kinds = [];
foreach (range(0, $N - 1) as $i) {
    $r = bv_scene_rules('run_find', "t904-{$i}", 904);
    if ($r !== bv_scene_rules('run_find', "t904-{$i}", 904)) {
        $bad['det']++;
    }
    [$blk, $minor] = $r['kiosk']['bug_kinds'];
    $kinds[$blk . '+' . $minor] = true;
    if ($r['mode'] !== 'find' || $r['bugs'] !== ['blocker', 'report'] || $r['min_found'] !== 2 || count($r['slots']) !== 3) {
        $bad['shape']++;
    }
    $pub = bv_scene_public($r);
    $js = json_encode($pub, JSON_UNESCAPED_UNICODE);
    if (str_contains($js, '"answer"') || str_contains($js, '"slots"') || str_contains($js, 'pay_') || str_contains($js, '"minor"')) {
        $bad['leak']++;
    }
    if (($pub['app_title'] ?? '') !== 'Застосунок «Свято Багвіля»' || !str_contains($pub['sticker'], 'За одне замовлення')) {
        $bad['pub']++;
    }
    $st = bv_scene_initial_state($r);
    // Звіт до стоп-поломки — лише підказка.
    [$x, $st] = play($r, $st, 'report', ['slots' => $r['answer']]);
    if (($x['result'] ?? '') !== 'info' || (int) ($st['wr'] ?? 0) !== 0) {
        $bad['early']++;
    }
    // Правильна покупка без поломки (мінімум дорослих + дітей, що не чіпає стоп-поломку) — «Це поломка!» хибне.
    $m = $r['kiosk']['m'];
    $clean = $blk === 'pay_child' ? ['a' => '0', 'c' => '0'] : ['a' => '0', 'c' => '0'];
    if ($minor !== 'zero') {
        [, $st] = play($r, $st, 'run', $clean);
        [$x, $st] = play($r, $st, 'flag', []);
        if (($x['result'] ?? '') !== 'useless') {
            $bad['nobug']++;
        }
    }
    // Дрібна поломка: інформація, не хибна спроба.
    $minorIn = match ($minor) {
        'zero' => ['a' => '0', 'c' => '0'],
        'over' => $blk === 'pay_child' ? ['a' => (string) ($m + 1), 'c' => '0'] : ['a' => '0', 'c' => (string) ($m + 1)],
        default => $blk === 'pay_child' ? ['a' => '1', 'c' => '0'] : ['a' => '0', 'c' => '1'],
    };
    $wr0 = (int) ($st['wr'] ?? 0);
    [$x, $st] = play($r, $st, 'run', $minorIn);
    [$x, $st] = play($r, $st, 'flag', []);
    if (($x['result'] ?? '') !== 'info' || empty($x['minor']) || (int) ($st['wr'] ?? 0) !== $wr0 || in_array('blocker', $st['f'], true)) {
        $bad['minor']++;
    }
    // Стоп-поломка.
    [$x, $st] = play($r, $st, 'run', $blk === 'pay_child' ? ['a' => '1', 'c' => '1'] : ['a' => '2', 'c' => '0']);
    if (!str_contains($x['text'], 'Помилка оплати')) {
        $bad['blocker']++;
    }
    [$x, $st] = play($r, $st, 'flag', []);
    if (($x['result'] ?? '') !== 'bug' || ($x['report']['slots'] ?? null) !== $r['slots'] || !str_contains($x['bug']['say'] ?? '', 'blocker')) {
        $bad['blocker']++;
    }
    // Хибний звіт: пояснення й слот.
    $w = $r['answer'];
    $w['sev'] = ($w['sev'] + 1) % 3;
    [$x, $st] = play($r, $st, 'report', ['slots' => $w]);
    if (($x['result'] ?? '') !== 'useless' || ($x['slots_wrong'] ?? []) !== ['Серйозність'] || mb_strlen($x['text']) < 40) {
        $bad['rwrong']++;
    }
    [$x, $st] = play($r, $st, 'report', ['slots' => $r['answer']]);
    if (($x['result'] ?? '') !== 'bug' || count($st['f']) !== 2) {
        $bad['report']++;
    }
}
foreach ($bad as $k => $v) {
    check($v === 0, "904: {$k} — хиб: {$v}");
}
check(count($kinds) === 6, '904: усі пари «стоп-поломка + дрібна»: ' . count($kinds));
$r = bv_scene_rules('run_find', 't904-x', 904);
check(play($r, bv_scene_initial_state($r), 'report', ['slots' => ['title' => 7]])[0] === null, '904: варіант поза межами — сміття');
check(play($r, bv_scene_initial_state($r), 'report', ['x' => 1])[0] === null, '904: зайве поле звіту — сміття');
check(play($r, bv_scene_initial_state($r), 'mark', ['marks' => []])[0] === null, '904: позначки тест-кейсів — не в цьому режимі');
$r8 = bv_scene_rules('run_explore', 't804-x', 804);
check(play($r8, bv_scene_initial_state($r8), 'report', ['slots' => []])[0] === null, '804: звіт у вільному пошуку — сміття');
check(str_starts_with(bv_run_buy($r8['kiosk'], 1, 0)['text'], 'Каса: '), '804: каса ярмарку пише як раніше («Каса: …»)');
$foreign = 0;
for ($i = 0; $i < 300; $i++) {
    foreach (['run_explore' => 804, 'run_cases' => 803] as $g => $mid) {
        $foreign += count(array_diff(bv_scene_rules($g, "t8x-{$i}", $mid)['kiosk']['bug_kinds'], BV_RUN_FAIR_BUGS));
    }
}
check($foreign === 0, '8.3 / 8.4: лише поломки каси ярмарку, без поломок застосунку 9.4 (чужих: ' . $foreign . ')');

// ---------- 9.5 release ----------
echo "\n== 905 report_release ({$N} варіантів) ==\n";
$bad = ['shape' => 0, 'leak' => 0, 'solve' => 0, 'why' => 0, 'det' => 0, 'logic' => 0];
$seen = [];
$dec = ['hold' => 0, 'ship' => 0];
for ($i = 0; $i < $N; $i++) {
    $r = bv_scene_rules('report_release', "t905-{$i}", 905);
    if ($r !== bv_scene_rules('report_release', "t905-{$i}", 905)) {
        $bad['det']++;
    }
    $seen[json_encode($r['facts'], JSON_UNESCAPED_UNICODE)] = true;
    $facts = implode("\n", $r['facts']);
    $hasBlock = str_contains($facts, 'блокує');
    $okVerdict = $r['slots'][0]['options'][$r['slots'][0]['ok']];
    $dec[$hasBlock ? 'hold' : 'ship']++;
    if ($hasBlock !== str_starts_with($okVerdict, 'Не випускаємо')) {
        $bad['logic']++;
    }
    if (count($r['slots']) !== 3 || $r['mode'] !== 'build' || str_contains($facts, '{')) {
        $bad['shape']++;
    }
    $js = json_encode(bv_scene_public($r), JSON_UNESCAPED_UNICODE);
    if (str_contains($js, '"ok"') || str_contains($js, '"kinds"')) {
        $bad['leak']++;
    }
    $right = array_combine(array_column($r['slots'], 'key'), array_column($r['slots'], 'ok'));
    [$x] = play($r, bv_scene_initial_state($r), 'build', $right);
    if (($x['result'] ?? '') !== 'bug' || !str_contains($x['bug']['say'] ?? '', 'release')) {
        $bad['solve']++;
    }
    $w = $right;
    $w['verdict'] = ($w['verdict'] + 1) % 2;
    [$x] = play($r, bv_scene_initial_state($r), 'build', $w);
    if (($x['result'] ?? '') !== 'useless' || ($x['slots_wrong'] ?? []) !== ['Рішення'] || mb_strlen($x['text']) < 40) {
        $bad['why']++;
    }
}
foreach ($bad as $k => $v) {
    check($v === 0, "905: {$k} — хиб: {$v}");
}
check($dec['hold'] > 100 && $dec['ship'] > 100, "905: обидва рішення (не випускати {$dec['hold']}, випускати {$dec['ship']})");
check(count($seen) >= 200, '905: різних підсумків ' . count($seen));

// ---------- Світ ----------
echo "\n== Світ ==\n";
bv_register_world_missions();
foreach ([901, 902, 903, 904, 905] as $id) {
    check(bv_world_playable($id), "{$id} грається");
}
check(bv_world_next_playable(805) === 901 && bv_world_next_playable(905) === 1001, '8.5 → 9.1, після 9.5 — 10.1 (Глава 4)');
$ms = bv_world_missions();
check($ms[901]['scene'] === 'spec_scene' && $ms[902]['scene'] === 'board_scene' && $ms[903]['scene'] === 'table_scene'
    && $ms[904]['scene'] === 'run_scene' && $ms[905]['scene'] === 'report_scene', 'типи сцен 901–905');

echo "\n" . ($fails === 0 ? "Усі {$total} перевірок пройдено." : "ПРОВАЛЕНО {$fails} з {$total}.") . "\n";
exit($fails === 0 ? 0 : 1);
