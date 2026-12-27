<?php

declare(strict_types=1);

/**
 * AI LAB HUB — перемикач мови: ОДИН спільний компонент для всіх шаблонів сайту.
 *
 * Мови — з config/languages.php (uk, en): кнопка «🌐 UA» і випадаючий список.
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
 * мов рідною назвою, поточна позначена.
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
    $curNative = lang_native_name($current);
    $curShort = (string) ($langs[$current] ?? strtoupper($current));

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
    $h .= '<ul class="site-lang__list" id="' . $id . '-list" aria-label="' . $e($label) . '">';
    foreach ($langs as $code => $short) {
        $code = (string) $code;
        $native = lang_native_name($code);
        $on = $code === $current;
        $h .= '<li><a class="site-lang__opt' . ($on ? ' is-active' : '') . '"'
            . ' href="' . $e(lang_switch_url($code)) . '" data-set-lang="' . $e($code) . '"'
            . ' lang="' . $e($code) . '" hreflang="' . $e($code) . '" rel="nofollow"'
            . ($on ? ' aria-current="true"' : '') . '>'
            . '<span class="site-lang__name">' . $e($native) . '</span>'
            . '<span class="site-lang__code">' . $e((string) $short) . '</span>'
            . ($on ? '<span class="site-lang__check" aria-hidden="true">✓</span>' : '') . '</a></li>';
    }
    $h .= '</ul>';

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

/** Скрипт перемикача (один раз на сторінку); $withCss — ще й стилі (сторінки без app/footer.php). */
function lang_switch_assets(bool $withCss = false): void
{
    static $done = ['js' => false, 'css' => false, 'dd' => false];
    $ver = static function (string $rel): string {
        $f = __DIR__ . '/../public/' . $rel;

        return '/' . $rel . '?v=' . (is_file($f) ? (int) filemtime($f) : 0);
    };
    if ($withCss && !$done['css']) {
        $done['css'] = true;
        echo '<link rel="stylesheet" href="' . htmlspecialchars($ver('assets/css/lang-switch.css'), ENT_QUOTES) . '">' . "\n";
        // Сторінки без app/header.php: відступ під годинник iPhone (на решті цей файл підключає app/header.php).
        echo '<link rel="stylesheet" href="' . htmlspecialchars($ver('assets/css/safe-area.css'), ENT_QUOTES) . '">' . "\n";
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
 * Значок «Поділитися» для сторінки без спільного підвалу (на решті його ставить app/footer.php): місце + стилі, тексти, скрипт.
 * $url і $title — чим ділитися замість адреси самої сторінки (напр. особиста сторінка, яку інші не відкриють).
 */
function share_button_html(?string $url = null, ?string $title = null): string
{
    $v = static fn(string $f): string => '/assets/' . $f . '?v=' . (int) @filemtime(__DIR__ . '/../public/assets/' . $f);
    $e = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES);
    $i18n = ['button' => t('share_button'), 'copyLink' => t('share_copy_link'), 'copied' => t('share_copied'), 'email' => t('share_email'), 'productText' => t('share_product_text')];

    return '<link rel="stylesheet" href="' . $v('css/share-button.css') . '"><span class="share-slot" data-share-slot'
        . ($url !== null ? ' data-share-url="' . $e($url) . '"' : '') . ($title !== null ? ' data-share-title="' . $e($title) . '"' : '') . '></span>'
        . '<script>window.SHARE_I18N=' . json_encode($i18n, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . '</script>'
        . '<script src="' . $v('js/share-button.js') . '"></script>';
}

/**
 * Окремий рядок угорі сторінки, що не має спільної шапки сайту (CRM без підвалу, службові сторінки): «Поділитися» + мова,
 * стилі + розмітка + скрипт одним викликом. Ставити одразу після <body>.
 */
function lang_switch_bar(): void
{
    lang_switch_assets(true);
    echo '<div class="site-lang-bar">' . share_button_html() . lang_switch_html() . '</div>' . "\n";
}
