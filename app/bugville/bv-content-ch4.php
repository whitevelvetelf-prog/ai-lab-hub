<?php

declare(strict_types=1);

/**
 * Багвіль — завдання іспитів Глави 4 (Етап O; іспити 9110–9112). Для кожної місії 1001–1205 — генератор варіанта
 * «один правильний вибір» на основі ТОГО САМОГО генератора сцени (таблиця, «Карта станів», «Книга вимог», дошки,
 * «Скринька звітів»): ті самі правила, числа й пастки, лише замість дій у сцені — питання з 3–5 відповідями.
 * Сцени місій лишаються сценами; ці генератори — лише для іспитів.
 * Документ «Багвіль: Глава 4 — пропозиція», затверджений власницею 2026-12-01.
 */

require_once __DIR__ . '/bv-config.php';
require_once __DIR__ . '/bv-content.php';
require_once __DIR__ . '/bv-content-ch2.php';
require_once __DIR__ . '/bv-content-ch3.php';
require_once __DIR__ . '/bv-scenes.php';

function bv_content_ch4_generators(): array
{
    return [
        'ex_decision' => 'bv_ex_decision', 'ex_state' => 'bv_ex_state', 'ex_pairwise' => 'bv_ex_pairwise', 'ex_guess' => 'bv_ex_guess',
        'ex_usecase' => 'bv_ex_usecase', 'ex_risk' => 'bv_ex_risk', 'ex_impact' => 'bv_ex_impact', 'ex_estimate' => 'bv_ex_estimate',
        'ex_plan' => 'bv_ex_plan', 'ex_exit' => 'bv_ex_exit', 'ex_unit' => 'bv_ex_unit', 'ex_integration' => 'bv_ex_integration',
        'ex_acceptance' => 'bv_ex_acceptance', 'ex_performance' => 'bv_ex_performance', 'ex_usability' => 'bv_ex_usability',
    ];
}

/** Рядок таблиці, у якому поломка, і три інші (без «Усього»), — індекси в порядку «спершу правильний». */
function bv_ex4_rows(BvRng $rng, array $r, int $skipLast = 0): array
{
    $bad = $r['bug_defs'][0]['cells'][0][0];
    $all = array_keys($r['rows']);
    if ($skipLast > 0) {
        $all = array_slice($all, 0, count($all) - $skipLast);
    }
    $others = array_slice($rng->shuffle(array_values(array_diff($all, [$bad]))), 0, 3);

    return array_merge([$bad], $others);
}

/**
 * Дошка з двома стовпцями: «Яка картка — у стовпці …?» — одна картка цього стовпця і три з іншого (4 варіанти замість
 * 50 на 50). Стовпець для питання — від seed.
 */
function bv_ex4_board(BvRng $rng, array $r, string $kind, string $lead, array $items): array
{
    $place = $rng->pick($r['places']);
    $in = array_keys($r['answer'], $place['key'], true);
    $out = array_values(array_diff(array_keys($r['answer']), $in));
    $idx = array_merge([$rng->pick($in)], array_slice($rng->shuffle($out), 0, 3));
    $opts = array_map(static fn($i) => $r['cards'][$i]['text'], $idx);

    return bv_pack(['kind' => $kind], $lead, 'Яка картка — у стовпці «' . $place['label'] . '» (' . $place['note'] . ')?', bv_ex_rows($opts, 0), $rng,
        bv_ex_explain($r['bug_defs'][0]['show']), $r['wrong_hint'] ?? $r['hints'][0], bv_ex_items($items));
}

// ---------- Рівень 10 «Порт» ------------------------------------------------------------------------------------

function bv_ex_decision(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_table_gen_decision($rng, 1001);
    $fmt = static fn(array $row) => "Клуб: {$row[0]} · Вихідний: {$row[1]} · Дитина: {$row[2]} → {$row[3]}";
    $opts = array_map(static fn($i) => $fmt($r['rows'][$i]), bv_ex4_rows($rng, $r));

    return bv_pack(['kind' => 'decision'], 'Каса порту. ' . $r['caption'], 'У якому рядку таблиці рішень знижку пораховано хибно?',
        bv_ex_rows($opts, 0), $rng, bv_ex_explain($r['bug_defs'][0]['card']), $r['hints'][1]);
}

function bv_ex_state(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_state_gen_ferry($rng, 1002);
    $b = $r['bug'];
    $fmt = static fn(string $f, string $a, string $t) => '«' . BV_STATE_STATES[$f] . '» + кнопка «' . BV_STATE_ACTIONS[$a] . '» → «' . BV_STATE_STATES[$t] . '»';
    $good = array_values(array_filter(BV_STATE_SCHEMA, static fn($s) => !($s[0] === $b['from'] && $s[1] === $b['action'])));
    $opts = [$fmt($b['from'], $b['action'], $b['to'])];
    foreach (array_slice($rng->shuffle($good), 0, 3) as [$f, $a, $t]) {
        $opts[] = $fmt($f, $a, $t);
    }
    $schema = array_map(static fn($s) => $s['from'] . ' — «' . $s['action'] . '» → ' . $s['to'], $r['schema']);

    return bv_pack(['kind' => 'state'], 'Пульт порома. Схема дозволених переходів:', 'Який перехід із журналу пульта суперечить схемі?',
        bv_ex_rows($opts, 0), $rng, bv_ex_explain($r['bug_defs'][0]['show']), $r['hints'][1], bv_ex_items($schema));
}

function bv_ex_pairwise(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_spec_gen_pairs($rng, 1003);
    $combos = $r['answer']['combos'];
    // Покривний набір із 6 рядків (квиток t, багаж b, оплата (t + b + зсув) % 2), з якого прибрано один рядок.
    $shift = $rng->int(0, 1);
    $set = array_values(array_filter(array_keys($combos), static fn($i) => $combos[$i][2] === ($combos[$i][0] + $combos[$i][1] + $shift) % 2));
    $drop = $rng->pick($set);
    $kept = array_values(array_diff($set, [$drop]));
    $have = [];
    foreach ($kept as $i) {
        foreach (bv_spec_row_pairs($combos[$i]) as $pp) {
            $have[$pp] = true;
        }
    }
    $missing = array_values(array_filter(bv_spec_row_pairs($combos[$drop]), static fn($pp) => !isset($have[$pp])));
    $present = array_slice($rng->shuffle(array_keys($have)), 0, 3);
    $opts = array_map(static fn($pp) => bv_spec_pair_label($r, $pp), array_merge([$rng->pick($missing)], $present));

    return bv_pack(['kind' => 'pairwise'], 'Каса порту. Умови квитка: ' . implode(' ', array_slice($r['reqs'], 0, 3)) . ' Набір для перевірки:',
        'Якої пари значень не вистачає в цьому наборі?', bv_ex_rows($opts, 0), $rng, bv_ex_explain($r['bug_defs'][0]['show']), $r['hints'][1],
        bv_ex_items(array_map(static fn($i) => $r['values'][$i], $kept)));
}

function bv_ex_guess(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_board_gen_guess($rng, 1004);

    return bv_ex4_board($rng, $r, 'guess', 'Каса порту отримала нову версію. Часу — на 3 перевірки.', $r['facts']);
}

function bv_ex_usecase(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_board_gen_usecase($rng, 1005);
    $at = static fn(string $key) => $r['cards'][(int) array_search($key, $r['answer'], true)]['text'];
    $opts = [$at('a1'), $at('m2'), $at('m4'), $at('aside')];

    return bv_pack(['kind' => 'usecase'], 'Сценарій каси порту. ' . implode('. ', $r['facts']) . '.',
        'Що відбувається на першому кроці запасного шляху — коли місць немає?', bv_ex_rows($opts, 0), $rng,
        bv_ex_explain($r['bug_defs'][0]['show']), $r['hints'][1]);
}

// ---------- Рівень 11 «Обсерваторія» ------------------------------------------------------------------------------

function bv_ex_risk(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_board_gen_risk($rng, 1101);
    $k = $rng->int(0, count($r['cards']) - 1);
    $c = $r['cards'][$k];
    $labels = array_column($r['places'], 'label');
    $ok = (int) array_search($r['answer'][$k], array_column($r['places'], 'key'), true);

    return bv_pack(['kind' => 'risk'], 'Застосунок нічних екскурсій обсерваторії. Частина «' . $c['text'] . '»: ' . $c['tags'][0] . '; ' . $c['tags'][1] . '.',
        'У яке поле ризику покласти цю частину?', bv_ex_rows($labels, $ok), $rng, bv_ex_explain($r['bug_defs'][0]['show']), $r['wrong_hint'], [], false);
}

function bv_ex_impact(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    return bv_ex3_slot($rng, bv_report_gen_impact($rng, 1102), 'impact', 'Майстри обсерваторії можуть ретельно перевірити лише одну частину застосунку. Журнал:');
}

function bv_ex_estimate(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_table_gen_estimate($rng, 1103);
    $lines = array_map(static fn(array $row) => $row[0] . ($row[1] !== '' ? " · {$row[1]} × {$row[2]} хв" : '') . " · разом {$row[3]} хв", $r['rows']);
    $bad = $r['bug_defs'][0]['cells'][0][0];
    $others = array_slice($rng->shuffle(array_values(array_diff(array_keys($r['rows']), [$bad]))), 0, 3);
    $opts = array_map(static fn($i) => $r['rows'][$i][0], array_merge([$bad], $others));

    return bv_pack(['kind' => 'estimate'], $r['caption'], 'У якому рядку оцінки помилка?', bv_ex_rows($opts, 0), $rng,
        bv_ex_explain($r['bug_defs'][0]['card']), $r['hints'][0], bv_ex_items($lines));
}

function bv_ex_plan(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    return bv_ex3_slot($rng, bv_report_gen_plan($rng, 1104), 'plan', 'Обсерваторія надіслала лист про новий випуск застосунку.');
}

function bv_ex_exit(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_table_gen_exit($rng, 1105);
    $lines = array_map(static fn(array $row) => "{$row[0]}: потрібно {$row[1]}, зараз {$row[2]}", $r['rows']);
    $opts = array_map(static fn($i) => $r['rows'][$i][0], bv_ex4_rows($rng, $r));

    return bv_pack(['kind' => 'exit'], 'Помічник позначив усі умови завершення «так». Журнал:', 'Яка умова насправді ще не виконана?',
        bv_ex_rows($opts, 0), $rng, bv_ex_explain($r['bug_defs'][0]['card']), $r['hints'][0], bv_ex_items($lines));
}

// ---------- Рівень 12 «Міст» --------------------------------------------------------------------------------------

function bv_ex_unit(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_board_gen_unit($rng, 1201);

    return bv_ex4_board($rng, $r, 'unit', 'Перевірки нового моста з датчиками, табло й шлагбаумом.', []);
}

function bv_ex_integration(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_table_gen_integration($rng, 1202);
    $fmt = static fn($i) => $r['rows'][$i][1] . ' → табло: ' . $r['rows'][$i][2];
    $opts = array_values(array_unique(array_map($fmt, array_merge([$r['bug_defs'][0]['cells'][0][0]], $rng->shuffle(array_keys($r['rows']))))));
    $opts = array_slice($opts, 0, 4);   // перший — запис із поломкою; решта — різні правильні записи

    return bv_pack(['kind' => 'integration'], $r['caption'], 'У якому записі журналу табло не зрозуміло датчик?', bv_ex_rows($opts, 0), $rng,
        bv_ex_explain($r['bug_defs'][0]['card']), $r['hints'][1]);
}

function bv_ex_acceptance(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_spec_gen_acceptance($rng, 1203);

    return bv_pack(['kind' => 'acceptance'], 'Підрядник каже: «Міст готовий!» Протокол замірів:', 'Яку умову приймання від міста міст не виконав?',
        bv_ex_rows($r['reqs'], $r['answer']['pick']), $rng, bv_ex_explain($r['bug_defs'][0]['show']), $r['hints'][0], bv_ex_items($r['facts']));
}

function bv_ex_performance(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_table_gen_performance($rng, 1204);
    $bad = $r['bug_defs'][0]['cells'][0][0];
    $last = count($r['rows']) - 1;   // за межею навантаження — повільно, але не порушення (пастка)
    $inside = array_values(array_diff(array_keys(array_slice($r['rows'], 0, $last - 1)), [$bad]));
    $idx = array_merge([$bad, $last], array_slice($rng->shuffle($inside), 0, 2));
    $opts = array_map(static fn($i) => $r['rows'][$i][0] . ' людей — ' . $r['rows'][$i][1] . ' с', $idx);

    return bv_pack(['kind' => 'performance'], $r['caption'], 'Який замір порушує вимогу?', bv_ex_rows($opts, 0), $rng,
        bv_ex_explain($r['bug_defs'][0]['card']), $r['hints'][0]);
}

function bv_ex_usability(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_board_gen_usability($rng, 1205);

    return bv_ex4_board($rng, $r, 'usability', 'Міст відкрили, і мешканці пишуть скарги.', []);
}
