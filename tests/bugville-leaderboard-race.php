<?php

declare(strict_types=1);

/**
 * Допоміжний процес для tests/bugville-leaderboard-tests.php (перевірка «гонитви»): чекає до спільного моменту старту
 * й викликає bv_lb_build для тестової дати. Друкує JSON із результатом. Лише CLI.
 *   php tests/bugville-leaderboard-race.php <snap_date> <purge_from> <cache_dir> <start_at_unix_float>
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../app/bugville/bv-leaderboard.php';

[$snap, $purgeFrom, $cacheDir, $startAt] = array_slice($argv, 1, 4) + [null, null, null, null];
if (!is_string($snap) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $snap) !== 1) {
    exit(2);
}
$GLOBALS['bv_lb_purge_from'] = (string) $purgeFrom;
$GLOBALS['bv_lb_cache_dir'] = (string) $cacheDir;
$GLOBALS['bv_cfg_override'] = ['bugville_daily_xp_cap' => 300, 'bugville_flag_accounts_per_ip' => 100000, 'bugville_flag_fast_count' => 100000,
    'bugville_flag_same_seq_accounts' => 100000];
$wait = (float) $startAt - microtime(true);
if ($wait > 0) {
    usleep((int) ($wait * 1e6));
}
try {
    echo json_encode(bv_lb_build($pdo, $snap, 'cron'));
} catch (Throwable $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
