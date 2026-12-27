<?php

/**
 * AI LAB HUB — спільні теги <head> для PWA.
 *
 * Підключати перед </head> на кожній HTML-сторінці:
 *   include __DIR__ . '/../app/header.php';
 *
 * Тут: маніфест, іконки, theme-color, мета для iOS «на початковий екран»,
 * стилі банера встановлення (pwa-install.css), кнопки «зберегти в
 * добірку» (saved-products.css), кнопки «Поділитися» (share-button.css),
 * кнопки «Назад» на картці продукту (back-button.css) та рекламного
 * банера (ad-banner.css, app/ad-banner.php), підтвердження дій
 * (confirm-actions.css/.js: data-confirm на формі чи кнопці).
 * Файли фізично лежать у public/ (веб-корінь), тому шляхи абсолютні від /.
 */

/**
 * URL стилю з версією (mtime файлу): після деплою браузер не тримає
 * стару копію CSS зі свіжою розміткою (кеш веб-сервера/браузера).
 */
if (!function_exists('css_asset')) {
    function css_asset(string $name): string
    {
        $path = __DIR__ . '/../public/assets/css/' . $name;
        $v = is_file($path) ? (int) filemtime($path) : 0;

        return '/assets/css/' . $name . ($v > 0 ? '?v=' . $v : '');
    }
}

if (!function_exists('lang_hreflang_tags') && is_file(__DIR__ . '/lang-switch.php')) {
    require_once __DIR__ . '/lang-switch.php';
}
// SEO: <link rel="alternate" hreflang> для всіх увімкнених мов + x-default (app/lang-switch.php).
if (function_exists('lang_hreflang_tags')) {
    echo lang_hreflang_tags();
}

?>
<link rel="icon" type="image/x-icon" href="/favicon.ico">
<style>.lang-only-note{display:inline-block;margin:6px 0;padding:3px 10px;border:1px solid rgba(251,191,36,.5);border-radius:999px;background:rgba(251,191,36,.12);font-size:.78rem;line-height:1.4}</style>
<link rel="manifest" href="/manifest.json">
<meta name="theme-color" content="#2116ad">
<link rel="apple-touch-icon" href="/icons/icon-180.png">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="AI LAB HUB">
<link rel="stylesheet" href="<?= css_asset('safe-area.css') ?>">
<link rel="stylesheet" href="<?= css_asset('pwa-install.css') ?>">
<link rel="stylesheet" href="<?= css_asset('saved-products.css') ?>">
<link rel="stylesheet" href="<?= css_asset('share-button.css') ?>">
<link rel="stylesheet" href="<?= css_asset('back-button.css') ?>">
<link rel="stylesheet" href="<?= css_asset('ad-banner.css') ?>">
<link rel="stylesheet" href="<?= css_asset('confirm-actions.css') ?>">
<?php $confirmJs = __DIR__ . '/../public/assets/js/confirm-actions.js'; ?>
<script src="/assets/js/confirm-actions.js?v=<?= is_file($confirmJs) ? (int) filemtime($confirmJs) : 0 ?>" defer></script>
