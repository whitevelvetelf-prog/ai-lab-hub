<?php

declare(strict_types=1);

/**
 * AI LAB HUB — мовонезалежний рушій кешування перекладу.
 *
 * Тут немає жодного хардкоду 'uk' / 'en' — лише читання
 * config/languages.php. Використовується і для контенту з БД
 * (product_translations, pricing_plan_translations), і для статичних
 * написів інтерфейсу (ui_translations, через app/translations.php).
 *
 * Правило кешування, однакове для всіх трьох таблиць:
 *   1. Мова = мова оригіналу (translation_source_lang()) → переклад не
 *      шукається й не кешується взагалі, повертається сам оригінал.
 *   2. Є рядок у таблиці перекладів для (сутність, поле, мова) →
 *      повертається він, байдуже — auto чи manual.
 *   3. Нема рядка → текст стає в чергу (app/translate-engine.php, cron/translate-queue.php:
 *      Gemini, запасний — Google Translate), сторінка показує запасну мову або оригінал.
 *   4. Рядок із source='manual' (вручну вичитаний у CRM) — автопереклад
 *      НІКОЛИ не перезаписує його повторно (INSERT ... ON DUPLICATE KEY
 *      UPDATE нижче лишає manual-рядки недоторканими).
 */

require_once __DIR__ . '/../config/languages.php';

/** Конфіг мов (config/languages.php), прочитаний один раз за запит. */
function languages_config(): array
{
    static $config = null;
    if ($config === null) {
        $config = require __DIR__ . '/../config/languages.php';
    }

    return $config;
}

/** Мова оригіналу контенту (наразі 'uk') — єдине місце, що це знає. */
function translation_source_lang(): string
{
    return languages_config()['source'];
}

/**
 * Увімкнені мови інтерфейсу: код => підпис перемикача (UA, EN, DE…), у порядку показу.
 * Джерело — таблиця languages (прапорець is_enabled, вмикається в адмінці crm-translations.php без зміни коду);
 * до міграції № 47 — config/languages.php.
 */
function active_languages(): array
{
    $out = [];
    foreach (tr_enabled_languages() as $code => $r) {
        $label = (string) ($r['switch_label'] ?? '');
        $out[$code] = $label !== '' ? $label : strtoupper((string) $code);
    }

    return $out;
}

/** Коди активних мов (без підписів) — для перевірки/валідації вибору. */
function active_lang_codes(): array
{
    return array_keys(active_languages());
}

/** Ключ Google Cloud Translation API (config/translation.php → google.api_key; старий формат — рядок). */
function translation_api_key(): string
{
    return trim((string) (tr_provider_config()['google']['api_key'] ?? ''));
}

/**
 * Стара точка входу (scripts/warm-translation-cache.php тощо). З 2026-12-24 нічого не надсилає напряму: іде через
 * tr_translate() — ті самі провайдери, місячний ліміт символів і пауза після збоїв. null — не вдалося (весь пакет).
 *
 * @param list<string> $texts
 * @return list<string>|null
 */
function google_translate_batch(array $texts, string $targetLang, string $sourceLang, string $format = 'text'): ?array
{
    if ($texts === []) {
        return [];
    }
    $res = tr_translate_strict(array_values($texts), $targetLang, $sourceLang, $format);

    return $res === null ? null : array_map('strval', $res);
}

/**
 * Переклад одного тексту (через tr_translate()). null —
 * переклад не вдався (мережа, ключ, порожня відповідь); викликач має
 * показати оригінал, а не порожній текст.
 */
function google_translate_text(string $text, string $targetLang, string $sourceLang): ?string
{
    if (trim($text) === '') {
        return null;
    }

    $batch = google_translate_batch([$text], $targetLang, $sourceLang);
    if ($batch === null || !isset($batch[0]) || $batch[0] === '') {
        return null;
    }

    return $batch[0];
}

/** Чи має таблиця перекладів стовпець source_hash (міграція № 47). Один запит на таблицю за запит. */
function translation_has_hash(PDO $pdo, string $table): bool
{
    static $cache = [];
    if (!isset($cache[$table])) {
        try {
            $cache[$table] = $pdo->query("SHOW COLUMNS FROM {$table} LIKE 'source_hash'")->fetch() !== false;
        } catch (Throwable $e) {
            $cache[$table] = false;
        }
    }

    return $cache[$table];
}

/**
 * Пошук закешованого перекладу в одній з таблиць перекладу.
 *
 * @param array<string, int|string> $keyColumns Стовпці, що ідентифікують
 *        сутність — напр. ['product_id' => 5, 'field_name' => 'short_description']
 *        або ['key_name' => 'nav_home'] для ui_translations.
 * @return array{translated_text: string, source: string, source_hash: ?string}|null
 */
function translation_lookup(PDO $pdo, string $table, array $keyColumns, string $lang): ?array
{
    $conditions = ['lang = :lang'];
    $params = [':lang' => $lang];
    foreach ($keyColumns as $column => $value) {
        $conditions[] = "{$column} = :{$column}";
        $params[":{$column}"] = $value;
    }
    $hashCol = translation_has_hash($pdo, $table) ? 'source_hash' : 'NULL AS source_hash';

    $stmt = $pdo->prepare(
        "SELECT translated_text, source, {$hashCol} FROM {$table} WHERE " . implode(' AND ', $conditions) . ' LIMIT 1'
    );
    $stmt->execute($params);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return $row !== false ? $row : null;
}

/**
 * Кешує переклад. manual-рядки (вичитані вручну в CRM) ніколи не
 * перезаписуються повторним викликом із source='auto' — саме тому
 * автопереклад надалі не затирає вручну виправлений текст.
 *
 * @param array<string, int|string> $keyColumns Те саме, що й у translation_lookup().
 */
function translation_store(PDO $pdo, string $table, array $keyColumns, string $lang, string $text, string $source, ?string $sourceHash = null): void
{
    $columns = $keyColumns;
    $columns['lang'] = $lang;
    $columns['translated_text'] = $text;
    $columns['source'] = $source;
    $withHash = $sourceHash !== null && translation_has_hash($pdo, $table);
    if ($withHash) {
        $columns['source_hash'] = $sourceHash;
    }

    $names = array_keys($columns);
    $placeholders = array_map(static fn (string $name): string => ":{$name}", $names);

    $sql = "INSERT INTO {$table} (" . implode(', ', $names) . ') VALUES (' . implode(', ', $placeholders) . ') '
        . "ON DUPLICATE KEY UPDATE "
        . "translated_text = IF(source = 'manual', translated_text, VALUES(translated_text)), "
        . ($withHash ? "source_hash = IF(source = 'manual', source_hash, VALUES(source_hash)), " : '')
        . "source = IF(source = 'manual', source, VALUES(source))";

    $params = [];
    foreach ($columns as $name => $value) {
        $params[":{$name}"] = $value;
    }

    $pdo->prepare($sql)->execute($params);
}

/**
 * Головна функція: переклад тексту сутності поточною мовою з кешуванням. Відвідувач ніколи не чекає на API.
 *
 * Мова = мова оригіналу → $sourceText без звернення до таблиці.
 * Є переклад → він (ручний — завжди; автоматичний зі зміненим оригіналом — показується, а текст стає в чергу).
 * Нема → текст у чергу (cron/translate-queue.php), а показуємо готовий переклад запасною мовою (fallback_lang,
 * зазвичай EN) або оригінал.
 *
 * @param string|null $hint назва продукту тощо — не перекладається (підказка для Gemini)
 */
function cached_translation(PDO $pdo, string $table, array $keyColumns, string $lang, string $sourceText, string $format = 'text', ?string $hint = null): string
{
    if ($lang === translation_source_lang() || trim($sourceText) === '') {
        return $sourceText;
    }

    $cached = translation_lookup($pdo, $table, $keyColumns, $lang);
    if ($cached !== null && trim($cached['translated_text']) !== '') {
        $h = $cached['source_hash'] ?? null;
        if ($cached['source'] !== 'manual' && $h !== null && $h !== '' && $h !== tr_hash($sourceText)) {
            tr_enqueue($table, $keyColumns, $lang, $sourceText, $format, $hint);   // оригінал змінився — переклад застарів
        }

        return $cached['translated_text'];
    }

    tr_enqueue($table, $keyColumns, $lang, $sourceText, $format, $hint);

    $fb = tr_fallback_lang($lang);
    if ($fb !== null) {
        $alt = translation_lookup($pdo, $table, $keyColumns, $fb);
        if ($alt !== null && trim($alt['translated_text']) !== '') {
            return $alt['translated_text'];
        }
    }

    return $sourceText;
}

require_once __DIR__ . '/translate-engine.php';
