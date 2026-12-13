<?php

declare(strict_types=1);

/**
 * AI LAB HUB — перемикач мови: ОДИН спільний компонент для всіх шаблонів сайту.
 *
 * Мови — увімкнені в довіднику languages (адмінка crm-translations.php). До switch_buttons_max мов
 * (config/translation-settings.php) — кнопки UA / EN / …; більше — компактний випадаючий список із пошуком.
 * Для RTL-мов (ar, he, fa, ur, ps) — dir="rtl" на <html> і assets/css/rtl.css (lang_switch_rtl_head()).
 *
 *   echo lang_switch_html();          // розмітка (кнопки UA / EN)
 *   lang_switch_assets(true);         // скрипт (+ стилі для сторінок без app/footer.php)
 *
 * Хто підключає: app/footer.php (шапка всіх звичайних сторінок + копія в мобільному меню), оболонка гри
 * app/bugville/bv-view.php, CRM/адмін-сторінки без підвалу, сторінки помилок.
 *
 * Як працює (public/assets/js/lang-switch.js): клік → fetch POST /set-lang.php (сесія + кукі alh_lang на рік,
 * і для гостей) → перезавантаження ТІЄЇ Ж адреси з усіма параметрами. Жодних перенаправлень. Сторінка може
 * змінити тексти на місці без перезавантаження — window.alhLangInPlace(lang) (сторінка місії Багвіля).
 * Без JavaScript спрацьовує звичайне посилання ?lang=… (app/translations.php повертає на ту саму адресу).
 */

require_once __DIR__ . '/translations.php';

/** Адреса поточної сторінки з ?lang=<код> (запасний шлях без JS). Лише шлях і параметри цього ж сайту. */
function lang_switch_url(string $code): string
{
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
    $path = (string) (parse_url($uri, PHP_URL_PATH) ?? '/');
    if ($path === '' || $path[0] !== '/' || str_starts_with($path, '//')) {
        $path = '/';
    }
    $params = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' ? $_GET : [];
    unset($params['hl']);
    $params['lang'] = $code;

    return $path . '?' . http_build_query($params);
}

/**
 * Розмітка перемикача. $mod — додатковий клас (напр. 'site-lang--bv' у шапці гри).
 * data-posted — сторінку відкрито POST-запитом: після перемикання беремо її GET-ом за тією ж адресою,
 * без повторного надсилання форми.
 */
function lang_switch_html(string $mod = ''): string
{
    $current = current_lang();
    $label = t('lang_switch');
    $langs = active_languages();
    $menu = count($langs) > (int) (tr_settings()['switch_buttons_max'] ?? 3);
    $h = '<div class="site-lang' . ($menu ? ' site-lang--dd' : '') . ($mod !== '' ? ' ' . htmlspecialchars($mod, ENT_QUOTES) : '') . '" role="group"'
        . ' aria-label="' . htmlspecialchars($label, ENT_QUOTES) . '" data-lang-switch'
        . ' data-current="' . htmlspecialchars($current, ENT_QUOTES) . '"'
        . (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' ? ' data-posted' : '') . ' translate="no">';
    if ($menu) {
        $all = tr_languages();
        $h .= '<details class="site-lang__dd"><summary class="site-lang__btn is-active" title="' . htmlspecialchars($label, ENT_QUOTES) . '">'
            . htmlspecialchars((string) ($langs[$current] ?? strtoupper($current)), ENT_QUOTES) . '<span class="site-lang__caret" aria-hidden="true">▾</span></summary>'
            . '<div class="site-lang__panel"><input type="search" class="site-lang__search" data-lang-filter autocomplete="off"'
            . ' placeholder="' . htmlspecialchars(t('lang_search'), ENT_QUOTES) . '" aria-label="' . htmlspecialchars(t('lang_search'), ENT_QUOTES) . '">'
            . '<ul class="site-lang__list">';
        foreach ($langs as $code => $short) {
            $code = (string) $code;
            $native = (string) ($all[$code]['name_native'] ?? $short);
            $q = mb_strtolower($native . ' ' . ($all[$code]['name_en'] ?? '') . ' ' . $code . ' ' . $short);
            $on = $code === $current;
            $h .= '<li data-q="' . htmlspecialchars($q, ENT_QUOTES) . '"><a class="site-lang__opt' . ($on ? ' is-active' : '') . '"'
                . ' href="' . htmlspecialchars(lang_switch_url($code), ENT_QUOTES) . '" data-set-lang="' . htmlspecialchars($code, ENT_QUOTES) . '"'
                . ' lang="' . htmlspecialchars($code, ENT_QUOTES) . '" hreflang="' . htmlspecialchars($code, ENT_QUOTES) . '" rel="nofollow"'
                . ' dir="' . tr_lang_dir($code) . '"' . ($on ? ' aria-current="true"' : '') . '>' . htmlspecialchars($native, ENT_QUOTES)
                . ' <span class="site-lang__code">' . htmlspecialchars((string) $short, ENT_QUOTES) . '</span></a></li>';
        }

        return $h . '</ul></div></details></div>';
    }
    foreach ($langs as $code => $name) {
        $on = $code === $current;
        $h .= '<a class="site-lang__btn' . ($on ? ' is-active' : '') . '" href="' . htmlspecialchars(lang_switch_url((string) $code), ENT_QUOTES) . '"'
            . ' data-set-lang="' . htmlspecialchars((string) $code, ENT_QUOTES) . '" lang="' . htmlspecialchars((string) $code, ENT_QUOTES) . '"'
            . ' hreflang="' . htmlspecialchars((string) $code, ENT_QUOTES) . '" rel="nofollow"'
            . ($on ? ' aria-current="true"' : '') . '>' . htmlspecialchars((string) $name, ENT_QUOTES) . '</a>';
    }

    return $h . '</div>';
}

/**
 * RTL-мова (ar, he, fa, ur, ps): dir="rtl" на <html> ще до показу сторінки + базові правила assets/css/rtl.css.
 * Викликається з app/header.php (усі звичайні сторінки) і lang_switch_assets() (гра, CRM); один раз на сторінку.
 */
function lang_switch_rtl_head(): void
{
    static $done = false;
    if ($done || !function_exists('tr_lang_dir') || tr_lang_dir(current_lang()) !== 'rtl') {
        return;
    }
    $done = true;
    $f = __DIR__ . '/../public/assets/css/rtl.css';
    echo '<script>document.documentElement.setAttribute("dir","rtl");</script>' . "\n"
        . '<link rel="stylesheet" href="/assets/css/rtl.css?v=' . (is_file($f) ? (int) filemtime($f) : 0) . '">' . "\n";
}

/** Скрипт перемикача (один раз на сторінку); $withCss — ще й стилі (сторінки без app/footer.php). */
function lang_switch_assets(bool $withCss = false): void
{
    static $done = ['js' => false, 'css' => false, 'dd' => false];
    lang_switch_rtl_head();
    $ver = static function (string $rel): string {
        $f = __DIR__ . '/../public/' . $rel;

        return '/' . $rel . '?v=' . (is_file($f) ? (int) filemtime($f) : 0);
    };
    if ($withCss && !$done['css']) {
        $done['css'] = true;
        echo '<link rel="stylesheet" href="' . htmlspecialchars($ver('assets/css/lang-switch.css'), ENT_QUOTES) . '">' . "\n";
    }
    if (!$done['dd'] && count(active_languages()) > (int) (tr_settings()['switch_buttons_max'] ?? 3)) {
        $done['dd'] = true;
        echo '<link rel="stylesheet" href="' . htmlspecialchars($ver('assets/css/lang-menu.css'), ENT_QUOTES) . '">' . "\n";
    }
    if (!$done['js']) {
        $done['js'] = true;
        echo '<script src="' . htmlspecialchars($ver('assets/js/lang-switch.js'), ENT_QUOTES) . '" defer></script>' . "\n";
    }
}

/**
 * Окремий рядок-перемикач угорі сторінки, що не має спільної шапки сайту (CRM без підвалу, службові сторінки):
 * стилі + розмітка + скрипт одним викликом. Ставити одразу після <body>.
 */
function lang_switch_bar(): void
{
    lang_switch_assets(true);
    echo '<div class="site-lang-bar">' . lang_switch_html() . '</div>' . "\n";
}
