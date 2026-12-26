<?php

declare(strict_types=1);

/**
 * AI LAB HUB — підтвердження перегляду справжнім браузером (скрипт із підвалу, app/analytics.php).
 * POST v=<підписаний номер рядка page_views>. Завжди 204; сесію не відкриває.
 */

require_once __DIR__ . '/../app/csrf.php';
require_once __DIR__ . '/../app/analytics.php';

http_response_code(204);
header('Cache-Control: no-store');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !is_string($_POST['v'] ?? null) || !csrf_same_origin()) {
    exit;
}
try {
    analytics_confirm_view(require __DIR__ . '/../config/database.php', $_POST['v']);
} catch (Throwable $e) {
    error_log('[seen] ' . $e->getMessage());
}
