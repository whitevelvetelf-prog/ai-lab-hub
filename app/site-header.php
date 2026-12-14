<?php

/**
 * AI LAB HUB — спільна шапка сайту (лого, «Головна», «Кабінет/Увійти», «Підтримати проєкт»,
 * «Викликати Асистента», перемикач меню «Меню»).
 *
 * Єдине джерело розмітки: підключати першим елементом <body>
 *   <?php include __DIR__ . '/../app/site-header.php'; ?>
 * Потрібні app/auth.php (auth_check), app/translations.php (t()) і стилі
 * public/assets/css/site-nav.css у <head> сторінки. Закріплення шапки,
 * гамбургер і пошук додає app/footer.php; перемикач мови — у цій шапці (app/lang-switch.php).
 *
 * Пункт «Marketplace» (поруч із «Головна»; на мобільному — у гамбургер-меню, бо це той самий
 * #siteNav) показується лише коли config/marketplace.php → public_enabled = true і є хоча б
 * одна опублікована пропозиція (mp_public_nav_visible()).
 * Поки публічна частина вимкнена, пункту немає. Усі сторінки оголошень (список, подача, «Мої оголошення»,
 * «Вибране», Правила) — лише всередині розділу, з навігацією app/mp-section-nav.php.
 */

require_once __DIR__ . '/marketplace.php';
require_once __DIR__ . '/bugville/bv-config.php';   // bugville_public — чи показувати «Власні продукти» → «Ігри» → «Багвіль»

?>
<header class="site-header">
    <a class="site-header__brand" href="index.php">
        <img class="site-header__logo" src="/logo.png" alt="AI LAB HUB">
    </a>
    <nav class="site-nav" id="siteNav">
        <a class="site-nav__link" href="index.php"><?= htmlspecialchars(t('nav_home'), ENT_QUOTES) ?></a>
        <?php if (mp_public_nav_visible()): ?>
        <a class="site-nav__link" href="marketplace.php"><?= htmlspecialchars(t('nav_marketplace'), ENT_QUOTES) ?></a>
        <?php endif; ?>
        <?php
        // «Власні продукти» → «Ігри» → «Багвіль». Пункт показується лише тим, хто може відкрити гру: усім, коли
        // bugville_public = true, інакше лише admin (гостю посилання вело б на 404). <details> працює й без JS;
        // закриття кліком поза меню / Escape — assets/js/site-nav-group.js.
        $navBugville = bv_cfg('bugville_public') === true || auth_role() === 'admin';
        ?>
        <?php if ($navBugville): ?>
        <details class="site-nav__group">
            <summary class="site-nav__link site-nav__group-toggle"><?= htmlspecialchars(t('nav_own_products'), ENT_QUOTES) ?>
                <svg class="site-nav__chevron" viewBox="0 0 24 24" width="14" height="14" aria-hidden="true"><path d="M6 9l6 6 6-6" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </summary>
            <div class="site-nav__menu">
                <p class="site-nav__menu-title" id="siteNavGames"><?= htmlspecialchars(t('nav_games'), ENT_QUOTES) ?></p>
                <ul class="site-nav__sub" aria-labelledby="siteNavGames">
                    <li><a class="site-nav__sublink" href="bugville.php"><?= htmlspecialchars(t('nav_bugville'), ENT_QUOTES) ?></a></li>
                </ul>
            </div>
        </details>
        <script src="/assets/js/site-nav-group.js?v=<?= (int) @filemtime(__DIR__ . '/../public/assets/js/site-nav-group.js') ?>" defer></script>
        <?php endif; ?>
        <?php if (auth_check()): ?>
        <?php
        // Значок непрочитаних повідомлень Marketplace (лише коли функцію ввімкнено; інакше бібліотека не підключається).
        // Посилання «Повідомлення» показуємо завжди, коли функцію ввімкнено; значок — лише якщо є непрочитані.
        $msgBadge = '';
        $msgOn = false;
        if (mp_config()['messaging_enabled'] === true) {
            require_once __DIR__ . '/mp-messages.php';
            try {
                $msgOn = msg_enabled();
            } catch (Throwable) {
                $msgOn = false;
            }
            $msgBadge = $msgOn ? msg_header_badge_html() : '';
        }
        ?>
        <a class="site-nav__link" href="account.php"><?= htmlspecialchars(t('nav_account'), ENT_QUOTES) ?></a>
        <?php if ($msgOn): ?>
        <a class="site-nav__link site-nav__link--msg" href="mp-messages.php"><?= htmlspecialchars(t('msg_title'), ENT_QUOTES) ?><?= $msgBadge ?></a>
        <?php $msgUnreadJs = __DIR__ . '/../public/assets/js/msg-unread.js'; // значок оновлюється без перезавантаження (30 с, пауза на прихованій вкладці) ?>
        <script src="/assets/js/msg-unread.js?v=<?= is_file($msgUnreadJs) ? (int) filemtime($msgUnreadJs) : 0 ?>" defer
                data-url="/mp-messages-unread.php" data-interval="<?= (int) (mp_config()['msg_unread_poll_seconds'] ?? 30) ?>"
                data-aria="<?= htmlspecialchars(t('msg_unread_aria'), ENT_QUOTES) ?>"></script>
        <?php endif; ?>
        <?php if (basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')) === 'account.php'): // навігація кабінету: «Блог» для всіх залогінених ролей ?>
        <a class="site-nav__link" href="blog.php" data-nav-blog><?= htmlspecialchars(t('footer_blog'), ENT_QUOTES) ?></a>
        <?php endif; ?>
        <?php else: ?>
        <a class="site-nav__link" href="login.php"><?= htmlspecialchars(t('nav_login'), ENT_QUOTES) ?></a>
        <?php endif; ?>
        <a class="site-nav__link" href="contacts.php" data-nav-contacts><?= htmlspecialchars(t('footer_contacts'), ENT_QUOTES) ?></a>
        <a class="site-nav__link site-nav__link--support" href="donate.php"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/></svg><?= htmlspecialchars(t('support_cta_btn'), ENT_QUOTES) ?></a>
    </nav>
    <?php /* Перемикач мови — частина спільної шапки (app/lang-switch.php), рендериться сервером, без JS.
       Сторінки з власною розміткою шапки отримують той самий перемикач від app/footer.php. */ ?>
    <?= function_exists('lang_switch_html') ? lang_switch_html() : '' ?>
    <a class="site-nav__link site-nav__link--cta site-header__cta" href="eli.php">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9.937 15.5A2 2 0 0 0 8.5 14.063l-6.135-1.582a.5.5 0 0 1 0-.962L8.5 9.936A2 2 0 0 0 9.937 8.5l1.582-6.135a.5.5 0 0 1 .962 0L14.063 8.5A2 2 0 0 0 15.5 9.937l6.135 1.581a.5.5 0 0 1 0 .964L15.5 14.063a2 2 0 0 0-1.437 1.437l-1.582 6.135a.5.5 0 0 1-.962 0z"/><path d="M20 3v4"/><path d="M22 5h-4"/><path d="M4 17v2"/><path d="M6 18H2"/></svg>
        <?= htmlspecialchars(t('nav_assistant'), ENT_QUOTES) ?>
    </a>
    <button class="site-nav__toggle" type="button" aria-expanded="false" aria-controls="siteNav">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16"/><path d="M4 12h16"/><path d="M4 18h16"/></svg>
        <?= htmlspecialchars(t('nav_menu_toggle'), ENT_QUOTES) ?>
    </button>
</header>
