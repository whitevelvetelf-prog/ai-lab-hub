<?php

declare(strict_types=1);

/**
 * AI LAB HUB — рушій автоперекладу сайту: провайдери за єдиним інтерфейсом (app/translation/providers.php) —
 * основний і запасний з config/translation.php (за замовчуванням DeepL API Free → Google Cloud Translation),
 * місячний ліміт символів на кожного (translation_usage), пауза після збоїв, кнопка «Вимкнути переклад»
 * (app/translation/control.php). Вичерпано / вимкнено / нема ключа → сайт показує оригінал із позначкою, гроші не
 * списуються: автоматичного переходу на платний тариф нема.
 *
 *   tr_translate($texts, $target, $source, $format, $hints) — переклад пакета текстів ланцюжком провайдерів;
 *       повертає список у тому ж порядку (null на місці тексту, який не вдалося перекласти) або null, якщо не
 *       вдалося нічого (немає ключів / ліміт / мережа). Кожен запит пишеться в translation_usage_log (без тексту).
 *   tr_enqueue(...) — поставити текст у чергу (translation_queue). Відвідувач ніколи не чекає на API: сторінка, якій
 *       бракує перекладу, показує запасну мову (fallback_lang, якщо готова) або оригінал і ставить текст у чергу;
 *       чергу розбирає cron/translate-queue.php (app/translate-worker.php).
 *   tr_languages() / tr_enabled_languages() / tr_lang_dir() — довідник мов (таблиця languages, міграція № 47);
 *       до міграції — config/languages.php.
 *
 * Налаштування черги — config/translation-settings.php (розмір пакета, денний ліміт). Провайдери, ключі, місячні
 * ліміти й мови — config/translation.php (у .gitignore). Ключ Елі (config/ai-assistant.php) переклад не використовує.
 */

require_once __DIR__ . '/translation-cache.php';
require_once __DIR__ . '/translation/control.php';
require_once __DIR__ . '/translation/providers.php';

/** Налаштування (config/translation-settings.php), один раз за запит. */
function tr_settings(): array
{
    static $s = null;
    if ($s === null) {
        $f = __DIR__ . '/../config/translation-settings.php';
        $s = is_file($f) ? (array) require $f : [];
        $s += [
            'gemini' => [], 'google' => [], 'batch_items' => 40, 'batch_chars' => 12000, 'segment_chars' => 4000,
            'run_max_chars' => 300000, 'daily_max_chars' => 2000000, 'priority_reserve_chars' => 300000, 'max_attempts' => 5, 'enqueue_per_request' => 300,
            'fallback_lang' => 'en', 'switch_search_after' => 8, 'browser_lang_detect' => false,
            // Звертання за контекстом ($GLOBALS['tr_context']) і мовою: гра Bugville — до гравця на «ти».
            'tone' => [
                'bugville' => [
                    'de' => 'Always address the player informally with "du" (du, dich, dir, dein; imperatives in the du-form such as "Finde", "Wähle", "Registriere dich"). Never use the formal "Sie", "Ihnen", "Ihr" or "Ihre" when speaking to the player.',
                ],
            ],
        ];
        $s['gemini'] += ['enabled' => true, 'model' => 'gemini-3.1-flash-lite', 'model_by_lang' => [],
            'endpoint' => 'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent',
            'timeout' => 60, 'retries' => 1, 'temperature' => 0.2, 'price_input_per_m' => 0.25, 'price_output_per_m' => 1.5];
        $s['google'] += ['enabled' => true, 'daily_max_chars' => 50000, 'max_text_chars' => 300, 'price_per_m_chars' => 20.0];
    }
    // Лише тести з командного рядка (tests/translate-engine-tests.php): тимчасово інший ключ / вимкнений рушій.
    if (PHP_SAPI === 'cli' && isset($GLOBALS['tr_test_settings']) && is_array($GLOBALS['tr_test_settings'])) {
        return array_replace_recursive($s, $GLOBALS['tr_test_settings']);
    }

    return $s;
}

/** sha1 оригіналу — за ним видно, що текст змінився і переклад застарів. */
function tr_hash(string $text): string
{
    return sha1($text);
}

/** PDO для рушія: те саме з'єднання, що й у t() (app/translations.php), або власне. */
function tr_pdo(): PDO
{
    if (function_exists('translation_pdo')) {
        return translation_pdo();
    }
    static $pdo = null;

    return $pdo ??= require __DIR__ . '/../config/database.php';
}

/* --------------------------------------------------------------------------------------------------------------
 * Мови
 * ------------------------------------------------------------------------------------------------------------ */

/**
 * Усі мови довідника: code => [code, name_native, name_en, dir, switch_label, google_code, is_enabled, sort_order].
 * Таблиці ще нема (міграцію не застосовано) — мови з config/languages.php, усі ввімкнені.
 *
 * @return array<string, array<string, mixed>>
 */
function tr_languages(bool $reload = false): array
{
    static $rows = null;
    if ($rows !== null && !$reload) {
        return $rows;
    }
    $rows = [];
    try {
        $st = tr_pdo()->query('SELECT code, name_native, name_en, dir, switch_label, google_code, is_enabled, sort_order
                                 FROM languages ORDER BY sort_order, code');
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $r['is_enabled'] = (int) $r['is_enabled'];
            $rows[(string) $r['code']] = $r;
        }
    } catch (Throwable $e) {
        $rows = [];
    }
    if ($rows === []) {
        $cfg = require __DIR__ . '/../config/languages.php';
        $i = 0;
        foreach ($cfg['active'] as $code => $label) {
            $rows[$code] = ['code' => $code, 'name_native' => $label, 'name_en' => $label, 'dir' => 'ltr',
                'switch_label' => $label, 'google_code' => $code, 'is_enabled' => 1, 'sort_order' => ++$i];
        }
    }

    return $rows;
}

/**
 * Увімкнені мови: лише ті, що в enabled_languages (config/translation.php, за замовчуванням uk + en), у порядку
 * довідника. Прапорець is_enabled у таблиці languages більше не вмикає мову сам по собі — довідник і таблиці
 * перекладів лишаються, щоб пізніше додати мову без міграцій (дописати код в enabled_languages).
 *
 * @return array<string, array<string, mixed>>
 */
function tr_enabled_languages(): array
{
    $codes = tr_enabled_codes();
    $all = tr_languages();
    $out = [];
    foreach ($all as $code => $r) {
        if (in_array((string) $code, $codes, true)) {
            $out[$code] = $r;
        }
    }
    foreach ($codes as $c) {
        if (!isset($out[$c])) {
            $label = strtoupper($c === 'uk' ? 'ua' : $c);
            $out[$c] = ['code' => $c, 'name_native' => $label, 'name_en' => $label, 'dir' => 'ltr',
                'switch_label' => $label, 'google_code' => $c, 'is_enabled' => 1, 'sort_order' => 0];
        }
    }

    return $out;
}

function tr_lang_dir(string $code): string
{
    return (string) (tr_languages()[$code]['dir'] ?? 'ltr') === 'rtl' ? 'rtl' : 'ltr';
}

/** Англійська назва мови — для системної інструкції Gemini. */
function tr_lang_name(string $code): string
{
    $r = tr_languages()[$code] ?? null;

    return $r !== null ? (string) $r['name_en'] . ' (' . $code . ')' : $code;
}

/** Код мови для Google Translate (he → iw, fil → tl тощо). */
function tr_google_code(string $code): string
{
    $g = (string) (tr_languages()[$code]['google_code'] ?? '');

    return $g !== '' ? $g : $code;
}

/** Мова, яку показуємо, поки перекладу ще нема (готова, увімкнена й не мова оригіналу) або null. */
function tr_fallback_lang(string $lang): ?string
{
    $fb = (string) (tr_settings()['fallback_lang'] ?? '');
    if ($fb === '' || $fb === $lang || $fb === translation_source_lang()) {
        return null;
    }

    return $fb;
}

/* --------------------------------------------------------------------------------------------------------------
 * Ключі й глосарій
 * ------------------------------------------------------------------------------------------------------------ */

/**
 * Ключ Gemini ДЛЯ ПЕРЕКЛАДУ — лише config/translation.php → 'gemini' => ['api_key' => …]. Старий config/gemini.php
 * більше не читається. Якщо вписано той самий ключ, що в Елі (config/ai-assistant.php), — '' (переклад не має
 * витрачати квоту асистентки).
 */
function tr_gemini_key(): string
{
    if (PHP_SAPI === 'cli' && isset($GLOBALS['tr_test_gemini_key']) && is_string($GLOBALS['tr_test_gemini_key'])) {
        return $GLOBALS['tr_test_gemini_key'];   // лише тести: «зіпсований» ключ
    }
    $key = trim((string) (tr_provider_config()['gemini']['api_key'] ?? ''));
    if (!tr_key_usable($key)) {
        return '';
    }
    static $eli = null;
    if ($eli === null) {
        $eli = '';
        $f = __DIR__ . '/../config/ai-assistant.php';
        try {
            $a = is_file($f) ? require $f : [];
            $eli = is_array($a) ? trim((string) ($a['gemini_api_key'] ?? '')) : '';
        } catch (Throwable $e) {
            $eli = '';
        }
    }

    return $eli !== '' && hash_equals($eli, $key) ? '' : $key;
}

/**
 * Глосарій для мови: терміни '*' + терміни саме цієї мови (мовні перекривають спільні).
 * @return array<string, string|null> term => фіксований переклад (null — лишити як є)
 */
function tr_glossary(string $lang): array
{
    static $cache = [];
    if (isset($cache[$lang])) {
        return $cache[$lang];
    }
    $out = [];
    try {
        $st = tr_pdo()->prepare("SELECT term, lang, translation FROM translation_glossary
                                  WHERE is_active = 1 AND lang IN ('*', :l) ORDER BY lang = '*' DESC, id");
        $st->execute([':l' => $lang]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $t = trim((string) ($r['translation'] ?? ''));
            $out[(string) $r['term']] = $t !== '' ? $t : null;
        }
    } catch (Throwable $e) {
        // таблиці ще нема — базові правила все одно є в інструкції
    }

    return $cache[$lang] = $out;
}

/** Системна інструкція для Gemini. */
function tr_system_prompt(string $target, string $source, string $format): string
{
    $lines = [];
    foreach (tr_glossary($target) as $term => $tr) {
        $lines[] = $tr === null ? "- \"{$term}\" — keep exactly as is" : "- \"{$term}\" (in any grammatical case) → \"{$tr}\"";
    }
    $assistant = $target === 'uk' ? 'Еля (full name Елеонора)' : 'Elya (full name Eleonora)';
    $ctx = (string) ($GLOBALS['tr_context'] ?? '');
    $tone = $ctx !== '' ? (tr_settings()['tone'][$ctx][$target] ?? null) : null;
    $game = $target === 'uk' ? 'Багвіль' : 'Bugville';

    return "You are a professional website localizer for AI LAB HUB, a catalog of AI tools with a blog, a marketplace and an educational game.\n"
        . 'Translate every input text from ' . tr_lang_name($source) . ' into ' . tr_lang_name($target) . ".\n"
        . "Style: natural, simple, friendly everyday language for ordinary users; no bureaucratic or overly formal wording; keep the meaning, tone and length close to the original.\n"
        . "Never translate or change: product, company and brand names; \"AI LAB HUB\"; URLs; e-mail addresses; code; placeholders such as {name}, {{x}}, %s, %d, %1\$s, :name, [[sticker:…]]; HTML tags and their attributes.\n"
        . "Keep all HTML markup, entities, line breaks and leading/trailing whitespace exactly as in the input; translate only human-readable text. Text inside elements with translate=\"no\" must stay unchanged.\n"
        . "The game is called \"{$game}\". The site's assistant is called \"{$assistant}\" — never \"Eli\".\n"
        . ($tone !== null ? "These texts are from the educational game {$game}. {$tone}\n" : '')
        . "The Ukrainian source writes «АІ» for artificial intelligence; use the natural abbreviation of the target language.\n"
        . ($lines !== [] ? "Glossary:\n" . implode("\n", $lines) . "\n" : '')
        . "Each input item may include \"keep\": a list of names to leave untranslated in that item.\n"
        . 'Input is a JSON array of items {"i": index, "text": "…"}' . ($format === 'html' ? ' (texts are HTML fragments)' : '') . ".\n"
        . "Output ONLY a JSON array of strings: the translations in the same order, exactly one string per input item, no explanations.";
}

/* --------------------------------------------------------------------------------------------------------------
 * Перевірка перекладу
 * ------------------------------------------------------------------------------------------------------------ */

/** Плейсхолдери й теги, які мають лишитися без змін. @return array<string, int> */
function tr_protected_tokens(string $text): array
{
    preg_match_all('~%(?:\d+\$)?[sdfu]|\{\{?[A-Za-z0-9_.]+\}?\}|\[\[[^\]]+\]\]|</?[a-zA-Z][a-zA-Z0-9]*~', $text, $m);
    $out = [];
    foreach ($m[0] as $tok) {
        $tok = strtolower($tok);
        $out[$tok] = ($out[$tok] ?? 0) + 1;
    }
    ksort($out);

    return $out;
}

/** Переклад придатний: не порожній, ті самі плейсхолдери й HTML-теги. */
function tr_valid(string $src, string $tr): bool
{
    if (trim($tr) === '' && trim($src) !== '') {
        return false;
    }

    return tr_protected_tokens($src) === tr_protected_tokens($tr);
}

/* --------------------------------------------------------------------------------------------------------------
 * Провайдери
 * ------------------------------------------------------------------------------------------------------------ */

/**
 * Gemini: один запит на пакет. Повертає список (null — елемент не пройшов перевірку) або null — запит не вдався.
 *
 * @param list<string> $texts
 * @param list<list<string>> $hints назви, що не перекладаються, для кожного тексту
 * @param array<string, mixed> $usage сюди пишуться токени й помилка
 * @return list<string|null>|null
 */
function tr_gemini_batch(array $texts, string $target, string $source, string $format, array $hints, array &$usage): ?array
{
    $cfg = tr_settings()['gemini'];
    $key = tr_gemini_key();
    $usage += ['input_tokens' => 0, 'output_tokens' => 0, 'error' => null, 'model' => null];
    if (empty($cfg['enabled']) || $key === '') {
        $usage['error'] = $key === '' ? 'no gemini key' : 'gemini disabled';

        return null;
    }
    $model = (string) ($cfg['model_by_lang'][$target] ?? $cfg['model']);
    $usage['model'] = $model;

    $items = [];
    foreach (array_values($texts) as $i => $t) {
        $item = ['i' => $i, 'text' => $t];
        if (!empty($hints[$i])) {
            $item['keep'] = array_values($hints[$i]);
        }
        $items[] = $item;
    }
    $body = [
        'systemInstruction' => ['parts' => [['text' => tr_system_prompt($target, $source, $format)]]],
        'contents' => [['role' => 'user', 'parts' => [['text' => json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]]]],
        'generationConfig' => [
            'temperature' => (float) $cfg['temperature'],
            'responseMimeType' => 'application/json',
            'responseSchema' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
        ],
    ];
    if (!empty($cfg['thinking_level'])) {
        $body['generationConfig']['thinkingConfig'] = ['thinkingLevel' => (string) $cfg['thinking_level']];
    }
    $payload = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($payload === false) {
        $usage['error'] = 'json encode';

        return null;
    }

    $tries = 1 + max(0, (int) $cfg['retries']);
    $result = null;
    for ($try = 0; $try < $tries; $try++) {
        $ch = curl_init(sprintf((string) $cfg['endpoint'], rawurlencode($model)));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json; charset=utf-8', 'x-goog-api-key: ' . $key],
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => (int) $cfg['timeout'],
        ]);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $cerr = curl_error($ch);
        curl_close($ch);

        $data = is_string($raw) ? json_decode($raw, true) : null;
        $meta = is_array($data) ? ($data['usageMetadata'] ?? []) : [];
        $usage['input_tokens'] += (int) ($meta['promptTokenCount'] ?? 0);
        $usage['output_tokens'] += (int) ($meta['candidatesTokenCount'] ?? 0) + (int) ($meta['thoughtsTokenCount'] ?? 0);

        if (!is_string($raw) || $code >= 400 || !is_array($data)) {
            $msg = is_array($data) ? (string) ($data['error']['message'] ?? '') : '';
            $usage['error'] = 'HTTP ' . $code . ($cerr !== '' ? ' ' . $cerr : '') . ($msg !== '' ? ': ' . $msg : '');
            if ($code === 429 || $code >= 500 || $code === 0) {
                continue;   // тимчасова помилка — ще раз
            }

            return null;    // 400/401/403/404 — повтор не допоможе
        }
        $text = '';
        foreach ((array) ($data['candidates'][0]['content']['parts'] ?? []) as $part) {
            if (empty($part['thought']) && isset($part['text'])) {
                $text .= (string) $part['text'];
            }
        }
        $arr = json_decode(trim($text), true);
        if (!is_array($arr) || !array_is_list($arr) || count($arr) !== count($texts)) {
            $usage['error'] = 'bad JSON / count (' . (is_array($arr) ? count($arr) : 'not json') . ' of ' . count($texts) . ')';
            continue;
        }
        $result = [];
        $bad = 0;
        foreach (array_values($texts) as $i => $src) {
            $tr = is_string($arr[$i] ?? null) ? $arr[$i] : null;
            if ($tr !== null && !tr_valid($src, $tr)) {
                $tr = null;
            }
            $bad += $tr === null ? 1 : 0;
            $result[] = $tr;
        }
        $usage['error'] = $bad > 0 ? $bad . ' item(s) failed validation' : null;
        if ($bad === 0 || $try === $tries - 1) {
            break;
        }
    }

    return $result;
}

/**
 * Регулярний вираз для терміна глосарію з українськими відмінками (Еля → Елі, Елю, Елею; Багвіль → Багвілю…).
 * Google Translate не читає інструкцій, тож для нього терміни підставляються заздалегідь (tr_google_protect()).
 */
function tr_term_regex(string $term): string
{
    $q = static fn(string $s): string => preg_quote($s, '~');
    $last = mb_substr($term, -1);
    $stem = mb_substr($term, 0, -1);
    if (preg_match('~^[А-ЩЬЮЯҐЄІЇа-щьюяґєії]+$~u', $term) === 1 && mb_strlen($term) > 2) {
        $forms = match ($last) {
            'я' => ['я', 'і', 'ю', 'ею', 'е'],
            'ь' => ['ь', 'я', 'ю', 'і', 'ем', 'еві'],
            'а' => ['а', 'и', 'і', 'у', 'ою', 'о'],
            default => null,
        };
        if ($forms !== null) {
            return '~(?<![\p{L}\p{N}])' . $q($stem) . '(?:' . implode('|', array_map($q, $forms)) . ')(?![\p{L}\p{N}])~u';
        }
    }

    return '~(?<![\p{L}\p{N}])' . $q($term) . '(?![\p{L}\p{N}])~u';
}

/**
 * Текст → HTML для Google: терміни глосарію й назви з $keep — у <span translate="no" data-g="1"> (фіксований переклад
 * підставляється одразу). Теги не чіпаємо: заміни лише в текстових вузлах.
 *
 * @param list<string> $keep
 */
function tr_google_protect(string $html, string $target, array $keep): string
{
    $rules = [];
    foreach (tr_glossary($target) as $term => $tr) {
        $rules[] = [tr_term_regex($term), $tr ?? $term];
    }
    foreach ($keep as $name) {
        if (trim($name) !== '') {
            $rules[] = [tr_term_regex(trim($name)), trim($name)];
        }
    }
    $bits = preg_split('~(<[^>]*>)~', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html];
    $inNo = 0;
    foreach ($bits as $i => $bit) {
        if ($i % 2 === 1) {
            if (preg_match('~^<span\b[^>]*translate="no"~i', $bit) === 1) {
                $inNo++;
            } elseif ($inNo > 0 && preg_match('~^</span~i', $bit) === 1) {
                $inNo--;
            }
            continue;
        }
        if ($inNo > 0 || trim($bit) === '') {
            continue;
        }
        // URL і e-mail — як є (вони вже в тексті вузла, тож без повторного екранування).
        $bit = (string) preg_replace('~(?:https?://|www\.)[^\s<>"\x01\x02]+[^\s<>".,;:!?)\]\x01\x02]|[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}~u', "\x01\$0\x02", $bit);
        $parts = preg_split('~(\x01[^\x02]*\x02)~', $bit, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$bit];
        foreach ($parts as $pi => $part) {
            if ($pi % 2 === 1) {
                continue;
            }
            foreach ($rules as [$re, $rep]) {
                $part = (string) preg_replace_callback($re, static fn(): string => "\x01" . htmlspecialchars($rep, ENT_QUOTES | ENT_HTML5) . "\x02", $part);
            }
            $parts[$pi] = $part;
        }
        $bit = implode('', $parts);
        $bits[$i] = str_replace(["\x01", "\x02"], ['<span translate="no" data-g="1">', '</span>'], $bit);
    }

    return implode('', $bits);
}

/** Прибирає захисні <span data-g="1"> після Google. */
function tr_google_unprotect(string $html): string
{
    return (string) preg_replace('~<span translate="no" data-g="1">(.*?)</span>~su', '$1', $html);
}

/* --------------------------------------------------------------------------------------------------------------
 * Журнал і ліміти
 * ------------------------------------------------------------------------------------------------------------ */

function tr_log_usage(string $provider, ?string $model, string $lang, int $texts, int $chars, int $in, int $out, bool $ok, ?string $error): void
{
    $GLOBALS['tr_usage_totals'][$provider] = [
        'calls' => ($GLOBALS['tr_usage_totals'][$provider]['calls'] ?? 0) + 1,
        'chars' => ($GLOBALS['tr_usage_totals'][$provider]['chars'] ?? 0) + $chars,
        'input_tokens' => ($GLOBALS['tr_usage_totals'][$provider]['input_tokens'] ?? 0) + $in,
        'output_tokens' => ($GLOBALS['tr_usage_totals'][$provider]['output_tokens'] ?? 0) + $out,
        'errors' => ($GLOBALS['tr_usage_totals'][$provider]['errors'] ?? 0) + ($ok ? 0 : 1),
    ];
    try {
        tr_pdo()->prepare('INSERT INTO translation_usage_log (created_at, run_id, provider, model, lang, texts, chars, input_tokens, output_tokens, ok, error)
                           VALUES (:c, :r, :p, :m, :l, :t, :ch, :i, :o, :ok, :e)')
            ->execute([':c' => gmdate('Y-m-d H:i:s'), ':r' => $GLOBALS['tr_run_id'] ?? null, ':p' => $provider, ':m' => $model,
                ':l' => $lang, ':t' => $texts, ':ch' => $chars, ':i' => $in, ':o' => $out, ':ok' => $ok ? 1 : 0,
                ':e' => $error !== null ? mb_substr($error, 0, 500) : null]);
    } catch (Throwable $e) {
        error_log('[translate] usage log: ' . $e->getMessage());
    }
}

/** Символів, надісланих на переклад за поточну добу UTC (усі провайдери, лише вдалі запити). */
function tr_chars_today(): int
{
    try {
        $st = tr_pdo()->prepare('SELECT COALESCE(SUM(chars), 0) FROM translation_usage_log WHERE created_at >= :d AND ok = 1');
        $st->execute([':d' => gmdate('Y-m-d 00:00:00')]);

        return (int) $st->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

/* --------------------------------------------------------------------------------------------------------------
 * Ланцюжок провайдерів
 * ------------------------------------------------------------------------------------------------------------ */

/**
 * Gemini недоступний (немає ключа, вимкнений, мережа, невалідний ключ, 429, 5xx) — а не «зіпсував відповідь». Черга в такому разі
 * чекає: спроби не рахуються, рядки не стають failed.
 */
function tr_gemini_unavailable(?string $error): bool
{
    if ($error === null) {
        return false;
    }
    if ($error === 'no gemini key' || $error === 'gemini disabled') {
        return true;
    }

    // 401/403/404 і «API key not valid» (400) — ключ / модель / доступ: теж чекати, а не палити спроби рядків.
    return preg_match('/^HTTP (0|401|403|404|408|429|5\d\d)\b/', $error) === 1
        || (str_starts_with($error, 'HTTP 400') && stripos($error, 'API key') !== false);
}

/**
 * Денний ліміт символів для поточного запуску: daily_max_chars, а в пріоритетному режимі черги (лише тексти інтерфейсу
 * й гри, tr_queue_process) — ще й priority_reserve_chars зверху, щоб масове наповнення мови не блокувало інтерфейс.
 */
function tr_daily_limit(): int
{
    $cfg = tr_settings();
    $daily = (int) $cfg['daily_max_chars'];
    if ($daily > 0 && !empty($GLOBALS['tr_priority_mode'])) {
        $daily += max(0, (int) $cfg['priority_reserve_chars']);
    }

    return $daily;
}

/**
 * Переклад пакета ланцюжком провайдерів (tr_provider_chain(): основний → запасний) → null на місці неперекладеного.
 * null замість списку — не вдалося нічого (вимкнено, пауза, нема ключів, місячний / денний ліміт, мережа);
 * тоді $GLOBALS['tr_engine_down'] = true, і черга чекає без зарахованих спроб. Кожен провайдер — лише в межах
 * свого місячного ліміту (рахуються символи, фактично відправлені провайдеру).
 *
 * @param list<string> $texts
 * @param list<list<string>> $hints назви, які не перекладаються, для кожного тексту (необов'язково)
 * @return list<string|null>|null
 */
function tr_translate(array $texts, string $target, string $source, string $format = 'text', array $hints = []): ?array
{
    $texts = array_values($texts);
    if ($texts === []) {
        return [];
    }
    // Лічильник звернень до рушія за запит (тести перевіряють, що готові сторінки його не викликають).
    $GLOBALS['translation_api_calls'] = (int) ($GLOBALS['translation_api_calls'] ?? 0) + 1;
    // «Рушій недоступний» (вимкнено / пауза / ліміт / нема ключа / збій усіх провайдерів): черга не рахує це спробою.
    $GLOBALS['tr_engine_down'] = false;
    $GLOBALS['tr_gemini_down'] = false;   // стара назва прапорця (app/translate-worker.php до 2026-12-24)
    $down = static function (): void {
        $GLOBALS['tr_engine_down'] = true;
        $GLOBALS['tr_gemini_down'] = true;
    };
    $format = $format === 'html' ? 'html' : 'text';
    $enabled = tr_enabled_codes();
    if ($target === $source || !in_array($target, $enabled, true) || !in_array($source, $enabled, true)) {
        return null;   // лише між увімкненими мовами (uk ↔ en)
    }
    if (!tr_control_ready()) {
        $down();
        error_log('[translate] translation_usage / translation_provider_state missing — apply migration 49; translation is off');

        return null;
    }
    if (tr_translation_switched_off() || tr_paused('_all')) {
        $down();

        return null;
    }
    $chars = array_sum(array_map('mb_strlen', $texts));
    $daily = tr_daily_limit();
    if ($daily > 0 && tr_chars_today() + $chars > $daily) {
        tr_log_usage('limit', null, $target, count($texts), 0, 0, 0, false, 'daily limit ' . $daily . ' chars reached');
        $down();

        return null;
    }

    $result = array_fill(0, count($texts), null);
    $errors = 0;
    $tried = 0;
    foreach (tr_provider_chain() as $name) {
        $missing = array_keys(array_filter($result, static fn($x): bool => $x === null));
        if ($missing === []) {
            break;
        }
        $prov = tr_provider($name);
        if ($prov === null || !$prov->configured() || tr_paused($name)) {
            continue;   // нема ключа / пауза після збоїв — наступний провайдер
        }
        $sub = array_map(static fn(int $i): string => $texts[$i], $missing);
        $subHints = array_map(static fn(int $i): array => array_values(array_filter((array) ($hints[$i] ?? []), 'is_string')), $missing);
        $opts = ['format' => $format, 'keep' => $subHints];
        $need = $prov->charsFor($sub, $source, $target, $opts);
        if (!tr_limit_allows($name, $need)) {
            // Місячний ліміт (безкоштовний обсяг) — далі не перекладаємо цим провайдером, ніякого платного продовження.
            tr_log_usage($name, null, $target, count($sub), 0, 0, 0, false, 'monthly limit ' . tr_monthly_limit($name) . ' chars reached');
            continue;
        }
        $tried++;
        try {
            $res = $prov->translate($sub, $source, $target, $opts);
            $sent = $prov->lastChars();
            tr_usage_add($name, $sent, true);
            tr_state_ok($name);
            $gu = $name === 'gemini' ? (array) ($GLOBALS['tr_last_gemini_usage'] ?? []) : [];
            $bad = count(array_filter($res, static fn($x): bool => $x === null));
            tr_log_usage($name, $gu['model'] ?? null, $target, count($sub), $sent, (int) ($gu['input_tokens'] ?? 0), (int) ($gu['output_tokens'] ?? 0),
                true, $bad > 0 ? $bad . ' item(s) failed validation' : null);
            foreach ($missing as $n => $i) {
                $result[$i] = $res[$n] ?? null;
            }
        } catch (TranslationProviderError $e) {
            $errors++;
            tr_state_fail($name, $e->kind, $e->getMessage());
            tr_usage_add($name, 0, false);
            tr_log_usage($name, null, $target, count($sub), 0, 0, 0, false, $e->kind . ': ' . $e->getMessage());
            // quota / auth / мережа — пробуємо запасний.
        }
    }
    // Переклад із літерами чужої письменності (збій моделі) не зберігаємо — лишиться в черзі на наступну спробу.
    foreach ($result as $i => $tr) {
        // Оригінал разом із незмінними назвами з підказки: «Confucian Academy (孔教學院)» — назва, а не збій моделі.
        $orig = (string) $texts[$i] . ' ' . implode(' ', array_map('strval', array_filter((array) ($hints[$i] ?? []), 'is_scalar')));
        if (is_string($tr) && tr_foreign_script($tr, $target, $orig)) {
            error_log('[translate] foreign script in ' . $target . ' result, dropped');
            $result[$i] = null;
        }
    }

    $any = array_filter($result, static fn($x): bool => $x !== null) !== [];
    if ($any) {
        if ((int) (tr_state('_all')['fail_count'] ?? 0) !== 0) {
            tr_state_save('_all', ['fail_count' => 0]);
        }

        return $result;
    }
    if ($tried === 0 || $errors > 0) {
        $down();   // нікому було перекладати (ліміт / ключі / пауза) або всі провайдери впали — черга чекає
    }
    if ($errors > 0 && $errors >= $tried) {
        tr_state_fail('_all', 'chain', $errors . ' provider error(s)');   // 2 поспіль — пауза всього перекладу на годину
    }

    return null;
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

/** Як google_translate_batch: увесь пакет або null (для CRM-перекладу картки, app/product-translation.php). */
function tr_translate_strict(array $texts, string $target, string $source, string $format = 'text'): ?array
{
    $res = tr_translate($texts, $target, $source, $format);
    if ($res === null || in_array(null, $res, true)) {
        return null;
    }

    return $res;
}

/* --------------------------------------------------------------------------------------------------------------
 * Черга
 * ------------------------------------------------------------------------------------------------------------ */

/** Таблиці, у які черга вміє записувати переклад (app/translate-worker.php). */
const TR_QUEUE_TABLES = [
    'ui_translations', 'product_translations', 'pricing_plan_translations', 'ad_creative_translations',
    'mp_listing_translations', 'mp_category_translations', 'blog_translations', 'bv_translations',
];

/**
 * Ставить текст у чергу на переклад. Нічого не робить для мови оригіналу, вимкненої мови, порожнього тексту,
 * понад ліміт на одну сторінку і якщо таблиці черги ще нема. Той самий текст, що вже в черзі, не дублюється;
 * змінений оригінал повертає рядок у pending.
 *
 * @param array<string, int|string> $keys ключові стовпці таблиці перекладу (як у translation_lookup)
 */
function tr_enqueue(string $tbl, array $keys, string $lang, string $sourceText, string $format = 'text', ?string $hint = null, ?string $sourceLang = null): void
{
    static $seen = [];
    static $count = 0;
    $sourceLang ??= translation_source_lang();
    if ($lang === $sourceLang || trim($sourceText) === '' || !in_array($tbl, TR_QUEUE_TABLES, true)
        || !isset(tr_enabled_languages()[$lang])) {
        return;
    }
    $itemKey = implode('|', array_map('strval', $keys));
    $sig = $tbl . '|' . $itemKey . '|' . $lang . '|' . tr_hash($sourceText);
    if (isset($seen[$sig]) || $count >= (int) tr_settings()['enqueue_per_request']) {
        return;
    }
    $seen[$sig] = true;
    $count++;
    // hits (міграція № 49) — скільки разів сторінки просили цей текст: черга перекладає найпопулярніше першим.
    $hits = tr_queue_has_hits();
    try {
        tr_pdo()->prepare(
            "INSERT INTO translation_queue (tbl, item_key, keys_json, lang, source_lang, source_text, source_hash, format, hint, created_at)
             VALUES (:t, :k, :kj, :l, :sl, :s, :h, :f, :hint, :c)
             ON DUPLICATE KEY UPDATE" . ($hits ? ' hits = hits + 1,' : '') . "
                status = IF(source_hash <> VALUES(source_hash) OR status = 'done', 'pending', status),
                attempts = IF(source_hash <> VALUES(source_hash), 0, attempts),
                source_text = VALUES(source_text), source_hash = VALUES(source_hash), source_lang = VALUES(source_lang),
                keys_json = VALUES(keys_json), format = VALUES(format), hint = VALUES(hint)"
        )->execute([':t' => $tbl, ':k' => mb_substr($itemKey, 0, 191), ':kj' => json_encode($keys, JSON_UNESCAPED_UNICODE),
            ':l' => $lang, ':sl' => $sourceLang, ':s' => $sourceText, ':h' => tr_hash($sourceText), ':f' => $format === 'html' ? 'html' : 'text',
            ':hint' => $hint !== null ? mb_substr($hint, 0, 255) : null, ':c' => gmdate('Y-m-d H:i:s')]);
    } catch (Throwable $e) {
        // черги ще нема (міграцію не застосовано) — сторінка просто показує запасний текст
    }
}

/** Чи має translation_queue стовпець hits (міграція № 49). */
function tr_queue_has_hits(): bool
{
    static $has = null;
    if ($has === null) {
        try {
            $has = tr_pdo()->query("SHOW COLUMNS FROM translation_queue LIKE 'hits'")->fetch() !== false;
        } catch (Throwable $e) {
            $has = false;
        }
    }

    return $has;
}
