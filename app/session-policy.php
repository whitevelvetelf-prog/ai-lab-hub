<?php

declare(strict_types=1);

/**
 * AI LAB HUB — політика файлів сесій (storage/sessions).
 *
 * Проблема (2026-12-19): сесія заводилась для КОЖНОГО відвідувача, а боти (~95 % трафіку) щоразу приходять
 * без кукі — кожен запит лишав новий файл на 30 днів. Тека дійшла до ~199 тис. файлів, ліміт інодів хостингу
 * (200 000) вичерпався: нові файли (сесії, завантаження) не створювались.
 *
 * Два заходи:
 *   1. session_should_skip(): відомий бот / сканер (той самий шаблон, що й у статистиці — analytics_device_class;
 *      але порожній User-Agent сесію отримує) без кукі сесії і з GET/HEAD — сесія не стартує, файл не створюється, кукі не ставиться; $_SESSION — порожній
 *      масив, тож код, що читає чи пише в нього, працює як для нового відвідувача.
 *   2. session_gc_anonymous() (cron/sessions-gc.php, щодня): файли сесій без входу (немає ключа user_id) і без
 *      гостьового прогресу Багвілю (bv_guest), яких не чіпали понад SESSION_ANON_MAX_AGE, видаляються.
 *      Сесії з входом живуть як і раніше — до AUTH_SESSION_LIFETIME (30 днів, стандартний gc PHP).
 */

/** Відомі боти, сканери й HTTP-клієнти (порожній User-Agent — теж бот). */
const SESSION_BOT_UA_RE = '~bot|crawl|spider|slurp|scrap|headless|lighthouse|pagespeed|preview|facebookexternalhit|curl|wget|python|java/|go-http|httpclient|okhttp|axios|node-fetch|monitor|uptime~i';

/** Скільки живе файл сесії без входу й без гостьового прогресу (секунди). */
const SESSION_ANON_MAX_AGE = 3 * 86400;

/** Порожній файл сесії (сесію відкрили, але нічого не записали) — прибирається через годину. */
const SESSION_EMPTY_MAX_AGE = 3600;

function session_is_bot_ua(string $ua): bool
{
    return $ua === '' || preg_match(SESSION_BOT_UA_RE, $ua) === 1;
}

/**
 * Чи не заводити сесію для цього запиту: бот без кукі сесії, лише читання (GET/HEAD).
 * Якщо кукі сесії вже є або це POST — сесія стартує як завжди (нічого не ламаємо тим, хто вже має сесію).
 *
 * @param array<string,mixed> $server
 * @param array<string,mixed> $cookies
 */
function session_should_skip(array $server, array $cookies, string $sessionName): bool
{
    if (isset($cookies[$sessionName]) && (string) $cookies[$sessionName] !== '') {
        return false;
    }
    $method = strtoupper((string) ($server['REQUEST_METHOD'] ?? 'GET'));
    if ($method !== 'GET' && $method !== 'HEAD') {
        return false;
    }

    // Порожній User-Agent тут НЕ підстава: так ходять і власні скрипти/тести (GET форми → POST з токеном) —
    // без сесії токен губився б. Такі сесії прибирає session_gc_anonymous().
    $ua = (string) ($server['HTTP_USER_AGENT'] ?? '');

    return $ua !== '' && session_is_bot_ua($ua);
}

/**
 * Чи варто зберегти файл сесії попри вік: є вхід (user_id) або гостьовий прогрес Багвілю (bv_guest).
 * Формат файлу — стандартний обробник PHP «php»: ключі верхнього рівня записані як «ключ|значення».
 */
function session_file_is_valuable(string $data): bool
{
    return preg_match('~(?:^|[;}])(?:user_id|bv_guest)\|~', $data) === 1;
}

/**
 * Прибрати старі файли сесій без входу. Повертає лічильники (без id сесій і без вмісту).
 *
 * @return array{scanned:int,deleted:int,kept_valuable:int,kept_fresh:int,errors:int}
 */
function session_gc_anonymous(string $dir, ?int $now = null, int $anonMaxAge = SESSION_ANON_MAX_AGE, int $emptyMaxAge = SESSION_EMPTY_MAX_AGE): array
{
    $now ??= time();
    $out = ['scanned' => 0, 'deleted' => 0, 'kept_valuable' => 0, 'kept_fresh' => 0, 'errors' => 0];
    $dh = @opendir($dir);
    if ($dh === false) {
        $out['errors']++;

        return $out;
    }
    while (($name = readdir($dh)) !== false) {
        if (!str_starts_with($name, 'sess_')) {
            continue;
        }
        $path = $dir . '/' . $name;
        $mtime = @filemtime($path);
        $size = @filesize($path);
        if ($mtime === false || $size === false) {
            continue;   // уже видалив стандартний gc або паралельний запит
        }
        $out['scanned']++;
        $age = $now - $mtime;
        if ($size === 0) {
            if ($age <= $emptyMaxAge) {
                $out['kept_fresh']++;
                continue;
            }
        } else {
            if ($age <= $anonMaxAge) {
                $out['kept_fresh']++;
                continue;
            }
            $data = @file_get_contents($path);
            if ($data === false) {
                $out['errors']++;
                continue;
            }
            if (session_file_is_valuable($data)) {
                $out['kept_valuable']++;
                continue;
            }
        }
        if (@unlink($path)) {
            $out['deleted']++;
        } else {
            $out['errors']++;
        }
    }
    closedir($dh);

    return $out;
}
