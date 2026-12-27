<?php

declare(strict_types=1);

/**
 * AI LAB HUB — наскрізний тест Глави 3, Етап J (Рівень 9 «Вежа», мініпроєкт «Свято Багвіля», місії 9.1–9.5) через HTTP.
 *   php tests/bugville-tower-e2e.php [http://ai-lab-hub.test]
 * Гість чесно проходить Глави 1–2 і Рівні 7–8 (bugville-unlock-helper), далі для кожної місії: сторінка й JSON без
 * відповідей, сміттєвий ввід, «здати» до знахідки, хибна дія з поясненням, правильні дії, 3 зірки, закритий токен.
 * 9.4: дрібна поломка не зараховується й не карається, варіанти звіту приходять лише після стоп-поломки.
 * Після 9.5 — підсумковий екран Глави 3. Тестові спроби видаляються. Лише CLI.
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

try {
    echo "1. Гість проходить Глави 1–2 і Рівні 7–8\n";
    $played = bvt_unlock($base, $jar, $pdo, 901);
    check($played >= 40, "пройдено місій: {$played}");
    $home = bvt_http($jar, $base . '/bugville-classic.php?ch=3')['body'];
    check(str_contains($home, 'bugville-mission.php?m=901') && !str_contains($home, 'bugville-mission.php?m=902'), 'карта Глави 3: 9.1 відкрита, 9.2 закрита');
    check(!str_contains($home, 'bvh-reveal3-h'), 'підсумкового екрана Глави 3 ще немає');

    $gens = [901 => 'spec_unclear', 902 => 'board_scope', 903 => 'table_coverage', 904 => 'run_find', 905 => 'report_release'];
    $types = [901 => 'spec_scene', 902 => 'board_scene', 903 => 'table_scene', 904 => 'run_scene', 905 => 'report_scene'];
    $n = 2;
    foreach ($gens as $mid => $gen) {
        echo "{$n}. Місія {$mid}\n";
        $n++;
        $page = bvt_http($jar, $base . '/bugville-mission.php?m=' . $mid);
        $csrf = $csrfOf($page['body']);
        check($page['code'] === 200 && !preg_match('/bug_defs|"answer"|"kinds"|"qkinds"|bug_kinds|"cells"|seed/i', $page['body']), "сторінка {$mid} відкривається, без правил варіанта");
        $call = static fn(array $d) => bvt_http($jar, $base . '/bv-api.php', json_encode($d), ['Content-Type: application/json', 'X-CSRF-Token: ' . $csrf, 'Origin: ' . $base]);
        $st = $call(['action' => 'start', 'mission' => $mid]);
        $tok = (string) ($st['json']['token'] ?? '');
        $GLOBALS['BVT_TOKENS'][] = $tok;
        $sc = $st['json']['scene'] ?? [];
        check($tok !== '' && ($sc['type'] ?? '') === $types[$mid], "start {$mid} → " . ($sc['type'] ?? '?') . ' (' . ($sc['mode'] ?? '?') . ')');
        check(!preg_match('/"answer"|"kinds"|"qkinds"|bug_defs|"show"|"cells"|bug_kinds|pay_|"ok":\d/', $st['body']), 'JSON старту без відповідей');
        if ($mid === 904) {
            check(!isset($sc['slots']) && ($sc['app_title'] ?? '') === 'Застосунок «Свято Багвіля»', '9.4: варіантів звіту на старті немає');
        }
        $r = bv_scene_rules($gen, $seedOf($tok), $mid);
        $act = static fn(string $op, mixed $in) => $call(['action' => 'scene_act', 'token' => $tok, 'op' => $op, 'input' => $in])['json'];
        $moves = bvt_moves($r);

        [$junkOp, $junkIn] = match ($r['type']) {
            'spec_scene' => ['spec', ['pick' => 'x']],
            'board_scene' => ['board', ['at' => array_fill(0, count($r['cards']), 'zzz')]],
            'table_scene' => ['check', [[99, 99]]],
            'run_scene' => ['run', ['a' => ['x'], 'c' => '1']],
            default => ['build', ['verdict' => 99, 'why' => 0, 'next' => 0]],
        };
        $junk = $act($junkOp, $junkIn);
        check(($junk['ok'] ?? true) === false && ($junk['error'] ?? '') === 'too_long', 'сміттєвий ввід відхилено');
        $early = $call(['action' => 'scene_finish', 'token' => $tok])['json'];
        check(($early['error'] ?? '') === 'not_enough', 'здати до знахідки — not_enough');

        // Хибна дія
        switch ($r['type']) {
            case 'spec_scene':
                $w = $act('spec', ['pick' => ($r['answer']['pick'] + 1) % 5, 'slots' => ['q' => $r['answer']['q']]]);
                break;
            case 'board_scene':
                $at = $r['answer'];
                $a = (int) array_search('now', $at, true);
                $b = (int) array_search('later', $at, true);
                [$at[$a], $at[$b]] = [$at[$b], $at[$a]];
                $w = $act('board', ['at' => $at]);
                break;
            case 'table_scene':
                $hole = $r['bug_defs'][0]['cells'][0][0];
                $w = $act('check', [[($hole + 1) % 6, 1]]);
                break;
            case 'run_scene':
                $early = $act('report', ['slots' => $r['answer']]);
                check(($early['reaction']['result'] ?? '') === 'info' && str_contains((string) ($early['reaction']['text'] ?? ''), 'Спершу знайдіть'), '9.4: звіт до стоп-поломки не приймається');
                // Дрібна поломка — підказка, не хибна спроба.
                $m = $r['kiosk']['m'];
                $minorIn = match ($r['minor']) {
                    'zero' => ['a' => '0', 'c' => '0'],
                    'over' => $r['kiosk']['bug_kinds'][0] === 'pay_child' ? ['a' => (string) ($m + 1), 'c' => '0'] : ['a' => '0', 'c' => (string) ($m + 1)],
                    default => $r['kiosk']['bug_kinds'][0] === 'pay_child' ? ['a' => '1', 'c' => '0'] : ['a' => '0', 'c' => '1'],
                };
                $buy = $act('run', $minorIn);
                check(str_starts_with((string) ($buy['reaction']['text'] ?? ''), 'Застосунок:'), 'покупка в застосунку: ' . mb_substr((string) ($buy['reaction']['text'] ?? ''), 0, 50));
                $mn = $act('flag', []);
                check(($mn['reaction']['minor'] ?? false) === true && ($mn['found'] ?? 1) === 0 && !isset($mn['reaction']['wrong_left']), 'дрібна поломка: «не стоп-поломка», без штрафу');
                // Правильна відмова (на 2 більше за межу) — «Це поломка!» хибне.
                $act('run', ['a' => (string) ($m + 2), 'c' => '0']);
                $w = $act('flag', []);
                break;
            default:
                $right = $moves[0][1];
                $right['verdict'] = ($right['verdict'] + 1) % 2;
                $w = $act('build', $right);
        }
        $wj = json_encode($w, JSON_UNESCAPED_UNICODE);
        check(($w['reaction']['result'] ?? '') === 'useless' && ($w['found'] ?? 1) === 0 && trim((string) ($w['reaction']['text'] ?? '')) !== '',
            'хибна дія: майстер не прийняв і пояснив — ' . mb_substr((string) ($w['reaction']['text'] ?? ''), 0, 50));
        check(!preg_match('/"answer"|"qkinds"|bug_kinds|"cells"/', $wj), 'реакція не розкриває відповідей');

        foreach ($moves as $i => [$op, $in]) {
            $ok = $act($op, $in);
            if ($mid === 904 && $op === 'flag') {
                check(($ok['reaction']['result'] ?? '') === 'bug' && count($ok['reaction']['report']['slots'] ?? []) === 3, '9.4: стоп-поломку знайдено, прийшли варіанти звіту');
                $bad = $r['answer'];
                $bad['title'] = ($bad['title'] + 1) % 3;
                $wr = $act('report', ['slots' => $bad]);
                check(($wr['reaction']['result'] ?? '') === 'useless' && ($wr['reaction']['slots_wrong'] ?? []) === ['Заголовок'], '9.4: хибний заголовок звіту — пояснення');
            }
        }
        check(($ok['can_submit'] ?? false) === true && ($ok['found'] ?? 0) === count($r['bugs']), 'правильні дії → знайдено ' . ($ok['found'] ?? 0) . ' з ' . count($r['bugs']));
        $fin = $call(['action' => 'scene_finish', 'token' => $tok])['json'];
        check(($fin['ok'] ?? false) === true && (int) ($fin['stars'] ?? 0) >= 1 && trim((string) ($fin['explain'] ?? '')) !== '',
            'здано: ' . (int) ($fin['stars'] ?? 0) . ' зірки, розбір: ' . mb_substr((string) ($fin['explain'] ?? ''), 0, 50));
        $again = $act($moves[0][0], $moves[0][1]);
        check(($again['ok'] ?? true) === false, 'після здачі токен закрито');
    }
    echo "{$n}. Глава 3 пройдена\n";
    $home = bvt_http($jar, $base . '/bugville-classic.php?ch=3')['body'];
    check(str_contains($home, 'bvh-reveal3-h') && str_contains($home, 'Свято Багвіля» випущено'), 'підсумковий екран Глави 3');
    check(str_contains($home, 'bvh-final-h') && str_contains($home, 'bugville-exam.php?e=10') && str_contains($home, 'лише для акаунтів'),
        'картка підсумкового іспиту Junior: для гостя — «Про іспит» і умова 16+');
    $h1 = bvt_http($jar, $base . '/bugville-classic.php?ch=1')['body'];
    check(!str_contains($h1, 'bvh-reveal3-h'), 'на Главі 1 екрана Глави 3 немає');
} catch (Throwable $e) {
    check(false, 'виняток: ' . $e->getMessage());
} finally {
    bvt_cleanup($pdo);
    @unlink($jar);
}

echo "\n" . ($fails === 0 ? "Усі {$total} перевірок пройдено." : "ПРОВАЛЕНО {$fails} з {$total}.") . "\n";
exit($fails === 0 ? 0 : 1);
