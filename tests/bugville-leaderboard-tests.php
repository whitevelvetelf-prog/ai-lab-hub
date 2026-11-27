<?php

declare(strict_types=1);

/**
 * AI LAB HUB — тести рейтингу «Багвіля» (app/bugville/bv-leaderboard.php, cron/bugville_leaderboard.php, міграція № 42).
 * php tests/bugville-leaderboard-tests.php
 *
 * Перевіряє: межі періодів за Europe/Kyiv (понеділок, перше число, північ) і перехід на літній / зимовий час; порядок і
 * рівні бали (вище той, хто раніше; однакових місць немає); тиждень / місяць / весь час; денна межа XP за київською
 * добою; виключення (гість без підтвердження віку, без псевдоніма, вимкнув показ, прихований, заблокований адміном,
 * підозрілий, заблокований на сайті, видалений акаунт); видача: живий фільтр і нова нумерація, поточний псевдонім,
 * «Ваше місце» в топі й поза топом, бали до місця вище, стани глядача, «зміна місця»; замок: один знімок на добу,
 * повторний запуск — 'done', завислий замок перехоплюється, два одночасні процеси — один знімок; очищення знімків
 * старших за 14 днів; підозріла активність (швидкі проходи, багато акаунтів з IP, однакові послідовності; розглянутих
 * не позначає); скарги; видалення гравця прибирає його зі знімків і скарг; приватність видачі; cron без токена — відмова.
 * Тестові дані — на датах 2031 року; усе видаляється. Лише CLI.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../app/bugville/bv-player.php';
require_once __DIR__ . '/../app/bugville/bv-leaderboard.php';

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

try {
    $pdo->query('SELECT 1 FROM bv_leaderboard_snapshots LIMIT 0');
} catch (Throwable) {
    fwrite(STDERR, "apply database/migration-2026-11-27-bugville-leaderboard.sql first\n");
    exit(2);
}

const T_FROM = '2031-01-01';
const T_TO = '2031-12-31';
$GLOBALS['bv_lb_purge_from'] = T_FROM;
$cacheDir = sys_get_temp_dir() . '/bv-lb-test-' . bin2hex(random_bytes(4));
$GLOBALS['bv_lb_cache_dir'] = $cacheDir;
$baseCfg = ['bugville_daily_xp_cap' => 300, 'bugville_lb_top' => 50, 'bugville_flag_accounts_per_ip' => 100000, 'bugville_flag_fast_count' => 100000,
    'bugville_flag_same_seq_accounts' => 100000];
$GLOBALS['bv_cfg_override'] = $baseCfg;
$cronStart = gmdate('Y-m-d H:i:s');

echo "Межі періодів (Europe/Kyiv)\n";
check(bv_lb_midnight_utc('2031-03-30') === '2031-03-29 22:00:00', 'північ 30.03.2031 (ще зимовий час, UTC+2) = 22:00 UTC напередодні');
check(bv_lb_midnight_utc('2031-03-31') === '2031-03-30 21:00:00', 'північ 31.03.2031 (уже літній час, UTC+3) = 21:00 UTC');
check(bv_lb_midnight_utc('2031-10-26') === '2031-10-25 21:00:00' && bv_lb_midnight_utc('2031-10-27') === '2031-10-26 22:00:00',
    'перехід на зимовий час 26.10.2031: північ до — 21:00 UTC, після — 22:00 UTC');
$b = bv_lb_bounds('2031-04-01');
check($b['as_of'] === '2031-03-31' && $b['cutoff'] === '2031-03-31 21:00:00', 'знімок 01.04 — стан на кінець 31.03 (до 00:00 01.04 за Києвом)');
check($b['periods']['week']['start'] === '2031-03-31' && $b['periods']['week']['from'] === '2031-03-30 21:00:00', 'тиждень — з понеділка 31.03 00:00 за Києвом');
check($b['periods']['month']['start'] === '2031-03-01' && $b['periods']['month']['from'] === '2031-02-28 22:00:00', 'місяць — з 1 березня 00:00 за Києвом (UTC+2)');
$b2 = bv_lb_bounds('2031-04-07');
check($b2['periods']['week']['start'] === '2031-03-31' && $b2['as_of'] === '2031-04-06', 'знімок понеділка — підсумок минулого тижня (з 31.03)');
$b3 = bv_lb_bounds('2031-05-01');
check($b3['periods']['month']['start'] === '2031-04-01' && $b3['periods']['week']['start'] === '2031-04-28', 'знімок 1-го числа — підсумок минулого місяця');
check(bv_lb_change(null, 3, false)['type'] === 'none' && bv_lb_change(null, 3, true)['type'] === 'new'
    && bv_lb_change(5, 2, true) === ['type' => 'up', 'n' => 3] && bv_lb_change(1, 3, true) === ['type' => 'down', 'n' => 2]
    && bv_lb_change(4, 4, true)['type'] === 'same', 'зміна місця: —, новий, ▲, ▼');
check(bv_lb_period_label('week', '2031-03-31', '2031-03-31') === 'Тиждень 31 березня–6 квітня' && bv_lb_period_label('month', '2031-03-01', '2031-03-31') === 'Березень 2031',
    'підписи періодів');

// ---------- Тестові гравці ----------
$suffix = substr(bin2hex(random_bytes(3)), 0, 4);
$users = [];
$attemptId = 3900000000 + random_int(0, 9000000) * 10;
$mk = static function (string $key, ?string $nick, array $player = []) use ($pdo, &$users, $suffix): int {
    $pdo->prepare("INSERT INTO users (name, email, password_hash, role, created_at) VALUES ('LB Test Name', :e, 'x', 'user', NOW())")
        ->execute([':e' => 'bv-lb-' . $key . '-' . $suffix . '@example.test']);
    $users[$key] = $id = (int) $pdo->lastInsertId();
    if (($player['age'] ?? true) === true) {
        bv_confirm_age($pdo, $id);
        $set = ['nickname' => $nick, 'nickname_norm' => $nick !== null ? bv_nick_norm($nick) : null] + array_diff_key($player, ['age' => 1]);
        $cols = implode(', ', array_map(static fn($c) => "$c = :$c", array_keys($set)));
        $args = [':u' => $id];
        foreach ($set as $c => $v) {
            $args[":$c"] = $v;
        }
        $pdo->prepare("UPDATE bv_players SET $cols WHERE user_id = :u")->execute($args);
    }

    return $id;
};
$xp = static function (int $uid, int $amount, string $at) use ($pdo, &$attemptId): void {
    $pdo->prepare("INSERT INTO bv_xp_log (user_id, attempt_id, mission_id, xp, stars, coins, source, created_at) VALUES (:u, :a, 101, :x, 0, 0, 'play', :t)")
        ->execute([':u' => $uid, ':a' => ++$attemptId, ':x' => $amount, ':t' => $at]);
};
$nick = static fn(string $k): string => 'Лб' . $k . $suffix;
$testDates = static function () use ($pdo): void {
    $pdo->prepare('DELETE FROM bv_leaderboard_snapshots WHERE snap_date BETWEEN :a AND :b')->execute([':a' => T_FROM, ':b' => T_TO]);
    $pdo->prepare('DELETE FROM bv_leaderboard_lock WHERE snap_date BETWEEN :a AND :b')->execute([':a' => T_FROM, ':b' => T_TO]);
};
/** Рядки знімка лише тестових гравців, у порядку місць: [user_id => [rank_pos, score]]. */
$snapOf = static function (string $date, string $period) use ($pdo, &$users): array {
    $ids = array_values($users);
    $in = implode(',', array_fill(0, count($ids), '?'));
    $st = $pdo->prepare("SELECT user_id, rank_pos, score FROM bv_leaderboard_snapshots WHERE snap_date = ? AND period = ? AND user_id IN ($in) ORDER BY rank_pos");
    $st->execute(array_merge([$date, $period], $ids));
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $out[(int) $r['user_id']] = [(int) $r['rank_pos'], (int) $r['score']];
    }

    return $out;
};
$flaggedBefore = array_map('intval', $pdo->query('SELECT user_id FROM bv_players WHERE flagged = 1')->fetchAll(PDO::FETCH_COLUMN));

try {
    $testDates();
    $u = [];
    foreach (['1', '2', '3', '4', '5', '6', '7'] as $k) {
        $u[$k] = $mk('u' . $k, $nick($k));
    }
    $xp($u['1'], 100, '2031-03-31 10:00:00');
    $xp($u['2'], 100, '2031-03-31 09:00:00');                       // ті самі бали, але раніше → вище за U1
    $xp($u['3'], 50, '2031-03-30 20:59:59');                        // неділя 23:59:59 за Києвом — ще не цей тиждень
    $xp($u['3'], 30, '2031-03-30 21:00:00');                        // понеділок 00:00 — уже тиждень
    $xp($u['4'], 70, '2031-02-28 21:59:59');                        // 28.02 23:59:59 за Києвом — ще не березень
    $xp($u['4'], 10, '2031-02-28 22:00:00');                        // 01.03 00:00 — березень
    $xp($u['5'], 250, '2031-03-31 05:00:00');
    $xp($u['5'], 100, '2031-03-31 06:00:00');                       // та сама київська доба → разом 300 (межа)
    $xp($u['6'], 250, '2031-03-29 21:30:00');                       // 29.03 23:30 за Києвом
    $xp($u['6'], 100, '2031-03-29 22:30:00');                       // 30.03 00:30 за Києвом — інша доба → 350
    $xp($u['7'], 500, '2031-03-31 21:00:00');                       // після межі знімка 01.04 — не рахується
    $ex = [
        'guest' => $mk('guest', null, ['age' => false]),
        'nonick' => $mk('nonick', null),
        'off' => $mk('off', $nick('off'), ['show_in_leaderboard' => 0]),
        'hidden' => $mk('hidden', $nick('hid'), ['hidden_by_admin' => 1]),
        'blocked' => $mk('blocked', $nick('blk'), ['blocked_by_admin' => 1]),
        'flagged' => $mk('flagged', $nick('flg'), ['flagged' => 1, 'flag_reason' => 'test']),
        'site' => $mk('site', $nick('site')),
        'deleted' => $mk('deleted', $nick('del')),
    ];
    $pdo->prepare('UPDATE users SET blocked_at = NOW() WHERE id = :u')->execute([':u' => $ex['site']]);
    foreach ($ex as $id) {
        $xp($id, 500, '2031-03-31 08:00:00');
    }
    $pdo->prepare('DELETE FROM users WHERE id = :u')->execute([':u' => $ex['deleted']]);   // акаунт видалено, рядок гравця лишився

    echo "Розрахунок\n";
    $data = bv_lb_compute($pdo, '2031-04-01');
    $order = static function (array $rows) use ($u): array {
        $flip = array_flip($u);
        $o = [];
        foreach ($rows as $r) {
            if (isset($flip[$r['user_id']])) {
                $o[] = $flip[$r['user_id']] . ':' . $r['score'];
            }
        }

        return $o;
    };
    check($order($data['all']) === ['6:350', '5:300', '2:100', '1:100', '4:80', '3:80'], 'за весь час: межа 300 за київську добу, рівні бали — хто раніше');
    check($order($data['week']) === ['5:300', '2:100', '1:100', '3:30'], 'тиждень: з понеділка 00:00 за Києвом');
    check($order($data['month']) === ['6:350', '5:300', '2:100', '1:100', '3:80', '4:10'], 'місяць: з 1-го числа 00:00 за Києвом');
    $allIds = array_column($data['all'], 'user_id');
    $exIds = array_values($ex);
    check(array_intersect($allIds, $exIds) === [] && !in_array($u['7'], $allIds, true),
        'немає гостя, без псевдоніма, вимкненого, прихованого, заблокованих, підозрілого, видаленого; XP після межі не рахується');
    $positions = array_column($data['all'], 'rank_pos');
    check($positions === range(1, count($positions)), 'місця йдуть 1, 2, 3… без однакових');
    $row5 = array_values(array_filter($data['all'], static fn($r) => $r['user_id'] === $u['5']))[0];
    check($row5['rank_title'] !== '' && $row5['badges_count'] === 0 && $row5['nickname'] === $nick('5'), 'у рядку — псевдонім, звання й значки');
    $GLOBALS['bv_cfg_override'] = ['bugville_daily_xp_cap' => 0] + $baseCfg;
    check($order(bv_lb_compute($pdo, '2031-04-01')['all'])[1] === '5:350', 'межу на добу можна вимкнути (0)');
    $GLOBALS['bv_cfg_override'] = $baseCfg;

    echo "Знімок і замок\n";
    $r0 = bv_lb_build($pdo, '2031-03-31', 'cron');
    $r1 = bv_lb_build($pdo, '2031-04-01', 'cron');
    check($r0['status'] === 'built' && $r1['status'] === 'built', 'знімки 31.03 і 01.04 пораховано');
    check(bv_lb_build($pdo, '2031-04-01', 'web')['status'] === 'done', 'повторний запуск того ж дня — «вже є», без перерахунку');
    $snap = $snapOf('2031-04-01', 'all');
    check(array_keys($snap) === [$u['6'], $u['5'], $u['2'], $u['1'], $u['4'], $u['3']], 'знімок збережено в правильному порядку');
    check(bv_lb_build($pdo, '2031-04-01', 'cron', true)['status'] === 'built' && $snapOf('2031-04-01', 'all') === $snap, '--force перераховує той самий знімок');
    $pdo->prepare('INSERT INTO bv_leaderboard_lock (snap_date, locked_at, source) VALUES (:d, :t, :s)')->execute([':d' => '2031-03-21', ':t' => bv_now(), ':s' => 'web']);
    check(bv_lb_build($pdo, '2031-03-21', 'cron')['status'] === 'busy', 'інший процес саме рахує — «зайнято»');
    $pdo->prepare('UPDATE bv_leaderboard_lock SET locked_at = :t WHERE snap_date = :d')->execute([':t' => bv_now(-3600), ':d' => '2031-03-21']);
    check(bv_lb_build($pdo, '2031-03-21', 'cron')['status'] === 'built', 'завислий замок (понад 10 хв) перехоплено');

    echo "Гонитва: два процеси одночасно\n";
    $at = microtime(true) + 1.5;
    $procs = [];
    for ($i = 0; $i < 2; $i++) {
        $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/bugville-leaderboard-race.php') . ' 2031-03-22 ' . T_FROM . ' '
            . escapeshellarg($cacheDir) . ' ' . sprintf('%.3f', $at);
        $procs[] = popen($cmd, 'r');
    }
    $results = [];
    foreach ($procs as $p) {
        $results[] = (array) json_decode((string) stream_get_contents($p), true);
        pclose($p);
    }
    $statuses = array_map(static fn($r) => (string) ($r['status'] ?? 'error'), $results);
    sort($statuses);
    check(count(array_filter($statuses, static fn($s) => $s === 'built')) === 1 && count(array_intersect($statuses, ['busy', 'done'])) === 1,
        'рахує лише один процес (' . implode(', ', $statuses) . ')');
    $cnt = $pdo->prepare("SELECT COUNT(*), COUNT(DISTINCT rank_pos), (SELECT COUNT(*) FROM bv_leaderboard_lock WHERE snap_date = '2031-03-22') FROM bv_leaderboard_snapshots WHERE snap_date = '2031-03-22' AND period = 'all'");
    $cnt->execute();
    [$rowsN, $distinctN, $locks] = array_map('intval', $cnt->fetch(PDO::FETCH_NUM));
    $expectN = count(bv_lb_compute($pdo, '2031-03-22')['all']);
    check($rowsN === $expectN && $distinctN === $rowsN && $locks === 1, "один знімок: $rowsN рядків, без дублів, один замок");

    echo "Видача (живий фільтр, «Ваше місце»)\n";
    $view = bv_lb_view($pdo, 'all', null);
    $nicks = array_column($view['rows'], 'nickname');
    $mine = array_values(array_filter($nicks, static fn($n) => str_ends_with($n, $suffix)));
    check($view['snap_date'] === '2031-04-01' && $mine === [$nick('6'), $nick('5'), $nick('2'), $nick('1'), $nick('4'), $nick('3')], 'видача читає останній знімок');
    $json = json_encode($view, JSON_UNESCAPED_UNICODE);
    check(!str_contains($json, '"user_id"') && !str_contains($json, '@example.test') && !str_contains($json, 'LB Test Name') && !str_contains($json, 'ip'),
        'у видачі немає user_id, пошти, імені акаунта, IP');
    $posOf = static function (array $view, string $n): ?int {
        foreach ($view['rows'] as $r) {
            if ($r['nickname'] === $n) {
                return $r['pos'];
            }
        }

        return null;
    };
    $p2 = $posOf($view, $nick('2'));
    $pdo->prepare('UPDATE bv_players SET show_in_leaderboard = 0 WHERE user_id = :u')->execute([':u' => $u['2']]);
    $v2 = bv_lb_view($pdo, 'all', null);
    check($posOf($v2, $nick('2')) === null && $posOf($v2, $nick('1')) === $p2, 'вимкнув показ — зник одразу, місця перенумеровано');
    bv_lb_admin_action($pdo, $u['6'], 'nick_reset', $u['1']);
    $newNick = bv_nick_state($pdo, $u['1'])['nickname'];
    $v3 = bv_lb_view($pdo, 'all', null);
    check($posOf($v3, $newNick) === $p2 && $posOf($v3, $nick('1')) === null, 'скинутий адміном псевдонім замінено одразу');

    $me = bv_lb_view($pdo, 'all', $u['5'])['me'];
    $s6 = $snap[$u['6']][1];
    check($me['state'] === 'in' && $me['in_top'] && $me['row']['nickname'] === $nick('5') && $me['gap'] === $s6 - 300 + 1,
        'гравець у топі: «це ви», до місця вище — ' . ($s6 - 300 + 1) . ' XP');
    $full = bv_lb_view($pdo, 'all', $u['3']);
    $p3 = $posOf($full, $nick('3'));
    $GLOBALS['bv_cfg_override'] = ['bugville_lb_top' => 2] + $baseCfg;
    $out = bv_lb_view($pdo, 'all', $u['3']);
    $GLOBALS['bv_cfg_override'] = $baseCfg;
    check(count($out['rows']) === 2 && $out['me']['state'] === 'in' && !$out['me']['in_top'] && $out['me']['row']['pos'] === $p3 && $out['me']['gap'] === 1,
        "гравець поза топом: окремий рядок, місце $p3 з урахуванням прихованих, до місця вище — 1 XP (рівні бали)");
    check(bv_lb_view($pdo, 'all', $ex['off'])['me']['state'] === 'off' && bv_lb_view($pdo, 'all', $ex['flagged'])['me']['state'] === 'paused'
        && bv_lb_view($pdo, 'all', $ex['nonick'])['me']['state'] === 'no_nick' && bv_lb_view($pdo, 'all', $ex['guest'])['me']['state'] === 'not_player'
        && bv_lb_view($pdo, 'all', $u['7'])['me']['state'] === 'no_score' && bv_lb_view($pdo, 'all', $ex['site'])['me']['state'] === 'paused'
        && bv_lb_view($pdo, 'all', null)['me'] === null, 'стани глядача: вимкнув, на розгляді, без псевдоніма, не гравець, без балів, гість');

    $vm = bv_lb_view($pdo, 'month', null);
    $ch = [];
    foreach ($vm['rows'] as $r) {
        $ch[$r['nickname']] = $r['change']['type'];
    }
    check(($ch[$nick('6')] ?? '') === 'same' && ($ch[$nick('5')] ?? '') === 'new' && ($ch[$nick('3')] ?? '') === 'down',
        'місяць: зміна місця порівняно з учора (—, новий, ▼)');
    $vw = bv_lb_view($pdo, 'week', null);
    check($vw['rows'] !== [] && array_unique(array_map(static fn($r) => $r['change']['type'], $vw['rows'])) === ['none'],
        'тиждень: учорашній знімок з іншого тижня не порівнюється («—»)');

    echo "Скарги, дії адміна, видалення\n";
    $ref6 = $snap[$u['6']][0];
    check(bv_lb_report($pdo, $u['5'], '2031-04-01', 'all', $ref6, 'rude')['ok'], 'скарга на псевдонім надіслана');
    check(bv_lb_report($pdo, $u['5'], '2031-04-01', 'all', $ref6, 'rude')['error'] === 'duplicate', 'повторна скарга — «уже є»');
    check(bv_lb_report($pdo, $u['6'], '2031-04-01', 'all', $ref6, 'rude')['error'] === 'self', 'на себе — не можна');
    check(bv_lb_report($pdo, $u['5'], '2031-04-01', 'all', $ref6, 'spam')['error'] === 'bad_request', 'невідома причина — відмова');
    $rid = (int) $pdo->query('SELECT MAX(id) FROM bv_nickname_reports WHERE reported_user_id = ' . $u['6'])->fetchColumn();
    bv_lb_admin_action($pdo, $u['5'], 'report_dismiss', 0, $rid);
    $st = $pdo->prepare("SELECT status FROM bv_nickname_reports WHERE id = :i");
    $st->execute([':i' => $rid]);
    $lg = $pdo->prepare("SELECT COUNT(*) FROM bv_admin_log WHERE action = 'report_dismiss' AND target_user_id = :u");
    $lg->execute([':u' => $u['6']]);
    check($st->fetchColumn() === 'dismissed' && (int) $lg->fetchColumn() === 1, 'адмін відхилив скаргу; дію записано в журнал');
    bv_lb_admin_action($pdo, $u['5'], 'hide', $u['4']);
    check(bv_lb_view($pdo, 'all', null)['rows'] !== [] && $posOf(bv_lb_view($pdo, 'all', null), $nick('4')) === null, 'прихований адміном зник одразу');
    bv_lb_report($pdo, $u['6'], '2031-04-01', 'all', $snap[$u['5']][0], 'other');
    $del = bv_delete_player_data($pdo, $u['5']);
    $left = $pdo->prepare('SELECT (SELECT COUNT(*) FROM bv_leaderboard_snapshots WHERE user_id = :u) + (SELECT COUNT(*) FROM bv_nickname_reports WHERE reported_user_id = :u2 OR reporter_id = :u3)');
    $left->execute([':u' => $u['5'], ':u2' => $u['5'], ':u3' => $u['5']]);
    check(($del['bv_leaderboard_snapshots'] ?? 0) > 0 && (int) $left->fetchColumn() === 0 && $posOf(bv_lb_view($pdo, 'all', null), $nick('5')) === null,
        'видалення гравця: прибрано зі знімків, скарг і з видачі одразу');

    echo "Очищення старих знімків\n";
    $pdo->prepare("INSERT INTO bv_leaderboard_snapshots (snap_date, period, rank_pos, user_id, nickname, score, rank_title, period_start)
                   VALUES ('2031-03-10', 'all', 1, :u, 'x', 1, 'x', '2000-01-01'), ('2031-03-25', 'all', 1, :u2, 'x', 1, 'x', '2000-01-01')")
        ->execute([':u' => $u['6'], ':u2' => $u['6']]);
    $purged = bv_lb_purge($pdo, '2031-04-01');
    $kept = (int) $pdo->query("SELECT COUNT(*) FROM bv_leaderboard_snapshots WHERE snap_date IN ('2031-03-10', '2031-03-25')")->fetchColumn();
    check($purged >= 1 && $kept === 1, 'знімки, старші за 14 днів, видалено; новіші лишилися');

    echo "Підозріла активність\n";
    $fast = $mk('fast', $nick('fast'));
    $fastOk = $mk('fastok', $nick('fok'), ['flag_reviewed_at' => bv_now()]);
    $insA = $pdo->prepare("INSERT INTO bv_attempts (token, user_id, mission_id, variant_key, kind, started_at, finished_at, score, stars, used, ip_hash)
                           VALUES (:t, :u, :m, 'k', 'mission', :s, :f, 100, :st, 1, :ip)");
    $att = static function (int $uid, int $m, int $dur, int $stars, ?string $ip, int $ago) use ($insA): void {
        $insA->execute([':t' => bv_new_token(), ':u' => $uid, ':m' => $m, ':s' => bv_now(-$ago), ':f' => bv_now(-$ago + $dur), ':st' => $stars, ':ip' => $ip]);
    };
    foreach ([$fast, $fastOk] as $uid) {
        for ($i = 0; $i < 5; $i++) {
            $att($uid, 101 + $i, 1, 3, null, 600 - $i * 10);
        }
    }
    $GLOBALS['bv_cfg_override'] = ['bugville_flag_fast_count' => 5, 'bugville_flag_fast_seconds' => 4] + $baseCfg;
    bv_lb_flag_suspicious($pdo);
    $fl = static function (int $uid) use ($pdo): array {
        $st = $pdo->prepare('SELECT flagged, flag_reason FROM bv_players WHERE user_id = :u');
        $st->execute([':u' => $uid]);

        return $st->fetch(PDO::FETCH_ASSOC) ?: ['flagged' => 0, 'flag_reason' => null];
    };
    check((int) $fl($fast)['flagged'] === 1 && str_contains((string) $fl($fast)['flag_reason'], 'швидкі'), 'надто швидкі проходи — позначено');
    check((int) $fl($fastOk)['flagged'] === 0, 'розглянутого адміном не позначає повторно');
    $ipA = hash('sha256', 'test-ip-a-' . $suffix);
    $ipB = hash('sha256', 'test-ip-b-' . $suffix);
    $same = [$mk('s1', $nick('s1')), $mk('s2', $nick('s2'))];
    $diff = $mk('s3', $nick('s3'));
    foreach ($same as $uid) {
        $att($uid, 101, 20, 3, $ipA, 900);
        $att($uid, 102, 31, 2, $ipA, 800);
    }
    $att($diff, 101, 50, 3, $ipA, 900);
    $att($diff, 102, 70, 3, $ipA, 800);
    $GLOBALS['bv_cfg_override'] = ['bugville_flag_same_seq_len' => 2, 'bugville_flag_same_seq_accounts' => 2] + $baseCfg;
    bv_lb_flag_suspicious($pdo);
    check((int) $fl($same[0])['flagged'] === 1 && (int) $fl($same[1])['flagged'] === 1 && (int) $fl($diff)['flagged'] === 0,
        'однакові послідовності з одного IP — позначено; інші проходи з того ж IP — ні');
    $many = [$mk('m1', $nick('m1')), $mk('m2', $nick('m2')), $mk('m3', $nick('m3'))];
    foreach ($many as $i => $uid) {
        $att($uid, 101, 30 + $i * 7, 3, $ipB, 500);
    }
    $GLOBALS['bv_cfg_override'] = ['bugville_flag_accounts_per_ip' => 3] + $baseCfg;
    bv_lb_flag_suspicious($pdo);
    check(array_sum(array_map(static fn($uid) => (int) $fl($uid)['flagged'], $many)) === 3, 'багато акаунтів з одного IP — позначено');
    $GLOBALS['bv_cfg_override'] = $baseCfg;
    check(!in_array($fast, array_column(bv_lb_compute($pdo, '2031-04-01')['all'], 'user_id'), true), 'позначені не потрапляють у рейтинг');
    bv_lb_admin_action($pdo, $u['6'], 'unflag', $fast);
    $f = $pdo->prepare('SELECT flagged, flag_reviewed_at FROM bv_players WHERE user_id = :u');
    $f->execute([':u' => $fast]);
    $fr = $f->fetch(PDO::FETCH_ASSOC);
    check((int) $fr['flagged'] === 0 && $fr['flag_reviewed_at'] !== null, 'адмін зняв позначку — гравець розглянутий');

    echo "cron: захист токеном\n";
    $php = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/../cron/bugville_leaderboard.php');
    exec($php . ' 2>&1', $o1, $c1);
    exec($php . ' --token=wrong-token-123456789 2>&1', $o2, $c2);
    check($c1 === 3 && $c2 === 3 && str_contains(implode("\n", $o1), 'відмова'), 'без токена й з неправильним — відмова (код 3)');
    $tok = (string) bv_cfg('bugville_cron_token');
    if (strlen($tok) >= 16) {
        exec($php . ' --token=' . escapeshellarg($tok) . ' 2>&1', $o3, $c3);
        check($c3 === 0 && str_contains(implode("\n", $o3), 'snapshot ' . bv_lb_today()), 'з правильним токеном — запуск (' . trim((string) end($o3)) . ')');
    }
} finally {
    $testDates();
    foreach ($users as $id) {
        bv_delete_player_data($pdo, $id);
        $pdo->prepare('DELETE FROM bv_admin_log WHERE target_user_id = :u OR admin_id = :u2')->execute([':u' => $id, ':u2' => $id]);
        $pdo->prepare('DELETE FROM users WHERE id = :u')->execute([':u' => $id]);
    }
    // Позначки, які тестові пороги могли поставити справжнім локальним гравцям, — повернути.
    $now = array_map('intval', $pdo->query('SELECT user_id FROM bv_players WHERE flagged = 1')->fetchAll(PDO::FETCH_COLUMN));
    foreach (array_diff($now, $flaggedBefore) as $id) {
        $pdo->prepare('UPDATE bv_players SET flagged = 0, flag_reason = NULL, flagged_at = NULL WHERE user_id = :u')->execute([':u' => $id]);
    }
    $pdo->prepare("DELETE FROM cron_runs WHERE job = 'bugville-leaderboard' AND started_at >= :t")->execute([':t' => $cronStart]);
    foreach (glob($cacheDir . '/*') ?: [] as $f) {
        @unlink($f);
    }
    @rmdir($cacheDir);
}
$ids = array_values($users);
$in = implode(',', array_fill(0, count($ids), '?'));
$st = $pdo->prepare("SELECT (SELECT COUNT(*) FROM users WHERE id IN ($in)) + (SELECT COUNT(*) FROM bv_players WHERE user_id IN ($in))
                     + (SELECT COUNT(*) FROM bv_xp_log WHERE user_id IN ($in)) + (SELECT COUNT(*) FROM bv_attempts WHERE user_id IN ($in))
                     + (SELECT COUNT(*) FROM bv_leaderboard_snapshots WHERE snap_date BETWEEN ? AND ?) + (SELECT COUNT(*) FROM bv_leaderboard_lock WHERE snap_date BETWEEN ? AND ?)");
$st->execute(array_merge($ids, $ids, $ids, $ids, [T_FROM, T_TO, T_FROM, T_TO]));
check((int) $st->fetchColumn() === 0, 'тестові дані видалено');

echo "\n" . ($total - $fails) . "/$total\n";
exit($fails === 0 ? 0 : 1);
