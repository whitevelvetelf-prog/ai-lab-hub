<?php

declare(strict_types=1);

/**
 * AI LAB HUB — логіка AI-асистентки Елі (public/api-eli-chat.php).
 *
 * Шлях запиту: eli.php (фронтенд) → api-eli-chat.php → eli_answer() нижче:
 *   1. ліміт частоти на сеанс (eli_rate_limited);
 *   2. кеш відповідей eli_cache (ключ — sha256 нормалізованого запиту, мови,
 *      версії промпта й моделі; сам текст запиту не зберігається);
 *   3. попередній відбір кандидатів (eli_candidates): у промпт ідуть лише
 *      max_candidates релевантних продуктів, а не весь каталог;
 *   4. виклик провайдера з тайм-аутом, повторами й запасною моделлю
 *      (eli_call_llm); не-JSON / порожня відповідь / блокування — одна повторна
 *      спроба з простішою інструкцією;
 *   5. якщо AI так і не відповів — запасний режим без AI (eli_db_fallback):
 *      добірка з бази за ключовими словами або посилання на підкатегорії.
 *   Фраза про «технічні труднощі» — лише коли недоступна сама база даних.
 *
 * Кожен запит пише один рядок у eli_api_log (лише технічні поля, без тексту
 * запиту й відповіді). Схема — database/migration-2026-10-16-eli-reliability.sql.
 *
 * Налаштування — config/ai-assistant.php; нові ключі необов'язкові, значення
 * за замовчуванням — eli_settings().
 */

require_once __DIR__ . '/translations.php';
require_once __DIR__ . '/search.php';

/** Змінюється разом із системним промптом — старий кеш тоді не використовується. */
const ELI_PROMPT_VERSION = 'v4-2026-12-14'; // v4: назви груп мовою інтерфейсу, пошук для de/fr/pl (v3: чутливі теми — лише своя підкатегорія)

/** Файл-кеш індексу продуктів для відбору кандидатів (секунд). */
const ELI_INDEX_TTL = 600;

/** Скільки карток показує запасний режим без AI. */
const ELI_FALLBACK_CARDS = 6;

/** Слова, що нічого не кажуть про задачу (не впливають на відбір). */
const ELI_STOP_WORDS = [
    // uk
    'що', 'як', 'для', 'мені', 'мене', 'мною', 'потрібно', 'потрібен', 'потрібна', 'треба', 'хочу', 'хотів', 'хотіла',
    'можна', 'який', 'яка', 'яке', 'які', 'якийсь', 'щоб', 'але', 'або', 'это', 'цей', 'ця', 'це', 'ці', 'при', 'про',
    'від', 'без', 'під', 'над', 'все', 'усе', 'дуже', 'допоможи', 'допоможіть', 'знайди', 'знайдіть', 'знайти',
    'порадь', 'порадьте', 'підібрати', 'підбери', 'підберіть', 'інструмент', 'інструменти', 'інструмента',
    'сервіс', 'сервіси', 'програма', 'програму', 'штучний', 'штучного', 'інтелект', 'інтелекту', 'нейромережа',
    'нейромережу', 'нейромережі', 'будь', 'ласка', 'мій', 'моя', 'моє', 'мої', 'свій', 'свою', 'своє', 'свої',
    'має', 'мати', 'було', 'буде', 'тому', 'також', 'теж', 'так', 'ось', 'там', 'тут', 'його', 'її', 'їх',
    'робити', 'зробити', 'допомогти', 'допомогою', 'хороший', 'кращий', 'найкращий', 'найкращі', 'безкоштовно',
    'есть', 'нужно', 'мне', 'для',
    // en
    'the', 'and', 'for', 'with', 'need', 'want', 'help', 'find', 'tool', 'tools', 'app', 'apps', 'that', 'this',
    'what', 'which', 'can', 'how', 'you', 'your', 'please', 'some', 'best', 'service', 'software', 'using', 'use',
    'into', 'from', 'about', 'have', 'like', 'would', 'could', 'should', 'recommend', 'looking', 'any', 'are',
    'there', 'something', 'good', 'make', 'get', 'one', 'who', 'will', 'just', 'also', 'our', 'out',
    // de (сайт німецькою з 2026-12-14: «zum», «von» чіплялися за Zumper, Vonage)
    'der', 'die', 'das', 'den', 'dem', 'des', 'ein', 'eine', 'einen', 'einem', 'einer', 'eines', 'und', 'oder',
    'aber', 'mit', 'für', 'von', 'vom', 'zum', 'zur', 'bei', 'auf', 'aus', 'nach', 'über', 'unter', 'ich', 'mir',
    'mich', 'mein', 'meine', 'meinen', 'meiner', 'wir', 'uns', 'sie', 'ihr', 'ihre', 'ihnen', 'dich', 'dir', 'dein',
    'deine', 'ist', 'sind', 'wird', 'werden', 'kann', 'können', 'könnte', 'möchte', 'will', 'wollen',
    'soll', 'sollte', 'brauche', 'brauchen', 'benötige', 'benötigen', 'suche', 'suchen', 'finde', 'finden', 'hilft',
    'helfen', 'hilf', 'bitte', 'gibt', 'gut', 'gute', 'guter', 'gutes', 'beste', 'besten', 'bestes', 'kostenlos',
    'kostenlose', 'kostenloses', 'etwas', 'welches', 'welche', 'welcher', 'was', 'wie', 'wer', 'damit', 'dass',
    'auch', 'noch', 'nur', 'sehr', 'alle', 'kein', 'keine', 'nicht', 'werkzeug', 'werkzeuge', 'programm',
    'anwendung', 'dienst', 'erstellen', 'machen', 'nutzen', 'verwenden', 'künstliche', 'künstlicher', 'intelligenz',
    'empfehlen', 'empfiehl', 'hallo', 'gibt', 'mithilfe', 'hilfe',
    // fr
    'les', 'des', 'une', 'pour', 'avec', 'dans', 'sur', 'par', 'qui', 'que', 'quoi', 'quel', 'quelle', 'quels',
    'quelles', 'comment', 'est', 'sont', 'mon', 'mes', 'votre', 'vos', 'notre', 'nos', 'moi', 'nous', 'vous',
    'besoin', 'cherche', 'chercher', 'trouver', 'aide', 'aider', 'outil', 'outils', 'logiciel',
    'créer', 'faire', 'utiliser', 'meilleur', 'meilleure', 'meilleurs', 'gratuit', 'gratuite', 'pouvez', 'peux',
    'veux', 'voudrais', 'aimerais', 'merci', 'bonjour', 'plus', 'très', 'aussi', 'tout', 'tous', 'toute', 'cette',
    'ces', 'ses', 'leur', 'pas', 'intelligence', 'artificielle', 'recommander', 'recommandez', 'quelque',
    // pl
    'dla', 'jak', 'jaki', 'jaka', 'jakie', 'który', 'która', 'które', 'którego', 'aby', 'żeby', 'oraz', 'lub',
    'ale', 'czy', 'się', 'mnie', 'mój', 'moja', 'moje', 'potrzebuję', 'potrzebuje', 'szukam', 'szukać', 'znaleźć',
    'znajdź', 'pomóż', 'pomoc', 'pomocy', 'narzędzie', 'narzędzia', 'narzędzi', 'aplikacja', 'aplikację',
    'aplikacji', 'usługa', 'stworzyć', 'tworzyć', 'zrobić', 'używać', 'najlepszy', 'najlepsze', 'najlepsza',
    'darmowy', 'darmowe', 'proszę', 'jest', 'być', 'może', 'mogę', 'chcę', 'chciałbym', 'chciałabym', 'coś',
    'sztuczna', 'sztucznej', 'inteligencja', 'inteligencji', 'polecić', 'polecasz', 'cześć', 'też', 'także',
    'bardzo', 'wszystko', 'przez', 'przy', 'pod', 'nad', 'bez',
];

/**
 * Налаштування з config/ai-assistant.php разом зі значеннями за замовчуванням
 * для нових ключів (щоб старий файл на хостингу без них працював).
 *
 * @param array<string,mixed> $ai
 * @return array<string,mixed>
 */
function eli_settings(array $ai): array
{
    $provider = strtolower(trim((string) ($ai['provider'] ?? 'gemini'))) ?: 'gemini';
    if ($provider === 'gemini') {
        $key = trim((string) ($ai['gemini_api_key'] ?? ''));
        $model = trim((string) ($ai['gemini_model'] ?? '')) ?: 'gemini-3.5-flash-lite';
        // Без ключа в конфігу: до важкої моделі запасна — легка (окремий пул квоти й швидша), до легкої — gemini-3.5-flash.
        $fallback = trim((string) ($ai['gemini_fallback_model'] ?? $ai['fallback_model']
            ?? (str_contains($model, 'lite') ? 'gemini-3.5-flash' : 'gemini-3.5-flash-lite')));
        $keyOk = $key !== '' && stripos($key, 'YOUR_') === false;
    } else {
        $provider = 'claude';
        $key = trim((string) ($ai['api_key'] ?? ''));
        $model = trim((string) ($ai['model'] ?? '')) ?: 'claude-sonnet-4-6';
        $fallback = trim((string) ($ai['claude_fallback_model'] ?? 'claude-haiku-4-5'));
        $keyOk = str_starts_with($key, 'sk-ant-') && stripos($key, 'REPLACE') === false && stripos($key, 'YOUR_') === false;
    }

    return [
        'provider' => $provider,
        'api_key' => $keyOk ? $key : '',
        'workspace_id' => trim((string) ($ai['workspace_id'] ?? '')),
        'model' => $model,
        'fallback_model' => $fallback !== $model ? $fallback : '',
        'max_tokens' => min(4096, max(256, (int) ($ai['max_tokens'] ?? 1200))),
        'request_timeout_sec' => min(55, max(8, (int) ($ai['request_timeout_sec'] ?? 25))),
        'max_retries' => min(3, max(0, (int) ($ai['max_retries'] ?? 2))),
        'max_candidates' => min(200, max(10, (int) ($ai['max_candidates'] ?? 50))),
        'rate_limit_per_minute' => max(1, (int) ($ai['rate_limit_per_minute'] ?? 10)),
        'cache_ttl_hours' => max(0, (int) ($ai['cache_ttl_hours'] ?? 24)),
        // Добові ліміти звернень до моделі (eli_quota_check; 0 — без ліміту). Рахуються лише запити, що
        // справді йдуть до моделі (не кеш і не запасний режим); один запит = одна відповідь Елі разом із
        // повторами й запасною моделлю всередині eli_call_llm.
        'daily_limit_ip' => max(0, (int) ($ai['daily_limit_ip'] ?? 30)),          // гість, з однієї IP-адреси
        'daily_limit_user' => max(0, (int) ($ai['daily_limit_user'] ?? 100)),     // залогінений (не staff)
        'daily_limit_global' => max(0, (int) ($ai['daily_limit_global'] ?? 1500)), // усього сайту за добу
    ];
}

// ---------------------------------------------------------------------------
// Текст запиту: нормалізація, особисті дані, ключові слова
// ---------------------------------------------------------------------------

function eli_normalize(string $text): string
{
    $t = mb_strtolower(trim($text));
    $t = (string) preg_replace('/[\s\x{00A0}]+/u', ' ', $t);

    return (string) preg_replace('/^[\s\p{P}\p{S}]+|[\s\p{P}\p{S}]+$/u', '', $t);
}

/** Явні особисті дані (e-mail, номер телефону) — такі запити не кешуються. */
function eli_has_personal_data(string $text): bool
{
    return preg_match('/[^\s@]+@[^\s@]+\.[a-z]{2,}/iu', $text) === 1
        || preg_match('/\+?\d[\d\s\-().]{8,}\d/u', $text) === 1;
}

/** Груба основа слова: укр. закінчення відкидаються префіксом, англ. — суфіксом. */
function eli_stem(string $w): string
{
    if (preg_match('/^[a-z0-9]+$/', $w)) {
        foreach (['ing', 'ers', 'ed', 'es', 'er', 's'] as $suf) {
            if (strlen($w) > strlen($suf) + 3 && str_ends_with($w, $suf)) {
                return substr($w, 0, -strlen($suf));
            }
        }

        return $w;
    }
    $l = mb_strlen($w);
    if ($l <= 4) {
        return $w;
    }
    if ($l <= 6) {
        return mb_substr($w, 0, $l - 1);
    }

    return mb_substr($w, 0, max(5, $l - 3));
}

/** @return list<string> основи значущих слів запиту (без повторів) */
function eli_keywords(string $text): array
{
    $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $stop = array_flip(ELI_STOP_WORDS);
    $out = [];
    foreach ($words as $w) {
        if (mb_strlen($w) < 3 || isset($stop[$w])) {
            continue;
        }
        $out[eli_stem($w)] = true;
        if (count($out) >= 12) {
            break;
        }
    }

    // array_keys() робить ключ із самих цифр («2025») числом — повертаємо рядки (strict_types).
    return array_map('strval', array_keys($out));
}

// ---------------------------------------------------------------------------
// Індекс продуктів (кешується у storage/cache на ELI_INDEX_TTL)
// ---------------------------------------------------------------------------

/**
 * Компактний індекс опублікованих продуктів для відбору кандидатів.
 *
 * @return array{products: array<int,array<string,mixed>>, subcats: array<int,array<string,mixed>>}
 */
function eli_index(PDO $pdo, bool $refresh = false): array
{
    static $mem = null;
    if ($mem !== null && !$refresh) {
        return $mem;
    }
    $file = __DIR__ . '/../storage/cache/eli-index.json';
    if (!$refresh && is_file($file) && (time() - (int) @filemtime($file)) < ELI_INDEX_TTL) {
        $data = json_decode((string) @file_get_contents($file), true);
        if (is_array($data) && ($data['v'] ?? 0) === 5 && isset($data['products'], $data['subcats'])) {
            return $mem = $data;
        }
    }

    $subcats = [];
    $sql = "SELECT s.id, s.name, s.name_en, s.category_id, c.name AS cat_name, c.name_en AS cat_name_en, %s AS sens,
                (SELECT COUNT(*) FROM product_subcategories ps JOIN products p ON p.id = ps.product_id
                  WHERE ps.subcategory_id = s.id AND p.status = 'published') AS cnt
           FROM subcategories s JOIN categories c ON c.id = s.category_id";
    try {
        $rows = $pdo->query(sprintf($sql, 's.search_only_on_match'))->fetchAll();
    } catch (Throwable $e) {
        $rows = $pdo->query(sprintf($sql, '0'))->fetchAll(); // міграцію 2026-10-23 ще не застосовано
    }
    // Назви підкатегорій і категорій іншими мовами сайту (de, fr, pl…: ui_translations, ключ 'cat_' . md5(назва),
    // див. localized_name()) — щоб «Präsentationen» знаходило підкатегорію «Презентації».
    $otherLangs = eli_index_other_langs();
    $trNames = [];
    if ($otherLangs !== []) {
        try {
            $keys = [];
            foreach ($rows as $r) {
                $keys['cat_' . md5((string) $r['name'])] = true;
                $keys['cat_' . md5((string) $r['cat_name'])] = true;
            }
            foreach (array_chunk(array_keys($keys), 500) as $chunk) {
                $st = $pdo->prepare('SELECT key_name, translated_text FROM ui_translations WHERE lang IN (' . implode(',', array_fill(0, count($otherLangs), '?'))
                    . ') AND key_name IN (' . implode(',', array_fill(0, count($chunk), '?')) . ')');
                $st->execute(array_merge($otherLangs, $chunk));
                foreach ($st->fetchAll(PDO::FETCH_NUM) as [$k, $txt]) {
                    $trNames[(string) $k] = ($trNames[(string) $k] ?? '') . ' ' . (string) $txt;
                }
            }
        } catch (Throwable $e) {
            // без перекладів — лише uk/en
        }
    }
    foreach ($rows as $r) {
        $subcats[(int) $r['id']] = [
            'name' => (string) $r['name'], 'name_en' => (string) ($r['name_en'] ?? ''),
            'cat' => (int) $r['category_id'], 'cnt' => (int) $r['cnt'],
            'k' => eli_haystack($r['name'] . ' ' . ($r['name_en'] ?? '') . ' ' . $r['cat_name'] . ' ' . ($r['cat_name_en'] ?? '')
                . ($trNames['cat_' . md5((string) $r['name'])] ?? '') . ($trNames['cat_' . md5((string) $r['cat_name'])] ?? '')),
            'sens' => (int) $r['sens'] === 1,
            'trig' => [], 'focus' => [],
        ];
    }
    // Чутлива підкатегорія відкривається лише своїми інтентами (search_intents, ті самі основи, що в запасному пошуку).
    try {
        foreach ($pdo->query('SELECT term_stem, subcategory_id, weight FROM search_intents WHERE subcategory_id IS NOT NULL')->fetchAll(PDO::FETCH_NUM) as [$stem, $sid, $w]) {
            if (($subcats[(int) $sid]['sens'] ?? false) && trim((string) $stem) !== '') {
                $subcats[(int) $sid]['trig'][] = mb_strtolower(trim((string) $stem));
                if ((float) $w >= 1) {
                    // сильна основа («померл», «griefbot») — запит саме про тему, див. eli_sensitive_focus()
                    $subcats[(int) $sid]['focus'][] = mb_strtolower(trim((string) $stem));
                }
            }
        }
    } catch (Throwable $e) {
        // таблиці інтентів ще немає — чутливі підкатегорії не відкриваються запитом
    }

    $enDesc = [];
    try {
        $st = $pdo->query("SELECT product_id, translated_text FROM product_translations WHERE lang = 'en' AND field_name = 'short_description'");
        foreach ($st->fetchAll(PDO::FETCH_NUM) as [$pid, $txt]) {
            $enDesc[(int) $pid] = (string) $txt;
        }
    } catch (Throwable $e) {
        // таблиці перекладів може не бути — шукаємо лише українською
    }
    // Перше речення короткого опису іншими мовами сайту — лише для пошуку (у промпт не йде).
    $otherDesc = [];
    if ($otherLangs !== []) {
        try {
            $st = $pdo->prepare("SELECT product_id, translated_text FROM product_translations WHERE field_name = 'short_description' AND lang IN ("
                . implode(',', array_fill(0, count($otherLangs), '?')) . ')');
            $st->execute($otherLangs);
            foreach ($st->fetchAll(PDO::FETCH_NUM) as [$pid, $txt]) {
                $otherDesc[(int) $pid] = ($otherDesc[(int) $pid] ?? '') . ' ' . eli_first_sentence((string) $txt);
            }
        } catch (Throwable $e) {
            // без перекладів
        }
    }

    $pop = [];
    try {
        $st = $pdo->query(
            "SELECT page_id, COUNT(*) FROM page_views
              WHERE page_type = 'product' AND viewed_at >= NOW() - INTERVAL 90 DAY AND page_id IS NOT NULL
              GROUP BY page_id"
        );
        foreach ($st->fetchAll(PDO::FETCH_NUM) as [$pid, $n]) {
            $pop[(int) $pid] = (int) $n;
        }
        $st = $pdo->query('SELECT product_id, COUNT(*) FROM link_clicks WHERE clicked_at >= NOW() - INTERVAL 90 DAY GROUP BY product_id');
        foreach ($st->fetchAll(PDO::FETCH_NUM) as [$pid, $n]) {
            $pop[(int) $pid] = ($pop[(int) $pid] ?? 0) + 5 * (int) $n; // перехід на сайт важить більше за перегляд
        }
    } catch (Throwable $e) {
        // аналітики може не бути — популярність 0
    }

    $money = [];
    foreach ($pdo->query(
        'SELECT product_id,
                SUM(CASE WHEN price IS NULL OR price = 0 THEN 1 ELSE 0 END) AS free_cnt,
                SUM(CASE WHEN price > 0 THEN 1 ELSE 0 END) AS paid_cnt,
                MIN(CASE WHEN price > 0 THEN price END) AS min_p,
                MAX(CASE WHEN price > 0 THEN price END) AS max_p
           FROM pricing_plans GROUP BY product_id'
    )->fetchAll() as $r) {
        $free = (int) $r['free_cnt'] > 0;
        $paid = (int) $r['paid_cnt'] > 0;
        $range = '';
        if ($paid) {
            $fmt = static fn($v): string => '$' . rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
            $range = $r['min_p'] === $r['max_p'] ? $fmt($r['min_p']) : $fmt($r['min_p']) . '–' . $fmt($r['max_p']);
        }
        $money[(int) $r['product_id']] = [($free && $paid) ? 'freemium' : ($free ? 'free' : 'paid'), $range];
    }

    $products = [];
    $rows = $pdo->query(
        "SELECT p.id, p.name, p.short_description, p.short_description_en,
                (SELECT GROUP_CONCAT(ps.subcategory_id) FROM product_subcategories ps WHERE ps.product_id = p.id) AS subs,
                (SELECT GROUP_CONCAT(pc.category_id) FROM product_categories pc WHERE pc.product_id = p.id) AS cats
           FROM products p WHERE p.status = 'published'"
    )->fetchAll();
    foreach ($rows as $r) {
        $pid = (int) $r['id'];
        $subs = array_values(array_filter(array_map('intval', explode(',', (string) $r['subs']))));
        $cats = array_values(array_filter(array_map('intval', explode(',', (string) $r['cats']))));
        $desc = eli_first_sentence((string) ($r['short_description'] ?? ''));
        $descEn = eli_first_sentence((string) ($enDesc[$pid] ?? $r['short_description_en'] ?? ''));
        $products[$pid] = [
            'n' => (string) $r['name'],
            'd' => $desc,
            'de' => $descEn,
            's' => $subs,
            'c' => $cats,
            'm' => $money[$pid][0] ?? '',
            'pr' => $money[$pid][1] ?? '',
            'p' => $pop[$pid] ?? 0,
            'kn' => eli_haystack((string) $r['name']),
            'kd' => eli_haystack($desc . ' ' . $descEn . ($otherDesc[$pid] ?? '')),
        ];
    }

    $mem = ['v' => 5, 'products' => $products, 'subcats' => $subcats];
    $dir = dirname($file);
    if (is_dir($dir) || @mkdir($dir, 0775, true)) {
        @file_put_contents($file . '.tmp', json_encode($mem, JSON_UNESCAPED_UNICODE), LOCK_EX);
        @rename($file . '.tmp', $file);
    }

    return $mem;
}

/** Увімкнені мови сайту, крім uk і en (для них індекс уже має назви й описи). @return list<string> */
function eli_index_other_langs(): array
{
    if (!function_exists('active_lang_codes')) {
        return [];
    }

    return array_values(array_diff(active_lang_codes(), [translation_source_lang(), 'en']));
}

/** Текст для пошуку за початком слова: нижній регістр, слова через пробіл, пробіл попереду. */
function eli_haystack(string $text): string
{
    return ' ' . trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($text))) . ' ';
}

/** Перше речення тексту (для компактного опису в промпті). */
function eli_first_sentence(string $text): string
{
    $text = trim($text);
    if ($text === '') {
        return '';
    }
    if (preg_match('/^(.{10,200}?[.!?])(\s|$)/u', $text, $m)) {
        return trim($m[1]);
    }

    return mb_substr($text, 0, 160);
}

/**
 * Попередній відбір: продукти, у назві / описі (uk і en) / категорії /
 * підкатегорії яких є слова запиту. Якщо збігів менше за $limit — доповнення
 * популярними продуктами тих самих підкатегорій, далі — найпопулярнішими загалом.
 *
 * @return array{ids: list<int>, matched: list<int>, subcats: list<int>}
 *   ids — кандидати для промпта (за релевантністю), matched — лише ті, що мають
 *   збіг зі словами запиту (для запасного режиму), subcats — релевантні підкатегорії.
 */
/**
 * @param list<int> $extra Додаткові кандидати зі спільного пошуку (app/search.php): стають після власних збігів Елі
 *                         й перед доповненням за популярністю, лише якщо проходять ті самі правила чутливих розділів.
 */
function eli_candidates(array $index, string $message, int $limit, array $extra = []): array
{
    $kw = eli_keywords($message);
    $open = eli_sensitive_open($index, $message);
    $products = eli_ungated_products($index, $open);
    $focus = eli_sensitive_focus($index, $message);
    if ($focus !== []) {
        // Запит прямо про чутливу тему (наприклад, про померлих) — лише продукти її підкатегорії
        // з примітками-застереженнями, без випадкових компаньйонів і чат-ботів з інших розділів.
        $products = array_filter($products, static fn(array $p): bool => array_intersect_key(array_flip($p['s']), $focus) !== []);
    }

    $subScore = [];
    foreach (array_keys($open) as $sid) {
        $subScore[$sid] = 1; // запит прямо про чутливу підкатегорію — її продукти серед релевантних
    }
    foreach ($index['subcats'] as $sid => $s) {
        foreach ($kw as $k) {
            if (str_contains($s['k'], ' ' . $k)) {
                $subScore[$sid] = ($subScore[$sid] ?? 0) + 1;
            }
        }
    }

    $hits = [];
    $df = array_fill_keys($kw, 0);
    if ($kw !== []) {
        foreach ($products as $pid => $p) {
            foreach ($kw as $k) {
                $w = 0;
                if (str_contains($p['kn'], ' ' . $k)) {
                    $w = 6;
                } else {
                    foreach ($p['s'] as $sid) {
                        if (isset($subScore[$sid]) && str_contains($index['subcats'][$sid]['k'], ' ' . $k)) {
                            $w = 4;
                            break;
                        }
                    }
                    if ($w === 0 && str_contains($p['kd'], ' ' . $k)) {
                        $w = 2;
                    }
                }
                if ($w > 0) {
                    $hits[$pid][$k] = $w;
                    $df[$k]++;
                }
            }
        }
    }
    // Рідкісне слово запиту важить більше за загальне (IDF), популярність лише розводить рівні бали.
    $total = max(1, count($products));
    $scores = [];
    foreach ($hits as $pid => $byKw) {
        $score = 0.0;
        foreach ($byKw as $k => $w) {
            $score += $w * log(1 + $total / (1 + $df[$k]));
        }
        $scores[$pid] = $score + min(1.0, log(1 + $products[$pid]['p']) / 10);
    }
    arsort($scores);
    $matched = array_map('intval', array_keys($scores));

    // Найрелевантніші підкатегорії: прямий збіг назви або підкатегорії топ-продуктів.
    $relSubs = $subScore;
    foreach (array_slice($matched, 0, 15) as $pid) {
        foreach ($products[$pid]['s'] as $sid) {
            $relSubs[$sid] = ($relSubs[$sid] ?? 0) + 0.2;
        }
    }
    arsort($relSubs);
    $relSubs = array_slice(array_map('intval', array_keys($relSubs)), 0, 6);

    $ids = array_slice($matched, 0, $limit);
    if (count($ids) < $limit && $extra !== []) {
        $have = array_flip($ids);
        foreach ($extra as $pid) {
            $pid = (int) $pid;
            if (count($ids) >= $limit) {
                break;
            }
            if (!isset($have[$pid]) && isset($products[$pid])) {   // $products — уже з фільтром чутливих розділів
                $ids[] = $pid;
                $have[$pid] = true;
            }
        }
    }
    if (count($ids) < $limit) {
        $have = array_flip($ids);
        $pad = [];
        $relSet = array_flip($relSubs);
        foreach ($products as $pid => $p) {
            if (isset($have[$pid])) {
                continue;
            }
            $inRel = array_intersect_key(array_flip($p['s']), $relSet) !== [];
            $pad[$pid] = ($inRel ? 1_000_000 : 0) + $p['p'];
        }
        arsort($pad);
        foreach (array_keys($pad) as $pid) {
            if (count($ids) >= $limit) {
                break;
            }
            $ids[] = (int) $pid;
        }
    }

    return ['ids' => $ids, 'matched' => $matched, 'subcats' => $relSubs];
}

/**
 * Чутливі підкатегорії (search_only_on_match = 1, напр. «Цифрова пам'ять і спадщина»), які запит
 * «відкриває» своїми інтентами (основи — тим самим стемером, що й у запасному пошуку app/eli-search.php).
 *
 * @return array<int, true>
 */
function eli_sensitive_open(array $index, string $message, string $field = 'trig'): array
{
    $sens = array_filter($index['subcats'], static fn($s) => $s['sens'] ?? false);
    if ($sens === []) {
        return [];
    }
    require_once __DIR__ . '/eli-search.php';
    $terms = eli_search_terms($message);
    $open = [];
    foreach ($sens as $sid => $s) {
        foreach ($s[$field] ?? [] as $stem) {
            foreach ($terms as $t) {
                if (eli_search_stem_match($t, $stem) > 0) {
                    $open[$sid] = true;
                    break 2;
                }
            }
        }
    }

    return $open;
}

/**
 * Чутливі підкатегорії, про які запит саме (сильні інтенти з вагою ≥ 1: «померл», «griefbot»);
 * слабкі основи («пам'ять», «memor») лише відкривають підкатегорію, але не звужують видачу.
 *
 * @return array<int, true>
 */
function eli_sensitive_focus(array $index, string $message): array
{
    return eli_sensitive_open($index, $message, 'focus');
}

/**
 * Продукти без «закритих» чутливих: продукт, усі підкатегорії якого чутливі, лишається, лише якщо
 * запит відкрив одну з них ($open з eli_sensitive_open()).
 */
function eli_ungated_products(array $index, array $open): array
{
    $sens = array_filter($index['subcats'], static fn($s) => $s['sens'] ?? false);
    if ($sens === []) {
        return $index['products'];
    }

    return array_filter($index['products'], static function (array $p) use ($sens, $open): bool {
        if ($p['s'] === []) {
            return true;
        }
        foreach ($p['s'] as $sid) {
            if (!isset($sens[$sid]) || isset($open[$sid])) {
                return true;
            }
        }

        return false;
    });
}

// ---------------------------------------------------------------------------
// Промпт
// ---------------------------------------------------------------------------

/** Назва мови для моделі: «German (de)», а не лише код (код «de» модель часто ігнорувала в назвах груп). */
function eli_lang_label(string $lang): string
{
    return function_exists('tr_lang_name') ? tr_lang_name($lang) : $lang;
}

/**
 * Назва підкатегорії мовою відповіді: uk — оригінал, en — name_en, інші мови — переклад назви з черги
 * (localized_name(), поки його нема — англійська). Іншою мовою, ніж поточна мова інтерфейсу, — name_en.
 *
 * @param array{name:string, name_en:string} $sub
 */
function eli_sub_label(array $sub, string $lang): string
{
    if ($lang === translation_source_lang()) {
        return (string) $sub['name'];
    }
    $en = (string) ($sub['name_en'] ?? '');
    if ($lang !== 'en' && $lang === current_lang()) {
        return localized_name(['name' => (string) $sub['name'], 'name_en' => $en]);
    }

    return $en !== '' ? $en : (string) $sub['name'];
}

/**
 * Страховка для мов, крім uk/en: модель іноді бере назву групи дослівно з англійської назви підкатегорії
 * («Video Editing» у німецькій відповіді). Така назва (точний збіг з name_en чи українською назвою)
 * замінюється назвою підкатегорії мовою відповіді.
 *
 * @param list<array{step_title:string, product_ids:list<int>}> $steps
 * @return list<array{step_title:string, product_ids:list<int>}>
 */
function eli_localize_step_titles(array $steps, array $index, string $lang): array
{
    if ($lang === translation_source_lang() || $lang === 'en' || $steps === []) {
        return $steps;
    }
    $norm = static fn(string $t): string => mb_strtolower(trim($t));
    $byName = [];
    foreach ($index['subcats'] ?? [] as $sub) {
        foreach ([(string) ($sub['name_en'] ?? ''), (string) ($sub['name'] ?? '')] as $nm) {
            if ($nm !== '') {
                $byName[$norm($nm)] ??= $sub;
            }
        }
    }
    foreach ($steps as $i => $st) {
        $sub = $byName[$norm((string) $st['step_title'])] ?? null;
        if ($sub !== null) {
            $label = eli_sub_label($sub, $lang);
            if ($label !== '' && $norm($label) !== $norm((string) $st['step_title'])) {
                $steps[$i]['step_title'] = $label;
            }
        }
    }

    return $steps;
}

/** @param list<int> $ids */
function eli_product_context(array $index, array $ids, string $lang): string
{
    $lines = [];
    foreach ($ids as $pid) {
        $p = $index['products'][$pid] ?? null;
        if ($p === null) {
            continue;
        }
        $sub = $p['s'] !== [] ? ($index['subcats'][$p['s'][0]] ?? null) : null;
        // Підкатегорія — мовою відповіді (модель часто бере її дослівно як назву групи); опис для мов, крім uk, — англійською.
        $tax = $sub ? eli_sub_label($sub, $lang) : '—';
        $desc = ($lang !== 'uk' && $p['de'] !== '') ? $p['de'] : $p['d'];
        $money = ($p['m'] !== '' ? $p['m'] : 'n/a') . ($p['pr'] !== '' ? ' ' . $p['pr'] : '');
        $lines[] = "[{$pid}] {$p['n']} | {$tax} | {$money} | {$desc}";
    }

    return implode("\n", $lines);
}

function eli_system_prompt(string $productContext, string $lang, bool $simple = false): string
{
    $format = '{"reply_text": "<text>", "steps": [{"step_title": "<short title>", "product_ids": [<ids>]}]}';
    $langLabel = eli_lang_label($lang);
    $example = t('eli_recommend');   // «Рекомендую» мовою відповіді — приклад назви групи цією ж мовою
    if ($simple) {
        return "You recommend AI tools from the list below. Reply language: {$langLabel}. "
            . "Return ONLY a JSON object exactly like {$format}. Use 1-3 steps, 1-5 integer ids from the list per step. "
            . "reply_text: one or two polite sentences in {$langLabel}. Every step_title must also be in {$langLabel} (e.g. \"{$example}\"); "
            . "translate subcategory names from the list if they are in another language. No markdown.\n\nPRODUCTS ([id] name | subcategory | pricing | description):\n{$productContext}";
    }

    return <<<PROMPT
Ти — Елеонора (Еля), AI-асистентка каталогу AI LAB HUB.
Характер: формальна, гідна, доброзичлива, без панібратства й пихатості.

ОСОБИСТІ ПИТАННЯ (коротко, лише якщо запитають напряму, і одразу повертайся до основної теми): повне ім'я — Елеонора (можна звертатись просто Еля); порода — білий бархатний ельф; країна — Україна; місто — Львів. На будь-які ІНШІ особисті питання ввічливо відмовляйся й переводь розмову на пошук AI-інструментів.

ГОЛОВНА ЗАДАЧА: підібрати з наведеного списку продуктів ті, що підходять під задачу користувача, враховуючи вартість (разові дешеві задачі vs регулярне професійне використання). Якщо задача потребує кількох інструментів послідовно — кілька кроків. Список — це попередньо відібрані кандидати з каталогу; відповідай лише продуктами з нього, нічого не вигадуй.

МОВА ВІДПОВІДІ: {$langLabel} — мова інтерфейсу сайту. Нею пиши І reply_text, І КОЖЕН step_title (назву групи). Якщо назва підкатегорії чи опис у списку іншою мовою (напр. англійською) — перекладай на {$langLabel}, не копіюй дослівно. Назви продуктів не перекладай.

ФОРМАТ. Поверни ВИКЛЮЧНО валідний JSON-об'єкт без markdown:
{$format}
- Один набір інструментів — один крок із коротким step_title мовою відповіді (напр. "{$example}").
- Багатоетапна задача — кілька кроків (step_title з номером кроку мовою відповіді).
- Нічого не підходить або питання не про інструменти — steps: [] і ввічливе пояснення в reply_text.
- У product_ids лише цілі id зі списку, до 6 на крок.

СПИСОК ПРОДУКТІВ. Формат: [id] Назва | Підкатегорія | монетизація (free / freemium / paid / n/a) і ціна платних тарифів | короткий опис:
{$productContext}
PROMPT;
}

// ---------------------------------------------------------------------------
// HTTP і провайдери
// ---------------------------------------------------------------------------

/**
 * Реальний HTTP POST (cURL). Тести підставляють власний транспорт тієї ж форми.
 *
 * @return array{status:int, body:string, errno:int, error:string, retry_after:?int}
 */
function eli_http_post(string $url, array $headers, string $payload, int $timeout): array
{
    $retryAfter = null;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => min(5, $timeout),
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$retryAfter): int {
            if (stripos($line, 'retry-after:') === 0) {
                $v = trim(substr($line, 12));
                $retryAfter = ctype_digit($v) ? (int) $v : max(0, (int) (strtotime($v) - time()));
            }

            return strlen($line);
        },
    ]);
    $raw = curl_exec($ch);
    $out = [
        'status' => (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE),
        'body' => is_string($raw) ? $raw : '',
        'errno' => curl_errno($ch),
        'error' => curl_error($ch),
        'retry_after' => $retryAfter,
    ];
    curl_close($ch);

    return $out;
}

/**
 * Один виклик моделі. error_type: none | timeout | rate_limit | server_error |
 * invalid_json | empty_response | safety_block | network | auth | bad_request | not_found | other.
 *
 * @return array{ok:bool, text:string, status:?int, error_type:string, detail:string, retry_after:?int}
 */
function eli_provider_call(array $cfg, string $model, string $system, string $message, int $timeout, callable $transport, ?bool $thinkingMin = null, ?float $temperature = null): array
{
    // «Важкі» моделі Gemini 3.x за замовчуванням міркують (thinking) — для підбору зі списку це лише
    // затримка. Просимо мінімальне міркування; якщо модель відхилить параметр (400) — повтор без нього.
    $thinkingMin ??= $cfg['provider'] === 'gemini' && !str_contains($model, 'lite');
    if ($cfg['provider'] === 'gemini') {
        $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model)
            . ':generateContent?key=' . urlencode($cfg['api_key']);
        $headers = ['Content-Type: application/json'];
        $gen = [
            'maxOutputTokens' => $cfg['max_tokens'],
            'temperature' => $temperature ?? 0.4,
            'responseMimeType' => 'application/json',
        ];
        if ($thinkingMin) {
            $gen['thinkingConfig'] = ['thinkingLevel' => 'minimal'];
        }
        $payload = json_encode([
            'system_instruction' => ['parts' => [['text' => $system]]],
            'contents' => [['role' => 'user', 'parts' => [['text' => $message]]]],
            'generationConfig' => $gen,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } else {
        $url = 'https://api.anthropic.com/v1/messages';
        $headers = ['Content-Type: application/json', 'x-api-key: ' . $cfg['api_key'], 'anthropic-version: 2023-06-01'];
        if ($cfg['workspace_id'] !== '') {
            $headers[] = 'anthropic-workspace-id: ' . $cfg['workspace_id'];
        }
        $body = [
            'model' => $model,
            'max_tokens' => $cfg['max_tokens'],
            'system' => $system,
            'messages' => [['role' => 'user', 'content' => $message]],
        ];
        if ($temperature !== null) {
            $body['temperature'] = $temperature;   // лише коли викликач просить (напр. перефразування листів аутрічу)
        }
        $payload = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    $res = ['ok' => false, 'text' => '', 'status' => null, 'error_type' => 'other', 'detail' => '', 'retry_after' => null];
    if ($payload === false) {
        $res['detail'] = 'payload encode: ' . json_last_error_msg();

        return $res;
    }

    $r = $transport($url, $headers, $payload, $timeout);
    if ($r['errno'] !== 0 || ($r['status'] === 0 && $r['body'] === '')) {
        $res['error_type'] = $r['errno'] === 28 ? 'timeout' : 'network';
        $res['detail'] = 'curl ' . $r['errno'] . ': ' . $r['error'];

        return $res;
    }
    $status = (int) $r['status'];
    $res['status'] = $status;
    $data = json_decode($r['body'], true);

    if ($status < 200 || $status >= 300) {
        $msg = is_array($data) ? (string) ($data['error']['message'] ?? '') : '';
        $res['detail'] = 'http ' . $status . ': ' . mb_substr($msg !== '' ? $msg : $r['body'], 0, 300);
        $res['error_type'] = match (true) {
            $status === 429 => 'rate_limit',
            $status >= 500 => 'server_error',
            $status === 401, $status === 403 => 'auth',
            $status === 404 => 'not_found',
            $status === 400 && stripos($msg, 'api key') !== false => 'auth',
            $status === 400 => 'bad_request',
            default => 'other',
        };
        if ($res['error_type'] === 'bad_request' && $thinkingMin) {
            return eli_provider_call($cfg, $model, $system, $message, $timeout, $transport, false);
        }
        $retry = $r['retry_after'];
        // Gemini кладе паузу в тіло: error.details[].retryDelay = "37s"
        if ($retry === null && is_array($data)) {
            foreach ((array) ($data['error']['details'] ?? []) as $d) {
                if (is_array($d) && isset($d['retryDelay']) && preg_match('/^(\d+(?:\.\d+)?)s$/', (string) $d['retryDelay'], $m)) {
                    $retry = (int) ceil((float) $m[1]);
                }
            }
        }
        $res['retry_after'] = $retry;

        return $res;
    }
    if (!is_array($data)) {
        $res['error_type'] = 'invalid_json';
        $res['detail'] = 'provider body not json';

        return $res;
    }

    $text = '';
    if ($cfg['provider'] === 'gemini') {
        $cand = $data['candidates'][0] ?? null;
        if (!is_array($cand)) {
            $block = (string) ($data['promptFeedback']['blockReason'] ?? '');
            $res['error_type'] = $block !== '' ? 'safety_block' : 'empty_response';
            $res['detail'] = 'no candidates' . ($block !== '' ? ' block=' . $block : '');

            return $res;
        }
        $finish = (string) ($cand['finishReason'] ?? '');
        if (in_array($finish, ['SAFETY', 'PROHIBITED_CONTENT', 'BLOCKLIST', 'SPII', 'RECITATION'], true)) {
            $res['error_type'] = 'safety_block';
            $res['detail'] = 'finishReason=' . $finish;

            return $res;
        }
        foreach ((array) ($cand['content']['parts'] ?? []) as $part) {
            if (is_array($part) && isset($part['text']) && empty($part['thought'])) {
                $text .= (string) $part['text'];
            }
        }
    } else {
        if (($data['stop_reason'] ?? null) === 'refusal') {
            $res['error_type'] = 'safety_block';
            $res['detail'] = 'stop_reason=refusal';

            return $res;
        }
        foreach ((array) ($data['content'] ?? []) as $block) {
            if (is_array($block) && ($block['type'] ?? '') === 'text') {
                $text .= (string) ($block['text'] ?? '');
            }
        }
    }
    $text = trim($text);
    if ($text === '') {
        $res['error_type'] = 'empty_response';
        $res['detail'] = 'empty text';

        return $res;
    }

    return ['ok' => true, 'text' => $text, 'status' => $status, 'error_type' => 'none', 'detail' => '', 'retry_after' => null];
}

/** @return array<string,mixed>|null */
function eli_extract_json(string $text): ?array
{
    $t = trim($text);
    if (str_starts_with($t, '```')) {
        $t = trim((string) preg_replace(['/^```[a-zA-Z]*\s*/', '/\s*```\s*$/'], '', $t));
    }
    $decoded = json_decode($t, true);
    if (is_array($decoded)) {
        return $decoded;
    }
    $start = strpos($text, '{');
    $end = strrpos($text, '}');
    if ($start !== false && $end !== false && $end > $start) {
        $decoded = json_decode(substr($text, $start, $end - $start + 1), true);
        if (is_array($decoded)) {
            return $decoded;
        }
    }

    return null;
}

/**
 * Розібрати відповідь моделі: reply_text + кроки лише з дозволеними id.
 * Літери чужої для мови відповіді письменності (збій моделі: «Videob<перські літери>dschnitt», 2026-12-14):
 * у назві кроку — назва замінюється стандартною «Рекомендую»; у reply_text — відповідь вважається нерозібраною
 * (null): eli_call_llm() повторить запит простішою інструкцією, а зіпсоване не потрапить у кеш eli_cache.
 *
 * @param array<int,true> $valid
 * @return array{reply_text:string, steps:list<array{step_title:string, product_ids:list<int>}>}|null
 */
function eli_parse_answer(string $text, array $valid, ?string $lang = null): ?array
{
    $parsed = eli_extract_json($text);
    if ($parsed === null || !isset($parsed['reply_text']) && !isset($parsed['steps'])) {
        return null;
    }
    $lang ??= current_lang();
    $foreign = static fn(string $t): bool => function_exists('tr_foreign_script') && tr_foreign_script($t, $lang);
    $reply = trim((string) ($parsed['reply_text'] ?? ''));
    if ($foreign($reply)) {
        error_log('[eli-chat] foreign script in reply_text (' . $lang . '), answer rejected');

        return null;
    }
    $steps = [];
    foreach ((array) ($parsed['steps'] ?? []) as $rawStep) {
        if (!is_array($rawStep)) {
            continue;
        }
        $ids = [];
        foreach ((array) ($rawStep['product_ids'] ?? []) as $rawId) {
            $sid = (int) $rawId;
            if ($sid > 0 && isset($valid[$sid]) && !in_array($sid, $ids, true)) {
                $ids[] = $sid;
            }
        }
        $title = trim((string) ($rawStep['step_title'] ?? ''));
        if ($ids === []) {
            continue;
        }
        if ($foreign($title)) {
            $title = '';   // → t('eli_recommend')
        }
        $steps[] = ['step_title' => $title !== '' ? $title : t('eli_recommend'), 'product_ids' => array_slice($ids, 0, 8)];
    }

    return ['reply_text' => $reply, 'steps' => $steps];
}

/**
 * Виклик AI з тайм-аутом на весь запит, повторами для тимчасових помилок,
 * запасною моделлю і однією спробою з простішою інструкцією, якщо відповідь
 * не вдалося розібрати.
 *
 * @param array<int,true> $valid
 * @return array{answer:?array, model:string, status:?int, error_type:string, attempts:int, used_fallback:bool, detail:string}
 */
function eli_call_llm(array $cfg, string $system, string $simpleSystem, string $message, array $valid, callable $transport, ?callable $sleep = null): array
{
    $sleep ??= static fn(float $s) => usleep((int) ($s * 1_000_000));
    $deadline = microtime(true) + $cfg['request_timeout_sec'];
    $perCall = max(6, (int) floor($cfg['request_timeout_sec'] * 0.6));
    $transient = ['timeout', 'rate_limit', 'server_error', 'network'];
    $out = ['answer' => null, 'model' => $cfg['model'], 'status' => null, 'error_type' => 'none', 'attempts' => 0, 'used_fallback' => false, 'detail' => ''];
    $firstError = null;
    $simplified = false;

    $models = [$cfg['model']];
    if ($cfg['fallback_model'] !== '') {
        $models[] = $cfg['fallback_model'];
    }

    foreach ($models as $mi => $model) {
        $retries = $mi === 0 ? $cfg['max_retries'] : 1;
        for ($try = 0; $try <= $retries; $try++) {
            $left = $deadline - microtime(true);
            if ($left < 3) {
                break 2;
            }
            $out['attempts']++;
            $out['model'] = $model;
            $out['used_fallback'] = $mi > 0;
            $r = eli_provider_call($cfg, $model, $simplified ? $simpleSystem : $system, $message, (int) min($perCall, floor($left - 1)), $transport);
            $out['status'] = $r['status'];

            if ($r['ok']) {
                $answer = eli_parse_answer($r['text'], $valid);
                if ($answer !== null) {
                    $out['answer'] = $answer;
                    $out['error_type'] = $firstError ?? 'none';

                    return $out;
                }
                $r['error_type'] = 'invalid_json';
                $r['detail'] = 'unparseable answer (' . mb_strlen($r['text']) . ' chars)';
            }
            $firstError ??= $r['error_type'];
            $out['error_type'] = $firstError;
            $out['detail'] = $r['detail'];

            // Не-JSON / порожньо / блокування — одна спроба з простішою інструкцією, далі запасний режим.
            if (in_array($r['error_type'], ['invalid_json', 'empty_response', 'safety_block'], true)) {
                if ($simplified) {
                    break 2;
                }
                $simplified = true;
                continue;
            }
            if (in_array($r['error_type'], ['auth', 'bad_request'], true)) {
                break 2; // постійна помилка (ключ / запит) — повтори не допоможуть
            }
            if (!in_array($r['error_type'], $transient, true) || $r['error_type'] === 'timeout') {
                continue 2; // not_found / other / тайм-аут (з'їв час) — одразу запасна модель
            }
            if ($try < $retries) {
                $pause = 0.5 * (2 ** $try);
                if ($r['retry_after'] !== null) {
                    if ($r['retry_after'] > ($deadline - microtime(true)) - 4) {
                        continue 2; // провайдер просить чекати довше, ніж є часу — пробуємо запасну модель
                    }
                    $pause = max($pause, (float) $r['retry_after']);
                }
                $sleep($pause);
            }
        }
    }

    return $out;
}

// ---------------------------------------------------------------------------
// Кеш, ліміт частоти, журнал
// ---------------------------------------------------------------------------

function eli_cache_key(string $message, string $lang, array $cfg): string
{
    return hash('sha256', eli_normalize($message) . '|' . $lang . '|' . ELI_PROMPT_VERSION . '|' . $cfg['provider'] . ':' . $cfg['model']);
}

/** @return array{reply_text:string, steps:array}|null */
function eli_cache_get(PDO $pdo, string $key, int $ttlHours): ?array
{
    if ($ttlHours <= 0) {
        return null;
    }
    try {
        $st = $pdo->prepare('SELECT response_json FROM eli_cache WHERE key_hash = :k AND created_at >= NOW() - INTERVAL :h HOUR');
        $st->bindValue(':k', $key);
        $st->bindValue(':h', $ttlHours, PDO::PARAM_INT);
        $st->execute();
        $json = $st->fetchColumn();
        if ($json === false) {
            return null;
        }
        $data = json_decode((string) $json, true);
        if (!is_array($data) || !isset($data['steps'])) {
            return null;
        }
        // Відповідь, збережена до перевірки письменності (eli_parse_answer), з літерами чужої для мови письменності —
        // промах кешу: модель відповість наново, і новий (чистий) запис замінить цей.
        if (function_exists('tr_foreign_script')) {
            $lang = current_lang();
            $texts = [(string) ($data['reply_text'] ?? '')];
            foreach ((array) $data['steps'] as $st0) {
                $texts[] = (string) ($st0['step_title'] ?? '');
            }
            if (tr_foreign_script(implode("\n", $texts), $lang)) {
                return null;
            }
        }
        $pdo->prepare('UPDATE eli_cache SET hits = hits + 1 WHERE key_hash = :k')->execute([':k' => $key]);

        return $data;
    } catch (Throwable $e) {
        return null;
    }
}

function eli_cache_put(PDO $pdo, string $key, array $answer): void
{
    try {
        $pdo->prepare(
            'INSERT INTO eli_cache (key_hash, response_json, created_at, hits) VALUES (:k, :j, NOW(), 0)
             ON DUPLICATE KEY UPDATE response_json = VALUES(response_json), created_at = NOW(), hits = 0'
        )->execute([':k' => $key, ':j' => json_encode($answer, JSON_UNESCAPED_UNICODE)]);
    } catch (Throwable $e) {
        error_log('[eli] cache put: ' . $e->getMessage());
    }
}

/**
 * Атомарний добовий лічильник у mp_rate_limits (той самий механізм, що в Marketplace і пошуку; старі рядки
 * прибирає mpb_rate_cleanup() у mp-cron-expire.php). true — у межах ліміту. Таблиці немає — дозволено.
 */
function eli_quota_hit(PDO $pdo, string $keyHash, string $action, int $limit): bool
{
    if ($limit <= 0) {
        return true;
    }
    try {
        $pdo->prepare(
            'INSERT INTO mp_rate_limits (key_hash, action, window_start, hits) VALUES (:k, :a, CURDATE(), 1)
             ON DUPLICATE KEY UPDATE hits = hits + 1'
        )->execute([':k' => $keyHash, ':a' => $action]);
        $sel = $pdo->prepare('SELECT hits FROM mp_rate_limits WHERE key_hash = :k AND action = :a AND window_start = CURDATE()');
        $sel->execute([':k' => $keyHash, ':a' => $action]);

        return (int) $sel->fetchColumn() <= $limit;
    } catch (Throwable $e) {
        error_log('[eli] quota unavailable: ' . $e->getMessage());

        return true;
    }
}

/**
 * Чи можна зараз звертатися до моделі. null — так (лічильники збільшено); інакше причина для журналу:
 *   'bot'          — запит робота за User-Agent (лічильники не чіпаються);
 *   'quota_user'   — залогінений користувач вичерпав daily_limit_user;
 *   'quota_ip'     — гість вичерпав daily_limit_ip з цієї IP-адреси;
 *   'quota_global' — сайт вичерпав daily_limit_global.
 * Співробітники (admin/employee) не мають особистого ліміту, але рахуються в загальному.
 *
 * @param array{bot: bool, staff: bool, user_id: ?int, ip_key: callable():string, global_key?: string} $who
 *        global_key — лише для тестів (окремий лічильник замість спільного 'eli-global')
 */
function eli_quota_check(PDO $pdo, array $cfg, array $who): ?string
{
    if ($who['bot']) {
        return 'bot';
    }
    if (!$who['staff']) {
        if ($who['user_id'] !== null) {
            if (!eli_quota_hit($pdo, hash('sha256', 'eli-user:' . $who['user_id']), 'eli_user', $cfg['daily_limit_user'])) {
                return 'quota_user';
            }
        } elseif ($cfg['daily_limit_ip'] > 0 && !eli_quota_hit($pdo, ($who['ip_key'])(), 'eli_ip', $cfg['daily_limit_ip'])) {
            return 'quota_ip';
        }
    }
    if (!eli_quota_hit($pdo, $who['global_key'] ?? hash('sha256', 'eli-global'), 'eli_global', $cfg['daily_limit_global'])) {
        return 'quota_global';
    }

    return null;
}

/** Ліміт запитів на сеанс за хвилину (лічильник у $_SESSION). */
function eli_rate_limited(array &$session, int $perMinute, ?int $now = null): bool
{
    $now ??= time();
    $hits = array_values(array_filter((array) ($session['eli_hits'] ?? []), static fn($t): bool => is_int($t) && $t > $now - 60));
    if (count($hits) >= $perMinute) {
        $session['eli_hits'] = $hits;

        return true;
    }
    $hits[] = $now;
    $session['eli_hits'] = $hits;

    return false;
}

/** Рядок журналу: лише технічні поля, без тексту запиту й відповіді. */
function eli_log(PDO $pdo, array $row): void
{
    // used_fallback — відповідь запасним режимом без AI; used_fallback_model — відповіла запасна модель;
    // fallback_empty — запасна добірка не знайшла нічого впевненого (міграція 2026-10-17).
    try {
        $pdo->prepare(
            'INSERT INTO eli_api_log (created_at, provider, model, http_status, error_type, source, latency_ms, attempts, used_fallback, used_fallback_model, fallback_empty, lang, session_hash)
             VALUES (NOW(), :provider, :model, :status, :err, :source, :lat, :att, :fb, :fbm, :fbe, :lang, :sh)'
        )->execute([
            ':provider' => substr((string) ($row['provider'] ?? ''), 0, 20),
            ':model' => substr((string) ($row['model'] ?? ''), 0, 60),
            ':status' => $row['http_status'] ?? null,
            ':err' => substr((string) ($row['error_type'] ?? 'none'), 0, 20),
            ':source' => (string) ($row['source'] ?? 'ai'),
            ':lat' => (int) ($row['latency_ms'] ?? 0),
            ':att' => (int) ($row['attempts'] ?? 0),
            ':fb' => !empty($row['used_fallback']) ? 1 : 0,
            ':fbm' => !empty($row['used_fallback_model']) ? 1 : 0,
            ':fbe' => !empty($row['fallback_empty']) ? 1 : 0,
            ':lang' => substr((string) ($row['lang'] ?? ''), 0, 5),
            ':sh' => (string) ($row['session_hash'] ?? ''),
        ]);

        return;
    } catch (Throwable $e) {
        // міграцію 2026-10-17 ще не застосовано — попередній формат рядка нижче
    }
    if (($row['source'] ?? '') === 'diag') {
        $row['source'] = 'fail'; // без нового значення ENUM перевірку записати не можна точніше
    }
    try {
        $pdo->prepare(
            'INSERT INTO eli_api_log (created_at, provider, model, http_status, error_type, source, latency_ms, attempts, used_fallback, lang, session_hash)
             VALUES (NOW(), :provider, :model, :status, :err, :source, :lat, :att, :fb, :lang, :sh)'
        )->execute([
            ':provider' => substr((string) ($row['provider'] ?? ''), 0, 20),
            ':model' => substr((string) ($row['model'] ?? ''), 0, 60),
            ':status' => $row['http_status'] ?? null,
            ':err' => substr((string) ($row['error_type'] ?? 'none'), 0, 20),
            ':source' => (string) ($row['source'] ?? 'ai'),
            ':lat' => (int) ($row['latency_ms'] ?? 0),
            ':att' => (int) ($row['attempts'] ?? 0),
            ':fb' => !empty($row['used_fallback']) ? 1 : 0,
            ':lang' => substr((string) ($row['lang'] ?? ''), 0, 5),
            ':sh' => (string) ($row['session_hash'] ?? ''),
        ]);
    } catch (Throwable $e) {
        error_log('[eli] log: ' . $e->getMessage());
    }
}

// ---------------------------------------------------------------------------
// Картки й запасний режим
// ---------------------------------------------------------------------------

/**
 * Повні дані карток для фронтенду (у порядку $ids) + стан «збережено» для користувача.
 *
 * @param list<int> $ids
 */
function eli_cards(PDO $pdo, array $ids, ?int $userId): array
{
    if ($ids === []) {
        return [];
    }
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $st = $pdo->prepare(
        "SELECT p.id, p.name, p.logo_url, p.official_url, p.short_description,
                (SELECT GROUP_CONCAT(c.name ORDER BY c.id SEPARATOR ', ')
                   FROM product_categories pc JOIN categories c ON c.id = pc.category_id
                  WHERE pc.product_id = p.id) AS categories_list
           FROM products p WHERE p.id IN ($ph) AND p.status = 'published'"
    );
    $st->execute($ids);
    $rows = [];
    foreach ($st->fetchAll() as $r) {
        $rows[(int) $r['id']] = $r;
    }
    $saved = [];
    if ($userId !== null) {
        try {
            $s = $pdo->prepare("SELECT product_id FROM saved_products WHERE user_id = ? AND product_id IN ($ph)");
            $s->execute(array_merge([$userId], $ids));
            foreach ($s->fetchAll(PDO::FETCH_COLUMN) as $sp) {
                $saved[(int) $sp] = true;
            }
        } catch (Throwable $e) {
            // добірка не критична для відповіді
        }
    }
    $cards = [];
    foreach ($ids as $id) {
        $p = $rows[$id] ?? null;
        if ($p === null) {
            continue;
        }
        $cards[] = [
            'id' => $id,
            'name' => (string) $p['name'],
            'logo_url' => (string) ($p['logo_url'] ?? ''),
            'official_url' => (string) ($p['official_url'] ?? ''),
            'short_description' => (string) ($p['short_description'] ?? ''),
            'categories' => (string) ($p['categories_list'] ?? ''),
            'href' => 'product.php?id=' . $id,
            'saved' => isset($saved[$id]),
        ];
    }

    return $cards;
}

/**
 * Запасний режим без AI — осмислений відбір app/eli-search.php (інтенти, бали, поріг, чутливі розділи).
 * Нічого впевненого — не випадкові картки, а найближчі розділи. Якщо новий пошук недоступний
 * (збій індексу) — попередній простий відбір eli_db_fallback_basic().
 *
 * @return array{reply_text:string, steps:array, links:array}
 */
function eli_db_fallback(PDO $pdo, array $index, array $cand, string $message, string $lang): array
{
    try {
        require_once __DIR__ . '/eli-search.php';
        $sIndex = eli_search_index($pdo);
        $found = eli_search($sIndex, $message);
    } catch (Throwable $e) {
        error_log('[eli] fallback search: ' . $e->getMessage());

        return eli_db_fallback_basic($index, $cand, $lang);
    }
    $ids = array_column($found['results'], 'id');
    if ($ids !== []) {
        return [
            'reply_text' => t('eli_fallback_intro'),
            'steps' => [['step_title' => t('eli_fallback_step'), 'product_ids' => $ids]],
            'links' => [],
        ];
    }

    return ['reply_text' => t('eli_fallback_none'), 'steps' => [], 'links' => eli_search_section_links($sIndex, $found['sections'], $lang)];
}

/** Попередній простий відбір (збіг слів), запасний варіант для eli_db_fallback(). */
function eli_db_fallback_basic(array $index, array $cand, string $lang): array
{
    $ids = array_slice($cand['matched'], 0, ELI_FALLBACK_CARDS);
    if ($ids !== []) {
        return [
            'reply_text' => t('eli_fallback_intro'),
            'steps' => [['step_title' => t('eli_fallback_step'), 'product_ids' => $ids]],
            'links' => [],
        ];
    }
    $subs = $index['subcats'];
    uasort($subs, static fn($a, $b) => $b['cnt'] <=> $a['cnt']);
    $links = [];
    foreach (array_slice($subs, 0, 6, true) as $sid => $s) {
        $links[] = [
            'title' => localized_name($s),
            'href' => 'catalog.php?subcategory=' . (int) $sid,
        ];
    }

    return ['reply_text' => t('eli_fallback_none'), 'steps' => [], 'links' => $links];
}

// ---------------------------------------------------------------------------
// Головна функція
// ---------------------------------------------------------------------------

/**
 * Відповідь Елі на одне повідомлення. Не кидає винятків, окрім збою БД
 * (тоді викликач показує eli_tech_error).
 *
 * @param array<string,mixed> $session $_SESSION (ліміт частоти)
 * @return array{response: array<string,mixed>, log: array<string,mixed>}
 */
/**
 * @param callable|null $quota (): ?string — добові ліміти перед зверненням до моделі (eli_quota_check з даними
 *                             запиту); null — без лімітів (тести, діагностика)
 */
function eli_answer(PDO $pdo, string $message, string $lang, array $cfg, array &$session, string $sessionHash, ?int $userId, callable $transport, ?callable $sleep = null, ?callable $quota = null): array
{
    $t0 = microtime(true);
    $log = ['provider' => $cfg['provider'], 'model' => $cfg['model'], 'http_status' => null, 'error_type' => 'none', 'source' => 'ai',
            'attempts' => 0, 'used_fallback' => false, 'used_fallback_model' => false, 'fallback_empty' => false,
            'lang' => $lang, 'session_hash' => $sessionHash];
    $finish = static function (array $resp, array $log) use ($t0): array {
        $log['latency_ms'] = (int) round((microtime(true) - $t0) * 1000);

        return ['response' => $resp, 'log' => $log];
    };

    if (eli_rate_limited($session, $cfg['rate_limit_per_minute'])) {
        $log['source'] = 'limited';

        return $finish(['ok' => true, 'mode' => 'limited', 'reply_text' => t('eli_rate_limited'), 'steps' => [], 'products' => []], $log);
    }

    $index = eli_index($pdo); // збій БД тут — виняток нагору
    if ($index['products'] === []) {
        $log['source'] = 'fallback';
        $log['used_fallback'] = true;
        $log['fallback_empty'] = true;
        $log['error_type'] = 'catalog_empty';

        return $finish(['ok' => true, 'mode' => 'fallback', 'reply_text' => t('eli_catalog_empty'), 'steps' => [], 'products' => []], $log);
    }

    $cacheable = !eli_has_personal_data($message) && mb_strlen(eli_normalize($message)) >= 3;
    $cacheKey = eli_cache_key($message, $lang, $cfg);
    if ($cacheable && ($hit = eli_cache_get($pdo, $cacheKey, $cfg['cache_ttl_hours'])) !== null) {
        $ids = [];
        foreach ($hit['steps'] as $s) {
            foreach ($s['product_ids'] as $pid) {
                $ids[(int) $pid] = true;
            }
        }
        $log['source'] = 'cache';

        return $finish(['ok' => true, 'mode' => 'ai', 'reply_text' => (string) $hit['reply_text'], 'steps' => eli_localize_step_titles($hit['steps'], $index, $lang),
                        'products' => eli_cards($pdo, array_keys($ids), $userId)], $log);
    }

    // Спільний пошук сайту (синоніми, UA/EN) — лише для коротких запитів-ключових слів: у довгому реченні
    // «І» між усіма словами нічого не дасть. Помилка чи відсутній індекс — просто без доповнення.
    $extra = [];
    if (count(search_query_tokens($message)) <= 4) {
        try {
            $extra = search_product_ids($pdo, $message, 30);
        } catch (Throwable $e) {
            error_log('[eli-chat] search: ' . $e->getMessage());
        }
    }
    $cand = eli_candidates($index, $message, $cfg['max_candidates'], $extra);
    $answer = null;
    $quotaReason = ($cfg['api_key'] !== '' && $quota !== null) ? $quota() : null;
    if ($quotaReason !== null) {
        $log['error_type'] = $quotaReason;   // запасний режим без звернення до моделі
    } elseif ($cfg['api_key'] !== '') {
        $context = eli_product_context($index, $cand['ids'], $lang);
        $res = eli_call_llm($cfg, eli_system_prompt($context, $lang), eli_system_prompt($context, $lang, true), $message,
            array_fill_keys($cand['ids'], true), $transport, $sleep);
        $log = array_merge($log, ['model' => $res['model'], 'http_status' => $res['status'], 'error_type' => $res['error_type'],
                                  'attempts' => $res['attempts'], 'used_fallback_model' => $res['used_fallback']]);
        if ($res['answer'] === null && $res['detail'] !== '') {
            error_log('[eli-chat] ' . $res['error_type'] . ' ' . $res['model'] . ': ' . $res['detail']);
        }
        $answer = $res['answer'];
    } else {
        $log['error_type'] = 'no_key';
        error_log('[eli-chat] api key not configured (' . $cfg['provider'] . ')');
    }

    if ($answer !== null) {
        $answer['steps'] = eli_localize_step_titles($answer['steps'], $index, $lang);
        if ($answer['reply_text'] === '') {
            $answer['reply_text'] = $answer['steps'] !== [] ? t('eli_default_reply') : t('eli_nothing_found');
        }
        if ($cacheable) {
            eli_cache_put($pdo, $cacheKey, $answer);
        }
        $ids = [];
        foreach ($answer['steps'] as $s) {
            foreach ($s['product_ids'] as $pid) {
                $ids[$pid] = true;
            }
        }

        return $finish(['ok' => true, 'mode' => 'ai', 'reply_text' => $answer['reply_text'], 'steps' => $answer['steps'],
                        'products' => eli_cards($pdo, array_keys($ids), $userId)], $log);
    }

    $fb = eli_db_fallback($pdo, $index, $cand, $message, $lang);
    if (in_array($quotaReason, ['quota_user', 'quota_ip'], true) && $fb['steps'] !== []) {
        $fb['reply_text'] = t('eli_daily_limit');
    }
    $log['source'] = 'fallback';
    $log['used_fallback'] = true;
    $ids = $fb['steps'] !== [] ? $fb['steps'][0]['product_ids'] : [];
    $log['fallback_empty'] = $ids === [];
    if ($log['error_type'] === 'none') {
        $log['error_type'] = 'other'; // AI відповів, але відповідь не прийнято — запасний режим без конкретної причини
    }

    return $finish(['ok' => true, 'mode' => 'fallback', 'reply_text' => $fb['reply_text'], 'steps' => $fb['steps'],
                    'products' => eli_cards($pdo, $ids, $userId), 'links' => $fb['links']], $log);
}

// ---------------------------------------------------------------------------
// Показники для адмінки (admin-stats.php і «Реклама: адмін» → «Стан»)
// ---------------------------------------------------------------------------

/** @return array<string,mixed>|null null — таблиці ще немає */
function eli_stats(PDO $pdo): ?array
{
    $sql = "SELECT source, error_type, latency_ms, %s AS fb_empty, created_at >= NOW() - INTERVAL 1 DAY AS d1,
                   created_at >= NOW() - INTERVAL 7 DAY AS d7
              FROM eli_api_log WHERE created_at >= NOW() - INTERVAL 30 DAY";
    try {
        $rows = $pdo->query(sprintf($sql, 'fallback_empty'))->fetchAll();
    } catch (Throwable $e) {
        try {
            $rows = $pdo->query(sprintf($sql, '0'))->fetchAll(); // міграцію 2026-10-17 ще не застосовано
        } catch (Throwable $e2) {
            return null;
        }
    }
    $out = [];
    foreach (['24h' => 'd1', '7d' => 'd7', '30d' => null] as $label => $flag) {
        $set = array_filter($rows, static fn($r) => $r['source'] !== 'diag' && ($flag === null || (int) $r[$flag] === 1));
        $answered = array_values(array_filter($set, static fn($r) => $r['source'] !== 'limited'));
        $n = count($answered);
        $by = ['ai' => 0, 'cache' => 0, 'fallback' => 0, 'fail' => 0];
        $errors = [];
        $lat = [];
        $fbEmpty = 0;
        foreach ($answered as $r) {
            $by[$r['source']] = ($by[$r['source']] ?? 0) + 1;
            if ($r['source'] === 'fallback' && (int) $r['fb_empty'] === 1) {
                $fbEmpty++;
            }
            if ($r['error_type'] !== 'none') {
                $errors[$r['error_type']] = ($errors[$r['error_type']] ?? 0) + 1;
            }
            if ($r['source'] === 'ai') {
                $lat[] = (int) $r['latency_ms'];
            }
        }
        sort($lat);
        arsort($errors);
        $pct = static fn(int $x) => $n > 0 ? round($x * 100 / $n, 1) : 0.0;
        $q = static fn(float $p) => $lat === [] ? null : $lat[(int) min(count($lat) - 1, floor($p * (count($lat) - 1) + 0.5))];
        $out[$label] = [
            'total' => count($set),
            'answered' => $n,
            'limited' => count($set) - $n,
            'ai_pct' => $pct($by['ai'] + $by['cache']),
            'cache_pct' => $pct($by['cache']),
            'fallback_pct' => $pct($by['fallback']),
            // частка запасних добірок, де не знайшлося нічого впевненого (прогалини каталогу)
            'fallback_empty_pct' => $by['fallback'] > 0 ? round($fbEmpty * 100 / $by['fallback'], 1) : 0.0,
            'fallback_empty' => $fbEmpty,
            'fail_pct' => $pct($by['fail']),
            'p50' => $q(0.5),
            'p95' => $q(0.95),
            'errors' => array_slice($errors, 0, 5, true),
        ];
    }
    $d = $out['24h'];
    $out['alarm'] = $d['answered'] >= 20 && $d['ai_pct'] < 95;

    return $out;
}

/** HTML-блок «Еля» (адмінка; підписи українською, як решта адмін-інтерфейсу). */
function eli_stats_html(PDO $pdo): string
{
    $s = eli_stats($pdo);
    $h = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES);
    if ($s === null) {
        return '<div class="eli-stats"><p>Журнал Елі ще не створено — застосуйте міграцію database/migration-2026-10-16-eli-reliability.sql.</p></div>';
    }
    $errLabels = ['timeout' => 'тайм-аут', 'rate_limit' => 'ліміт провайдера (429)', 'server_error' => 'помилка сервера AI (5xx)',
                  'invalid_json' => 'відповідь не JSON', 'empty_response' => 'порожня відповідь', 'safety_block' => 'блокування безпеки',
                  'network' => 'мережа', 'auth' => 'ключ / доступ', 'bad_request' => 'некоректний запит', 'not_found' => 'модель не знайдена',
                  'no_key' => 'ключ не налаштовано', 'other' => 'інше'];
    $html = '<div class="eli-stats">';
    if ($s['alarm']) {
        $html .= '<p class="eli-stats__alarm">За останні 24 години AI відповів лише на ' . $h($s['24h']['ai_pct'])
            . '% запитів (поріг 95%). Відвідувачі бачать запасну добірку з бази. Перевірте ключ, квоту провайдера й журнал помилок нижче.</p>';
    }
    $html .= '<div class="eli-stats__wrap"><table class="eli-stats__table"><thead><tr><th>Період</th><th>Запитів</th><th>AI</th><th>з них кеш</th><th>Запасний режим</th><th>Збої</th><th>Медіана, с</th><th>95%, с</th><th>Типові помилки</th></tr></thead><tbody>';
    $sec = static fn($ms) => $ms === null ? '—' : number_format($ms / 1000, 1, ',', '');
    foreach (['24h' => '24 години', '7d' => '7 днів', '30d' => '30 днів'] as $k => $label) {
        $r = $s[$k];
        $errs = [];
        foreach ($r['errors'] as $type => $cnt) {
            $errs[] = ($errLabels[$type] ?? $type) . ': ' . $cnt;
        }
        $html .= '<tr><td data-label="Період">' . $label . '</td>'
            . '<td data-label="Запитів">' . $r['answered'] . ($r['limited'] > 0 ? ' <small>(+' . $r['limited'] . ' ліміт)</small>' : '') . '</td>'
            . '<td data-label="AI">' . $h($r['ai_pct']) . '%</td>'
            . '<td data-label="Кеш">' . $h($r['cache_pct']) . '%</td>'
            . '<td data-label="Запасний режим">' . $h($r['fallback_pct']) . '%'
            . ($r['fallback_empty'] > 0 ? ' <small>(з них без збігів: ' . $h($r['fallback_empty_pct']) . '%)</small>' : '') . '</td>'
            . '<td data-label="Збої">' . $h($r['fail_pct']) . '%</td>'
            . '<td data-label="Медіана">' . $sec($r['p50']) . '</td>'
            . '<td data-label="95%">' . $sec($r['p95']) . '</td>'
            . '<td data-label="Помилки">' . ($errs !== [] ? $h(implode(', ', $errs)) : '—') . '</td></tr>';
    }
    $html .= '</tbody></table></div><p class="eli-stats__note">AI — відповідь моделі (зокрема з кешу); запасний режим — добірка з бази без AI («без збігів» — нічого впевненого, показано лише розділи: прогалини каталогу); збій — недоступна база. Час — лише для відповідей AI. Типові помилки враховують і ті, що вирішилися повтором чи запасною моделлю. Текст запитів не зберігається.</p></div>';

    return $html;
}

/** Спільні стилі блоку (вставляються поряд із ним). */
function eli_stats_css(): string
{
    return '<style>
.eli-stats__alarm{background:rgba(255,196,77,.12);border:1px solid rgba(255,196,77,.55);color:#ffe7b0;border-radius:10px;padding:10px 14px;margin:0 0 12px}
.eli-stats__wrap{overflow-x:auto;max-width:100%}
.eli-stats__table{border-collapse:collapse;width:100%;font-size:14px}
.eli-stats__table th,.eli-stats__table td{border-bottom:1px solid rgba(255,255,255,.14);padding:6px 8px;text-align:left;vertical-align:top}
.eli-stats__note{font-size:13px;opacity:.75;margin:8px 0 0}
.eli-diag{margin-top:18px}.eli-diag__form{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin:0 0 12px}
.eli-diag__btn{padding:9px 18px;border-radius:999px;border:1px solid rgba(255,255,255,.35);background:transparent;color:#e4ebff;font:inherit;cursor:pointer}
.eli-diag__btn:hover,.eli-diag__btn:focus-visible{background:rgba(255,255,255,.14);color:#fff}
.eli-diag__verdict{border:1px solid rgba(255,255,255,.2);border-radius:10px;padding:10px 14px;margin:0 0 12px;overflow-wrap:anywhere}
.eli-diag__verdict p{margin:0 0 6px}.eli-diag .eli-stats__wrap{margin-bottom:12px}
@media (max-width:640px){.eli-stats__table thead{display:none}.eli-stats__table tr{display:block;border-bottom:1px solid rgba(255,255,255,.2);padding:6px 0}
.eli-stats__table td{display:flex;justify-content:space-between;gap:12px;border:0;padding:3px 4px;overflow-wrap:anywhere}.eli-stats__table td::before{content:attr(data-label);font-weight:600;flex-shrink:0}}
</style>';
}

/** Очищення (cron/promo-daily.php): журнал старший за 90 днів, кеш старший за TTL. */
function eli_maintenance(PDO $pdo): int
{
    $n = 0;
    try {
        $n += (int) $pdo->exec('DELETE FROM eli_api_log WHERE created_at < NOW() - INTERVAL 90 DAY');
        $path = __DIR__ . '/../config/ai-assistant.php';
        $ttl = eli_settings(is_file($path) ? (array) (require $path) : [])['cache_ttl_hours'];
        $st = $pdo->prepare('DELETE FROM eli_cache WHERE created_at < NOW() - INTERVAL :h HOUR');
        $st->bindValue(':h', max(1, $ttl), PDO::PARAM_INT);
        $st->execute();
        $n += $st->rowCount();
    } catch (Throwable $e) {
        error_log('[eli] maintenance: ' . $e->getMessage());
    }

    return $n;
}
