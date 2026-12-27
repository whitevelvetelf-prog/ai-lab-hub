<?php

declare(strict_types=1);

/**
 * AI LAB HUB — API нової гри «Багвіль: 30 місць» (assets/js/bugville-places/cloud.js). Лише POST, тіло JSON.
 * Захист: запит із нашого сайту + токен сесії (X-CSRF-Token). Гравець — лише із сесії; user_id у запиті не читається.
 *
 *   rating      — {period: week|month|all} → псевдонім і бали зі щоденного знімка, рядок «Ваше місце» (для всіх).
 *   confirm_age — {confirm: true} → «мені виповнилося 16» (та сама умова, що й у старій грі).
 * Далі лише акаунт із підтвердженим віком (інакше 403 auth_required):
 *   shift_start — {} → {token}: початок зміни, час — серверний.
 *   shift_save  — {token, log: [...], done} → бали рахує сервер (app/bugville/bv-places.php), {state}.
 *   import      — {guest} → прогрес гостя додається один раз, {state}.
 *   prefs       — {prefs, seen} → налаштування й переглянуті вікна.
 *   exam_train  — {train} → пройдені тренування іспиту Junior.
 *   exam_result — {key, level, total, points, passed} → результат іспиту перевіряє сервер (app/bugville/bv-places-exam.php).
 *   exam_merge  — {exam} → прогрес іспиту гостя разом із прогресом акаунта.
 *   nick        — {nickname, confirm} → псевдонім для рейтингу.
 */

require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/csrf.php';
require_once __DIR__ . '/../app/bugville/bv-places.php';
require_once __DIR__ . '/../app/bugville/bv-missions.php';
require_once __DIR__ . '/../app/bugville/bv-leaderboard.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

function bvg_out(array $payload, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    bvg_out(['ok' => false, 'error' => 'method_not_allowed'], 405);
}
if (!csrf_same_origin()) {
    bvg_out(['ok' => false, 'error' => 'cross_site'], 403);
}
if (!hash_equals(csrf_token(), (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''))) {
    bvg_out(['ok' => false, 'error' => 'csrf'], 403);
}
$raw = (string) file_get_contents('php://input', false, null, 0, 200001);
$in = strlen($raw) > 200000 ? null : json_decode($raw, true);
if (!is_array($in)) {
    bvg_out(['ok' => false, 'error' => 'bad_request'], 400);
}

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/database.php';
$account = auth_check() ? auth_current_user($pdo) : null;
if (!bv_pages_visible($account)) {
    bvg_out(['ok' => false, 'error' => 'not_found'], 404);
}
$accountId = $account !== null ? (int) $account['id'] : null;
$lang = ($in['lang'] ?? '') === 'en' ? 'en' : 'uk';
$action = is_string($in['action'] ?? null) ? $in['action'] : '';

try {
    if ($action === 'rating') {
        if (!bv_lb_view_rate_ok($pdo, (string) ($_SERVER['REMOTE_ADDR'] ?? ''))) {
            bvg_out(['ok' => false, 'error' => 'rate_limited'], 429);
        }
        bv_lb_ensure_today($pdo);
        $v = bv_lb_view($pdo, is_string($in['period'] ?? null) ? $in['period'] : 'week', $accountId);
        $row = static fn(array $r): array => ['pos' => $r['pos'], 'nickname' => $r['nickname'], 'score' => $r['score']];
        $me = $v['me'];
        bvg_out(['ok' => true, 'period' => $v['period'], 'updated_at' => $v['updated_at'], 'period_start' => $v['period_start'], 'as_of' => $v['as_of'],
            'rows' => array_map($row, $v['rows']),
            'me' => $me === null ? null : ['state' => $me['state']] + (isset($me['row']) ? $row($me['row']) + ['in_top' => $me['in_top']] : [])]);
    }
    if ($accountId === null) {
        bvg_out(['ok' => false, 'error' => 'auth_required'], 401);
    }
    if ($action === 'confirm_age') {
        if (($in['confirm'] ?? null) !== true) {
            bvg_out(['ok' => false, 'error' => 'bad_request'], 400);
        }
        bv_confirm_age($pdo, $accountId);
        bvg_out(['ok' => true]);
    }
    if (!bv_age_confirmed($pdo, $accountId)) {
        bvg_out(['ok' => false, 'error' => 'age_required'], 403);
    }
    if (!bvg_ready($pdo)) {
        bvg_out(['ok' => false, 'error' => 'unavailable'], 503);
    }
    $limit = ['shift_start' => bvg_limit('starts_per_min'), 'shift_save' => bvg_limit('saves_per_min'), 'import' => 6, 'prefs' => 40, 'nick' => 10,
        'exam_train' => 40, 'exam_result' => 20, 'exam_merge' => 10][$action] ?? null;
    if ($limit === null) {
        bvg_out(['ok' => false, 'error' => 'bad_request'], 400);
    }
    if (!bv_rate_hit($pdo, 'bvg_' . $action, 'u:' . $accountId, $limit)) {
        bvg_out(['ok' => false, 'error' => 'rate_limited'], 429);
    }
    if (str_starts_with($action, 'exam_') && !bvx_ready($pdo)) {
        bvg_out(['ok' => false, 'error' => 'unavailable'], 503);
    }
    switch ($action) {
        case 'shift_start':
            bvg_out(['ok' => true, 'token' => bvg_shift_start($pdo, $accountId)]);

        case 'shift_save':
            $token = $in['token'] ?? null;
            if (!is_string($token) || strlen($token) !== 43 || !is_array($in['log'] ?? null) || !is_bool($in['done'] ?? null)) {
                bvg_out(['ok' => false, 'error' => 'bad_request'], 400);
            }
            $r = bvg_shift_save($pdo, $accountId, $token, $in['log'], $in['done']);
            bvg_out($r + ['state' => bvg_state($pdo, $accountId)], $r['ok'] ? 200 : (isset($r['wait']) ? 409 : 422));

        case 'import':
            $r = is_array($in['guest'] ?? null) ? bvg_import($pdo, $accountId, $in['guest']) : ['ok' => false, 'error' => 'bad_request'];
            bvg_out($r + ['state' => bvg_state($pdo, $accountId)], $r['ok'] ? 200 : 422);

        case 'prefs':
            bvg_save_prefs($pdo, $accountId, $in['prefs'] ?? null, $in['seen'] ?? null);
            bvg_out(['ok' => true]);

        case 'exam_train':
            bvx_save_train($pdo, $accountId, is_array($in['train'] ?? null) ? $in['train'] : []);
            bvg_out(['ok' => true, 'state' => bvg_state($pdo, $accountId)]);

        case 'exam_result':
            $r = bvx_save_result($pdo, $accountId, is_string($in['key'] ?? null) ? $in['key'] : '', $in);
            bvg_out($r + ['state' => bvg_state($pdo, $accountId)], $r['ok'] ? 200 : 422);

        case 'exam_merge':
            $r = is_array($in['exam'] ?? null) ? bvx_merge($pdo, $accountId, $in['exam']) : ['ok' => false, 'error' => 'impossible'];
            bvg_out($r + ['state' => bvg_state($pdo, $accountId)], $r['ok'] ? 200 : 422);

        case 'nick':
            $r = bv_nick_set($pdo, $accountId, is_string($in['nickname'] ?? null) ? $in['nickname'] : '', ($in['confirm'] ?? null) === true, null);
            if (!$r['ok'] && $lang === 'en') {
                $r['message'] = bv_tr_many([(string) $r['message']], 'en')[$r['message']] ?? 'This nickname does not work. Please try another one.';
            }
            bvg_out(array_intersect_key($r, ['ok' => 1, 'error' => 1, 'message' => 1, 'nickname' => 1]));   // відмова — звичайна підказка у формі, не помилка HTTP
    }
} catch (Throwable $e) {
    error_log('[bugville] places api ' . $action . ': ' . get_class($e) . ' ' . $e->getMessage());
    bvg_out(['ok' => false, 'error' => 'unavailable'], 503);
}
