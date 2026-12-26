<?php

declare(strict_types=1);

/**
 * AI LAB HUB — збереження налаштувань донатів (розділ «Донати» в account.php).
 * Зберігаються лише поля DONATE_FIELDS (поля картки — лише з маркером donate_card_form=1);
 * інші ключі donate_* у БД не зачіпаються. Кожна зміна — запис у admin_audit_log БЕЗ значень.
 * Лише POST, лише admin (перевірка за БД), CSRF обов'язковий.
 * Помилка валідації — нічого не зберігається, введене повертається у форму.
 */

require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/donations.php';

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/database.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !donate_is_admin($pdo, auth_user_id())) {
    header('Location: account.php');
    exit;
}

$back = static function (bool $ok, array $msgs): never {
    $_SESSION['donate_flash'] = ['ok' => $ok, 'msgs' => $msgs];
    header('Location: account.php#acc-donate', true, 303);
    exit;
};

if (!donate_csrf_verify()) {
    $back(false, ['Сесія застаріла. Оновіть сторінку й спробуйте ще раз.']);
}

[$values, $errors, $notes] = donate_validate($_POST);
if ($errors !== []) {
    $_SESSION['donate_old'] = array_intersect_key($_POST, DONATE_FIELDS);
    $back(false, $errors);
}

$before = donate_config($pdo);
try {
    site_settings_save($pdo, $values);
    admin_audit_settings($pdo, auth_user_id(), 'donate_settings', $before, $values,
        array_keys(array_filter(DONATE_FIELDS, static fn(string $r): bool => $r === 'flag')));
} catch (Throwable $e) {
    error_log('[donate] save: ' . $e->getMessage());
    $back(false, ['Не вдалося зберегти. Чи застосовано міграцію site_settings?']);
}

$st = donate_status($pdo);
$back(true, array_merge([match (true) {
    !$st['enabled'] => 'Збережено. Сторінка донатів вимкнена — відвідувачі бачать «Скоро».',
    !$st['configured'] => 'Збережено, але немає ні посилання на банку, ні показаного номера картки — відвідувачі бачать «Скоро».',
    default => 'Збережено. Сторінка донатів увімкнена: '
        . implode(', ', array_filter([$st['jar'] === 'є' ? 'кнопка банки' : '', $st['card_shown'] ? 'номер картки' : ''])) . ' показується.',
}], $notes));
