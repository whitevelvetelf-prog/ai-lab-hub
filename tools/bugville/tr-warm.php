<?php

declare(strict_types=1);

/**
 * Багвіль — прогрів кешу перекладів гри (bv_translations) і вивантаження на вичитку.
 *
 *   php tools/bugville/tr-warm.php http://ai-lab-hub.test [en] [out.tsv]
 *
 * Гість проходить усі місії через bv-api.php (тестовий помічник tests/bugville-unlock-helper.php), скрипт збирає всі
 * тексти з кирилицею з відповідей сервера (сцени, реакції, підсумки) і перекладає їх bv_tr_many(); далі відкриває
 * сторінки гри мовою перекладу (сервер перекладає й кешує сам). У out.tsv — усі переклади (оригінал → переклад) для
 * вичитки; виправлення — у app/bugville/lang/<мова>.php. Лише для локальної бази: створені спроби прибираються.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$base = rtrim((string) ($argv[1] ?? ''), '/');
$lang = (string) ($argv[2] ?? 'en');
$out = (string) ($argv[3] ?? '');
if ($base === '') {
    fwrite(STDERR, "usage: php tools/bugville/tr-warm.php <base-url> [lang] [out.tsv]\n");
    exit(2);
}
$_COOKIE['alh_lang'] = $lang;
require_once __DIR__ . '/../../tests/bugville-unlock-helper.php';
require_once __DIR__ . '/../../app/bugville/bv-i18n.php';
require_once __DIR__ . '/../../app/bugville/bv-scenes.php';
require_once __DIR__ . '/../../app/bugville/bv-exam.php';
$pdo = require __DIR__ . '/../../config/database.php';

$strings = [];
$collect = static function (mixed $v) use (&$collect, &$strings): void {
    if (is_array($v)) {
        foreach ($v as $x) {
            $collect($x);
        }
    } elseif (is_string($v) && preg_match(BV_TR_CYR, $v) === 1) {
        foreach (preg_split('~<[^>]*>~', $v) ?: [] as $piece) {
            $piece = trim(html_entity_decode($piece, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($piece !== '' && preg_match(BV_TR_CYR, $piece) === 1) {
                $strings[$piece] = true;
            }
        }
    }
};

$jar = tempnam(sys_get_temp_dir(), 'bvtr');
$page = bvt_http($jar, $base . '/bugville.php');
$csrf = preg_match('/name="csrf-token" content="([a-f0-9]{64})"/', $page['body'], $m) === 1 ? $m[1] : '';
$call = static fn(array $d) => bvt_http($jar, $base . '/bv-api.php', json_encode($d + ['lang' => 'uk'], JSON_UNESCAPED_UNICODE),
    ['Content-Type: application/json', 'X-CSRF-Token: ' . $csrf, 'Origin: ' . $base]);

try {
    foreach (bv_world_missions() as $id => $ms) {
        if ($ms['scene_gen'] === null) {
            continue;
        }
        foreach ([1, 2] as $round) {   // два варіанти кожної місії: різні сиди → більше текстів
            $st = $call(['action' => 'start', 'mission' => $id]);
            $collect($st['json']);
            $tok = (string) ($st['json']['token'] ?? '');
            if ($tok === '') {
                fwrite(STDERR, "start $id: {$st['code']}\n");
                break;
            }
            $GLOBALS['BVT_TOKENS'][] = $tok;
            $collect($call(['action' => 'hint', 'token' => $tok])['json']);
            $seed = (string) $pdo->query('SELECT seed FROM bv_attempts WHERE token = ' . $pdo->quote($tok))->fetchColumn();
            $r = bv_scene_rules($ms['scene_gen'], $seed, $id);
            $collect($r['hints'] ?? []);
            foreach (bvt_moves($r) as [$op, $in]) {
                $x = $call(['action' => 'scene_act', 'token' => $tok, 'op' => $op, 'input' => $in])['json'] ?? [];
                $collect($x);
                if (($x['can_submit'] ?? false) === true) {
                    break;   // як гравець: знайшов досить — здає (інакше зайві дії можуть зіпсувати здачу)
                }
            }
            $collect($call(['action' => 'scene_finish', 'token' => $tok])['json']);
        }
        fwrite(STDERR, "mission $id: " . count($strings) . " strings\n");
    }
    foreach ([1, 2, 3, 4, 5, 6] as $lv) {
        $collect($call(['action' => 'exam_start', 'exam' => bv_exam_id($lv)])['json']);
    }
    $collect($call(['action' => 'word_quiz'])['json']);
    $collect($call(['action' => 'leaderboard'])['json']);
} finally {
    bvt_cleanup($pdo);
}

$list = array_keys($strings);
foreach (array_chunk($list, 300) as $chunk) {
    bv_tr_many($chunk, $lang);
}
fwrite(STDERR, 'api strings: ' . count($list) . "\n");

// Сторінки гри мовою перекладу — сервер перекладає й кешує сам.
file_put_contents($jar, "\n" . parse_url($base, PHP_URL_HOST) . "\tFALSE\t/\tFALSE\t0\talh_lang\t$lang\n", FILE_APPEND);
$pages = ['bugville.php', 'bugville.php?tab=rating', 'bugville-daily.php', 'bugville-words.php', 'bugville-workshop.php',
    'bugville-parents.php', 'bugville-certificate.php', 'bugville-mission.php?m=999'];
foreach (array_keys(bv_world_missions()) as $id) {
    $pages[] = 'bugville-mission.php?m=' . $id;
}
foreach ([1, 2, 3, 4, 5, 6] as $lv) {
    $pages[] = 'bugville-exam.php?e=' . $lv;
}
foreach ($pages as $p) {
    $r = bvt_http($jar, $base . '/' . $p);
    fwrite(STDERR, $p . ' ' . $r['code'] . "\n");
}
@unlink($jar);

if ($out !== '') {
    $st = $pdo->prepare('SELECT source_text, translated_text FROM bv_translations WHERE lang = ? ORDER BY CHAR_LENGTH(source_text), source_text');
    $st->execute([$lang]);
    $fh = fopen($out, 'w');
    foreach ($st->fetchAll(PDO::FETCH_NUM) as [$s, $t]) {
        fwrite($fh, str_replace(["\t", "\n"], ' ', $s) . "\t" . str_replace(["\t", "\n"], ' ', $t) . "\n");
    }
    fclose($fh);
    fwrite(STDERR, "written $out\n");
}
