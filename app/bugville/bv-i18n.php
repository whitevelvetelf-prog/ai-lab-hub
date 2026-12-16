<?php

declare(strict_types=1);

/**
 * Багвіль — переклад гри мовою інтерфейсу сайту (перемикач UA/EN, app/lang-switch.php; мова — current_lang()).
 *
 * Джерело всіх текстів гри — українська (шаблони сторінок, згенеровані сцени, рівні, звання, значки, іспити,
 * рейтинг, повідомлення в JS). Переклад — тією ж системою, що й решта сайту (app/translation-cache.php:
 * Gemini → запасний Google Translate (app/translate-engine.php) + кеш, ручні виправлення source='manual' не перезаписуються), у таблиці bv_translations
 * (міграція № 43), ключ — sha1 українського тексту.
 *
 *  - Сервер: bv_tr_ob() — перекладає готовий HTML сторінки гри (текстові вузли й атрибути alt/title/aria-label/
 *    placeholder/content), не чіпаючи <script>, <style>, <textarea>, data-* і елементів з translate="no" / lang="en".
 *    У сторінку вбудовується #bv-i18n (JSON): мова, словник рядків bugville.js, зворотний словник EN → UA.
 *  - Браузер: assets/js/bugville-i18n.js — перекладає те, що гра малює на льоту (сцени, підказки, повідомлення),
 *    і перемикає мову НА МІСЦІ на сторінці місії (стан сцени на сервері й у сторінці не скидається).
 *    Невідомі рядки — дія 'tr' у public/bv-api.php → bv_tr_many().
 *
 * Логіка гри, відповіді й прогрес — мовонезалежні: сервер завжди працює з українськими варіантами, переклад —
 * лише шар показу. Тому зміна мови посеред рівня не міняє ні варіант, ні бали.
 */

require_once __DIR__ . '/../translations.php';
require_once __DIR__ . '/bv-config.php';

const BV_TR_CYR = '/[А-ЩЬЮЯҐЄІЇа-щьюяґєії]/u';
/** Найдовший рядок, який перекладаємо (символів) — довші лишаються як є. */
const BV_TR_MAX_LEN = 2000;

function bv_tr_lang(): string
{
    return current_lang();
}

function bv_tr_active(?string $lang = null): bool
{
    return ($lang ?? bv_tr_lang()) !== translation_source_lang();
}

/**
 * Глосарій: слова, які в реченнях мають перекладатися завжди однаково (або не перекладатися зовсім) —
 * назви гри, імена героїв і людей зі сцен (транслітерація, а не «Віра» → Faith), ігрові терміни
 * («поломка» = bug — гра вчить тестування). Регістр важливий: «Роман» — імʼя, «роман» — книжка.
 * @return array<string, string> українською => англійською (довші — першими)
 */
function bv_tr_glossary(): array
{
    static $g = null;
    if ($g !== null) {
        return $g;
    }
    $g = [
        'Багвілем' => 'Bugville', 'Багвілю' => 'Bugville', 'Багвіля' => 'Bugville', 'Багвілі' => 'Bugville', 'Багвіль' => 'Bugville',
        'Гайкою' => 'Gaika', 'Гайці' => 'Gaika', 'Гайку' => 'Gaika', 'Гайки' => 'Gaika', 'Гайко' => 'Gaika', 'Гайка' => 'Gaika',
        // Терміни з «~» підставляються англійською БЕЗ захисту — Google сам узгоджує артиклі («Це bug» → «It's a bug»).
        // «поломка» — bug (усі відмінки; «поломки» частіше множина)
        'Поломка' => '~Bug', 'поломка' => '~bug', 'поломку' => '~bug', 'поломці' => '~bug', 'поломкою' => '~bug',
        'Поломки' => '~Bugs', 'поломки' => '~bugs', 'поломок' => '~bugs', 'поломкам' => '~bugs', 'поломками' => '~bugs', 'поломках' => '~bugs',
        'Майстер Гайка' => 'Master Gaika', 'майстер Гайка' => 'Master Gaika', 'майстра Гайки' => 'Master Gaika’s',
        'майстрові Гайці' => 'Master Gaika', 'майстру Гайці' => 'Master Gaika', 'майстром Гайкою' => 'Master Gaika',
        // назви рівнів (з великої — у заголовках і назвах сторінок)
        'Автомат' => '~Vending Machine', 'Пошта' => '~Post Office', 'Вокзал' => '~Station', 'Диспетчерська' => '~Control Room',
        'Двійник' => '~Duplicate',
        // «решта» в автоматі — здача (change), а не «the rest»
        'Решта неправильна' => 'Wrong change', 'Решта' => '~Change', 'решта' => '~change', 'решту' => '~change', 'решти' => '~change',
        'Видано' => '~Dispensed',
        // назви рівнів у лапках
        '«Автомат»' => '“Vending Machine”', '«Пошта»' => '“Post Office”', '«Бібліотека»' => '“Library”',
        '«Ратуша»' => '“Town Hall”', '«Вокзал»' => '“Station”', '«Диспетчерська»' => '“Control Room”',
        'Фактично' => '~Actual', 'фактично' => '~actual', 'Очікувано' => '~Expected', 'очікувано' => '~expected',
    ];
    $first = ['Олег' => 'Oleh', 'Марта' => 'Marta', 'Ліна' => 'Lina', 'Ірина' => 'Iryna', 'Тарас' => 'Taras', 'Софія' => 'Sofiia',
        'Іван' => 'Ivan', 'Дана' => 'Dana', 'Петро' => 'Petro', 'Оксана' => 'Oksana', 'Марко' => 'Marko', 'Надія' => 'Nadiia',
        'Роман' => 'Roman', 'Галина' => 'Halyna', 'Микола' => 'Mykola', 'Зоя' => 'Zoia', 'Андрій' => 'Andrii', 'Віра' => 'Vira',
        'Ніна' => 'Nina', 'Ольга' => 'Olha', 'Тамара' => 'Tamara', 'Ганна' => 'Hanna', 'Марія' => 'Mariia', 'Ігор' => 'Ihor'];
    // Прізвища, які й самі по собі — лише прізвища (у таблицях стоять окремо).
    $sur = ['Коваль' => 'Koval', 'Мельник' => 'Melnyk', 'Ткач' => 'Tkach', 'Шевченко' => 'Shevchenko', 'Бойко' => 'Boiko',
        'Кравець' => 'Kravets', 'Гончар' => 'Honchar', 'Лисенко' => 'Lysenko', 'Савчук' => 'Savchuk', 'Олійник' => 'Oliinyk'];
    // Прізвища-слова («Вітер», «Гай») — лише після імені.
    $surWord = ['Гай' => 'Hai', 'Лан' => 'Lan', 'Брід' => 'Brid', 'Вітер' => 'Viter', 'Зелена' => 'Zelena', 'Сонях' => 'Soniakh'];
    foreach ($first as $fu => $fe) {
        foreach ($surWord as $su => $se) {
            $g[$fu . ' ' . $su] = $fe . ' ' . $se;
        }
    }
    // Терміни з малої — і з великої літери (початок речення: «Поломок: 1 з 2»).
    foreach ($g as $uk => $en) {
        $f = mb_substr($uk, 0, 1);
        if ($f !== mb_strtoupper($f)) {
            $ukU = mb_strtoupper($f) . mb_substr($uk, 1);
            $enU = str_starts_with($en, '~') ? '~' . ucfirst(substr($en, 1)) : ucfirst($en);
            $g[$ukU] ??= $enU;
        }
    }
    $g += $first + $sur;
    uksort($g, static fn(string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

    return $g;
}

/**
 * Ручні переклади (вичитані): app/bugville/lang/<мова>.php → [українською => переклад]. Мають пріоритет над кешем
 * і автоперекладом — назви рівнів, місій, звань, ігрові терміни («поломка» = bug), щоб гра звучала однаково.
 * @return array<string, string>
 */
function bv_tr_manual(string $lang): array
{
    static $cache = [];
    if (!isset($cache[$lang])) {
        $f = __DIR__ . '/lang/' . preg_replace('/[^a-z]/', '', $lang) . '.php';
        $cache[$lang] = is_file($f) ? (array) require $f : [];
    }

    return $cache[$lang];
}

/**
 * Узгодження перекладу фрагмента з оригіналом: текст між тегами (<em>, <b>) Google перекладає як окреме речення —
 * додає крапку й велику літеру. Прибираємо, якщо їх не було в оригіналі.
 */
function bv_tr_fit(string $src, string $tr): string
{
    if ($tr === '') {
        return $tr;
    }
    // Розділовий знак на початку фрагмента («. Внесіть…», «, і я…») Google відкидає — повертаємо.
    if (preg_match('/^[.,;:!?…)»—–-]+\s*/u', $src, $lead) === 1 && preg_match('/^[.,;:!?…)"”—–-]/u', $tr) !== 1) {
        $tr = strtr($lead[0], ['»' => '”']) . $tr;
    }
    if (preg_match('/[.!?…]$/u', $src) !== 1 && preg_match('/[^.]\.$/u', $tr) === 1) {
        $tr = mb_substr($tr, 0, -1);
    }
    $f = mb_substr($src, 0, 1);
    if ($f !== mb_strtoupper($f) && preg_match('/^\p{Lu}\p{Ll}/u', $tr) === 1 && preg_match('/^(I|I\'m|I\'ll|I\'ve|Bugville|Gaika|XP)\b/u', $tr) !== 1) {
        $tr = mb_strtolower(mb_substr($tr, 0, 1)) . mb_substr($tr, 1);
    }

    return $tr;
}

/** Ключ кешу: sha1 оригіналу без крайових пробілів. */
function bv_tr_hash(string $text): string
{
    return sha1($text);
}

/**
 * Денний бюджет символів, що йдуть на автопереклад (захист від накрутки витрат API). true — можна.
 * Лічильник — mp_rate_limits (вікно = доба UTC). Немає таблиці — дозволяємо (як bv_rate_hit).
 */
function bv_tr_budget_take(PDO $pdo, int $chars): bool
{
    $limit = (int) (bv_cfg('bugville_tr_daily_chars') ?? 400000);
    if ($limit <= 0) {
        return false;
    }
    $day = gmdate('Y-m-d 00:00:00');
    $hash = hash('sha256', 'bv_tr_day|all');
    try {
        $st = $pdo->prepare('SELECT hits FROM mp_rate_limits WHERE key_hash = :k AND action = :a AND window_start = :w');
        $st->execute([':k' => $hash, ':a' => 'bv_tr_day', ':w' => $day]);
        if ((int) $st->fetchColumn() + $chars > $limit) {
            return false;
        }
        $pdo->prepare('INSERT INTO mp_rate_limits (key_hash, action, window_start, hits) VALUES (:k, :a, :w, :n)
                       ON DUPLICATE KEY UPDATE hits = hits + :n2')->execute([':k' => $hash, ':a' => 'bv_tr_day', ':w' => $day, ':n' => $chars, ':n2' => $chars]);

        return true;
    } catch (Throwable $e) {
        error_log('[bugville] tr budget unavailable: ' . get_class($e));

        return true;
    }
}

/** Текст → HTML для Google (format=html): екранування + імена гри в <span translate="no">. */
function bv_tr_prepare(string $text): string
{
    static $re = null;
    $g = bv_tr_glossary();
    $re ??= '/(?<![\p{L}ʼ\'])(' . implode('|', array_map(static fn(string $k): string => preg_quote($k, '/'), array_keys($g))) . ')(?![\p{L}ʼ\'])/u';
    $h = htmlspecialchars($text, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');

    return (string) preg_replace_callback($re, static function (array $m) use ($g): string {
        $en = $g[$m[1]];

        return str_starts_with($en, '~') ? htmlspecialchars(substr($en, 1), ENT_NOQUOTES)
            : '<span translate="no" data-g="1">' . htmlspecialchars($en, ENT_NOQUOTES) . '</span>';
    }, $h);
}

/** Пробіли всередині лапок, які Google лишає навколо захищених слів: «" Wrong change "» → «"Wrong change"». */
function bv_tr_quotes(string $t): string
{
    $t = (string) preg_replace_callback('~"([^"<>]*)"~u', static fn(array $m): string => '"' . trim($m[1]) . '"', $t);

    return (string) preg_replace_callback('~“([^”<>]*)”~u', static fn(array $m): string => '“' . trim($m[1]) . '”', $t);
}

/** Відповідь Google (HTML) → звичайний текст. */
function bv_tr_finish(string $html): string
{
    $t = (string) preg_replace('~<span translate="no"(?: data-g="1")?>\s*(.*?)\s*</span>(\s+(?=[.,!?;:)»]))?~su', '$1', $html);
    $t = strip_tags($t);

    $t = html_entity_decode($t, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    // Українські лапки «…» → англійські “…” (Google лишає «» і вставляє пробіли всередині).
    $t = (string) preg_replace(['/«\s*/u', '/\s*»/u'], ['“', '”'], $t);

    return trim(bv_tr_quotes($t));
}

/** Рядкові теги, разом з якими речення перекладається цілим (а не шматками між тегами). */
const BV_TR_INLINE = ['b', 'strong', 'em', 'i', 'span', 'a', 'br', 'code', 'mark', 'u', 's', 'sub', 'sup', 'kbd', 'q', 'abbr'];

/**
 * Чи тег може бути частиною речення, що перекладається цілим: текстове форматування (<b>, <em>, <a>…), а <span> —
 * лише незмінні вставки (translate="no" / lang="en": імена, англійські слова). Тег без кирилиці в атрибутах.
 */
function bv_tr_inline_tag(string $name, string $tag): bool
{
    if (!in_array($name, BV_TR_INLINE, true) || preg_match(BV_TR_CYR, $tag) === 1) {
        return false;
    }

    return $name !== 'span' || preg_match('~\stranslate="no"|\slang="en"~i', $tag) === 1;
}

/** Чи це HTML-фрагмент речення з рядковими тегами (а не простий текст). */
function bv_tr_is_html(string $s): bool
{
    return preg_match('~<(/?)(' . implode('|', BV_TR_INLINE) . ')\b[^>]*>~i', $s) === 1;
}

/** Розбір фрагмента: [['t', текст] | ['o', імʼя, тег] | ['c', імʼя]]. */
function bv_tr_tokens(string $html): array
{
    $out = [];
    foreach (preg_split('~(<[^>]*>)~u', $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $p) {
        if (preg_match('~^<\s*/\s*([a-z0-9]+)~i', $p, $m) === 1) {
            $out[] = ['c', strtolower($m[1])];
        } elseif (preg_match('~^<\s*([a-z0-9]+)~i', $p, $m) === 1) {
            $out[] = ['o', strtolower($m[1]), $p];
        } else {
            $out[] = ['t', $p];
        }
    }

    return $out;
}

/** HTML-фрагмент → для Google: глосарій лише в тексті поза translate="no"; lang="en" теж не перекладати. */
function bv_tr_prepare_html(string $html): string
{
    $out = '';
    $depth = 0;   // усередині translate="no"
    $stack = [];
    foreach (bv_tr_tokens($html) as $tk) {
        if ($tk[0] === 't') {
            $out .= $depth > 0 ? $tk[1] : bv_tr_prepare(html_entity_decode($tk[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        } elseif ($tk[0] === 'o') {
            $no = preg_match('~\stranslate="no"|\slang="en"~i', $tk[2]) === 1;
            $out .= '<' . $tk[1] . ($no ? ' translate="no"' : '') . '>';
            if ($tk[1] !== 'br') {
                $stack[] = $no;
                $depth += $no ? 1 : 0;
            }
        } else {
            $out .= '</' . $tk[1] . '>';
            $no = array_pop($stack) ?? false;
            $depth -= $no ? 1 : 0;
        }
    }

    return $out;
}

/**
 * Відповідь Google для HTML-фрагмента → безпечний HTML: теги беруться з ОРИГІНАЛУ (за іменем і порядком), текст
 * екранується наново. Так у переклад не потрапить жоден чужий тег чи атрибут. null — теги не зійшлися.
 */
function bv_tr_finish_html(string $tr, string $src): ?string
{
    $tr = (string) preg_replace('~<span translate="no" data-g="1">\s*(.*?)\s*</span>(\s+(?=[.,!?;:)»]))?~su', '$1', $tr);
    $orig = [];
    foreach (bv_tr_tokens($src) as $tk) {
        if ($tk[0] === 'o') {
            $orig[$tk[1]][] = $tk[2];
        }
    }
    $out = '';
    $open = [];
    foreach (bv_tr_tokens($tr) as $tk) {
        if ($tk[0] === 't') {
            $t = html_entity_decode($tk[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $t = (string) preg_replace(['/«\s*/u', '/\s*»/u'], ['“', '”'], $t);
            $out .= htmlspecialchars(bv_tr_quotes($t), ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
        } elseif ($tk[0] === 'o') {
            if (empty($orig[$tk[1]])) {
                return null;
            }
            $out .= array_shift($orig[$tk[1]]);
            if ($tk[1] !== 'br') {
                $open[] = $tk[1];
            }
        } else {
            if (array_pop($open) !== $tk[1]) {
                return null;
            }
            $out .= '</' . $tk[1] . '>';
        }
    }
    if ($open !== [] || array_filter($orig) !== []) {
        return null;
    }
    // Google ставить пробіл між закритим тегом і розділовим знаком: «<em>бреше</em> .»
    $out = (string) preg_replace('~(</[a-z]+>)\s+(?=[.,!?;:)])~', '$1', $out);
    // …і пробіли між лапками та виділенням: «" <b>Решта</b> "» → «"<b>Решта</b>"».
    $out = (string) preg_replace(['~(^|\s)(["“])\s+(?=<[a-z])~', '~(</[a-z]+>)\s+(["”])(?=$|[\s.,!?;:)])~'], ['$1$2', '$1$2'], $out);

    return trim($out);
}

/**
 * Переклад кількох рядків. Повертає [оригінал => переклад] лише для перекладених (решту викликач лишає як є).
 * Рядки без кирилиці, порожні й задовгі пропускаються. $api = false — лише з кешу (без звернень до Google).
 *
 * @param list<string> $texts
 * @return array<string, string>
 */
function bv_tr_many(array $texts, ?string $lang = null, bool $api = true, bool $refresh = false): array
{
    $lang = $lang ?? bv_tr_lang();
    if (!bv_tr_active($lang)) {
        return [];
    }
    $want = [];
    foreach ($texts as $t) {
        $t = trim((string) $t);
        if ($t !== '' && mb_strlen($t) <= BV_TR_MAX_LEN && preg_match(BV_TR_CYR, $t) === 1) {
            $want[bv_tr_hash($t)] = $t;
        }
    }
    if ($want === []) {
        return [];
    }
    $out = [];
    $manual = bv_tr_manual($lang);
    foreach ($want as $h => $t) {
        if (isset($manual[$t])) {
            $out[$t] = $manual[$t];
            unset($want[$h]);
        }
    }
    if ($want === []) {
        return $out;
    }
    try {
        $pdo = translation_pdo();
        // $refresh (черга, «Перекласти Багвіль заново»): кеш не читаємо — автопереклад робиться наново (ручні — ні).
        foreach ($refresh ? [] : array_chunk(array_keys($want), 400) as $chunk) {
            $in = implode(',', array_fill(0, count($chunk), '?'));
            $st = $pdo->prepare("SELECT text_hash, translated_text FROM bv_translations WHERE lang = ? AND text_hash IN ($in)");
            $st->execute(array_merge([$lang], $chunk));
            foreach ($st->fetchAll(PDO::FETCH_KEY_PAIR) as $h => $tr) {
                if (isset($want[$h]) && trim((string) $tr) !== '') {
                    $out[$want[$h]] = (string) $tr;
                    unset($want[$h]);
                }
            }
        }
        if ($want === []) {
            return $out;
        }
        // Відсутні рядки — у чергу (cron/translate-queue.php → цей самий bv_tr_many з $api, $refresh).
        $enqueue = static function (array $left) use ($lang, $refresh): void {
            if (!$refresh && function_exists('tr_enqueue')) {
                foreach ($left as $h => $t) {
                    tr_enqueue('bv_translations', ['text_hash' => $h], $lang, $t, 'html');
                }
            }
        };
        if (!$api) {
            // Сторінка не чекає на API.
            $enqueue($want);
            // Поки перекладу нема — запасна мова (англійська: ручний словник + кеш), а не українська.
            $fb = function_exists('tr_fallback_lang') ? tr_fallback_lang($lang) : null;
            if ($fb !== null && $fb !== $lang) {
                $out += bv_tr_many(array_values($want), $fb, false);
            }

            return $out;
        }
        $chars = array_sum(array_map('mb_strlen', $want));
        if (!bv_tr_budget_take($pdo, $chars)) {
            error_log('[bugville] tr daily budget exhausted');
            $enqueue($want);

            return $out;
        }
        $ins = $pdo->prepare("INSERT INTO bv_translations (text_hash, lang, source_text, translated_text, source)
                              VALUES (:h, :l, :s, :t, 'auto')
                              ON DUPLICATE KEY UPDATE translated_text = IF(source = 'manual', translated_text, VALUES(translated_text)),
                                                      source_text = VALUES(source_text)");
        foreach (array_chunk($want, 100, true) as $chunk) {
            $GLOBALS['tr_context'] = 'bugville';   // звертання до гравця (tr_settings()['tone'])
            // Гра — пріоритетні тексти (як у черзі, TR_PRIORITY_TABLES_SQL): їм доступний і резерв денного ліміту,
            // який масове наповнення мов (продукти, тарифи) не витрачає.
            $prevPriority = $GLOBALS['tr_priority_mode'] ?? false;
            $GLOBALS['tr_priority_mode'] = true;
            // Короткі написи гри — єдине місце, де дозволено запасний Google (якщо Gemini недоступний; ліміт доби
            // і довжина — tr_google_allowed). З черги (tr_queue_mode) — однаково тільки Gemini.
            $prevGoogle = $GLOBALS['tr_allow_google'] ?? false;
            $GLOBALS['tr_allow_google'] = true;
            try {
                $res = tr_translate(array_map(static fn(string $t): string => bv_tr_is_html($t) ? bv_tr_prepare_html($t) : bv_tr_prepare($t),
                    array_values($chunk)), $lang, translation_source_lang(), 'html');
            } finally {
                $GLOBALS['tr_context'] = null;
                $GLOBALS['tr_priority_mode'] = $prevPriority;
                $GLOBALS['tr_allow_google'] = $prevGoogle;
            }
            if ($res === null) {
                break;   // мережа / ключ / ліміт доби — показуємо оригінал; рядки — у чергу (нижче)
            }
            $i = 0;
            foreach ($chunk as $h => $src) {
                $g = (string) ($res[$i++] ?? '');
                $tr = bv_tr_is_html($src) ? (string) bv_tr_finish_html($g, $src) : bv_tr_fit($src, bv_tr_finish($g));
                if ($tr === '') {
                    continue;
                }
                $ins->execute([':h' => $h, ':l' => $lang, ':s' => $src, ':t' => $tr]);
                $out[$src] = $tr;
            }
        }
        // Неперекладене (мережа, ліміт доби, перевірка) — у чергу: інакше рядок, який гра малює в браузері,
        // так і лишався б українським, бо сторінка його не бачить і в чергу не ставить.
        $enqueue(array_filter($want, static fn(string $t): bool => !isset($out[$t])));
    } catch (Throwable $e) {
        error_log('[bugville] tr: ' . get_class($e) . ' ' . $e->getMessage());
    }

    return $out;
}

/** Один рядок (крайові пробіли зберігаються). */
function bv_tr(string $text): string
{
    $core = trim($text);
    if (!bv_tr_active() || $core === '') {
        return $text;
    }
    $tr = bv_tr_many([$core])[$core] ?? null;

    return $tr === null ? $text : str_replace($core, $tr, $text);
}

/** Рядки bugville.js з кирилицею (і їхні частини між HTML-тегами) — для словника в сторінці. @return list<string> */
function bv_tr_js_literals(): array
{
    static $list = null;
    if ($list !== null) {
        return $list;
    }
    $src = (string) @file_get_contents(dirname(__DIR__, 2) . '/public/assets/js/bugville.js');
    $src = (string) preg_replace('~^\s*//.*$|/\*.*?\*/~msu', '', $src);   // коментарі
    preg_match_all("~'((?:[^'\\\\\\n]|\\\\.)*)'~u", $src, $m);
    $list = [];
    foreach ($m[1] as $lit) {
        $lit = stripcslashes($lit);
        if (preg_match(BV_TR_CYR, $lit) !== 1) {
            continue;
        }
        if (bv_tr_is_html($lit)) {
            $list[trim($lit)] = true;   // setRich(): речення з <b>/<em> перекладається цілим
        }
        foreach (preg_split('~<[^>]*>~', $lit) ?: [] as $piece) {
            $piece = trim($piece);
            if ($piece !== '' && preg_match(BV_TR_CYR, $piece) === 1) {
                $list[$piece] = true;
            }
        }
    }

    return $list = array_keys($list);
}

/**
 * Переклад HTML сторінки гри. Повертає [html, зворотний словник переклад → оригінал].
 * @return array{0: string, 1: array<string, string>}
 */
function bv_tr_html(string $html, ?string $lang = null): array
{
    $lang = $lang ?? bv_tr_lang();
    if (!bv_tr_active($lang) || preg_match(BV_TR_CYR, $html) !== 1) {
        return [$html, []];
    }
    // Сирі блоки, які не перекладаємо, — тимчасово замінюємо мітками.
    $raw = [];
    $html = (string) preg_replace_callback('~<(script|style|textarea)\b.*?</\1\s*>|<!--.*?-->~isu', static function (array $m) use (&$raw): string {
        $raw[] = $m[0];

        return "\x01" . (count($raw) - 1) . "\x02";
    }, $html);

    $parts = preg_split('~(<[^>]*>)~u', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html];
    $void = ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr'];
    $attrRe = '~(\s(?:alt|title|aria-label|placeholder|content|value)=")([^"]*)(")~u';
    $stack = [];   // [ім'я, skip]
    $collect = [];
    $plan = [];    // індекс частини => 'text' | 'tag' | ['rich', кінець, html]
    $skipAt = [];  // індекс частини => чи вона всередині елемента, який не перекладаємо
    $info = [];    // індекс тегу => [імʼя, 'o'|'c']
    foreach ($parts as $i => $p) {
        $skip = $stack !== [] && $stack[count($stack) - 1][1];
        $skipAt[$i] = $skip;
        if ($i % 2 === 0) {
            continue;
        }
        if (preg_match('~^<\s*/\s*([a-z0-9:-]+)~i', $p, $m) === 1) {
            $name = strtolower($m[1]);
            $info[$i] = [$name, 'c'];
            for ($k = count($stack) - 1; $k >= 0; $k--) {
                if ($stack[$k][0] === $name) {
                    array_splice($stack, $k);
                    break;
                }
            }
            continue;
        }
        if (preg_match('~^<\s*([a-z0-9:-]+)~i', $p, $m) !== 1) {
            continue;
        }
        $name = strtolower($m[1]);
        $info[$i] = [$name, 'o'];
        $own = $skip || $name === 'svg' || preg_match('~\stranslate="no"|\sclass="[^"]*\bnotranslate\b~i', $p) === 1
            || ($name !== 'html' && preg_match('~\slang="en"~i', $p) === 1);
        if (!in_array($name, $void, true) && !str_ends_with(rtrim($p), '/>')) {
            $stack[] = [$name, $own];
        }
        if (!$own && preg_match(BV_TR_CYR, $p) === 1) {
            $isValueOk = preg_match('~\stype="(submit|button|reset)"~i', $p) === 1;
            preg_match_all($attrRe, $p, $am, PREG_SET_ORDER);
            foreach ($am as $a) {
                if (str_starts_with(trim($a[1]), 'value=') && !$isValueOk) {
                    continue;
                }
                $v = trim(html_entity_decode($a[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if (preg_match(BV_TR_CYR, $v) === 1) {
                    $collect[] = $v;
                    $plan[$i] = 'tag';
                }
            }
        }
    }

    // Речення з рядковими тегами (<em>, <b>, <a>…) перекладаємо одним HTML-фрагментом: текст і рядкові теги підряд,
    // збалансовані, без сирих блоків. Інакше — кожен текстовий шматок окремо.
    $n = count($parts);
    $inline = static function (int $k) use ($info, $parts): bool {
        if (!isset($info[$k])) {
            return false;
        }

        return $info[$k][1] === 'c' ? in_array($info[$k][0], BV_TR_INLINE, true) : bv_tr_inline_tag($info[$k][0], $parts[$k]);
    };
    for ($i = 0; $i < $n; $i += 2) {
        if ($skipAt[$i] || !$inline($i + 1)) {
            continue;
        }
        // Найдовший збалансований ланцюжок: текст (тег текст)* — закінчується текстом при порожньому стеку.
        $bal = [];
        $best = null;
        for ($j = $i + 1; $j < $n && $inline($j); $j += 2) {
            [$nm, $kind] = $info[$j];
            if ($kind === 'o') {
                if ($nm !== 'br' && !str_ends_with(rtrim($parts[$j]), '/>')) {
                    $bal[] = $nm;
                }
            } elseif (array_pop($bal) !== $nm) {
                break;
            }
            if ($bal === []) {
                $best = $j + 1;   // текстова частина після тегу
            }
        }
        if ($best === null || $best >= $n) {
            continue;
        }
        $frag = implode('', array_slice($parts, $i, $best - $i + 1));
        // Кирилиця має бути й у тексті поза тегами — інакше це не речення з виділенням, а окремі підписи.
        $top = '';
        $depth = 0;
        for ($k = $i; $k <= $best; $k++) {
            if ($k % 2 === 0) {
                $top .= $depth === 0 ? $parts[$k] : '';
            } elseif ($info[$k][0] !== 'br' && !str_ends_with(rtrim($parts[$k]), '/>')) {
                $depth += $info[$k][1] === 'o' ? 1 : -1;
            }
        }
        if (str_contains($frag, "\x01") || preg_match(BV_TR_CYR, $top) !== 1) {
            continue;
        }
        $core = trim($frag);
        $collect[] = $core;
        $plan[$i] = ['rich', $best, $core];
        for ($k = $i + 1; $k <= $best; $k++) {
            $skipAt[$k] = true;
        }
        $i = $best - 2;   // далі цикл продовжить з тексту одразу після фрагмента (+2 → наступний текст)
    }

    foreach ($parts as $i => $p) {
        if ($i % 2 === 1 || $skipAt[$i] || isset($plan[$i]) || preg_match(BV_TR_CYR, $p) !== 1) {
            continue;
        }
        // Текст може містити мітки сирих блоків — перекладаємо шматки між ними.
        foreach (preg_split("~\x01\d+\x02~", $p) ?: [] as $seg) {
            $v = trim(html_entity_decode($seg, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if (preg_match(BV_TR_CYR, $v) === 1) {
                $collect[] = $v;
                $plan[$i] = 'text';
            }
        }
    }

    // Лише з кешу: відсутнє — у чергу, сторінка показує оригінал (відвідувач не чекає на API).
    $map = bv_tr_many(array_merge($collect, bv_tr_js_literals()), $lang, false);
    $rev = [];
    ksort($plan);
    foreach ($plan as $i => $kind) {
        if (is_array($kind)) {
            [, $end, $core] = $kind;
            if (!isset($map[$core])) {
                continue;   // немає перекладу цілим (бюджет / мережа) — лишаємо як є
            }
            $frag = implode('', array_slice($parts, $i, $end - $i + 1));
            preg_match('~^\s*~u', $frag, $lead);
            preg_match('~\s*$~u', $frag, $trail);
            $rev[$map[$core]] = $core;
            $parts[$i] = $lead[0] . $map[$core] . $trail[0];
            for ($k = $i + 1; $k <= $end; $k++) {
                $parts[$k] = '';
            }
            continue;
        }
        if ($kind === 'tag') {
            $parts[$i] = (string) preg_replace_callback($attrRe, static function (array $a) use ($map, &$rev): string {
                $v = trim(html_entity_decode($a[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if (!isset($map[$v])) {
                    return $a[0];
                }
                $rev[$map[$v]] = $v;

                return $a[1] . htmlspecialchars($map[$v], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . $a[3];
            }, $parts[$i]);
            continue;
        }
        $parts[$i] = (string) preg_replace_callback("~([^\x01\x02]+)|(\x01\d+\x02)~u", static function (array $m) use ($map, &$rev): string {
            if (($m[2] ?? '') !== '') {
                return $m[2];
            }
            $seg = $m[1];
            $v = trim(html_entity_decode($seg, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if (!isset($map[$v])) {
                return $seg;
            }
            $rev[$map[$v]] = $v;
            preg_match('~^\s*~u', $seg, $lead);
            preg_match('~\s*$~u', $seg, $trail);

            return $lead[0] . htmlspecialchars($map[$v], ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8') . $trail[0];
        }, $parts[$i]);
    }
    $html = implode('', $parts);
    $html = (string) preg_replace_callback("~\x01(\d+)\x02~", static fn(array $m): string => $raw[(int) $m[1]] ?? '', $html);

    return [$html, $rev];
}

/** Словник для браузера (#bv-i18n): мова, переклади рядків bugville.js, зворотний словник. */
function bv_tr_config_json(string $lang, array $rev = []): string
{
    $cfg = ['lang' => $lang, 'src' => translation_source_lang(), 'map' => (object) [], 'rev' => (object) $rev];
    if (bv_tr_active($lang)) {
        $cfg['map'] = (object) bv_tr_many(bv_tr_js_literals(), $lang, false);
    }

    return (string) json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
}

/**
 * Зворотний виклик ob_start() для сторінок гри (app/bugville/bv-view.php): переклад HTML і вбудований #bv-i18n
 * замість мітки <!--bv-i18n-->.
 */
function bv_tr_ob(string $html): string
{
    $lang = bv_tr_lang();
    $rev = [];
    try {
        [$html, $rev] = bv_tr_html($html, $lang);
    } catch (Throwable $e) {
        error_log('[bugville] tr page: ' . get_class($e) . ' ' . $e->getMessage());
    }
    $cfg = '<script type="application/json" id="bv-i18n">' . bv_tr_config_json($lang, $rev) . '</script>';

    return str_replace('<span hidden id="bv-i18n-slot"></span>', $cfg, $html);
}
