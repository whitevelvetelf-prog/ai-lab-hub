-- Підкатегорії без EN-назви, знайдені на проді 2026-12-25.
SET NAMES utf8mb4;
UPDATE subcategories SET name_en = 'Tutoring' WHERE slug = 'tutoring' AND COALESCE(name_en, '') = '';
UPDATE subcategories SET name_en = 'Houseplants' WHERE slug = 'houseplants' AND COALESCE(name_en, '') = '';
UPDATE subcategories SET name_en = 'Garden' WHERE slug = 'garden' AND COALESCE(name_en, '') = '';


-- AI LAB HUB — EN для продуктів, у яких на проді бракувало частини полів (фільтр CRM «Без EN»), 2026-12-25.
-- Лише INSERT, продукти за назвою; наявні EN-тексти не змінюються. Повторний запуск безпечний.

INSERT INTO product_translations (product_id, field_name, lang, translated_text, source, source_hash)
SELECT p.id, 'full_description', 'en', 'Play.ht turns articles and blog posts into natural-sounding audio so that readers can listen instead of reading. It supports a wide range of voices and languages for different kinds of content.', 'manual', SHA1(CONVERT(COALESCE(p.full_description, '') USING utf8mb4))
  FROM products p WHERE p.name = 'Play.ht' AND COALESCE(p.full_description, '') <> ''
   AND NOT EXISTS (SELECT 1 FROM product_translations x WHERE x.product_id = p.id AND x.lang = 'en' AND x.field_name = 'full_description');
INSERT INTO product_translations (product_id, field_name, lang, translated_text, source, source_hash)
SELECT p.id, 'main_features', 'en', 'Text-to-speech for articles and blogs\nA wide choice of voices and languages\nReady-made audio to embed on a website', 'manual', SHA1(CONVERT(COALESCE(p.main_features, '') USING utf8mb4))
  FROM products p WHERE p.name = 'Play.ht' AND COALESCE(p.main_features, '') <> ''
   AND NOT EXISTS (SELECT 1 FROM product_translations x WHERE x.product_id = p.id AND x.lang = 'en' AND x.field_name = 'main_features');
INSERT INTO product_translations (product_id, field_name, lang, translated_text, source, source_hash)
SELECT p.id, 'target_audience', 'en', 'Blog and website publishers adding audio versions of their articles', 'manual', SHA1(CONVERT(COALESCE(p.target_audience, '') USING utf8mb4))
  FROM products p WHERE p.name = 'Play.ht' AND COALESCE(p.target_audience, '') <> ''
   AND NOT EXISTS (SELECT 1 FROM product_translations x WHERE x.product_id = p.id AND x.lang = 'en' AND x.field_name = 'target_audience');
INSERT INTO pricing_plan_translations (plan_id, field_name, lang, translated_text, source)
SELECT pp.id, 'description', 'en', 'limited characters per month', 'manual' FROM pricing_plans pp JOIN products p ON p.id = pp.product_id
 WHERE p.name = 'Play.ht' AND pp.plan_name = 'Free' AND COALESCE(pp.description, '') <> ''
   AND NOT EXISTS (SELECT 1 FROM pricing_plan_translations x WHERE x.plan_id = pp.id AND x.lang = 'en' AND x.field_name = 'description');
INSERT INTO pricing_plan_translations (plan_id, field_name, lang, translated_text, source)
SELECT pp.id, 'description', 'en', 'more characters and voices', 'manual' FROM pricing_plans pp JOIN products p ON p.id = pp.product_id
 WHERE p.name = 'Play.ht' AND pp.plan_name = 'Creator' AND COALESCE(pp.description, '') <> ''
   AND NOT EXISTS (SELECT 1 FROM pricing_plan_translations x WHERE x.plan_id = pp.id AND x.lang = 'en' AND x.field_name = 'description');
INSERT INTO product_translations (product_id, field_name, lang, translated_text, source, source_hash)
SELECT p.id, 'full_description', 'en', 'Ellipsis manages infrastructure, permissions and budgets for AI agents in the cloud. It offers custom code review on GitHub with automatic comments, full session transparency and zero code retention once the work is finished.', 'manual', SHA1(CONVERT(COALESCE(p.full_description, '') USING utf8mb4))
  FROM products p WHERE p.name = 'Ellipsis' AND COALESCE(p.full_description, '') <> ''
   AND NOT EXISTS (SELECT 1 FROM product_translations x WHERE x.product_id = p.id AND x.lang = 'en' AND x.field_name = 'full_description');
INSERT INTO product_translations (product_id, field_name, lang, translated_text, source, source_hash)
SELECT p.id, 'main_features', 'en', 'Isolated cloud sessions for AI agents\nCustom AI code review on GitHub\nFull transparency and an activity log\nZero code retention after a session', 'manual', SHA1(CONVERT(COALESCE(p.main_features, '') USING utf8mb4))
  FROM products p WHERE p.name = 'Ellipsis' AND COALESCE(p.main_features, '') <> ''
   AND NOT EXISTS (SELECT 1 FROM product_translations x WHERE x.product_id = p.id AND x.lang = 'en' AND x.field_name = 'main_features');
INSERT INTO product_translations (product_id, field_name, lang, translated_text, source, source_hash)
SELECT p.id, 'target_audience', 'en', 'Teams and developers automating development with AI agents', 'manual', SHA1(CONVERT(COALESCE(p.target_audience, '') USING utf8mb4))
  FROM products p WHERE p.name = 'Ellipsis' AND COALESCE(p.target_audience, '') <> ''
   AND NOT EXISTS (SELECT 1 FROM product_translations x WHERE x.product_id = p.id AND x.lang = 'en' AND x.field_name = 'target_audience');
INSERT INTO pricing_plan_translations (plan_id, field_name, lang, translated_text, source)
SELECT pp.id, 'description', 'en', 'for individual developers with a Claude Code/Codex subscription', 'manual' FROM pricing_plans pp JOIN products p ON p.id = pp.product_id
 WHERE p.name = 'Ellipsis' AND pp.plan_name = 'Free' AND COALESCE(pp.description, '') <> ''
   AND NOT EXISTS (SELECT 1 FROM pricing_plan_translations x WHERE x.plan_id = pp.id AND x.lang = 'en' AND x.field_name = 'description');
INSERT INTO pricing_plan_translations (plan_id, field_name, lang, translated_text, source)
SELECT pp.id, 'description', 'en', 'pay per token + 10% platform fee', 'manual' FROM pricing_plans pp JOIN products p ON p.id = pp.product_id
 WHERE p.name = 'Ellipsis' AND pp.plan_name = 'Managed SaaS' AND COALESCE(pp.description, '') <> ''
   AND NOT EXISTS (SELECT 1 FROM pricing_plan_translations x WHERE x.plan_id = pp.id AND x.lang = 'en' AND x.field_name = 'description');
INSERT INTO product_translations (product_id, field_name, lang, translated_text, source, source_hash)
SELECT p.id, 'full_description', 'en', 'Tidio offers Lyro, an AI agent trained on a company’s verified data sources that answers customer requests in natural language while keeping the brand’s tone. It includes a help desk, live chat, Flows automation and more than 120 integrations (Shopify, HubSpot, Zendesk).', 'manual', SHA1(CONVERT(COALESCE(p.full_description, '') USING utf8mb4))
  FROM products p WHERE p.name = 'Tidio' AND COALESCE(p.full_description, '') <> ''
   AND NOT EXISTS (SELECT 1 FROM product_translations x WHERE x.product_id = p.id AND x.lang = 'en' AND x.field_name = 'full_description');
INSERT INTO product_translations (product_id, field_name, lang, translated_text, source, source_hash)
SELECT p.id, 'main_features', 'en', 'Lyro AI agent with human-like answers\nHelp desk and ticketing system\nFlows automation for leads and sales\n120+ ready-made integrations', 'manual', SHA1(CONVERT(COALESCE(p.main_features, '') USING utf8mb4))
  FROM products p WHERE p.name = 'Tidio' AND COALESCE(p.main_features, '') <> ''
   AND NOT EXISTS (SELECT 1 FROM product_translations x WHERE x.product_id = p.id AND x.lang = 'en' AND x.field_name = 'main_features');
INSERT INTO product_translations (product_id, field_name, lang, translated_text, source, source_hash)
SELECT p.id, 'target_audience', 'en', 'Small and medium-sized businesses automating customer support', 'manual', SHA1(CONVERT(COALESCE(p.target_audience, '') USING utf8mb4))
  FROM products p WHERE p.name = 'Tidio' AND COALESCE(p.target_audience, '') <> ''
   AND NOT EXISTS (SELECT 1 FROM product_translations x WHERE x.product_id = p.id AND x.lang = 'en' AND x.field_name = 'target_audience');
INSERT INTO pricing_plan_translations (plan_id, field_name, lang, translated_text, source)
SELECT pp.id, 'description', 'en', '50 Lyro conversations, 100 Flows visitors', 'manual' FROM pricing_plans pp JOIN products p ON p.id = pp.product_id
 WHERE p.name = 'Tidio' AND pp.plan_name = 'Free' AND COALESCE(pp.description, '') <> ''
   AND NOT EXISTS (SELECT 1 FROM pricing_plan_translations x WHERE x.plan_id = pp.id AND x.lang = 'en' AND x.field_name = 'description');
INSERT INTO pricing_plan_translations (plan_id, field_name, lang, translated_text, source)
SELECT pp.id, 'description', 'en', '100 billable conversations, basic analytics', 'manual' FROM pricing_plans pp JOIN products p ON p.id = pp.product_id
 WHERE p.name = 'Tidio' AND pp.plan_name = 'Starter' AND COALESCE(pp.description, '') <> ''
   AND NOT EXISTS (SELECT 1 FROM pricing_plan_translations x WHERE x.plan_id = pp.id AND x.lang = 'en' AND x.field_name = 'description');
INSERT INTO pricing_plan_translations (plan_id, field_name, lang, translated_text, source)
SELECT pp.id, 'description', 'en', 'from 250 conversations, advanced analytics', 'manual' FROM pricing_plans pp JOIN products p ON p.id = pp.product_id
 WHERE p.name = 'Tidio' AND pp.plan_name = 'Growth' AND COALESCE(pp.description, '') <> ''
   AND NOT EXISTS (SELECT 1 FROM pricing_plan_translations x WHERE x.plan_id = pp.id AND x.lang = 'en' AND x.field_name = 'description');
INSERT INTO pricing_plan_translations (plan_id, field_name, lang, translated_text, source)
SELECT pp.id, 'description', 'en', 'from 300/month + usage-based billing, dedicated manager', 'manual' FROM pricing_plans pp JOIN products p ON p.id = pp.product_id
 WHERE p.name = 'Tidio' AND pp.plan_name = 'Plus' AND COALESCE(pp.description, '') <> ''
   AND NOT EXISTS (SELECT 1 FROM pricing_plan_translations x WHERE x.plan_id = pp.id AND x.lang = 'en' AND x.field_name = 'description');

SELECT 'EN для Play.ht, Ellipsis і Tidio додано' AS result;
