<?php

declare(strict_types=1);

/**
 * AI LAB HUB — тексти «Цифрових матеріалів» маркетплейсу (UA/EN).
 *
 * Окремий словник, як app/listing-i18n.php. Мова — ast_lang() (мова інтерфейсу сесії). Плейсхолдери
 * інтерфейсу — sprintf (%s), листів — {name} (ast_tr_lang()). Адмінка — лише українською (тексти в коді).
 *
 * ЧЕСНІСТЬ: ніде не обіцяємо «повного захисту» чи «гарантій» — лише називаємо реальні заходи.
 */

require_once __DIR__ . '/translation-cache.php';

define('AST_I18N', lang_pairs('asset'));

function ast_lang(): string
{
    return function_exists('current_lang') && current_lang() === 'en' ? 'en' : 'uk';
}

/** Текст мовою інтерфейсу; аргументи — sprintf. */
function ast_tr(string $key, mixed ...$args): string
{
    $pair = AST_I18N[$key] ?? null;
    if ($pair === null) {
        return $key;
    }
    $txt = function_exists('tr_pair') ? tr_pair($pair, (function_exists('current_lang') ? current_lang() : 'uk')) : (ast_lang() === 'en' ? $pair[1] : $pair[0]);

    return $args === [] ? $txt : vsprintf($txt, $args);
}

/** Текст заданою мовою з плейсхолдерами {name} (листи). @param array<string,string> $vars */
function ast_tr_lang(string $key, string $lang, array $vars = []): string
{
    $pair = AST_I18N[$key] ?? null;
    if ($pair === null) {
        return $key;
    }
    $repl = [];
    foreach ($vars as $k => $v) {
        $repl['{' . $k . '}'] = (string) $v;
    }

    return strtr(function_exists('tr_pair') ? tr_pair($pair, $lang) : ($lang === 'en' ? $pair[1] : $pair[0]), $repl);
}

function ast_e(mixed $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES);
}
