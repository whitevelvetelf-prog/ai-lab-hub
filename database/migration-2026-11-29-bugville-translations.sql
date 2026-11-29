-- =====================================================================
-- AI LAB HUB — міграція 2026-11-29 (Багвіль, № 43): переклад гри на мови інтерфейсу сайту (UA → EN).
--   * bv_translations — кеш перекладів текстів гри (сторінки, сцени, повідомлення). Та сама схема, що й
--     ui_translations / product_translations (app/translation-cache.php): автопереклад кешується з source='auto',
--     виправлений вручну рядок (source='manual') автопереклад ніколи не перезаписує.
--     Ключ — sha1(текст українською), бо тексти гри складаються з шаблонів і даних (рівні, сцени, звання).
-- Лише CREATE TABLE IF NOT EXISTS. Без FOREIGN KEY, DROP, DELETE, TRUNCATE, USE.
-- =====================================================================

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS bv_translations (
    text_hash        CHAR(40)        NOT NULL,                 -- sha1(оригінал українською, без крайових пробілів)
    lang             VARCHAR(5)      NOT NULL,                 -- мова перекладу (config/languages.php, крім uk)
    source_text      MEDIUMTEXT      NOT NULL,                 -- оригінал (для вичитки й ручних виправлень)
    translated_text  MEDIUMTEXT      NOT NULL,
    source           ENUM('auto','manual') NOT NULL DEFAULT 'auto',
    updated_at       TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (text_hash, lang)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Перевірка: 1
-- SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bv_translations';
