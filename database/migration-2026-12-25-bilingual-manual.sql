-- AI LAB HUB — дві мови (UA / EN) без автоперекладу, 2026-12-25 (№ 50).
-- Лише INSERT і UPDATE: потрібні таблиці й колонки вже є (№ 47). Нічого не видаляє. Повторний запуск безпечний.
-- Запускати у phpMyAdmin у базі сайту ДО завантаження коду.

-- 1. EN-тексти, що лежать лише в старих колонках *_en, — у таблиці перекладів (їх читає сайт і CRM).
INSERT INTO product_translations (product_id, field_name, lang, translated_text, source)
SELECT p.id, 'short_description', 'en', p.short_description_en, 'manual' FROM products p
 WHERE COALESCE(p.short_description_en, '') <> ''
ON DUPLICATE KEY UPDATE translated_text = IF(product_translations.translated_text = '', VALUES(translated_text), product_translations.translated_text);
INSERT INTO product_translations (product_id, field_name, lang, translated_text, source)
SELECT p.id, 'full_description', 'en', p.full_description_en, 'manual' FROM products p
 WHERE COALESCE(p.full_description_en, '') <> ''
ON DUPLICATE KEY UPDATE translated_text = IF(product_translations.translated_text = '', VALUES(translated_text), product_translations.translated_text);
INSERT INTO product_translations (product_id, field_name, lang, translated_text, source)
SELECT p.id, 'main_features', 'en', p.main_features_en, 'manual' FROM products p
 WHERE COALESCE(p.main_features_en, '') <> ''
ON DUPLICATE KEY UPDATE translated_text = IF(product_translations.translated_text = '', VALUES(translated_text), product_translations.translated_text);
INSERT INTO product_translations (product_id, field_name, lang, translated_text, source)
SELECT p.id, 'target_audience', 'en', p.target_audience_en, 'manual' FROM products p
 WHERE COALESCE(p.target_audience_en, '') <> ''
ON DUPLICATE KEY UPDATE translated_text = IF(product_translations.translated_text = '', VALUES(translated_text), product_translations.translated_text);
INSERT INTO pricing_plan_translations (plan_id, field_name, lang, translated_text, source)
SELECT p.id, 'plan_name', 'en', p.plan_name_en, 'manual' FROM pricing_plans p
 WHERE COALESCE(p.plan_name_en, '') <> ''
ON DUPLICATE KEY UPDATE translated_text = IF(pricing_plan_translations.translated_text = '', VALUES(translated_text), pricing_plan_translations.translated_text);
INSERT INTO pricing_plan_translations (plan_id, field_name, lang, translated_text, source)
SELECT p.id, 'description', 'en', p.description_en, 'manual' FROM pricing_plans p
 WHERE COALESCE(p.description_en, '') <> ''
ON DUPLICATE KEY UPDATE translated_text = IF(pricing_plan_translations.translated_text = '', VALUES(translated_text), pricing_plan_translations.translated_text);

-- 2. Хеш українського тексту поруч з EN — щоб CRM показувала «EN застаріла», коли український потім змінять.
UPDATE product_translations t JOIN products p ON p.id = t.product_id
   SET t.source_hash = SHA1(CONVERT(COALESCE(CASE t.field_name
         WHEN 'short_description' THEN p.short_description WHEN 'full_description' THEN p.full_description
         WHEN 'main_features' THEN p.main_features WHEN 'target_audience' THEN p.target_audience END, '') USING utf8mb4)),
       t.updated_at = t.updated_at
 WHERE t.lang = 'en' AND t.translated_text <> '' AND COALESCE(t.source_hash, '') = '';

-- 3. Чотири підкатегорії без англійської назви.
UPDATE subcategories SET name_en = 'Music Education' WHERE slug = 'music-education' AND COALESCE(name_en, '') = '';
UPDATE subcategories SET name_en = 'Tools for Teachers' WHERE slug = 'teacher-tools' AND COALESCE(name_en, '') = '';
UPDATE subcategories SET name_en = 'Grooming & Veterinary Services' WHERE slug = 'pet-grooming-vet' AND COALESCE(name_en, '') = '';
UPDATE subcategories SET name_en = 'Tattoo Design' WHERE slug = 'tattoo-design' AND COALESCE(name_en, '') = '';
