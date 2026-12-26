<?php

declare(strict_types=1);

/**
 * AI LAB HUB — щоденне прибирання файлів сесій без входу (app/session-policy.php), раз на добу.
 *   php /home/gu621051/ailabhub-directory.com/www/cron/sessions-gc.php
 * Видаляє файли storage/sessions без user_id і без bv_guest, яких не чіпали понад SESSION_ANON_MAX_AGE (3 доби),
 * і порожні файли, старші за годину. Сесії з входом не чіпає. Журнал — cron_runs і storage/logs/cron.log
 * (лише лічильники, без id сесій).
 */

require __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../app/session-policy.php';

exit(promo_cron_run('sessions-gc', 280, static function (PDO $pdo): string {
    $s = session_gc_anonymous(__DIR__ . '/../storage/sessions');

    return sprintf('scanned %d, deleted %d, kept: login/guest %d, fresh %d, errors %d',
        $s['scanned'], $s['deleted'], $s['kept_valuable'], $s['kept_fresh'], $s['errors']);
}));
