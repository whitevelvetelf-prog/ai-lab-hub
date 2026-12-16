<?php

declare(strict_types=1);

/**
 * AI LAB HUB — налаштування автоперекладу сайту (без ключів: файл у Git і викладається на хостинг як є).
 *
 * Ключі лежать окремо й у Git не потрапляють:
 *   config/gemini.php       — ключ Gemini API (Google AI Studio), основний рушій;
 *   config/translation.php  — ключ Google Cloud Translation API, запасний рушій.
 *
 * Модель міняється одним рядком: 'model'. Для окремих мов можна поставити потужнішу — 'model_by_lang'.
 * Ціни ($ за 1 млн токенів) — лише для звіту в адмінці; звіряйте з ai.google.dev/pricing.
 */
return [
    'gemini' => [
        'enabled'        => true,
        'model'          => 'gemini-3.1-flash-lite',
        'model_by_lang'  => [
            // 'de' => 'gemini-3-flash',
        ],
        'endpoint'       => 'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent',
        'timeout'        => 60,
        'retries'        => 1,      // повтор, якщо відповідь не JSON або не та кількість елементів
        'temperature'    => 0.2,
        'price_input_per_m'  => 0.25,
        'price_output_per_m' => 1.50,
    ],
    // Запасний рушій — ЛИШЕ для коротких текстів інтерфейсу, коли Gemini недоступний, і лише там, де код дозволив
    // ($GLOBALS['tr_allow_google'], зараз — живий переклад гри Bugville). Черга, «Перекласти все на мову X»,
    // CRM-переклад картки — тільки Gemini; Gemini недоступний → черга чекає, у Google не йде.
    'google' => [
        'enabled'         => true,
        'daily_max_chars' => 50000,  // символів через Google за добу UTC (усі запити разом); 0 — Google не використовується
        'max_text_chars'  => 300,    // довший текст — не «короткий текст інтерфейсу», у Google не йде
        'price_per_m_chars' => 20.0,
    ],

    // Черга (tools/translate-queue.php)
    'batch_items'        => 40,      // текстів в одному запиті до API
    'batch_chars'        => 12000,   // символів в одному запиті до API
    'segment_chars'      => 4000,    // довші тексти (статті блогу) ріжуться на шматки за межами абзаців
    'run_max_chars'      => 300000,  // ліміт символів за один запуск скрипта
    'daily_max_chars'    => 10000000, // ліміт символів за добу (усі запуски разом, UTC)
    'max_attempts'       => 5,       // після стількох невдач рядок черги стає failed
    'enqueue_per_request'=> 300,     // скільки нових текстів одна сторінка може поставити в чергу

    // Мова, яку показуємо, поки перекладу на обрану мову ще нема (якщо є готова; інакше — оригінал).
    'fallback_lang'      => 'en',
    // Перемикач мови (кнопка «🌐 UA» + список): поле пошуку з'являється, коли ввімкнених мов більше за це число.
    'switch_search_after' => 8,
    // Якщо мову ще не обирали — визначати її за мовою браузера (Accept-Language). Типово вимкнено:
    // сайт відкривається мовою за замовчуванням (українською).
    'browser_lang_detect' => false,
];
