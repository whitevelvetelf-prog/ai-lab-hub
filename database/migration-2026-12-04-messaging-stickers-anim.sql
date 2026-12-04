-- =====================================================================
-- AI LAB HUB — міграція 2026-12-04 (Marketplace, № 45): анімовані стікери в повідомленнях — EN-написи.
-- UA-тексти — app/translations.php. Таблиць і колонок не додає: стікер зберігається в mp_messages.body як «[[sticker:elya/<id>]]»,
-- картинки — public/assets/stickers/elya/<id>.webp (+ .png постер, .thumb.png мініатюра).
-- Безпечно й ідемпотентно: лише INSERT IGNORE. DROP / DELETE / TRUNCATE / UPDATE немає.
-- Виконати у phpMyAdmin → база gu621051_ailabhublive → Імпорт цього файлу.
-- =====================================================================

SET NAMES utf8mb4;

INSERT IGNORE INTO ui_translations (key_name, lang, translated_text, source) VALUES
('msg_stickers_anim', 'en', 'Animated stickers', 'manual'),
('msg_sticker_hello_ua_silver', 'en', 'Вітаю! (Hello)', 'manual'),
('msg_sticker_hello_ua_black', 'en', 'Вітаю! (Hello)', 'manual'),
('msg_sticker_thanks_ua_silver', 'en', 'Дякую! (Thank you)', 'manual'),
('msg_sticker_thanks_ua_black', 'en', 'Дякую! (Thank you)', 'manual'),
('msg_sticker_ok_silver', 'en', 'OK!', 'manual'),
('msg_sticker_ok_black', 'en', 'OK!', 'manual'),
('msg_sticker_hello_en_silver', 'en', 'Hello!', 'manual'),
('msg_sticker_hello_en_black', 'en', 'Hello!', 'manual'),
('msg_sticker_thanks_en_silver', 'en', 'Thank you!', 'manual'),
('msg_sticker_thanks_en_black', 'en', 'Thank you!', 'manual'),
('msg_sticker_flask_smile', 'en', 'Smile', 'manual'),
('msg_sticker_flask_heart', 'en', 'With love', 'manual'),
('msg_sticker_flask_thanks_ua', 'en', 'Дякую! (Thank you)', 'manual'),
('msg_sticker_flask_thanks_en', 'en', 'Thank you!', 'manual');

-- Контроль (очікуване — у дужках):
--   SELECT COUNT(*) FROM ui_translations WHERE lang = 'en' AND (key_name LIKE 'msg\_sticker\_%\_silver' OR key_name LIKE 'msg\_sticker\_%\_black' OR key_name LIKE 'msg\_sticker\_flask\_%' OR key_name = 'msg_stickers_anim');  -- 15
