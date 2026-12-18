<?php

declare(strict_types=1);

/**
 * AI LAB HUB — донати.
 *
 * Публікуються посилання на банку monobank і (з 2026-12-18, рішення власниці) номер
 * картки monobank з підписом отримувача — лише якщо номер заповнено й увімкнено прапорець
 * donate_show_card. IBAN, SWIFT тощо на сайті не показуються й формою не редагуються.
 * Будь-яку зміну налаштувань пишемо в admin_audit_log — ЛИШЕ факт (хто, коли, які ключі),
 * значення ніколи (app/admin-audit.php).
 *
 * Значення живуть в одному місці — таблиці site_settings (ключі donate_*), яку
 * не чіпають ні релізи (scripts/build-deploy.ps1 не містить config/ і жодних
 * значень), ні SQL-міграції (лише INSERT IGNORE для відсутніх ключів). Вводить
 * їх адмін у кабінеті (розділ «Донати»). Жодних реальних значень у коді, git чи SQL.
 *
 * Сторінка — public/donate.php, адмінка — app/donations-admin.php,
 * обробник форми — public/donations-admin-action.php,
 * перевірка «наживо» — scripts/check-donate-live.php.
 */

require_once __DIR__ . '/site-settings.php';
require_once __DIR__ . '/admin-audit.php';

/**
 * Поля, які редагує форма й читає сторінка (ключ site_settings → правило).
 * Інші старі ключі donate_* (IBAN, SWIFT…) у БД не зачіпаються: форма їх
 * не перезаписує, сторінка не показує.
 */
const DONATE_FIELDS = [
    'donate_enabled'     => 'flag',
    'donate_jar_url'     => 'jar',
    'donate_show_qr'     => 'flag',
    'donate_card_number' => 'card',
    'donate_show_card'   => 'flag',
    'donate_card_holder' => 'text:100',
    'donate_text_uk'     => 'longtext:2000',
    'donate_text_en'     => 'longtext:2000',
];

/**
 * Поля картки зберігаються ЛИШЕ якщо форма надіслала маркер donate_card_form=1:
 * стара/закешована форма без цих полів (або будь-який інший виклик donate_validate)
 * не може «тихо» затерти номер порожнім значенням.
 */
const DONATE_CARD_FIELDS = ['donate_card_number', 'donate_show_card', 'donate_card_holder'];

/** Лише цифри. */
function donate_digits(string $s): string
{
    return preg_replace('/\D+/', '', $s) ?? '';
}

/** Номер у вигляді «dddd dddd dddd dddd» (для показу й зберігання). */
function donate_card_format(string $digits): string
{
    return trim(implode(' ', str_split($digits, 4)));
}

/** Формат номера картки: лише цифри й пробіли, рівно 16 цифр. */
function donate_card_ok(string $raw): bool
{
    return preg_match('/^[\d ]+$/', $raw) === 1 && preg_match('/^\d{16}$/', donate_digits($raw)) === 1;
}

/** Контрольна сума Луна (лише для попередження, не блокує збереження). */
function donate_luhn_ok(string $digits): bool
{
    if (!preg_match('/^\d{13,19}$/', $digits)) {
        return false;
    }
    $sum = 0;
    $double = false;
    for ($i = strlen($digits) - 1; $i >= 0; $i--) {
        $d = (int) $digits[$i];
        if ($double) {
            $d *= 2;
            if ($d > 9) {
                $d -= 9;
            }
        }
        $sum += $d;
        $double = !$double;
    }

    return $sum % 10 === 0;
}

/** Дозволені хости посилання на банку. */
const DONATE_JAR_HOSTS = ['send.monobank.ua', 'monobank.ua'];

/** Чи це коректне посилання на банку monobank (https, хост зі списку, без логіна/пробілів/лапок). */
function donate_jar_url_ok(string $url): bool
{
    if ($url === '' || mb_strlen($url) > 500 || preg_match('/[\s<>"\'\\\\]/', $url)) {
        return false;
    }
    $p = parse_url($url);
    if (!is_array($p) || strtolower((string) ($p['scheme'] ?? '')) !== 'https'
        || isset($p['user']) || isset($p['pass']) || isset($p['port'])) {
        return false;
    }

    return in_array(strtolower((string) ($p['host'] ?? '')), DONATE_JAR_HOSTS, true);
}

/**
 * Перевірити й нормалізувати форму адмінки.
 *
 * @return array{0:array<string,string>,1:list<string>,2:list<string>} [значення для збереження, помилки, зауваження]
 */
function donate_validate(array $in): array
{
    $values = [];
    $errors = [];
    $notes = [];
    $labels = donate_field_labels();
    $withCard = ($in['donate_card_form'] ?? '') === '1';
    foreach (DONATE_FIELDS as $key => $rule) {
        if (!$withCard && in_array($key, DONATE_CARD_FIELDS, true)) {
            continue;   // форма без полів картки — номер не чіпаємо
        }
        $raw = trim(str_replace("\r\n", "\n", is_string($in[$key] ?? null) ? $in[$key] : ''));
        [$type, $max] = array_pad(explode(':', $rule, 2), 2, null);
        $label = $labels[$key] ?? $key;

        if ($type === 'flag') {
            $values[$key] = !empty($in[$key]) ? '1' : '0';
            continue;
        }
        if ($raw === '') {
            $values[$key] = '';
            continue;
        }
        if (!mb_check_encoding($raw, 'UTF-8')) {
            $errors[] = "{$label}: текст містить некоректні символи (кодування). Введіть його ще раз.";
            continue;
        }
        if ($type === 'card') {
            if (!donate_card_ok($raw)) {
                $errors[] = "{$label}: потрібно 16 цифр (дозволено лише цифри й пробіли).";
                continue;
            }
            $digits = donate_digits($raw);
            if (!donate_luhn_ok($digits)) {
                $notes[] = "{$label}: контрольна сума (Луна) не збігається — перевірте, чи немає помилки в цифрах.";
            }
            $values[$key] = donate_card_format($digits);
            continue;
        }
        if ($type === 'text') {
            $txt = trim(strip_tags($raw));
            if (mb_strlen($txt) > (int) $max || preg_match('/[\n\t]/', $txt)) {
                $errors[] = "{$label}: один рядок, не довше {$max} символів.";
                continue;
            }
            $values[$key] = $txt;
            continue;
        }
        if ($type === 'jar') {
            if (!donate_jar_url_ok($raw)) {
                $errors[] = "{$label}: потрібна повна адреса https:// на send.monobank.ua або monobank.ua.";
                continue;
            }
            $values[$key] = $raw;
            continue;
        }
        // longtext
        $txt = strip_tags($raw);
        if (mb_strlen($txt) > (int) $max) {
            $errors[] = "{$label}: не довше {$max} символів.";
            continue;
        }
        $values[$key] = $txt;
    }

    if (!empty($values['donate_show_card']) && $values['donate_show_card'] === '1' && ($values['donate_card_number'] ?? '') === '' && $errors === []) {
        $notes[] = 'Показ номера ввімкнено, але номер порожній — блок картки на сторінці не з\'явиться.';
    }

    return [$values, $errors, $notes];
}

/** @return array<string,string> */
function donate_field_labels(): array
{
    return [
        'donate_enabled' => 'Увімкнути сторінку донатів',
        'donate_jar_url' => 'Посилання на банку monobank',
        'donate_show_qr' => 'Показувати QR-код для посилання',
        'donate_card_number' => 'Номер картки (відображається публічно)',
        'donate_show_card' => 'Показувати номер на сторінці донатів',
        'donate_card_holder' => 'Отримувач (підпис під номером)',
        'donate_text_uk' => 'Додатковий текст (UA)',
        'donate_text_en' => 'Додатковий текст (EN)',
    ];
}

/** Поточні значення (з порожніми за замовчуванням). @return array<string,string> */
function donate_config(PDO $pdo): array
{
    $all = site_settings($pdo);
    $out = [];
    foreach (array_keys(DONATE_FIELDS) as $k) {
        $out[$k] = (string) ($all[$k] ?? '');
    }

    return $out;
}

/**
 * Стан налаштування без значень: для сторінки «Стан сайту» в CRM і перевірок.
 *
 * card: 'заповнено' | 'порожньо' | 'некоректне'; card_shown — номер справді показується на сторінці;
 * card_was_filled — у журналі аудиту є збереження непорожнього номера, а зараз він порожній.
 *
 * @return array{configured:bool,enabled:bool,jar:string,card:string,card_shown:bool,card_was_filled:bool,card_cleared_outside:bool}
 *         jar: 'є' | 'порожнє' | 'відсутнє' | 'некоректне'
 */
function donate_status(PDO $pdo): array
{
    $all = site_settings($pdo);
    $cardRaw = trim((string) ($all['donate_card_number'] ?? ''));
    $card = $cardRaw === '' ? 'порожньо' : (donate_card_ok($cardRaw) ? 'заповнено' : 'некоректне');
    $cardShown = $card === 'заповнено' && ($all['donate_show_card'] ?? '') === '1';
    $wasFilled = false;
    $clearedOutside = false;
    if ($card === 'порожньо') {
        $last = admin_audit_last($pdo, 'donate_card_number');
        $wasFilled = $last !== null;                                  // колись номер зберігали
        $clearedOutside = $last !== null && $last['detail'] !== 'cleared';   // і очищено НЕ через форму
    }
    $enabled = ($all['donate_enabled'] ?? '') === '1';
    if (!array_key_exists('donate_jar_url', $all)) {
        $jar = 'відсутнє';
    } elseif (trim($all['donate_jar_url']) === '') {
        $jar = 'порожнє';
    } elseif (!donate_jar_url_ok(trim($all['donate_jar_url']))) {
        $jar = 'некоректне';
    } else {
        $jar = 'є';
    }

    return [
        'configured' => $enabled && ($jar === 'є' || $cardShown),
        'enabled' => $enabled,
        'jar' => $jar,
        'card' => $card,
        'card_shown' => $cardShown,
        'card_was_filled' => $wasFilled,
        'card_cleared_outside' => $clearedOutside,
    ];
}

/** HTML-попередження для адмінки, якщо донати не налаштовані ('' — усе гаразд). */
function donate_status_warning_html(PDO $pdo): string
{
    $s = donate_status($pdo);
    $html = '';
    if ($s['card_was_filled']) {
        $html .= '<p class="dn-warn" role="alert" style="margin:0 0 12px;padding:10px 14px;border-radius:10px;'
            . 'background:rgba(248,113,113,.18);border:1px solid rgba(248,113,113,.65);color:#fff;">'
            . '⚠ <strong>Номер картки порожній (раніше було заповнено)</strong>'
            . ($s['card_cleared_outside']
                ? ' — очищено не через цю форму (імпорт, синхронізація або ручна зміна бази). Введіть номер ще раз у '
                : ' — його очистили через форму. Якщо це помилка, введіть номер ще раз у ')
            . '<a href="account.php#acc-donate" style="color:#ffe08a">Кабінет → Донати</a>.</p>';
    }
    if ($s['configured']) {
        return $html;
    }
    $why = [];
    if (!$s['enabled']) {
        $why[] = 'сторінку вимкнено';
    }
    if ($s['jar'] !== 'є') {
        $why[] = 'посилання на банку: ' . $s['jar'];
    }
    if (!$s['card_shown']) {
        $why[] = 'номер картки: ' . ($s['card'] === 'заповнено' ? 'показ вимкнено' : $s['card']);
    }

    return $html . '<p class="dn-warn" role="alert" style="margin:0 0 12px;padding:10px 14px;border-radius:10px;'
        . 'background:rgba(251,191,36,.16);border:1px solid rgba(251,191,36,.6);color:#fff;">'
        . '⚠ <strong>Донати не налаштовано</strong> (' . htmlspecialchars(implode(', ', $why), ENT_QUOTES)
        . '): на <a href="donate.php" style="color:#ffe08a">donate.php</a> відвідувачі бачать «Скоро». '
        . 'Вставте посилання або номер картки в <a href="account.php#acc-donate" style="color:#ffe08a">Кабінет → Донати</a>.</p>';
}

/** Актуальна роль admin за БД. */
function donate_is_admin(PDO $pdo, ?int $userId): bool
{
    if ($userId === null) {
        return false;
    }
    $st = $pdo->prepare('SELECT role FROM users WHERE id = :u');
    $st->execute([':u' => $userId]);

    return $st->fetchColumn() === 'admin';
}

function donate_csrf_token(): string
{
    if (empty($_SESSION['donate_csrf']) || !is_string($_SESSION['donate_csrf'])) {
        $_SESSION['donate_csrf'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['donate_csrf'];
}

function donate_csrf_verify(): bool
{
    $sent = $_POST['csrf'] ?? '';

    return is_string($sent) && $sent !== '' && hash_equals(donate_csrf_token(), $sent);
}
