<?php

declare(strict_types=1);

/**
 * AI LAB HUB — тест Рівня 15 «Фабрика» (Глава 5, Етап R) без БД: 15.1 automation і 15.2 script («Дошка майстрів»), 15.3 assert
 * («Книга вимог»), 15.4 flaky і 15.5 pipeline (таблиця). Відповідь незалежно виводиться з того, що бачить гравець; публічний
 * вигляд без відповідей; правильні й хибні дії; детермінованість; світ; англійські тексти.
 *   php tests/bugville-factory-tests.php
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
    $fn = ['board_scene' => ['bv_board_clean', 'bv_scene_board_act'], 'spec_scene' => ['bv_spec_clean', 'bv_scene_spec_act'],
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
    $bad['leak'] += preg_match('/"answer"|"kinds"|"cells"|"ok"|"why"|"swap_pairs"|"order_say"|bug_defs/', $js) === 1 ? 1 : 0;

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

// ---------- 15.1 automation ----------
echo "\n== 1501 board_robot ({$N}) ==\n";
$bad = ['det' => 0, 'leak' => 0, 'shape' => 0, 'rule' => 0, 'solve' => 0, 'wrong' => 0];
for ($i = 0; $i < $N; $i++) {
    $r = common('board_robot', 1501, $i, $bad);
    $cnt = array_count_values($r['answer']);
    $bad['shape'] += count($r['cards']) === 6 && $cnt['robot'] === 3 && $cnt['hand'] === 3 && count(array_unique(array_column($r['cards'], 'text'))) === 6 ? 0 : 1;
    foreach ($r['cards'] as $k => $c) {   // незалежно: лише дві позначки під карткою й правило з дошки
        $often = in_array($c['tags'][0], ['щоночі', 'щодня', 'щотижня', 'після кожної зміни'], true);
        $clear = in_array($c['tags'][1], ['результат — число', 'так або ні'], true);
        $bad['rule'] += ($r['answer'][$k] === 'robot') === ($often && $clear) ? 0 : 1;
    }
    // Обидві пастки є завжди: «раз, але число / так-ні» і «часто, але на око чи рідко й на думку».
    $bad['rule'] += in_array('once', $r['kinds'], true) && in_array('eye', $r['kinds'], true) ? 0 : 1;
    $at = array_values($r['answer']);
    [$x] = play($r, 'board', ['at' => $at]);
    $bad['solve'] += ($x['result'] ?? '') === 'bug' && str_contains($x['bug']['say'] ?? '', 'automation') ? 0 : 1;
    foreach (array_keys($at) as $k) {
        $w = $at;
        $w[$k] = $at[$k] === 'robot' ? 'hand' : 'robot';
        [$x] = play($r, 'board', ['at' => $w]);
        $bad['wrong'] += ($x['result'] ?? '') === 'useless' && ($x['cards_wrong'] ?? []) === [$k] ? 0 : 1;
    }
}
report(1501, $bad);

// ---------- 15.2 script ----------
echo "\n== 1502 board_script ({$N}) ==\n";
$bad = ['det' => 0, 'leak' => 0, 'shape' => 0, 'rule' => 0, 'solve' => 0, 'twin' => 0, 'wrong' => 0, 'text' => 0];
$goals = [];
for ($i = 0; $i < $N; $i++) {
    $r = common('board_script', 1502, $i, $bad);
    $bad['shape'] += count($r['cards']) === 7 && count(array_unique(array_column($r['cards'], 'text'))) === 7 && count(array_keys($r['answer'], 'aside', true)) === 2 ? 0 : 1;
    $inputs = [];
    foreach ($r['cards'] as $k => $c) {   // місце — з тексту: відкрити → ввести → натиснути → перевірити; решта — без точної дії
        $want = match (true) {
            str_starts_with($c['text'], 'Відкрити ') => ['p1'],
            str_starts_with($c['text'], 'Ввести в поле «') => ['p2', 'p3'],
            preg_match('/^Натиснути «/u', $c['text']) === 1 => ['p4'],
            str_starts_with($c['text'], 'Перевірити: ') => ['p5'],
            default => ['aside'],
        };
        $bad['rule'] += in_array($r['answer'][$k], $want, true) ? 0 : 1;
        if ($want === ['p2', 'p3']) {
            $inputs[] = $k;
        }
    }
    $goals[mb_substr($r['facts'][0], 0, 18)] = true;
    if (preg_match('/Дорослих (\d+), дітей (\d+)/u', $r['facts'][0], $m) === 1) {   // сума порахована правильно
        preg_match('/— (\d+) грн, дитячий — (\d+) грн/u', $r['facts'][1], $p);
        $last = $r['cards'][(int) array_search('p5', $r['answer'], true)]['text'];
        $bad['rule'] += $last === 'Перевірити: сума ' . ($m[1] * $p[1] + $m[2] * $p[2]) . ' грн' ? 0 : 1;
    }
    $at = array_values($r['answer']);
    [$x] = play($r, 'board', ['at' => $at]);
    $bad['solve'] += ($x['result'] ?? '') === 'bug' && str_contains($x['bug']['say'] ?? '', 'script') ? 0 : 1;
    $w = $at;
    [$w[$inputs[0]], $w[$inputs[1]]] = [$w[$inputs[1]], $w[$inputs[0]]];
    [$x] = play($r, 'board', ['at' => $w]);
    $bad['twin'] += ($x['result'] ?? '') === 'bug' ? 0 : 1;   // поля можна вводити в будь-якому порядку
    foreach ([['p4', 'p5'], ['p1', 'p2'], ['p5', 'aside'], ['p3', 'p4']] as [$a, $b]) {
        $w = $at;
        $ka = (int) array_search($a, $at, true);
        $kb = (int) array_search($b, $at, true);
        [$w[$ka], $w[$kb]] = [$b, $a];
        [$x] = play($r, 'board', ['at' => $w]);
        $bad['wrong'] += ($x['result'] ?? '') === 'useless' ? 0 : 1;
        $bad['text'] += str_starts_with($x['text'] ?? '', 'Робот спробував виконати сценарій: на своїх місцях 3 з 5') === ($b !== 'aside') && !str_contains($x['text'] ?? '', 'поломк') ? 0 : 1;
    }
}
report(1502, $bad);
check(count($goals) === 3, '1502: трапляються всі три сценарії — каса, бланк, вхід');
$old = bv_scene_rules('board_steps', 'old', 402);
$w = array_values($old['answer']);
[$i1, $i2] = [array_search('p1', $w, true), array_search('p4', $w, true)];
[$w[$i1], $w[$i2]] = ['p4', 'p1'];
check(str_starts_with(play($old, 'board', ['at' => $w])[0]['text'], 'Майстер спробував повторити: на своїх місцях 2 з 4'), '4.2: текст «Майстер спробував повторити» не змінився');

// ---------- 15.3 assert ----------
echo "\n== 1503 spec_assert ({$N}) ==\n";
$bad = ['det' => 0, 'leak' => 0, 'shape' => 0, 'rule' => 0, 'screen' => 0, 'solve' => 0, 'wrong' => 0];
$empties = [];
$names = [];
for ($i = 0; $i < $N; $i++) {
    $r = common('spec_assert', 1503, $i, $bad);
    $bad['shape'] += count($r['reqs']) === 5 && count($r['facts']) === 7 ? 0 : 1;
    preg_match('/коштує (\d+) грн/u', $r['facts'][0], $m);
    $p = (int) $m[1];
    $weak = [];
    $broken = [];
    foreach ($r['reqs'] as $k => $q) {
        preg_match('/^«(.+?)»\. Робот (.+)\. Перевірка: (.+)\.$/u', $q, $m);
        [, $name, $do, $assert] = $m;
        $names[$name] = true;
        if (in_array($assert, ['1 = 1', 'на екрані те, що на екрані', 'на екрані щось є або нічого немає'], true)) {
            $weak[] = $k;
            $empties[$assert] = true;
        }
        // Що мало бути на екрані — рахуємо самі, з дії робота.
        preg_match('/(\d+)/', $do, $n);
        $want = match ($name) {
            'Сума покупки' => (int) $n[1] * $p . ' грн',
            'Решта' => (100 - $p) . ' грн',
            'Нуль квитків' => '«Введіть число від 1»',
            'Вільні місця' => 'вільних місць ' . ((int) preg_replace('/.*місць /u', '', $do) - 2),
            'Порожній пароль' => '«Введіть пароль»',
            default => 'дата ' . preg_replace('/.*на /u', '', $do),
        };
        if ($r['facts'][$k + 1] !== "✓ «{$name}» — на екрані: {$want}") {
            $broken[] = $k;
        }
    }
    $bad['rule'] += $weak === [$r['answer']['pick']] ? 0 : 1;
    $bad['screen'] += $broken === $weak ? 0 : 1;   // саме там, де перевірка порожня, на екрані хибне
    foreach (array_keys($r['reqs']) as $k) {
        [$x] = play($r, 'spec', ['pick' => $k]);
        if ($k === $r['answer']['pick']) {
            $bad['solve'] += ($x['result'] ?? '') === 'bug' && str_contains($x['bug']['say'] ?? '', 'assert') ? 0 : 1;
        } else {
            $bad['wrong'] += ($x['result'] ?? '') === 'useless' && str_ends_with($x['text'], 'Шукайте інший автотест.') ? 0 : 1;
        }
    }
}
report(1503, $bad);
check(count($empties) === 3 && count($names) === 6, '1503: трапляються всі три порожні перевірки й усі шість автотестів');
check(play($r, 'spec', ['pick' => null])[0]['text'] === 'Торкніться автотесту, який нічого не перевіряє.', '1503: без вибору — підказка про автотест, а не про пекарню');
$old = bv_scene_rules('spec_violated', 'old', 701);
check(play($old, 'spec', ['pick' => null])[0]['text'] === 'Торкніться правила в книзі, яке пекарня порушила.'
    && str_ends_with(play($old, 'spec', ['pick' => ($old['answer']['pick'] + 1) % 5])[0]['text'], ' Шукайте інше.'), '7.1: тексти пекарні не змінилися');

// ---------- 15.4 flaky ----------
echo "\n== 1504 table_flaky ({$N}) ==\n";
$bad = ['det' => 0, 'leak' => 0, 'shape' => 0, 'rule' => 0, 'solve' => 0, 'wrong' => 0];
$cols = [];
for ($i = 0; $i < $N; $i++) {
    $r = common('table_flaky', 1504, $i, $bad);
    $bad['shape'] += count($r['rows']) === 10 && count($r['cols']) === 5 && array_unique(array_map('count', $r['rows'])) === [5] ? 0 : 1;
    $sus = [];
    for ($c = 1; $c <= 4; $c++) {   // незалежно: результат змінився, а частину того дня не змінювали
        for ($n = 1; $n < 10; $n++) {
            $now = $r['rows'][$n][$c];
            if (!str_starts_with($now, '✎') && mb_substr($now, -1) !== mb_substr($r['rows'][$n - 1][$c], -1)) {
                $sus[$c] = ($sus[$c] ?? 0) + 1;
            }
        }
    }
    $col = $r['bug_defs'][0]['cells'][0][1];
    $bad['rule'] += array_keys($sus) === [$col] && $sus[$col] >= 4 && !str_contains(implode('', array_column($r['rows'], $col)), '✎') ? 0 : 1;
    $cols[$r['cols'][$col]] = true;
    for ($n = 0; $n < 10; $n++) {
        [$x] = play($r, 'check', [[$n, $col]]);
        $bad['solve'] += ($x['result'] ?? '') === 'bug' && str_contains($x['bug']['say'] ?? '', 'flaky') ? 0 : 1;
    }
    foreach (array_diff(range(0, 4), [$col]) as $c) {
        [$x] = play($r, 'check', [[5, $c]]);
        $bad['wrong'] += ($x['result'] ?? '') === 'useless' ? 0 : 1;
    }
}
report(1504, $bad);
check(count($cols) === 4, '1504: нестабільним буває кожен із чотирьох автотестів');

// ---------- 15.5 pipeline ----------
echo "\n== 1505 table_pipeline ({$N}) ==\n";
$bad = ['det' => 0, 'leak' => 0, 'shape' => 0, 'rule' => 0, 'solve' => 0, 'wrong' => 0];
$kinds = [];
for ($i = 0; $i < $N; $i++) {
    $r = common('table_pipeline', 1505, $i, $bad);
    $viol = [];
    $stop = 0;
    foreach ($r['rows'] as $k => [$ver, $build, $tests, $rel]) {
        $green = $build === '✓' && preg_match('/^(\d+) з (\d+)$/u', $tests, $m) === 1 && $m[1] === $m[2];
        $stop += $rel === 'зупинено' ? 1 : 0;
        $bad['shape'] += $green && $rel === 'зупинено' ? 1 : 0;   // зелену версію конвеєр не зупиняє
        if (!$green && $rel === 'випущено') {
            $viol[] = $k;
            $kinds[$tests === 'не запускали' ? 'none' : 'red'] = true;
        }
    }
    $bad['shape'] += count($r['rows']) === 7 && $stop === 2 && count(array_unique(array_column($r['rows'], 0))) === 7 ? 0 : 1;
    $row = $r['bug_defs'][0]['cells'][0][0];
    $bad['rule'] += $viol === [$row] ? 0 : 1;
    foreach (range(0, 6) as $k) {
        [$x] = play($r, 'check', [[$k, 3]]);
        if ($k === $row) {
            $bad['solve'] += ($x['result'] ?? '') === 'bug' && str_contains($x['bug']['say'] ?? '', 'pipeline') ? 0 : 1;
        } else {
            $bad['wrong'] += ($x['result'] ?? '') === 'useless' ? 0 : 1;
        }
    }
}
report(1505, $bad);
check(count($kinds) === 2, '1505: трапляються обидві поломки — червона перевірка й версія без перевірок');

// ---------- Розбори, світ, англійська ----------
echo "\n== Розбори, світ, англійська ==\n";
bv_register_world_missions();
$gens = [1501 => ['board_robot', 'однозначний'], 1502 => ['board_script', 'останній крок'], 1503 => ['spec_assert', 'уміє не пройти'], 1504 => ['table_flaky', 'причину'], 1505 => ['table_pipeline', 'зупиняє']];
foreach ($gens as $mid => [$gen, $needle]) {
    $r = bv_scene_rules($gen, 'x', $mid);
    check(str_contains(bv_scene_explain($done, $r['type'], $r), $needle), "{$mid}: свій розбір");
    check(bv_world_playable($mid) && (bv_world_missions()[$mid]['scene_gen'] ?? '') === $gen, "{$mid} грається, генератор {$gen}");
    $miss = [];
    for ($i = 0; $i < 150; $i++) {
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
// Вітання майстра Гайки: гість і гравець з іменем (імʼя — у <span translate="no">, лишається як є).
$src = (string) file_get_contents(__DIR__ . '/../public/bugville-classic.php');
$hello = ['Привіт{h}! Я майстер Гайка. У місті Багвіль усе ламається: автомати, пошта, бібліотека. Допоможи мені <em>знайти поломки</em>, і я розповім, як вони називаються.',
    'Чудово{h}! Поломки ви вже знаходите. Тепер навчимося <em>розповідати про них</em> так, щоб майстри одразу все зрозуміли. Глава 2 починається в будинку «Ратуша».',
    'Чудово{h}! Ви вже знаходите поломки й пишете звіти. Тепер <em>ніби справжня робота</em>: перевіряти за вимогами, складати перевірки й вирішувати, чи можна випускати. Глава 3 починається в будинку «Пекарня».',
    'Вітаю на шляху Middle{h}! Тепер учимося <em>планувати перевірки</em>: вирішувати, як перевіряти і що першим, ще до того, як щось натиснули. Глава 4 починається в будинку «Порт».',
    'Друга глава шляху Middle{h}! Тепер зазирнемо <em>за екран</em>: як програми пишуть одна одній, де лежать дані і як роботи самі проганяють перевірки. Глава 5 починається в будинку «Телеграф».',
    'З поверненням{h}! Наступна поломка ховається в місії <em>«Конвеєр»</em>.'];
$miss = [];
foreach ($hello as $t) {
    foreach (['', ', <span translate="no">Оксана</span>'] as $h) {
        $en = bv_tr_one(str_replace('{h}', $h, $t), 'en');
        if ($en === null || ($h !== '' && !str_contains($en, $h)) || preg_match(BV_TR_CYR, str_replace($h, '', $en)) === 1) {
            $miss[] = mb_substr($t, 0, 30);
        }
    }
}
check($miss === [] && substr_count($src, "\$hi . '!") === 6, 'вітання майстра мають англійську, імʼя гравця лишається' . ($miss === [] ? '' : ': ' . implode(' | ', $miss)));
check(bv_world_next_playable(1405) === 1501, 'після 14.5 — 15.1');
check(bv_world_next_playable(1505) === null, 'після 15.5 нових місій ще немає');

echo "\nУсього перевірок: {$total}, хибних: {$fails}\n";
exit($fails === 0 ? 0 : 1);
