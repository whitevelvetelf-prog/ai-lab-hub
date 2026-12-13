<?php

declare(strict_types=1);

/**
 * AI LAB HUB — тести «Апаратів» Багвіля (app/bugville/bv-play*.php, machines/*): php tests/bugville-play-tests.php
 *
 * Перевіряє: ≥ 6 апаратів; кожен апарат двічі — різні числа й поломки; поломки однакові обома мовами; ✔/✘ і пояснення
 * після кожної відповіді; хибна тривога («Так має працювати…»); пропущена поломка в підсумку; «чиста» спроба;
 * рівень 1 → відкрився 2 → три повтори рівня 1 → рівень 2 відкритий, бали ростуть за коефіцієнтами 100/60/40/25 %;
 * невдала спроба не закриває рівень; закритий рівень не стартує; поспіх (too_fast) і коротка спроба (без балів);
 * гість грає → вхід → спроби й бали переходять акаунту; марафон 20+ відповідей, кінець після 3 помилок; бали в bv_xp_log.
 * Тестові користувачі 99xxxxxxx; їхні рядки видаляються наприкінці. Лише CLI, локальна БД.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../app/bugville/bv-play.php';
require_once __DIR__ . '/../app/bugville/bv-missions.php';
bv_load_missions($pdo);
$_SESSION = [];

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

// Без затримок і бонусів — щоб перевірити точну математику коефіцієнтів.
$GLOBALS['bv_cfg_override'] = ['play_min_step_ms' => 0, 'play_min_run_seconds' => 0, 'play_bonus_new_variant' => 0, 'play_bonus_record_time' => 0,
    'play_bonus_streak' => 0, 'play_starts_per_min' => 100000, 'play_answers_per_min' => 100000, 'play_rated_per_hour' => 100000,
    'bugville_credit_max_per_login' => 50, 'bugville_credit_max_per_day' => 100];

$uBase = 990000000 + random_int(10, 9999) * 1000;
$uA = $uBase + 1;
$uG = $uBase + 2;
$cleanup = static function () use ($pdo, $uBase): void {
    $pdo->exec('DELETE FROM bv_runs WHERE user_id BETWEEN ' . ($uBase + 1) . ' AND ' . ($uBase + 999));
    foreach ($GLOBALS['test_guest_hashes'] ?? [] as $h) {
        $pdo->prepare('DELETE FROM bv_runs WHERE session_hash = :h')->execute([':h' => $h]);
    }
    $pdo->exec('DELETE FROM bv_xp_log WHERE user_id BETWEEN ' . ($uBase + 1) . ' AND ' . ($uBase + 999));
    $pdo->exec('DELETE FROM bv_players WHERE user_id BETWEEN ' . ($uBase + 1) . ' AND ' . ($uBase + 999));
};
foreach ([$uA, $uG] as $u) {
    $pdo->prepare('INSERT INTO bv_players (user_id, age_confirmed_at, created_at) VALUES (:u, :a, :c)')->execute([':u' => $u, ':a' => bv_now(), ':c' => bv_now()]);
}
$ctxA = ['user_id' => $uA, 'guest_key' => null, 'ip' => '127.0.0.1', 'lang' => 'uk'];

/** Правильна відповідь на крок (з серверного сценарію). */
function right_answer(array $sc, int $i): array
{
    $b = $sc['steps'][$i]['bug'] ?? null;

    return $b === null ? ['verdict' => 'ok'] : ['verdict' => 'bug', 'el' => $b['el'], 'kind' => $b['kind']];
}

function run_sc(PDO $pdo, string $token, string $lang = 'uk'): array
{
    $run = bvp_load_row($pdo, $token);
    $state = (array) json_decode((string) $run['state_json'], true);

    return [$run, $state, bvp_round_sc($run, $state, $lang)];
}

/** Зіграти спробу до кінця: $how(sc, i) → відповідь. Повертає останню відповідь API і всі розбори. */
function play_all(PDO $pdo, string $token, array $ctx, callable $how): array
{
    $fbs = [];
    $last = null;
    for ($guard = 0; $guard < 400; $guard++) {
        [$run, $state, $sc] = run_sc($pdo, $token, $ctx['lang']);
        if ($run['status'] !== 'active') {
            break;
        }
        $i = (int) $state['i'];
        $last = bvp_answer($pdo, $token, $i + 1, $how($sc, $i), $ctx);
        if (!$last['ok']) {
            break;
        }
        $fbs[] = $last['view']['feedback'] ?? null;
        if (isset($last['view']['summary'])) {
            break;
        }
    }

    return [$last, $fbs];
}

try {
    echo "Бібліотека апаратів\n";
    $machines = bvp_machines();
    check(count($machines) >= 6, 'апаратів ≥ 6: ' . count($machines) . ' (' . implode(', ', array_keys($machines)) . ')');
    foreach ($machines as $id => $m) {
        $tier = $m['tiers'][0];
        $a = bvp_generate($id, $tier, 'seed-one', 'uk');
        $b = bvp_generate($id, $tier, 'seed-two', 'uk');
        $diff = json_encode(array_column($a['steps'], 'els')) !== json_encode(array_column($b['steps'], 'els'));
        check($diff, "{$id}: дві спроби — різні числа/поломки");
        $types = [];
        foreach ($m['bugs'] as $t => $def) {
            $types[$t] = 0;
        }
        for ($k = 0; $k < 80; $k++) {
            foreach (bvp_generate($id, $m['tiers'][count($m['tiers']) - 1], "v$k", 'en')['bugs'] as $t) {
                $types[$t]++;
            }
        }
        check(min($types) > 0, "{$id}: кожен із " . count($types) . ' типів поломок трапляється');
        $en = bvp_generate($id, $tier, 'seed-one', 'en');
        check($en['bugs'] === $a['bugs'] && $en['steps'][0]['action'] !== $a['steps'][0]['action'], "{$id}: ті самі поломки англійською, тексти англійські");
    }

    echo "Кампанія: рівень 1 → 2, повтори, коефіцієнти\n";
    $lv = bvp_levels_state($pdo, $ctxA);
    check($lv[1]['state'] === 'unlocked' && $lv[2]['state'] === 'locked', 'спочатку: рівень 1 відкритий, рівень 2 закритий');
    $r = bvp_start($pdo, $ctxA, ['mode' => 'campaign', 'level' => 2]);
    check(!$r['ok'] && $r['error'] === 'locked', 'закритий рівень 2 не стартує');
    $xp0 = bv_totals($pdo, $uA)['xp'];
    $xps = [];
    for ($pass = 1; $pass <= 4; $pass++) {
        $r = bvp_start($pdo, $ctxA, ['mode' => 'campaign', 'level' => 1]);
        check($r['ok'] && isset($r['view']['step']), "прохід {$pass}: старт рівня 1");
        [$last, $fbs] = play_all($pdo, $r['token'], $ctxA, 'right_answer');
        $s = $last['view']['summary'] ?? [];
        $allFb = array_filter($fbs, static fn($f) => is_array($f) && $f['correct'] === true && $f['why'] !== '' && in_array($f['result'], ['ok_right', 'found'], true));
        check(count($allFb) === count($fbs) && count($fbs) > 0, "прохід {$pass}: після кожної відповіді ✔ і пояснення (" . count($fbs) . ' кроків)');
        check(!empty($s['passed']) && $s['pass_no'] === $pass, "прохід {$pass}: пройдено, номер проходу {$s['pass_no']}");
        $xps[] = $s['xp'];
        $lv = bvp_levels_state($pdo, $ctxA);
        check($lv[2]['state'] !== 'locked', "прохід {$pass}: рівень 2 відкритий");
        check($lv[1]['state'] === 'completed' && $lv[1]['passes'] === $pass, "прохід {$pass}: рівень 1 пройдено разів: {$lv[1]['passes']}");
    }
    check($xps === [20, 12, 8, 5], 'XP за проходи рівня 1 (Junior, 100 %): ' . implode(' / ', $xps) . ' = 20 × 100/60/40/25 %');
    $xp1 = bv_totals($pdo, $uA)['xp'];
    check($xp1 - $xp0 === array_sum($xps) + 0, 'бали в bv_xp_log виросли на ' . ($xp1 - $xp0) . ' (звання й рейтинг рахуються звідти)');

    echo "Хибна тривога, пропущена поломка, невдала спроба\n";
    $r = bvp_start($pdo, $ctxA, ['mode' => 'campaign', 'level' => 1]);
    [$last, $fbs] = play_all($pdo, $r['token'], $ctxA, static function (array $sc, int $i): array {
        return isset($sc['steps'][$i]['bug']) ? ['verdict' => 'ok'] : ['verdict' => 'bug'];   // усе навпаки
    });
    $fa = array_values(array_filter($fbs, static fn($f) => ($f['result'] ?? '') === 'false_alarm'));
    $mi = array_values(array_filter($fbs, static fn($f) => ($f['result'] ?? '') === 'missed'));
    check($fa !== [] && str_contains($fa[0]['why'], 'Так має працювати') && ($fa[0]['term']['en'] ?? '') === 'False positive', 'хибна тривога: «Так має працювати, тому що…» + термін False positive');
    check($mi === [] || ($mi[0]['correct'] === false && $mi[0]['exp'] !== '' && $mi[0]['act'] !== ''), 'пропущена поломка: ✘, очікувано / фактично');
    $s = $last['view']['summary'];
    check($s['passed'] === false && $s['xp'] === 0, 'невдала спроба: не зараховано, 0 XP');
    check(count($s['missed_list']) === $s['bugs'], 'підсумок «Ти пропустив(ла)»: ' . count($s['missed_list']) . ' з ' . $s['bugs']);
    $lv = bvp_levels_state($pdo, $ctxA);
    check($lv[1]['state'] === 'completed' && $lv[2]['state'] === 'unlocked', 'після невдачі рівень 1 лишився пройденим, рівень 2 — відкритим');

    echo "Середній рівень: вибір місця поломки й виду (Senior)\n";
    $sc = bvp_generate('atm', 'senior', 'x1', 'uk');
    $bi = null;
    foreach ($sc['steps'] as $i => $st) {
        if (isset($st['bug'])) {
            $bi = $i;
            break;
        }
    }
    if ($bi !== null) {
        $b = $sc['steps'][$bi]['bug'];
        $other = array_values(array_diff(array_keys(bvp_machine('atm')['elements']), array_merge([$b['el']], $b['alt'])))[0] ?? null;
        check(bvp_evaluate($sc, $bi, ['verdict' => 'bug', 'el' => $b['el'], 'kind' => $b['kind']])['kind_ok'] === true, 'Senior: правильне місце й вид → знайдено, вид правильний');
        $pub = bvp_public_step($sc, $bi);
        check(count($pub['kinds']) === 4 && in_array($b['kind'], array_column($pub['kinds'], 'k'), true), 'Senior: 4 варіанти виду, серед них правильний');
        check(!isset($pub['bug']) && !str_contains(json_encode($pub), $b['why']), 'у браузер крок іде без поломки й пояснення');
        if ($other !== null) {
            check(bvp_evaluate($sc, $bi, ['verdict' => 'bug', 'el' => $other])['result'] === 'wrong_el', 'не те місце → «Майже: поломка є, але не там»');
        }
    }

    echo "«Чиста» спроба без поломок\n";
    $clean = null;
    for ($k = 0; $k < 400 && $clean === null; $k++) {
        if (bvp_generate('coffee', 'junior', "c$k", 'uk')['bugs'] === []) {
            $clean = "c$k";
        }
    }
    check($clean !== null, 'серед seed трапляються спроби без поломок');
    if ($clean !== null) {
        $tok = bv_new_token();
        $state = bvp_initial_state('free');
        $pdo->prepare("INSERT INTO bv_runs (token, user_id, mode, machine_id, tier, seed, variant_key, lang, state_json, status, created_at)
                       VALUES (:t, :u, 'free', 'coffee', 'junior', :s, '', 'uk', :st, 'active', :at)")
            ->execute([':t' => $tok, ':u' => $uA, ':s' => $clean, ':st' => json_encode($state), ':at' => bv_now(-60)]);
        [$last] = play_all($pdo, $tok, $ctxA, 'right_answer');
        $s = $last['view']['summary'];
        check($s['clean'] === true && $s['passed'] === true && $s['bugs'] === 0 && $s['xp'] > 0, '«багів немає» — правильна відповідь: пройдено, XP ' . $s['xp']);
    }

    echo "Захист від накрутки\n";
    $GLOBALS['bv_cfg_override']['play_min_step_ms'] = 60000;
    $r = bvp_start($pdo, $ctxA, ['mode' => 'free', 'machine' => 'snack', 'tier' => 'junior']);
    $a = bvp_answer($pdo, $r['token'], 1, ['verdict' => 'ok'], $ctxA);
    check(!$a['ok'] && $a['error'] === 'too_fast' && $a['wait_ms'] > 0, 'відповідь одразу після показу кроку — too_fast');
    $a = bvp_answer($pdo, $r['token'], 3, ['verdict' => 'ok'], $ctxA);
    check(!$a['ok'] && $a['error'] === 'wrong_step', 'відповідь не на поточний крок — wrong_step');
    $GLOBALS['bv_cfg_override']['play_min_step_ms'] = 0;
    $GLOBALS['bv_cfg_override']['play_min_run_seconds'] = 3600;
    [$last] = play_all($pdo, $r['token'], $ctxA, 'right_answer');
    $s = $last['view']['summary'];
    check($s['rated'] === false && $s['unrated_reason'] === 'fast' && $s['xp'] === 0, 'надто коротка спроба — збережена, але без балів');
    $GLOBALS['bv_cfg_override']['play_min_run_seconds'] = 0;
    $ctxB = $ctxA;
    $ctxB['user_id'] = $uA + 500;
    check(bvp_answer($pdo, $r['token'], 1, ['verdict' => 'ok'], $ctxB)['error'] === 'not_found', 'чужа спроба — not_found');

    echo "Вільна гра: коефіцієнт за день на апарат+складність\n";
    $fx = [];
    for ($k = 0; $k < 2; $k++) {
        $r = bvp_start($pdo, $ctxA, ['mode' => 'free', 'machine' => 'parking', 'tier' => 'junior']);
        [$last] = play_all($pdo, $r['token'], $ctxA, 'right_answer');
        $fx[] = $last['view']['summary']['coef'];
    }
    check($fx === [100, 60], 'вільна гра: 100 %, потім 60 % (' . implode('/', $fx) . ')');
    $r = bvp_start($pdo, $ctxA, ['mode' => 'free', 'machine' => 'webform', 'tier' => 'junior']);
    check(!$r['ok'], 'форма на сайті недоступна на Junior');
    $r = bvp_start($pdo, $ctxA, ['mode' => 'free', 'machine' => 'random', 'tier' => 'senior']);
    check(!$r['ok'] && $r['error'] === 'locked', 'Senior у вільній грі закрита, доки не відкрита в кампанії');

    echo "Марафон\n";
    $r = bvp_start($pdo, $ctxA, ['mode' => 'marathon', 'tier' => 'junior']);
    [$last, $fbs] = play_all($pdo, $r['token'], $ctxA, static function (array $sc, int $i): array {
        static $n = 0;
        $n++;

        return $n <= 22 ? right_answer($sc, $i) : (isset($sc['steps'][$i]['bug']) ? ['verdict' => 'ok'] : ['verdict' => 'bug']);
    });
    $s = $last['view']['summary'] ?? null;
    check($s !== null && $s['answered'] === 25, 'марафон: 22 правильні + 3 помилки = кінець на 25-й відповіді (' . ($s['answered'] ?? '?') . ')');
    check(($s['best_streak'] ?? 0) === 22 && ($s['rounds'] ?? 0) >= 4, 'найкраща серія 22, апаратів ' . ($s['rounds'] ?? 0));
    check(($s['xp'] ?? 0) > 0 && ($s['xp'] ?? 0) <= 60, 'марафон: XP ' . ($s['xp'] ?? 0) . ' (≤ межі)');
    $mult = array_filter($fbs);
    check(count($mult) === 25, 'марафон: розбір після кожної з 25 відповідей');

    echo "Гість → реєстрація: спроби й бали переходять\n";
    $_SESSION = ['bv_guest' => ['key' => bin2hex(random_bytes(16))]];
    $GLOBALS['test_guest_hashes'][] = bv_session_hash($_SESSION['bv_guest']['key']);
    $ctxG = ['user_id' => null, 'guest_key' => $_SESSION['bv_guest']['key'], 'ip' => '127.0.0.1', 'lang' => 'en'];
    $r = bvp_start($pdo, $ctxG, ['mode' => 'campaign', 'level' => 1]);
    [$last] = play_all($pdo, $r['token'], $ctxG, 'right_answer');
    $s = $last['view']['summary'];
    check($s['passed'] && $s['reward']['guest'] === true && $s['reward']['saved'] === false && $s['xp'] === 20, 'гість (EN): пройдено, «would earn» 20 XP, нічого не збережено');
    check(str_contains($s['terms'][0]['about'] ?? '', ' '), 'гість (EN): терміни англійською: ' . ($s['terms'][0]['en'] ?? ''));
    $lvG = bvp_levels_state($pdo, $ctxG);
    check($lvG[2]['state'] === 'unlocked', 'гість: рівень 2 відкрився в сеансі');
    $r2 = bvp_start($pdo, $ctxG, ['mode' => 'campaign', 'level' => 2]);   // незавершена — продовжиться після входу
    $before = bv_totals($pdo, $uG)['xp'];
    $cr = bvp_credit_guest($pdo, $uG);
    check($cr['credited'] === 1 && $cr['xp'] === 20 && bv_totals($pdo, $uG)['xp'] - $before === 20, 'після входу: 1 спробу зараховано, +20 XP в акаунті');
    $ctxGU = ['user_id' => $uG, 'guest_key' => $_SESSION['bv_guest']['key'], 'ip' => '127.0.0.1', 'lang' => 'uk'];
    $lvU = bvp_levels_state($pdo, $ctxGU);
    check($lvU[1]['state'] === 'completed' && $lvU[2]['state'] === 'unlocked', 'в акаунті: рівень 1 пройдено, рівень 2 відкритий');
    check(bvp_credit_guest($pdo, $uG)['credited'] === 0, 'повторне зарахування — 0');
    [$last] = play_all($pdo, $r2['token'], $ctxGU, 'right_answer');
    check(($last['view']['summary']['reward']['saved'] ?? false) === true, 'почату гостем спробу дограно вже з акаунтом — бали збережено');
    $me = bvp_me($pdo, $ctxGU, bvp_levels_state($pdo, $ctxGU));
    check($me['levels_done'] === 2 && $me['xp'] >= 40, '«Мій прогрес» одразу після спроби: рівнів ' . $me['levels_done'] . ', XP ' . $me['xp']);

    echo "Мова посеред спроби\n";
    $r = bvp_start($pdo, $ctxA, ['mode' => 'free', 'machine' => 'checkout', 'tier' => 'junior']);
    bvp_answer($pdo, $r['token'], 1, ['verdict' => 'ok'], $ctxA);
    $ctxEn = $ctxA;
    $ctxEn['lang'] = 'en';
    $vu = bvp_view($pdo, $r['token'], $ctxA)['view'];
    $ve = bvp_view($pdo, $r['token'], $ctxEn)['view'];
    check($vu['step']['n'] === $ve['step']['n'] && $vu['feedback']['result'] === $ve['feedback']['result'] && $vu['step']['action'] !== $ve['step']['action'],
        'UA → EN: той самий крок і результат, тексти іншою мовою');

    echo "Видалення даних гравця\n";
    check(in_array('bv_runs', BV_PLAYER_TABLES, true), 'bv_runs у списку bv_delete_player_data');
} finally {
    $cleanup();
}

echo "\n" . ($total - $fails) . " / {$total} OK" . ($fails ? ", FAIL: {$fails}" : '') . "\n";
exit($fails ? 1 : 0);
