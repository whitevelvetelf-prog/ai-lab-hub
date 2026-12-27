-- =====================================================================
-- AI LAB HUB — Багвіль «30 місць»: прогрес і зміни гравців з акаунтом.
-- Лише НОВІ таблиці (CREATE TABLE IF NOT EXISTS); наявні таблиці не змінюються, ALTER не потрібен.
-- Безпечно запускати повторно. Без DROP, DELETE, TRUNCATE, USE, FOREIGN KEY, ENUM. Час — UTC (пише PHP).
-- Виконати у phpMyAdmin → база сайту → Імпорт цього файлу.
-- Старі бали (bv_xp_log) лишаються на місці: гра й рейтинг додають їх до нових.
-- =====================================================================

SET NAMES utf8mb4;

-- Підсумок гравця: xp — лише нової гри; best — рекорд зміни; *_json — наклейки, слова, переглянуті вікна, налаштування.
CREATE TABLE IF NOT EXISTS bv_place_progress (
    user_id       INT UNSIGNED NOT NULL,
    xp            INT UNSIGNED NOT NULL DEFAULT 0,
    best          INT UNSIGNED NOT NULL DEFAULT 0,
    fix_json      TEXT         NULL,
    gold_json     TEXT         NULL,
    words_json    TEXT         NULL,
    seen_json     TEXT         NULL,
    prefs_json    TEXT         NULL,
    created_at    DATETIME     NOT NULL,
    updated_at    DATETIME     NOT NULL,
    PRIMARY KEY (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Зміна: токен і час початку видає сервер, бали рахує сервер із журналу завдань. done = 1 — завершена (йде в рейтинг).
-- log_hash — відбиток уже зарахованого початку журналу: повторне надсилання балів не додає.
CREATE TABLE IF NOT EXISTS bv_place_shifts (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    token         CHAR(43)     NOT NULL,
    user_id       INT UNSIGNED NOT NULL,
    score         INT UNSIGNED NOT NULL DEFAULT 0,
    tasks         SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    found         SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    done          TINYINT(1)   NOT NULL DEFAULT 0,
    log_hash      CHAR(64)     NOT NULL DEFAULT '',
    started_at    DATETIME     NOT NULL,
    saved_at      DATETIME     NULL,
    finished_at   DATETIME     NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_token (token),
    KEY idx_user_started (user_id, started_at),
    KEY idx_rating (done, finished_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Перенесений прогрес гостя: один гостьовий прогрес (випадковий ключ браузера, тут лише його хеш) — один раз.
CREATE TABLE IF NOT EXISTS bv_place_imports (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    guest_hash    CHAR(64)     NOT NULL,
    user_id       INT UNSIGNED NOT NULL,
    xp            INT UNSIGNED NOT NULL DEFAULT 0,
    created_at    DATETIME     NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_guest (guest_hash),
    KEY idx_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Контроль (очікується 3):
--   SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
--     AND TABLE_NAME IN ('bv_place_progress','bv_place_shifts','bv_place_imports');
