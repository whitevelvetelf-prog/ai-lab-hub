<?php

declare(strict_types=1);

/**
 * AI LAB HUB — API «Апаратів» Багвіля (кампанія, вільна гра, марафон). Лише POST, JSON; той самий захист, що й bv-api.php:
 * запит лише з нашого сайту (csrf_same_origin) + токен сесії (X-CSRF-Token). Мова відповіді — мова інтерфейсу сесії
 * (перемикач UA/EN), тож після перемикання клієнт просто бере 'view' ще раз.
 *
 * Дії (поле action):
 *   state  — карта рівнів (стан, скільки разів пройдено, найкращий %), відкриті складності, апарати, «Мій прогрес»;
 *            після входу з 16+ — зарахування гостьових спроб цього сеансу (credited).
 *   start  — {mode: campaign|free|marathon, level?, machine?, tier?} → {token, view}
 *   answer — {token, n, verdict: ok|bug, el?, kind?} → {view} (розбір відповіді, наступний крок або підсумок)
 *   stop   — {token} → {view} (марафон — підсумок і бали; інше — спроба кидається без змін рівня)
 *   view   — {token} → {view} (поточний стан для перемикача мови / перезавантаження)
 * Помилки: 400 bad_request, 403 cross_site / csrf / locked, 404 not_found, 405, 409 conflict / finished / wrong_step,
 *          410 expired, 425 too_fast (wait_ms), 429 rate_limited, 503 unavailable.
 */

require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/csrf.php';
require_once __DIR__ . '/../app/translations.php';
require_once __DIR__ . '/../app/bugville/bv-play.php';
require_once __DIR__ . '/../app/bugville/bv-world.php';
require_once __DIR__ . '/../app/bugville/bv-missions.php';
require_once __DIR__ . '/../app/bugville/bv-exam.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

function bvp_out(array $payload, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    bvp_out(['ok' => false, 'error' => 'method_not_allowed'], 405);
}
if (!csrf_same_origin()) {
    bvp_out(['ok' => false, 'error' => 'cross_site'], 403);
}
$in = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($in)) {
    $in = [];
}
$sent = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($in['csrf'] ?? ''));
if ($sent === '' || !hash_equals(csrf_token(), $sent)) {
    bvp_out(['ok' => false, 'error' => 'csrf'], 403);
}

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/database.php';
try {
    $pdo->query('SELECT 1 FROM bv_runs LIMIT 0');
} catch (Throwable) {
    bvp_out(['ok' => false, 'error' => 'unavailable'], 503);
}
bv_load_missions($pdo);
$account = auth_check() ? auth_current_user($pdo) : null;
if (!bv_pages_visible($account)) {
    bvp_out(['ok' => false, 'error' => 'not_found'], 404);
}
$lang = bvp_lang(current_lang());
$ctx = bv_request_ctx($pdo, $account !== null ? (int) $account['id'] : null, 'uk');
$ctx['lang'] = $lang;
$action = (string) ($in['action'] ?? '');
$codes = ['bad_request' => 400, 'locked' => 403, 'not_found' => 404, 'conflict' => 409, 'finished' => 409, 'wrong_step' => 409,
    'expired' => 410, 'too_fast' => 425, 'rate_limited' => 429, 'unavailable' => 503];
$fail = static fn(array $r) => bvp_out(['ok' => false] + array_intersect_key($r, ['error' => 1, 'wait_ms' => 1, 'view' => 1]), $codes[$r['error'] ?? ''] ?? 400);
$token = is_string($in['token'] ?? null) ? $in['token'] : '';

switch ($action) {
    case 'state':
        $credited = null;
        if ($ctx['user_id'] !== null) {
            $credited = bvp_credit_guest($pdo, (int) $ctx['user_id']);
        }
        $levels = bvp_levels_state($pdo, $ctx);
        $machines = [];
        foreach (bvp_machines() as $id => $m) {
            $machines[] = ['id' => $id, 'title' => bvp_pick_lang($m['title'], $lang), 'teaser' => bvp_pick_lang($m['teaser'] ?? ['uk' => '', 'en' => ''], $lang), 'tiers' => array_values((array) $m['tiers'])];
        }
        $titles = [];
        foreach (bvp_machines() as $id => $m) {
            $titles[$id] = bvp_pick_lang($m['title'], $lang);
        }
        $lv = array_values(array_map(static fn($l) => ['id' => $l['id'], 'machine' => $l['machine'], 'title' => $titles[$l['machine']] ?? $l['machine'], 'tier' => $l['tier'],
            'state' => $l['state'], 'passes' => $l['passes'], 'attempts' => $l['attempts_count'], 'best' => $l['best_score'],
            'first_at' => $l['completed_first_at'], 'last_at' => $l['last_attempt_at']], $levels));
        bvp_out(['ok' => true, 'lang' => $lang, 'guest' => $ctx['user_id'] === null, 'logged_in' => $account !== null, 'levels' => $lv,
            'tiers' => bvp_tiers_open($levels), 'machines' => $machines, 'me' => bvp_me($pdo, $ctx, $levels), 'exam' => bvp_exam_offer($pdo, $ctx),
            'credited' => $credited, 'pass_rule' => ['pct' => bvp_cfg_int('play_pass_min_found_pct'), 'fa' => bvp_cfg_int('play_pass_max_false')],
            'coef' => array_values(array_map('intval', (array) bvp_cfg('play_repeat_coef')))]);

    case 'start':
        $r = bvp_start($pdo, $ctx, ['mode' => (string) ($in['mode'] ?? ''), 'level' => (int) ($in['level'] ?? 0),
            'machine' => is_string($in['machine'] ?? null) ? $in['machine'] : '', 'tier' => is_string($in['tier'] ?? null) ? $in['tier'] : 'junior']);
        $r['ok'] ? bvp_out(['ok' => true, 'token' => $r['token'], 'view' => $r['view']]) : $fail($r);

    case 'answer':
        $n = filter_var($in['n'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000]]);
        if ($token === '' || $n === false) {
            bvp_out(['ok' => false, 'error' => 'bad_request'], 400);
        }
        $ans = ['verdict' => $in['verdict'] ?? null, 'el' => $in['el'] ?? null, 'kind' => $in['kind'] ?? null];
        $r = bvp_answer($pdo, $token, (int) $n, $ans, $ctx);
        $r['ok'] ? bvp_out(['ok' => true, 'view' => $r['view']]) : $fail($r);

    case 'stop':
    case 'view':
        if ($token === '') {
            bvp_out(['ok' => false, 'error' => 'bad_request'], 400);
        }
        $r = $action === 'stop' ? bvp_stop($pdo, $token, $ctx) : bvp_view($pdo, $token, $ctx);
        $r['ok'] ? bvp_out(['ok' => true, 'view' => $r['view']]) : $fail($r);

    default:
        bvp_out(['ok' => false, 'error' => 'bad_request'], 400);
}
