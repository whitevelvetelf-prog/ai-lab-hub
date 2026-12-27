<?php

/**
 * AI LAB HUB — спільний підвал сайту + адаптив шапки.
 *
 * Підключати перед </body> на кожній сторінці:
 *   include __DIR__ . '/../app/footer.php';
 *
 * Тут в одному місці: стилі підвалу, адаптив шапки (гнучка розкладка +
 * гамбургер на вузьких екранах), перемикач мови UA/EN у шапці, розмітка
 * підвалу та скрипт-перемикач мобільного меню. Оновлювати підвал — лише
 * в цьому файлі.
 */

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/translations.php';
require_once __DIR__ . '/lang-switch.php';   // перемикач мови UA/EN (спільний компонент)
require_once __DIR__ . '/paw-icon.php';
require_once __DIR__ . '/marketplace.php';
require_once __DIR__ . '/mp-legal-i18n.php';   // «Правила Marketplace» у підвалі
require_once __DIR__ . '/ai-statement.php';   // «Як ми використовуємо АІ»: посилання лише без маркерів [ПІДТВЕРДИТИ]

// Компактна шапка (один рядок 56 px: назад, лого, Еля, пошук-лупа, поділитися, меню): телефони (≤ 768px)
// і низькі вікна (висота ≤ 800px) — бюджет висоти закріплених шапки й підвалу. Ті самі межі — у JS нижче й у pwa-install.js.
$hdrMq = '(max-width: 768px), (max-height: 800px)';

?>
<style>
    /* ===== Закріплена стрілка «назад» (на всіх сторінках) =====
       Веде на попередню сторінку (history.back), а без історії — на головну.
       JS переносить її першим елементом у закріплену шапку (.site-header),
       тож вона завжди на видному місці й не накладається на контент.
       Запасний варіант — position: fixed під шапкою (top від --header-h,
       z-index 95 < 100 у шапки й підвалу), якщо шапки на сторінці нема.
       Старі текстові посилання «← До …» (.back-link, .back-nav) сховані,
       щоб не дублювати стрілку. */
    .site-back {
        position: fixed;
        left: 16px;
        top: calc(var(--header-h, 84px) + 12px);
        z-index: 95;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 42px;
        height: 42px;
        border-radius: 50%;
        color: #ffffff;
        background: rgba(0, 3, 44, 0.85);
        border: 1px solid rgba(255, 255, 255, 0.3);
        -webkit-backdrop-filter: blur(10px);
        backdrop-filter: blur(10px);
        box-shadow: 0 6px 18px rgba(0, 0, 0, 0.35);
        text-decoration: none;
        transition: background 0.15s ease, border-color 0.15s ease;
    }

    .site-back[hidden] {
        display: none;
    }

    .site-header .site-back {
        position: static;
        flex-shrink: 0;
        box-shadow: none;
    }

    .site-back:hover {
        background: rgba(91, 140, 255, 0.35);
        border-color: rgba(255, 255, 255, 0.5);
    }

    .site-back svg {
        width: 20px;
        height: 20px;
    }

    .back-link,
    .back-nav {
        display: none !important;
    }

    @media (max-width: 600px) {
        .site-back {
            left: 10px;
            width: 38px;
            height: 38px;
        }

        .site-header .site-back {
            width: 38px;
            height: 38px;
        }
    }

    /* ===== Кнопка «Підтримати проєкт» (support_button_html(), app/donation-history.php) =====
       Головна (блок між hero і категоріями), кабінет (картка зверху), порожня історія донатів.
       Градієнт як у кнопки «Спитати Елю» вікна реклами, темний текст бренду, іконка серця.
       Ніколи не fixed/sticky — стоїть у потоці сторінки. Підйом на 2px при наведенні;
       prefers-reduced-motion вимикає рух. */
    .support-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 10px;
        min-height: 48px;
        padding: 12px 26px;
        border-radius: 999px;
        background: linear-gradient(135deg, #6b8cff, #8fb4ff);
        color: #00032c;
        font-size: 1.02rem;
        font-weight: 800;
        line-height: 1.2;
        text-align: center;
        text-decoration: none;
        box-shadow: 0 6px 18px rgba(107, 140, 255, 0.35);
        transition: transform 0.15s ease, box-shadow 0.15s ease;
        -webkit-tap-highlight-color: transparent;
    }

    .support-btn:hover,
    .support-btn:focus-visible {
        color: #00032c;
        transform: translateY(-2px);
        box-shadow: 0 10px 24px rgba(107, 140, 255, 0.45);
    }

    .support-btn:focus-visible {
        outline: 2px solid #ffffff;
        outline-offset: 3px;
    }

    .support-btn svg {
        flex: 0 0 auto;
        width: 20px;
        height: 20px;
    }

    /* Картка зверху кабінету */
    .support-card {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 14px 24px;
        margin: 0 0 18px;
        padding: 18px 20px;
        border-radius: 16px;
        background: rgba(255, 255, 255, 0.06);
        border: 1px solid rgba(143, 180, 255, 0.35);
    }

    .support-card__title {
        margin: 0 0 4px;
        font-size: 1.08rem;
        font-weight: 800;
        color: #ffffff;
    }

    .support-card__sub {
        margin: 0;
        font-size: 0.93rem;
        color: rgba(255, 255, 255, 0.8);
    }

    .support-card__sub a {
        color: #bcd0ff;
        font-weight: 600;
        white-space: nowrap;
    }

    .support-card__sub a:hover {
        color: #ffffff;
    }

    .support-card .support-btn {
        flex: 0 0 auto;
    }

    @media (max-width: 640px) {
        .support-card {
            flex-direction: column;
            align-items: stretch;
            padding: 16px 14px;
        }

        .support-card .support-btn {
            width: 100%;
            padding: 12px 16px;
        }
    }

    /* Пункт меню «Підтримати проєкт»: звичайне посилання меню з серцем у кольорі градієнта. */
    .site-nav__link--support svg {
        width: 16px;
        height: 16px;
        color: #8fb4ff;
    }

    @media (prefers-reduced-motion: reduce) {
        .support-btn {
            transition: none;
        }

        .support-btn:hover,
        .support-btn:focus-visible {
            transform: none;
        }
    }

    /* ===== Кнопка «Викликати Асистента» — найпомітніша дія шапки =====
       Холодний яскравий градієнт (бірюзовий → електрично-синій → фіолетовий), білий текст
       із підсвіткою, неонове світіння й м'яка пульсація кільця. Пульсація вимикається при
       prefers-reduced-motion. Стоїть тут (підвал підключається на кожній
       сторінці після стилів сторінки), тож перекриває вбудовані копії стилів. */
    .site-header .site-nav__link--cta.site-header__cta {
        position: relative;
        color: #ffffff;
        /* Верхній шар — світлий відблиск, що раз на кілька секунд пробігає по кнопці. */
        background:
            linear-gradient(110deg, transparent 35%, rgba(255, 255, 255, 0.55) 50%, transparent 65%) -150% 0 / 60% 100% no-repeat,
            linear-gradient(120deg, #19e3ff 0%, #2f7bff 50%, #a63dff 100%);
        border: 1px solid rgba(255, 255, 255, 0.7);
        box-shadow: 0 0 0 0 rgba(40, 210, 255, 0.6), 0 0 18px rgba(60, 170, 255, 0.75), 0 8px 26px rgba(120, 80, 255, 0.55);
        font-size: 1.02rem;
        font-weight: 800;
        letter-spacing: 0.01em;
        /* Підсвітка тексту: тонка темна тінь для чіткості + світлий неоновий ореол. */
        text-shadow: 0 1px 2px rgba(0, 10, 60, 0.55), 0 0 10px rgba(255, 255, 255, 0.75), 0 0 18px rgba(120, 220, 255, 0.8);
        animation: eli-cta-pulse 4s ease-out infinite, eli-cta-shine 6s ease-in-out infinite;
        transition: transform 0.15s ease, box-shadow 0.15s ease, filter 0.15s ease;
    }

    .site-header .site-nav__link--cta.site-header__cta:hover,
    .site-header .site-nav__link--cta.site-header__cta:focus-visible {
        color: #ffffff;
        background:
            linear-gradient(110deg, transparent 35%, rgba(255, 255, 255, 0.55) 50%, transparent 65%) -150% 0 / 60% 100% no-repeat,
            linear-gradient(120deg, #4debff 0%, #4a8dff 50%, #b85cff 100%);
        transform: translateY(-1px);
        filter: brightness(1.08);
        box-shadow: 0 0 0 4px rgba(60, 220, 255, 0.35), 0 0 24px rgba(80, 190, 255, 0.9), 0 10px 30px rgba(140, 90, 255, 0.6);
    }

    .site-header .site-nav__link--cta.site-header__cta:focus-visible {
        outline: 2px solid #ffffff;
        outline-offset: 2px;
    }

    .site-header .site-nav__link--cta.site-header__cta > svg {
        width: 18px;
        height: 18px;
        animation: eli-cta-twinkle 4s ease-in-out infinite;
    }

    /* Відблиск: швидкий прохід зліва направо, далі довга пауза. */
    @keyframes eli-cta-shine {
        0%, 70% { background-position: -150% 0, 0 0; }
        85%, 100% { background-position: 250% 0, 0 0; }
    }

    /* Зірочка: легке «мерехтіння» — поворот і масштаб, без зміни розміру кнопки. */
    @keyframes eli-cta-twinkle {
        0%, 80%, 100% { transform: rotate(0deg) scale(1); }
        88% { transform: rotate(18deg) scale(1.18); }
        94% { transform: rotate(-6deg) scale(0.96); }
    }

    @keyframes eli-cta-pulse {
        0% { box-shadow: 0 0 0 0 rgba(40, 210, 255, 0.6), 0 0 18px rgba(60, 170, 255, 0.75), 0 8px 26px rgba(120, 80, 255, 0.55); }
        70% { box-shadow: 0 0 0 13px rgba(40, 210, 255, 0), 0 0 22px rgba(60, 170, 255, 0.9), 0 8px 26px rgba(120, 80, 255, 0.55); }
        100% { box-shadow: 0 0 0 0 rgba(40, 210, 255, 0), 0 0 18px rgba(60, 170, 255, 0.75), 0 8px 26px rgba(120, 80, 255, 0.55); }
    }

    /* «Зменшити рух» у системі: без руху (відблиск, кільце, зірочка вимкнені) — лише м'яке
       «дихання» світіння: змінюється яскравість ореолу, кнопка й текст нерухомі. */
    @keyframes eli-cta-glow {
        0%, 100% { box-shadow: 0 0 14px rgba(60, 170, 255, 0.6), 0 8px 26px rgba(120, 80, 255, 0.45); }
        50% { box-shadow: 0 0 26px rgba(80, 200, 255, 0.95), 0 8px 30px rgba(140, 90, 255, 0.65); }
    }

    @media (prefers-reduced-motion: reduce) {
        .site-header .site-nav__link--cta.site-header__cta {
            animation: eli-cta-glow 3.5s ease-in-out infinite;
        }

        .site-header .site-nav__link--cta.site-header__cta > svg {
            animation: none;
        }
    }

    /* ≤ 768px: довгий підпис із розмітки ховається (font-size: 0), текст показує ::after —
       тут ту саму специфічність, що й у правила вище, інакше підпис подвоївся б. */
    @media <?= $hdrMq ?> {
        .site-header .site-nav__link--cta.site-header__cta {
            font-size: 0;
        }
    }

    /* Телефони: «Виклик Асистента» має вміститися в перший рядок разом із логотипом і «Меню». */
    @media (max-width: 480px) {
        .site-header .site-nav__link--cta.site-header__cta {
            padding: 9px 11px;
        }

        .site-header .site-nav__link--cta.site-header__cta::after {
            margin-left: 6px;
            font-size: 0.84rem;
            letter-spacing: 0;
        }
    }

    @media (max-width: 400px) {
        .site-header {
            column-gap: 8px;
        }

        .site-header .site-nav__link--cta.site-header__cta {
            padding: 9px 10px;
        }

        .site-header .site-nav__link--cta.site-header__cta > svg {
            display: none;
        }

        .site-header .site-nav__link--cta.site-header__cta::after {
            margin-left: 0;
            font-size: 0.8rem;
        }

        .site-header .site-nav__toggle {
            margin-left: 4px;
            padding: 0 8px;
        }
    }

    /* ===== Шапка: гнучка розкладка + гамбургер на вузьких екранах =====
       Кнопка «Викликати Асистента» (.site-header__cta) винесена з <nav>,
       тож на мобільному лишається видимою поруч із гамбургером; гамбургер
       згортає лише Головна + Кабінет/Увійти. */
    .site-header {
        gap: 16px 24px;
        flex-wrap: wrap;
    }

    /* ===== Закріплена шапка =====
       Лишається зверху при прокрутці на всіх сторінках. Фон напівпрозорий
       із розмиттям, щоб контент не просвічував крізь логотип і меню.
       scroll-padding-top — щоб якорі (#requests тощо) не ховались під нею. */
    html {
        scroll-padding-top: 96px;
    }

    .site-header {
        position: sticky;
        top: 0;
        z-index: 100;
        background: rgba(0, 3, 44, 0.92);
        -webkit-backdrop-filter: blur(10px);
        backdrop-filter: blur(10px);
        border-bottom: 1px solid rgba(255, 255, 255, 0.1);
    }

    /* Перемикач мобільного меню — текстова кнопка «Меню» (t('nav_menu_toggle'))
       замість іконки з трьох рисок; розгортає/згортає той самий #siteNav
       (на мобільному там же й кнопка «Додаток», див. pwa-install.js). */
    .site-nav__toggle {
        display: none;
        align-items: center;
        justify-content: center;
        height: 44px;
        padding: 0 14px;
        gap: 6px;
        background: #2116ad;
        border: 1px solid rgba(255, 255, 255, 0.25);
        border-radius: 10px;
        color: #ffffff;
        font: inherit;
        font-size: 0.85rem;
        font-weight: 600;
        white-space: nowrap;
        cursor: pointer;
    }

    .site-nav__toggle:hover,
    .site-nav__toggle[aria-expanded="true"] {
        background: #00032c;
        border-color: #2116ad;
    }

    .site-nav__toggle svg {
        width: 18px;
        height: 18px;
        flex-shrink: 0;
    }

    /* ===== Розкривний пункт меню «Власні продукти» → «Ігри» → «Багвіль» (app/site-header.php) =====
       <details>: на комп'ютері — панель під пунктом, у мобільному меню (≤ 768px) — розкривається на місці. */
    .site-nav__group {
        position: relative;
    }

    .site-nav__group > summary {
        list-style: none;
        cursor: pointer;
        user-select: none;
    }

    .site-nav__group > summary::-webkit-details-marker {
        display: none;
    }

    .site-nav__group > summary:focus-visible {
        outline: 2px solid #ffffff;
        outline-offset: 2px;
    }

    .site-nav__chevron {
        flex-shrink: 0;
        transition: transform 0.15s ease;
    }

    .site-nav__group[open] > summary {
        color: #ffffff;
        background: rgba(255, 255, 255, 0.08);
    }

    .site-nav__group[open] .site-nav__chevron {
        transform: rotate(180deg);
    }

    .site-nav__menu {
        position: absolute;
        top: calc(100% + 8px);
        left: 0;
        z-index: 60;
        min-width: 220px;
        padding: 10px;
        border-radius: 14px;
        background: #0b0f4a;
        border: 1px solid rgba(255, 255, 255, 0.16);
        box-shadow: 0 18px 40px rgba(0, 0, 0, 0.45);
    }

    .site-nav__menu-title {
        margin: 2px 10px 6px;
        font-size: 0.75rem;
        font-weight: 800;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: rgba(255, 255, 255, 0.55);
    }

    .site-nav__sub {
        list-style: none;
        margin: 0;
        padding: 0;
    }

    .site-nav__sublink {
        display: flex;
        align-items: center;
        min-height: 44px;
        box-sizing: border-box;
        padding: 0 12px 0 22px;
        border-radius: 10px;
        font-size: 0.95rem;
        font-weight: 600;
        text-decoration: none;
        color: rgba(255, 255, 255, 0.85);
    }

    .site-nav__sublink:hover,
    .site-nav__sublink:focus-visible {
        color: #ffffff;
        background: rgba(255, 255, 255, 0.1);
    }

    @media (prefers-reduced-motion: reduce) {
        .site-nav__chevron {
            transition: none;
        }
    }

    /* Мобільна шапка (< 768px): «Головна / Кабінет / Увійти» — у гамбургер.
       Повний набір правил нижче, після базових стилів перемикача мови
       (щоб перебивати їх за рівної специфічності). */

    /* ===== Перемикач мови у шапці («🌐 UA» + список; стилі кнопки й списку — assets/css/lang-menu.css) =====
       Розмітку вставляє скрипт унизу цього файлу — у кожній шапці
       (.site-header) сайту, перед кнопкою «Викликати Асистента». */
    .site-lang {
        display: inline-flex;
        align-items: center;
        gap: 2px;
        padding: 3px;
        border-radius: 999px;
        border: 1px solid rgba(255, 255, 255, 0.25);
    }

    /* ===== Мобільна шапка (< 768px) =====
       «Головна / Кабінет / Увійти» ховаються в гамбургер. Верхній рядок:
       логотип → (вільний простір) → перемикач мови → кнопка асистента →
       гамбургер. Кнопка асистента ЗАВЖДИ показує короткий підпис поруч з
       іконкою (ніколи не лишається самою іконкою) і має пріоритет: не
       стискається і завжди видима повністю. */
    /* Кабінет: у меню є ще «Блог» (app/site-header.php) — на ПК вужчі бокові відступи пунктів,
       щоб шапка з Marketplace лишалась в один рядок на 1366 px («Поділитися» не переноситься). */
    @media (min-width: 769px) {
        .site-header .site-nav:has([data-nav-blog]) > .site-nav__link {
            padding-left: 10px;
            padding-right: 10px;
        }
    }

    @media <?= $hdrMq ?> {
        .site-header {
            justify-content: flex-start;
        }

        .site-header__logo {
            height: 40px;
        }

        .site-nav__toggle {
            display: flex;
            flex-shrink: 0;
            margin-left: 10px;
        }

        /* Перемикач мови забирає вільний простір і притискає праву групу. */
        .site-lang {
            margin-left: auto;
        }

        /* Довгий підпис із розмітки ховаємо (font-size: 0), а короткий
           показуємо через ::after — так не треба правити шапку на кожній
           сторінці. Доступна назва посилання лишається для скрінрідерів. */
        .site-header__cta {
            margin-left: 10px;
            flex-shrink: 0;
            font-size: 0;
            gap: 0;
            padding: 10px 14px;
        }

        .site-header__cta > svg {
            width: 18px;
            height: 18px;
        }

        .site-header__cta::after {
            content: <?= '"' . addcslashes(t('nav_assistant_short'), '"\\') . '"' ?>;
            margin-left: 8px;
            font-size: 0.9rem;
            font-weight: 800;
            letter-spacing: 0.01em;
            white-space: nowrap;
        }

        .site-header .site-nav {
            order: 4;
            flex-basis: 100%;
            margin-left: 0;
            display: none;
            flex-direction: column;
            align-items: stretch;
            gap: 6px;
        }

        .site-header .site-nav.is-open {
            display: flex;
        }

        .site-header .site-nav .site-nav__link {
            justify-content: center;
        }
    }

    /* Вузькі екрани (< 480px): перемикач мови переїжджає в другий рядок під
       верхньою смугою (разом із «Поділитися» — див. блок нижче) — так
       логотип + кнопка асистента (з текстом) + гамбургер гарантовано
       вміщаються в перший рядок навіть на 320px. */
    @media (max-width: 480px) {
        .site-lang {
            order: 3;
            flex-basis: 100%;
            justify-content: center;
            margin: 4px 0 0;
        }

        /* Кнопка асистента + гамбургер притискаються праворуч у першому рядку. */
        .site-header__cta {
            margin-left: auto;
        }
    }

    /* Найвужчі екрани (≈320–380px): підтискаємо логотип, гамбургер та відступи.
       Кнопка асистента з текстом лишається недоторканою. */
    @media (max-width: 380px) {
        .site-header {
            gap: 10px 12px;
            padding: 14px 12px;
        }

        .site-header__logo {
            height: 34px;
        }

        .site-header__cta {
            padding: 9px 12px;
        }

        .site-nav__toggle {
            height: 40px;
            padding: 0 10px;
        }
    }

    /* Вузькі екрани (< 480px): перемикач мови й кнопка «Поділитися» — один
       спільний другий рядок (перемикач зліва, «Поділитися» справа) замість
       двох окремих повноширинних. Розрив рядка після верхньої смуги робить
       порожній ::after шапки (order 2, flex-basis 100%, висота 0), а не
       flex-basis 100% самого перемикача. row-gap обнулено, щоб цей
       невидимий рядок не додавав зайвого проміжку; відступи між рядками
       задають margin-top елементів нижніх рядків. Стоїть після блоку
       ≤ 380px, щоб перебити його gap. */
    @media (max-width: 480px) {
        .site-header {
            row-gap: 0;
        }

        .site-header::after {
            content: "";
            order: 2;
            flex-basis: 100%;
            height: 0;
        }

        .site-header .site-lang {
            flex-basis: auto;
            margin: 10px 0 0;
        }

        .site-header .share-btn {
            order: 3;
            margin: 10px 0 0 auto;
        }

        .site-header .site-nav.is-open,
        .site-header .site-search {
            margin-top: 10px;
        }
    }

    /* ===== Пошук у шапці =====
       Розмітку вставляє public/assets/js/site-search.js. .site-search
       завжди йде окремим (повношириним) другим рядком під навігацією —
       order: 10 + flex-basis: 100% всередині гнучкого .site-header
       (та сама техніка, що й для #siteNav на мобільному нижче), тож
       ані кнопка Елі, ані гамбургер не зачіпаються: обидва лишаються
       в першому рядку, як і раніше. */
    .site-search {
        order: 10;
        flex-basis: 100%;
        width: 100%;
    }

    .site-search__inner {
        position: relative;
        width: 65%;
        max-width: 600px;
        min-width: 280px;
        margin: 0 auto;
    }

    .site-search__form {
        position: relative;
        display: flex;
        align-items: center;
    }

    .site-search__icon {
        position: absolute;
        left: 14px;
        width: 18px;
        height: 18px;
        color: rgba(255, 255, 255, 0.55);
        pointer-events: none;
    }

    .site-search__input {
        width: 100%;
        padding: 11px 40px;
        border-radius: 999px;
        border: 1px solid rgba(255, 255, 255, 0.2);
        background: rgba(255, 255, 255, 0.06);
        color: #ffffff;
        font-size: 0.95rem;
        font-family: inherit;
    }

    .site-search__input::placeholder {
        color: rgba(255, 255, 255, 0.5);
    }

    .site-search__input::-webkit-search-cancel-button {
        display: none;
    }

    .site-search__clear {
        display: none;
        position: absolute;
        right: 8px;
        width: 26px;
        height: 26px;
        align-items: center;
        justify-content: center;
        border: none;
        border-radius: 999px;
        background: transparent;
        color: rgba(255, 255, 255, 0.6);
        font-size: 1.1rem;
        line-height: 1;
        cursor: pointer;
    }

    .site-search__clear.is-visible {
        display: inline-flex;
    }

    .site-search__clear:hover {
        color: #ffffff;
        background: rgba(255, 255, 255, 0.1);
    }

    .site-search__results {
        position: absolute;
        top: calc(100% + 8px);
        left: 0;
        right: 0;
        background: #0b0f3d;
        border: 1px solid rgba(255, 255, 255, 0.16);
        border-radius: 14px;
        box-shadow: 0 20px 50px rgba(0, 0, 0, 0.45);
        padding: 8px;
        max-height: 400px;
        overflow-y: auto;
        z-index: 60;
    }

    .site-search__results[hidden] {
        display: none;
    }

    .site-search__item {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 8px;
        border-radius: 10px;
        text-decoration: none;
        color: #ffffff;
        cursor: pointer;
    }

    .site-search__item:hover,
    .site-search__item.is-active {
        background: rgba(255, 255, 255, 0.08);
    }

    .site-search__thumb {
        flex-shrink: 0;
        width: 36px;
        height: 36px;
        border-radius: 8px;
        object-fit: cover;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 0.75rem;
        font-weight: 700;
        color: #ffffff;
        background: linear-gradient(135deg, #2116ad, #5b8cff);
    }

    .site-search__text {
        min-width: 0;
        display: flex;
        flex-direction: column;
        gap: 2px;
    }

    .site-search__name {
        font-weight: 600;
        font-size: 0.92rem;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .site-search__meta {
        font-size: 0.78rem;
        color: rgba(255, 255, 255, 0.6);
    }

    .site-search__empty {
        margin: 0;
        padding: 14px 8px;
        text-align: center;
        color: rgba(255, 255, 255, 0.75);
        font-size: 0.9rem;
        line-height: 1.5;
    }

    .site-search__empty a {
        color: #a5c0ff;
        font-weight: 600;
    }

    .site-search__viewall {
        display: block;
        text-align: center;
        padding: 10px;
        margin-top: 6px;
        border-top: 1px solid rgba(255, 255, 255, 0.12);
        color: #a5c0ff;
        text-decoration: none;
        font-weight: 600;
        font-size: 0.88rem;
    }

    .site-search__viewall:hover {
        color: #ffffff;
    }

    /* Мобільний — поле на всю ширину рядка (немає сенсу тримати 65%-обмеження
       на вузькому екрані), трохи більший розмір торкання. Рядок 1 (лого,
       кнопка Елі, гамбургер) цей блок не займає — лишається компактним. */
    @media <?= $hdrMq ?> {
        .site-search__inner {
            width: 100%;
            max-width: none;
            min-width: 0;
        }

        .site-search__input {
            font-size: 1rem;
            padding: 12px 40px;
        }
    }

    /* ===== Підвал ===== */
    /* Закріплений підвал: завжди видимий унизу вікна, як шапка вгорі
       (свідоме рішення; варіант «у потоці документа» скасовано). Компактна смуга;
       розсилка й дисклеймер — у панелі .site-footer__more, що розгортається
       вгору. Висоту смуги JS кладе в --footer-h (відступ body і позиція
       кнопки «згорнути» в кабінеті). z-index 100 — як у шапки; вони не
       перетинаються (шапка зверху, підвал знизу). */
    body {
        padding-bottom: var(--footer-h, 72px);
    }

    .site-footer {
        position: fixed;
        left: 0;
        right: 0;
        bottom: 0;
        z-index: 100;
        margin-top: 0;
        padding: 10px max(24px, env(safe-area-inset-right, 0px)) calc(10px + env(safe-area-inset-bottom, 0px)) max(24px, env(safe-area-inset-left, 0px));
        max-height: 80vh;
        overflow-y: auto;
        background: linear-gradient(160deg, #00032c 0%, #2116ad 100%);
        border-top: 1px solid rgba(255, 255, 255, 0.14);
        color: rgba(255, 255, 255, 0.75);
        font-family: "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
    }

    .site-footer__inner {
        max-width: 1080px;
        margin: 0 auto;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 20px 40px;
    }

    .site-footer__links {
        display: flex;
        flex-wrap: wrap;
        gap: 8px 22px;
        margin: 0;
        padding: 0;
        list-style: none;
    }

    .site-footer__links a {
        color: rgba(255, 255, 255, 0.75);
        text-decoration: none;
        font-size: 0.92rem;
        font-weight: 600;
        transition: color 0.15s ease;
    }

    .site-footer__links a:hover {
        color: #ffffff;
    }

    .site-footer__support {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 10px 20px;
        border-radius: 999px;
        font-size: 0.9rem;
        font-weight: 700;
        text-decoration: none;
        color: #00032c;
        background: linear-gradient(135deg, #5b8cff, #a5c0ff);
        box-shadow: 0 6px 18px rgba(91, 140, 255, 0.4);
        transition: background 0.15s ease;
    }

    .site-footer__support:hover {
        background: linear-gradient(135deg, #6f9bff, #b8ceff);
    }

    .site-footer__support svg {
        width: 16px;
        height: 16px;
    }


    .site-footer__toggle {
        padding: 8px 14px;
        border-radius: 999px;
        border: 1px solid rgba(255, 255, 255, 0.3);
        background: transparent;
        color: rgba(255, 255, 255, 0.85);
        font: inherit;
        font-size: 0.85rem;
        font-weight: 600;
        cursor: pointer;
    }

    .site-footer__more {
        display: none;
        padding-top: 14px;
    }

    .site-footer.is-expanded .site-footer__more {
        display: block;
    }

    /* Поки на телефоні відкрита екранна клавіатура (фокус у полі вводу поза
       підвалом — напр. Email/Пароль на сторінці входу), підвал ховаємо:
       інакше браузер піднімає закріплену смугу над клавіатурою і вона
       «їздить» поверх форми. Після виходу з поля підвал на місці. */
    .site-footer.is-kb-hidden {
        display: none;
    }

    @media (max-width: 640px) {
        .site-footer {
            padding: 8px 12px;
        }

        .site-footer__inner {
            gap: 8px 12px;
        }

        .site-footer__links {
            gap: 4px 12px;
        }

        .site-footer__links a {
            font-size: 0.8rem;
        }

        .site-footer__support {
            padding: 6px 12px;
            font-size: 0.8rem;
        }

        .site-footer__newsletter {
            flex-direction: column;
            align-items: flex-start;
        }

        .newsletter-form__input {
            min-width: 0;
            flex: 1;
        }
    }

    /* ===== Форма підписки на розсилку ===== */
    .site-footer__newsletter {
        max-width: 1080px;
        margin: 0 auto 28px;
        padding-bottom: 28px;
        border-bottom: 1px solid rgba(255, 255, 255, 0.14);
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 14px 20px;
    }

    .newsletter-form__title {
        margin: 0;
        font-size: 1rem;
        font-weight: 700;
        color: #ffffff;
    }

    .newsletter-form {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 8px;
    }

    .newsletter-form__input {
        min-width: 220px;
        padding: 10px 16px;
        border-radius: 999px;
        border: 1px solid rgba(255, 255, 255, 0.25);
        background: rgba(255, 255, 255, 0.08);
        color: #ffffff;
        font-size: 0.92rem;
        font-family: inherit;
    }

    .newsletter-form__input::placeholder {
        color: rgba(255, 255, 255, 0.5);
    }

    .newsletter-form__submit {
        padding: 10px 20px;
        border-radius: 999px;
        border: none;
        font-size: 0.9rem;
        font-weight: 700;
        font-family: inherit;
        color: #00032c;
        background: linear-gradient(135deg, #5b8cff, #a5c0ff);
        cursor: pointer;
        transition: background 0.15s ease;
    }

    .newsletter-form__submit:hover {
        background: linear-gradient(135deg, #6f9bff, #b8ceff);
    }

    .newsletter-form__submit:disabled {
        opacity: 0.6;
        cursor: default;
    }

    .newsletter-form__message {
        flex-basis: 100%;
        font-size: 0.85rem;
    }

    .newsletter-form__message.is-success {
        color: #7cffb2;
    }

    .newsletter-form__message.is-error {
        color: #ff9b9b;
    }

    /* ===== Дисклеймер про партнерські посилання ===== */
    .site-footer__disclaimer {
        max-width: 1080px;
        margin: 24px auto 0;
        padding-top: 20px;
        border-top: 1px solid rgba(255, 255, 255, 0.1);
        font-size: 0.78rem;
        line-height: 1.5;
        color: rgba(255, 255, 255, 0.5);
        text-align: center;
    }

    /* ===== Мобільна шапка й підвал (≤ 768px) =====
       Десктоп не змінюється: усе нижче — лише в медіа-запитах ≤ 768px (кнопки пошуку,
       закриття пошуку й копія перемикача мови в меню поза ними сховані).
       Шапка — один рядок 56px (+ safe-area), шість елементів: [назад] [логотип] [Спитати Елю]
       [пошук] [поділитися] [меню], gap 8px, без накладання. Логотип не стискається (flex 0 0 auto) і
       лежить над світінням кнопки Елі (z-index); кнопка Елі стискається першою (flex 0 1 auto,
       min-width 0, підпис обрізається з «…»), її неонове кільце на мобільному менше.
       До 408px кнопка Елі — іконка + «Еля» (повний підпис не вміщається поруч зі стрілкою). Мова — іконка глобуса поруч із «Поділитися»; Головна, Кабінет, Моя добірка — у меню.
       Меню й розкритий пошук не змінюють висоту шапки: меню — панель поверх контенту, пошук
       заміщає вміст рядка. При прокрутці вниз шапка ховається (transform), угору —
       з'являється (скрипт нижче). Підвал — у потоці документа в кінці сторінки, на
       коротких сторінках притиснутий до низу (body — flex-колонка, margin-top: auto). */
    .site-search-toggle,
    .site-search__close {
        display: none;
    }

    @media <?= $hdrMq ?> {
        html {
            scroll-padding-top: 72px;
        }

        .site-header {
            display: flex;
            flex-wrap: nowrap;
            align-items: center;
            justify-content: flex-start;
            gap: 8px;
            box-sizing: border-box;
            height: calc(56px + env(safe-area-inset-top, 0px));
            padding: env(safe-area-inset-top, 0px) max(10px, env(safe-area-inset-right, 0px)) 0 max(10px, env(safe-area-inset-left, 0px));
            transition: transform 0.2s ease;
        }

        .site-header.is-scrolled-away {
            transform: translateY(-100%);
        }

        .site-header::after {
            content: none;
        }

        /* Перемикач мови — компактна іконка глобуса (без коду й стрілки) поруч із «Поділитися», 40×44, не стискається.
           Список мов — панель під шапкою праворуч (як меню: висота шапки не змінюється). */
        .site-header > .site-lang,
        .site-header > .site-lang.site-lang--dd {
            order: 1;
            position: static;
            flex: 0 0 auto;
            margin: 0;
        }

        .site-header > .site-lang .site-lang__dd {
            position: static;
        }

        .site-header > .site-lang .site-lang__toggle {
            justify-content: center;
            width: 40px;
            height: 44px;
            min-height: 0;
            padding: 0;
            border-radius: 10px;
            border-color: rgba(255, 255, 255, 0.25);
        }

        .site-header > .site-lang .site-lang__globe {
            width: 22px;
            height: 22px;
        }

        .site-header > .site-lang .site-lang__cur,
        .site-header > .site-lang .site-lang__caret {
            display: none;
        }

        .site-header > .site-lang .site-lang__panel {
            top: 100%;
            inset-inline-end: max(8px, env(safe-area-inset-right, 0px));
            width: min(280px, calc(100vw - 16px));
            max-height: calc(100dvh - 72px - env(safe-area-inset-top, 0px));
        }

        /* Стрілка «назад» — першою в рядку: 40×44 (≤ 360px — 32×44), не стискається. */
        .site-header > .site-back {
            order: -1;
            flex: 0 0 auto;
            width: 40px;
            height: 44px;
            border-radius: 10px;
        }

        .site-header > .site-back svg {
            width: 20px;
            height: 20px;
        }

        /* «Поділитися» — іконка 44px між пошуком і меню, на кожній сторінці; не стискається
           (стискається кнопка Елі). */
        .site-header > .share-btn {
            order: 1;
            flex: 0 0 auto;
            width: 44px;
            height: 44px;
            margin: 0;
            border-radius: 10px;
        }

        .site-header .site-nav__toggle {
            order: 2;
        }

        /* Логотип: фіксована ширина, не стискається; z-index — над світінням кнопки Елі. */
        .site-header__brand {
            position: relative;
            z-index: 2;
            display: flex;
            align-items: center;
            flex: 0 0 auto;
            min-width: 34px;
            margin-right: auto;
        }

        .site-header .site-header__logo {
            display: block;
            width: 34px;
            min-width: 34px;
            height: 34px;
            object-fit: contain;
        }

        .site-header .site-nav__link--cta.site-header__cta {
            position: relative;
            z-index: 1;
            display: inline-flex;
            align-items: center;
            box-sizing: border-box;
            flex: 0 1 auto;
            min-width: 0;
            height: 44px;
            margin-left: 0;
            padding: 0 12px;
            animation: eli-cta-pulse-sm 4s ease-out infinite, eli-cta-shine 6s ease-in-out infinite;
        }

        .site-header .site-nav__link--cta.site-header__cta:hover,
        .site-header .site-nav__link--cta.site-header__cta:focus-visible {
            transform: none;
            box-shadow: 0 0 0 2px rgba(60, 220, 255, 0.35), 0 0 12px rgba(80, 190, 255, 0.8);
        }

        .site-header .site-nav__link--cta.site-header__cta > svg {
            display: block;
            flex: 0 0 auto;
            width: 18px;
            height: 18px;
        }

        .site-header .site-nav__link--cta.site-header__cta::after {
            content: <?= '"' . addcslashes(t('nav_eli_ask'), '"\\') . '"' ?>;
            display: block;
            flex: 0 1 auto;
            min-width: 0;
            margin-left: 6px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            font-size: 0.88rem;
            letter-spacing: 0;
        }

        /* Менше кільце й ореол, ніж на десктопі (13px / 26px): не виходять на сусідів. */
        @keyframes eli-cta-pulse-sm {
            0% { box-shadow: 0 0 0 0 rgba(40, 210, 255, 0.55), 0 0 10px rgba(60, 170, 255, 0.7); }
            70% { box-shadow: 0 0 0 5px rgba(40, 210, 255, 0), 0 0 12px rgba(60, 170, 255, 0.8); }
            100% { box-shadow: 0 0 0 0 rgba(40, 210, 255, 0), 0 0 10px rgba(60, 170, 255, 0.7); }
        }

        .site-header .site-nav__toggle,
        .site-header .site-search-toggle {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            box-sizing: border-box;
            width: 44px;
            height: 44px;
            margin: 0;
            padding: 0;
            gap: 0;
            border-radius: 10px;
            font-size: 0;
            color: #ffffff;
        }

        .site-header .site-search-toggle {
            background: transparent;
            border: 1px solid rgba(255, 255, 255, 0.25);
            cursor: pointer;
        }

        .site-header .site-search-toggle:hover {
            background: rgba(255, 255, 255, 0.08);
        }

        .site-header .site-nav__toggle svg,
        .site-header .site-search-toggle svg {
            width: 22px;
            height: 22px;
        }

        .site-header .site-nav__toggle:focus-visible,
        .site-header .site-search-toggle:focus-visible,
        .site-search__close:focus-visible {
            outline: 2px solid #ffffff;
            outline-offset: 2px;
        }

        /* Меню — панель під шапкою поверх контенту (висота шапки не змінюється). */
        .site-header .site-nav,
        .site-header .site-nav.is-open {
            position: absolute;
            top: 100%;
            left: 0;
            right: 0;
            order: 0;
            flex-basis: auto;
            margin: 0;
            padding: 10px max(12px, env(safe-area-inset-right, 0px)) 14px max(12px, env(safe-area-inset-left, 0px));
            flex-direction: column;
            align-items: stretch;
            gap: 4px;
            max-height: calc(100dvh - 56px - env(safe-area-inset-top, 0px));
            overflow-y: auto;
            overscroll-behavior: contain;
            background: rgba(0, 3, 44, 0.98);
            border-bottom: 1px solid rgba(255, 255, 255, 0.14);
            box-shadow: 0 18px 40px rgba(0, 0, 0, 0.45);
        }

        .site-header .site-nav {
            display: none;
        }

        .site-header .site-nav.is-open {
            display: flex;
        }

        .site-header .site-nav .site-nav__link {
            justify-content: flex-start;
            min-height: 44px;
            box-sizing: border-box;
            padding: 0 14px;
            border-radius: 10px;
            font-size: 1rem;
        }

        /* «Власні продукти» у мобільному меню: розкривається на місці, без плаваючої панелі. */
        .site-header .site-nav .site-nav__group > summary {
            width: 100%;
        }

        .site-header .site-nav .site-nav__chevron {
            margin-left: auto;
        }

        .site-header .site-nav .site-nav__menu {
            position: static;
            min-width: 0;
            margin: 2px 0 4px 14px;
            padding: 4px 0 4px 10px;
            border: 0;
            border-left: 2px solid rgba(255, 255, 255, 0.18);
            border-radius: 0;
            background: transparent;
            box-shadow: none;
        }

        /* Пошук: іконка розкриває поле на всю ширину рядка (заміщає логотип і кнопки). */
        .site-header > .site-search {
            display: none;
        }

        .site-header.is-search-open > :not(.site-search) {
            display: none !important;
        }

        .site-header.is-search-open > .site-search {
            display: flex;
            align-items: center;
            gap: 4px;
            order: 0;
            flex: 1 1 auto;
            flex-basis: auto;
            width: auto;
            min-width: 0;
            margin: 0;
        }

        .site-search__close {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            width: 44px;
            height: 44px;
            padding: 0;
            border: none;
            border-radius: 10px;
            background: transparent;
            color: #ffffff;
            cursor: pointer;
        }

        .site-search__close svg {
            width: 22px;
            height: 22px;
        }

        .site-header .site-search__inner {
            flex: 1 1 auto;
            width: auto;
            min-width: 0;
            margin: 0;
        }

        .site-header .site-search__input {
            box-sizing: border-box;
            height: 44px;
            padding: 0 40px;
            font-size: 16px;   /* < 16px — iOS збільшує сторінку при фокусі */
        }

        .site-header .site-search__results {
            max-height: calc(100dvh - 80px - env(safe-area-inset-top, 0px));
        }

    }

    /* Телефони (≤ 768px): підвал у потоці документа. Низькі вікна ПК — компактний закріплений підвал (нижче). */
    @media (max-width: 768px) {
        /* Підвал у потоці документа, лише прокрутка сторінки. */
        body {
            display: flex;
            flex-direction: column;
            min-height: 100vh;
            min-height: 100dvh;
            padding-bottom: 0;
        }

        /* Auto-поля в колонковому flex вимикають розтягування — основні обгортки на всю ширину. */
        body > :is(.page, main, .mp-page, .rep, .main) {
            width: 100%;
            box-sizing: border-box;
        }

        .site-footer {
            position: static;
            z-index: auto;
            margin-top: auto;
            max-height: none;
            overflow: visible;
            padding: 10px max(12px, env(safe-area-inset-right, 0px)) calc(10px + env(safe-area-inset-bottom, 0px)) max(12px, env(safe-area-inset-left, 0px));
        }

        .site-footer__inner {
            flex-wrap: wrap;
            gap: 10px 8px;
        }

        .site-footer__links {
            flex-basis: 100%;
            justify-content: center;
            gap: 2px 14px;
        }

        .site-footer__links a {
            display: block;   /* інакше рядок li бере line-height body (≈ 26px) */
            padding: 1px 0;
            font-size: 13px;
            line-height: 1.35;
        }

        .site-footer__support,
        .site-footer__toggle {
            flex: 1 1 auto;
            box-sizing: border-box;
            height: 40px;
            padding: 0 10px;
            gap: 6px;
            justify-content: center;
            font-size: 0.82rem;
            white-space: nowrap;
        }

        .site-footer__toggle {
            display: inline-flex;
            align-items: center;
        }

        .site-footer__more {
            padding: 4px 0 12px;
        }

        .site-footer__newsletter {
            margin-bottom: 12px;
            padding-bottom: 12px;
        }

        .site-footer__disclaimer {
            margin-top: 12px;
            padding-top: 12px;
        }
    }

    @media (max-width: 768px) and (prefers-reduced-motion: reduce), (max-height: 800px) and (prefers-reduced-motion: reduce) {
        .site-header {
            transition: none;
        }

        .site-header .site-nav__link--cta.site-header__cta {
            animation: eli-cta-glow-sm 3.5s ease-in-out infinite;
        }

        @keyframes eli-cta-glow-sm {
            0%, 100% { box-shadow: 0 0 8px rgba(60, 170, 255, 0.6); }
            50% { box-shadow: 0 0 12px rgba(80, 200, 255, 0.9); }
        }
    }

    /* ≤ 408px: кнопка Елі — іконка + «Еля» (без «Спитати»): у рядку ще стрілка «назад»,
       лого й три іконки 44px. Усі кнопки лишаються 44px заввишки. */
    @media (max-width: 408px) {
        .site-header .site-nav__link--cta.site-header__cta::after {
            content: <?= '"' . addcslashes(t('nav_eli_tiny'), '"\\') . '"' ?>;
            margin-left: 5px;
        }

        /* У рядку ще глобус мови: іконки пошуку, «Поділитися» й меню — 40px завширшки (висота 44px), щоб «Еля» вміщалась. */
        .site-header .site-search-toggle,
        .site-header .site-nav__toggle,
        .site-header > .share-btn {
            width: 40px;
        }

        .site-header .site-nav__link--cta.site-header__cta {
            padding: 0 10px;
        }
    }

    /* ≤ 360px (320px): тісніше — проміжки 6px, поля 8px, стрілка 32px завширшки. */
    @media (max-width: 360px) {
        .site-header {
            gap: 6px;
            padding-left: max(8px, env(safe-area-inset-left, 0px));
            padding-right: max(8px, env(safe-area-inset-right, 0px));
        }

        .site-header > .site-back {
            width: 32px;
        }

        .site-header .site-nav__link--cta.site-header__cta {
            padding: 0 8px;
        }
    }

    /* ===== Телефони (≤ 768px): компактна шапка 48px замість 56px =====
       Значки менші на ~20–25 % (логотип 34→27, глобус і значки 22→17, стрілка 20→16, «Поділитися» 20→16,
       значок Елі 18→14), але зона натискання кожної кнопки — 40×40px. Кнопка Елі — завжди в рядку.
       Низьких вікон ПК (> 768px) це не стосується — там лишається рядок 56px. */
    @media (max-width: 768px) {
        :root {
            --hdr-h: calc(48px + env(safe-area-inset-top, 0px));
        }

        html {
            scroll-padding-top: 60px;
        }

        .site-header {
            height: calc(48px + env(safe-area-inset-top, 0px));
            gap: 6px;
            padding-left: max(8px, env(safe-area-inset-left, 0px));
            padding-right: max(8px, env(safe-area-inset-right, 0px));
        }

        .site-header > .site-back,
        .site-header > .share-btn,
        .site-header .site-nav__toggle,
        .site-header .site-search-toggle,
        .site-header > .site-lang .site-lang__toggle,
        .site-search__close {
            width: 40px;
            height: 40px;
            border-radius: 9px;
        }

        .site-header > .site-back svg,
        .site-header > .share-btn svg {
            width: 16px;
            height: 16px;
        }

        .site-header .site-nav__toggle svg,
        .site-header .site-search-toggle svg,
        .site-header > .site-lang .site-lang__globe,
        .site-search__close svg {
            width: 17px;
            height: 17px;
        }

        .site-header__brand {
            min-width: 27px;
        }

        .site-header .site-header__logo {
            width: 27px;
            min-width: 27px;
            height: 27px;
        }

        .site-header .site-nav__link--cta.site-header__cta {
            height: 40px;
            padding: 0 10px;
        }

        .site-header .site-nav__link--cta.site-header__cta > svg {
            width: 14px;
            height: 14px;
        }

        .site-header .site-nav__link--cta.site-header__cta::after {
            margin-left: 5px;
            font-size: 0.8rem;
        }

        .site-header .site-search__input {
            height: 40px;
        }

        .site-header .site-nav,
        .site-header .site-nav.is-open {
            max-height: calc(100dvh - 48px - env(safe-area-inset-top, 0px));
        }

        .site-header > .site-lang .site-lang__panel {
            max-height: calc(100dvh - 64px - env(safe-area-inset-top, 0px));
        }

        .site-header .site-search__results {
            max-height: calc(100dvh - 72px - env(safe-area-inset-top, 0px));
        }
    }
    /* ===== Безпечні відступи iPhone / iPad (застосунок з екрана «Додому») =====
       Поза вирізом env() = 0, тож звичайні екрани не змінюються. Вертикально — у висоті шапки вище;
       тут: висока шапка планшета й комп'ютера. Бокові відступи вмісту (телефон горизонтально) — рамка body
       в assets/css/safe-area.css; шапка й підвал у потоці документа лишаються на всю ширину. */
    @media (min-width: 769px) and (min-height: 801px) {
        .site-header {
            border-top: env(safe-area-inset-top, 0px) solid #00032c;
        }
    }

    body:not(.msg-body) > .site-header {
        margin-left: calc(0px - env(safe-area-inset-left, 0px));
        margin-right: calc(0px - env(safe-area-inset-right, 0px));
    }

    @media (max-width: 768px) {
        body:not(.msg-body) > .site-footer {
            margin-left: calc(0px - env(safe-area-inset-left, 0px));
            margin-right: calc(0px - env(safe-area-inset-right, 0px));
        }
    }

    /* Соцмережі (app/social.php): круглі кнопки-значки. На телефоні — у тому ж рядку, що «Підтримати» і «▲»,
       висотою 40 px, як ці кнопки, тож висота підвалу не зростає. */
    .site-footer__social {
        display: flex;
        gap: 8px;
        margin: 0;
        padding: 0;
        list-style: none;
    }

    .site-footer__social-link {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 36px;
        height: 36px;
        border-radius: 50%;
        border: 1px solid rgba(255, 255, 255, 0.3);
        color: rgba(255, 255, 255, 0.85);
        transition: color 0.15s ease, border-color 0.15s ease;
    }

    .site-footer__social-link:hover,
    .site-footer__social-link:focus-visible {
        color: #ffffff;
        border-color: #ffffff;
    }

    @media (max-width: 640px) {
        .site-footer__social {
            flex: 0 0 auto;
            gap: 6px;
        }

        .site-footer__social-link {
            width: 40px;
            height: 40px;
        }
    }

    /* ===== Бюджет висоти закріплених шапки й підвалу =====
       Висоти задає CSS (медіа-запити по висоті вікна), не JS: --hdr-h / --ftr-h — для розкладок
       «на всю висоту» (Повідомлення тощо). Повний вигляд (вікна вище 800px) — висоти змінні, тож
       беремо виміряні --header-h / --footer-h (їх пише скрипт нижче; він потрібен стрілці «назад»,
       кнопці «Додаток» і схованню підвалу при екранній клавіатурі). */
    :root {
        --hdr-h: var(--header-h, 151px);
        --ftr-h: var(--footer-h, 143px);
    }

    @media <?= $hdrMq ?> {
        :root {
            --hdr-h: calc(56px + env(safe-area-inset-top, 0px));
        }
    }

    @media (max-width: 768px) {
        :root {
            --ftr-h: 0px;   /* підвал у потоці документа */
        }
    }

    /* ===== Низькі вікна ПК (ширина > 768px, висота ≤ 800px) =====
       Шапка — той самий рядок 56px, що й на телефоні, але кнопка Елі — лише іконка (назва —
       у підказці title, її ставить скрипт), а меню — панель праворуч, а не на всю ширину.
       Підвал — один рядок 44px: посилання в рядок із горизонтальною прокруткою, соцмережі,
       «Підтримати проєкт» і «▲ Підписатись» (розсилка й дисклеймер розгортаються вгору). */
    @media (min-width: 769px) and (max-height: 800px) {
        :root {
            --ftr-h: calc(44px + env(safe-area-inset-bottom, 0px));
        }

        html {
            scroll-padding-top: 72px;
        }

        .site-header {
            padding-left: max(16px, env(safe-area-inset-left, 0px));
            padding-right: max(16px, env(safe-area-inset-right, 0px));
            gap: 10px;
        }

        .site-header .site-nav__link--cta.site-header__cta {
            flex: 0 0 auto;
            width: 44px;
            justify-content: center;
            padding: 0;
        }

        .site-header .site-nav__link--cta.site-header__cta::after {
            content: none;
        }

        .site-header .site-nav,
        .site-header .site-nav.is-open {
            left: auto;
            right: 12px;
            width: 320px;
            max-height: calc(100dvh - 56px - 44px - 16px - env(safe-area-inset-top, 0px) - env(safe-area-inset-bottom, 0px));
            border: 1px solid rgba(255, 255, 255, 0.14);
            border-radius: 0 0 14px 14px;
        }

        .site-header.is-search-open > .site-search {
            justify-content: center;
        }

        .site-header.is-search-open .site-search__inner {
            flex: 0 1 720px;
        }

        body {
            padding-bottom: calc(44px + env(safe-area-inset-bottom, 0px));
        }

        .site-footer {
            padding: 0 max(16px, env(safe-area-inset-right, 0px)) env(safe-area-inset-bottom, 0px) max(16px, env(safe-area-inset-left, 0px));
            max-height: calc(100dvh - 56px - env(safe-area-inset-top, 0px));
        }

        .site-footer__inner {
            max-width: none;
            height: 43px;   /* + 1px рамка зверху = 44px */
            flex-wrap: nowrap;
            gap: 12px;
        }

        /* Посилання — один рядок із прокруткою вбік (колесо миші теж гортає вбік — скрипт нижче);
           правий край м'яко згасає, щоб було видно, що є продовження. */
        .site-footer__links {
            flex: 1 1 auto;
            min-width: 0;
            flex-wrap: nowrap;
            gap: 18px;
            overflow-x: auto;
            overflow-y: hidden;
            scrollbar-width: none;
            white-space: nowrap;
            padding-right: 24px;
            -webkit-mask-image: linear-gradient(to right, #000 calc(100% - 32px), transparent);
            mask-image: linear-gradient(to right, #000 calc(100% - 32px), transparent);
        }

        .site-footer__links::-webkit-scrollbar {
            display: none;
        }

        .site-footer__links a {
            display: block;
            padding: 6px 0;
            font-size: 0.85rem;
            line-height: 1.2;
        }

        .site-footer__social {
            flex: 0 0 auto;
            gap: 6px;
        }

        .site-footer__social-link {
            width: 30px;
            height: 30px;
        }

        .site-footer__social-link svg {
            width: 16px;
            height: 16px;
        }

        .site-footer__support,
        .site-footer__toggle {
            flex: 0 0 auto;
            box-sizing: border-box;
            height: 32px;
            padding: 0 14px;
            font-size: 0.82rem;
            white-space: nowrap;
            box-shadow: none;
        }

        .site-footer__toggle {
            display: inline-flex;
            align-items: center;
        }

        .site-footer__more {
            padding: 10px 0 4px;
        }
    }
</style>

<footer class="site-footer" id="siteFooter">
    <div class="site-footer__more" id="siteFooterMore">
    <div class="site-footer__newsletter">
        <p class="newsletter-form__title"><?= htmlspecialchars(t('newsletter_title'), ENT_QUOTES) ?></p>
        <form class="newsletter-form" id="newsletterForm" novalidate>
            <input class="newsletter-form__input" type="email" id="newsletterEmail" name="email"
                   placeholder="<?= htmlspecialchars(t('newsletter_placeholder'), ENT_QUOTES) ?>" required>
            <button class="newsletter-form__submit" type="submit"><?= htmlspecialchars(t('newsletter_submit'), ENT_QUOTES) ?></button>
            <span class="newsletter-form__message" id="newsletterMessage" role="status" hidden></span>
        </form>
    </div>
    <p class="site-footer__disclaimer"><?= htmlspecialchars(t('footer_disclaimer'), ENT_QUOTES) ?></p>
    </div>

    <div class="site-footer__inner">
        <ul class="site-footer__links">
            <li><a href="blog.php"><?= htmlspecialchars(t('footer_blog'), ENT_QUOTES) ?></a></li>
            <?php if (mp_public_nav_visible()): ?>
            <li><a href="marketplace.php"><?= htmlspecialchars(t('footer_marketplace'), ENT_QUOTES) ?></a></li>
            <li><a href="marketplace-rules.php"><?= htmlspecialchars(mpl_tr('rules_link'), ENT_QUOTES) ?></a></li>
            <?php endif; ?>
            <li><a href="about.php"><?= htmlspecialchars(t('footer_about'), ENT_QUOTES) ?></a></li>
            <li><a href="contacts.php"><?= htmlspecialchars(t('footer_contacts'), ENT_QUOTES) ?></a></li>
            <li><a href="terms.php"><?= htmlspecialchars(t('footer_terms'), ENT_QUOTES) ?></a></li>
            <li><a href="privacy.php"><?= htmlspecialchars(t('footer_privacy'), ENT_QUOTES) ?></a></li>
            <?php if (ais_is_public()): ?>
            <li><a href="ai-statement.php"><?= htmlspecialchars(t('ais_title'), ENT_QUOTES) ?></a></li>
            <?php endif; ?>
            <li><a href="privacy.php#cookies" class="cc-settings-link" data-cc-open><?= htmlspecialchars(t('cc_settings'), ENT_QUOTES) ?></a></li>
            <li><a href="advertise.php"><?= htmlspecialchars(t('footer_advertise'), ENT_QUOTES) ?></a></li>
            <li><a href="promo-rules.php"><?= htmlspecialchars(t('footer_promo_rules'), ENT_QUOTES) ?></a></li>
        </ul>

        <?php if (!function_exists('social_footer_html')) { require_once __DIR__ . '/social.php'; } ?>
        <?= social_footer_html() /* соцмережі з config/social.php; порожні посилання приховано */ ?>

        <a class="site-footer__support" href="/donate.php">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/></svg>
            <?= htmlspecialchars(t('footer_support'), ENT_QUOTES) ?>
        </a>

        <button type="button" class="site-footer__toggle" id="siteFooterToggle" aria-expanded="false" aria-controls="siteFooterMore">▲ <?= htmlspecialchars(t('newsletter_submit'), ENT_QUOTES) ?></button>
    </div>
</footer>

<a class="site-back" id="siteBack" href="index.php" aria-label="<?= htmlspecialchars(t('back_button'), ENT_QUOTES) ?>" title="<?= htmlspecialchars(t('back_button'), ENT_QUOTES) ?>">
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5"/><path d="M12 19l-7-7 7-7"/></svg>
</a>

<script>
    /* Стрілка «назад»: якщо є історія цієї вкладки з нашого ж домену —
       history.back() (повертає туди, звідки прийшли), інакше звичайний
       перехід на головну (href). На головній без такої історії ховаємо. */
    (function () {
        var back = document.getElementById('siteBack');
        if (!back) {
            return;
        }
        var canGoBack = false;
        try {
            canGoBack = !!document.referrer
                && new URL(document.referrer).origin === window.location.origin
                && window.history.length > 1;
        } catch (e) {
            canGoBack = false;
        }
        var path = window.location.pathname;
        if (!canGoBack && (path === '/' || path === '/index.php')) {
            back.hidden = true;
            return;
        }
        var header = document.querySelector('.site-header');
        if (header) {
            header.insertBefore(back, header.firstChild);
        }
        back.addEventListener('click', function (event) {
            if (canGoBack) {
                event.preventDefault();
                window.history.back();
            }
        });
    })();
</script>

<script>
    /* Закріплений підвал: висоту смуги пишемо в --footer-h (відступ body,
       позиція плаваючих кнопок); кнопка розгортає панель розсилки. */
    (function () {
        var footer = document.getElementById('siteFooter');
        if (!footer) {
            return;
        }
        var toggle = document.getElementById('siteFooterToggle');
        function sync() {
            // На мобільному (≤ 768px) підвал у потоці документа — відступ під нього не потрібен.
            var fixed = window.getComputedStyle(footer).position === 'fixed';
            document.documentElement.style.setProperty('--footer-h', (fixed ? footer.offsetHeight : 0) + 'px');
        }
        if (toggle) {
            toggle.addEventListener('click', function () {
                var open = footer.classList.toggle('is-expanded');
                toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
                sync();
            });
        }
        sync();
        window.addEventListener('load', sync);
        window.addEventListener('resize', sync);
        if (window.ResizeObserver) {
            new ResizeObserver(sync).observe(footer);
        }
    })();

    /* Екранна клавіатура на сенсорних пристроях: фокус у полі вводу (не в
       самому підвалі) → підвал ховається, щоб не підніматися над клавіатурою. */
    (function () {
        var footer = document.getElementById('siteFooter');
        if (!footer || !window.matchMedia || !window.matchMedia('(pointer: coarse)').matches) {
            return;
        }
        var TYPING = 'input:not([type=checkbox]):not([type=radio]):not([type=button]):not([type=submit]):not([type=reset]):not([type=file]):not([type=range]):not([type=color]),textarea,select,[contenteditable="true"]';
        function typing(el) {
            // Лише закріплений підвал (не мобільний у потоці документа) піднімається над клавіатурою.
            return el && el.matches && el.matches(TYPING) && !footer.contains(el)
                && window.getComputedStyle(footer).position === 'fixed';
        }
        document.addEventListener('focusin', function (e) {
            if (typing(e.target)) {
                footer.classList.add('is-kb-hidden');
            }
        });
        document.addEventListener('focusout', function () {
            window.setTimeout(function () {
                if (!typing(document.activeElement)) {
                    footer.classList.remove('is-kb-hidden');
                }
            }, 50);
        });
    })();

    /* Висота закріпленої шапки → --header-h (top для закріплених стрілок «назад»). */
    (function () {
        var header = document.querySelector('.site-header');
        if (!header) {
            return;
        }
        function sync() {
            document.documentElement.style.setProperty('--header-h', header.offsetHeight + 'px');
        }
        sync();
        window.addEventListener('load', sync);
        window.addEventListener('resize', sync);
        if (window.ResizeObserver) {
            new ResizeObserver(sync).observe(header);
        }
    })();
</script>

<script>
    (function () {
        var toggle = document.querySelector('.site-nav__toggle');
        var nav = document.getElementById('siteNav');
        if (!toggle || !nav) {
            return;
        }
        var header = toggle.closest('.site-header');
        function setOpen(open, restoreFocus) {
            nav.classList.toggle('is-open', open);
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (header) {
                header.classList.toggle('is-menu-open', open);
            }
            if (!open && restoreFocus) {
                toggle.focus();
            }
        }
        toggle.addEventListener('click', function () {
            if (window.closeSiteSearch) {
                window.closeSiteSearch(false);
            }
            setOpen(!nav.classList.contains('is-open'), false);
        });
        // Esc і дотик поза меню — закрити (на десктопі #siteNav завжди видно, клас лише прибирається).
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && nav.classList.contains('is-open')) {
                setOpen(false, nav.contains(document.activeElement) || document.activeElement === toggle);
            }
        });
        document.addEventListener('click', function (e) {
            if (nav.classList.contains('is-open') && !nav.contains(e.target) && !toggle.contains(e.target)) {
                setOpen(false, false);
            }
        });
        window.closeSiteMenu = function () {
            setOpen(false, false);
        };
    })();
</script>

<?php /* ===== Пошук у шапці: довге поле на 2-му рядку + живі підказки ===== */ ?>
<script>
    window.SEARCH_I18N = {
        placeholder: <?= json_encode(t('search_placeholder'), JSON_UNESCAPED_UNICODE) ?>,
        clearAria: <?= json_encode(t('search_clear_aria'), JSON_UNESCAPED_UNICODE) ?>,
        noResults: <?= json_encode(t('search_no_results'), JSON_UNESCAPED_UNICODE) ?>,
        noResultsHint: <?= json_encode(t('search_no_results_hint'), JSON_UNESCAPED_UNICODE) ?>,
        askEli: <?= json_encode(t('search_ask_eli_link'), JSON_UNESCAPED_UNICODE) ?>,
        viewAll: <?= json_encode(t('search_view_all'), JSON_UNESCAPED_UNICODE) ?>
    };
</script>
<script src="/assets/js/site-search.js?v=<?= (int) @filemtime(__DIR__ . '/../public/assets/js/site-search.js') ?>"></script>
<script>
    /* Компактна шапка (≤ 768px або висота вікна ≤ 800px): іконка пошуку розкриває наявне поле .site-search на всю
       ширину рядка шапки (клас .is-search-open), стрілка або Esc — закривають. Логіка пошуку
       (site-search.js) не змінюється. На десктопі обидві кнопки сховані CSS. */
    (function () {
        var header = document.querySelector('.site-header');
        var wrap = header && header.querySelector('.site-search');
        if (!wrap) {
            return;
        }
        var input = wrap.querySelector('.site-search__input');
        var SVG = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">';
        wrap.id = wrap.id || 'siteSearch';

        var openBtn = document.createElement('button');
        openBtn.type = 'button';
        openBtn.className = 'site-search-toggle';
        openBtn.setAttribute('aria-label', <?= json_encode(t('search_open_aria'), JSON_UNESCAPED_UNICODE) ?>);
        openBtn.setAttribute('aria-expanded', 'false');
        openBtn.setAttribute('aria-controls', wrap.id);
        openBtn.innerHTML = SVG + '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>';
        header.insertBefore(openBtn, header.querySelector('.site-nav__toggle'));

        var closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.className = 'site-search__close';
        closeBtn.setAttribute('aria-label', <?= json_encode(t('search_close_aria'), JSON_UNESCAPED_UNICODE) ?>);
        closeBtn.innerHTML = SVG + '<path d="M19 12H5"/><path d="M12 19l-7-7 7-7"/></svg>';
        wrap.insertBefore(closeBtn, wrap.firstChild);

        function close(restoreFocus) {
            if (!header.classList.contains('is-search-open')) {
                return;
            }
            header.classList.remove('is-search-open');
            openBtn.setAttribute('aria-expanded', 'false');
            if (restoreFocus) {
                openBtn.focus();
            }
        }
        window.closeSiteSearch = close;

        openBtn.addEventListener('click', function () {
            if (window.closeSiteMenu) {
                window.closeSiteMenu();
            }
            header.classList.add('is-search-open');
            header.classList.remove('is-scrolled-away');
            openBtn.setAttribute('aria-expanded', 'true');
            if (input) {
                input.focus();
            }
        });
        closeBtn.addEventListener('click', function () {
            close(true);
        });
        // Esc: у непорожньому полі перше натискання очищає його (site-search.js), наступне — закриває.
        input.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                e.wasNonEmpty = input.value !== '';
            }
        }, true);
        wrap.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && !e.wasNonEmpty) {
                close(true);
            }
        });
        // Перехід на повну шапку (широке й високе вікно) — поле знову звичайним рядком.
        if (window.matchMedia) {
            var mq = window.matchMedia(<?= json_encode($hdrMq) ?>);
            if (mq.addEventListener) {
                mq.addEventListener('change', function () {
                    if (!mq.matches) {
                        close(false);
                    }
                });
            }
        }
    })();

    /* Мобільна шапка ховається при прокрутці вниз і з'являється при прокрутці вгору
       (CSS: .is-scrolled-away → translateY(-100%), 200 мс; без анімації при reduced-motion).
       Не ховається біля верху сторінки, з відкритим меню чи пошуком і коли фокус у шапці. */
    (function () {
        var header = document.querySelector('.site-header');
        if (!header || !window.matchMedia) {
            return;
        }
        var mq = window.matchMedia('(max-width: 768px)');
        var TOP_ZONE = 80;
        var DELTA = 6;
        var lastY = window.scrollY || 0;
        var ticking = false;

        // Фокус з клавіатури (:focus-visible) тримає шапку; фокус після дотику до кнопки — ні.
        function keyboardFocusInside() {
            try {
                return !!header.querySelector(':focus-visible');
            } catch (e) {
                return false;
            }
        }
        function pinned() {
            return header.classList.contains('is-menu-open')
                || header.classList.contains('is-search-open')
                || keyboardFocusInside();
        }
        function update() {
            ticking = false;
            var y = window.scrollY || 0;
            if (!mq.matches || y < TOP_ZONE || pinned()) {
                header.classList.remove('is-scrolled-away');
            } else if (y > lastY + DELTA) {
                header.classList.add('is-scrolled-away');
            } else if (y < lastY - DELTA) {
                header.classList.remove('is-scrolled-away');
            } else {
                return;   // дрібний рух — точку відліку не зсуваємо
            }
            lastY = y;
        }
        window.addEventListener('scroll', function () {
            if (!ticking) {
                ticking = true;
                window.requestAnimationFrame(update);
            }
        }, { passive: true });
        header.addEventListener('focusin', function () {
            if (keyboardFocusInside()) {
                header.classList.remove('is-scrolled-away');
            }
        });
    })();
</script>

<script>
    /* Компактна шапка на ПК: кнопка Елі — лише іконка, тож назва — у підказці (title).
       Компактний підвал: посилання в один рядок — вертикальне колесо миші гортає їх вбік. */
    (function () {
        var cta = document.querySelector('.site-header .site-header__cta');
        if (cta && !cta.title) {
            cta.title = cta.textContent.replace(/\s+/g, ' ').trim();
        }
        var links = document.querySelector('.site-footer__links');
        if (!links) {
            return;
        }
        links.addEventListener('wheel', function (e) {
            if (links.scrollWidth <= links.clientWidth || Math.abs(e.deltaX) > Math.abs(e.deltaY)) {
                return;
            }
            links.scrollLeft += e.deltaY;
            e.preventDefault();
        }, { passive: false });
    })();
</script>

<?php /* ===== Перемикач мови UA/EN: спільний компонент app/lang-switch.php (розмітка + lang-switch.js) =====
   Розмітку дає PHP у <template>, скрипт нижче ставить її в шапку (перед «Викликати Асистента»); на телефоні —
   іконка глобуса в тому ж рядку шапки. Перемикання — та сама адреса з ?lang=xx, без перенаправлень. */ ?>
<style>
    .site-lang-bar { display: flex; justify-content: flex-end; align-items: center; gap: 8px; padding: 8px 16px; background: #00032c; }
</style>
<template id="siteLangTpl"><?= lang_switch_html() ?></template>
<?php lang_switch_assets(); ?>
<script>
    (function () {
        var tpl = document.getElementById('siteLangTpl');
        var header = document.querySelector('.site-header');
        if (!tpl || document.querySelector('[data-lang-switch]')) {
            return;
        }
        var box = tpl.content.firstElementChild.cloneNode(true);
        if (!header) {
            // Сторінка без спільної шапки (службові звіти адміністратора): окремий рядок угорі сторінки.
            var bar = document.createElement('div');
            bar.className = 'site-lang-bar';
            bar.appendChild(box);
            document.body.insertBefore(bar, document.body.firstChild);
            return;
        }
        var cta = header.querySelector('.site-header__cta');
        if (cta && cta.parentNode === header) {
            header.insertBefore(box, cta);
        } else {
            header.appendChild(box);
        }

    })();
</script>

<?php /* ===== Кнопка «Поділитися»: одна на всі сторінки, поруч із «Викликати Асистента» ===== */ ?>
<script>
    window.SHARE_I18N = {
        button: <?= json_encode(t('share_button'), JSON_UNESCAPED_UNICODE) ?>,
        copyLink: <?= json_encode(t('share_copy_link'), JSON_UNESCAPED_UNICODE) ?>,
        copied: <?= json_encode(t('share_copied'), JSON_UNESCAPED_UNICODE) ?>,
        email: <?= json_encode(t('share_email'), JSON_UNESCAPED_UNICODE) ?>,
        productText: <?= json_encode(t('share_product_text'), JSON_UNESCAPED_UNICODE) ?>
    };
</script>
<script src="/assets/js/share-button.js?v=<?= (int) @filemtime(__DIR__ . '/../public/assets/js/share-button.js') ?>"></script>

<?php /* ===== Кнопка «Назад» на картці продукту: розмітку дає app/back-button.php ===== */ ?>
<script src="/assets/js/back-button.js"></script>

<?php /* ===== Форма підписки на розсилку: розмітка вище, у цьому ж файлі ===== */ ?>
<script>
    window.NEWSLETTER_I18N = {
        success: <?= json_encode(t('newsletter_success'), JSON_UNESCAPED_UNICODE) ?>,
        already: <?= json_encode(t('newsletter_already'), JSON_UNESCAPED_UNICODE) ?>,
        invalid: <?= json_encode(t('newsletter_error_invalid'), JSON_UNESCAPED_UNICODE) ?>,
        error: <?= json_encode(t('newsletter_error_generic'), JSON_UNESCAPED_UNICODE) ?>
    };
</script>
<script src="/assets/js/newsletter-form.js" defer></script>

<script>
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', function () {
            navigator.serviceWorker.register('/sw.js').catch(function () {});
        });
    }
</script>

<script>
    window.PWA_I18N = {
        button: <?= json_encode(t('pwa_app_button'), JSON_UNESCAPED_UNICODE) ?>,
        aria: <?= json_encode(t('pwa_app_aria'), JSON_UNESCAPED_UNICODE) ?>,
        iosHint: <?= json_encode(t('pwa_ios_hint'), JSON_UNESCAPED_UNICODE) ?>,
        menuLabel: <?= json_encode(t('pwa_menu_label'), JSON_UNESCAPED_UNICODE) ?>,
        otherHint: <?= json_encode(t('pwa_other_hint'), JSON_UNESCAPED_UNICODE) ?>,
        iosOk: <?= json_encode(t('pwa_ios_ok'), JSON_UNESCAPED_UNICODE) ?>,
        close: <?= json_encode(t('pwa_close'), JSON_UNESCAPED_UNICODE) ?>
    };
</script>
<?php /* ?v=mtime — щоб браузери не тримали в кеші стару версію з автобанером. */ ?>
<script src="/assets/js/pwa-install.js?v=<?= (int) @filemtime(__DIR__ . '/../public/assets/js/pwa-install.js') ?>" defer></script>

<?php /* ===== «Моя добірка»: іконка-лапка, кнопка «зберегти», пункт меню ===== */ ?>
<?= paw_icon_sprite() ?>
<script>
    window.AI_LAB_AUTH = <?= auth_check() ? 'true' : 'false' ?>;
    window.SAVED_I18N = {
        save: <?= json_encode(t('saved_btn_save'), JSON_UNESCAPED_UNICODE) ?>,
        unsave: <?= json_encode(t('saved_btn_unsave'), JSON_UNESCAPED_UNICODE) ?>,
        hintGuest: <?= json_encode(t('saved_hint_guest'), JSON_UNESCAPED_UNICODE) ?>,
        loginUrl: 'login.php',
        error: <?= json_encode(t('saved_error'), JSON_UNESCAPED_UNICODE) ?>
    };
</script>
<script src="/assets/js/saved-products.js" defer></script>

<?php if (auth_check()): ?>
<script>
    /* Пункт меню «Моя добірка» — лише для залогінених; вставляємо в кожну
       шапку сайту, щоб не дублювати розмітку в десятках сторінок. */
    (function () {
        var nav = document.getElementById('siteNav');
        if (!nav || nav.querySelector('[data-nav-saved]')) {
            return;
        }
        var a = document.createElement('a');
        a.className = 'site-nav__link';
        a.href = 'saved.php';
        a.setAttribute('data-nav-saved', '');
        a.textContent = <?= json_encode(t('nav_saved'), JSON_UNESCAPED_UNICODE) ?>;
        if (/(^|\/)saved\.php(\?|$)/.test(window.location.pathname + window.location.search)) {
            a.setAttribute('aria-current', 'page');
        }
        nav.appendChild(a);
    })();
</script>
<?php endif; ?>
<?php
// Реклама спливаючим вікном: лише правила й скрипт (вікно показує JS, не сервер) — app/ad-popup.php.
require_once __DIR__ . '/ad-popup.php';
require_once __DIR__ . '/cookie-consent.php';
echo cookie_consent_html();   // банер cookie: до реклами, бо ad-popup.js читає window.alhConsent
echo promo_quiet_html(translation_pdo());   // body[data-promo-suppress] — тиша на сторінках входу й після нього
echo ad_popup_bootstrap(translation_pdo());
// Підтвердження перегляду справжнім браузером — app/analytics.php.
if (function_exists('analytics_seen_html')) {
    echo analytics_seen_html();
}
