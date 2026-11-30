<?php

declare(strict_types=1);

/**
 * Багвіль — завдання іспитів Глави 3 (Етап K; іспити 9007–9009 і підсумковий 9010). Для кожної місії 701–905 —
 * генератор варіанта «один правильний вибір» на основі ТОГО САМОГО генератора сцени (bv-scene-spec / board / run /
 * table / report): ті самі правила, числа й пастки, лише замість дій у сцені — питання з 3–5 відповідями.
 * Рядки замовлень, журналів і листів — у payload.items. Сцени місій лишаються сценами; ці генератори — лише для іспитів.
 * Документ «Багвіль: Глава 3 — пропозиція», затверджений власницею 2026-11-30.
 */

require_once __DIR__ . '/bv-config.php';
require_once __DIR__ . '/bv-content.php';
require_once __DIR__ . '/bv-content-ch2.php';
require_once __DIR__ . '/bv-scenes.php';

function bv_content_ch3_generators(): array
{
    return [
        'ex_requirement' => 'bv_ex_requirement', 'ex_case' => 'bv_ex_case', 'ex_negative' => 'bv_ex_negative', 'ex_class' => 'bv_ex_class',
        'ex_checklist' => 'bv_ex_checklist', 'ex_smoke' => 'bv_ex_smoke', 'ex_regression' => 'bv_ex_regression', 'ex_run' => 'bv_ex_run',
        'ex_explore' => 'bv_ex_explore', 'ex_summary' => 'bv_ex_summary', 'ex_criteria' => 'bv_ex_criteria', 'ex_scope' => 'bv_ex_scope',
        'ex_coverage' => 'bv_ex_coverage', 'ex_blocker' => 'bv_ex_blocker', 'ex_release' => 'bv_ex_release',
    ];
}

/**
 * Дошка зі стовпцями: «Куди покласти картку …?». Картки з пар-повторів (swap_pairs) і повтори не беруться — у них дві
 * правильні відповіді. Варіанти — назви стовпців у їхньому порядку.
 */
function bv_ex3_board(BvRng $rng, array $r, string $kind, string $lead, array $items): array
{
    $skip = array_merge(...array_map('array_values', $r['swap_pairs'] ?: [[]]));
    $cand = array_values(array_filter(array_keys($r['cards']), static fn($i) => !in_array($i, $skip, true) && ($r['kinds'][$i] ?? '') !== 'dup'));
    $k = $rng->pick($cand);
    $labels = array_column($r['places'], 'label');
    $ok = (int) array_search($r['answer'][$k], array_column($r['places'], 'key'), true);

    return bv_pack(['kind' => $kind], $lead, 'Куди покласти картку «' . $r['cards'][$k]['text'] . '»?', bv_ex_rows($labels, $ok), $rng,
        bv_ex_explain($r['bug_defs'][0]['show']), $r['wrong_hint'] ?? $r['hints'][0], bv_ex_items($items), false);
}

/** Слот звіту «Скриньки» (build): «Що написати в поле …?» з фактами в items. */
function bv_ex3_slot(BvRng $rng, array $r, string $kind, string $lead): array
{
    $s = $rng->pick($r['slots']);

    return bv_pack(['kind' => $kind, 'slot' => $s['key']], $lead, "Що написати в поле «{$s['label']}»?", bv_ex_rows($s['options'], $s['ok']), $rng,
        bv_ex_explain($r['bug_defs'][0]['show']), $r['hints'][1] ?? $r['hints'][0], bv_ex_items($r['facts']));
}

// ---------- Рівень 7 «Пекарня» ----------------------------------------------------------------------------------

function bv_ex_requirement(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_spec_gen_violated($rng, 701);

    return bv_pack(['kind' => 'requirement'], 'Пекарня прийняла замовлення:', 'Яке правило з книги вимог пекарня порушила?',
        bv_ex_rows($r['reqs'], $r['answer']['pick']), $rng, bv_ex_explain($r['bug_defs'][0]['show']), $r['hints'][1], bv_ex_items($r['facts']));
}

function bv_ex_case(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_spec_gen_case($rng, 702);
    $s = $rng->pick($r['slots']);

    return bv_pack(['kind' => 'case', 'slot' => $s['key']], 'Тест-кейс «' . $r['case_title'] . '» до правила: «' . $r['reqs'][$r['focus']] . '»',
        "Що написати в частину «{$s['label']}»?", bv_ex_rows($s['options'], $r['answer'][$s['key']]), $rng,
        bv_ex_explain($r['bug_defs'][0]['show']), $r['hints'][$s['key'] === 'exp' ? 1 : 0]);
}

function bv_ex_negative(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_board_gen_negative($rng, 703);

    return bv_ex3_board($rng, $r, 'negative', 'Перевірки для бланка замовлення торта. Правила пекарні:', $r['rules_text']);
}

function bv_ex_class(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_spec_gen_classes($rng, 704);
    $cls = $r['answer']['classes'];
    $vals = $r['values'];
    $byClass = [];
    foreach ($cls as $i => $c) {
        $byClass[$c][] = $i;
    }
    $one = [];
    foreach (array_keys(BV_SPEC_CLASS_LABELS) as $c) {
        $one[$c] = $rng->pick($byClass[$c]);
    }
    $fmt = static fn(array $idx) => implode(', ', array_map(static fn($i) => $vals[$i], $idx));
    $right = $fmt(array_values($one));
    // Хибні набори: без однієї сімʼї; дві з однієї сімʼї замість іншої; лише «у межах» і «не число».
    $drop = $rng->pick(['low', 'high', 'text']);
    $wrongA = $fmt(array_values(array_diff_key($one, [$drop => 1])));
    $twin = array_values(array_diff($byClass['in'], [$one['in']]));
    $b = $one;
    $b[$rng->pick(['low', 'high'])] = $twin[0];
    $wrongB = $fmt(array_values($b));
    $wrongC = $fmt(array_merge($byClass['in'], [$one['text']]));
    $opts = array_values(array_unique([$right, $wrongA, $wrongB, $wrongC]));

    return bv_pack(['kind' => 'class'], 'Правило: «' . $r['reqs'][0] . '» Значення для перевірки: ' . implode(', ', $vals) . '.',
        'Який найменший набір значень перевіряє кожну сімʼю значень?', bv_ex_rows($opts, 0), $rng,
        bv_ex_explain($r['bug_defs'][0]['show']), $r['hints'][0]);
}

function bv_ex_checklist(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_board_gen_checklist($rng, 705);
    $pair = $r['swap_pairs'][0];
    $junk = array_values(array_filter(array_keys($r['cards']), static fn($i) => in_array($r['kinds'][$i], ['taste', 'noise', 'vague'], true)));
    $good = array_values(array_filter(array_keys($r['cards']), static fn($i) => $r['kinds'][$i] === 'ok' && !in_array($i, $pair, true)));
    $opts = [$r['cards'][$rng->pick($junk)]['text']];
    foreach (array_slice($rng->shuffle($good), 0, 3) as $i) {
        $opts[] = $r['cards'][$i]['text'];
    }

    return bv_pack(['kind' => 'checklist'], 'Пекар просить чекліст для бланка замовлення торта. Правила пекарні:', 'Яка картка НЕ потрібна в чеклісті?',
        bv_ex_rows($opts, 0), $rng, bv_ex_explain($r['bug_defs'][0]['show']), $r['hints'][0], bv_ex_items($r['rules_text']));
}

// ---------- Рівень 8 «Ярмарок» ----------------------------------------------------------------------------------

function bv_ex_smoke(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_board_gen_smoke($rng, 801);

    return bv_ex3_board($rng, $r, 'smoke', $r['place_title'] . ' отримав нову версію. До відкриття ярмарку 5 хвилин — встигнете 3 перевірки.', $r['facts']);
}

function bv_ex_regression(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_board_gen_regression($rng, 802);

    return bv_ex3_board($rng, $r, 'regression', 'Каса каруселі. Учора всі перевірки пройшли, а сьогодні:', $r['facts']);
}

const BV_EX_MARKS = ['pass' => 'Пройшла', 'fail' => 'Не пройшла', 'blocked' => 'Заблокована'];

function bv_ex_run(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_run_gen_cases($rng, 803);
    $i = $rng->int(0, count($r['cases']) - 1);
    $cs = $r['cases'][$i];
    $got = bv_run_buy($r['kiosk'], $cs['a'], $cs['c'])['text'];
    $ok = (int) array_search($r['status'][$i], array_keys(BV_EX_MARKS), true);

    return bv_pack(['kind' => 'run'], $r['sticker'] . ' Тест-кейс «' . $cs['title'] . '»:', 'Яку позначку поставити цьому тест-кейсу?',
        bv_ex_rows(array_values(BV_EX_MARKS), $ok), $rng, bv_ex_explain($r['bug_defs'][0]['show']), $r['hints'][1],
        bv_ex_items(['Кроки: ' . $cs['steps'], 'Очікувано: ' . $cs['exp'], 'Що сталося: ' . $got]), false);
}

function bv_ex_explore(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_run_gen_explore($rng, 804);
    $k = $r['kiosk'];
    $m = $k['m'];
    $tries = [[1, 0], [2, 0], [0, 1], [1, 1], [0, 0], [$m + 1, 0], [3, 0], [0, 2], [2, 1], [$m, 0], [$m + 2, 0]];
    $bad = [];
    $clean = [];
    foreach ($tries as [$a, $c]) {
        $res = bv_run_buy($k, $a, $c);
        $line = "Дорослі {$a}, дитячі {$c} → " . preg_replace('/^Каса: /u', '', $res['text']);
        if ($res['bugs'] !== []) {
            $bad[] = $line;
        } else {
            $clean[] = $line;
        }
    }
    $opts = array_merge([$rng->pick($bad)], array_slice($rng->shuffle($clean), 0, 3));

    return bv_pack(['kind' => 'explore'], 'Вільний пошук на касі. ' . $r['sticker'], 'Яка покупка показала поломку?', bv_ex_rows($opts, 0), $rng,
        'Каса відповіла не так, як на наліпці. ' . $r['bug_defs'][0]['show']['say'], $r['hints'][1]);
}

function bv_ex_summary(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    return bv_ex3_slot($rng, bv_report_gen_summary($rng, 805), 'summary', 'Прогін каси завершено. Керівник ярмарку питає: «Можна відкривати?» Журнал прогону:');
}

// ---------- Рівень 9 «Вежа» -------------------------------------------------------------------------------------

function bv_ex_criteria(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_spec_gen_unclear($rng, 901);

    return bv_pack(['kind' => 'criteria'], 'Вимоги до застосунку «Свято Багвіля».', 'Яку вимогу неможливо перевірити, доки її не уточнять?',
        bv_ex_rows($r['reqs'], $r['answer']['pick']), $rng, bv_ex_explain($r['bug_defs'][0]['show']), $r['hints'][1]);
}

function bv_ex_scope(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_board_gen_scope($rng, 902);

    return bv_ex3_board($rng, $r, 'scope', 'До випуску застосунку «Свято Багвіля» — два дні.', $r['facts']);
}

function bv_ex_coverage(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_table_gen_coverage($rng, 903);
    $hole = $r['bug_defs'][0]['cells'][0][0];
    $req = static fn(int $i) => preg_replace('/^В\d+\. /u', '', $r['rows'][$i][0]);
    $others = array_slice($rng->shuffle(array_values(array_diff(array_keys($r['rows']), [$hole]))), 0, 3);
    $opts = array_map($req, array_merge([$hole], $others));
    $lines = array_map(static fn(array $row) => $row[0] . ' · ' . $row[1] . ' · ' . $row[2], $r['rows']);

    return bv_pack(['kind' => 'coverage'], $r['caption'], 'Яку вимогу не перевіряє жоден тест-кейс?', bv_ex_rows($opts, 0), $rng,
        bv_ex_explain($r['bug_defs'][0]['card']), $r['hints'][0], bv_ex_items($lines));
}

function bv_ex_blocker(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_run_gen_find($rng, 904);
    $k = $r['kiosk'];
    [$blk, $minor] = $k['bug_kinds'];
    $m = $k['m'];
    $blkIn = $blk === 'pay_child' ? [0, 1] : [1, 0];
    $minorIn = match ($minor) {
        'zero' => [0, 0],
        'over' => $blk === 'pay_child' ? [$m + 1, 0] : [0, $m + 1],
        default => $blk === 'pay_child' ? [1, 0] : [0, 1],
    };
    $fmt = static fn(array $in) => "Дорослі {$in[0]}, дитячі {$in[1]} → " . preg_replace('/^Застосунок: /u', '', bv_run_buy($k, $in[0], $in[1])['text']);
    $log = $rng->shuffle([$fmt($blkIn), $fmt($minorIn), $fmt([$m + 2, 0])]);
    $opts = [BV_RUN_BUGS[$blk] . ': «Помилка оплати»', BV_RUN_BUGS[$minor], 'Відмова, коли квитків на 2 більше за межу', 'Жодна: усі поломки дрібні'];

    return bv_pack(['kind' => 'blocker'], 'Прогін застосунку «Свято Багвіля» перед випуском. ' . $r['sticker'], 'Яка поломка зупиняє випуск?',
        bv_ex_rows($opts, 0), $rng, bv_ex_explain($r['bug_defs'][0]['show']), $r['hints'][1], bv_ex_items($log));
}

function bv_ex_release(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    return bv_ex3_slot($rng, bv_report_gen_release($rng, 905), 'release', 'Завтра свято. Команда питає: випускати застосунок «Свято Багвіля»? Підсумок перевірок:');
}
