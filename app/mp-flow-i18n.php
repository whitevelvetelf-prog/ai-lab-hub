<?php

declare(strict_types=1);

/**
 * AI LAB HUB — рядки UA/EN для підтвердження пошти, подачі оголошень (чернетки, блоки форми) і блоків-категорій.
 * Той самий механізм, що LST_I18N (app/listing-i18n.php): пара [uk, en], мова — current_lang().
 */

require_once __DIR__ . '/translation-cache.php';

define('MPF_I18N', lang_pairs('mpflow'));

/** Кількість із відмінюванням: рядок «одна|кілька|багато» (uk) або «one|many|many» (en). */
function mpf_count(string $key, int $n): string
{
    $forms = explode('|', mpf_tr($key, $n, $n, $n));
    $lang = function_exists('current_lang') ? current_lang() : 'uk';
    if ($lang !== 'uk') {
        $i = $n === 1 ? 0 : 1;   // en та інші мови: «одна|багато»
    } else {
        $m10 = $n % 10;
        $m100 = $n % 100;
        $i = $m10 === 1 && $m100 !== 11 ? 0 : ($m10 >= 2 && $m10 <= 4 && ($m100 < 12 || $m100 > 14) ? 1 : 2);
    }

    return $forms[$i] ?? $forms[0];
}

function mpf_tr(string $key, mixed ...$args): string
{
    $pair = MPF_I18N[$key] ?? null;
    if ($pair === null) {
        return $key;
    }
    $lang = function_exists('current_lang') ? current_lang() : 'uk';
    $txt = function_exists('tr_pair') ? tr_pair($pair, $lang) : ($lang === 'en' ? $pair[1] : $pair[0]);

    return $args === [] ? $txt : vsprintf($txt, $args);
}
