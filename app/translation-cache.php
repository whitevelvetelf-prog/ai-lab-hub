<?php

declare(strict_types=1);

/**
 * AI LAB HUB — дві мови сайту (UA / EN) і збережені англійські тексти.
 *
 * З 2026-12-25 автоматичного перекладу немає: сайт не звертається до жодного сервісу перекладу. Обидві версії
 * публікує редакція:
 *   • інтерфейс — lang/uk.php і lang/en.php (функція t(), app/translations.php);
 *   • картки продуктів — українська в products / pricing_plans, англійська в product_translations /
 *     pricing_plan_translations (lang = 'en'), поля «EN» у CRM;
 *   • категорії — колонки name / name_en; статті блогу — пара файлів content/blog/*-ua.md і *-en.md;
 *   • Marketplace — mp_listing_translations (рядок на мову).
 * Нема англійської — показується українська з позначкою «Available in Ukrainian only» (lang_only_note()).
 *
 * source: 'manual' — текст редакції, 'auto' — збережений результат колишнього автоперекладу (нічого не видалено,
 * у CRM такі тексти можна вичитати й зберегти — тоді вони стають 'manual').
 */

/** Конфіг мов (config/languages.php), прочитаний один раз за запит. */
function languages_config(): array
{
    static $config = null;
    if ($config === null) {
        $config = require __DIR__ . '/../config/languages.php';
    }

    return $config;
}

/** Мова оригіналу контенту ('uk'); вона ж — мова за замовчуванням. */
function translation_source_lang(): string
{
    return (string) languages_config()['source'];
}

/** Мови сайту: код => підпис перемикача (UA, EN), у порядку показу. @return array<string, string> */
function active_languages(): array
{
    return languages_config()['active'];
}

/** @return list<string> */
function active_lang_codes(): array
{
    return array_keys(active_languages());
}

/** Назва мови: рідна (перемикач) або англійська (підказка для Елі). */
function lang_native_name(string $code): string
{
    return ['uk' => 'Українська', 'en' => 'English'][$code] ?? strtoupper($code);
}

function lang_english_name(string $code): string
{
    return ['uk' => 'Ukrainian', 'en' => 'English'][$code] ?? $code;
}

/** Тексти інтерфейсу мовою $lang: масив із lang/<код>.php (один раз за запит). @return array<string, mixed> */
function lang_file(string $lang): array
{
    static $cache = [];
    if (!isset($cache[$lang])) {
        $f = __DIR__ . '/../lang/' . preg_replace('/[^a-z]/', '', $lang) . '.php';
        $cache[$lang] = is_file($f) ? (array) require $f : [];
    }

    return $cache[$lang];
}

/**
 * Розділ мовних файлів парами [українською, англійською] — для словників promo_tr(), lst_tr(), ast_tr(), mpf_tr(), mpl_tr().
 * @return array<string, array{0: string, 1: string}>
 */
function lang_pairs(string $section): array
{
    $en = lang_file('en')[$section] ?? [];
    $out = [];
    foreach (lang_file('uk')[$section] ?? [] as $k => $uk) {
        $out[$k] = [$uk, ($en[$k] ?? '') !== '' ? $en[$k] : $uk];
    }

    return $out;
}

/**
 * Позначка «текст є лише іншою мовою»: $textLang — мова тексту, показується мовою інтерфейсу.
 * Збігаються — порожній рядок. $class — клас абзацу/мітки на сторінці.
 */
function lang_only_note(string $textLang, string $class = 'lang-only-note', string $tag = 'p'): string
{
    if ($textLang === '' || $textLang === current_lang()) {
        return '';
    }
    $key = 'lang_only_' . $textLang;
    $text = in_array($textLang, active_lang_codes(), true) ? t($key) : sprintf(t('mp_original_lang'), strtoupper($textLang));

    return '<' . $tag . ' class="' . htmlspecialchars($class, ENT_QUOTES) . '" role="note">' . htmlspecialchars($text, ENT_QUOTES) . '</' . $tag . '>';
}

/** sha1 українського тексту: зберігається поруч з EN, щоб CRM бачила, що оригінал після цього змінили. */
function tr_hash(string $text): string
{
    return sha1($text);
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
 * Зберігає текст мовою $lang. 'manual' (форма CRM, імпорт) перезаписує завжди, зокрема порожнім значенням —
 * порожній рядок усі читачі вважають відсутнім перекладом. 'auto' ніколи не затирає 'manual'.
 *
 * @param array<string, int|string> $keyColumns Те саме, що й у translation_lookup().
 * @param string|null $sourceHash tr_hash() українського тексту, якому відповідає цей переклад
 */
function translation_store(PDO $pdo, string $table, array $keyColumns, string $lang, string $text, string $source, ?string $sourceHash = null): void
{
    $columns = $keyColumns + ['lang' => $lang, 'translated_text' => $text, 'source' => $source];
    $withHash = $sourceHash !== null && translation_has_hash($pdo, $table);
    if ($withHash) {
        $columns['source_hash'] = $sourceHash;
    }
    $set = $source === 'manual'
        ? static fn(string $c): string => "{$c} = VALUES({$c})"
        : static fn(string $c): string => "{$c} = IF(source = 'manual', {$c}, VALUES({$c}))";
    // source — останнім: умови вище читають його старе значення.
    $update = array_merge([$set('translated_text')], $withHash ? [$set('source_hash')] : [], [$set('source')]);

    $names = array_keys($columns);
    $sql = "INSERT INTO {$table} (" . implode(', ', $names) . ') VALUES (:' . implode(', :', $names) . ') '
        . 'ON DUPLICATE KEY UPDATE ' . implode(', ', $update);
    $params = [];
    foreach ($columns as $name => $value) {
        $params[":{$name}"] = $value;
    }
    $pdo->prepare($sql)->execute($params);
}

/**
 * Текст сутності мовою $lang: збережений переклад, а якщо його нема — український оригінал.
 */
function cached_translation(PDO $pdo, string $table, array $keyColumns, string $lang, string $sourceText): string
{
    if ($lang === translation_source_lang() || trim($sourceText) === '') {
        return $sourceText;
    }
    $row = translation_lookup($pdo, $table, $keyColumns, $lang);
    if ($row !== null && trim((string) $row['translated_text']) !== '') {
        return (string) $row['translated_text'];
    }

    return $sourceText;
}

/**
 * Письменності, яких у тексті певної мови бути не може: модель (Gemini) зрідка вставляє посеред слова літери іншої
 * письменності — «Videob<перські літери>dschnitt» у німецькій відповіді Елі (2026-12-14). Ключ — назва, значення —
 * [регулярний клас символів, мови, яким ця письменність належить]. Кирилиця, латиниця й грецька не перевіряються:
 * назви брендів і формули законно змішують їх із будь-якою мовою.
 */
const TR_SCRIPTS = [
    'arabic'     => ['\x{0600}-\x{06FF}\x{0750}-\x{077F}\x{08A0}-\x{08FF}\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFF}', ['ar', 'fa', 'ur', 'ps', 'sd', 'ug', 'ku', 'ckb']],
    'hebrew'     => ['\x{0590}-\x{05FF}', ['he', 'iw', 'yi']],
    'armenian'   => ['\x{0530}-\x{058F}', ['hy']],
    'devanagari' => ['\x{0900}-\x{097F}', ['hi', 'mr', 'ne', 'sa', 'mai', 'bho', 'doi', 'gom']],
    'bengali'    => ['\x{0980}-\x{09FF}', ['bn', 'as', 'mni']],
    'gurmukhi'   => ['\x{0A00}-\x{0A7F}', ['pa']],
    'gujarati'   => ['\x{0A80}-\x{0AFF}', ['gu']],
    'oriya'      => ['\x{0B00}-\x{0B7F}', ['or']],
    'tamil'      => ['\x{0B80}-\x{0BFF}', ['ta']],
    'telugu'     => ['\x{0C00}-\x{0C7F}', ['te']],
    'kannada'    => ['\x{0C80}-\x{0CFF}', ['kn']],
    'malayalam'  => ['\x{0D00}-\x{0D7F}', ['ml']],
    'sinhala'    => ['\x{0D80}-\x{0DFF}', ['si']],
    'thai'       => ['\x{0E00}-\x{0E7F}', ['th']],
    'lao'        => ['\x{0E80}-\x{0EFF}', ['lo']],
    'tibetan'    => ['\x{0F00}-\x{0FFF}', ['bo', 'dz']],
    'myanmar'    => ['\x{1000}-\x{109F}', ['my']],
    'georgian'   => ['\x{10A0}-\x{10FF}\x{1C90}-\x{1CBF}', ['ka']],
    'ethiopic'   => ['\x{1200}-\x{139F}', ['am', 'ti']],
    'khmer'      => ['\x{1780}-\x{17FF}', ['km']],
    'hangul'     => ['\x{1100}-\x{11FF}\x{3130}-\x{318F}\x{AC00}-\x{D7AF}', ['ko']],
    'kana'       => ['\x{3040}-\x{30FF}\x{31F0}-\x{31FF}', ['ja']],
    'cjk'        => ['\x{3400}-\x{4DBF}\x{4E00}-\x{9FFF}\x{F900}-\x{FAFF}', ['zh', 'ja', 'ko', 'yue']],
];

/**
 * Чи є в тексті мовою $lang літери чужої для неї письменності (якої нема й в оригіналі $original — назву чи цитату
 * іншою письменністю модель має право лишити як є). Для мов, письменності яких тут нема (uk, en, de…), будь-яка
 * з перелічених — чужа.
 */
function tr_foreign_script(string $text, string $lang, string $original = ''): bool
{
    $base = strtolower((string) preg_replace('/[-_].*$/', '', $lang));
    foreach (TR_SCRIPTS as [$class, $langs]) {
        if (in_array($base, $langs, true)) {
            continue;
        }
        $re = '/[' . $class . ']/u';
        if (preg_match($re, $text) === 1 && preg_match($re, $original) !== 1) {
            return true;
        }
    }

    return false;
}
