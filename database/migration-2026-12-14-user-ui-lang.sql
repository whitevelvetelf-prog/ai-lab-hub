-- =====================================================================
-- AI LAB HUB — міграція 2026-12-14 (№ 48): мова інтерфейсу в профілі користувача.
--   * users.ui_lang VARCHAR(10) NULL — мова, яку людина обрала в перемикачі (app/translations.php: set_lang()).
--     Для залогінених вибір тримається на інших пристроях: вхід на новому пристрої без обраної мови бере її з профілю.
--     NULL — ще не обирали (сайт показує мову з кукі alh_lang / мову оригіналу).
-- Безпечно й ідемпотентно: лише ADD COLUMN з перевіркою через information_schema (MySQL 8 не має
-- ADD COLUMN IF NOT EXISTS). Без DROP / DELETE / TRUNCATE / USE. Повторний запуск нічого не змінює.
-- Код працює й до виконання міграції (без профілю — лише кукі й сесія).
-- Виконати у phpMyAdmin → база сайту → «Імпорт» цього файлу.
-- =====================================================================

SET NAMES utf8mb4;
SET @db = DATABASE();

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE users ADD COLUMN ui_lang VARCHAR(10) NULL', 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'users' AND COLUMN_NAME = 'ui_lang');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
