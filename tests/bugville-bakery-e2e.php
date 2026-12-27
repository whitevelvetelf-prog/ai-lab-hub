<?php

declare(strict_types=1);

/**
 * AI LAB HUB — наскрізний тест Глави 3, Етап H (Рівень 7 «Пекарня», місії 7.1–7.5) через HTTP (public/bv-api.php).
 *   php tests/bugville-bakery-e2e.php [http://ai-lab-hub.test]
 * Гість чесно проходить Глави 1–2 (bugville-unlock-helper), далі для кожної місії: сторінка й JSON без відповідей,
 * сміттєвий ввід, «здати» до знахідки, хибна відповідь (не підказує правильної), правильна відповідь, 3 зірки,
 * закритий токен. Рівень 8 не стартує. Тестові спроби видаляються. Лише CLI.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$base = rtrim($argv[1] ?? 'http://ai-lab-hub.test', '/');
/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../app/bugville/bv-scene-play.php';
require_once __DIR__ . '/bugville-unlock-helper.php';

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

$jar = (string) tempnam(sys_get_temp_dir(), 'bvk');
$csrfOf = static fn(string $html) => preg_match('/name="csrf-token" content="([a-f0-9]{64})"/', $html, $m) === 1 ? $m[1] : '';
$seedOf = static fn(string $tok) => (string) $pdo->query('SELECT seed FROM bv_attempts WHERE token = ' . $pdo->quote($tok))->fetchColumn();

try {
    echo "1. Гість проходить Глави 1–2\n";
    $played = bvt_unlock($base, $jar, $pdo, 701);
    check($played >= 30, "пройдено місій: {$played}");
    $home = bvt_http($jar, $base . '/bugville-classic.php')['body'];
    check(str_contains($home, 'bugville-mission.php?m=701') && !str_contains($home, 'bugville-mission.php?m=702') && str_contains($home, 'Пекарня')
        && str_contains($home, 'ніби справжня робота'), 'карта Глави 3: 7.1 відкрита, 7.2 закрита, привітання Глави 3');
    check(str_contains($home, 'bugville-classic.php?ch=3'), 'перемикач глав має Главу 3');

    $gens = [701 => 'spec_violated', 702 => 'spec_case', 703 => 'board_negative', 704 => 'spec_classes', 705 => 'board_checklist'];
    $n = 2;
    foreach ($gens as $mid => $gen) {
        echo "{$n}. Місія {$mid}\n";
        $n++;
        $page = bvt_http($jar, $base . '/bugville-mission.php?m=' . $mid);
        $csrf = $csrfOf($page['body']);
        check($page['code'] === 200 && !preg_match('/bug_defs|"answer"|"kinds"|"why"|seed/i', $page['body']), "сторінка {$mid} відкривається, без правил варіанта");
        $call = static fn(array $d) => bvt_http($jar, $base . '/bv-api.php', json_encode($d), ['Content-Type: application/json', 'X-CSRF-Token: ' . $csrf, 'Origin: ' . $base]);
        $st = $call(['action' => 'start', 'mission' => $mid]);
        $tok = (string) ($st['json']['token'] ?? '');
        $GLOBALS['BVT_TOKENS'][] = $tok;
        $sc = $st['json']['scene'] ?? [];
        $spec = $mid !== 703 && $mid !== 705;
        check($tok !== '' && ($sc['type'] ?? '') === ($spec ? 'spec_scene' : 'board_scene'), "start {$mid} → " . ($sc['type'] ?? '?') . ' (' . ($sc['mode'] ?? '?') . ')');
        check(!preg_match('/"answer"|"kinds"|bug_defs|"show"|"why"|swap_pairs/', $st['body']), 'JSON старту без відповідей');
        $r = bv_scene_rules($gen, $seedOf($tok), $mid);
        $op = $spec ? 'spec' : 'board';
        $act = static fn(mixed $in) => $call(['action' => 'scene_act', 'token' => $tok, 'op' => $op, 'input' => $in])['json'];

        $junk = $act($spec ? ['pick' => 99, 'picks' => ['x']] : ['at' => array_fill(0, count($r['cards']), 'zzz')]);
        check(($junk['ok'] ?? true) === false && ($junk['error'] ?? '') === 'too_long', 'сміттєвий ввід відхилено');
        $early = $call(['action' => 'scene_finish', 'token' => $tok])['json'];
        check(($early['error'] ?? '') === 'not_enough', 'здати до знахідки — not_enough');
        [[, $right]] = bvt_moves($r);
        if ($spec) {
            $wrong = match ($r['mode']) {
                'violated' => ['pick' => ($r['answer']['pick'] + 1) % count($r['reqs'])],
                'case' => ['slots' => ['pre' => $r['answer']['pre'], 'steps' => ($r['answer']['steps'] + 1) % 3, 'exp' => $r['answer']['exp']]],
                default => ['picks' => array_slice($right['picks'], 0, 3)],
            };
        } else {
            $wrong = array_values($r['answer']);
            $j = (int) array_search($mid === 703 ? 'no' : 'aside', $wrong, true);
            $wrong[$j] = $mid === 703 ? 'yes' : 'in';
            $wrong = ['at' => $wrong];
        }
        $w = $act($wrong);
        $wj = json_encode($w, JSON_UNESCAPED_UNICODE);
        check(($w['reaction']['result'] ?? '') === 'useless' && ($w['found'] ?? 1) === 0 && trim((string) ($w['reaction']['text'] ?? '')) !== '',
            'хибна відповідь: майстер не прийняв і пояснив');
        check(!str_contains($wj, '"answer"') && !str_contains($wj, '"pick":' . ($r['answer']['pick'] ?? -9)), 'реакція не підказує правильної відповіді');
        $ok = $act($right);
        check(($ok['reaction']['result'] ?? '') === 'bug' && ($ok['can_submit'] ?? false) === true && ($ok['reaction']['bug']['say'] ?? '') !== '',
            'правильна відповідь → «' . ($ok['reaction']['bug']['title'] ?? '') . '»');
        $fin = $call(['action' => 'scene_finish', 'token' => $tok])['json'];
        check(($fin['ok'] ?? false) === true && (int) ($fin['stars'] ?? 0) === 3 && trim((string) ($fin['explain'] ?? '')) !== '',
            'здано: 3 зірки (перша спроба без підказки), розбір: ' . mb_substr((string) ($fin['explain'] ?? ''), 0, 40));
        $again = $act($right);
        check(($again['ok'] ?? true) === false, 'після здачі токен закрито');
    }
    echo "{$n}. Що далі\n";
    $mp = bvt_http($jar, $base . '/bugville-mission.php?m=705')['body'];
    check(str_contains($mp, 'm=801'), 'з 7.5 «Наступна місія» веде в 8.1');
    $page = bvt_http($jar, $base . '/bugville-classic.php?ch=3');
    check(str_contains($page['body'], 'Ярмарок') && str_contains($page['body'], 'Вежа'), 'на карті Глави 3 — будинки Ярмарок і Вежа');
    $csrf = $csrfOf($page['body']);
    $s = bvt_http($jar, $base . '/bv-api.php', json_encode(['action' => 'start', 'mission' => 802]),
        ['Content-Type: application/json', 'X-CSRF-Token: ' . $csrf, 'Origin: ' . $base])['json'];
    check(($s['ok'] ?? true) === false, '8.2 закрита, поки не пройдено 8.1: ' . ($s['error'] ?? ''));
} catch (Throwable $e) {
    check(false, 'виняток: ' . $e->getMessage());
} finally {
    bvt_cleanup($pdo);
    @unlink($jar);
}

echo "\nПеревірок: {$total}, збоїв: {$fails}\n";
exit($fails === 0 ? 0 : 1);
