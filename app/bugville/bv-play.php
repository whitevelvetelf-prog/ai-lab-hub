<?php

declare(strict_types=1);

/**
 * Багвіль — «Апарати» з базою: спроби (bv_runs, міграція № 46), стан рівнів кампанії, бали в bv_xp_log, гостьовий прогрес.
 *
 * Захист від накрутки:
 *   * клієнт надсилає лише відповідь на крок (усе гаразд / поломка, де, який вид) — поломки, правильні відповіді й бали
 *     сервер бере зі сценарію, який будує сам від seed (seed у браузер не потрапляє);
 *   * відповідь приймається лише на поточний крок і не раніше ніж через play_min_step_ms після його показу;
 *   * спроба коротша за play_min_run_seconds або понад play_rated_per_hour за годину — зберігається, але без балів;
 *   * ліміти стартів і відповідей на хвилину (mp_rate_limits, bv_rate_hit()).
 * Бали: рядок у bv_xp_log (source 'machine', attempt_id = BVP_XP_ATTEMPT_BASE + id спроби — не перетинається з
 * bv_attempts.id), тож звання, значки, серії й щоденний рейтинг працюють як для місій. Гість бачить «заробив(ла) б»;
 * після входу (16+) його завершені спроби цього сеансу зараховуються акаунту (bvp_credit_guest) у межах лімітів.
 * Стан рівня рахується з bv_runs, рядки лише додаються: пройдений рівень не закривається повтором чи невдачею.
 */

require_once __DIR__ . '/bv-play-engine.php';
require_once __DIR__ . '/bv-player.php';
require_once __DIR__ . '/bv-progress.php';

/** attempt_id у bv_xp_log для спроб на апаратах: 3 000 000 000 + bv_runs.id (bv_attempts.id так далеко не доходить). */
const BVP_XP_ATTEMPT_BASE = 3000000000;
/** mission_id у bv_xp_log: кампанія 8000 + рівень, вільна гра 8100, марафон 8200 (поза світом місій і іспитами 9000+). */
const BVP_MISSION_CAMPAIGN = 8000;
const BVP_MISSION_FREE = 8100;
const BVP_MISSION_MARATHON = 8200;

// ---------- Власник ----------------------------------------------------------------------------------------------

/** Хеш гостя цієї сесії (той самий ключ, що й для місій). */
function bvp_guest_hash(array $ctx): ?string
{
    return bv_session_hash($ctx['guest_key'] ?? ($_SESSION['bv_guest']['key'] ?? null));
}

/** WHERE для спроб власника: акаунт — user_id, гість — session_hash без user_id. @return array{0:string,1:array} */
function bvp_owner_sql(array $ctx, string $alias = ''): array
{
    $a = $alias !== '' ? $alias . '.' : '';
    if ($ctx['user_id'] !== null) {
        return ["{$a}user_id = :own", [':own' => (int) $ctx['user_id']]];
    }

    return ["{$a}user_id IS NULL AND {$a}session_hash = :own", [':own' => (string) (bvp_guest_hash($ctx) ?? '-')]];
}

function bvp_who_key(array $ctx): string
{
    return $ctx['user_id'] !== null ? 'u:' . $ctx['user_id'] : 'g:' . (string) bvp_guest_hash($ctx);
}

// ---------- Стан рівнів ------------------------------------------------------------------------------------------

/**
 * Рівні кампанії для гравця: id => ['machine', 'tier', 'state' => locked|unlocked|completed, 'completed_first_at',
 * 'best_score', 'attempts_count', 'passes', 'last_attempt_at']. Рівень 1 завжди відкритий; рівень N відкривається, коли
 * рівень N−1 пройдено хоч раз. Повтори й невдалі спроби стан не змінюють (рахуються лише лічильники).
 */
function bvp_levels_state(PDO $pdo, array $ctx): array
{
    [$w, $p] = bvp_owner_sql($ctx);
    $rows = [];
    try {
        $st = $pdo->prepare("SELECT level_id, COUNT(*) attempts, SUM(passed) passes, MIN(CASE WHEN passed = 1 THEN finished_at END) first_at,
                                    MAX(score) best, MAX(finished_at) last_at
                             FROM bv_runs WHERE {$w} AND mode = 'campaign' AND status = 'done' GROUP BY level_id");
        $st->execute($p);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $rows[(int) $r['level_id']] = $r;
        }
    } catch (Throwable $e) {
        error_log('[bugville] play levels: ' . get_class($e));
    }
    $out = [];
    $prevDone = true;
    foreach (bvp_campaign() as $id => $lv) {
        $r = $rows[$id] ?? null;
        $passes = (int) ($r['passes'] ?? 0);
        $state = $passes > 0 ? 'completed' : ($prevDone ? 'unlocked' : 'locked');
        $out[$id] = $lv + ['id' => $id, 'state' => $state, 'completed_first_at' => $r['first_at'] ?? null, 'best_score' => (int) ($r['best'] ?? 0),
            'attempts_count' => (int) ($r['attempts'] ?? 0), 'passes' => $passes, 'last_attempt_at' => $r['last_at'] ?? null];
        $prevDone = $state === 'completed';
    }

    return $out;
}

/** Складності, відкриті гравцеві: Junior — завжди; Middle / Senior — коли в кампанії відкрито перший рівень цієї складності. */
function bvp_tiers_open(array $levels): array
{
    $out = [];
    foreach (BVP_TIERS as $t) {
        $first = bvp_tier_first_level($t);
        $out[$t] = $t === 'junior' || ($first !== null && ($levels[$first]['state'] ?? 'locked') !== 'locked');
    }

    return $out;
}

// ---------- Сценарій спроби (кампанія / вільна гра — один; марафон — по раундах) ----------------------------------

/** Сценарій поточного раунду. Марафон: апарат раунду — від seed і номера раунду. */
function bvp_round_sc(array $run, array $state, string $lang): ?array
{
    if ($run['mode'] !== 'marathon') {
        return bvp_generate((string) $run['machine_id'], (string) $run['tier'], (string) $run['seed'], $lang);
    }
    $r = (int) ($state['r'] ?? 0);

    return bvp_generate(bvp_marathon_machine((string) $run['seed'], (string) $run['tier'], $r), (string) $run['tier'], $run['seed'] . '|' . $r, $lang);
}

/** Апарат раунду марафону: випадковий, але не той самий, що в попередньому раунді. */
function bvp_marathon_machine(string $seed, string $tier, int $round): string
{
    $list = bvp_machines_for($tier);
    $prev = null;
    $pick = $list[0];
    for ($r = 0; $r <= $round; $r++) {
        $rng = new BvRng('bvp-mar|' . $seed . '|' . $r);
        $cand = count($list) > 1 ? array_values(array_filter($list, static fn($m) => $m !== $prev)) : $list;
        $pick = $rng->pick($cand);
        $prev = $pick;
    }

    return $pick;
}

function bvp_initial_state(string $mode): array
{
    return ['i' => 0, 'r' => 0, 'shown' => microtime(true), 'pts' => 0, 'found' => 0, 'fa' => 0, 'missed' => 0, 'wrong_el' => 0, 'ok' => 0,
        'bugs' => 0, 'sb' => 0, 'streak' => 0, 'best' => 0, 'lives' => $mode === 'marathon' ? bvp_cfg_int('play_marathon_lives') : null,
        'n' => 0, 'terms' => [], 'log' => [], 'last' => null, 'machines' => []];
}

// ---------- Старт ------------------------------------------------------------------------------------------------

/**
 * Нова спроба. $o: mode (campaign|free|marathon), level (кампанія), machine ('' / 'random' — випадковий), tier.
 * @return array{ok:bool, error?:string, token?:string, view?:array}
 */
function bvp_start(PDO $pdo, array $ctx, array $o): array
{
    $mode = (string) ($o['mode'] ?? '');
    if (!in_array($mode, BVP_MODES, true)) {
        return ['ok' => false, 'error' => 'bad_request'];
    }
    if (!bv_rate_hit($pdo, 'bvp_start', bvp_who_key($ctx), bvp_cfg_int('play_starts_per_min'))) {
        return ['ok' => false, 'error' => 'rate_limited'];
    }
    $levels = bvp_levels_state($pdo, $ctx);
    $levelId = null;
    $seed = bin2hex(random_bytes(8));
    if ($mode === 'campaign') {
        $levelId = (int) ($o['level'] ?? 0);
        $lv = $levels[$levelId] ?? null;
        if ($lv === null) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        if ($lv['state'] === 'locked') {
            return ['ok' => false, 'error' => 'locked'];
        }
        $machine = $lv['machine'];
        $tier = $lv['tier'];
    } else {
        $tier = (string) ($o['tier'] ?? 'junior');
        if (!in_array($tier, BVP_TIERS, true)) {
            return ['ok' => false, 'error' => 'bad_request'];
        }
        if (!(bvp_tiers_open($levels)[$tier] ?? false)) {
            return ['ok' => false, 'error' => 'locked'];
        }
        $avail = bvp_machines_for($tier);
        $machine = (string) ($o['machine'] ?? '');
        if ($mode === 'marathon') {
            $machine = bvp_marathon_machine($seed, $tier, 0);
        } elseif ($machine === '' || $machine === 'random') {
            $machine = (new BvRng('bvp-pick|' . $seed))->pick($avail);
        } elseif (!in_array($machine, $avail, true)) {
            return ['ok' => false, 'error' => 'not_found'];
        }
    }
    $lang = bvp_lang((string) $ctx['lang']);
    $sc = $mode === 'marathon' ? bvp_generate($machine, $tier, $seed . '|0', $lang) : bvp_generate($machine, $tier, $seed, $lang);
    if ($sc === null) {
        return ['ok' => false, 'error' => 'not_found'];
    }
    $state = bvp_initial_state($mode);
    $state['bugs'] = count($sc['bugs']);
    $state['machines'] = [$machine];
    $token = bv_new_token();
    try {
        $pdo->prepare('INSERT INTO bv_runs (token, user_id, session_hash, mode, level_id, machine_id, tier, seed, variant_key, lang, state_json,
                           status, bugs_total, ip_hash, created_at)
                       VALUES (:t, :u, :s, :m, :l, :mc, :tier, :seed, :vk, :lang, :st, \'active\', :bt, :ip, :at)')
            ->execute([':t' => $token, ':u' => $ctx['user_id'], ':s' => $ctx['user_id'] === null ? bvp_guest_hash($ctx) : null, ':m' => $mode,
                ':l' => $levelId, ':mc' => $machine, ':tier' => $tier, ':seed' => $seed, ':vk' => $mode === 'marathon' ? '' : $sc['fp'], ':lang' => $lang,
                ':st' => json_encode($state), ':bt' => count($sc['bugs']), ':ip' => bv_ip_hash((string) ($ctx['ip'] ?? '')), ':at' => bv_now()]);
    } catch (PDOException $e) {
        error_log('[bugville] play start (migration 46?): ' . $e->getCode());

        return ['ok' => false, 'error' => 'unavailable'];
    }
    if ($ctx['user_id'] === null) {
        bv_guest_key();   // ключ гостя закріплено в сесії (на ньому тримається гостьовий прогрес)
    }
    $run = bvp_load_row($pdo, $token);

    return ['ok' => true, 'token' => $token, 'view' => bvp_view_of($run, $state, $lang)];
}

// ---------- Завантаження й вигляд --------------------------------------------------------------------------------

function bvp_load_row(PDO $pdo, string $token): ?array
{
    if (preg_match('/^[A-Za-z0-9_-]{43}$/', $token) !== 1) {
        return null;
    }
    $st = $pdo->prepare('SELECT * FROM bv_runs WHERE token = :t');
    $st->execute([':t' => $token]);

    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** Спроба за токеном із перевіркою власника (гостьову, почату до входу, може продовжити той самий сеанс). */
function bvp_load(PDO $pdo, string $token, array $ctx): array
{
    $run = bvp_load_row($pdo, $token);
    if ($run === null) {
        return [null, 'not_found'];
    }
    $mine = $run['user_id'] !== null ? ($ctx['user_id'] !== null && (int) $run['user_id'] === (int) $ctx['user_id'])
        : ($run['session_hash'] !== null && hash_equals((string) $run['session_hash'], (string) (bvp_guest_hash($ctx) ?? '')));

    return $mine ? [$run, null] : [null, 'not_found'];
}

/** Те, що бачить браузер: шапка апарата, поточний крок, лічильники; після відповіді — розбір; наприкінці — підсумок. */
function bvp_view_of(array $run, array $state, string $lang, ?array $summary = null): array
{
    $sc = bvp_round_sc($run, $state, $lang);
    $v = ['mode' => $run['mode'], 'level' => $run['level_id'] !== null ? (int) $run['level_id'] : null, 'tier' => $run['tier'],
        'status' => $run['status'], 'head' => $sc !== null ? bvp_public_head($sc) : null,
        'counters' => ['found' => (int) $state['found'], 'false' => (int) $state['fa'], 'missed' => (int) $state['missed'] + (int) $state['wrong_el'],
            'streak' => (int) $state['streak'], 'best' => (int) $state['best'], 'lives' => $state['lives'], 'mult' => bvp_mult((int) $state['streak']),
            'points' => (int) $state['pts'], 'answered' => (int) $state['n']]];
    if ($sc !== null && $run['status'] === 'active' && isset($sc['steps'][(int) $state['i']])) {
        $v['step'] = bvp_public_step($sc, (int) $state['i']);
    }
    // розбір останньої відповіді — перебудовується мовою $lang (перемикач мови посеред спроби)
    if (is_array($state['last'] ?? null)) {
        $last = $state['last'];
        $lsc = $run['mode'] === 'marathon' ? bvp_round_sc($run, ['r' => (int) $last['r']], $lang) : $sc;
        if ($lsc !== null && isset($lsc['steps'][(int) $last['i']])) {
            $ev = bvp_evaluate($lsc, (int) $last['i'], (array) $last['a']);
            $v['feedback'] = bvp_feedback_view($ev, $lsc, (int) $last['i']);
            $v['last_step'] = bvp_public_step($lsc, (int) $last['i']);
            $v['last_head'] = bvp_public_head($lsc);
            $v['feedback']['new_machine'] = $run['mode'] === 'marathon' && (int) $last['r'] !== (int) $state['r'] && $run['status'] === 'active';
        }
    }
    if ($summary !== null) {
        $v['summary'] = $summary;
    } elseif ($run['status'] !== 'active') {
        $v['summary'] = bvp_summary_of($run, $state, $lang);
    }

    return $v;
}

function bvp_feedback_view(array $ev, array $sc, int $i): array
{
    return ['result' => $ev['result'], 'correct' => $ev['correct'], 'kind_ok' => $ev['kind_ok'], 'n' => $i + 1] + $ev['fb'];
}

/** Множник марафону за серією правильних відповідей. */
function bvp_mult(int $streak): float
{
    $every = max(1, bvp_cfg_int('play_marathon_mult_every'));

    return min((float) bvp_cfg('play_marathon_mult_max'), 1 + 0.5 * intdiv($streak, $every));
}

// ---------- Відповідь --------------------------------------------------------------------------------------------

/**
 * Відповідь на крок $n (з 1). $ans: verdict ok|bug, el, kind. Повертає оновлений вигляд (розбір, наступний крок або підсумок).
 * @return array{ok:bool, error?:string, wait_ms?:int, view?:array, reward?:array}
 */
function bvp_answer(PDO $pdo, string $token, int $n, array $ans, array $ctx): array
{
    if (!bv_rate_hit($pdo, 'bvp_ans', bvp_who_key($ctx), bvp_cfg_int('play_answers_per_min'))) {
        return ['ok' => false, 'error' => 'rate_limited'];
    }
    $verdict = $ans['verdict'] ?? null;
    if (!in_array($verdict, ['ok', 'bug'], true)) {
        return ['ok' => false, 'error' => 'bad_request'];
    }
    [$run, $err] = bvp_load($pdo, $token, $ctx);
    if ($err !== null) {
        return ['ok' => false, 'error' => $err];
    }
    if ($run['status'] !== 'active') {
        return ['ok' => false, 'error' => 'finished'];
    }
    if (strtotime($run['created_at'] . ' UTC') < time() - 60 * bvp_cfg_int('play_run_ttl_minutes')) {
        return ['ok' => false, 'error' => 'expired'];
    }
    $state = (array) json_decode((string) $run['state_json'], true) + bvp_initial_state((string) $run['mode']);
    $lang = bvp_lang((string) $ctx['lang']);
    $sc = bvp_round_sc($run, $state, $lang);
    $i = (int) $state['i'];
    if ($sc === null || !isset($sc['steps'][$i])) {
        return ['ok' => false, 'error' => 'not_found'];
    }
    if ($n !== $i + 1) {
        return ['ok' => false, 'error' => 'wrong_step', 'view' => bvp_view_of($run, $state, $lang)];
    }
    $waitMs = (int) ceil(bvp_cfg_int('play_min_step_ms') - 1000 * (microtime(true) - (float) $state['shown']));
    if ($waitMs > 0) {
        return ['ok' => false, 'error' => 'too_fast', 'wait_ms' => $waitMs];
    }
    // Очищення відповіді: лише відомі ключі елементів і видів
    $m = bvp_machine((string) $sc['machine']);
    $el = is_string($ans['el'] ?? null) && isset($m['elements'][$ans['el']]) ? $ans['el'] : null;
    $kind = is_string($ans['kind'] ?? null) && isset(BVP_KINDS[$ans['kind']]) ? $ans['kind'] : null;
    if ($verdict === 'bug' && $sc['tier'] !== 'junior' && $el === null) {
        return ['ok' => false, 'error' => 'bad_request'];
    }
    $a = ['verdict' => $verdict, 'el' => $el, 'kind' => $kind];
    $ev = bvp_evaluate($sc, $i, $a);
    $pts = bvp_points_for($ev);
    if ($run['mode'] === 'marathon' && $pts > 0) {
        $pts = (int) round($pts * bvp_mult((int) $state['streak']));
    }
    $state['pts'] = (int) $state['pts'] + $pts;
    $state['n'] = (int) $state['n'] + 1;
    match ($ev['result']) {
        'ok_right' => $state['ok']++,
        'found' => $state['found']++,
        'false_alarm' => $state['fa']++,
        'missed' => $state['missed']++,
        'wrong_el' => $state['wrong_el']++,
    };
    $state['streak'] = $ev['correct'] ? (int) $state['streak'] + 1 : 0;
    $state['best'] = max((int) $state['best'], (int) $state['streak']);
    foreach (array_filter([$ev['fb']['term']['key'] ?? null, $ev['fb']['term2']['key'] ?? null]) as $tk) {
        if (!in_array($tk, $state['terms'], true)) {
            $state['terms'][] = $tk;
        }
    }
    $state['log'][] = ['r' => (int) $state['r'], 'i' => $i, 'res' => $ev['result']];
    $state['sb'] = (int) ($state['sb'] ?? 0) + (isset($sc['steps'][$i]['bug']) ? 1 : 0);
    $state['last'] = ['r' => (int) $state['r'], 'i' => $i, 'a' => $a];
    if ($ev['mistake'] && $run['mode'] === 'marathon') {
        $state['lives'] = max(0, (int) $state['lives'] - 1);
    }

    // Далі: наступний крок, наступний раунд марафону або кінець
    $end = false;
    if ($i + 1 < count($sc['steps'])) {
        $state['i'] = $i + 1;
    } elseif ($run['mode'] === 'marathon') {
        $state['r'] = (int) $state['r'] + 1;
        $state['i'] = 0;
        $state['machines'][] = bvp_marathon_machine((string) $run['seed'], (string) $run['tier'], (int) $state['r']);
    } else {
        $end = true;
    }
    if ($run['mode'] === 'marathon' && ((int) $state['lives'] <= 0 || (int) $state['n'] >= bvp_cfg_int('play_marathon_max_steps'))) {
        $end = true;
    }
    $state['shown'] = microtime(true);

    $upd = $pdo->prepare("UPDATE bv_runs SET state_json = :s, steps_answered = :n WHERE id = :id AND status = 'active' AND steps_answered = :old");
    $upd->execute([':s' => json_encode($state, JSON_UNESCAPED_UNICODE), ':n' => (int) $state['n'], ':id' => (int) $run['id'], ':old' => (int) $run['steps_answered']]);
    if ($upd->rowCount() !== 1) {
        return ['ok' => false, 'error' => 'conflict'];
    }
    $run['state_json'] = json_encode($state);
    $run['steps_answered'] = (int) $state['n'];
    if ($end) {
        return bvp_finish($pdo, $run, $state, $ctx);
    }

    return ['ok' => true, 'view' => bvp_view_of($run, $state, $lang)];
}

/** «Завершити»: марафон — підсумок і бали; кампанія / вільна гра — спроба кидається (не рахується, рівень не змінюється). */
function bvp_stop(PDO $pdo, string $token, array $ctx): array
{
    [$run, $err] = bvp_load($pdo, $token, $ctx);
    if ($err !== null) {
        return ['ok' => false, 'error' => $err];
    }
    $state = (array) json_decode((string) $run['state_json'], true) + bvp_initial_state((string) $run['mode']);
    $lang = bvp_lang((string) $ctx['lang']);
    if ($run['status'] !== 'active') {
        return ['ok' => true, 'view' => bvp_view_of($run, $state, $lang)];
    }
    if ($run['mode'] === 'marathon' && (int) $state['n'] > 0) {
        $state['last'] = null;
        $state['stopped'] = true;

        return bvp_finish($pdo, $run, $state, $ctx);
    }
    $pdo->prepare("UPDATE bv_runs SET status = 'stopped', finished_at = :f WHERE id = :id AND status = 'active'")->execute([':f' => bv_now(), ':id' => (int) $run['id']]);
    $run['status'] = 'stopped';

    return ['ok' => true, 'view' => bvp_view_of($run, $state, $lang)];
}

// ---------- Підсумок і бали --------------------------------------------------------------------------------------

/**
 * Кінець спроби: результат, пройдено чи ні, котрий прохід, коефіцієнт, XP і бонуси, запис у bv_xp_log (акаунт) або
 * «заробив(ла) б» (гість). Гостьова спроба, завершена вже після входу з 16+, зараховується акаунту одразу.
 */
function bvp_finish(PDO $pdo, array $run, array $state, array $ctx): array
{
    $lang = bvp_lang((string) $ctx['lang']);
    $mode = (string) $run['mode'];
    $time = max(0, time() - (int) strtotime($run['created_at'] . ' UTC'));
    $missedAll = (int) $state['missed'] + (int) $state['wrong_el'];
    $bugs = (int) ($state['sb'] ?? 0);   // поломки на кроках, які гравець справді побачив і оцінив
    $points = max(0, (int) $state['pts']);
    $owner = $ctx['user_id'] !== null ? (int) $ctx['user_id'] : null;

    // рейтингова? (час і ліміт за годину)
    $rated = true;
    $reason = null;
    if ($time < bvp_cfg_int('play_min_run_seconds')) {
        $rated = false;
        $reason = 'fast';
    } else {
        [$w, $p] = bvp_owner_sql($ctx);
        $st = $pdo->prepare("SELECT COUNT(*) FROM bv_runs WHERE {$w} AND rated = 1 AND status = 'done' AND finished_at > :h");
        $st->execute($p + [':h' => bv_now(-3600)]);
        if ((int) $st->fetchColumn() >= bvp_cfg_int('play_rated_per_hour')) {
            $rated = false;
            $reason = 'limit';
        }
    }

    $passed = false;
    $passNo = 0;
    $coef = 0;
    $xp = 0;
    $bonus = [];
    $score = 0;
    if ($mode === 'marathon') {
        $passed = (int) $state['found'] + (int) $state['ok'] > 0 && $points > 0;
        $score = (int) min(100, round(100 * ((int) $state['found'] + (int) $state['ok']) / max(1, (int) $state['n'])));
        if ($passed) {
            $passNo = 1 + bvp_count_passes($pdo, $ctx, $run, true);
            $coef = bvp_repeat_coef($passNo);
            $xp = (int) min(bvp_cfg_int('play_marathon_xp_cap'), round($points / max(1, bvp_cfg_int('play_marathon_xp_divisor'))));
            $xp = max(1, (int) round($xp * $coef / 100));
        }
    } else {
        $sc = bvp_generate((string) $run['machine_id'], (string) $run['tier'], (string) $run['seed'], $lang);
        $score = (int) min(100, round(100 * $points / bvp_max_points($sc)));
        $passed = bvp_passed((int) $state['found'], $bugs, (int) $state['fa']);
        if ($passed) {
            $passNo = 1 + bvp_count_passes($pdo, $ctx, $run, false);
            $coef = bvp_repeat_coef($passNo);
            $base = (int) (((array) bvp_cfg('play_xp_base'))[$run['tier']] ?? 20);
            $xp = max(1, (int) round($base * $score / 100 * $coef / 100));
            $bonus = bvp_bonuses($pdo, $ctx, $run, $time);
        }
    }
    if (!$rated) {
        $xp = 0;
        $bonus = [];
    }
    $bonusXp = array_sum(array_column($bonus, 'xp'));
    $coins = $mode === 'campaign' && $passNo === 1 && $rated ? bvp_cfg_int('play_coins_first_pass') : 0;

    $upd = $pdo->prepare("UPDATE bv_runs SET status = 'done', state_json = :s, steps_answered = :n, bugs_total = :b, found = :f, false_alarms = :fa,
                              missed = :mi, time_sec = :t, points = :p, score = :sc, passed = :ps, pass_no = :pn, coef_pct = :c, xp = :xp, bonus_xp = :bx,
                              best_streak = :bs, rated = :r, unrated_reason = :rr, finished_at = :fin
                          WHERE id = :id AND status = 'active'");
    $upd->execute([':s' => json_encode($state, JSON_UNESCAPED_UNICODE), ':n' => (int) $state['n'], ':b' => $bugs, ':f' => (int) $state['found'],
        ':fa' => (int) $state['fa'], ':mi' => $missedAll, ':t' => $time, ':p' => $points, ':sc' => $score, ':ps' => $passed ? 1 : 0,
        ':pn' => $passNo, ':c' => $coef, ':xp' => $xp, ':bx' => $bonusXp, ':bs' => (int) $state['best'], ':r' => $rated ? 1 : 0, ':rr' => $reason,
        ':fin' => bv_now(), ':id' => (int) $run['id']]);
    if ($upd->rowCount() !== 1) {
        return ['ok' => false, 'error' => 'conflict'];
    }
    $run = bvp_load_row($pdo, (string) $run['token']);

    // бали: акаунт — у журнал; гостьова спроба, завершена вже з акаунтом 16+ — зарахувати
    $reward = ['xp' => $xp + $bonusXp, 'coins' => $coins, 'saved' => false, 'guest' => $owner === null];
    if ($owner !== null && $run['user_id'] === null) {
        $pdo->prepare('UPDATE bv_runs SET user_id = :u, credited = 1, credited_at = :t WHERE id = :id AND user_id IS NULL')
            ->execute([':u' => $owner, ':t' => bv_now(), ':id' => (int) $run['id']]);
        $run['user_id'] = $owner;
    }
    if ($owner !== null) {
        $xpBefore = bv_totals($pdo, $owner)['xp'];
        $reward['saved'] = bvp_write_xp($pdo, $owner, $run, $coins);
        try {
            $reward['progress'] = bv_progress_update($pdo, $owner, $xpBefore, false);
        } catch (Throwable $e) {
            error_log('[bugville] play progress: ' . get_class($e));
        }
        $reward['totals'] = bv_totals($pdo, $owner);
    }
    $summary = bvp_summary_of($run, $state, $lang, $bonus);
    $summary['reward'] = $reward;

    return ['ok' => true, 'view' => bvp_view_of($run, $state, $lang, $summary)];
}

/** Скільки разів раніше пройдено те саме: кампанія — рівень за весь час; вільна гра — апарат+складність за день; марафон — за день. */
function bvp_count_passes(PDO $pdo, array $ctx, array $run, bool $marathon): int
{
    [$w, $p] = bvp_owner_sql($ctx);
    $day = (new DateTimeImmutable('today', bv_day_tz()))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    if ($marathon) {
        $st = $pdo->prepare("SELECT COUNT(*) FROM bv_runs WHERE {$w} AND mode = 'marathon' AND passed = 1 AND status = 'done' AND finished_at >= :d AND id <> :id");
        $st->execute($p + [':d' => $day, ':id' => (int) $run['id']]);
    } elseif ($run['mode'] === 'campaign') {
        $st = $pdo->prepare("SELECT COUNT(*) FROM bv_runs WHERE {$w} AND mode = 'campaign' AND level_id = :l AND passed = 1 AND status = 'done' AND id <> :id");
        $st->execute($p + [':l' => (int) $run['level_id'], ':id' => (int) $run['id']]);
    } else {
        $st = $pdo->prepare("SELECT COUNT(*) FROM bv_runs WHERE {$w} AND mode = 'free' AND machine_id = :m AND tier = :t AND passed = 1 AND status = 'done'
                               AND finished_at >= :d AND id <> :id");
        $st->execute($p + [':m' => $run['machine_id'], ':t' => $run['tier'], ':d' => $day, ':id' => (int) $run['id']]);
    }

    return (int) $st->fetchColumn();
}

/** Бонуси вдалої спроби: новий набір поломок, рекордний час, серія вдалих спроб поспіль. @return list<array{key:string, xp:int}> */
function bvp_bonuses(PDO $pdo, array $ctx, array $run, int $time): array
{
    [$w, $p] = bvp_owner_sql($ctx);
    $out = [];
    $st = $pdo->prepare("SELECT COUNT(*) FROM bv_runs WHERE {$w} AND machine_id = :m AND tier = :t AND variant_key = :v AND status = 'done' AND id <> :id");
    $st->execute($p + [':m' => $run['machine_id'], ':t' => $run['tier'], ':v' => $run['variant_key'], ':id' => (int) $run['id']]);
    if ((int) $st->fetchColumn() === 0 && bvp_cfg_int('play_bonus_new_variant') > 0) {
        $out[] = ['key' => 'new_variant', 'xp' => bvp_cfg_int('play_bonus_new_variant')];
    }
    $same = $run['mode'] === 'campaign' ? 'level_id = ' . (int) $run['level_id'] : 'mode = \'free\' AND machine_id = ' . $pdo->quote((string) $run['machine_id']) . ' AND tier = ' . $pdo->quote((string) $run['tier']);
    $st = $pdo->prepare("SELECT MIN(time_sec) FROM bv_runs WHERE {$w} AND {$same} AND passed = 1 AND rated = 1 AND status = 'done' AND id <> :id");
    $st->execute($p + [':id' => (int) $run['id']]);
    $best = $st->fetchColumn();
    if ($best !== null && $best !== false && $time < (int) $best && bvp_cfg_int('play_bonus_record_time') > 0) {
        $out[] = ['key' => 'record_time', 'xp' => bvp_cfg_int('play_bonus_record_time')];
    }
    $k = max(1, bvp_cfg_int('play_bonus_streak_from'));
    $st = $pdo->prepare("SELECT passed FROM bv_runs WHERE {$w} AND mode <> 'marathon' AND status = 'done' AND id <> :id ORDER BY id DESC LIMIT {$k}");
    $st->execute($p + [':id' => (int) $run['id']]);
    $prev = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN) ?: []);
    if (count($prev) === $k && array_sum($prev) === $k && bvp_cfg_int('play_bonus_streak') > 0) {
        $out[] = ['key' => 'streak', 'xp' => bvp_cfg_int('play_bonus_streak')];
    }

    return $out;
}

/** Запис балів спроби в bv_xp_log (раз на спробу: UNIQUE attempt_id). */
function bvp_write_xp(PDO $pdo, int $userId, array $run, int $coins = 0): bool
{
    $xp = (int) $run['xp'] + (int) $run['bonus_xp'];
    if ($xp <= 0 && $coins <= 0) {
        return true;
    }
    $mission = match ($run['mode']) {
        'campaign' => BVP_MISSION_CAMPAIGN + (int) $run['level_id'],
        'marathon' => BVP_MISSION_MARATHON,
        default => BVP_MISSION_FREE,
    };
    $st = $pdo->prepare("INSERT IGNORE INTO bv_xp_log (user_id, attempt_id, mission_id, xp, stars, coins, source, created_at)
                         VALUES (:u, :a, :m, :xp, 0, :c, 'machine', :t)");
    $st->execute([':u' => $userId, ':a' => BVP_XP_ATTEMPT_BASE + (int) $run['id'], ':m' => $mission, ':xp' => min(65535, $xp), ':c' => $coins, ':t' => bv_now()]);

    return true;
}

/** Підсумок спроби для екрана результату. */
function bvp_summary_of(array $run, array $state, string $lang, array $bonus = []): array
{
    $missedList = [];
    $machines = [];
    foreach ((array) $state['log'] as $e) {
        if (!in_array($e['res'], ['missed', 'wrong_el'], true)) {
            continue;
        }
        $sc = $run['mode'] === 'marathon' ? bvp_round_sc($run, ['r' => (int) $e['r']], $lang) : ($machines[0] ??= bvp_round_sc($run, $state, $lang));
        $st = $sc['steps'][(int) $e['i']] ?? null;
        if ($st !== null && isset($st['bug'])) {
            $m = bvp_machine((string) $sc['machine']);
            $missedList[] = ['machine' => $sc['title'], 'step' => (int) $e['i'] + 1, 'action' => (string) $st['action'],
                'el' => bvp_pick_lang($m['elements'][$st['bug']['el']] ?? ['uk' => '', 'en' => ''], $lang), 'kind' => bvp_kind_label($st['bug']['kind'], $lang),
                'why' => $st['bug']['why'], 'exp' => $st['bug']['exp'], 'act' => $st['bug']['act']];
        }
    }
    $terms = array_values(array_filter(array_map(static fn($k) => bvp_term((string) $k, $lang), (array) $state['terms'])));
    $bonusRows = $bonus;
    if ($bonusRows === [] && (int) $run['bonus_xp'] > 0) {
        $bonusRows = [['key' => 'bonus', 'xp' => (int) $run['bonus_xp']]];
    }

    return ['found' => (int) $run['found'], 'bugs' => (int) $run['bugs_total'], 'false' => (int) $run['false_alarms'], 'missed' => (int) $run['missed'],
        'answered' => (int) $run['steps_answered'], 'time_sec' => (int) $run['time_sec'], 'points' => (int) $run['points'], 'score' => (int) $run['score'],
        'passed' => (int) $run['passed'] === 1, 'pass_no' => (int) $run['pass_no'], 'coef' => (int) $run['coef_pct'], 'xp' => (int) $run['xp'],
        'bonus' => $bonusRows, 'bonus_xp' => (int) $run['bonus_xp'], 'rated' => (int) $run['rated'] === 1, 'unrated_reason' => $run['unrated_reason'],
        'best_streak' => (int) $run['best_streak'], 'clean' => (int) $run['bugs_total'] === 0 && $run['mode'] !== 'marathon',
        'missed_list' => $missedList, 'terms' => $terms, 'stopped' => $run['status'] === 'stopped',
        'rounds' => count(array_unique(array_map(static fn($e) => (int) $e['r'], (array) $state['log']))),
        'pass_rule' => ['pct' => bvp_cfg_int('play_pass_min_found_pct'), 'fa' => bvp_cfg_int('play_pass_max_false')]];
}

/** Вигляд спроби для перемикача мови / перезавантаження сторінки. */
function bvp_view(PDO $pdo, string $token, array $ctx): array
{
    [$run, $err] = bvp_load($pdo, $token, $ctx);
    if ($err !== null) {
        return ['ok' => false, 'error' => $err];
    }
    $state = (array) json_decode((string) $run['state_json'], true) + bvp_initial_state((string) $run['mode']);

    return ['ok' => true, 'view' => bvp_view_of($run, $state, bvp_lang((string) $ctx['lang']))];
}

// ---------- Гостьовий прогрес → акаунт ----------------------------------------------------------------------------

/**
 * Після входу з 16+: завершені гостьові спроби цього сеансу переходять акаунту (атомарно, у межах лімітів зарахування
 * bugville_credit_max_per_login / _per_day), їхні бали — у bv_xp_log. @return array{credited:int, xp:int}
 */
function bvp_credit_guest(PDO $pdo, int $userId): array
{
    $out = ['credited' => 0, 'xp' => 0];
    $hash = bv_session_hash($_SESSION['bv_guest']['key'] ?? null);
    if ($hash === null || !bv_age_confirmed($pdo, $userId)) {
        return $out;
    }
    try {
        $st = $pdo->prepare("SELECT * FROM bv_runs WHERE session_hash = :s AND user_id IS NULL AND credited = 0 AND status IN ('done', 'active') ORDER BY id LIMIT 200");
        $st->execute([':s' => $hash]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable) {
        return $out;   // таблиці ще немає
    }
    if ($rows === []) {
        return $out;
    }
    $st = $pdo->prepare('SELECT COUNT(*) FROM bv_runs WHERE user_id = :u AND credited = 1 AND credited_at > :t');
    $st->execute([':u' => $userId, ':t' => bv_now(-86400)]);
    $dayRoom = max(0, (int) bv_cfg('bugville_credit_max_per_day') - (int) $st->fetchColumn());
    $upd = $pdo->prepare('UPDATE bv_runs SET user_id = :u, credited = 1, credited_at = :t WHERE id = :id AND user_id IS NULL AND credited = 0 AND session_hash = :s');
    foreach ($rows as $r) {
        if ($r['status'] === 'active') {   // недограні: продовжаться вже від імені акаунта
            $pdo->prepare('UPDATE bv_runs SET user_id = :u WHERE id = :id AND user_id IS NULL AND status = \'active\'')->execute([':u' => $userId, ':id' => (int) $r['id']]);
            continue;
        }
        if ($dayRoom <= 0 || bv_credit_room($pdo, $userId) <= 0) {
            break;
        }
        $upd->execute([':u' => $userId, ':t' => bv_now(), ':id' => (int) $r['id'], ':s' => $hash]);
        if ($upd->rowCount() !== 1) {
            continue;
        }
        $dayRoom--;
        $_SESSION['bv_credit_login']['n'] = (int) ($_SESSION['bv_credit_login']['n'] ?? 0) + 1;
        $coins = $r['mode'] === 'campaign' && (int) $r['pass_no'] === 1 && (int) $r['rated'] === 1 ? bvp_cfg_int('play_coins_first_pass') : 0;
        bvp_write_xp($pdo, $userId, $r, $coins);
        $out['credited']++;
        $out['xp'] += (int) $r['xp'] + (int) $r['bonus_xp'];
    }

    return $out;
}

// ---------- «Мій прогрес» ----------------------------------------------------------------------------------------

/** Підсумки гравця для екрана «Мій прогрес» (живі, одразу після спроби). */
function bvp_me(PDO $pdo, array $ctx, array $levels): array
{
    [$w, $p] = bvp_owner_sql($ctx);
    $st = $pdo->prepare("SELECT COUNT(*) runs, COALESCE(SUM(passed), 0) passes, COALESCE(MAX(best_streak), 0) best, COALESCE(SUM(xp + bonus_xp), 0) xp
                         FROM bv_runs WHERE {$w} AND status = 'done'");
    $st->execute($p);
    $r = $st->fetch(PDO::FETCH_ASSOC) ?: [];
    $out = ['guest' => $ctx['user_id'] === null, 'runs' => (int) ($r['runs'] ?? 0), 'passes' => (int) ($r['passes'] ?? 0),
        'best_streak' => (int) ($r['best'] ?? 0), 'machine_xp' => (int) ($r['xp'] ?? 0),
        'levels_done' => count(array_filter($levels, static fn($l) => $l['state'] === 'completed')), 'levels_total' => count($levels)];
    if ($ctx['user_id'] !== null) {
        $uid = (int) $ctx['user_id'];
        $tot = bv_totals($pdo, $uid);
        $rk = bv_rank_for(bv_ranks($pdo), $tot['xp']);
        $monday = (new DateTimeImmutable('monday this week', bv_day_tz()))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $st = $pdo->prepare('SELECT COALESCE(SUM(xp), 0) FROM bv_xp_log WHERE user_id = :u AND created_at >= :d');
        $st->execute([':u' => $uid, ':d' => $monday]);
        $out += ['xp' => $tot['xp'], 'coins' => $tot['coins'], 'week_xp' => (int) $st->fetchColumn(), 'rank' => $rk['rank']['title'],
            'next_rank' => $rk['next']['title'] ?? null, 'to_next' => (int) $rk['to_next']];
    } else {
        $rk = bv_rank_for(bv_ranks($pdo), (int) $out['machine_xp']);
        $out += ['xp' => (int) $out['machine_xp'], 'rank' => $rk['rank']['title'], 'next_rank' => $rk['next']['title'] ?? null, 'to_next' => (int) $rk['to_next']];
    }

    return $out;
}

/** Іспит, який варто запропонувати після рівня: перший відкритий і ще не складений (лише акаунт 16+). */
function bvp_exam_offer(PDO $pdo, array $ctx): ?array
{
    if ($ctx['user_id'] === null) {
        return null;
    }
    try {
        foreach (bv_world() as $ch) {
            foreach ($ch['levels'] as $lv) {
                $id = bv_exam_id((int) $lv['id']);
                if (bv_exam_open_for($pdo, (int) $ctx['user_id'], $id) && !bv_exam_passed($pdo, (int) $ctx['user_id'], $id)) {
                    return ['href' => 'bugville-exam.php?e=' . bv_exam_param($id), 'title' => (string) $lv['title']];
                }
            }
        }
    } catch (Throwable $e) {
        error_log('[bugville] play exam offer: ' . get_class($e));
    }

    return null;
}
