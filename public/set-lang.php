<?php

declare(strict_types=1);

/**
 * AI LAB HUB — збереження мови інтерфейсу для перемикача UA/EN (app/lang-switch.php).
 *
 * POST lang=<код активної мови> → сесія + кукі alh_lang (рік; працює й для гостей) → JSON {ok, lang}.
 * Жодних перенаправлень: сторінка, з якої натиснули перемикач, сама перезавантажується за ТІЄЮ Ж
 * адресою (або змінює тексти на місці — сторінка місії Багвіля). GET → 405.
 */

require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/translations.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['ok' => false, 'error' => 'method']);
    exit;
}

$lang = $_POST['lang'] ?? '';
if (!is_string($lang) || !set_lang($lang)) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'lang']);
    exit;
}

echo json_encode(['ok' => true, 'lang' => current_lang()]);
