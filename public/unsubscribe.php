<?php

declare(strict_types=1);

/**
 * AI LAB HUB — відписка від листів аутрічу: unsubscribe.php?t=TOKEN.
 *
 *   GET  — сторінка з однією кнопкою «Відписатися» (GET нічого не змінює: поштові сканери посилань не відписують);
 *   POST — відписка (кнопка на сторінці або List-Unsubscribe-Post: One-Click від поштового клієнта, RFC 8058).
 * Токен одноразовий і з терміном дії; адреса й домен потрапляють у список заборон, лід — «Відписались».
 * Сторінка не розкриває, кому належить токен. Мова — з інтерфейсу (?lang=en / сесія), за замовчуванням українська.
 */

require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/translations.php';
require_once __DIR__ . '/../app/outreach-mail.php';

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/database.php';

header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
$raw = is_string($_GET['t'] ?? null) ? (string) $_GET['t'] : (is_string($_POST['t'] ?? null) ? (string) $_POST['t'] : '');
$txPairs = lang_pairs('unsubscribe');
$tx = static fn(string $key): string => htmlspecialchars(tr_pair($txPairs[$key]), ENT_QUOTES);
$state = 'form';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $state = omail_unsubscribe($pdo, $raw);
    if (stripos((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/x-www-form-urlencoded') !== false && ($_POST['List-Unsubscribe'] ?? '') === 'One-Click') {
        http_response_code(in_array($state, ['ok', 'already'], true) ? 200 : 400);   // відповідь поштовому клієнту
        exit;
    }
} else {
    $t = omail_token_find($pdo, $raw, 'unsub');
    if ($t === null) {
        $state = 'invalid';
    } elseif ($t['used_at'] !== null) {
        $state = 'already';
    } elseif (strtotime($t['expires_at'] . ' UTC') < time()) {
        $state = 'expired';
    }
}
$contact = 'partners.ailabhub.directory@gmail.com';
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars(current_lang(), ENT_QUOTES) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <title><?= $tx('unsubscribe') ?> — AI LAB HUB</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; font-family: "Segoe UI", Roboto, Arial, sans-serif; color: #fff; line-height: 1.6;
               background: linear-gradient(160deg, #00032c 0%, #2116ad 100%); background-attachment: fixed; }
        main { max-width: 560px; margin: 0 auto; padding: 72px 16px; text-align: center; }
        h1 { font-size: clamp(1.4rem, 5vw, 2rem); margin: 0 0 14px; }
        p { color: rgba(255, 255, 255, 0.8); }
        a { color: #bcd0ff; overflow-wrap: anywhere; }
        button { margin-top: 12px; padding: 12px 28px; border: 0; border-radius: 999px; font-size: 1rem; font-weight: 700; cursor: pointer;
                 background: #5b8cff; color: #fff; }
        button:hover, button:focus-visible { background: #7aa2ff; }
    </style>
</head>
<body>
<?php require_once __DIR__ . '/../app/lang-switch.php'; lang_switch_bar(); // перемикач мови UA/EN (сторінка без спільного підвалу) ?>
<main>
    <?php if ($state === 'form'): ?>
        <h1><?= $tx('unsubscribe_from_ai_lab_hub') ?></h1>
        <p><?= $tx('click_the_button_and_we') ?></p>
        <form method="post" action="unsubscribe.php">
            <input type="hidden" name="t" value="<?= htmlspecialchars($raw, ENT_QUOTES) ?>">
            <button type="submit"><?= $tx('unsubscribe_2') ?></button>
        </form>
    <?php elseif ($state === 'ok' || $state === 'already'): ?>
        <h1><?= $tx('you_have_been_unsubscribed') ?></h1>
        <p><?= $tx('we_will_not_send_any') ?></p>
    <?php elseif ($state === 'expired'): ?>
        <h1><?= $tx('this_link_has_expired') ?></h1>
        <p><?= $tx('please_write_to_us_at') ?> <a href="mailto:<?= $contact ?>?subject=unsubscribe"><?= $contact ?></a> <?= $tx('and_we_will_remove_your') ?></p>
    <?php else: ?>
        <h1><?= $tx('invalid_link') ?></h1>
        <p><?= $tx('to_unsubscribe_write_to_us') ?> <a href="mailto:<?= $contact ?>?subject=unsubscribe"><?= $contact ?></a>.</p>
    <?php endif; ?>
    <p><a href="index.php">AI LAB HUB</a></p>
</main>
</body>
</html>
