-- =====================================================================
-- AI LAB HUB — міграція 2026-11-27 (Багвіль, № 42): загальний рейтинг гравців.
--   * bv_players: ігровий псевдонім і прапорці рейтингу (ADD COLUMN лише з перевіркою через information_schema);
--   * bv_leaderboard_snapshots — щоденний знімок рейтингу (сторінка читає знімок, а не рахує при кожному відкритті);
--   * bv_leaderboard_lock      — один перерахунок на добу (рядок-замок; два запити одночасно не рахують);
--   * bv_nickname_reports      — скарги на псевдоніми (розглядає адмін у crm-bugville.php);
--   * bv_admin_log             — журнал дій адміна з рейтингом.
-- Лише CREATE TABLE IF NOT EXISTS і ADD COLUMN / ADD INDEX з перевіркою. Без FOREIGN KEY, ENUM, DROP, DELETE, TRUNCATE, USE.
-- На живій базі — лише після «так» власниці.
-- =====================================================================

SET NAMES utf8mb4;
SET @db = DATABASE();

-- ---------- bv_players: псевдонім і прапорці ----------
-- nickname           — псевдонім, як його ввів гравець (3–20 символів; показується в рейтингу)
-- nickname_norm      — нормалізований для унікальності (регістр і схожі символи O/0, l/1/І); UNIQUE, NULL — ще не обрано
-- nickname_changed_at — коли гравець востаннє змінив псевдонім (обмеження: раз на N днів); NULL — можна змінити
-- show_in_leaderboard — гравець погодився бути в рейтингу (за замовчуванням так; вимикається в грі будь-коли)
-- hidden_by_admin / blocked_by_admin — рішення адміна; flagged — підозріла активність, до розгляду адміном
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE bv_players ADD COLUMN nickname VARCHAR(20) NULL', 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'bv_players' AND COLUMN_NAME = 'nickname');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE bv_players ADD COLUMN nickname_norm VARCHAR(40) NULL', 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'bv_players' AND COLUMN_NAME = 'nickname_norm');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE bv_players ADD COLUMN nickname_changed_at DATETIME NULL', 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'bv_players' AND COLUMN_NAME = 'nickname_changed_at');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE bv_players ADD COLUMN show_in_leaderboard TINYINT(1) NOT NULL DEFAULT 1', 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'bv_players' AND COLUMN_NAME = 'show_in_leaderboard');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE bv_players ADD COLUMN hidden_by_admin TINYINT(1) NOT NULL DEFAULT 0', 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'bv_players' AND COLUMN_NAME = 'hidden_by_admin');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE bv_players ADD COLUMN blocked_by_admin TINYINT(1) NOT NULL DEFAULT 0', 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'bv_players' AND COLUMN_NAME = 'blocked_by_admin');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE bv_players ADD COLUMN flagged TINYINT(1) NOT NULL DEFAULT 0', 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'bv_players' AND COLUMN_NAME = 'flagged');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE bv_players ADD COLUMN flag_reason VARCHAR(160) NULL', 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'bv_players' AND COLUMN_NAME = 'flag_reason');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE bv_players ADD COLUMN flagged_at DATETIME NULL', 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'bv_players' AND COLUMN_NAME = 'flagged_at');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Адмін розглянув позначку «підозрілий» і зняв її: автоматична позначка цього гравця більше не ставиться.
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE bv_players ADD COLUMN flag_reviewed_at DATETIME NULL', 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'bv_players' AND COLUMN_NAME = 'flag_reviewed_at');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE bv_players ADD UNIQUE INDEX uq_nickname_norm (nickname_norm)', 'DO 0')
  FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'bv_players' AND INDEX_NAME = 'uq_nickname_norm');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ---------- Знімки рейтингу ----------
-- period: 'all' | 'week' | 'month' (VARCHAR замість ENUM). period_start — перший день періоду (за Europe/Kyiv):
-- «зміна місця» порівнюється лише зі знімком того самого періоду. score — бали (XP з bv_xp_log з денною межею).
-- reached_at — коли гравець набрав ці бали (при рівних балах вище той, хто раніше). Зберігаються 14 днів.
CREATE TABLE IF NOT EXISTS bv_leaderboard_snapshots (
    snap_date     DATE         NOT NULL,
    period        VARCHAR(8)   NOT NULL,
    rank_pos      INT UNSIGNED NOT NULL,
    user_id       INT UNSIGNED NOT NULL,
    nickname      VARCHAR(20)  NOT NULL,
    score         INT UNSIGNED NOT NULL,
    rank_key      VARCHAR(32)  NULL,
    rank_title    VARCHAR(80)  NOT NULL,
    badges_count  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    period_start  DATE         NOT NULL,
    reached_at    DATETIME     NULL,
    PRIMARY KEY (snap_date, period, rank_pos),
    UNIQUE KEY uq_snap_user (snap_date, period, user_id),
    KEY idx_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Один рядок на добу: хто перший вставив — той і рахує. finished_at NULL — перерахунок іде (або впав: тоді через
-- кілька хвилин його може перехопити інший запуск). source: 'cron' | 'web'.
CREATE TABLE IF NOT EXISTS bv_leaderboard_lock (
    snap_date     DATE         NOT NULL,
    locked_at     DATETIME     NOT NULL,
    finished_at   DATETIME     NULL,
    rows_count    INT UNSIGNED NULL,
    source        VARCHAR(8)   NOT NULL DEFAULT 'cron',
    PRIMARY KEY (snap_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- reason: 'rude' | 'personal' | 'other'; status: 'open' | 'done' | 'dismissed'. nickname — яким він був у момент скарги.
CREATE TABLE IF NOT EXISTS bv_nickname_reports (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    reported_user_id  INT UNSIGNED NOT NULL,
    reporter_id       INT UNSIGNED NOT NULL,
    nickname          VARCHAR(20)  NOT NULL,
    reason            VARCHAR(16)  NOT NULL,
    status            VARCHAR(12)  NOT NULL DEFAULT 'open',
    created_at        DATETIME     NOT NULL,
    handled_by        INT UNSIGNED NULL,
    handled_at        DATETIME     NULL,
    PRIMARY KEY (id),
    KEY idx_status (status, created_at),
    KEY idx_reported (reported_user_id),
    KEY idx_reporter (reporter_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- action: nick_reset | hide | unhide | block | unblock | unflag | report_dismiss
CREATE TABLE IF NOT EXISTS bv_admin_log (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    admin_id        INT UNSIGNED NOT NULL,
    action          VARCHAR(24)  NOT NULL,
    target_user_id  INT UNSIGNED NULL,
    details         VARCHAR(255) NULL,
    created_at      DATETIME     NOT NULL,
    PRIMARY KEY (id),
    KEY idx_created (created_at),
    KEY idx_target (target_user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Контроль (очікується 10, 1, 4):
--   SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bv_players'
--     AND COLUMN_NAME IN ('nickname','nickname_norm','nickname_changed_at','show_in_leaderboard','hidden_by_admin',
--                         'blocked_by_admin','flagged','flag_reason','flagged_at','flag_reviewed_at');
--   SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bv_players' AND INDEX_NAME = 'uq_nickname_norm';
--   SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
--     AND TABLE_NAME IN ('bv_leaderboard_snapshots','bv_leaderboard_lock','bv_nickname_reports','bv_admin_log');
