<?php

declare(strict_types=1);

/**
 * Багвіль — перевірка англійської версії гри: які тексти ще без перекладу у lang/bugville-en.php.
 *
 *   php tools/bugville/tr-check.php http://ai-lab-hub.test [out.tsv] [раундів] [префікс зерна]
 *
 * Скрипт генерує сцени всіх місій з різних зерен, програє правильні й хибні дії (без БД) і збирає всі тексти з
 * кирилицею з відповідей сервера й зі сторінок гри та шукає їх у словнику. Перекладачів не викликає. out.tsv — рядки
 * «стан<TAB>текст»: miss — нема ніде, db — лише в bv_translations (варто перенести у словник). Код 1 — є miss.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$base = rtrim((string) ($argv[1] ?? ''), '/');
$lang = 'en';
$out = (string) ($argv[2] ?? '');
$rounds = max(1, (int) ($argv[3] ?? 12));
if ($base === '') {
    fwrite(STDERR, "usage: php tools/bugville/tr-check.php <base-url> [out.tsv] [rounds]\n");
    exit(2);
}
$_COOKIE['alh_lang'] = $lang;
require_once __DIR__ . '/../../tests/bugville-unlock-helper.php';
require_once __DIR__ . '/../../app/bugville/bv-i18n.php';
require_once __DIR__ . '/../../app/bugville/bv-scenes.php';
require_once __DIR__ . '/../../app/bugville/bv-exam.php';
require_once __DIR__ . '/../../app/bugville/bv-missions.php';
require_once __DIR__ . '/../../app/bugville/bv-daily.php';
require_once __DIR__ . '/../../app/bugville/bv-scene-play.php';
$pdo = require __DIR__ . '/../../config/database.php';

$strings = [];
$collect = static function (mixed $v) use (&$collect, &$strings): void {
    if (is_array($v)) {
        foreach ($v as $x) {
            $collect($x);
        }
    } elseif (is_string($v) && preg_match(BV_TR_CYR, $v) === 1) {
        $v = trim($v);
        if (!bv_tr_is_html($v)) {
            $v = trim(html_entity_decode($v, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }
        $strings[$v] = true;   // речення з <b>/<em> гра шукає цілим
    }
};

/** Дія гравця без БД і HTTP: та сама послідовність, що в bv_scene_act(). @return array{0: array, 1: array} */
function trc_act(array $r, array $state, string $op, mixed $in): array
{
    $arr = is_array($in) ? $in : null;
    switch ($r['type']) {
        case 'form_scene':
            return bv_scene_form_act($r, $state, $op, bv_form_clean($r, $arr ?? []) ?? []);
        case 'state_scene':
            $c = bv_state_clean($r, $op, $arr ?? ($in === null || $in === '' ? null : false));

            return $c === null ? [[], $state] : bv_scene_state_act($r, $state, $op, $c);
        case 'input_machine':
            return bv_scene_machine_act($r, $state, $op, (string) $in);
        default:
            $k = str_replace('_scene', '', (string) $r['type']);   // table, report, board, kiosk, spec, run
            $c = ('bv_' . $k . '_clean')($r, $op, $arr);

            return $c === null ? [[], $state] : ('bv_scene_' . $k . '_act')($r, $state, $op, $c);
    }
}

foreach (bv_world_missions() as $id => $ms) {
    if ($ms['scene_gen'] === null) {
        continue;
    }
    for ($i = 1; $i <= $rounds; $i++) {
        $r = bv_scene_rules($ms['scene_gen'], ($argv[4] ?? 'tr') . $id . '-' . $i, $id);
        $pub = bv_scene_public($r);
        $collect($pub);
        $collect($r['hints'] ?? []);
        $collect($r['hint'] ?? '');
        $collect(bv_scene_intro($r));
        foreach ($r['bugs'] as $bug) {
            $collect(bv_scene_bug_card($r, $bug));
        }
        // Правильні дії по черзі, а перед ними — ті самі дії варіанта з іншим зерном (хибні для цього) → реакції на помилки.
        $wrong = bvt_moves(bv_scene_rules($ms['scene_gen'], 'trw' . $id . '-' . $i, $id));
        foreach ([$wrong, bvt_moves($r)] as $set) {
            $state = bv_scene_initial_state($r);
            foreach ($set as [$op, $in]) {
                try {
                    [$react, $state] = trc_act($r, $state, $op, $in);
                } catch (Throwable $e) {
                    continue;   // дія іншого варіанта не підходить цій сцені
                }
                if ($state === null) {
                    break;
                }
                $collect($react);
                $sum = bv_scene_summary($r, $state);
                $collect($sum);
                $collect(bv_scene_explain($sum, (string) $r['type'], $r));
            }
        }
    }
}
// Завдання іспитів і «Поломки дня»: варіанти генератора й пулу, розбір і підказки.
bv_load_missions($pdo);
foreach (array_keys(bv_world_missions()) as $id) {
    $mission = bv_mission((int) $id);
    $ids = [null];
    if ($mission !== null && in_array($mission['variant_mode'], ['pool', 'mixed'], true)) {
        $st = $pdo->prepare("SELECT id FROM bv_mission_variants WHERE mission_id = :m AND lang = 'uk'");
        $st->execute([':m' => $id]);
        $ids = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN) ?: []);
    }
    for ($i = 1; $mission !== null && $i <= ($ids === [null] ? $rounds : 2); $i++) {
        foreach ($ids as $vid) {
            $v = bv_build_variant($pdo, $mission, $vid, ($argv[4] ?? 'ex') . $id . '-' . $i, 'uk');
            if ($v !== null) {
                $collect([bv_exam_scene($v['payload'], bv_exam_new_map($v['payload']), 'x'), $v['explain'], $v['hint']]);
            }
        }
    }
}
// Слова, відзнаки, звання, прикраси — усе, що гра бере з БД.
foreach (['bv_words' => 'meaning,example_tr', 'bv_badges' => '*', 'bv_ranks' => '*', 'bv_workshop_items' => '*', 'bv_world_texts' => '*'] as $t => $cols) {
    try {
        foreach ($pdo->query("SELECT $cols FROM $t")->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $collect($row);
        }
    } catch (Throwable) {
        // таблиці може не бути
    }
}
$jar = tempnam(sys_get_temp_dir(), 'bvtr');

// Сторінки гри: українська версія проходить через bv_tr_html(), пропуски пише bv_tr_many() (BV_TR_LOG).
$GLOBALS['BV_TR_LOG'] = [];
{
    $pages = ['bugville-classic.php', 'bugville-classic.php?ch=2', 'bugville-classic.php?ch=3', 'bugville-classic.php?ch=4', 'bugville-classic.php?ch=5', 'bugville-classic.php?tab=rating', 'bugville-daily.php',
        'bugville-words.php', 'bugville-workshop.php', 'bugville-parents.php', 'bugville-certificate.php', 'bugville-play.php'];
    foreach (array_keys(bv_world_missions()) as $id) {
        $pages[] = 'bugville-mission.php?m=' . $id;
    }
    foreach ([...range(1, 10), ...range(110, 115), 120] as $lv) {
        $pages[] = 'bugville-exam.php?e=' . $lv;
    }
    foreach ($pages as $p) {
        bv_tr_html(bvt_http($jar, $base . '/' . $p)['body'], $lang);
    }
    foreach (bv_tr_js_literals() as $s) {
        $strings[$s] = true;
    }
}
@unlink($jar);

$list = array_keys($strings);
$found = bv_tr_many($list, $lang);
$rows = [];
$miss = 0;
$js = array_flip(bv_tr_js_literals());   // рядки bugville.js — окремо: tests/bugville-js-en-tests.php
foreach ($GLOBALS['BV_TR_LOG'] as $s => $_) {
    if (isset($js[$s])) {
        continue;
    }
    $inDb = isset($found[$s]) || bv_tr_many([(string) $s], $lang) !== [];
    $miss += $inDb ? 0 : 1;
    $rows[] = ($inDb ? 'db' : 'miss') . "\t" . str_replace(["\t", "\n"], ' ', (string) $s);
}
if ($out !== '') {
    file_put_contents($out, implode("\n", $rows) . "\n");
}
echo 'Текстів: ' . count($list) . ', без перекладу: ' . $miss . ', лише в базі: ' . (count($rows) - $miss) . "\n";
exit($miss > 0 ? 1 : 0);
