<?php

declare(strict_types=1);

/**
 * AI LAB HUB — наскрізний тест Глави 5, Етап P (Рівень 13 «Телеграф», місії 13.1–13.5) через HTTP.
 *   php tests/bugville-telegraph-e2e.php [http://ai-lab-hub.test]
 * Гість чесно проходить Глави 1–4 (bugville-unlock-helper), далі для кожної місії: сторінка й JSON без відповідей,
 * сміттєвий ввід, «здати» до знахідки, хибна дія з поясненням, правильні дії, зірки, закритий токен.
 * Карта Глави 5: привітання, будинки Телеграф / Архів / Фабрика, іспит Телеграфа — e=113.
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

$jar = (string) tempnam(sys_get_temp_dir(), 'bvt');
$csrfOf = static fn(string $html) => preg_match('/name="csrf-token" content="([a-f0-9]{64})"/', $html, $m) === 1 ? $m[1] : '';
$seedOf = static fn(string $tok) => (string) $pdo->query('SELECT seed FROM bv_attempts WHERE token = ' . $pdo->quote($tok))->fetchColumn();
$leak = '/"answer"|"kinds"|bug_defs|"show"|"goal"|"bug":|"stranger"|price_text|date_past|seats_minus|ticket_id|list_count|sum_wrong|refund_zero/';

try {
    echo "1. Гість проходить Глави 1–4\n";
    $played = bvt_unlock($base, $jar, $pdo, 1301);
    check($played >= 60, "пройдено місій: {$played}");
    $home = bvt_http($jar, $base . '/bugville-classic.php')['body'];
    check(str_contains($home, 'bugville-classic.php?ch=5') && str_contains($home, 'Помічники й інструменти'), 'вкладка «Глава 5. Помічники й інструменти»');
    check(str_contains($home, 'Друга глава шляху Middle') && str_contains($home, 'bugville-mission.php?m=1301'), 'привітання Глави 5 й кнопка до 13.1');
    check(str_contains($home, 'Телеграф') && str_contains($home, 'Архів') && str_contains($home, 'Фабрика'), 'будинки Телеграф / Архів / Фабрика');
    check(!str_contains($home, 'bugville-mission.php?m=1302') && !str_contains($home, 'bugville-mission.php?m=1401'), '13.2 закрита, Рівень 14 — без посилань');
    check(!str_contains($home, 'Іспит рівня — готується') && str_contains($home, 'bugville-exam.php?e=113"') && str_contains($home, 'Middle Багвіля'), 'іспит Телеграфа увімкнено (e=113), є картка «Middle Багвіля»');
    check(!preg_match('~Глава 5\. Помічники й інструменти <span class="bvh-chip is-muted">скоро~u', $home), 'Глави 5 немає серед «скоро»');

    $gens = [1301 => 'api_request', 1302 => 'board_codes', 1303 => 'api_response', 1304 => 'api_token', 1305 => 'report_mock'];
    $types = [1301 => 'api_scene', 1302 => 'board_scene', 1303 => 'api_scene', 1304 => 'api_scene', 1305 => 'report_scene'];
    $n = 2;
    foreach ($gens as $mid => $gen) {
        echo "{$n}. Місія {$mid}\n";
        $n++;
        $page = bvt_http($jar, $base . '/bugville-mission.php?m=' . $mid);
        $csrf = $csrfOf($page['body']);
        check($page['code'] === 200 && !preg_match('/bug_defs|"answer"|"kinds"|"goal"|seed/i', $page['body']), "сторінка {$mid} відкривається, без правил варіанта");
        $call = static fn(array $d) => bvt_http($jar, $base . '/bv-api.php', json_encode($d), ['Content-Type: application/json', 'X-CSRF-Token: ' . $csrf, 'Origin: ' . $base]);
        $st = $call(['action' => 'start', 'mission' => $mid]);
        $tok = (string) ($st['json']['token'] ?? '');
        $GLOBALS['BVT_TOKENS'][] = $tok;
        $sc = $st['json']['scene'] ?? [];
        check($tok !== '' && ($sc['type'] ?? '') === $types[$mid], "start {$mid} → " . ($sc['type'] ?? '?') . ' (' . ($sc['mode'] ?? '?') . ')');
        check(!preg_match($leak, $st['body']), 'JSON старту без відповідей');
        $r = bv_scene_rules($gen, $seedOf($tok), $mid);
        $act = static fn(string $op, mixed $in) => $call(['action' => 'scene_act', 'token' => $tok, 'op' => $op, 'input' => $in])['json'];
        $moves = bvt_moves($r);

        [$junkOp, $junkIn] = match ($r['type']) {
            'board_scene' => ['board', ['at' => array_fill(0, count($r['cards']), 'zzz')]],
            'report_scene' => ['build', ['x' => 1]],
            default => ['send', ['m' => 'put', 'p' => 'tickets', 'n' => 0, 'k' => true]],
        };
        $junk = $act($junkOp, $junkIn);
        check(($junk['ok'] ?? true) === false && ($junk['error'] ?? '') === 'too_long', 'сміттєвий ввід відхилено');
        $early = $call(['action' => 'scene_finish', 'token' => $tok])['json'];
        check(($early['error'] ?? '') === 'not_enough', 'здати до знахідки — not_enough');

        switch ($mid) {
            case 1301:   // запит без ключа — 401 і підказка (без штрафу); тоді в режимі compose «Це поломка!» — лише підказка
                $w = $act('send', ['m' => $r['goal']['m'], 'p' => $r['goal']['p'], 'n' => $r['goal']['n'], 'k' => false]);
                check(($w['reaction']['code'] ?? 0) === 401 && str_contains((string) ($w['reaction']['text'] ?? ''), 'ключ') && ($w['found'] ?? 1) === 0,
                    'без ключа — 401 і підказка: ' . mb_substr((string) ($w['reaction']['text'] ?? ''), 0, 60));
                $w = null;
                break;
            case 1303:   // відповідь 404 — «Це поломка!» хибне
                $x = $act('send', ['m' => 'get', 'p' => 'nope', 'n' => 0, 'k' => true]);
                check(($x['reaction']['code'] ?? 0) === 404 && ($x['reaction']['lines'][0][0] ?? '') === 'error', 'неіснуючий квиток — 404 з рядком помилки');
                $w = $act('flag', ['f' => null]);
                break;
            case 1304:   // з ключем — правильна відповідь, «Це поломка!» хибне
                $b = $r['bug'];
                $x = $act('send', ['m' => $b['m'], 'p' => $b['p'], 'n' => $b['m'] === 'post' ? 2 : 0, 'k' => true]);
                check(($x['reaction']['code'] ?? 0) === 200, 'той самий запит з ключем — 200');
                $w = $act('flag', []);
                break;
            case 1302:
                $at = array_values($r['answer']);
                $j = (int) array_search('client', $at, true);
                $at[$j] = 'server';
                $w = $act('board', ['at' => $at]);
                break;
            default:
                $in = $moves[0][1];
                $in['why'] = ($in['why'] + 1) % 3;
                $w = $act('build', $in);
        }
        if ($w !== null) {
            $wj = json_encode($w, JSON_UNESCAPED_UNICODE);
            check(($w['reaction']['result'] ?? '') === 'useless' && ($w['found'] ?? 1) === 0 && trim((string) ($w['reaction']['text'] ?? '')) !== '',
                'хибна дія: майстер не прийняв і пояснив — ' . mb_substr((string) ($w['reaction']['text'] ?? ''), 0, 60));
            check(!preg_match($leak, $wj), 'реакція не розкриває відповідей');
        }

        foreach ($moves as [$op, $in]) {
            $ok = $act($op, $in);
        }
        check(($ok['can_submit'] ?? false) === true && ($ok['found'] ?? 0) === 1, 'правильні дії → знайдено ' . ($ok['found'] ?? 0) . ' з 1');
        check(trim((string) ($ok['reaction']['bug']['say'] ?? '')) !== '', 'картка знахідки з поясненням: ' . mb_substr((string) ($ok['reaction']['bug']['title'] ?? ''), 0, 40));
        $fin = $call(['action' => 'scene_finish', 'token' => $tok])['json'];
        check(($fin['ok'] ?? false) === true && (int) ($fin['stars'] ?? 0) >= 1 && trim((string) ($fin['explain'] ?? '')) !== '',
            'здано: ' . (int) ($fin['stars'] ?? 0) . ' зірки, розбір: ' . mb_substr((string) ($fin['explain'] ?? ''), 0, 50));
        $again = $act($moves[0][0], $moves[0][1]);
        check(($again['ok'] ?? true) === false, 'після здачі токен закрито');
        $mp = bvt_http($jar, $base . '/bugville-mission.php?m=' . $mid)['body'];
        check(str_contains($mp, bv_world_missions()[$mid]['word']), 'сторінка місії згадує слово «' . bv_world_missions()[$mid]['word'] . '»');
    }
    echo "{$n}. Рівень 13 пройдено\n";
    $home = bvt_http($jar, $base . '/bugville-classic.php?ch=5')['body'];
    check(substr_count($home, 'class="bvh-again" href="bugville-mission.php?m=13') === 5, 'усі 5 місій Телеграфа — «Ще раз»');
    check(str_contains($home, 'bugville-mission.php?m=1401') && !str_contains($home, 'bugville-mission.php?m=1402'), 'після 13.5 відкрито 14.1, 14.2 закрита');
    $ex = bvt_http($jar, $base . '/bugville-exam.php?e=113');
    check($ex['code'] === 200 && str_contains($ex['body'], 'Телеграф'), 'сторінка іспиту e=113 — «Телеграф»');
    $words = bvt_http($jar, $base . '/bugville-words.php');
    check($words['code'] === 200 && str_contains($words['body'], 'status code'), 'Книга слів відкривається, є «status code»');
} catch (Throwable $e) {
    check(false, 'виняток: ' . $e->getMessage());
} finally {
    bvt_cleanup($pdo);
    @unlink($jar);
}

echo "\nУсього перевірок: {$total}, хибних: {$fails}\n";
exit($fails === 0 ? 0 : 1);
