<?php

declare(strict_types=1);

/**
 * AI LAB HUB — приклад ключа Gemini API (Google AI Studio) для перекладу сайту.
 *
 * Скопіюйте цей файл у config/gemini.php та підставте ключ з aistudio.google.com:
 *   cp config/gemini.example.php config/gemini.php
 * config/gemini.php — у .gitignore, не комітити.
 *
 * Використання:
 *   $gemini_api_key = require __DIR__ . '/../config/gemini.php';
 */

$gemini_api_key = 'YOUR_GEMINI_API_KEY_HERE';

return $gemini_api_key;
