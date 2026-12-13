<?php

declare(strict_types=1);

/**
 * AI LAB HUB — розбір черги автоперекладу сайту (Gemini → запасний Google Translate), кожні 5 хв.
 *   php /home/gu621051/ailabhub-directory.com/www/cron/translate-queue.php
 * Ліміти — config/translation-settings.php (run_max_chars за запуск, daily_max_chars за добу). Журнал — cron_runs,
 * витрати — translation_usage_log (адмінка crm-translations.php). Ручний запуск і наповнення мови — tools/translate-queue.php.
 */

require __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../app/translate-worker.php';

exit(promo_cron_run('translate-queue', 280, static function (PDO $pdo): string {
    $s = tr_queue_process(['limit_rows' => 1500]);

    return sprintf('rows %d, done %d, failed %d, deferred %d, chars %d%s', $s['rows'], $s['done'], $s['failed'],
        $s['skipped_budget'], $s['chars'], $s['stopped'] ? ', stop: ' . $s['stopped'] : '');
}, true));
