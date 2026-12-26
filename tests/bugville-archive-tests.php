<?php

declare(strict_types=1);

/**
 * AI LAB HUB — тест Рівня 14 «Архів» (Глава 5, Етап Q) без БД: 14.1 query («Скринька звітів», build), 14.2 test data
 * («Дошка майстрів»), 14.3 database, 14.4 migration, 14.5 privacy (таблиця). Генератори; відповідь незалежно виводиться з
 * того, що бачить гравець; публічний вигляд без відповідей; правильні й хибні дії; детермінованість; світ; англійські тексти.
 *   php tests/bugville-archive-tests.php
 * Лише CLI.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../app/bugville/bv-scene-play.php';
require_once __DIR__ . '/../app/bugville/bv-world.php';
require_once __DIR__ . '/../app/bugville/bv-i18n.php';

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

function play(array $r, string $op, mixed $in, ?array $st = null): array
{
    $st ??= bv_scene_initial_state($r);
    $fn = ['board_scene' => ['bv_board_clean', 'bv_scene_board_act'], 'report_scene' => ['bv_report_clean', 'bv_scene_report_act'],
        'table_scene' => ['bv_table_clean', 'bv_scene_table_act']][$r['type']];
    $c = $fn[0]($r, $op, $in);

    return $c === null ? [null, $st] : $fn[1]($r, $st, $op, $c);
}

/** Спільне для всіх місій: детермінованість і публічний вигляд без відповідей. */
function common(string $gen, int $mid, int $i, array &$bad): array
{
    $r = bv_scene_rules($gen, "t{$mid}-{$i}", $mid);
    $bad['det'] += $r === bv_scene_rules($gen, "t{$mid}-{$i}", $mid) ? 0 : 1;
    $js = json_encode(bv_scene_public($r), JSON_UNESCAPED_UNICODE);
    $bad['leak'] += preg_match('/"answer"|"kinds"|"cells"|"ok"|"records"|"query":|"swap_pairs"|bug_defs|query_/', $js) === 1 ? 1 : 0;

    return $r;
}

function report(int $mid, array $bad): void
{
    foreach ($bad as $k => $v) {
        check($v === 0, "{$mid}: {$k} — хиб: {$v}");
    }
}

$N = 400;
$done = ['found' => 1, 'total' => 1, 'missing' => 0, 'useless' => 0, 'min_found' => 1];

// ---------- 14.1 query ----------
echo "\n== 1401 report_query ({$N}) ==\n";
$bad = ['det' => 0, 'leak' => 0, 'shape' => 0, 'solve' => 0, 'unique' => 0, 'wrong' => 0, 'word' => 0];
$tasks = [];
for ($i = 0; $i < $N; $i++) {
    $r = common('report_query', 1401, $i, $bad);
    if (count($r['slots']) !== 3 || count($r['facts']) !== 6 || array_filter($r['slots'], static fn($s) => count(array_unique($s['options'])) !== 3) !== []) {
        $bad['shape']++;
    }
    // Записи читаємо з тексту, як гравець: «Назва»: рік видання N, узяли разів N, повернути до дд.мм.
    preg_match('/^Сьогодні: (\d\d)\.(\d\d)\./u', $r['facts'][0], $t);
    $recs = [];
    foreach (array_slice($r['facts'], 1) as $f) {
        preg_match('/рік видання (\d+), узяли разів (\d+), повернути до (\d\d)\.(\d\d)$/u', $f, $m);
        $recs[] = ['Рік видання' => (int) $m[1], 'Узяли разів' => (int) $m[2], 'Повернути до' => (int) ($m[4] . $m[3])];
    }
    $pick = static function (string $field, string $cond, string $val) use ($recs): array {
        $x = $field === 'Повернути до' ? (int) (substr($val, 3) . substr($val, 0, 2)) : (int) $val;

        return array_keys(array_filter($recs, static fn(array $q) => match (true) {
            str_starts_with($cond, 'Раніше'), str_starts_with($cond, 'Менше') => $q[$field] < $x,
            str_starts_with($cond, 'Не ') => $q[$field] <= $x,
            default => $q[$field] > $x,
        }));
    };
    $right = array_combine(array_column($r['slots'], 'key'), array_column($r['slots'], 'ok'));
    [$f, $c, $v] = array_column($r['slots'], 'options');
    $tasks[$f[$right['field']]] = true;
    // Що треба знайти — з доручення, без фільтра.
    $goal = strip_tags($r['intro']);
    $want = array_keys(array_filter($recs, static fn(array $q) => match (true) {
        str_contains($goal, 'прострочені') => $q['Повернути до'] < (int) ($t[2] . $t[1]),
        preg_match('/видані до (\d+) року/u', $goal, $m) === 1 => $q['Рік видання'] < (int) $m[1],
        preg_match('/менше (\d+) разів/u', $goal, $m) === 1 => $q['Узяли разів'] < (int) $m[1],
    }));
    if (count($want) !== 2 || $pick($f[$right['field']], $c[$right['cond']], $v[$right['value']]) !== $want) {
        $bad['solve']++;
    }
    foreach ([0, 1, 2] as $ci) {   // жодна інша пара «умова + значення» не дає того самого списку
        foreach ([0, 1, 2] as $vi) {
            if (($ci !== $right['cond'] || $vi !== $right['value']) && $pick($f[$right['field']], $c[$ci], $v[$vi]) === $want) {
                $bad['unique']++;
            }
        }
    }
    [$x] = play($r, 'build', $right);
    $bad['word'] += ($x['result'] ?? '') === 'bug' && str_contains($x['bug']['say'] ?? '', 'query') ? 0 : 1;
    foreach ($r['slots'] as $s) {
        [$x] = play($r, 'build', [$s['key'] => ($s['ok'] + 1) % 3] + $right);
        if (($x['result'] ?? '') !== 'useless' || ($x['slots_wrong'] ?? []) !== [$s['label']] || mb_strlen($x['text']) < 50) {
            $bad['wrong']++;
        }
    }
}
report(1401, $bad);
check(count($tasks) === 3, '1401: трапляються всі три завдання — прострочені, старі, рідкісні');
check(play($r, 'build', ['zzz' => 0])[0] === null, '1401: чуже поле — сміття');

// ---------- 14.2 test data ----------
echo "\n== 1402 board_data ({$N}) ==\n";
$bad = ['det' => 0, 'leak' => 0, 'shape' => 0, 'rule' => 0, 'solve' => 0, 'twin' => 0, 'real' => 0, 'two' => 0];
for ($i = 0; $i < $N; $i++) {
    $r = common('board_data', 1402, $i, $bad);
    $cnt = array_count_values($r['answer']);
    if (count($r['cards']) !== 8 || count(array_unique(array_column($r['cards'], 'text'))) !== 8 || ($cnt['take'] ?? 0) !== 5) {
        $bad['shape']++;
    }
    $adults = [];
    $cover = [];
    foreach ($r['cards'] as $k => $c) {   // незалежно: випадок — з тексту картки
        $age = preg_match('/вік: (\d+)$/u', $c['text'], $m) === 1 ? (int) $m[1] : null;
        $isReal = $c['tags'] !== ['вигаданий запис'];
        if ($isReal !== !str_starts_with($c['text'], 'Тестовий читач') || ($isReal && $r['answer'][$k] !== 'skip')) {
            $bad['rule']++;
        }
        if (!$isReal) {
            $case = $age === null ? 'empty' : ($age === 17 || $age === 18 ? (string) $age : ($age < 17 ? 'child' : 'adult'));
            if ($case === 'adult') {
                $adults[] = $k;
            }
            if ($r['answer'][$k] === 'take') {
                $cover[$case] = true;
            }
        }
    }
    $bad['rule'] += count($cover) === 5 && count($adults) === 2 ? 0 : 1;
    $at = array_values($r['answer']);
    [$x] = play($r, 'board', ['at' => $at]);
    $bad['solve'] += ($x['result'] ?? '') === 'bug' && str_contains($x['bug']['say'] ?? '', 'test data') ? 0 : 1;
    $w = $at;
    [$w[$adults[0]], $w[$adults[1]]] = [$w[$adults[1]], $w[$adults[0]]];
    [$x] = play($r, 'board', ['at' => $w]);
    $bad['twin'] += ($x['result'] ?? '') === 'bug' ? 0 : 1;   // будь-який із двох дорослих підходить
    $real = (int) array_search('real', $r['kinds'], true);
    $w = $at;
    [$w[$real], $w[$adults[$at[$adults[0]] === 'take' ? 0 : 1]]] = ['take', 'skip'];
    [$x] = play($r, 'board', ['at' => $w]);
    $bad['real'] += ($x['result'] ?? '') === 'useless' ? 0 : 1;
    $w = $at;
    $child = (int) array_search('child', $r['kinds'], true);
    $w[$child] = 'skip';
    $w[$adults[0]] = $w[$adults[1]] = 'take';
    [$x] = play($r, 'board', ['at' => $w]);
    $bad['two'] += ($x['result'] ?? '') === 'useless' ? 0 : 1;   // двоє дорослих замість дитини — ні
}
report(1402, $bad);

// ---------- 14.3 database ----------
echo "\n== 1403 table_database ({$N}) ==\n";
$bad = ['det' => 0, 'leak' => 0, 'shape' => 0, 'rule' => 0, 'solve' => 0, 'wrong' => 0];
$kinds = [];
for ($i = 0; $i < $N; $i++) {
    $r = common('table_database', 1403, $i, $bad);
    $diff = [];
    foreach ($r['rows'] as $k => [$what, $sd, $bd]) {
        if (str_ends_with($what, 'читач')) {
            if ($sd !== $bd) {
                $diff[] = [[$k, 1], [$k, 2]];
                $kinds['reader'] = true;
            }
            continue;
        }
        $bad['shape'] += preg_match('/^2026\.(\d\d)\.(\d\d)$/', $bd, $m) === 1 && checkdate((int) $m[1], (int) $m[2], 2026)
            && checkdate((int) substr($sd, 3), (int) substr($sd, 0, 2), 2026) ? 0 : 1;
        if ($sd !== "{$m[2]}.{$m[1]}") {
            $diff[] = [[$k, 1], [$k, 2]];
            $kinds[$sd === "{$m[1]}.{$m[2]}" ? 'swap' : 'day'] = true;
        }
    }
    $bad['rule'] += $diff === [$r['bug_defs'][0]['cells']] ? 0 : 1;
    foreach ($r['bug_defs'][0]['cells'] as $cell) {
        [$x] = play($r, 'check', [$cell]);
        $bad['solve'] += ($x['result'] ?? '') === 'bug' && str_contains($x['bug']['say'] ?? '', 'database') ? 0 : 1;
    }
    [$row, $col] = $r['bug_defs'][0]['cells'][0];
    foreach ([[($row + 1) % 8, $col], [($row + 3) % 8, 2], [$row, 0]] as $cell) {
        [$x] = play($r, 'check', [$cell]);
        $bad['wrong'] += ($x['result'] ?? '') === 'useless' ? 0 : 1;
    }
}
report(1403, $bad);
check(count($kinds) === 3, '1403: трапляються всі три поломки — читач, день, день і місяць навпаки');

// ---------- 14.4 migration ----------
echo "\n== 1404 table_migration ({$N}) ==\n";
$bad = ['det' => 0, 'leak' => 0, 'shape' => 0, 'rule' => 0, 'solve' => 0, 'wrong' => 0];
$kinds = [];
for ($i = 0; $i < $N; $i++) {
    $r = common('table_migration', 1404, $i, $bad);
    $by = array_column($r['rows'], null, 0);
    $bad['shape'] += count($by) === 6 ? 0 : 1;
    preg_match('/двійників \((\d+)\)/u', $r['caption'], $m);
    $unexpl = [];
    foreach ($r['rows'] as $k => [$name, $was, $now]) {
        $exp = match ($name) {
            'Усього записів' => (int) $was - (int) $m[1],
            'Двійників' => 0,
            default => (int) $was,
        };
        if ((int) $now !== $exp) {
            $unexpl[] = $k;
            $kinds[$name] = true;
        }
    }
    $row = $r['bug_defs'][0]['cells'][0][0];
    $bad['rule'] += $unexpl === [$row] && (int) $by['Двійників'][1] === (int) $m[1] ? 0 : 1;
    [$x] = play($r, 'check', [[$row, 2]]);
    $bad['solve'] += ($x['result'] ?? '') === 'bug' && str_contains($x['bug']['say'] ?? '', 'migration') ? 0 : 1;
    foreach (array_diff(range(0, 5), [$row]) as $k) {
        [$x] = play($r, 'check', [[$k, 2]]);
        $bad['wrong'] += ($x['result'] ?? '') === 'useless' ? 0 : 1;
    }
}
report(1404, $bad);
check(count($kinds) === 4, '1404: трапляються всі чотири поломки — рядки, назви, дати, «ї»');

// ---------- 14.5 privacy ----------
echo "\n== 1405 table_privacy ({$N}) ==\n";
$bad = ['det' => 0, 'leak' => 0, 'shape' => 0, 'rule' => 0, 'solve' => 0, 'half' => 0, 'wrong' => 0, 'phone' => 0];
$kinds = [];
for ($i = 0; $i < $N; $i++) {
    $r = common('table_privacy', 1405, $i, $bad);
    $real = [];
    foreach ($r['rows'] as $k => [$name, $ph, $ad, $em]) {
        $bad['shape'] += $name === (string) ($k + 1) ? 0 : 1;
        $bad['phone'] += preg_match('/^(000\d\d|[2-8]\d{4})$/', $ph) === 1 ? 0 : 1;   // жодного справжнього формату номера
        foreach ([1 => str_starts_with($ph, '000'), 2 => str_starts_with($ad, 'вул. Тестова,'), 3 => str_ends_with($em, '@example.com')] as $col => $fake) {
            if (!$fake) {
                $real[] = [$k, $col];
                $kinds[$col] = true;
            }
        }
    }
    $cells = array_map(static fn($b) => $b['cells'][0], $r['bug_defs']);
    sort($cells);
    $bad['rule'] += $real === $cells && count($cells) === 2 && $cells[0][0] !== $cells[1][0] && $r['min_found'] === 2 ? 0 : 1;
    [$x, $st] = play($r, 'check', [$cells[0]]);
    $bad['half'] += ($x['result'] ?? '') === 'bug' && bv_scene_summary($r, $st)['missing'] === 1 ? 0 : 1;
    [$x, $st] = play($r, 'check', [$cells[1]], $st);
    $bad['solve'] += bv_scene_summary($r, $st)['missing'] === 0 && str_contains($x['bug']['say'] ?? '', 'privacy') ? 0 : 1;
    [$x] = play($r, 'check', [[$cells[0][0], 0]]);
    $bad['wrong'] += ($x['result'] ?? '') === 'useless' ? 0 : 1;
}
report(1405, $bad);
check(count($kinds) === 3, '1405: трапляються і телефон, і адреса, і пошта');

// ---------- Розбори, світ, англійська ----------
echo "\n== Розбори, світ, англійська ==\n";
bv_register_world_missions();
$gens = [1401 => ['report_query', 'межі'], 1402 => ['board_data', 'випадок'], 1403 => ['table_database', 'базою'], 1404 => ['table_migration', 'переїзду'], 1405 => ['table_privacy', 'вигадане']];
foreach ($gens as $mid => [$gen, $needle]) {
    $r = bv_scene_rules($gen, 'x', $mid);
    check(str_contains(bv_scene_explain($done, $r['type'], $r), $needle), "{$mid}: свій розбір");
    check(bv_world_playable($mid) && (bv_world_missions()[$mid]['scene_gen'] ?? '') === $gen, "{$mid} грається, генератор {$gen}");
    $miss = [];
    for ($i = 0; $i < 60; $i++) {
        $r = bv_scene_rules($gen, "en{$mid}-{$i}", $mid);
        $texts = [];
        $pub = [bv_scene_public($r), $r['hints'], array_map(static fn($b) => bv_scene_bug_card($r, $b), $r['bugs']), bv_scene_explain($done, $r['type'], $r)];
        array_walk_recursive($pub, static function ($v) use (&$texts): void {
            if (is_string($v) && preg_match(BV_TR_CYR, $v) === 1) {
                $texts[] = $v;
            }
        });
        foreach ($texts as $t) {
            if (bv_tr_one($t, 'en') === null) {
                $miss[$t] = true;
            }
        }
    }
    check($miss === [], "{$mid}: усі тексти мають англійську" . ($miss === [] ? '' : ' — бракує ' . count($miss) . ': ' . implode(' | ', array_slice(array_keys($miss), 0, 4))));
}
check(bv_world_next_playable(1305) === 1401, 'після 13.5 — 14.1');
check(bv_world_next_playable(1405) === 1501, 'після 14.5 — 15.1');

echo "\nУсього перевірок: {$total}, хибних: {$fails}\n";
exit($fails === 0 ? 0 : 1);
