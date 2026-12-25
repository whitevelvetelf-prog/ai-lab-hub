<?php

declare(strict_types=1);

/**
 * AI LAB HUB — тексти кабінету рекламодавця й адмінки реклами (UA/EN).
 *
 * Окремий словник замість ui_translations: розділ бачать лише рекламодавці,
 * текстів багато, а готовий переклад тут же не витрачає автопереклад.
 * Мова — promo_lang() (мова інтерфейсу сесії). Плейсхолдери — sprintf.
 */

require_once __DIR__ . '/translation-cache.php';

define('PROMO_I18N', lang_pairs('promo'));

function promo_tr(string $key, mixed ...$args): string
{
    $pair = PROMO_I18N[$key] ?? null;
    if ($pair === null) {
        return $key;
    }
    // uk / en — зі словника; інші мови — автопереклад українського тексту (tr_pair, app/translations.php).
    $txt = function_exists('tr_pair') ? tr_pair($pair, (function_exists('current_lang') ? current_lang() : 'uk')) : (promo_lang() === 'en' ? $pair[1] : $pair[0]);

    return $args === [] ? $txt : vsprintf($txt, $args);
}

/** @param list<string> $keys @return array<string,string> */
function promo_tr_many(array $keys, ?string $lang = null): array
{
    $out = [];
    foreach ($keys as $k) {
        $out[$k] = promo_tr($k);
    }

    return $out;
}
