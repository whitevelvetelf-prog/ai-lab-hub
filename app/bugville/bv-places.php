<?php

declare(strict_types=1);

/**
 * Багвіль «30 місць» (public/bugville.php, public/bv-places-api.php): прогрес акаунта, зміни, перенесення прогресу гостя.
 * Таблиці — database/bugville_places.sql.
 *
 * Балам із браузера сервер не вірить: гра надсилає журнал зміни (місце, знайдено чи ні, золота, свято, слово), а бали,
 * рекорд, наклейки й слова рахує bvg_score() за тими самими правилами, що й end() у game.js. Час початку зміни — серверний.
 * XP гравця = XP старої гри (bv_xp_log, не змінюється) + bv_place_progress.xp.
 */

require_once __DIR__ . '/bv-player.php';
require_once __DIR__ . '/bv-progress.php';
require_once __DIR__ . '/bv-nickname.php';
require_once __DIR__ . '/bv-i18n.php';
require_once __DIR__ . '/bv-places-exam.php';

/** Місце → [спосіб гри, слово за знайдену поломку (лише odd)]. Має збігатися з places.js (tests/bugville-places-tests.php). */
const BVG_PLACES = [
    'home' => ['who'], 'wash' => ['brk'], 'fridge' => ['brk'], 'vac' => ['stop'], 'alarm' => ['rep'],
    'zoo' => ['odd', 'wrong'], 'vet' => ['odd', 'wrong'], 'feed' => ['stop'], 'aqua' => ['odd', 'visual'],
    'wheel' => ['stop'], 'cine' => ['odd', 'dup'], 'kara' => ['stop'], 'tir' => ['brk'], 'circ' => ['rep'],
    'space' => ['who'], 'sub' => ['stop'], 'pir' => ['rep'], 'time' => ['rep'], 'cast' => ['rep'],
    'pizza' => ['who'], 'cake' => ['odd', 'typo'], 'chef' => ['brk'],
    'light' => ['stop'], 'air' => ['who'], 'metro' => ['stop'], 'wthr' => ['odd', 'wrong'],
    'chat' => ['who'], 'navi' => ['rep'], 'foto' => ['odd', 'visual'], 'shop' => ['brk'],
];
const BVG_WORDS = ['wrong', 'typo', 'dup', 'visual', 'state', 'func', 'inter', 'double', 'minus', 'limit', 'empty', 'order', 'steps', 'pass'];
const BVG_SEEN = ['hi', 'how-odd', 'how-stop', 'how-who', 'how-brk', 'how-rep', 'ev-dark', 'ev-frost', 'ev-fest', 'ev-swap', 'ev-gold'];
const BVG_PREFS = ['aud', 'mus', 'calm', 'quiet'];

/** Межі; власниця може змінити їх у config/bugville.local.php ключами 'bugville_places_<назва>'. */
const BVG_LIMITS = [
    'min_task_ms' => 1500,        // найшвидше завдання в середньому (після кожного гра й так тримає вікно 1,1 с)
    'max_tasks' => 4000,          // завдань у зміні
    'shift_ttl_hours' => 72,      // скільки приймаємо зміну після початку (не було звʼязку)
    'max_parallel' => 4,          // інших змін, що йшли одночасно
    'starts_per_min' => 12,
    'saves_per_min' => 60,
    'imports_per_day' => 20,
    'import_max_xp' => 20000,     // стільки XP гостя може перейти в один акаунт за весь час
];

function bvg_limit(string $k): int
{
    return (int) (bv_cfg('bugville_places_' . $k) ?? BVG_LIMITS[$k]);
}

/** Слово, яке гра може дати за перемогу: перевірка за способом гри. */
function bvg_word_ok(string $place, string $word, bool $fine, int $d): bool
{
    [$how, $own] = BVG_PLACES[$place] + [1 => ''];
    if ($fine) {
        return $word === 'pass' && in_array($how, ['odd', 'stop', 'who'], true);
    }

    return match ($how) {
        'odd' => $word === $own,
        'stop' => $word === 'state',
        'who' => $word === 'func' || ($word === 'inter' && $d >= 2),
        'brk' => in_array($word, ['double', 'minus', 'limit', 'empty', 'order'], true),
        default => $word === 'steps',
    };
}

/**
 * Рахує зміну з журналу. Запис: «місце:прапорці[:слово]»; прапорці по порядку: w — перемога, n — усе справне,
 * g — золота, f — свято. @return array{score,tasks,found,mist,fix,gold,words}|null  null — неможливий журнал
 */
function bvg_score(array $log, bool $strict = true): ?array
{
    if (!array_is_list($log) || count($log) > bvg_limit('max_tasks')) {
        return null;
    }
    $r = ['score' => 0, 'tasks' => count($log), 'found' => 0, 'mist' => 0, 'fix' => [], 'gold' => [], 'words' => []];
    $row = $golds = $fests = $fines = 0;
    $prev = null;
    $same = $mixed = false;
    foreach ($log as $i => $e) {
        if (!is_string($e) || preg_match('/^([a-z]{3,6}):(w?)(n?)(g?)(f?)(?::([a-z]{3,6}))?$/D', $e, $m, PREG_UNMATCHED_AS_NULL) !== 1
            || !isset(BVG_PLACES[$m[1]]) || $r['mist'] >= 3) {
            return null;
        }
        [, $p, $win, $fine, $gold, $fest] = array_map('strval', $m);
        $word = $m[6] ?? null;
        $d = min(8, intdiv($i, 2));
        if (($gold !== '' && $fine !== '') || ($fest !== '' && $i === 0) || ($fine !== '' && !in_array(BVG_PLACES[$p][0], ['odd', 'stop', 'who'], true))) {
            return null;
        }
        if ($prev !== null) {   // або все одне місце, або щоразу інше місце й інший спосіб гри
            $p === $prev ? $same = true : $mixed = true;
            if (($same && $mixed) || ($p !== $prev && BVG_PLACES[$p][0] === BVG_PLACES[$prev][0])) {
                return null;
            }
        }
        $prev = $p;
        $golds += $gold !== '' ? 1 : 0;
        $fests += $fest !== '' ? 1 : 0;
        $fines += $fine !== '' ? 1 : 0;
        if ($win === '') {
            if ($word !== null) {
                return null;
            }
            $row = 0;
            $r['mist']++;
            continue;
        }
        if ($word === null || !bvg_word_ok($p, $word, $fine !== '', $d)) {
            return null;
        }
        $row++;
        $r['score'] += (10 + $d * 2 + min(20, $row * 2)) * ($gold !== '' ? 3 : 1) * ($fest !== '' ? 2 : 1);
        $r['words'][$word] = 1;
        if ($fine === '') {
            $r['found']++;
            $r['fix'][$p] = ($r['fix'][$p] ?? 0) + 1;
            if ($gold !== '') {
                $r['gold'][$p] = 1;
            }
        }
    }
    // Золота випадає в ~9 % завдань, свято — в ~17 %, «усе справне» — до 17 %: значно більше чесно не буває.
    $n = count($log);
    if ($strict && ($golds > 4 + (int) ceil($n * .25) || $fests > 4 + (int) ceil($n * .4) || $fines > 5 + (int) ceil($n * .5))) {
        return null;
    }

    return $r;
}

/** @return array<string,int> лише відомі ключі з додатними цілими */
function bvg_map(mixed $v, array $keys, int $max = 1): array
{
    $v = is_string($v) ? json_decode($v, true) : $v;
    $out = [];
    foreach (is_array($v) ? $v : [] as $k => $n) {
        if (in_array((string) $k, $keys, true) && (is_int($n) || $n === true) && (int) $n > 0) {
            $out[(string) $k] = min($max, (int) $n);
        }
    }

    return $out;
}

/** Налаштування з браузера: лише булеві ключі + лічильник фактів. */
function bvg_prefs(mixed $v): array
{
    $v = is_string($v) ? json_decode($v, true) : $v;
    $out = [];
    foreach (BVG_PREFS as $k) {
        if (is_array($v) && is_bool($v[$k] ?? null)) {
            $out[$k] = $v[$k];
        }
    }
    if (is_array($v) && is_int($v['fact'] ?? null) && $v['fact'] >= 0) {
        $out['fact'] = min(100000, $v['fact']);
    }

    return $out;
}

/** Таблиці гри створено (database/bugville_places.sql). Інакше гра працює, але лише як для гостя. */
function bvg_ready(PDO $pdo): bool
{
    try {
        $pdo->query('SELECT 1 FROM bv_place_progress LIMIT 0');
        $pdo->query('SELECT 1 FROM bv_place_shifts LIMIT 0');
        $pdo->query('SELECT 1 FROM bv_place_imports LIMIT 0');

        return true;
    } catch (Throwable) {
        return false;
    }
}

/** Рядок прогресу під замком (лише в транзакції). */
function bvg_lock_progress(PDO $pdo, int $uid): array
{
    $pdo->prepare('INSERT IGNORE INTO bv_place_progress (user_id, created_at, updated_at) VALUES (:u, :t, :t2)')
        ->execute([':u' => $uid, ':t' => bv_now(), ':t2' => bv_now()]);
    $st = $pdo->prepare('SELECT * FROM bv_place_progress WHERE user_id = :u FOR UPDATE');
    $st->execute([':u' => $uid]);

    return (array) $st->fetch(PDO::FETCH_ASSOC);
}

/** Додає приріст (xp, best, fix, gold, words, seen, prefs) до рядка прогресу. */
function bvg_add(PDO $pdo, int $uid, array $row, array $d): void
{
    $places = array_keys(BVG_PLACES);
    $fix = bvg_map($row['fix_json'], $places, PHP_INT_MAX);
    foreach ($d['fix'] ?? [] as $p => $n) {
        $fix[$p] = ($fix[$p] ?? 0) + $n;
    }
    $j = static fn(array $a): string => (string) json_encode((object) $a);
    $pdo->prepare('UPDATE bv_place_progress SET xp = :xp, best = :b, fix_json = :f, gold_json = :g, words_json = :w, seen_json = :s,
                   prefs_json = :p, updated_at = :t WHERE user_id = :u')->execute([
        ':xp' => min(4000000000, (int) $row['xp'] + (int) ($d['xp'] ?? 0)),
        ':b' => max((int) $row['best'], (int) ($d['best'] ?? 0)),
        ':f' => $j($fix),
        ':g' => $j(bvg_map($row['gold_json'], $places) + ($d['gold'] ?? [])),
        ':w' => $j(bvg_map($row['words_json'], BVG_WORDS) + ($d['words'] ?? [])),
        ':s' => $j(bvg_map($row['seen_json'], BVG_SEEN) + ($d['seen'] ?? [])),
        ':p' => $j(($d['prefs'] ?? []) + bvg_prefs($row['prefs_json'])),
        ':t' => bv_now(), ':u' => $uid,
    ]);
}

/** Прогрес для гри: S у game.js. old — бали й звання зі старої гри (null — їх не було). */
function bvg_state(PDO $pdo, int $uid): array
{
    $st = $pdo->prepare('SELECT * FROM bv_place_progress WHERE user_id = :u');
    $st->execute([':u' => $uid]);
    $r = $st->fetch(PDO::FETCH_ASSOC) ?: ['xp' => 0, 'best' => 0, 'fix_json' => '', 'gold_json' => '', 'words_json' => '', 'seen_json' => '', 'prefs_json' => ''];
    $oldXp = bv_totals($pdo, $uid)['xp'];
    $old = null;
    if ($oldXp > 0) {
        $title = (string) bv_rank_for(bv_ranks($pdo), $oldXp)['rank']['title'];
        $old = ['xp' => $oldXp, 'rank' => [$title, bv_tr_many([$title], 'en')[$title] ?? $title]];
    }
    $places = array_keys(BVG_PLACES);
    $nick = bv_nick_state($pdo, $uid);

    return ['xp' => $oldXp + (int) $r['xp'], 'best' => (int) $r['best'],
        'fix' => (object) bvg_map($r['fix_json'], $places, PHP_INT_MAX), 'gold' => (object) bvg_map($r['gold_json'], $places),
        'words' => (object) bvg_map($r['words_json'], BVG_WORDS), 'seen' => (object) bvg_map($r['seen_json'], BVG_SEEN),
        'prefs' => (object) bvg_prefs($r['prefs_json']), 'old' => $old, 'nick' => $nick['nickname'] ?? null,
        'exam' => bvx_state($pdo, $uid)];
}

function bvg_shift_start(PDO $pdo, int $uid): string
{
    $token = bv_new_token();
    $pdo->prepare('INSERT INTO bv_place_shifts (token, user_id, started_at) VALUES (:t, :u, :s)')
        ->execute([':t' => $token, ':u' => $uid, ':s' => bv_now()]);

    return $token;
}

/**
 * Зберегти зміну: проміжно ($done = false) або завершити. Журнал лише росте; зараховується тільки новий його кінець,
 * тож повторне надсилання балів не додає.
 * @return array{ok:bool, error?:string, wait?:int, duplicate?:bool, score?:int}  error: bad_log | not_found | expired | too_fast | parallel | conflict
 */
function bvg_shift_save(PDO $pdo, int $uid, string $token, array $log, bool $done): array
{
    $all = bvg_score($log);
    if ($all === null) {
        return ['ok' => false, 'error' => 'bad_log'];
    }
    $pdo->beginTransaction();
    try {
        $r = bvg_shift_save_tx($pdo, $uid, $token, $log, $done, $all);
        $r['ok'] ? $pdo->commit() : $pdo->rollBack();

        return $r;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function bvg_shift_save_tx(PDO $pdo, int $uid, string $token, array $log, bool $done, array $all): array
{
    $st = $pdo->prepare('SELECT * FROM bv_place_shifts WHERE token = :t AND user_id = :u FOR UPDATE');
    $st->execute([':t' => $token, ':u' => $uid]);
    $s = $st->fetch(PDO::FETCH_ASSOC);
    if ($s === false) {
        return ['ok' => false, 'error' => 'not_found'];
    }
    $had = (int) $s['tasks'];
    $n = $all['tasks'];
    if ((int) $s['done'] === 1 || (!$done && $n <= $had)) {
        return ['ok' => true, 'duplicate' => true, 'score' => (int) $s['score']];
    }
    $hash = static fn(array $l): string => hash('sha256', implode(',', $l));
    if ($n < $had || ($had > 0 && !hash_equals((string) $s['log_hash'], $hash(array_slice($log, 0, $had))))) {
        return ['ok' => false, 'error' => 'conflict'];
    }
    $elapsed = time() - (int) strtotime($s['started_at'] . ' UTC');
    if ($elapsed > bvg_limit('shift_ttl_hours') * 3600) {
        return ['ok' => false, 'error' => 'expired'];
    }
    $need = (int) ceil(($n - 1) * bvg_limit('min_task_ms') / 1000);
    if ($elapsed < $need) {   // звʼязок міг зʼявитися посеред зміни — гра повторить через wait секунд
        return ['ok' => false, 'error' => 'too_fast', 'wait' => $need - $elapsed];
    }
    $st = $pdo->prepare('SELECT COUNT(*) FROM bv_place_shifts WHERE user_id = :u AND id <> :id AND tasks > 0 AND saved_at > :s');
    $st->execute([':u' => $uid, ':id' => (int) $s['id'], ':s' => $s['started_at']]);
    if ((int) $st->fetchColumn() >= bvg_limit('max_parallel')) {
        return ['ok' => false, 'error' => 'parallel'];
    }
    // Приріст = уся зміна − уже зарахований початок.
    $was = bvg_score(array_slice($log, 0, $had), false) ?? ['score' => 0, 'fix' => []];
    $fix = [];
    foreach ($all['fix'] as $p => $c) {
        if ($c > ($was['fix'][$p] ?? 0)) {
            $fix[$p] = $c - ($was['fix'][$p] ?? 0);
        }
    }
    bvg_add($pdo, $uid, bvg_lock_progress($pdo, $uid), ['xp' => $all['score'] - $was['score'], 'best' => $all['score'],
        'fix' => $fix, 'gold' => $all['gold'], 'words' => $all['words']]);
    $pdo->prepare('UPDATE bv_place_shifts SET score = :sc, tasks = :n, found = :f, done = :d, log_hash = :h, saved_at = :t, finished_at = :e WHERE id = :id')
        ->execute([':sc' => $all['score'], ':n' => $n, ':f' => $all['found'], ':d' => $done ? 1 : 0, ':h' => $hash($log), ':t' => bv_now(),
            ':e' => $done ? bv_now() : null, ':id' => (int) $s['id']]);

    return ['ok' => true, 'score' => $all['score']];
}

/** Налаштування й переглянуті вікна (балів не торкається). */
function bvg_save_prefs(PDO $pdo, int $uid, mixed $prefs, mixed $seen): void
{
    $pdo->beginTransaction();
    try {
        bvg_add($pdo, $uid, bvg_lock_progress($pdo, $uid), ['prefs' => bvg_prefs($prefs), 'seen' => bvg_map($seen, BVG_SEEN)]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Перенести прогрес гостя (localStorage) в акаунт: один гостьовий ключ — один раз на всі акаунти (UNIQUE guest_hash).
 * Часу гостьових змін сервер не бачив, тож вони дають XP, рекорд, наклейки й слова, але не бали рейтингу.
 * Суми мають бути можливими: за N знайдених поломок — від 12·N до 90·(1,5·N + 10) XP.
 * @return array{ok:bool, error?:string, duplicate?:bool, xp?:int}  error: bad_request | impossible | limit
 */
function bvg_import(PDO $pdo, int $uid, array $g): array
{
    $gid = $g['gid'] ?? null;
    if (!is_string($gid) || preg_match('/^[0-9a-f]{32}$/D', $gid) !== 1 || !is_int($g['xp'] ?? null) || !is_int($g['best'] ?? null)) {
        return ['ok' => false, 'error' => 'bad_request'];
    }
    foreach (['fix', 'gold', 'words', 'seen'] as $k) {
        if (!is_array($g[$k] ?? [])) {
            return ['ok' => false, 'error' => 'bad_request'];
        }
    }
    $places = array_keys(BVG_PLACES);
    $fix = bvg_map($g['fix'] ?? [], $places, 100000);
    $gold = bvg_map($g['gold'] ?? [], $places);
    $n = array_sum($fix);
    $xp = $g['xp'];
    if ($xp < 12 * $n || $xp > 90 * (1.5 * $n + 10) || $g['best'] < 0 || $g['best'] > $xp || array_diff_key($gold, $fix) !== []) {
        return ['ok' => false, 'error' => 'impossible'];
    }
    $pdo->beginTransaction();
    try {
        $row = bvg_lock_progress($pdo, $uid);
        $hash = hash('sha256', 'bvg|' . $gid);
        $st = $pdo->prepare('SELECT 1 FROM bv_place_imports WHERE guest_hash = :h');
        $st->execute([':h' => $hash]);
        if ($st->fetchColumn() !== false) {
            $pdo->rollBack();

            return ['ok' => true, 'duplicate' => true, 'xp' => 0];
        }
        $st = $pdo->prepare('SELECT COALESCE(SUM(xp), 0), COALESCE(SUM(created_at > :d), 0) FROM bv_place_imports WHERE user_id = :u');
        $st->execute([':d' => bv_now(-86400), ':u' => $uid]);
        [$sum, $today] = array_map('intval', $st->fetch(PDO::FETCH_NUM));
        if ($today >= bvg_limit('imports_per_day')) {
            $pdo->rollBack();

            return ['ok' => false, 'error' => 'limit'];
        }
        $xp = max(0, min($xp, bvg_limit('import_max_xp') - $sum));
        $st = $pdo->prepare('INSERT IGNORE INTO bv_place_imports (guest_hash, user_id, xp, created_at) VALUES (:h, :u, :x, :t)');
        $st->execute([':h' => $hash, ':u' => $uid, ':x' => $xp, ':t' => bv_now()]);
        if ($st->rowCount() !== 1) {   // той самий прогрес щойно забрав інший запит
            $pdo->rollBack();

            return ['ok' => true, 'duplicate' => true, 'xp' => 0];
        }
        bvg_add($pdo, $uid, $row, ['xp' => $xp, 'best' => $g['best'], 'fix' => $fix, 'gold' => $gold, 'words' => bvg_map($g['words'] ?? [], BVG_WORDS),
            'seen' => bvg_map($g['seen'] ?? [], BVG_SEEN), 'prefs' => bvg_prefs($row['prefs_json']) + bvg_prefs($g)]);
        $pdo->commit();

        return ['ok' => true, 'xp' => $xp];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
