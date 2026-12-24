<?php

declare(strict_types=1);

/**
 * AI LAB HUB — керування перекладом: налаштування провайдерів (config/translation.php), увімкнені мови,
 * місячний лічильник символів (translation_usage), стан провайдерів і пауза після збоїв (translation_provider_state),
 * кнопка «Вимкнути переклад».
 *
 * config/translation.php — у .gitignore, на хостингу заповнюється вручну (шаблон — config/translation.example.php).
 * Старий формат (файл повертає рядок — ключ Google) теж читається: тоді provider = google, fallback = none.
 * Таблиць ще нема (міграцію № 49 не застосовано) — переклад не запускається взагалі: не знаємо, скільки витрачено,
 * отже не ризикуємо (сайт показує оригінал).
 */

/** Мови сайту за замовчуванням: лише українська й англійська. */
const TR_DEFAULT_ENABLED_LANGS = ['uk', 'en'];

/** Налаштування перекладу (config/translation.php + значення за замовчуванням), один раз за запит. */
function tr_provider_config(bool $reload = false): array
{
    static $cfg = null;
    if ($cfg === null || $reload) {
        $f = __DIR__ . '/../../config/translation.php';
        $raw = is_file($f) ? require $f : [];
        if (is_string($raw)) {
            // Старий формат: файл повертав лише ключ Google Cloud Translation.
            $raw = ['provider' => 'google', 'fallback' => 'none', 'google' => ['api_key' => $raw]];
        }
        $raw = is_array($raw) ? $raw : [];
        $def = [
            'provider' => 'deepl',
            'fallback' => 'google',
            'enabled_languages' => TR_DEFAULT_ENABLED_LANGS,
            'default_lang' => 'uk',
            'deepl' => ['api_key' => '', 'endpoint' => 'https://api-free.deepl.com', 'en_variant' => 'EN-US', 'monthly_limit_chars' => 400000, 'timeout' => 30],
            'google' => ['api_key' => '', 'monthly_limit_chars' => 400000, 'timeout' => 30],
            'gemini' => ['api_key' => '', 'monthly_limit_chars' => 400000],
            'failures_before_pause' => 2,
            'pause_seconds' => 3600,
            'warn_percent' => 80,
        ];
        $cfg = $def;
        foreach ($raw as $k => $v) {
            $cfg[$k] = is_array($v) && isset($def[$k]) && is_array($def[$k]) && !array_is_list($def[$k]) ? $v + $def[$k] : $v;
        }
        $cfg['provider'] = strtolower(trim((string) $cfg['provider']));
        $cfg['fallback'] = strtolower(trim((string) $cfg['fallback']));
    }
    if (PHP_SAPI === 'cli' && isset($GLOBALS['tr_test_provider_config']) && is_array($GLOBALS['tr_test_provider_config'])) {
        return array_replace_recursive($cfg, $GLOBALS['tr_test_provider_config']);
    }

    return $cfg;
}

/**
 * Коди мов, які сайт показує (перемикач, ?lang=, hreflang, черга): enabled_languages з config/translation.php,
 * за замовчуванням ['uk', 'en']. Мова оригіналу — завжди перша.
 *
 * @return list<string>
 */
function tr_enabled_codes(): array
{
    $list = tr_provider_config()['enabled_languages'] ?? TR_DEFAULT_ENABLED_LANGS;
    $list = is_array($list) ? $list : TR_DEFAULT_ENABLED_LANGS;
    $out = [];
    foreach ($list as $c) {
        $c = strtolower(trim((string) $c));
        if (preg_match('/^[a-z]{2,3}(-[a-z0-9]{2,8})?$/', $c) === 1 && !in_array($c, $out, true)) {
            $out[] = $c;
        }
    }
    $src = function_exists('translation_source_lang') ? translation_source_lang() : 'uk';
    if (!in_array($src, $out, true)) {
        array_unshift($out, $src);
    }

    return $out;
}

/** Мова за замовчуванням (сайт без вибору / невідомий ?lang=). */
function tr_default_lang(): string
{
    $d = strtolower((string) (tr_provider_config()['default_lang'] ?? 'uk'));

    return in_array($d, tr_enabled_codes(), true) ? $d : tr_enabled_codes()[0];
}

/** Ланцюжок провайдерів: основний, потім запасний (без повторів і без «none»). @return list<string> */
function tr_provider_chain(): array
{
    $cfg = tr_provider_config();
    $out = [];
    foreach ([$cfg['provider'], $cfg['fallback']] as $p) {
        if ($p !== '' && $p !== 'none' && in_array($p, ['deepl', 'google', 'gemini'], true) && !in_array($p, $out, true)) {
            $out[] = $p;
        }
    }

    return $out;
}

/** Місячний ліміт символів провайдера (0 — провайдер не використовується). */
function tr_monthly_limit(string $provider): int
{
    $cfg = tr_provider_config();

    return max(0, (int) ($cfg[$provider]['monthly_limit_chars'] ?? 0));
}

/** Поточний місяць (UTC), РРРР-ММ. Тести підставляють власний, щоб не чіпати справжній лічильник. */
function tr_month(): string
{
    if (PHP_SAPI === 'cli' && isset($GLOBALS['tr_test_month']) && is_string($GLOBALS['tr_test_month'])) {
        return $GLOBALS['tr_test_month'];
    }

    return gmdate('Y-m');
}

/** Ключ стану в translation_provider_state (тести працюють у власному просторі «t:…»). */
function tr_state_key(string $provider): string
{
    return PHP_SAPI === 'cli' && !empty($GLOBALS['tr_test_ns']) ? 't:' . $provider : $provider;
}

/**
 * Використано символів цього місяця провайдером. null — таблиці нема / БД недоступна (тоді переклад не запускаємо).
 */
function tr_usage_month(string $provider, ?string $month = null): ?int
{
    try {
        $st = tr_pdo()->prepare('SELECT chars FROM translation_usage WHERE month = :m AND provider = :p');
        $st->execute([':m' => $month ?? tr_month(), ':p' => tr_state_key($provider)]);
        $v = $st->fetchColumn();

        return $v === false ? 0 : (int) $v;
    } catch (Throwable $e) {
        return null;
    }
}

/** Додає фактично відправлені символи до місячного лічильника. */
function tr_usage_add(string $provider, int $chars, bool $ok): void
{
    try {
        tr_pdo()->prepare('INSERT INTO translation_usage (month, provider, chars, requests, errors, updated_at)
                           VALUES (:m, :p, :c, 1, :e, :u)
                           ON DUPLICATE KEY UPDATE chars = chars + VALUES(chars), requests = requests + 1,
                                                   errors = errors + VALUES(errors), updated_at = VALUES(updated_at)')
            ->execute([':m' => tr_month(), ':p' => tr_state_key($provider), ':c' => max(0, $chars), ':e' => $ok ? 0 : 1, ':u' => gmdate('Y-m-d H:i:s')]);
    } catch (Throwable $e) {
        error_log('[translate] usage counter: ' . get_class($e));
    }
}

/** Чи вміщаються ще $chars символів у місячний ліміт провайдера. Невідомо скільки витрачено — ні. */
function tr_limit_allows(string $provider, int $chars): bool
{
    $limit = tr_monthly_limit($provider);
    $used = tr_usage_month($provider);

    return $limit > 0 && $used !== null && $used + $chars <= $limit;
}

/** Стан провайдера (або '_all' — увесь переклад). @return array<string, mixed> */
function tr_state(string $provider): array
{
    $def = ['fail_count' => 0, 'paused_until' => null, 'disabled' => 0, 'last_error' => null, 'last_error_at' => null, 'last_ok_at' => null];
    try {
        $st = tr_pdo()->prepare('SELECT fail_count, paused_until, disabled, last_error, last_error_at, last_ok_at FROM translation_provider_state WHERE provider = :p');
        $st->execute([':p' => tr_state_key($provider)]);
        $r = $st->fetch(PDO::FETCH_ASSOC);

        return $r === false ? $def : $r + $def;
    } catch (Throwable $e) {
        return $def + ['missing' => true];
    }
}

/** @param array<string, mixed> $set */
function tr_state_save(string $provider, array $set): void
{
    $cols = ['fail_count', 'paused_until', 'disabled', 'last_error', 'last_error_at', 'last_ok_at'];
    $set = array_intersect_key($set, array_flip($cols));
    if ($set === []) {
        return;
    }
    $names = array_keys($set);
    $sql = 'INSERT INTO translation_provider_state (provider, ' . implode(', ', $names) . ', updated_at) VALUES (:p, '
        . implode(', ', array_map(static fn(string $n): string => ':' . $n, $names)) . ', :u) ON DUPLICATE KEY UPDATE '
        . implode(', ', array_map(static fn(string $n): string => $n . ' = VALUES(' . $n . ')', $names)) . ', updated_at = VALUES(updated_at)';
    $params = [':p' => tr_state_key($provider), ':u' => gmdate('Y-m-d H:i:s')];
    foreach ($set as $k => $v) {
        $params[':' . $k] = $v;
    }
    try {
        tr_pdo()->prepare($sql)->execute($params);
    } catch (Throwable $e) {
        error_log('[translate] provider state: ' . get_class($e));
    }
}

/** Провайдер (чи '_all') на паузі після збоїв. */
function tr_paused(string $provider): bool
{
    $u = tr_state($provider)['paused_until'] ?? null;

    return is_string($u) && $u !== '' && $u > gmdate('Y-m-d H:i:s');
}

/**
 * Збій провайдера: лічильник поспіль +1; після failures_before_pause збоїв — пауза на pause_seconds і запис у журнал
 * (лише назва, вид збою й код — без тексту й ключів).
 */
function tr_state_fail(string $provider, string $kind, string $msg): void
{
    $cfg = tr_provider_config();
    $s = tr_state($provider);
    $n = (int) $s['fail_count'] + 1;
    $set = ['fail_count' => $n, 'last_error' => mb_substr($kind . ': ' . $msg, 0, 255), 'last_error_at' => gmdate('Y-m-d H:i:s')];
    if ($n >= max(1, (int) $cfg['failures_before_pause'])) {
        $set['paused_until'] = gmdate('Y-m-d H:i:s', time() + max(60, (int) $cfg['pause_seconds']));
        $set['fail_count'] = 0;
        error_log('[translate] ' . $provider . ' paused for ' . (int) $cfg['pause_seconds'] . ' s after ' . $n . ' failures in a row (' . $kind . ')');
    }
    tr_state_save($provider, $set);
}

function tr_state_ok(string $provider): void
{
    $s = tr_state($provider);
    if ((int) $s['fail_count'] !== 0 || empty($s['last_ok_at']) || $s['last_ok_at'] < gmdate('Y-m-d H:i:s', time() - 300)) {
        tr_state_save($provider, ['fail_count' => 0, 'last_ok_at' => gmdate('Y-m-d H:i:s')]);
    }
}

/** Кнопка «Вимкнути переклад» в адмінці (стан '_all'.disabled). */
function tr_translation_switched_off(): bool
{
    return (int) (tr_state('_all')['disabled'] ?? 0) === 1;
}

function tr_set_switched_off(bool $off): void
{
    tr_state_save('_all', ['disabled' => $off ? 1 : 0, 'paused_until' => null, 'fail_count' => 0]);
}

/** Чи таблиці міграції № 49 на місці. */
function tr_control_ready(): bool
{
    static $ok = null;
    if ($ok === null) {
        try {
            tr_pdo()->query('SELECT 1 FROM translation_usage LIMIT 1');
            tr_pdo()->query('SELECT 1 FROM translation_provider_state LIMIT 1');
            $ok = true;
        } catch (Throwable $e) {
            $ok = false;
        }
    }

    return $ok;
}

/**
 * Зведення для адмінки: провайдери, ключі (маска), використано / ліміт, %, пауза, остання помилка.
 * @return array<string, mixed>
 */
function tr_status_summary(): array
{
    $cfg = tr_provider_config();
    $rows = [];
    foreach (['deepl', 'google', 'gemini'] as $p) {
        $prov = tr_provider($p);
        $limit = tr_monthly_limit($p);
        $used = tr_usage_month($p) ?? 0;
        $st = tr_state($p);
        $key = (string) ($cfg[$p]['api_key'] ?? '');
        $rows[$p] = [
            'role' => $cfg['provider'] === $p ? 'основний' : ($cfg['fallback'] === $p ? 'запасний' : '—'),
            'configured' => $prov !== null && $prov->configured(),
            'key_mask' => $p === 'gemini' && tr_gemini_key() === '' && tr_key_usable($key) ? 'той самий, що в Елі — не використовується' : tr_mask_key($key),
            'used' => $used,
            'limit' => $limit,
            'pct' => $limit > 0 ? (int) floor($used * 100 / $limit) : 0,
            'paused_until' => tr_paused($p) ? $st['paused_until'] : null,
            'last_error' => $st['last_error'],
            'last_error_at' => $st['last_error_at'],
            'last_ok_at' => $st['last_ok_at'],
        ];
    }
    $all = tr_state('_all');

    return [
        'ready' => tr_control_ready(),
        'provider' => $cfg['provider'],
        'fallback' => $cfg['fallback'],
        'chain' => tr_provider_chain(),
        'languages' => tr_enabled_codes(),
        'off' => (int) ($all['disabled'] ?? 0) === 1,
        'paused_until' => tr_paused('_all') ? $all['paused_until'] : null,
        'last_error' => $all['last_error'],
        'warn_percent' => max(1, min(100, (int) $cfg['warn_percent'])),
        'providers' => $rows,
        'month' => tr_month(),
    ];
}
