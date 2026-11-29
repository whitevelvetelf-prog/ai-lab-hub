<?php

declare(strict_types=1);

/**
 * Багвіль — завдання іспитів Глави 2 (Етап G; іспити 9004–9006). Для кожної місії 401–605 — генератор варіанта «один
 * правильний вибір» на основі ТОГО САМОГО генератора сцени (app/bugville/bv-scene-*.php): ті самі сюжети, числа й пастки,
 * лише замість дій у сцені — питання з чотирма-пʼятьма відповідями. Рядки журналів і правил — у payload.items.
 * Сцени місій лишаються сценами; ці генератори потрібні лише іспитам (bv-world.php, поле generator).
 * Документ «Багвіль: Глава 2 — пропозиція», розділ «Нагороди, іспити»: 5 завдань із вибором, пул ≥ 15, 70 %.
 */

require_once __DIR__ . '/bv-config.php';
require_once __DIR__ . '/bv-content.php';
require_once __DIR__ . '/bv-scenes.php';

function bv_content_ch2_generators(): array
{
    return [
        'ex_title' => 'bv_ex_title', 'ex_steps' => 'bv_ex_steps', 'ex_result' => 'bv_ex_result', 'ex_issue' => 'bv_ex_issue', 'ex_build' => 'bv_ex_build',
        'ex_repro' => 'bv_ex_repro', 'ex_env' => 'bv_ex_env', 'ex_shot' => 'bv_ex_shot', 'ex_log' => 'bv_ex_log', 'ex_version' => 'bv_ex_version',
        'ex_severity' => 'bv_ex_severity', 'ex_priority' => 'bv_ex_priority', 'ex_status' => 'bv_ex_status', 'ex_retest' => 'bv_ex_retest',
        'ex_feature' => 'bv_ex_feature',
    ];
}

/** Тексти → рядки bv_pack: правильний — за індексом. */
function bv_ex_rows(array $texts, int $ok): array
{
    $rows = [];
    foreach (array_values($texts) as $k => $t) {
        $rows[] = ['text' => (string) $t] + ($k === $ok ? ['bug' => true] : []);
    }

    return $rows;
}

/** Розбір із картки сцени: «чому» + «що це за слово». */
function bv_ex_explain(array $show): string
{
    return trim(($show['exp'] ?? '') . ' ' . ($show['say'] ?? ''));
}

function bv_ex_items(array $lines): array
{
    return ['items' => array_map(static fn(string $t) => ['text' => $t], array_values($lines))];
}

// ---------- Рівень 4 «Ратуша» -----------------------------------------------------------------------------------

function bv_ex_title(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_report_gen_title($rng, 401);
    $d = $r['bug_defs'][0];

    return bv_pack(['kind' => 'title'], 'Записка мешканця: «' . $r['lines'][0]['text'] . '». Що сталося насправді:', 'Який заголовок звіту найкращий?',
        bv_ex_rows($r['cards'], $d['card']), $rng, bv_ex_explain($d['show']), $r['hints'][1], bv_ex_items($r['facts']));
}

function bv_ex_steps(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_board_gen_steps($rng, 402);
    $steps = [];
    foreach (['p1', 'p2', 'p3', 'p4'] as $k) {
        $steps[] = $r['cards'][(int) array_search($k, $r['answer'], true)]['text'];
    }
    $opts = [implode(' → ', $steps)];
    foreach ([[0, 1], [1, 2], [2, 3]] as [$a, $b]) {
        $s = $steps;
        [$s[$a], $s[$b]] = [$s[$b], $s[$a]];
        $opts[] = implode(' → ', $s);
    }

    return bv_pack(['kind' => 'steps'], 'Історія мешканця: ' . $r['story'], 'У якому порядку записати кроки у звіт?', bv_ex_rows($opts, 0), $rng,
        bv_ex_explain($r['bug_defs'][0]['show']), $r['hints'][0]);
}

function bv_ex_result(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_report_gen_result($rng, 403);
    $d = $r['bug_defs'][0];
    $line = $r['lines'][$d['line']];

    return bv_pack(['kind' => 'result'], "У звіті рядок «{$line['label']}: {$line['text']}». Що сталося насправді:", 'Чим замінити цей рядок?',
        bv_ex_rows($r['cards'], $d['card']), $rng, bv_ex_explain($d['show']), $r['hints'][1], bv_ex_items($r['facts']));
}

function bv_ex_issue(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_report_gen_issue($rng, 404);
    $titles = [$r['split_title'], $r['lines'][0]['text']];
    for ($g = 0; count($titles) < 4 && $g < 40; $g++) {
        $t = bv_report_incident($rng, bv_report_kind($rng))['title'];
        if (!in_array($t, $titles, true)) {
            $titles[] = $t;
        }
    }
    $lines = array_map(static fn(array $l) => $l['label'] . ': ' . $l['text'], $r['lines']);

    return bv_pack(['kind' => 'issue'], 'У записці змішалися дві поломки:', 'Про яку поломку треба написати окремий звіт?', bv_ex_rows($titles, 0), $rng,
        bv_ex_explain($r['bug_defs'][0]['show']), $r['hints'][0], bv_ex_items($lines));
}

/** Один слот складання звіту (4.5, 5.5): «яку картку взяти в поле …». */
function bv_ex_slot(BvRng $rng, array $r, array $keys, string $kind, string $lead): array
{
    $slots = array_values(array_filter($r['slots'], static fn($s) => in_array($s['key'], $keys, true)));
    $s = $rng->pick($slots);

    return bv_pack(['kind' => $kind, 'slot' => $s['key']], $lead . ' ' . $r['story'], "Що написати в поле «{$s['label']}»?", bv_ex_rows($s['options'], $s['ok']),
        $rng, 'Правильна картка — без здогадок, емоцій і плутанини. ' . bv_ex_explain($r['bug_defs'][0]['show']), $r['hints'][0]);
}

function bv_ex_build(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    return bv_ex_slot($rng, bv_report_gen_build($rng, 405), ['title', 'steps', 'expected', 'actual'], 'build', 'Історія мешканця:');
}

// ---------- Рівень 5 «Вокзал» -----------------------------------------------------------------------------------

function bv_ex_repro(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_kiosk_gen_repro($rng, 501);
    $p = (int) $r['price'];
    if ($r['variant'] === 'extra') {
        $m = (int) $r['max'];
        $log = [];
        foreach ($rng->shuffle(array_unique([1, 2, $m - 1, $m])) as $n) {
            $log[] = 'Купили ' . bv_tickets($n) . ' → надруковано ' . ($n === $m ? $n + 1 : $n);
        }
    } else {
        $c = (int) $r['child_price'];
        $log = $rng->shuffle(["1 дорослий + 1 дитячий → дитячий по {$c} грн", "2 дорослі + 1 дитячий → дитячий по {$c} грн",
            "1 дорослий + 2 дитячі → дитячі по {$p} грн", "0 дорослих + 3 дитячі → дитячі по {$p} грн"]);
    }

    return bv_pack(['kind' => 'repro'], $r['complaint'] . ' ' . implode('. ', $r['sign']) . '. Ви кілька разів купили квитки:',
        'Коли саме трапляється поломка?', bv_ex_rows($r['cards'], $r['ok_card']), $rng, bv_ex_explain($r['bug_defs'][0]['show']), $r['hints'][0],
        bv_ex_items($log));
}

function bv_ex_env(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_table_gen_env($rng, 502);
    $d = $r['bug_defs'][0];
    $lines = array_map(static fn(array $row) => 'Каса ' . $row[0] . ' · ' . $row[1] . ' · екран ' . $row[2] . ' · ' . $row[3], $r['rows']);
    $badRows = array_unique(array_column($d['cells'], 0));
    if ($d['cells'][0][1] === 0) {   // А: спільна каса
        $k = $r['rows'][$badRows[0]][0];
        $other = $rng->pick(array_values(array_diff(array_unique(array_column($r['rows'], 0)), [$k])));
        $opts = ["Каса {$k}", "Каса {$other}", 'Маленький екран', 'Великий екран'];
    } else {   // Б: маленький екран
        $opts = ['Маленький екран', 'Великий екран', 'Каса ' . $r['rows'][$badRows[0]][0], 'Покупка до обіду'];
    }

    return bv_pack(['kind' => 'env'], 'Журнал спостережень вокзалу:', 'Що спільне в усіх випадках поломки?', bv_ex_rows($opts, 0), $rng,
        bv_ex_explain($d['card']), $r['hints'][1], bv_ex_items($lines));
}

function bv_ex_shot(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_report_gen_shot($rng, 503);
    $d = $r['bug_defs'][0];
    $opts = array_map(static fn(array $s) => $s['fx'] === 'blur' ? 'Розмитий знімок: нічого не прочитати'
        : ($s['fx'] === 'crop' ? 'Обрізаний знімок: ' : 'Знімок: ') . implode(' · ', $s['lines']), $r['shots']);

    return bv_pack(['kind' => 'shot'], 'Звіт: «' . $r['lines'][0]['text'] . '». Що сталося:', 'Який знімок додати до звіту як доказ?',
        bv_ex_rows($opts, $d['card']), $rng, bv_ex_explain($d['show']), $r['hints'][1], bv_ex_items($r['facts']));
}

function bv_ex_log(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_table_gen_log($rng, 504);
    $d = $r['bug_defs'][0];
    $badRows = array_values(array_unique(array_column($d['cells'], 0)));
    $bad = max($badRows);
    $others = array_slice($rng->shuffle(array_values(array_diff(array_keys($r['rows']), $badRows))), 0, 3);
    $fmt = static fn(int $i) => $r['rows'][$i][0] . ' — ' . $r['rows'][$i][1];
    $lines = array_map($fmt, array_keys($r['rows']));

    return bv_pack(['kind' => 'log'], $r['caption'], 'Який рядок журналу показує поломку?', bv_ex_rows(array_map($fmt, array_merge([$bad], $others)), 0),
        $rng, bv_ex_explain($d['card']), $r['hints'][0], bv_ex_items($lines));
}

function bv_ex_version(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    return bv_ex_slot($rng, bv_report_gen_version($rng, 505), ['title', 'version', 'actual'], 'version', 'Що сталося:');
}

// ---------- Рівень 6 «Диспетчерська» ----------------------------------------------------------------------------

function bv_ex_severity(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_board_gen_severity($rng, 601);
    $k = $rng->int(0, count($r['cards']) - 1);
    $labels = array_column(BV_BOARD_SEVERITY, 0);
    $ok = (int) array_search(BV_BOARD_SEVERITY[$r['answer'][$k]][0], $labels, true);

    return bv_pack(['kind' => 'severity'], 'Звіт: «' . $r['cards'][$k]['text'] . '». Правила серйозності:', 'Яка серйозність у цього звіту?',
        bv_ex_rows($labels, $ok), $rng, bv_ex_explain($r['bug_defs'][0]['show']), $r['hints'][0], bv_ex_items($r['rules_text']), false);
}

function bv_ex_priority(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_board_gen_priority($rng, 602);
    $opts = array_map(static fn(array $c) => $c['text'] . ' (' . implode(', ', $c['tags']) . ')', $r['cards']);

    return bv_pack(['kind' => 'priority'], $r['place_title'] . '.', 'Що майстер лагодить першим?', bv_ex_rows($opts, (int) array_search('first', $r['answer'], true)),
        $rng, bv_ex_explain($r['bug_defs'][0]['show']), $r['hints'][1], bv_ex_items(array_merge($r['facts'], $r['rules_text'])));
}

function bv_ex_status(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_board_gen_status($rng, 603);
    $m = (int) array_search('moved', $r['kinds'], true);
    $card = $r['cards'][$m];
    $labels = array_column(BV_BOARD_STATUS, 0);
    $ok = (int) array_search(BV_BOARD_STATUS[$r['answer'][$m]][0], $labels, true);

    return bv_pack(['kind' => 'status'], 'Картка «' . $card['text'] . '» стоїть у стовпці «' . BV_BOARD_STATUS[$r['start'][$m]][0] . '». Її історія:',
        'У якому стовпці має бути ця картка?', bv_ex_rows($labels, $ok), $rng,
        'Останній запис в історії: ' . BV_BOARD_STATUS[$r['answer'][$m]][1] . '. ' . $r['bug_defs'][0]['show']['say'], $r['hints'][0],
        bv_ex_items(array_merge($card['notes'], array_map(static fn($t) => 'Правило: ' . $t, $r['rules_text']))), false);
}

function bv_ex_retest(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_kiosk_gen_retest($rng, 604);
    $m = (int) $r['max'];
    $p = (int) $r['price'];
    if ($r['variant'] === 'zero') {
        $log = ['Ввели 0 → «Кількість має бути від 1 до ' . $m . '»', 'Ввели 2 → надруковано 2 квитки',
            'Ввели −1 → ' . ($r['fixed'] ? '«Кількість має бути від 1 до ' . $m . '»' : "продано −1 квиток, повернено {$p} грн")];
    } else {
        $log = ['Ввели в поле ' . ($m + 1) . " → «Кількість має бути від 1 до {$m}»", "Ввели {$m} → надруковано " . bv_tickets($m),
            "Кнопка «+» від {$m} → " . ($r['fixed'] ? "«Більше {$m} не можна»" : 'у полі стало ' . ($m + 1))];
    }

    return bv_pack(['kind' => 'retest'], $r['report'] . '. Ви перевірили касу:', 'Що робити зі звітом?', bv_ex_rows($r['cards'], $r['ok_card']), $rng,
        bv_ex_explain($r['bug_defs'][0]['show']), $r['hints'][1], bv_ex_items($rng->shuffle($log)));
}

function bv_ex_feature(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_report_gen_feature($rng, 605);
    $v = $r['slots'][0];
    $b = $r['slots'][1];
    $isBug = $v['options'][$v['ok']] === 'Це поломка';
    $rule = $b['options'][$b['ok']];
    $other = $b['options'][($b['ok'] + 1) % count($b['options'])];
    $opts = ["Не поломка: так задумано. Підстава: «{$rule}»", "Це поломка. Підстава: «{$rule}»", "Не поломка: так задумано. Підстава: «{$other}»",
        "Це поломка. Підстава: «{$other}»"];

    return bv_pack(['kind' => 'feature'], $r['story'], 'Що відповісти на скаргу?', bv_ex_rows($opts, $isBug ? 1 : 0), $rng,
        bv_ex_explain($r['bug_defs'][0]['show']), $r['hints'][0], bv_ex_items($r['facts']));
}
