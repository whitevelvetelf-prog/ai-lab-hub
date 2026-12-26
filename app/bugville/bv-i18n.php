<?php

declare(strict_types=1);

/**
 * Багвіль — англійська версія гри (перемикач UA/EN, app/lang-switch.php; мова — current_lang()).
 *
 * Джерело всіх текстів гри — українська (шаблони сторінок, згенеровані сцени, звання, іспити, повідомлення в JS).
 * Англійські — словник lang/bugville-en.php [текст українською => англійською], його пише редакція; автоперекладу
 * немає. Раніше збережені переклади з таблиці bv_translations лишаються запасним джерелом (лише читання).
 * Числа в текстах узагальнюються: «Крок 3 з 5» у словнику перекладає й «Крок 1 з 7» (bv_tr_shape()).
 * Рядка нема ніде — гра показує український. Перевірка пропусків: php tools/bugville/tr-check.php.
 *
 *  - Сервер: bv_tr_ob() — готовий HTML сторінки (текстові вузли й атрибути alt/title/aria-label/placeholder/content),
 *    крім <script>, <style>, <textarea>, data-* і елементів з translate="no" / lang="en". У сторінку вбудовується
 *    #bv-i18n (JSON): мова, словник рядків bugville.js, зворотний словник EN → UA.
 *  - Браузер: assets/js/bugville-i18n.js — те, що гра малює на льоту, і перемикання мови НА МІСЦІ на сторінці місії.
 *    Невідомі рядки — дія 'tr' у public/bv-api.php → bv_tr_many().
 *
 * Логіка гри, відповіді й прогрес — мовонезалежні: переклад — лише шар показу.
 */

require_once __DIR__ . '/../translations.php';
require_once __DIR__ . '/bv-config.php';

const BV_TR_CYR = '/[А-ЩЬЮЯҐЄІЇа-щьюяґєії]/u';
/** Найдовший рядок, який шукаємо у словнику (символів). */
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
 * Словник гри мовою $lang: lang/bugville-<мова>.php → [українською => переклад].
 * @return array<string, string>
 */
function bv_tr_manual(string $lang): array
{
    static $cache = [];
    if (!isset($cache[$lang])) {
        $f = __DIR__ . '/../../lang/bugville-' . preg_replace('/[^a-z]/', '', $lang) . '.php';
        $cache[$lang] = is_file($f) ? (array) require $f : [];
    }

    return $cache[$lang];
}

/**
 * «Форма» тексту: числа замінені мітками \x03 — [форма, [числа по порядку]]. Числа всередині слів (H2O) не чіпаються.
 * @return array{0: string, 1: list<string>}
 */
function bv_tr_shape(string $text): array
{
    $nums = [];
    $shape = (string) preg_replace_callback('~(?<![\p{L}\d&#])\d+(?:[.,:]\d+)*(?![\p{L}\d])~u', static function (array $m) use (&$nums): string {
        $nums[] = $m[0];

        return "\x03";
    }, $text);

    return [$shape, $nums];
}

/**
 * Словник за формами: форма => [переклад, числа зразка]. Лише зразки, де всі числа різні й кожне є в перекладі
 * рівно один раз — інакше підстановка була б неоднозначною.
 * @return array<string, array{0: string, 1: list<string>}>
 */
function bv_tr_shapes(string $lang): array
{
    static $cache = [];
    if (!isset($cache[$lang])) {
        $cache[$lang] = [];
        foreach (bv_tr_manual($lang) as $src => $tr) {
            if (preg_match('/\d/', (string) $src) !== 1) {
                continue;
            }
            [$shape, $nums] = bv_tr_shape((string) $src);
            [, $trNums] = bv_tr_shape($tr);
            if ($nums === [] || count(array_unique($nums)) !== count($nums) || count($trNums) !== count($nums)
                || array_diff($nums, $trNums) !== []) {
                continue;
            }
            $cache[$lang][$shape] ??= [$tr, $nums];
        }
    }

    return $cache[$lang];
}

/** Переклад за формою (інші числа, той самий текст) або null. */
function bv_tr_by_shape(string $text, string $lang): ?string
{
    if (preg_match('/\d/', $text) !== 1) {
        return null;
    }
    [$shape, $nums] = bv_tr_shape($text);
    $hit = bv_tr_shapes($lang)[$shape] ?? null;
    if ($hit === null || count($hit[1]) !== count($nums)) {
        return null;
    }
    $map = array_combine($hit[1], $nums);

    return (string) preg_replace_callback('~(?<![\p{L}\d&#])\d+(?:[.,:]\d+)*(?![\p{L}\d])~u',
        static fn(array $m): string => $map[$m[0]] ?? $m[0], $hit[0]);
}

/**
 * Зразки зі вставками: «Порожнє поле «{a}»» => 'Empty “{a}” field'. Вставка (назва поля, товар, імʼя…) перекладається
 * окремо тим самим словником; якщо для неї перекладу нема — рядок лишається українським цілком.
 * @return list<array{0: string, 1: string, 2: list<string>, 3: int, 4: string}> [регулярка, переклад, імена вставок, довжина, сталий початок]; довші зразки — першими
 */
function bv_tr_templates(string $lang): array
{
    static $cache = [];
    if (!isset($cache[$lang])) {
        $list = [];
        foreach (bv_tr_manual($lang) as $src => $tr) {
            if (preg_match_all('~\{([a-z])\}~', (string) $src, $m) < 1) {
                continue;
            }
            $re = preg_replace('~\\\\\{([a-z])\\\\\}~', '(?<$1>.+?)', preg_quote((string) $src, '~'));
            $list[] = ['~^' . $re . '$~us', $tr, $m[1], mb_strlen((string) $src), (string) strstr((string) $src, '{', true)];
        }
        usort($list, static fn(array $a, array $b): int => $b[3] <=> $a[3]);
        $cache[$lang] = $list;
    }

    return $cache[$lang];
}

/** Переклад за зразком зі вставками або null. */
function bv_tr_by_template(string $text, string $lang, int $depth = 0): ?string
{
    if ($depth > 6) {
        return null;
    }
    foreach (bv_tr_templates($lang) as [$re, $tr, $names, , $prefix]) {
        if (($prefix !== '' && !str_starts_with($text, $prefix)) || preg_match($re, $text, $m) !== 1) {
            continue;
        }
        $rep = [];
        foreach ($names as $n) {
            $v = bv_tr_one($m[$n], $lang, $depth + 1);
            if ($v === null) {
                continue 2;   // вставка невідома — пробуємо інший зразок
            }
            $rep['{' . $n . '}'] = $v;
        }

        return strtr($tr, $rep);
    }

    return null;
}

/**
 * Ділить текст за роздільником поза лапками «…» і тегами: '. ' — межі речень, інакше — рядок-роздільник.
 * @return list<string> частини (для речень — разом зі своїм розділовим знаком)
 */
function bv_tr_split(string $text, string $sep): array
{
    $parts = [];
    $buf = '';
    $q = 0;
    $tag = 0;
    $open = 0;
    $chars = mb_str_split($text);
    $sl = mb_strlen($sep);
    $n = count($chars);
    for ($i = 0; $i < $n; $i++) {
        $c = $chars[$i];
        if ($c === '<') {
            $tag++;
            $open += ($chars[$i + 1] ?? '') === '/' ? -1 : (implode('', array_slice($chars, $i, 3)) === '<br' ? 0 : 1);
        } elseif ($c === '>') {
            $tag = max(0, $tag - 1);
        } elseif ($c === '«') {
            $q++;
        } elseif ($c === '»') {
            $q = max(0, $q - 1);
        }
        if ($q === 0 && $tag === 0 && $open <= 0) {
            if ($sep === '. ') {
                if (in_array($c, ['.', '!', '?', '…'], true) && ($chars[$i + 1] ?? '') === ' '
                    && preg_match('/^[\p{Lu}\d«<]/u', $chars[$i + 2] ?? '') === 1) {
                    $parts[] = $buf . $c;
                    $buf = '';
                    $i++;
                    continue;
                }
            } elseif ($c === mb_substr($sep, 0, 1) && implode('', array_slice($chars, $i, $sl)) === $sep) {
                $parts[] = $buf;
                $buf = '';
                $i += $sl - 1;
                continue;
            }
        }
        $buf .= $c;
    }
    $parts[] = $buf;

    return $parts;
}

/**
 * Складений текст: кілька речень, перелік «дія → дія», «а; б», «а · б», «Підпис: значення», «“а”, “б”». Кожна частина
 * має бути у словнику — інакше null (увесь рядок лишається українським, а не мішаниною).
 */
function bv_tr_composed(string $text, string $lang, int $depth): ?string
{
    if ($depth > 6) {
        return null;
    }
    foreach (['. ' => ' ', ' → ' => ' → ', ' › ' => ' › ', '; ' => '; ', ' · ' => ' · ', ' + ' => ' + ', ' — ' => ' — ', ', ' => ', ', ' і ' => ' and ', ' та ' => ' and '] as $sep => $glue) {
        $parts = bv_tr_split($text, $sep);
        if (count($parts) < 2) {
            continue;
        }
        $out = [];
        foreach ($parts as $p) {
            $v = bv_tr_one($p, $lang, $depth + 1);
            if ($v === null) {
                continue 2;
            }
            $out[] = $v;
        }

        return implode($glue, $out);
    }
    if (preg_match('/^([✓✗›↳] ?|\d+\.\d+\.? (?=[\p{Lu}«]))(.+)$/us', $text, $m) === 1) {   // «✓ …», «10.2 Назва місії»
        $v = bv_tr_one($m[2], $lang, $depth + 1);

        return $v === null ? null : $m[1] . $v;
    }
    if (preg_match('/^(\p{Lu}[\p{Ll}ʼ]+)([ -])(\p{Lu}[\p{Ll}ʼ]+)$/u', $text, $m) === 1) {   // імʼя й прізвище, подвійне імʼя
        $a = bv_tr_manual($lang)[$m[1]] ?? null;
        $b = bv_tr_manual($lang)[$m[3]] ?? null;
        if ($a !== null && $b !== null) {
            return $a . $m[2] . $b;
        }
    }
    if (preg_match('/^«(.+)»$/us', $text, $m) === 1 && count(bv_tr_split('«' . $m[1] . '»', ' ')) >= 1) {
        $v = bv_tr_one($m[1], $lang, $depth + 1);

        return $v === null ? null : '“' . $v . '”';
    }
    if (preg_match('/^(.+?)([.!?…:])$/us', $text, $m) === 1) {
        $v = bv_tr_one($m[1], $lang, $depth + 1);

        return $v === null ? null : $v . $m[2];
    }
    $parts = bv_tr_split($text, ': ');
    if (count($parts) === 2) {
        $k = bv_tr_one($parts[0], $lang, $depth + 1);
        $v = $k === null ? null : bv_tr_one($parts[1], $lang, $depth + 1);

        return $v === null ? null : $k . ': ' . $v;
    }

    return null;
}

/** «{a} coin~» → «1 coin» / «5 coins»: знак ~ після слова — множина за останнім числом перед ним. */
function bv_tr_plural(string $s): string
{
    while (($p = strpos($s, '~')) !== false) {
        $one = preg_match('/(\d[\d.,]*)\D*$/u', substr($s, 0, $p), $m) === 1 && rtrim($m[1], '.,') === '1';
        $s = substr($s, 0, $p) . ($one ? '' : 's') . substr($s, $p + 1);
    }

    return $s;
}

/**
 * Дані, а не слова: телефон із літерами замість цифр (050абв8879, 8З), задовге «БББББ» — лишаються як є;
 * номери «В2» і «ТК-7» — латинкою. «200 грн» чи «3 шт.» сюди не підходить: літери мають стояти впритул до цифр.
 */
function bv_tr_data(string $text): ?string
{
    if (preg_match('/^(В|ТК-)(\d+)$/u', $text, $m) === 1) {
        return ($m[1] === 'В' ? 'B' : 'TC-') . $m[2];
    }

    return preg_match('/^(?=.*\d)[+\d\s().-]*(?:\d\p{L}{1,3}|\p{L}{1,3}\d)[\d\s-]*\p{L}{0,2}$|^(\p{Lu})\1{4,}$/u', $text) === 1 ? $text : null;
}

/** Один рядок лише зі словника: точний → за формою → за зразком → складений. Без кирилиці — як є. */
function bv_tr_one(string $text, string $lang, int $depth = 0): ?string
{
    static $memo = [];
    if (preg_match(BV_TR_CYR, $text) !== 1 || preg_match('~^<span translate="no">[^<]*</span>$~u', $text) === 1) {   // без кирилиці або імʼя гравця
        return $text;
    }
    if (array_key_exists($text, $memo[$lang] ?? [])) {
        return $memo[$lang][$text];
    }
    if (preg_match('/\s\s|[\n\t]/u', $text) === 1) {   // переноси й відступи шаблону сторінки
        return $memo[$lang][$text] = bv_tr_one((string) preg_replace('/\s+/u', ' ', $text), $lang, $depth);
    }
    if (preg_match('/^\[[^\]]+\] — (.+)$/us', $text, $m) === 1) {   // «[баг] — поломка»: українська вимова англійського слова тут зайва
        return $memo[$lang][$text] = bv_tr_one($m[1], $lang, $depth);
    }
    $tr = bv_tr_manual($lang)[$text] ?? bv_tr_by_shape($text, $lang) ?? bv_tr_by_template($text, $lang, $depth) ?? bv_tr_composed($text, $lang, $depth) ?? bv_tr_data($text);

    return $memo[$lang][$text] = $tr === null ? null : bv_tr_plural($tr);
}

/** Ключ кешу: sha1 оригіналу без крайових пробілів. */
function bv_tr_hash(string $text): string
{
    return sha1($text);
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

/**
 * Переклад кількох рядків: словник → словник за формою (інші числа) → раніше збережені переклади (bv_translations).
 * Повертає [оригінал => переклад] лише для знайдених; решту викликач лишає українською.
 *
 * @param list<string> $texts
 * @return array<string, string>
 */
function bv_tr_many(array $texts, ?string $lang = null): array
{
    $lang = $lang ?? bv_tr_lang();
    if (!bv_tr_active($lang)) {
        return [];
    }
    $out = [];
    $want = [];
    foreach ($texts as $t) {
        $t = trim((string) $t);
        if ($t === '' || isset($out[$t]) || mb_strlen($t) > BV_TR_MAX_LEN || preg_match(BV_TR_CYR, $t) !== 1) {
            continue;
        }
        $tr = bv_tr_one($t, $lang);
        if ($tr !== null && $tr !== '') {
            $out[$t] = $tr;
        } else {
            $want[bv_tr_hash($t)] = $t;
            if (isset($GLOBALS['BV_TR_LOG'])) {
                $GLOBALS['BV_TR_LOG'][$t] = true;   // tools/bugville/tr-check.php
            }
        }
    }
    if ($want === []) {
        return $out;
    }
    try {
        $pdo = translation_pdo();
        foreach (array_chunk(array_keys($want), 400) as $chunk) {
            $in = implode(',', array_fill(0, count($chunk), '?'));
            $st = $pdo->prepare("SELECT text_hash, translated_text FROM bv_translations WHERE lang = ? AND text_hash IN ($in)");
            $st->execute(array_merge([$lang], $chunk));
            foreach ($st->fetchAll(PDO::FETCH_KEY_PAIR) as $h => $tr) {
                if (isset($want[$h]) && trim((string) $tr) !== '') {
                    $out[$want[$h]] = (string) $tr;
                }
            }
        }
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
    $src = (string) preg_replace('~^[ \t]*//[^\r\n]*|/\*.*?\*/~msu', '', $src);   // коментарі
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

    $map = bv_tr_many(array_merge($collect, bv_tr_js_literals()), $lang);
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
        $cfg['map'] = (object) bv_tr_many(bv_tr_js_literals(), $lang);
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
