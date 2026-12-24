-- =====================================================================
-- AI LAB HUB — міграція 2026-12-24 (№ 49): провайдери перекладу (DeepL Free + запасний), місячний ліміт символів.
--   * translation_usage           — символи, фактично відправлені провайдеру, за місяць (РРРР-ММ) і провайдером;
--                                   за ним діє жорсткий місячний ліміт (config/translation.php → monthly_limit_chars).
--   * translation_provider_state  — стан провайдерів: збої поспіль, пауза після збоїв (1 год), остання помилка
--                                   (без тексту й ключів), кнопка «Вимкнути переклад» (рядок '_all', disabled = 1).
--   * translation_queue.hits      — скільки разів сторінки просили текст: черга перекладає популярніше першим.
-- Лише структура. Безпечно й ідемпотентно: CREATE TABLE IF NOT EXISTS і ADD COLUMN з перевіркою через
-- information_schema (MySQL 8 не має ADD COLUMN IF NOT EXISTS). Без DROP / DELETE / TRUNCATE / USE.
-- Таблиці перекладів (product_translations, ui_translations, …) і довідник languages не змінюються.
-- Виконати у phpMyAdmin → база сайту → «Імпорт» цього файлу. Повторний запуск нічого не змінює.
-- Поки міграцію не застосовано, сайт працює, але машинний переклад не запускається (показується оригінал).
-- =====================================================================

SET NAMES utf8mb4;
SET @db = DATABASE();

CREATE TABLE IF NOT EXISTS translation_usage (
    month       CHAR(7)         NOT NULL,
    provider    VARCHAR(24)     NOT NULL,
    chars       BIGINT UNSIGNED NOT NULL DEFAULT 0,
    requests    INT UNSIGNED    NOT NULL DEFAULT 0,
    errors      INT UNSIGNED    NOT NULL DEFAULT 0,
    updated_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (month, provider)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS translation_provider_state (
    provider       VARCHAR(24)  NOT NULL,
    fail_count     INT UNSIGNED NOT NULL DEFAULT 0,
    paused_until   DATETIME     NULL,
    disabled       TINYINT(1)   NOT NULL DEFAULT 0,
    last_error     VARCHAR(255) NULL,
    last_error_at  DATETIME     NULL,
    last_ok_at     DATETIME     NULL,
    updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (provider)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE translation_queue ADD COLUMN hits INT UNSIGNED NOT NULL DEFAULT 1', 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'translation_queue' AND COLUMN_NAME = 'hits');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
