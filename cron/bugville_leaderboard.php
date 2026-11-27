<?php

declare(strict_types=1);

/**
 * AI LAB HUB — щоденний знімок рейтингу гри «Багвіль» (app/bugville/bv-leaderboard.php): позначає підозрілих, рахує
 * рейтинги «тиждень / місяць / за весь час» і зберігає знімок дня; чистить знімки, старші за 14 днів. Журнал — cron_runs.
 *
 *   php /home/gu621051/ailabhub-directory.com/www/cron/bugville_leaderboard.php --token=<bugville_cron_token>
 *   Розклад: 5 0 * * * (00:05 за Europe/Kyiv — пояс панелі adm.tools). --force — перерахувати, навіть якщо знімок дня вже є.
 *
 * Захист: лише командний рядок (з браузера — 404, а каталог cron/ і так поза public/); токен має збігатися з
 * 'bugville_cron_token' у config/bugville.local.php (не в git). Без токена, з неправильним або якщо токен у config
 * не задано — відмова (код виходу 3) і нічого не рахується.
 */

require __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../app/bugville/bv-leaderboard.php';

$opts = getopt('', ['token:', 'force']);
$given = is_string($opts['token'] ?? null) ? (string) $opts['token'] : (string) (getenv('BV_LB_TOKEN') ?: '');
$want = (string) bv_cfg('bugville_cron_token');
if (strlen($want) < 16 || $given === '' || !hash_equals($want, $given)) {
    fwrite(STDERR, "bugville_leaderboard: відмова — потрібен правильний --token (bugville_cron_token у config/bugville.local.php, не коротший за 16 символів)\n");
    exit(3);
}
$force = array_key_exists('force', $opts);

exit(promo_cron_run('bugville-leaderboard', 300, static function (PDO $pdo) use ($force): string {
    $r = bv_lb_build($pdo, bv_lb_today(), 'cron', $force);

    return 'snapshot ' . bv_lb_today() . ': ' . $r['status']
        . ($r['status'] === 'built' ? ', rows ' . $r['rows'] . ', flagged ' . $r['flagged'] . ', purged ' . $r['purged'] : '');
}, true));
