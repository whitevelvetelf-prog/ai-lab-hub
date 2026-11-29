<?php

declare(strict_types=1);

/**
 * AI LAB HUB — наскрізний тест Глави 2, Етап E («Дошка майстрів», місії 4.2, 6.1–6.3) через HTTP (public/bv-api.php).
 *   php tests/bugville-boards-e2e.php [http://ai-lab-hub.test]
 * Гість чесно проходить Главу 1 і 4.1 (bugville-unlock-helper), далі для кожної місії дошки: сторінка й JSON без
 * відповідей, сміттєвий ввід, порожня дошка (не хибна спроба), хибна розкладка, «здати» до знахідки, правильна
 * розкладка, 3 зірки, закритий токен. Між 4.2 і 6.1 помічник проходить 4.3–4.5; Рівень 5 і 6.4 не стартують.
 * Тестові спроби видаляються. Лише CLI.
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

$jar = (string) tempnam(sys_get_temp_dir(), 'bvb');
$csrfOf = static fn(string $html) => preg_match('/name="csrf-token" content="([a-f0-9]{64})"/', $html, $m) === 1 ? $m[1] : '';
$seedOf = static fn(string $tok) => (string) $pdo->query('SELECT seed FROM bv_attempts WHERE token = ' . $pdo->quote($tok))->fetchColumn();

try {
    echo "1. Гість проходить Главу 1 і 4.1\n";
    $played = bvt_unlock($base, $jar, $pdo, 402);
    check($played >= 16, "пройдено місій: {$played}");
    $home = bvt_http($jar, $base . '/bugville.php?ch=2')['body'];
    check(str_contains($home, 'bugville-mission.php?m=402') && !str_contains($home, 'bugville-mission.php?m=403')
        && !str_contains($home, 'bugville-mission.php?m=601'), 'на карті 4.2 відкрита, 4.3 і 6.1 ще закриті');

    $gens = [402 => 'board_steps', 601 => 'board_severity', 602 => 'board_priority', 603 => 'board_status'];
    $n = 2;
    foreach ($gens as $mid => $gen) {
        echo "{$n}. Місія {$mid}\n";
        $n++;
        if ($mid === 601) {
            check(bvt_unlock($base, $jar, $pdo, 601) === 3, 'помічник пройшов 4.3–4.5');
        }
        $page = bvt_http($jar, $base . '/bugville-mission.php?m=' . $mid);
        $csrf = $csrfOf($page['body']);
        check($page['code'] === 200 && !preg_match('/bug_defs|"answer"|"kinds"|seed/i', $page['body']), "сторінка {$mid} відкривається, без правил варіанта");
        $call = static fn(array $d) => bvt_http($jar, $base . '/bv-api.php', json_encode($d), ['Content-Type: application/json', 'X-CSRF-Token: ' . $csrf, 'Origin: ' . $base]);
        $st = $call(['action' => 'start', 'mission' => $mid]);
        $tok = (string) ($st['json']['token'] ?? '');
        $GLOBALS['BVT_TOKENS'][] = $tok;
        $sc = $st['json']['scene'] ?? [];
        check($tok !== '' && ($sc['type'] ?? '') === 'board_scene' && count($sc['cards'] ?? []) >= 3, "start {$mid} → board_scene (" . ($sc['mode'] ?? '?') . ')');
        check(!preg_match('/"answer"|"kinds"|bug_defs|"show"/', $st['body']), 'JSON старту без відповідей');
        $r = bv_scene_rules($gen, $seedOf($tok), $mid);
        check(($sc['cards'] ?? null) === $r['cards'] && ($sc['start'] ?? null) === $r['start'], 'браузер бачить ті самі картки й початкову розкладку, що й сервер');
        $act = static fn(mixed $in, string $op = 'board') => $call(['action' => 'scene_act', 'token' => $tok, 'op' => $op, 'input' => $in])['json'];

        $junk = $act(['at' => array_fill(0, count($r['cards']), 'zzz')]);
        check(($junk['ok'] ?? true) === false && ($junk['error'] ?? '') === 'too_long', 'сміттєва розкладка відхилена');
        $fake = $call(['action' => 'scene_act', 'token' => $tok, 'op' => 'board', 'input' => ['at' => $r['start']], 'found' => 1])['json'];
        check(($fake['found'] ?? 1) === 0, 'поле found від клієнта ігнорується');
        $early = $call(['action' => 'scene_finish', 'token' => $tok])['json'];
        check(($early['error'] ?? '') === 'not_enough', 'здати до знахідки — not_enough');
        // Хибна розкладка: дві картки місцями (pick — не та картка; status — нічого не перенесено).
        $wrong = array_values($r['answer']);
        if ($r['mode'] === 'pick') {
            $wrong = array_map(static fn($a) => $a === 'first' ? null : $a, $r['answer']);
            $wrong[(int) array_search(null, $r['answer'], true)] = 'first';
        } elseif ($r['mode'] === 'status') {
            $wrong = $r['start'];
        } else {
            $j = $wrong[0] === $wrong[1] ? 2 : 1;
            [$wrong[0], $wrong[$j]] = [$wrong[$j], $wrong[0]];
        }
        $w = $act(['at' => $wrong]);
        $wj = json_encode($w, JSON_UNESCAPED_UNICODE);
        $wu = (int) ($w['reaction']['wrong_left'] ?? 0);
        check(($w['reaction']['result'] ?? '') === 'useless' && ($w['found'] ?? 1) === 0 && $wu === bv_board_max_wrong() - ($r['mode'] === 'status' ? 2 : 1),   // у 6.3 «підроблений» запит з початковою розкладкою — теж хибна спроба
            'хибна розкладка: майстер не прийняв, хибних ще ' . $wu);
        check(!str_contains($wj, '"answer"') && !preg_match('/(Критична|Висока|Середня|Низька): «/u', $wj), 'реакція не підказує правильних місць');
        $ok = $act(['at' => array_values($r['answer'])]);
        check(($ok['reaction']['result'] ?? '') === 'bug' && ($ok['can_submit'] ?? false) === true && ($ok['reaction']['bug']['title'] ?? '') !== '',
            'правильна розкладка → знахідка: «' . ($ok['reaction']['bug']['title'] ?? '') . '»');
        $fin = $call(['action' => 'scene_finish', 'token' => $tok])['json'];
        check(($fin['ok'] ?? false) === true && (int) ($fin['stars'] ?? 0) === 3 && str_contains((string) ($fin['explain'] ?? ''), 'Дошку розкладено'),
            'здано: 3 зірки (перша спроба без підказки), розбір про дошку');
        $again = $act(['at' => array_values($r['answer'])]);
        check(($again['ok'] ?? true) === false, 'після здачі токен закрито');
        if ($mid === 402) {
            $mp = bvt_http($jar, $base . '/bugville-mission.php?m=402')['body'];
            check(str_contains($mp, 'm=403'), 'з 4.2 «Наступна місія» веде в 4.3');
        }
    }
    echo "{$n}. Що далі\n";
    $home = bvt_http($jar, $base . '/bugville.php?ch=2')['body'];
    check(str_contains($home, 'Усі відкриті місії пройдено'), 'після 6.3 майстер каже, що відкриті місії пройдено');
    $page = bvt_http($jar, $base . '/bugville.php');
    $csrf = $csrfOf($page['body']);
    foreach ([501, 604] as $mid) {
        $s = bvt_http($jar, $base . '/bv-api.php', json_encode(['action' => 'start', 'mission' => $mid]),
            ['Content-Type: application/json', 'X-CSRF-Token: ' . $csrf, 'Origin: ' . $base])['json'];
        check(($s['ok'] ?? true) === false, "{$mid} ще не грається: " . ($s['error'] ?? ''));
    }
} catch (Throwable $e) {
    check(false, 'виняток: ' . $e->getMessage());
} finally {
    bvt_cleanup($pdo);
    @unlink($jar);
}

echo "\nПеревірок: {$total}, збоїв: {$fails}\n";
exit($fails === 0 ? 0 : 1);
