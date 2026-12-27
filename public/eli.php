<?php

declare(strict_types=1);

/**
 * AI LAB HUB — чат з AI-асистенткою Елею (Елеонора).
 *
 * Чат-інтерфейс + відео-сценарій Елі (привітання -> друкування ->
 * відповідь). Повідомлення користувача йде на public/api-eli-chat.php,
 * який викликає Claude API і повертає текст відповіді та підібрані
 * продукти каталогу; фронтенд малює їх картками (за кроками, якщо їх кілька).
 *
 * Однаковий сценарій для всіх розмірів екрана: одне велике відео Елі
 * (#eliStage) — спершу привітання (грає раз, застигає на кадрі, видиме
 * разом із текстом привітання й полем вводу), потім «друкує» (грає раз
 * при кожному повідомленні користувача і зникає ПОВНІСТЮ, щойно
 * зʼявляється текстова відповідь). Текстові відповіді та картки
 * продуктів — без відео/аватарок поруч. Десктоп: відео — великий блок
 * у колонці чату (не на весь екран); мобільний (< 768px): майже на
 * весь екран.
 */

require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/translations.php';
require_once __DIR__ . '/../app/ai-statement.php';

// Підказка під полем вводу: хто обробляє запити (активний провайдер Елі) і посилання на «Як ми використовуємо АІ»
// лише коли та сторінка публічна (без маркерів [ПІДТВЕРДИТИ]).
$eliAiCfgPath = __DIR__ . '/../config/ai-assistant.php';
$eliProvider = strtolower(trim((string) ((is_file($eliAiCfgPath) ? (array) (require $eliAiCfgPath) : [])['provider'] ?? 'gemini')));
$eliPrivacyHint = t($eliProvider === 'claude' ? 'eli_privacy_hint_claude' : 'eli_privacy_hint');
$eliPrivacyLink = ais_is_public();

?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars(current_lang(), ENT_QUOTES) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?= htmlspecialchars(t('title_eli'), ENT_QUOTES) ?></title>
    <style>
        *,
        *::before,
        *::after {
            box-sizing: border-box;
        }

        :root {
            --bg-start: #00032c;
            --bg-end: #2116ad;
            --card-bg: rgba(255, 255, 255, 0.05);
            --card-border: rgba(255, 255, 255, 0.14);
            --text-muted: rgba(255, 255, 255, 0.75);
            --accent: #5b8cff;
        }

        html,
        body {
            margin: 0;
            padding: 0;
        }

        body {
            min-height: 100vh;
            font-family: "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            color: #ffffff;
            background: linear-gradient(160deg, var(--bg-start) 0%, var(--bg-end) 100%);
            background-attachment: fixed;
            line-height: 1.6;
        }

        .site-header {
            display: flex;
            align-items: center;
            padding: 20px 32px;
        }

        .site-header__brand {
            display: flex;
            align-items: center;
            gap: 12px;
            text-decoration: none;
            color: #ffffff;
        }

        .site-header__logo {
            height: 42px;
            width: auto;
            display: block;
            border-radius: 10px;
        }

        .site-nav {
            margin-left: auto;
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .site-nav__link {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 9px 16px;
            border-radius: 999px;
            font-size: 0.9rem;
            font-weight: 600;
            text-decoration: none;
            color: var(--text-muted);
            transition: color 0.15s ease, background 0.15s ease;
        }

        .site-nav__link:hover {
            color: #ffffff;
            background: rgba(255, 255, 255, 0.08);
        }

        /* Заклик до дії — виділений пункт меню «Викликати Асистента» */
        .site-nav__link--cta {
            color: #00032c;
            background: linear-gradient(135deg, #5b8cff, #a5c0ff);
            box-shadow: 0 6px 18px rgba(91, 140, 255, 0.4);
        }

        .site-nav__link--cta:hover {
            color: #00032c;
            background: linear-gradient(135deg, #6f9bff, #b8ceff);
        }

        .site-nav__link--cta svg {
            width: 16px;
            height: 16px;
        }

        .page {
            max-width: 760px;
            margin: 0 auto;
            padding: 24px 24px 40px;
        }

        /* Заголовок */
        .chat-head {
            margin-bottom: 28px;
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
        }

        .chat-head__title {
            margin: 0 0 6px;
            font-size: clamp(1.6rem, 4.5vw, 2.2rem);
            font-weight: 800;
            letter-spacing: 0.02em;
        }

        .chat-head__subtitle {
            margin: 0;
            font-size: 1rem;
            color: var(--text-muted);
        }

        .chat-head__reset {
            flex-shrink: 0;
            padding: 9px 16px;
            border-radius: 999px;
            border: 1px solid rgba(255, 255, 255, 0.3);
            background: transparent;
            color: #ffffff;
            font-size: 0.85rem;
            font-weight: 600;
            font-family: inherit;
            cursor: pointer;
            transition: background 0.15s ease, border-color 0.15s ease;
        }

        .chat-head__reset:hover {
            background: rgba(255, 255, 255, 0.1);
            border-color: rgba(255, 255, 255, 0.5);
        }

        /* Область чату */
        .chat {
            display: flex;
            flex-direction: column;
            gap: 20px;
            padding: 24px;
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 20px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3);
        }

        .msg {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            max-width: 86%;
        }

        .msg--eli {
            align-self: flex-start;
        }

        .msg--user {
            align-self: flex-end;
            flex-direction: row-reverse;
        }

        .msg__bubble {
            padding: 14px 18px;
            border-radius: 16px;
            font-size: 0.98rem;
        }

        .msg--eli .msg__bubble {
            background: rgba(255, 255, 255, 0.08);
            border: 1px solid var(--card-border);
            border-bottom-left-radius: 4px;
        }

        .msg--user .msg__bubble {
            background: var(--accent);
            color: #ffffff;
            border-bottom-right-radius: 4px;
        }

        /* Міні-картка продукту в повідомленні */
        .rec-card {
            margin-top: 14px;
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 14px;
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid var(--card-border);
            border-radius: 12px;
        }

        .rec-card__logo {
            width: 42px;
            height: 42px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.95rem;
            font-weight: 800;
            letter-spacing: 0.02em;
            background: linear-gradient(135deg, #2116ad, #5b8cff);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.3);
            flex-shrink: 0;
            overflow: hidden;
        }

        /* Коли в лого справжнє зображення продукту — світла підкладка
           замість градієнта, щоб темні логотипи читалися. */
        .rec-card__logo--img {
            background: rgba(255, 255, 255, 0.92);
        }

        .rec-card__logo-img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            display: block;
        }

        .rec-card__name {
            flex: 1;
            min-width: 0;
            font-size: 1rem;
            font-weight: 700;
            overflow-wrap: anywhere;
        }

        /* Лапка (saved-products.js) — перед «Докладніше», у потоці рядка, без накладання. */
        .rec-card .save-btn {
            order: 3;
        }

        .rec-card__btn {
            order: 4;
        }

        /* Вузькі екрани: перший рядок — логотип, назва, лапка; «Докладніше» — окремим рядком під назвою.
           На ширших екранах картка не вужча за 320px (.rec-step__cards .rec-card), тож місця вистачає в один рядок. */
        @media (max-width: 520px) {
            .rec-card {
                flex-wrap: wrap;
                row-gap: 10px;
            }

            .rec-card__name {
                flex: 1 1 calc(100% - 104px); /* 42px логотип + 34px лапка + 2 × 14px проміжки */
            }

            .rec-card__btn {
                margin-left: 56px; /* під назвою: логотип 42px + проміжок 14px */
            }
        }


        .rec-card__btn {
            display: inline-block;
            padding: 8px 16px;
            border-radius: 999px;
            font-size: 0.85rem;
            font-weight: 600;
            text-decoration: none;
            color: #00032c;
            background: #ffffff;
            white-space: nowrap;
            transition: background 0.15s ease;
        }

        .rec-card__btn:hover {
            background: rgba(255, 255, 255, 0.88);
        }

        /* Багатокрокова відповідь: підзаголовок кроку + рядок міні-карток */
        .rec-steps {
            margin-top: 14px;
            display: flex;
            flex-direction: column;
            gap: 16px;
        }

        .rec-step__title {
            margin-bottom: 8px;
            font-size: 0.82rem;
            font-weight: 700;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            color: var(--text-muted);
        }

        .rec-step__cards {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }

        /* Запасний режим без збігів: посилання на популярні підкатегорії */
        .rec-links {
            margin-top: 14px;
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }

        .rec-links .rec-step__title {
            flex-basis: 100%;
            margin-bottom: 0;
        }

        .rec-links__item {
            display: inline-block;
            max-width: 100%;
            padding: 6px 14px;
            border-radius: 999px;
            border: 1px solid rgba(255, 255, 255, 0.35);
            color: #dfe6ff;
            font-size: 0.88rem;
            text-decoration: none;
            overflow-wrap: anywhere;
            transition: background 0.15s ease, color 0.15s ease;
        }

        .rec-links__item:hover,
        .rec-links__item:focus-visible {
            background: rgba(255, 255, 255, 0.14);
            color: #ffffff;
        }

        /* Картка всередині кроку: компактна, кілька можуть іти в ряд */
        .rec-step__cards .rec-card {
            margin-top: 0;
            flex: 1 1 320px; /* не вужче за 320px, доки є місце: інакше назва стискалась до нуля */
            min-width: 0;
        }

        /* Індикатор очікування відповіді Елі («обмірковує…» + анімовані крапки) */
        .eli-thinking {
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .eli-thinking__dots {
            display: inline-flex;
            gap: 4px;
        }

        .eli-thinking__dots span {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: currentColor;
            opacity: 0.3;
            animation: eli-thinking-bounce 1.2s infinite ease-in-out;
        }

        .eli-thinking__dots span:nth-child(2) {
            animation-delay: 0.2s;
        }

        .eli-thinking__dots span:nth-child(3) {
            animation-delay: 0.4s;
        }

        @keyframes eli-thinking-bounce {

            0%,
            80%,
            100% {
                opacity: 0.3;
                transform: translateY(0);
            }

            40% {
                opacity: 1;
                transform: translateY(-3px);
            }
        }

        /* Поле вводу */
        .composer {
            margin-top: 20px;
            display: flex;
            flex-wrap: wrap;
            gap: 8px 12px;
        }

        /* Підказка під полем: один рядок дрібним шрифтом; текст обрізається «…», посилання лишається видимим. */
        .composer__hint {
            flex: 0 0 100%;
            display: flex;
            gap: 6px;
            min-width: 0;
            margin: 0;
            padding: 0 18px;
            font-size: 0.75rem;
            line-height: 1.4;
            color: var(--text-muted);
            white-space: nowrap;
        }

        .composer__hint-text {
            min-width: 0;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .composer__hint a {
            flex-shrink: 0;
            color: #ffffff;
            text-decoration: underline;
            text-underline-offset: 2px;
        }

        .composer__input {
            flex: 1;
            padding: 14px 18px;
            border-radius: 999px;
            border: 1px solid rgba(255, 255, 255, 0.3);
            background: rgba(255, 255, 255, 0.08);
            color: #ffffff;
            font-size: 1rem;
            font-family: inherit;
        }

        .composer__input::placeholder {
            color: rgba(255, 255, 255, 0.5);
        }

        .composer__input:focus {
            outline: none;
            border-color: var(--accent);
            background: rgba(255, 255, 255, 0.12);
        }

        .composer__btn {
            padding: 14px 26px;
            border-radius: 999px;
            border: none;
            background: #ffffff;
            color: #00032c;
            font-size: 1rem;
            font-weight: 600;
            font-family: inherit;
            cursor: pointer;
            transition: background 0.15s ease;
        }

        .composer__btn:hover {
            background: rgba(255, 255, 255, 0.88);
        }

        /* Велике відео Елі (привітання / «друкує») — один блок для всіх
           екранів. Десктоп: великий блок у колонці чату (не на весь
           екран). Мобільний (< 768px): майже на весь екран — див.
           медіа-запит нижче. Видимістю та зміною ролика керує JS. */
        .eli-stage {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            height: 360px;
            margin-bottom: 24px;
            background: var(--bg-start);
            border: 1px solid var(--card-border);
            border-radius: 20px;
            overflow: hidden;
        }

        .eli-stage[hidden] {
            display: none;
        }

        .eli-stage__video {
            width: 100%;
            height: 100%;
            object-fit: contain;
            display: block;
        }

        @media (max-width: 600px) {
            .site-header {
                justify-content: center;
                padding: 16px;
                flex-wrap: wrap;
                gap: 12px;
            }

            .msg {
                max-width: 94%;
            }

            .composer__btn {
                padding: 14px 18px;
            }
        }

        /* --- Мобільний режим Елі (< 768px) --------------------------------
           Велике відео Елі майже на весь екран; текст і картки — у чаті під
           ним; поле вводу — знизу. Поки грає «друкує» — видно лише відео. */
        @media (max-width: 768px) {
            body {
                display: flex;
                flex-direction: column;
                min-height: 100dvh;
            }

            .site-header {
                flex: 0 0 auto;
            }

            /* margin: 0 (а не базове 0 auto): у колонковому flex-body
               auto-поля вимикають розтягування, і .page брала ширину
               вмісту (поле вводу + кнопка ≈ 369px) → горизонтальний скрол
               на 320–360px. */
            .page {
                flex: 1 1 auto;
                min-height: 0;
                max-width: none;
                width: 100%;
                margin: 0;
                padding: 0;
                display: flex;
                flex-direction: column;
                overflow: hidden;
            }

            .chat-head {
                display: none;
            }

            .chat {
                flex: 1 1 auto;
                min-height: 0;
                overflow-y: auto;
                padding: 14px 16px;
                background: transparent;
                border: none;
                border-radius: 0;
                box-shadow: none;
            }

            .composer {
                flex: 0 0 auto;
                margin-top: 0;
                padding: 12px 16px;
                gap: 8px;
                background: var(--bg-end);
                border-top: 1px solid var(--card-border);
            }

            /* Поле вводу стискається, кнопка «Надіслати» — ні: обидва завжди
               в межах ширини екрана (без min-width: 0 input має власну
               мінімальну ширину й виштовхує кнопку за край на ~320px). */
            .composer__input {
                min-width: 0;
            }

            /* Один рядок цілком від 375 px (iPhone SE/mini і ширші): 10 px і поле «залазить» у відступ панелі;
               вужчі екрани — текст обрізається «…», «Докладніше» лишається видимим. */
            .composer__hint {
                padding: 0;
                margin: 0 -6px;
                font-size: 0.625rem;
            }

            /* Більша зона натискання посилання без зміни висоти рядка. */
            .composer__hint a {
                padding: 12px 0;
                margin: -12px 0;
            }

            .composer__btn {
                flex-shrink: 0;
            }

            /* Велике відео Елі: займає більшість висоти екрана. */
            .eli-stage {
                height: auto;
                flex: 1 1 auto;
                min-height: 0;
                margin-bottom: 0;
                border: none;
                border-radius: 0;
            }

            /* Поки видно велике відео — чат стискається до смужки під ним
               (там лишається текст привітання). */
            .eli-stage:not([hidden]) ~ .chat {
                flex: 0 0 auto;
                max-height: 30vh;
            }

            /* Поки грає відео «друкує» — на екрані лишається тільки відео. */
            .page.is-typing .chat,
            .page.is-typing .composer {
                display: none;
            }

            /* На мобільному Еля — це повноекранний чат-режим; підвал ховаємо. */
            .site-footer {
                display: none;
            }

            /* Підвал прихований — відступ під нього (footer.php) не потрібен. */
            body {
                padding-bottom: 0;
            }
        }
    </style>
    <?php include __DIR__ . '/../app/header.php'; ?>
</head>
<body>
    <?php include __DIR__ . '/../app/site-header.php'; ?>

    <div class="page" id="page">
        <div class="chat-head">
            <div>
                <h1 class="chat-head__title"><?= htmlspecialchars(t('eli_title'), ENT_QUOTES) ?></h1>
                <p class="chat-head__subtitle"><?= htmlspecialchars(t('eli_subtitle'), ENT_QUOTES) ?></p>
            </div>
            <button type="button" id="eliNewChatBtn" class="chat-head__reset"><?= htmlspecialchars(t('eli_new_chat'), ENT_QUOTES) ?></button>
        </div>

        <!-- Велике відео Елі (привітання / «друкує»). Один елемент для всіх
             розмірів екрана; показ і зміну ролика керує JS нижче. -->
        <div id="eliStage" class="eli-stage" hidden>
            <video id="eliStageVideo" class="eli-stage__video" muted playsinline
                   aria-label="<?= htmlspecialchars(t('eli_video_alt'), ENT_QUOTES) ?>"></video>
        </div>

        <div class="chat" id="chat">
            <!-- Текст привітання Елі. Показується разом із великим відео
                 привітання (#eliStage) та полем вводу; прибирається повністю
                 при першому повідомленні користувача. -->
            <div class="msg msg--eli" id="greetingMsg">
                <div class="msg__bubble">
                    <?= htmlspecialchars(t('eli_greeting'), ENT_QUOTES) ?>
                </div>
            </div>
        </div>

        <form class="composer" id="composer" onsubmit="return false;">
            <?php // ?q= — запит зі сторінки пошуку («Не знайшли? Запитайте Елю»): лише підставляється в поле, не надсилається. ?>
            <input id="composerInput" class="composer__input" type="text" autocomplete="off"
                   value="<?= htmlspecialchars(mb_substr(trim((string) preg_replace('/\s+/u', ' ', is_string($_GET['q'] ?? null) ? $_GET['q'] : '')), 0, 100), ENT_QUOTES) ?>"
                   placeholder="<?= htmlspecialchars(t('eli_input_placeholder'), ENT_QUOTES) ?>" aria-label="<?= htmlspecialchars(t('eli_input_aria'), ENT_QUOTES) ?>">
            <button class="composer__btn" type="submit"><?= htmlspecialchars(t('eli_send'), ENT_QUOTES) ?></button>
            <p class="composer__hint" id="eliPrivacyHint"><span class="composer__hint-text"><?= htmlspecialchars($eliPrivacyHint, ENT_QUOTES) ?></span><?php if ($eliPrivacyLink): ?><a href="ai-statement.php"><?= htmlspecialchars(t('eli_privacy_more'), ENT_QUOTES) ?></a><?php endif; ?></p>
        </form>
    </div>

    <script>
    (function () {
        'use strict';

        var I18N = {
            techError: <?= json_encode(t('eli_tech_error'), JSON_UNESCAPED_UNICODE) ?>,
            thinking: <?= json_encode(t('eli_thinking'), JSON_UNESCAPED_UNICODE) ?>,
            details: <?= json_encode(t('btn_details'), JSON_UNESCAPED_UNICODE) ?>,
            stepLabel: <?= json_encode(t('eli_step_label'), JSON_UNESCAPED_UNICODE) ?>,
            recommend: <?= json_encode(t('eli_recommend'), JSON_UNESCAPED_UNICODE) ?>,
            defaultReply: <?= json_encode(t('eli_default_reply'), JSON_UNESCAPED_UNICODE) ?>,
            clientTimeout: <?= json_encode(t('eli_client_timeout'), JSON_UNESCAPED_UNICODE) ?>,
            clientNetwork: <?= json_encode(t('eli_client_network'), JSON_UNESCAPED_UNICODE) ?>,
            fallbackLinks: <?= json_encode(t('eli_fallback_links'), JSON_UNESCAPED_UNICODE) ?>
        };

        var chat = document.getElementById('chat');
        var form = document.getElementById('composer');
        var input = document.getElementById('composerInput');
        var page = document.getElementById('page');
        var greetingMsg = document.getElementById('greetingMsg');
        var stage = document.getElementById('eliStage');
        var stageVideo = document.getElementById('eliStageVideo');
        var newChatBtn = document.getElementById('eliNewChatBtn');

        var GREETING_SRC = 'assets/videos/elya-greeting.mp4';
        var TYPING_SRC = 'assets/videos/elya-typing.mp4';

        // Стан розмови (текст користувача + повні відповіді Елі з добірками)
        // у sessionStorage — переживає перехід на product.php і повернення
        // назад кнопкою браузера, але зникає із закриттям вкладки.
        var STORAGE_KEY = 'eliChatState';
        var chatState = [];

        function loadState() {
            try {
                var raw = sessionStorage.getItem(STORAGE_KEY);
                if (!raw) {
                    return null;
                }
                var parsed = JSON.parse(raw);
                return Array.isArray(parsed) && parsed.length ? parsed : null;
            } catch (e) {
                return null;
            }
        }

        function saveState() {
            try {
                sessionStorage.setItem(STORAGE_KEY, JSON.stringify(chatState));
            } catch (e) {
                // приватний режим / переповнене сховище — не критично, чат
                // просто не відновиться після повернення на сторінку.
            }
        }

        function clearSavedState() {
            chatState = [];
            try {
                sessionStorage.removeItem(STORAGE_KEY);
            } catch (e) {}
        }

        var stageDetach = null;   // знімає слухачі поточного ролика
        var greetingGone = false;

        function safePlay(video) {
            var p = video.play();
            if (p && typeof p.catch === 'function') {
                p.catch(function () {});
            }
        }

        function scrollIntoView(el) {
            if (el && typeof el.scrollIntoView === 'function') {
                el.scrollIntoView({ behavior: 'smooth', block: 'end' });
            }
        }

        // Повністю прибрати велике відео Елі: зняти слухачі, зупинити,
        // очистити src (щоб не лишалося застиглого кадру), сховати блок.
        function clearStage() {
            if (stageDetach) {
                stageDetach();
                stageDetach = null;
            }
            try { stageVideo.pause(); } catch (e) {}
            stageVideo.removeAttribute('src');
            stageVideo.load();
            stage.hidden = true;
            page.classList.remove('is-typing');
        }

        // Показати велике відео Елі й програти його рівно один раз.
        //   opts.typing — на час відтворення ховати чат і поле вводу
        //                 (мобільний повноекранний режим).
        //   opts.freeze — після 'ended' застигнути на останньому кадрі
        //                 (лишити видимим). Інакше — прибрати блок повністю.
        //   opts.onEnd  — колбек після завершення / помилки.
        function playStage(src, opts) {
            opts = opts || {};
            clearStage();

            if (opts.typing) {
                page.classList.add('is-typing');
            }

            var finished = false;

            function detach() {
                stageVideo.removeEventListener('ended', onEnded);
                stageVideo.removeEventListener('error', onError);
            }
            stageDetach = detach;

            function finish(removeStage) {
                if (finished) {
                    return;
                }
                finished = true;
                detach();
                stageDetach = null;
                if (removeStage) {
                    clearStage();
                } else {
                    try { stageVideo.pause(); } catch (e) {}
                    page.classList.remove('is-typing');
                }
                if (typeof opts.onEnd === 'function') {
                    opts.onEnd();
                }
            }

            function onEnded() {
                finish(!opts.freeze);
            }

            function onError() {
                // Немає ролика (напр. 404) — не блокуємо сценарій,
                // одразу показуємо відповідь.
                finish(true);
            }

            stageVideo.addEventListener('ended', onEnded);
            stageVideo.addEventListener('error', onError);

            stageVideo.src = src;
            stageVideo.muted = true;
            stage.hidden = false;
            try { stageVideo.currentTime = 0; } catch (e) {}
            safePlay(stageVideo);
        }

        function removeGreeting() {
            if (greetingGone) {
                return;
            }
            greetingGone = true;
            if (greetingMsg && greetingMsg.parentNode) {
                greetingMsg.parentNode.removeChild(greetingMsg);
            }
        }

        function addUserMessage(text) {
            var msg = document.createElement('div');
            msg.className = 'msg msg--user';

            var bubble = document.createElement('div');
            bubble.className = 'msg__bubble';
            bubble.textContent = text;

            msg.appendChild(bubble);
            chat.appendChild(msg);
            scrollIntoView(msg);
        }

        var TECH_ERROR = I18N.techError;

        // Ініціали з назви продукту — запасний варіант, коли немає логотипа.
        function initialsOf(name) {
            var parts = String(name || '').trim().split(/\s+/).slice(0, 2);
            var s = parts.map(function (w) { return w.charAt(0); }).join('');
            return s ? s.toUpperCase() : '•';
        }

        // Міні-картка продукту: логотип із бази (або ініціали), назва,
        // кнопка "Докладніше" на сторінку продукту.
        function makeRecCard(product) {
            var card = document.createElement('div');
            card.className = 'rec-card';

            var logo = document.createElement('div');
            logo.className = 'rec-card__logo';
            if (product.logo_url) {
                var img = document.createElement('img');
                img.className = 'rec-card__logo-img';
                img.src = product.logo_url;
                img.alt = '';
                img.loading = 'lazy';
                img.addEventListener('error', function () {
                    if (img.parentNode === logo) {
                        logo.removeChild(img);
                    }
                    logo.classList.remove('rec-card__logo--img');
                    logo.textContent = initialsOf(product.name);
                });
                logo.classList.add('rec-card__logo--img');
                logo.appendChild(img);
            } else {
                logo.textContent = initialsOf(product.name);
            }

            var nm = document.createElement('span');
            nm.className = 'rec-card__name';
            nm.textContent = product.name;

            var btn = document.createElement('a');
            btn.className = 'rec-card__btn';
            btn.href = product.href || ('product.php?id=' + product.id);
            btn.textContent = I18N.details;

            card.appendChild(logo);
            card.appendChild(nm);
            card.appendChild(btn);

            // Кнопка «зберегти в добірку» (іконка-лапка). Розмітку створює
            // assets/js/saved-products.js; клік обробляється делеговано там само.
            if (product.id && window.savedProductsButton) {
                card.appendChild(window.savedProductsButton(product.id, !!product.saved));
            }
            return card;
        }

        // Крок відповіді: підзаголовок + рядок карток під ним.
        function makeRecStep(title, cards) {
            var step = document.createElement('div');
            step.className = 'rec-step';

            var heading = document.createElement('div');
            heading.className = 'rec-step__title';
            heading.textContent = title;
            step.appendChild(heading);

            var row = document.createElement('div');
            row.className = 'rec-step__cards';
            cards.forEach(function (c) {
                row.appendChild(c);
            });
            step.appendChild(row);
            return step;
        }

        // Тимчасове повідомлення Елі, поки очікуємо відповідь від API
        // (відео «друкує» вже завершилося). Текст + анімовані крапки, щоб
        // було видно, що система працює, а не зависла. Повертає елемент
        // для заміни готовою відповіддю.
        function addEliPlaceholder() {
            var msg = document.createElement('div');
            msg.className = 'msg msg--eli';
            var bubble = document.createElement('div');
            bubble.className = 'msg__bubble';

            var wrap = document.createElement('span');
            wrap.className = 'eli-thinking';

            var text = document.createElement('span');
            text.textContent = I18N.thinking;
            wrap.appendChild(text);

            var dots = document.createElement('span');
            dots.className = 'eli-thinking__dots';
            dots.innerHTML = '<span></span><span></span><span></span>';
            wrap.appendChild(dots);

            bubble.appendChild(wrap);
            msg.appendChild(bubble);
            chat.appendChild(msg);
            scrollIntoView(msg);
            return msg;
        }

        // Відповідь Елі за даними API: текст + (за наявності) кроки з
        // картками реальних продуктів каталогу.
        function renderEliResponse(data) {
            var msg = document.createElement('div');
            msg.className = 'msg msg--eli';

            var bubble = document.createElement('div');
            bubble.className = 'msg__bubble';

            var replyText = (data && data.reply_text) ? String(data.reply_text) : '';
            if (replyText === '') {
                replyText = I18N.defaultReply;
            }
            bubble.appendChild(document.createTextNode(replyText));

            var rawSteps = (data && Array.isArray(data.steps)) ? data.steps : [];
            var products = (data && Array.isArray(data.products)) ? data.products : [];
            var byId = {};
            products.forEach(function (p) { byId[String(p.id)] = p; });

            var steps = rawSteps.filter(function (s) {
                return s && Array.isArray(s.product_ids) && s.product_ids.length;
            });

            if (steps.length) {
                var wrap = document.createElement('div');
                wrap.className = 'rec-steps';
                var multi = steps.length > 1;
                steps.forEach(function (s) {
                    var cards = [];
                    s.product_ids.forEach(function (pid) {
                        var p = byId[String(pid)];
                        if (p) {
                            cards.push(makeRecCard(p));
                        }
                    });
                    if (!cards.length) {
                        return;
                    }
                    var title = s.step_title || (multi ? I18N.stepLabel : I18N.recommend);
                    wrap.appendChild(makeRecStep(title, cards));
                });
                if (wrap.childNodes.length) {
                    bubble.appendChild(wrap);
                }
            }

            // Запасний режим без збігів: посилання на популярні розділи каталогу.
            var links = (data && Array.isArray(data.links)) ? data.links : [];
            if (links.length) {
                var nav = document.createElement('div');
                nav.className = 'rec-links';
                var lt = document.createElement('div');
                lt.className = 'rec-step__title';
                lt.textContent = I18N.fallbackLinks;
                nav.appendChild(lt);
                links.forEach(function (l) {
                    if (!l || !l.href || !/^(catalog|category)\.php\?/.test(String(l.href))) {
                        return;
                    }
                    var a = document.createElement('a');
                    a.className = 'rec-links__item';
                    a.href = l.href;
                    a.textContent = l.title;
                    nav.appendChild(a);
                });
                bubble.appendChild(nav);
            }

            msg.appendChild(bubble);
            chat.appendChild(msg);
            scrollIntoView(msg);
        }

        // Відновити всю історію розмови з sessionStorage: кожне повідомлення
        // користувача й кожну повну відповідь Елі (текст + добірки) —
        // без відео привітання, бо це вже не новий діалог.
        function renderHistory(savedState) {
            removeGreeting();
            clearStage();
            savedState.forEach(function (entry) {
                if (entry.role === 'user') {
                    addUserMessage(entry.text);
                } else if (entry.role === 'assistant') {
                    renderEliResponse(entry.data);
                }
            });
        }

        // Старт: якщо в sessionStorage є збережена розмова (користувач
        // повернувся зі сторінки продукту чи іншої сторінки в межах цієї ж
        // вкладки) — відновлюємо її. Інакше — звичайний початок: велике
        // відео-привітання грає раз і застигає на кадрі.
        var restored = loadState();
        if (restored) {
            chatState = restored;
            // saved-products.js підключений з defer у app/footer.php (нижче
            // за це вбудоване вставлення), тож window.savedProductsButton
            // з'являється лише перед DOMContentLoaded — чекаємо на нього,
            // інакше кнопка «зберегти» на відновлених картках не малюється.
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', function () {
                    renderHistory(chatState);
                });
            } else {
                renderHistory(chatState);
            }
        } else {
            playStage(GREETING_SRC, { freeze: true });
        }

        if (newChatBtn) {
            newChatBtn.addEventListener('click', function () {
                clearSavedState();
                window.location.reload();
            });
        }

        var submitBtn = form.querySelector('.composer__btn');
        var busy = false;

        function setBusy(state) {
            busy = state;
            input.disabled = state;
            if (submitBtn) {
                submitBtn.disabled = state;
            }
        }

        // Одне повідомлення користувача:
        //   1. прибираємо привітання, додаємо репліку користувача;
        //   2. паралельно запускаємо відео «друкує» і запит до API;
        //   3. відповідь показуємо, коли готові ОБИДВА (відео завершилось
        //      і прийшла відповідь). Якщо відео скінчилось раніше —
        //      показуємо тимчасовий плейсхолдер і замінюємо його відповіддю.
        function submitMessage(text) {
            removeGreeting();
            addUserMessage(text);
            chatState.push({ role: 'user', text: text });
            saveState();
            input.value = '';
            setBusy(true);

            var result = null;      // {reply_text, steps, products} — успіх або ввічлива відмова
            var videoDone = false;
            var rendered = false;
            var placeholder = null;

            function tryRender() {
                if (rendered || !videoDone) {
                    return;
                }
                if (result === null) {
                    if (!placeholder) {
                        placeholder = addEliPlaceholder();
                    }
                    return;
                }
                rendered = true;
                if (placeholder && placeholder.parentNode) {
                    placeholder.parentNode.removeChild(placeholder);
                }
                renderEliResponse(result);
                chatState.push({ role: 'assistant', data: result });
                saveState();
                setBusy(false);
            }

            // Тайм-аут на клієнті ~30 с (сервер укладається в ~25 с разом із
            // запасним режимом) — далі спокійне повідомлення без технічних слів.
            var ctrl = (typeof AbortController === 'function') ? new AbortController() : null;
            var timedOut = false;
            var timer = setTimeout(function () {
                timedOut = true;
                if (ctrl) {
                    ctrl.abort();
                }
                if (result === null) {
                    result = { reply_text: I18N.clientTimeout, steps: [], products: [] };
                    tryRender();
                }
            }, 30000);

            fetch('api-eli-chat.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                    'X-Requested-With': 'fetch'
                },
                body: 'message=' + encodeURIComponent(text),
                signal: ctrl ? ctrl.signal : undefined
            })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (result !== null) {
                        return;
                    }
                    result = (data && typeof data === 'object' && typeof data.reply_text === 'string')
                        ? data
                        : { reply_text: TECH_ERROR, steps: [], products: [] };
                })
                .catch(function () {
                    if (result === null) {
                        result = { reply_text: timedOut ? I18N.clientTimeout : I18N.clientNetwork, steps: [], products: [] };
                    }
                })
                .then(function () {
                    clearTimeout(timer);
                    tryRender();
                });

            playStage(TYPING_SRC, {
                typing: true,
                freeze: false,
                onEnd: function () { videoDone = true; tryRender(); }
            });
        }

        form.addEventListener('submit', function (e) {
            e.preventDefault();
            if (busy) {
                return;
            }
            var text = input.value.trim();
            if (text === '') {
                return;
            }
            submitMessage(text);
        });
    })();
    </script>

    <?php include __DIR__ . '/../app/footer.php'; ?>
</body>
</html>
