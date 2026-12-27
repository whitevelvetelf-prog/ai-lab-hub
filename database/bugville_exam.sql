-- =====================================================================
-- AI LAB HUB — Багвіль: іспит Junior нової гри (прогрес гравця з акаунтом і його результати).
-- Лише НОВІ таблиці (CREATE TABLE IF NOT EXISTS); наявні таблиці, старі іспити й видані грамоти не змінюються.
-- Безпечно запускати повторно. Без DROP, DELETE, TRUNCATE, ALTER, USE, FOREIGN KEY, ENUM. Час — UTC (пише PHP).
-- Виконати у phpMyAdmin → база сайту → Імпорт цього файлу.
-- =====================================================================

SET NAMES utf8mb4;

-- Підсумок: пройдені тренування, найкращий результат, спроби, перше складання (NULL — ще не складено; це й дата грамоти).
CREATE TABLE IF NOT EXISTS bv_place_exam (
    user_id       INT UNSIGNED NOT NULL,
    train_json    TEXT         NULL,
    best          TINYINT UNSIGNED NOT NULL DEFAULT 0,
    tries         INT UNSIGNED NOT NULL DEFAULT 0,
    passed_at     DATETIME     NULL,
    created_at    DATETIME     NOT NULL,
    updated_at    DATETIME     NOT NULL,
    PRIMARY KEY (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Кожен зарахований результат. result_key — випадковий ключ із браузера: повторне надсилання спроби не додає.
CREATE TABLE IF NOT EXISTS bv_place_exam_results (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id       INT UNSIGNED NOT NULL,
    result_key    CHAR(32)     NOT NULL,
    total         TINYINT UNSIGNED NOT NULL,
    points_json   TEXT         NOT NULL,
    passed        TINYINT(1)   NOT NULL DEFAULT 0,
    created_at    DATETIME     NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_user_key (user_id, result_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Контроль (очікується 2):
--   SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
--     AND TABLE_NAME IN ('bv_place_exam','bv_place_exam_results');
