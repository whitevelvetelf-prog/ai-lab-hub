<?php

declare(strict_types=1);

/**
 * AI LAB HUB — тексти оголошень компаній (вакансії, курси, послуги) UA/EN.
 *
 * Окремий словник, як app/promo-i18n.php: готовий переклад тут же, без автоперекладу й міграцій
 * ui_translations. Мова — lst_lang() (мова інтерфейсу сесії). Плейсхолдери інтерфейсу — sprintf (%s),
 * листів — {name} (lst_tr_lang()). Адмінка — лише українською (як решта CRM), її тексти в коді.
 */

require_once __DIR__ . '/translation-cache.php';

define('LST_I18N', lang_pairs('listing'));

function lst_lang(): string
{
    return function_exists('current_lang') && current_lang() === 'en' ? 'en' : 'uk';
}

/** Текст мовою інтерфейсу; аргументи — sprintf. */
function lst_tr(string $key, mixed ...$args): string
{
    $pair = LST_I18N[$key] ?? null;
    if ($pair === null) {
        return $key;
    }
    $txt = function_exists('tr_pair') ? tr_pair($pair, (function_exists('current_lang') ? current_lang() : 'uk')) : (lst_lang() === 'en' ? $pair[1] : $pair[0]);

    return $args === [] ? $txt : vsprintf($txt, $args);
}

/** Текст заданою мовою з плейсхолдерами {name} (листи). @param array<string,string> $vars */
function lst_tr_lang(string $key, string $lang, array $vars = []): string
{
    $pair = LST_I18N[$key] ?? null;
    if ($pair === null) {
        return $key;
    }
    $txt = function_exists('tr_pair') ? tr_pair($pair, $lang) : ($lang === 'en' ? $pair[1] : $pair[0]);
    $repl = [];
    foreach ($vars as $k => $v) {
        $repl['{' . $k . '}'] = (string) $v;
    }

    return strtr($txt, $repl);
}

function lst_e(mixed $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES);
}
