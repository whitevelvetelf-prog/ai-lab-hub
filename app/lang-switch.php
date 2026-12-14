<?php

declare(strict_types=1);

/**
 * AI LAB HUB — перемикач мови: ОДИН спільний компонент для всіх шаблонів сайту.
 *
 * Мови — увімкнені в довіднику languages (адмінка crm-translations.php: вмикання й порядок). Вигляд — завжди
 * кнопка «🌐 UA» і випадаючий список; більше switch_search_after мов (config/translation-settings.php) — з пошуком.
 * Для RTL-мов (ar, he, fa, ur, ps) — dir="rtl" на <html> і assets/css/rtl.css (lang_switch_rtl_head()).
 *
 *   echo lang_switch_html();          // розмітка (кнопка «🌐 UA» + список мов)
 *   lang_switch_assets(true);         // скрипт (+ стилі для сторінок без app/footer.php)
 *
 * Хто підключає: app/footer.php (шапка всіх звичайних сторінок + копія в мобільному меню), оболонка гри
 * app/bugville/bv-view.php, CRM/адмін-сторінки без підвалу, сторінки помилок.
 *
 * Як працює: кожна мова — посилання на ТУ САМУ адресу з ?lang=xx (усі інші параметри зберігаються). Сервер
 * (app/translations.php) запам'ятовує вибір у сесії й кукі alh_lang на рік і показує сторінку — без перенаправлень,
 * ?lang= лишається в адресі. Сторінка може змінити тексти на місці без перезавантаження —
 * window.alhLangInPlace(lang) (сторінка місії Багвіля; public/assets/js/lang-switch.js).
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
 * Розмітка перемикача: кнопка «🌐 UA» (іконка глобуса + код поточної мови, без прапорів) і випадаючий список
 * УВІМКНЕНИХ мов рідною назвою, поточна позначена. Більше switch_search_after мов (config/translation-settings.php,
 * типово 8) — зверху поле пошуку (за рідною й англійською назвою та кодом: «Deu», «German», «Deutsch»).
 * $mod — додатковий клас (напр. 'site-lang--bv' у шапці гри).
 * <details>/<summary> — список відкривається й без JavaScript; клавіатуру (стрілки, Enter, Esc) додає lang-switch.js.
 * data-posted — сторінку відкрито POST-запитом: посилання мов ведуть на ту саму адресу GET-ом.
 */
function lang_switch_html(string $mod = ''): string
{
    static $n = 0;
    $id = 'site-lang-' . (++$n);
    $e = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES);
    $current = current_lang();
    $label = t('lang_switch');
    $langs = active_languages();
    $all = tr_languages();
    $curNative = (string) ($all[$current]['name_native'] ?? ($langs[$current] ?? $current));
    $curShort = (string) ($langs[$current] ?? strtoupper($current));
    $search = count($langs) > (int) (tr_settings()['switch_search_after'] ?? 8);

    $globe = '<svg class="site-lang__globe" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false">'
        . '<g fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="12" cy="12" r="9"/>'
        . '<path d="M3 12h18M12 3c2.5 2.6 3.8 5.6 3.8 9s-1.3 6.4-3.8 9M12 3c-2.5 2.6-3.8 5.6-3.8 9s1.3 6.4 3.8 9"/></g></svg>';

    $h = '<div class="site-lang site-lang--dd' . ($mod !== '' ? ' ' . $e($mod) : '') . '"'
        . ' data-lang-switch data-current="' . $e($current) . '"'
        . (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' ? ' data-posted' : '') . ' translate="no">'
        . '<details class="site-lang__dd">'
        . '<summary class="site-lang__toggle" aria-haspopup="true" aria-controls="' . $id . '"'
        . ' aria-label="' . $e($label . ': ' . $curNative) . '" title="' . $e($label) . '">'
        . $globe . '<span class="site-lang__cur" lang="' . $e($current) . '">' . $e($curShort) . '</span>'
        . '<span class="site-lang__caret" aria-hidden="true">▾</span></summary>'
        . '<div class="site-lang__panel" id="' . $id . '">';
    if ($search) {
        $h .= '<input type="search" class="site-lang__search" data-lang-filter autocomplete="off" spellcheck="false"'
            . ' placeholder="' . $e(t('lang_search')) . '" aria-label="' . $e(t('lang_search')) . '"'
            . ' aria-controls="' . $id . '-list">';
    }
    $h .= '<ul class="site-lang__list" id="' . $id . '-list" aria-label="' . $e($label) . '">';
    foreach ($langs as $code => $short) {
        $code = (string) $code;
        $native = (string) ($all[$code]['name_native'] ?? $short);
        $q = mb_strtolower($native . ' ' . ($all[$code]['name_en'] ?? '') . ' ' . $code . ' ' . $short);
        $on = $code === $current;
        $h .= '<li data-q="' . $e($q) . '"><a class="site-lang__opt' . ($on ? ' is-active' : '') . '"'
            . ' href="' . $e(lang_switch_url($code)) . '" data-set-lang="' . $e($code) . '"'
            . ' lang="' . $e($code) . '" hreflang="' . $e($code) . '" rel="nofollow"'
            . ($on ? ' aria-current="true"' : '') . '>'
            . '<span class="site-lang__name" dir="' . tr_lang_dir($code) . '">' . $e($native) . '</span>'
            . '<span class="site-lang__code">' . $e((string) $short) . '</span>'
            . ($on ? '<span class="site-lang__check" aria-hidden="true">✓</span>' : '') . '</a></li>';
    }
    $h .= '</ul>';
    if ($search) {
        $h .= '<p class="site-lang__empty" hidden>' . $e(t('lang_none')) . '</p>';
    }

    return $h . '</div></details></div>';
}

/**
 * SEO: <link rel="alternate" hreflang> для кожної увімкненої мови (та сама адреса з ?lang=xx) + x-default
 * (адреса без lang — мова за замовчуванням). Абсолютні адреси на канонічному домені. Лише GET-сторінки;
 * блог-статті мають власні hreflang (public/blog-post.php ставить $GLOBALS['alh_own_hreflang']).
 */
function lang_hreflang_tags(): string
{
    static $done = false;
    if ($done || ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' || !empty($GLOBALS['alh_own_hreflang'])) {
        return '';
    }
    $done = true;
    $langs = active_languages();
    if (count($langs) < 2) {
        return '';
    }
    $path = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?? '/');
    if ($path === '' || $path[0] !== '/' || str_starts_with($path, '//')) {
        $path = '/';
    }
    $params = $_GET;
    unset($params['lang'], $params['hl'], $params['fbclid'], $params['gclid'], $params['ref']);
    foreach (array_keys($params) as $k) {
        if (str_starts_with((string) $k, 'utm_')) {
            unset($params[$k]);
        }
    }
    ksort($params);
    $base = (defined('BLOG_SITE_URL') ? BLOG_SITE_URL : 'https://ailabhub-directory.com') . $path;
    $url = static function (?string $code) use ($base, $params): string {
        $p = $params;
        if ($code !== null) {
            $p['lang'] = $code;
        }
        $q = http_build_query($p);

        return htmlspecialchars($base . ($q !== '' ? '?' . $q : ''), ENT_QUOTES);
    };
    $out = '';
    foreach (array_keys($langs) as $code) {
        $out .= '<link rel="alternate" hreflang="' . htmlspecialchars((string) $code, ENT_QUOTES) . '" href="' . $url((string) $code) . '">' . "\n";
    }

    return $out . '<link rel="alternate" hreflang="x-default" href="' . $url(null) . '">' . "\n";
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
    if (!$done['dd']) {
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
