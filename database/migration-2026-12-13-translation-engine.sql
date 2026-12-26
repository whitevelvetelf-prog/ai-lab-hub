-- =====================================================================
-- AI LAB HUB — міграція 2026-12-13 (№ 47): автопереклад сайту через Gemini (запасний — Google Translate).
--   * languages               — довідник мов (код, назва рідною мовою, ltr/rtl, прапорець «увімкнена»); 86 мов,
--                               увімкнені лише uk і en. Решта вмикається в адмінці crm-translations.php без зміни коду.
--   * translation_queue       — черга текстів на переклад (відвідувач не чекає на API: нема перекладу → у чергу).
--   * translation_glossary    — терміни, що не перекладаються або мають фіксований переклад (редагується в адмінці).
--   * translation_usage_log   — журнал витрат: провайдер, мова, тексти, символи, токени, помилки.
--   * blog_translations       — машинний переклад статей блогу для мов, яких нема окремим .md-файлом.
--   * source_hash (CHAR 40)   — sha1 оригіналу в наявних таблицях перекладів: змінився оригінал → переклад застарілий
--                               і текст іде в чергу. Старі рядки мають NULL і вважаються актуальними.
-- Безпечно й ідемпотентно: лише CREATE TABLE IF NOT EXISTS, INSERT IGNORE і ADD COLUMN з перевіркою через
-- information_schema (MySQL 8 не має ADD COLUMN IF NOT EXISTS). Без DROP / DELETE / TRUNCATE / USE / FOREIGN KEY / ENUM.
-- Виконати у phpMyAdmin → база сайту → «Імпорт» цього файлу. Повторний запуск нічого не змінює.
-- =====================================================================

SET NAMES utf8mb4;
SET @db = DATABASE();

CREATE TABLE IF NOT EXISTS languages (
    code         VARCHAR(5)   NOT NULL,
    name_native  VARCHAR(60)  NOT NULL,
    name_en      VARCHAR(60)  NOT NULL,
    dir          VARCHAR(3)   NOT NULL DEFAULT 'ltr',
    switch_label VARCHAR(10)  NULL,
    google_code  VARCHAR(10)  NULL,
    is_enabled   TINYINT(1)   NOT NULL DEFAULT 0,
    sort_order   SMALLINT     NOT NULL DEFAULT 100,
    updated_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (code),
    KEY idx_languages_enabled (is_enabled, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS translation_queue (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tbl          VARCHAR(64)  NOT NULL,
    item_key     VARCHAR(191) NOT NULL,
    keys_json    VARCHAR(500) NOT NULL,
    lang         VARCHAR(5)   NOT NULL,
    source_lang  VARCHAR(5)   NOT NULL,
    source_text  MEDIUMTEXT   NOT NULL,
    source_hash  CHAR(40)     NOT NULL,
    format       VARCHAR(10)  NOT NULL DEFAULT 'text',
    hint         VARCHAR(255) NULL,
    status       VARCHAR(10)  NOT NULL DEFAULT 'pending',
    attempts     TINYINT UNSIGNED NOT NULL DEFAULT 0,
    last_error   VARCHAR(500) NULL,
    created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uniq_tq_item (tbl, item_key, lang),
    KEY idx_tq_status (status, lang, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS translation_glossary (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    term         VARCHAR(150) NOT NULL,
    lang         VARCHAR(5)   NOT NULL DEFAULT '*',
    translation  VARCHAR(150) NULL,
    note         VARCHAR(255) NULL,
    is_active    TINYINT(1)   NOT NULL DEFAULT 1,
    updated_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uniq_glossary_term (term, lang)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS translation_usage_log (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    run_id        VARCHAR(20)  NULL,
    provider      VARCHAR(20)  NOT NULL,
    model         VARCHAR(60)  NULL,
    lang          VARCHAR(5)   NOT NULL,
    texts         INT UNSIGNED NOT NULL DEFAULT 0,
    chars         INT UNSIGNED NOT NULL DEFAULT 0,
    input_tokens  INT UNSIGNED NOT NULL DEFAULT 0,
    output_tokens INT UNSIGNED NOT NULL DEFAULT 0,
    ok            TINYINT(1)   NOT NULL DEFAULT 1,
    error         VARCHAR(500) NULL,
    PRIMARY KEY (id),
    KEY idx_tul_created (created_at),
    KEY idx_tul_lang (lang, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS blog_translations (
    slug         VARCHAR(150) NOT NULL,
    lang         VARCHAR(5)   NOT NULL,
    title        VARCHAR(500) NOT NULL,
    description  TEXT         NULL,
    html         MEDIUMTEXT   NOT NULL,
    source_hash  CHAR(40)     NULL,
    source       VARCHAR(10)  NOT NULL DEFAULT 'auto',
    updated_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (slug, lang)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- source_hash у наявних таблицях перекладів (кожна — окремо, з перевіркою).
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE ui_translations ADD COLUMN source_hash CHAR(40) NULL', 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'ui_translations' AND COLUMN_NAME = 'source_hash');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE product_translations ADD COLUMN source_hash CHAR(40) NULL', 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'product_translations' AND COLUMN_NAME = 'source_hash');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE pricing_plan_translations ADD COLUMN source_hash CHAR(40) NULL', 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'pricing_plan_translations' AND COLUMN_NAME = 'source_hash');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE ad_creative_translations ADD COLUMN source_hash CHAR(40) NULL', 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'ad_creative_translations' AND COLUMN_NAME = 'source_hash');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE mp_listing_translations ADD COLUMN source_hash CHAR(40) NULL', 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'mp_listing_translations' AND COLUMN_NAME = 'source_hash');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Глосарій: lang '*' — для всіх мов; translation NULL — не перекладати (лишити як є).
INSERT IGNORE INTO translation_glossary (term, lang, translation, note) VALUES
('AI LAB HUB', '*', NULL, 'Назва сайту'),
('Marketplace', '*', NULL, 'Назва розділу сайту'),
('Bugville', '*', NULL, 'Назва гри'),
('Багвіль', '*', 'Bugville', 'Назва гри в усіх відмінках (Багвілю, Багвілі) — Bugville'),
('Еля', '*', 'Elya', 'Асистентка, у будь-якому відмінку (Елі, Елю, Елею) — Elya; ніколи не Eli'),
('Елеонора', '*', 'Eleonora', 'Повне ім''я асистентки'),
('Монобанка', '*', 'monobank', 'Назва банку (банка — збір)');

-- Підписи списку мов (нові ключі app/translations.php: lang_search, lang_none) — англійською вручну.
INSERT IGNORE INTO ui_translations (key_name, lang, translated_text, source) VALUES
('lang_search', 'en', 'Search language', 'manual'),
('lang_none', 'en', 'No such language', 'manual'),
('err404_title', 'en', 'Page not found', 'manual'),
('err404_text', 'en', 'The address may contain a typo, or the page has moved. Try starting from the home page or the catalog.', 'manual'),
('err404_home', 'en', 'Home', 'manual'),
('err404_catalog', 'en', 'Go to catalog', 'manual'),
('account_crm_translations_link', 'en', 'Site translation: languages, queue, costs', 'manual');

-- Мови: code, name_native, name_en, dir, switch_label, google_code, is_enabled, sort_order.
INSERT IGNORE INTO languages (code, name_native, name_en, dir, switch_label, google_code, is_enabled, sort_order) VALUES
('uk', 'Українська', 'Ukrainian', 'ltr', 'UA', 'uk', 1, 1),
('en', 'English', 'English', 'ltr', 'EN', 'en', 1, 2),
('de', 'Deutsch', 'German', 'ltr', 'DE', 'de', 0, 10),
('fr', 'Français', 'French', 'ltr', 'FR', 'fr', 0, 11),
('es', 'Español', 'Spanish', 'ltr', 'ES', 'es', 0, 12),
('it', 'Italiano', 'Italian', 'ltr', 'IT', 'it', 0, 13),
('pt', 'Português', 'Portuguese', 'ltr', 'PT', 'pt', 0, 14),
('pl', 'Polski', 'Polish', 'ltr', 'PL', 'pl', 0, 15),
('cs', 'Čeština', 'Czech', 'ltr', 'CS', 'cs', 0, 16),
('sk', 'Slovenčina', 'Slovak', 'ltr', 'SK', 'sk', 0, 17),
('sl', 'Slovenščina', 'Slovenian', 'ltr', 'SL', 'sl', 0, 18),
('hr', 'Hrvatski', 'Croatian', 'ltr', 'HR', 'hr', 0, 19),
('sr', 'Српски', 'Serbian', 'ltr', 'SR', 'sr', 0, 20),
('bs', 'Bosanski', 'Bosnian', 'ltr', 'BS', 'bs', 0, 21),
('bg', 'Български', 'Bulgarian', 'ltr', 'BG', 'bg', 0, 22),
('mk', 'Македонски', 'Macedonian', 'ltr', 'MK', 'mk', 0, 23),
('ro', 'Română', 'Romanian', 'ltr', 'RO', 'ro', 0, 24),
('hu', 'Magyar', 'Hungarian', 'ltr', 'HU', 'hu', 0, 25),
('el', 'Ελληνικά', 'Greek', 'ltr', 'EL', 'el', 0, 26),
('tr', 'Türkçe', 'Turkish', 'ltr', 'TR', 'tr', 0, 27),
('nl', 'Nederlands', 'Dutch', 'ltr', 'NL', 'nl', 0, 28),
('sv', 'Svenska', 'Swedish', 'ltr', 'SV', 'sv', 0, 29),
('da', 'Dansk', 'Danish', 'ltr', 'DA', 'da', 0, 30),
('no', 'Norsk', 'Norwegian', 'ltr', 'NO', 'no', 0, 31),
('fi', 'Suomi', 'Finnish', 'ltr', 'FI', 'fi', 0, 32),
('et', 'Eesti', 'Estonian', 'ltr', 'ET', 'et', 0, 33),
('lv', 'Latviešu', 'Latvian', 'ltr', 'LV', 'lv', 0, 34),
('lt', 'Lietuvių', 'Lithuanian', 'ltr', 'LT', 'lt', 0, 35),
('is', 'Íslenska', 'Icelandic', 'ltr', 'IS', 'is', 0, 36),
('ga', 'Gaeilge', 'Irish', 'ltr', 'GA', 'ga', 0, 37),
('cy', 'Cymraeg', 'Welsh', 'ltr', 'CY', 'cy', 0, 38),
('mt', 'Malti', 'Maltese', 'ltr', 'MT', 'mt', 0, 39),
('lb', 'Lëtzebuergesch', 'Luxembourgish', 'ltr', 'LB', 'lb', 0, 40),
('sq', 'Shqip', 'Albanian', 'ltr', 'SQ', 'sq', 0, 41),
('ca', 'Català', 'Catalan', 'ltr', 'CA', 'ca', 0, 42),
('eu', 'Euskara', 'Basque', 'ltr', 'EU', 'eu', 0, 43),
('gl', 'Galego', 'Galician', 'ltr', 'GL', 'gl', 0, 44),
('be', 'Беларуская', 'Belarusian', 'ltr', 'BE', 'be', 0, 45),
('ka', 'ქართული', 'Georgian', 'ltr', 'KA', 'ka', 0, 46),
('hy', 'Հայերեն', 'Armenian', 'ltr', 'HY', 'hy', 0, 47),
('az', 'Azərbaycan', 'Azerbaijani', 'ltr', 'AZ', 'az', 0, 48),
('kk', 'Қазақ тілі', 'Kazakh', 'ltr', 'KK', 'kk', 0, 49),
('uz', 'Oʻzbekcha', 'Uzbek', 'ltr', 'UZ', 'uz', 0, 50),
('ky', 'Кыргызча', 'Kyrgyz', 'ltr', 'KY', 'ky', 0, 51),
('tg', 'Тоҷикӣ', 'Tajik', 'ltr', 'TG', 'tg', 0, 52),
('tk', 'Türkmençe', 'Turkmen', 'ltr', 'TK', 'tk', 0, 53),
('mn', 'Монгол', 'Mongolian', 'ltr', 'MN', 'mn', 0, 54),
('ar', 'العربية', 'Arabic', 'rtl', 'AR', 'ar', 0, 60),
('he', 'עברית', 'Hebrew', 'rtl', 'HE', 'iw', 0, 61),
('fa', 'فارسی', 'Persian', 'rtl', 'FA', 'fa', 0, 62),
('ur', 'اردو', 'Urdu', 'rtl', 'UR', 'ur', 0, 63),
('ps', 'پښتو', 'Pashto', 'rtl', 'PS', 'ps', 0, 64),
('ku', 'Kurdî', 'Kurdish (Kurmanji)', 'ltr', 'KU', 'ku', 0, 65),
('hi', 'हिन्दी', 'Hindi', 'ltr', 'HI', 'hi', 0, 70),
('bn', 'বাংলা', 'Bengali', 'ltr', 'BN', 'bn', 0, 71),
('pa', 'ਪੰਜਾਬੀ', 'Punjabi', 'ltr', 'PA', 'pa', 0, 72),
('gu', 'ગુજરાતી', 'Gujarati', 'ltr', 'GU', 'gu', 0, 73),
('mr', 'मराठी', 'Marathi', 'ltr', 'MR', 'mr', 0, 74),
('ta', 'தமிழ்', 'Tamil', 'ltr', 'TA', 'ta', 0, 75),
('te', 'తెలుగు', 'Telugu', 'ltr', 'TE', 'te', 0, 76),
('kn', 'ಕನ್ನಡ', 'Kannada', 'ltr', 'KN', 'kn', 0, 77),
('ml', 'മലയാളം', 'Malayalam', 'ltr', 'ML', 'ml', 0, 78),
('si', 'සිංහල', 'Sinhala', 'ltr', 'SI', 'si', 0, 79),
('ne', 'नेपाली', 'Nepali', 'ltr', 'NE', 'ne', 0, 80),
('zh-CN', '简体中文', 'Chinese (Simplified)', 'ltr', '中文', 'zh-CN', 0, 90),
('zh-TW', '繁體中文', 'Chinese (Traditional)', 'ltr', '繁中', 'zh-TW', 0, 91),
('ja', '日本語', 'Japanese', 'ltr', 'JA', 'ja', 0, 92),
('ko', '한국어', 'Korean', 'ltr', 'KO', 'ko', 0, 93),
('vi', 'Tiếng Việt', 'Vietnamese', 'ltr', 'VI', 'vi', 0, 94),
('th', 'ไทย', 'Thai', 'ltr', 'TH', 'th', 0, 95),
('id', 'Bahasa Indonesia', 'Indonesian', 'ltr', 'ID', 'id', 0, 96),
('ms', 'Bahasa Melayu', 'Malay', 'ltr', 'MS', 'ms', 0, 97),
('fil', 'Filipino', 'Filipino', 'ltr', 'FIL', 'tl', 0, 98),
('km', 'ខ្មែរ', 'Khmer', 'ltr', 'KM', 'km', 0, 99),
('lo', 'ລາວ', 'Lao', 'ltr', 'LO', 'lo', 0, 100),
('my', 'မြန်မာ', 'Burmese', 'ltr', 'MY', 'my', 0, 101),
('sw', 'Kiswahili', 'Swahili', 'ltr', 'SW', 'sw', 0, 110),
('am', 'አማርኛ', 'Amharic', 'ltr', 'AM', 'am', 0, 111),
('yo', 'Yorùbá', 'Yoruba', 'ltr', 'YO', 'yo', 0, 112),
('ig', 'Igbo', 'Igbo', 'ltr', 'IG', 'ig', 0, 113),
('ha', 'Hausa', 'Hausa', 'ltr', 'HA', 'ha', 0, 114),
('zu', 'isiZulu', 'Zulu', 'ltr', 'ZU', 'zu', 0, 115),
('xh', 'isiXhosa', 'Xhosa', 'ltr', 'XH', 'xh', 0, 116),
('af', 'Afrikaans', 'Afrikaans', 'ltr', 'AF', 'af', 0, 117),
('so', 'Soomaali', 'Somali', 'ltr', 'SO', 'so', 0, 118),
('eo', 'Esperanto', 'Esperanto', 'ltr', 'EO', 'eo', 0, 120);

-- Контроль: SELECT COUNT(*), SUM(is_enabled) FROM languages;  -- очікується 86 і 2
