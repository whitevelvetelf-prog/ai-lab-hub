-- =====================================================================
-- AI LAB HUB — міграція 2026-12-13 (Багвіль, № 46): «Апарати» — кампанія, вільна гра, марафон.
--   * bv_runs — кожна спроба на апараті: хто (user_id або хеш гостя), рівень/апарат/складність/режим, seed, результат
--     (знайдено, хибних тривог, пропущено, час, очки, %), чи пройдено, який це прохід рівня і з яким коефіцієнтом,
--     скільки XP нараховано (самі XP — у bv_xp_log, як і раніше; рейтинг і звання рахуються звідти).
--   Стан рівня (закрито / відкрито / пройдено, перше проходження, найкращий результат, кількість спроб) рахується
--   з bv_runs: рядки лише додаються, тож пройдений рівень ніколи не «закривається» знову.
-- Лише CREATE TABLE IF NOT EXISTS. Без FOREIGN KEY, ENUM, DROP, DELETE, TRUNCATE, USE.
-- Локально; на живій базі — лише після «так» власниці (phpMyAdmin → Імпорт).
-- =====================================================================

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS bv_runs (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    token           CHAR(43)     NOT NULL,
    user_id         INT UNSIGNED NULL,                 -- акаунт 16+ (NULL — гість)
    session_hash    CHAR(64)     NULL,                 -- гість: sha256 від випадкового ключа сесії (не id сесії)
    mode            VARCHAR(10)  NOT NULL,             -- campaign | free | marathon
    level_id        SMALLINT UNSIGNED NULL,            -- рівень кампанії (1–18), NULL — вільна гра / марафон
    machine_id      VARCHAR(16)  NOT NULL,             -- апарат (у марафоні — перший)
    tier            VARCHAR(8)   NOT NULL,             -- junior | middle | senior
    seed            VARCHAR(32)  NOT NULL,
    variant_key     VARCHAR(48)  NOT NULL DEFAULT '',  -- відбиток набору поломок (бонус за новий варіант)
    lang            VARCHAR(5)   NOT NULL DEFAULT 'uk',
    state_json      MEDIUMTEXT   NULL,                 -- відповіді по кроках, час показу кроку (лише сервер)
    status          VARCHAR(8)   NOT NULL DEFAULT 'active',   -- active | done | stopped
    steps_answered  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    bugs_total      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    found           SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    false_alarms    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    missed          SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    time_sec        INT UNSIGNED NOT NULL DEFAULT 0,
    points          INT          NOT NULL DEFAULT 0,
    score           TINYINT UNSIGNED NOT NULL DEFAULT 0,      -- відсоток від найкращого можливого
    passed          TINYINT(1)   NOT NULL DEFAULT 0,
    pass_no         SMALLINT UNSIGNED NOT NULL DEFAULT 0,     -- котрий це успішний прохід (1 — перший)
    coef_pct        TINYINT UNSIGNED NOT NULL DEFAULT 0,      -- коефіцієнт повтору, %
    xp              SMALLINT UNSIGNED NOT NULL DEFAULT 0,     -- XP за спробу (з коефіцієнтом)
    bonus_xp        SMALLINT UNSIGNED NOT NULL DEFAULT 0,     -- бонуси (новий варіант, рекорд часу, серія)
    best_streak     SMALLINT UNSIGNED NOT NULL DEFAULT 0,     -- марафон: найдовша серія правильних відповідей
    rated           TINYINT(1)   NOT NULL DEFAULT 1,          -- 0 — без балів (надто коротка / понад ліміт)
    unrated_reason  VARCHAR(16)  NULL,
    credited        TINYINT(1)   NOT NULL DEFAULT 0,          -- гостьову спробу зараховано акаунту
    credited_at     DATETIME     NULL,
    ip_hash         CHAR(64)     NULL,
    created_at      DATETIME     NOT NULL,
    finished_at     DATETIME     NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_token (token),
    KEY idx_user_level (user_id, mode, level_id, passed),
    KEY idx_user_machine (user_id, machine_id, tier, finished_at),
    KEY idx_user_finished (user_id, finished_at),
    KEY idx_session (session_hash),
    KEY idx_guest_cleanup (user_id, credited, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Контроль (очікуване — 1):
--   SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bv_runs';
