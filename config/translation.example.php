<?php

declare(strict_types=1);

/**
 * AI LAB HUB — налаштування машинного перекладу сайту (ШАБЛОН, без реальних значень).
 *
 * Скопіюйте у config/translation.php і впишіть ключі там (на хостингу — через файловий менеджер):
 *   cp config/translation.example.php config/translation.php
 * config/translation.php — у .gitignore: не комітити, архівом на хостингу не перезаписувати.
 * Ключ Елі (config/ai-assistant.php) сюди НЕ вписувати — переклад має окремий ключ.
 *
 * Як працює: спершу 'provider', при помилці квоти / ключа / мережі — 'fallback'. Кожен провайдер — лише в межах
 * свого monthly_limit_chars (рахуються символи, фактично відправлені на переклад, за місяць UTC). Ліміт вичерпано,
 * ключа нема або переклад вимкнено в адмінці → сайт показує оригінал із позначкою «Text in the original language»,
 * гроші не списуються. Після 2 збоїв поспіль провайдер (і весь переклад) ставиться на паузу на 1 годину.
 * Стан і лічильники — CRM → «Переклад сайту» (crm-translations.php).
 */
return [
    // Основний і запасний провайдер: 'deepl' | 'google' | 'none' (вимкнено — завжди оригінал).
    'provider' => 'deepl',
    'fallback' => 'google',

    // Мови сайту (перемикач, ?lang=, hreflang, черга). Інші коди ?lang= → українська.
    'enabled_languages' => ['uk', 'en'],
    'default_lang' => 'uk',

    // DeepL API Free: ключ з https://www.deepl.com/your-account/keys (закінчується на «:fx»).
    'deepl' => [
        'api_key' => '',
        'endpoint' => 'https://api-free.deepl.com',
        'en_variant' => 'EN-US',            // EN-US або EN-GB
        'monthly_limit_chars' => 400000,    // безкоштовно 500 000 / міс. — запас 100 000
    ],

    // Google Cloud Translation (v2), запасний: безкоштовно ~500 000 символів / міс.
    'google' => [
        'api_key' => '',
        'monthly_limit_chars' => 400000,
    ],

    'failures_before_pause' => 2,   // збоїв поспіль до паузи
    'pause_seconds' => 3600,        // пауза після збоїв
    'warn_percent' => 80,           // попередження в адмінці від цього % місячного ліміту
];
