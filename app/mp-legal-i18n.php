<?php

declare(strict_types=1);

/**
 * AI LAB HUB — рядки UA/EN для Правил Marketplace і юридичних механізмів (згода, AI-позначка, умови використання,
 * модерація, скарги, оскарження, облік контактів, санкції, повідомлення).
 * Той самий механізм, що LST_I18N (app/listing-i18n.php) і MPF_I18N (app/mp-flow-i18n.php): пара [uk, en],
 * мова — current_lang(); у листах — мова, передана явно (mpl_tr_lang). Плейсхолдери інтерфейсу — sprintf (%s / %d),
 * у листах — {name}.
 */

require_once __DIR__ . '/translation-cache.php';

define('MPL_I18N', lang_pairs('mplegal'));

/** Мова словника: uk або en (інші мови інтерфейсу — англійською). */
function mpl_lang(): string
{
    return function_exists('current_lang') && current_lang() === 'uk' ? 'uk' : 'en';
}

/** Рядок мовою інтерфейсу, з sprintf-аргументами. Невідомий ключ → сам ключ. */
function mpl_tr(string $key, mixed ...$args): string
{
    $pair = MPL_I18N[$key] ?? null;
    if ($pair === null) {
        return $key;
    }
    $s = function_exists('tr_pair') ? tr_pair($pair, (function_exists('current_lang') ? current_lang() : 'uk')) : (mpl_lang() === 'uk' ? $pair[0] : $pair[1]);

    return $args === [] ? $s : vsprintf($s, $args);
}

/** Рядок указаною мовою з підстановкою {name} (для листів і повідомлень). */
function mpl_tr_lang(string $key, string $lang, array $vars = []): string
{
    $pair = MPL_I18N[$key] ?? [$key, $key];
    $s = function_exists('tr_pair') ? tr_pair($pair, $lang) : ($lang === 'uk' ? $pair[0] : $pair[1]);
    foreach ($vars as $k => $v) {
        $s = str_replace('{' . $k . '}', (string) $v, $s);
    }

    return trim($s);
}
