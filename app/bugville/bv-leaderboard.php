<?php

declare(strict_types=1);

/**
 * Багвіль — загальний рейтинг гравців (міграція № 42).
 *
 * Хто в рейтингу: лише акаунти 16+ (bv_players.age_confirmed_at) з обраним псевдонімом, які не вимкнули «Показувати мене»,
 * не приховані, не заблоковані адміном, не позначені як підозрілі (flagged) і не заблоковані на сайті (users.blocked_at);
 * акаунт має існувати. Гості не беруть участі. Гравці з 0 балів за період у таблицю не потрапляють.
 *
 * Бали рахує лише сервер із bv_xp_log (журнал, який веде сервер): «за весь час» — увесь XP, «тиждень» / «місяць» — XP,
 * зароблений у період. Нова гра «30 місць»: бали кожної завершеної зміни (bv_place_shifts, done = 1) — без денної межі,
 * бо їх рахує й перевіряє сервер за часом зміни (bv-places.php). Межа на добу (Europe/Kyiv) — bugville_daily_xp_cap: XP понад неї того дня не рахується.
 * Рівні бали: вище той, хто раніше набрав свої бали (reached_at), далі — менший user_id; однакових місць немає.
 *
 * Знімок: раз на добу (cron/bugville_leaderboard.php о 00:05 Europe/Kyiv; запасний варіант — перший перегляд дня)
 * рахується повний рейтинг і зберігається в bv_leaderboard_snapshots. Знімок дня D відображає стан на кінець D−1
 * (усе, що зароблено до 00:00 D за Києвом): так результат не залежить від того, о котрій годині його порахували, а
 * в понеділок видно підсумок минулого тижня. Тиждень і місяць — ті, що містять день D−1.
 * Рядок-замок bv_leaderboard_lock: перерахунок дня робить лише той, хто перший вставив рядок (PRIMARY KEY snap_date).
 *
 * Сторінка читає знімок (кеш у storage/cache/bugville), а живим станом фільтрує: вимкнений, прихований, заблокований чи
 * видалений гравець зникає з видачі одразу, місця нумеруються наново; псевдонім береться поточний (скинутий адміном
 * образливий псевдонім зникає одразу). У HTML і API немає user_id, пошти, імені акаунта, IP, віку.
 */

require_once __DIR__ . '/bv-config.php';
require_once __DIR__ . '/bv-progress.php';
require_once __DIR__ . '/bv-nickname.php';

const BV_LB_PERIODS = ['week' => 'Тиждень', 'month' => 'Місяць', 'all' => 'За весь час'];
const BV_LB_REPORT_REASONS = ['rude' => 'Образливий або грубий', 'personal' => 'Схоже на справжнє імʼя чи контакти', 'other' => 'Інше'];
/** Через скільки хвилин незавершений перерахунок (впав посередині) можна перехопити. */
const BV_LB_STALE_LOCK_MIN = 10;

function bv_lb_top(): int
{
    return max(1, min(200, (int) (bv_cfg('bugville_lb_top') ?: 50)));
}

function bv_lb_tz(): DateTimeZone
{
    return bv_day_tz();
}

/** Дата знімка «сьогодні» за Києвом; тести підміняють через $GLOBALS['bv_lb_today']. */
function bv_lb_today(): string
{
    return (string) ($GLOBALS['bv_lb_today'] ?? (new DateTimeImmutable('now', bv_lb_tz()))->format('Y-m-d'));
}

/** Північ дня $day за Києвом → час UTC 'Y-m-d H:i:s' (з урахуванням літнього часу). */
function bv_lb_midnight_utc(string $day): string
{
    return (new DateTimeImmutable($day . ' 00:00:00', bv_lb_tz()))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
}

/**
 * Межі періодів для знімка дня $snapDate: as_of = $snapDate − 1 день; cutoff — північ $snapDate (UTC), не включно.
 * @return array{as_of:string, cutoff:string, periods:array<string, array{start:string, from:?string}>}
 */
function bv_lb_bounds(string $snapDate): array
{
    $d = new DateTimeImmutable($snapDate . ' 12:00:00', bv_lb_tz());
    $asOf = $d->modify('-1 day');
    $weekStart = $asOf->modify('-' . ((int) $asOf->format('N') - 1) . ' days')->format('Y-m-d');
    $monthStart = $asOf->format('Y-m-01');

    return [
        'as_of' => $asOf->format('Y-m-d'),
        'cutoff' => bv_lb_midnight_utc($snapDate),
        'periods' => [
            'all' => ['start' => '2000-01-01', 'from' => null],
            'week' => ['start' => $weekStart, 'from' => bv_lb_midnight_utc($weekStart)],
            'month' => ['start' => $monthStart, 'from' => bv_lb_midnight_utc($monthStart)],
        ],
    ];
}

/** Умова «гравця можна показувати» (аліаси p = bv_players, u = users). */
function bv_lb_eligible_sql(): string
{
    return 'p.age_confirmed_at IS NOT NULL AND p.nickname IS NOT NULL AND p.show_in_leaderboard = 1 AND p.hidden_by_admin = 0
            AND p.blocked_by_admin = 0 AND p.flagged = 0 AND u.blocked_at IS NULL';
}

// ---------- Підозріла активність -----------------------------------------------------------------------------------

/**
 * Позначає підозрілих (flagged = 1, flag_reason) — до розгляду адміном вони не потрапляють у рейтинг.
 * Кого адмін уже розглянув (flag_reviewed_at), автоматично не позначаємо. @return int скільки позначено зараз
 */
function bv_lb_flag_suspicious(PDO $pdo, ?string $nowUtc = null): int
{
    $now = new DateTimeImmutable($nowUtc ?? bv_now(), new DateTimeZone('UTC'));
    $d14 = $now->modify('-14 days')->format('Y-m-d H:i:s');
    $d7 = $now->modify('-7 days')->format('Y-m-d H:i:s');
    $reasons = [];
    $add = static function (int $uid, string $why) use (&$reasons): void {
        if (!isset($reasons[$uid])) {
            $reasons[$uid] = $why;
        }
    };

    // 1) Надто швидкі проходи.
    $fastSec = max(1, (int) (bv_cfg('bugville_flag_fast_seconds') ?? 4));
    $fastCnt = max(1, (int) (bv_cfg('bugville_flag_fast_count') ?? 5));
    $st = $pdo->prepare("SELECT user_id, COUNT(*) c FROM bv_attempts
                         WHERE user_id IS NOT NULL AND kind IN ('mission', 'daily') AND finished_at IS NOT NULL AND stars > 0
                           AND started_at >= :d AND TIMESTAMPDIFF(SECOND, started_at, finished_at) < :s
                         GROUP BY user_id HAVING c >= :n");
    $st->execute([':d' => $d14, ':s' => $fastSec, ':n' => $fastCnt]);
    foreach ($st->fetchAll(PDO::FETCH_NUM) as [$uid, $c]) {
        $add((int) $uid, 'швидкі проходи: ' . (int) $c . ' місій швидше ніж за ' . $fastSec . ' с за 14 днів');
    }

    // 2) Багато акаунтів з одного IP за 7 днів.
    $perIp = max(2, (int) (bv_cfg('bugville_flag_accounts_per_ip') ?? 12));
    $st = $pdo->prepare('SELECT ip_hash, COUNT(DISTINCT user_id) c FROM bv_attempts
                         WHERE ip_hash IS NOT NULL AND user_id IS NOT NULL AND started_at >= :d GROUP BY ip_hash HAVING c >= :n');
    $st->execute([':d' => $d7, ':n' => $perIp]);
    $ips = $st->fetchAll(PDO::FETCH_KEY_PAIR);
    if ($ips !== []) {
        $in = implode(',', array_fill(0, count($ips), '?'));
        $st = $pdo->prepare("SELECT DISTINCT user_id, ip_hash FROM bv_attempts WHERE user_id IS NOT NULL AND started_at >= ? AND ip_hash IN ($in)");
        $st->execute(array_merge([$d7], array_keys($ips)));
        foreach ($st->fetchAll(PDO::FETCH_NUM) as [$uid, $ip]) {
            $add((int) $uid, 'багато акаунтів з одного IP: ' . (int) $ips[$ip] . ' за 7 днів');
        }
    }

    // 3) Однакові послідовності (місія, зірки, тривалість до 2 с) у кількох акаунтів з одного IP.
    $len = max(2, (int) (bv_cfg('bugville_flag_same_seq_len') ?? 6));
    $need = max(2, (int) (bv_cfg('bugville_flag_same_seq_accounts') ?? 3));
    $st = $pdo->prepare('SELECT ip_hash FROM bv_attempts WHERE ip_hash IS NOT NULL AND user_id IS NOT NULL AND started_at >= :d
                         GROUP BY ip_hash HAVING COUNT(DISTINCT user_id) >= :n');
    $st->execute([':d' => $d7, ':n' => $need]);
    $shared = $st->fetchAll(PDO::FETCH_COLUMN);
    if ($shared !== []) {
        $in = implode(',', array_fill(0, count($shared), '?'));
        $st = $pdo->prepare("SELECT ip_hash, user_id, mission_id, stars, TIMESTAMPDIFF(SECOND, started_at, finished_at) dur FROM bv_attempts
                             WHERE user_id IS NOT NULL AND finished_at IS NOT NULL AND stars > 0 AND started_at >= ? AND ip_hash IN ($in)
                             ORDER BY ip_hash, user_id, started_at, id");
        $st->execute(array_merge([$d7], $shared));
        $seq = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $k = $r['ip_hash'] . '|' . $r['user_id'];
            if (count($seq[$k] ?? []) < $len) {
                $seq[$k][] = $r['mission_id'] . ':' . $r['stars'] . ':' . intdiv(max(0, (int) $r['dur']), 2);
            }
        }
        $groups = [];
        foreach ($seq as $k => $items) {
            if (count($items) === $len) {
                [$ip, $uid] = explode('|', $k);
                $groups[$ip . '|' . implode(',', $items)][] = (int) $uid;
            }
        }
        foreach ($groups as $uids) {
            $uids = array_values(array_unique($uids));
            if (count($uids) >= $need) {
                foreach ($uids as $uid) {
                    $add($uid, 'однакові проходи в ' . count($uids) . ' акаунтів з одного IP');
                }
            }
        }
    }

    $n = 0;
    $upd = $pdo->prepare('UPDATE bv_players SET flagged = 1, flag_reason = :r, flagged_at = :t
                          WHERE user_id = :u AND flagged = 0 AND flag_reviewed_at IS NULL');
    foreach ($reasons as $uid => $why) {
        $upd->execute([':r' => mb_substr($why, 0, 160), ':t' => bv_now(), ':u' => $uid]);
        $n += $upd->rowCount();
    }

    return $n;
}

// ---------- Розрахунок ----------------------------------------------------------------------------------------------

/**
 * Повний рейтинг для знімка дня $snapDate (без запису). @return array<string, list<array>> period → рядки за місцем
 */
function bv_lb_compute(PDO $pdo, string $snapDate, string $lang = 'uk'): array
{
    $b = bv_lb_bounds($snapDate);
    $cap = (int) (bv_cfg('bugville_daily_xp_cap') ?? 0);   // 0 — без межі

    $st = $pdo->query('SELECT p.user_id, p.nickname FROM bv_players p JOIN users u ON u.id = p.user_id WHERE ' . bv_lb_eligible_sql());
    $players = array_map('strval', $st->fetchAll(PDO::FETCH_KEY_PAIR) ?: []);
    $empty = ['all' => [], 'week' => [], 'month' => []];
    if ($players === []) {
        return $empty;
    }

    $score = ['all' => [], 'week' => [], 'month' => []];
    $reached = ['all' => [], 'week' => [], 'month' => []];
    $totalXp = [];
    $used = [];        // [uid][день] => XP, уже зарахований у бали того дня
    $dayOf = [];       // кеш: година UTC → день за Києвом
    $tz = bv_lb_tz();
    $utc = new DateTimeZone('UTC');
    $old = 'SELECT user_id, xp, created_at, id, 0 AS shift FROM bv_xp_log WHERE xp > 0 AND created_at < :c';
    try {
        $st = $pdo->prepare("SELECT * FROM ($old UNION ALL SELECT user_id, score, finished_at, id, 1 FROM bv_place_shifts
                             WHERE done = 1 AND score > 0 AND finished_at < :c2) x ORDER BY user_id, created_at, shift, id");
        $st->execute([':c' => $b['cutoff'], ':c2' => $b['cutoff']]);
    } catch (PDOException $e) {
        if ((string) $e->getCode() !== '42S02') {
            throw $e;
        }
        $st = $pdo->prepare($old . ' ORDER BY user_id, created_at, id');   // database/bugville_places.sql ще не виконано
        $st->execute([':c' => $b['cutoff']]);
    }
    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
        $uid = (int) $r['user_id'];
        if (!isset($players[$uid])) {
            continue;
        }
        $at = (string) $r['created_at'];
        $xp = (int) $r['xp'];
        $isShift = (int) $r['shift'] === 1;
        if (!$isShift) {
            $totalXp[$uid] = ($totalXp[$uid] ?? 0) + $xp;   // звання старої гри — лише за її XP
        }
        $hour = substr($at, 0, 13);
        $day = $dayOf[$hour] ??= (new DateTimeImmutable($hour . ':00:00', $utc))->setTimezone($tz)->format('Y-m-d');
        $got = $cap > 0 && !$isShift ? max(0, min($xp, $cap - ($used[$uid][$day] ?? 0))) : $xp;
        if ($got <= 0) {
            continue;
        }
        if (!$isShift) {
            $used[$uid][$day] = ($used[$uid][$day] ?? 0) + $got;
        }
        foreach ($b['periods'] as $p => $def) {
            if ($def['from'] === null || $at >= $def['from']) {
                $score[$p][$uid] = ($score[$p][$uid] ?? 0) + $got;
                $reached[$p][$uid] = $at;
            }
        }
    }

    $badges = [];
    try {
        $badges = array_map('intval', $pdo->query('SELECT user_id, COUNT(*) FROM bv_user_badges GROUP BY user_id')->fetchAll(PDO::FETCH_KEY_PAIR) ?: []);
    } catch (Throwable) {
    }
    $ranks = bv_ranks($pdo, $lang);

    $out = $empty;
    foreach ($score as $p => $list) {
        $uids = array_keys($list);
        usort($uids, static fn(int $a, int $c): int => [$list[$c], $reached[$p][$a], $a] <=> [$list[$a], $reached[$p][$c], $c]);
        foreach ($uids as $i => $uid) {
            $rk = bv_rank_for($ranks, $totalXp[$uid] ?? 0)['rank'];
            $out[$p][] = ['rank_pos' => $i + 1, 'user_id' => $uid, 'nickname' => $players[$uid], 'score' => $list[$uid],
                'rank_key' => $rk['key'], 'rank_title' => $rk['title'], 'badges_count' => $badges[$uid] ?? 0,
                'period_start' => $b['periods'][$p]['start'], 'reached_at' => $reached[$p][$uid]];
        }
    }

    return $out;
}

/**
 * Захопити замок дня. @return 'own' (рахуємо ми) | 'done' (уже пораховано) | 'busy' (рахує інший)
 */
function bv_lb_lock(PDO $pdo, string $snapDate, string $source, bool $force = false): string
{
    try {
        $pdo->prepare('INSERT INTO bv_leaderboard_lock (snap_date, locked_at, source) VALUES (:d, :t, :s)')
            ->execute([':d' => $snapDate, ':t' => bv_now(), ':s' => $source]);

        return 'own';
    } catch (PDOException $e) {
        if ((string) $e->getCode() !== '23000') {
            throw $e;
        }
    }
    $st = $pdo->prepare('SELECT locked_at, finished_at FROM bv_leaderboard_lock WHERE snap_date = :d');
    $st->execute([':d' => $snapDate]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if ($row === false) {
        return 'busy';
    }
    if ($row['finished_at'] !== null && !$force) {
        return 'done';
    }
    if ($row['finished_at'] === null && (string) $row['locked_at'] > bv_now(-60 * BV_LB_STALE_LOCK_MIN)) {
        return 'busy';
    }
    // Перехоплення завислого (або примусовий перерахунок): атомарно, лише якщо рядок не змінився з моменту читання.
    $upd = $pdo->prepare('UPDATE bv_leaderboard_lock SET locked_at = :t, finished_at = NULL, source = :s
                          WHERE snap_date = :d AND locked_at = :old AND ' . ($row['finished_at'] === null ? 'finished_at IS NULL' : 'finished_at = :f'));
    $upd->execute([':t' => bv_now(), ':s' => $source, ':d' => $snapDate, ':old' => $row['locked_at']]
        + ($row['finished_at'] === null ? [] : [':f' => $row['finished_at']]));

    return $upd->rowCount() === 1 ? 'own' : 'busy';
}

/**
 * Перерахувати й зберегти знімок дня (один на добу). $source: 'cron' | 'web'.
 * @return array{status:string, rows?:int, flagged?:int, purged?:int}  status: built | done | busy
 */
function bv_lb_build(PDO $pdo, ?string $snapDate = null, string $source = 'cron', bool $force = false): array
{
    $snapDate ??= bv_lb_today();
    $lock = bv_lb_lock($pdo, $snapDate, $source, $force);
    if ($lock !== 'own') {
        return ['status' => $lock];
    }
    try {
        $flagged = bv_lb_flag_suspicious($pdo);
        $data = bv_lb_compute($pdo, $snapDate);
        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM bv_leaderboard_snapshots WHERE snap_date = :d')->execute([':d' => $snapDate]);
        $rows = 0;
        foreach ($data as $period => $list) {
            foreach (array_chunk($list, 200) as $chunk) {
                $vals = [];
                $args = [];
                foreach ($chunk as $r) {
                    $vals[] = '(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
                    array_push($args, $snapDate, $period, $r['rank_pos'], $r['user_id'], $r['nickname'], $r['score'], $r['rank_key'],
                        mb_substr($r['rank_title'], 0, 80), min(65535, $r['badges_count']), $r['period_start'], $r['reached_at']);
                }
                $pdo->prepare('INSERT INTO bv_leaderboard_snapshots (snap_date, period, rank_pos, user_id, nickname, score, rank_key, rank_title,
                               badges_count, period_start, reached_at) VALUES ' . implode(',', $vals))->execute($args);
                $rows += count($chunk);
            }
        }
        $pdo->prepare('UPDATE bv_leaderboard_lock SET finished_at = :t, rows_count = :n WHERE snap_date = :d')
            ->execute([':t' => bv_now(), ':n' => $rows, ':d' => $snapDate]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        // Відпустити замок, щоб наступний запуск міг спробувати знову.
        try {
            $pdo->prepare('UPDATE bv_leaderboard_lock SET locked_at = :t WHERE snap_date = :d AND finished_at IS NULL')
                ->execute([':t' => '2000-01-01 00:00:00', ':d' => $snapDate]);
        } catch (Throwable) {
        }
        throw $e;
    }
    $purged = bv_lb_purge($pdo, $snapDate);
    bv_lb_cache_clear();

    return ['status' => 'built', 'rows' => $rows, 'flagged' => $flagged, 'purged' => $purged];
}

/** Видалити знімки, старші за bugville_lb_keep_days днів (лише з bv_leaderboard_snapshots, за датою). */
function bv_lb_purge(PDO $pdo, string $snapDate): int
{
    $keep = max(2, (int) (bv_cfg('bugville_lb_keep_days') ?: 14));
    $before = (new DateTimeImmutable($snapDate))->modify('-' . $keep . ' days')->format('Y-m-d');
    // Тести рахують знімки на далеких датах; нижня межа не дає їм зачепити справжні знімки локальної бази.
    $from = (string) ($GLOBALS['bv_lb_purge_from'] ?? '0000-01-01');
    $st = $pdo->prepare('DELETE FROM bv_leaderboard_snapshots WHERE snap_date < :d AND snap_date >= :f');
    $st->execute([':d' => $before, ':f' => $from]);

    return $st->rowCount();
}

/** Запасний варіант для сторінки: знімка за сьогодні немає — перший запит дня рахує (із замком). Помилки не ламають сторінку. */
function bv_lb_ensure_today(PDO $pdo): void
{
    try {
        $st = $pdo->prepare('SELECT finished_at FROM bv_leaderboard_lock WHERE snap_date = :d');
        $st->execute([':d' => bv_lb_today()]);
        $f = $st->fetchColumn();
        if ($f === false || $f === null) {
            bv_lb_build($pdo, bv_lb_today(), 'web');
        }
    } catch (Throwable $e) {
        error_log('[bugville] leaderboard build: ' . get_class($e) . ' ' . $e->getMessage());
    }
}

// ---------- Кеш знімка -----------------------------------------------------------------------------------------------

function bv_lb_cache_dir(): string
{
    return (string) ($GLOBALS['bv_lb_cache_dir'] ?? dirname(__DIR__, 2) . '/storage/cache/bugville');
}

function bv_lb_cache_clear(): void
{
    foreach (glob(bv_lb_cache_dir() . '/lb-*.json') ?: [] as $f) {
        @unlink($f);
    }
}

/** Верх знімка (top + запас на приховані) з файлового кешу; ключ — дата, період і час завершення перерахунку. */
function bv_lb_snapshot_top(PDO $pdo, string $snapDate, string $period, string $finishedAt): array
{
    $limit = bv_lb_top() + 50;
    $file = bv_lb_cache_dir() . '/lb-' . $snapDate . '-' . $period . '-' . substr(hash('sha256', $finishedAt . '|' . $limit), 0, 12) . '.json';
    if (is_file($file)) {
        $data = json_decode((string) @file_get_contents($file), true);
        if (is_array($data)) {
            return $data;
        }
    }
    $st = $pdo->prepare('SELECT rank_pos, user_id, nickname, score, rank_key, rank_title, badges_count, period_start
                         FROM bv_leaderboard_snapshots WHERE snap_date = :d AND period = :p ORDER BY rank_pos LIMIT ' . $limit);
    $st->execute([':d' => $snapDate, ':p' => $period]);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    if (!is_dir(dirname($file))) {
        @mkdir(dirname($file), 0775, true);
    }
    @file_put_contents($file, json_encode($rows, JSON_UNESCAPED_UNICODE), LOCK_EX);

    return $rows;
}

// ---------- Видача для сторінки й API --------------------------------------------------------------------------------

/** Останній завершений знімок: ['snap_date', 'finished_at'] або null. */
function bv_lb_latest(PDO $pdo): ?array
{
    try {
        $r = $pdo->query('SELECT snap_date, finished_at FROM bv_leaderboard_lock WHERE finished_at IS NOT NULL ORDER BY snap_date DESC LIMIT 1')
            ->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable) {
        return null;
    }

    return $r === false ? null : ['snap_date' => (string) $r['snap_date'], 'finished_at' => (string) $r['finished_at']];
}

/** Живий стан гравців: user_id → поточний псевдонім, лише ті, кого зараз можна показувати. */
function bv_lb_live(PDO $pdo, array $uids): array
{
    $uids = array_values(array_unique(array_map('intval', $uids)));
    if ($uids === []) {
        return [];
    }
    $in = implode(',', array_fill(0, count($uids), '?'));
    $st = $pdo->prepare("SELECT p.user_id, p.nickname FROM bv_players p JOIN users u ON u.id = p.user_id
                         WHERE p.user_id IN ($in) AND " . bv_lb_eligible_sql());
    $st->execute($uids);

    return array_map('strval', $st->fetchAll(PDO::FETCH_KEY_PAIR) ?: []);
}

/** Попередній знімок того самого періоду (для «зміни місця»): дата або null. */
function bv_lb_prev_date(PDO $pdo, string $snapDate, string $period, string $periodStart): ?string
{
    $st = $pdo->prepare('SELECT MAX(snap_date) FROM bv_leaderboard_snapshots WHERE snap_date < :d AND period = :p AND period_start = :s');
    $st->execute([':d' => $snapDate, ':p' => $period, ':s' => $periodStart]);
    $d = $st->fetchColumn();

    return $d !== false && $d !== null ? (string) $d : null;
}

/** Зміна місця: ['type' => up|down|same|new|none, 'n' => int]. */
function bv_lb_change(?int $prevPos, int $pos, bool $hasPrev): array
{
    if (!$hasPrev) {
        return ['type' => 'none', 'n' => 0];
    }
    if ($prevPos === null) {
        return ['type' => 'new', 'n' => 0];
    }
    $d = $prevPos - $pos;

    return ['type' => $d > 0 ? 'up' : ($d < 0 ? 'down' : 'same'), 'n' => abs($d)];
}

/**
 * Дані таблиці для показу. $viewerId — акаунт, що дивиться (для рядка «Ваше місце»), або null (гість).
 * Рядки без user_id: pos, nickname, score, rank_title, badges, change, ref (позиція в знімку — для скарги).
 * me: null (гість) або ['state' => in|no_nick|off|paused|no_score|not_player, + рядок і 'gap' до місця вище].
 */
function bv_lb_view(PDO $pdo, string $period, ?int $viewerId, string $lang = 'uk'): array
{
    $period = isset(BV_LB_PERIODS[$period]) ? $period : 'week';
    $latest = bv_lb_latest($pdo);
    $view = ['period' => $period, 'snap_date' => null, 'updated_at' => null, 'period_start' => null, 'as_of' => null, 'rows' => [], 'me' => null];
    if ($latest !== null) {
        $snap = $latest['snap_date'];
        $b = bv_lb_bounds($snap);
        $view['snap_date'] = $snap;
        $view['updated_at'] = $latest['finished_at'];
        $view['as_of'] = $b['as_of'];
        $view['period_start'] = $b['periods'][$period]['start'];
        $top = bv_lb_snapshot_top($pdo, $snap, $period, $latest['finished_at']);
        $live = bv_lb_live($pdo, array_column($top, 'user_id'));
        $ranks = [];
        foreach (bv_ranks($pdo, $lang) as $r) {
            $ranks[$r['key']] = $r['title'];
        }
        $prevDate = bv_lb_prev_date($pdo, $snap, $period, (string) $view['period_start']);
        $prevPos = [];
        if ($prevDate !== null && $top !== []) {
            $ids = array_map('intval', array_column($top, 'user_id'));
            $in = implode(',', array_fill(0, count($ids), '?'));
            $st = $pdo->prepare("SELECT user_id, rank_pos FROM bv_leaderboard_snapshots WHERE snap_date = ? AND period = ? AND user_id IN ($in)");
            $st->execute(array_merge([$prevDate, $period], $ids));
            $prevPos = array_map('intval', $st->fetchAll(PDO::FETCH_KEY_PAIR) ?: []);
        }
        $pos = 0;
        $byUser = [];
        foreach ($top as $r) {
            $uid = (int) $r['user_id'];
            if (!isset($live[$uid])) {
                continue;
            }
            if (++$pos > bv_lb_top()) {
                break;
            }
            $row = ['pos' => $pos, 'nickname' => $live[$uid], 'score' => (int) $r['score'],
                'rank_title' => $ranks[(string) $r['rank_key']] ?? (string) $r['rank_title'], 'badges' => (int) $r['badges_count'],
                'change' => bv_lb_change($prevPos[$uid] ?? null, (int) $r['rank_pos'], $prevDate !== null), 'ref' => (int) $r['rank_pos']];
            $view['rows'][] = $row;
            $byUser[$uid] = count($view['rows']) - 1;
        }
        if ($viewerId !== null) {
            $view['me'] = bv_lb_me($pdo, $viewerId, $snap, $period, $byUser, $view['rows'], $prevDate, $ranks);
        }
    } elseif ($viewerId !== null) {
        $view['me'] = bv_lb_me_state($pdo, $viewerId) ?? ['state' => 'no_score'];
    }

    return $view;
}

/** Стан глядача, якщо його рядка не може бути в таблиці; null — може бути. */
function bv_lb_me_state(PDO $pdo, int $viewerId): ?array
{
    $s = bv_nick_state($pdo, $viewerId);
    if ($s === null) {
        return ['state' => 'not_player'];
    }
    if ($s['nickname'] === null) {
        return ['state' => 'no_nick'];
    }
    if (!$s['visible']) {
        return ['state' => 'off', 'nickname' => $s['nickname']];
    }
    if ($s['hidden'] || $s['blocked'] || $s['flagged']) {
        return ['state' => 'paused', 'nickname' => $s['nickname']];
    }
    try {
        $st = $pdo->prepare('SELECT blocked_at FROM users WHERE id = :u');
        $st->execute([':u' => $viewerId]);
        if ((string) $st->fetchColumn() !== '') {
            return ['state' => 'paused', 'nickname' => $s['nickname']];
        }
    } catch (Throwable) {
    }

    return null;
}

function bv_lb_me(PDO $pdo, int $viewerId, string $snap, string $period, array $byUser, array $rows, ?string $prevDate, array $ranks): array
{
    $state = bv_lb_me_state($pdo, $viewerId);
    if ($state !== null) {
        return $state;
    }
    if (isset($byUser[$viewerId])) {
        $row = $rows[$byUser[$viewerId]];
        $gap = $row['pos'] > 1 ? max(1, $rows[$byUser[$viewerId] - 1]['score'] - $row['score'] + 1) : 0;

        return ['state' => 'in', 'in_top' => true, 'row' => $row, 'gap' => $gap];
    }
    $st = $pdo->prepare('SELECT rank_pos, score, rank_key, rank_title, badges_count FROM bv_leaderboard_snapshots
                         WHERE snap_date = :d AND period = :p AND user_id = :u');
    $st->execute([':d' => $snap, ':p' => $period, ':u' => $viewerId]);
    $mine = $st->fetch(PDO::FETCH_ASSOC);
    $nick = bv_nick_state($pdo, $viewerId)['nickname'] ?? '';
    if ($mine === false) {
        return ['state' => 'no_score', 'nickname' => $nick];
    }
    $rp = (int) $mine['rank_pos'];
    // Скільки гравців вище зараз не показуються (вимкнули, приховані, видалені) — місце нумерується наново.
    $st = $pdo->prepare('SELECT COUNT(*) FROM bv_leaderboard_snapshots s LEFT JOIN bv_players p ON p.user_id = s.user_id
                         LEFT JOIN users u ON u.id = s.user_id
                         WHERE s.snap_date = :d AND s.period = :p AND s.rank_pos < :r
                           AND (p.user_id IS NULL OR u.id IS NULL OR NOT (' . bv_lb_eligible_sql() . '))');
    $st->execute([':d' => $snap, ':p' => $period, ':r' => $rp]);
    $pos = $rp - (int) $st->fetchColumn();
    // Бали найближчого показаного гравця вище.
    $st = $pdo->prepare('SELECT s.score FROM bv_leaderboard_snapshots s JOIN bv_players p ON p.user_id = s.user_id JOIN users u ON u.id = s.user_id
                         WHERE s.snap_date = :d AND s.period = :p AND s.rank_pos < :r AND ' . bv_lb_eligible_sql() . '
                         ORDER BY s.rank_pos DESC LIMIT 1');
    $st->execute([':d' => $snap, ':p' => $period, ':r' => $rp]);
    $above = $st->fetchColumn();
    $prev = null;
    if ($prevDate !== null) {
        $st = $pdo->prepare('SELECT rank_pos FROM bv_leaderboard_snapshots WHERE snap_date = :d AND period = :p AND user_id = :u');
        $st->execute([':d' => $prevDate, ':p' => $period, ':u' => $viewerId]);
        $pp = $st->fetchColumn();
        $prev = $pp !== false ? (int) $pp : null;
    }
    $row = ['pos' => $pos, 'nickname' => $nick, 'score' => (int) $mine['score'],
        'rank_title' => $ranks[(string) $mine['rank_key']] ?? (string) $mine['rank_title'], 'badges' => (int) $mine['badges_count'],
        'change' => bv_lb_change($prev, $rp, $prevDate !== null), 'ref' => $rp];

    return ['state' => 'in', 'in_top' => false, 'row' => $row,
        'gap' => $above !== false && $pos > 1 ? max(1, (int) $above - (int) $mine['score'] + 1) : 0];
}

/** Ліміт переглядів сторінки рейтингу з одного IP (лише якщо задано сіль IP). */
function bv_lb_view_rate_ok(PDO $pdo, string $ip): bool
{
    $h = bv_ip_hash($ip);
    if ($h === null) {
        return true;
    }
    require_once __DIR__ . '/bv-attempts.php';

    return bv_rate_hit($pdo, 'bv_lb_view', $h, (int) (bv_cfg('bugville_lb_views_per_min_ip') ?? 120));
}

// ---------- Скарги й дії адміна --------------------------------------------------------------------------------------

/**
 * Скарга на псевдонім з рядка таблиці (знімок $snapDate, період, позиція в знімку). Лише акаунт сайту.
 * @return array{ok:bool, error?:string}  error: bad_request | not_found | self | duplicate | limit
 */
function bv_lb_report(PDO $pdo, int $reporterId, string $snapDate, string $period, int $ref, string $reason): array
{
    if (!isset(BV_LB_PERIODS[$period]) || !isset(BV_LB_REPORT_REASONS[$reason]) || $ref < 1
        || preg_match('/^\d{4}-\d{2}-\d{2}$/', $snapDate) !== 1) {
        return ['ok' => false, 'error' => 'bad_request'];
    }
    $st = $pdo->prepare('SELECT user_id FROM bv_leaderboard_snapshots WHERE snap_date = :d AND period = :p AND rank_pos = :r');
    $st->execute([':d' => $snapDate, ':p' => $period, ':r' => $ref]);
    $target = $st->fetchColumn();
    if ($target === false) {
        return ['ok' => false, 'error' => 'not_found'];
    }
    $target = (int) $target;
    if ($target === $reporterId) {
        return ['ok' => false, 'error' => 'self'];
    }
    $live = bv_lb_live($pdo, [$target]);
    if (!isset($live[$target])) {
        return ['ok' => false, 'error' => 'not_found'];
    }
    $st = $pdo->prepare("SELECT COUNT(*) FROM bv_nickname_reports WHERE reporter_id = :r AND reported_user_id = :t AND status = 'open'");
    $st->execute([':r' => $reporterId, ':t' => $target]);
    if ((int) $st->fetchColumn() > 0) {
        return ['ok' => false, 'error' => 'duplicate'];
    }
    $st = $pdo->prepare('SELECT COUNT(*) FROM bv_nickname_reports WHERE reporter_id = :r AND created_at >= :d');
    $st->execute([':r' => $reporterId, ':d' => bv_now(-86400)]);
    if ((int) $st->fetchColumn() >= max(1, (int) (bv_cfg('bugville_lb_reports_per_day') ?? 10))) {
        return ['ok' => false, 'error' => 'limit'];
    }
    $pdo->prepare("INSERT INTO bv_nickname_reports (reported_user_id, reporter_id, nickname, reason, status, created_at)
                   VALUES (:t, :r, :n, :why, 'open', :c)")
        ->execute([':t' => $target, ':r' => $reporterId, ':n' => mb_substr($live[$target], 0, 20), ':why' => $reason, ':c' => bv_now()]);

    return ['ok' => true];
}

const BV_LB_ADMIN_ACTIONS = ['nick_reset', 'hide', 'unhide', 'block', 'unblock', 'unflag', 'report_dismiss'];

/**
 * Дія адміна над гравцем (або скаргою) + запис у bv_admin_log. $reportId — скарга, з якої зроблено дію (позначиться
 * розглянутою). @return array{ok:bool, error?:string, nickname?:string}
 */
function bv_lb_admin_action(PDO $pdo, int $adminId, string $action, int $userId, ?int $reportId = null): array
{
    if (!in_array($action, BV_LB_ADMIN_ACTIONS, true) || ($userId <= 0 && $action !== 'report_dismiss')) {
        return ['ok' => false, 'error' => 'bad_request'];
    }
    $details = null;
    $res = ['ok' => true];
    $pdo->beginTransaction();
    try {
        if ($action === 'report_dismiss') {
            if ($reportId === null) {
                throw new InvalidArgumentException('report required');
            }
            $st = $pdo->prepare('SELECT reported_user_id FROM bv_nickname_reports WHERE id = :id');
            $st->execute([':id' => $reportId]);
            $userId = (int) $st->fetchColumn();
            $pdo->prepare("UPDATE bv_nickname_reports SET status = 'dismissed', handled_by = :a, handled_at = :t WHERE id = :id AND status = 'open'")
                ->execute([':a' => $adminId, ':t' => bv_now(), ':id' => $reportId]);
            $details = 'скаргу №' . $reportId . ' відхилено';
        } else {
            $st = $pdo->prepare('SELECT nickname FROM bv_players WHERE user_id = :u FOR UPDATE');
            $st->execute([':u' => $userId]);
            $old = $st->fetchColumn();
            if ($old === false) {
                $pdo->rollBack();

                return ['ok' => false, 'error' => 'not_found'];
            }
            switch ($action) {
                case 'nick_reset':
                    [$nick, $norm] = bv_nick_template($pdo);
                    $pdo->prepare('UPDATE bv_players SET nickname = :n, nickname_norm = :nn, nickname_changed_at = NULL WHERE user_id = :u')
                        ->execute([':n' => $nick, ':nn' => $norm, ':u' => $userId]);
                    $details = 'було «' . mb_substr((string) $old, 0, 20) . '» → «' . $nick . '»';
                    $res['nickname'] = $nick;
                    break;
                case 'hide':
                case 'unhide':
                    $pdo->prepare('UPDATE bv_players SET hidden_by_admin = :v WHERE user_id = :u')->execute([':v' => $action === 'hide' ? 1 : 0, ':u' => $userId]);
                    break;
                case 'block':
                case 'unblock':
                    $pdo->prepare('UPDATE bv_players SET blocked_by_admin = :v WHERE user_id = :u')->execute([':v' => $action === 'block' ? 1 : 0, ':u' => $userId]);
                    break;
                case 'unflag':
                    $pdo->prepare('UPDATE bv_players SET flagged = 0, flag_reviewed_at = :t WHERE user_id = :u')->execute([':t' => bv_now(), ':u' => $userId]);
                    break;
            }
            if ($reportId !== null) {
                $pdo->prepare("UPDATE bv_nickname_reports SET status = 'done', handled_by = :a, handled_at = :t WHERE id = :id AND status = 'open'")
                    ->execute([':a' => $adminId, ':t' => bv_now(), ':id' => $reportId]);
                $details = trim(($details ?? '') . ' (скарга №' . $reportId . ')');
            }
        }
        $pdo->prepare('INSERT INTO bv_admin_log (admin_id, action, target_user_id, details, created_at) VALUES (:a, :ac, :u, :d, :t)')
            ->execute([':a' => $adminId, ':ac' => $action, ':u' => $userId > 0 ? $userId : null, ':d' => $details !== null ? mb_substr($details, 0, 255) : null,
                ':t' => bv_now()]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    return $res;
}

/** Дата й час для «Оновлено: …» (Київ). */
function bv_lb_fmt_time(?string $utc): string
{
    if ($utc === null || $utc === '') {
        return '—';
    }

    return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone(bv_lb_tz())->format('d.m.Y, H:i');
}

/** Підпис періоду: «Тиждень 24–30 листопада», «Листопад 2026», «За весь час». */
function bv_lb_period_label(string $period, ?string $start, ?string $asOf): string
{
    $months = ['', 'січня', 'лютого', 'березня', 'квітня', 'травня', 'червня', 'липня', 'серпня', 'вересня', 'жовтня', 'листопада', 'грудня'];
    $monthsNom = ['', 'Січень', 'Лютий', 'Березень', 'Квітень', 'Травень', 'Червень', 'Липень', 'Серпень', 'Вересень', 'Жовтень', 'Листопад', 'Грудень'];
    if ($start === null || $asOf === null || $period === 'all') {
        return 'За весь час';
    }
    $s = new DateTimeImmutable($start);
    if ($period === 'month') {
        return $monthsNom[(int) $s->format('n')] . ' ' . $s->format('Y');
    }
    $e = $s->modify('+6 days');

    return 'Тиждень ' . $s->format('j') . ((int) $s->format('n') !== (int) $e->format('n') ? ' ' . $months[(int) $s->format('n')] : '')
        . '–' . $e->format('j') . ' ' . $months[(int) $e->format('n')];
}
