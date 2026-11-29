-- =====================================================================
-- AI LAB HUB — міграція 2026-11-29 (Багвіль, № 44): bv_translations.source — VARCHAR замість ENUM.
--   Правило гри (власниця, 2026-11-23): режими й статуси — VARCHAR + перевірка в PHP, без ENUM
--   (tests/bugville-core-tests.php). Міграція № 43 створила source як ENUM('auto','manual') — виправляємо.
--   Значення ті самі: 'auto' / 'manual' (пише лише app/bugville/bv-i18n.php). Дані не змінюються.
-- Лише ALTER TABLE … MODIFY. Без FOREIGN KEY, DROP, DELETE, TRUNCATE, USE.
-- =====================================================================

SET NAMES utf8mb4;

ALTER TABLE bv_translations MODIFY source VARCHAR(10) NOT NULL DEFAULT 'auto';
