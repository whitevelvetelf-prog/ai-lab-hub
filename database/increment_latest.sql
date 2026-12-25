-- AI LAB HUB — правки англійських описів продуктів (зміст і термінологія) + EN для «Crochet Patterns AI».
-- Лише UPDATE / INSERT, продукти за назвою. Повторний запуск нічого не змінює. Запускати ПІСЛЯ міграції № 50.
SET NAMES utf8mb4;

UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'There is no free plan, and the program is organized via Discord.', 'There is no free plan; you work with it through Discord.'), t.source = 'manual'
 WHERE p.name = 'Midjourney' AND t.lang = 'en' AND INSTR(t.translated_text, 'There is no free plan, and the program is organized via Discord.') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'on higher tariffs', 'on higher plans'), t.source = 'manual'
 WHERE p.name = 'Midjourney' AND t.lang = 'en' AND INSTR(t.translated_text, 'on higher tariffs') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'for beauty salons and masters - manages client registration', 'for beauty salons and beauty professionals: manages client bookings'), t.source = 'manual'
 WHERE p.name = 'ProBeauty AI' AND t.lang = 'en' AND INSTR(t.translated_text, 'for beauty salons and masters - manages client registration') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'individual artists', 'independent beauty professionals'), t.source = 'manual'
 WHERE p.name = 'ProBeauty AI' AND t.lang = 'en' AND INSTR(t.translated_text, 'individual artists') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'appointment with masters and salons 24/7', 'booking with stylists and salons 24/7'), t.source = 'manual'
 WHERE p.name = 'Booksy' AND t.lang = 'en' AND INSTR(t.translated_text, 'appointment with masters and salons 24/7') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'Nearby masters directory with reviews', 'Directory of nearby stylists with reviews'), t.source = 'manual'
 WHERE p.name = 'Booksy' AND t.lang = 'en' AND INSTR(t.translated_text, 'Nearby masters directory with reviews') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'Schedule management for masters', 'Schedule management for stylists'), t.source = 'manual'
 WHERE p.name = 'Booksy' AND t.lang = 'en' AND INSTR(t.translated_text, 'Schedule management for masters') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'Clients looking for a master and masters/salons themselves', 'Clients looking for a stylist, as well as stylists and salons themselves'), t.source = 'manual'
 WHERE p.name = 'Booksy' AND t.lang = 'en' AND INSTR(t.translated_text, 'Clients looking for a master and masters/salons themselves') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'Find independent beauty masters near you', 'Find independent beauty professionals near you'), t.source = 'manual'
 WHERE p.name = 'StyleSeat' AND t.lang = 'en' AND INSTR(t.translated_text, 'Find independent beauty masters near you') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'Masters'' reviews and portfolios', 'Reviews and portfolios of professionals'), t.source = 'manual'
 WHERE p.name = 'StyleSeat' AND t.lang = 'en' AND INSTR(t.translated_text, 'Masters'' reviews and portfolios') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'Client base management for masters', 'Client base management for professionals'), t.source = 'manual'
 WHERE p.name = 'StyleSeat' AND t.lang = 'en' AND INSTR(t.translated_text, 'Client base management for masters') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'segmented mailings to clients', 'segmented emails to clients'), t.source = 'manual'
 WHERE p.name = 'Salon Booking System' AND t.lang = 'en' AND INSTR(t.translated_text, 'segmented mailings to clients') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'Segmented mailings to customers', 'Segmented emails to clients'), t.source = 'manual'
 WHERE p.name = 'Salon Booking System' AND t.lang = 'en' AND INSTR(t.translated_text, 'Segmented mailings to customers') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'without registering for complicated tariffs', 'without signing up for complicated plans'), t.source = 'manual'
 WHERE p.name = 'Treblo (Sonauto)' AND t.lang = 'en' AND INSTR(t.translated_text, 'without registering for complicated tariffs') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'powered by Slack, Etsy, GitHub', 'used by Slack, Etsy and GitHub'), t.source = 'manual'
 WHERE p.name = 'PlanetScale' AND t.lang = 'en' AND INSTR(t.translated_text, 'powered by Slack, Etsy, GitHub') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'password resets, checks, and mailings', 'password resets, receipts, and newsletters'), t.source = 'manual'
 WHERE p.name = 'SendGrid' AND t.lang = 'en' AND INSTR(t.translated_text, 'password resets, checks, and mailings') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'no separate tariff for private users', 'no separate plan for individual users'), t.source = 'manual'
 WHERE p.name = 'Voxy' AND t.lang = 'en' AND INSTR(t.translated_text, 'no separate tariff for private users') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'conversational fluency in the language - from', 'conversational fluency in a language — from'), t.source = 'manual'
 WHERE p.name = 'Speak' AND t.lang = 'en' AND INSTR(t.translated_text, 'conversational fluency in the language - from') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'Learn the language through', 'Learn a language through'), t.source = 'manual'
 WHERE p.name = 'Speakly' AND t.lang = 'en' AND INSTR(t.translated_text, 'Learn the language through') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'a set of sentences, speaking tasks', 'typing sentences, speaking tasks'), t.source = 'manual'
 WHERE p.name = 'Speakly' AND t.lang = 'en' AND INSTR(t.translated_text, 'a set of sentences, speaking tasks') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'practice the language in live', 'practice a language in live'), t.source = 'manual'
 WHERE p.name = 'HelloTalk' AND t.lang = 'en' AND INSTR(t.translated_text, 'practice the language in live') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'knowledge of the language and want', 'knowledge of a language and want'), t.source = 'manual'
 WHERE p.name = 'LingQ' AND t.lang = 'en' AND INSTR(t.translated_text, 'knowledge of the language and want') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'with 24/7 feedback from live coaches', 'with feedback from live coaches within 24 hours'), t.source = 'manual'
 WHERE p.name = 'Speechling' AND t.lang = 'en' AND INSTR(t.translated_text, 'with 24/7 feedback from live coaches') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'get 24/7 feedback from certified coaches', 'get feedback from certified coaches within 24 hours'), t.source = 'manual'
 WHERE p.name = 'Speechling' AND t.lang = 'en' AND INSTR(t.translated_text, 'get 24/7 feedback from certified coaches') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'and automated responses.', 'and review automation.'), t.source = 'manual'
 WHERE p.name = 'Teddy' AND t.lang = 'en' AND INSTR(t.translated_text, 'and automated responses.') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, '(higher rates)', '(higher plans)'), t.source = 'manual'
 WHERE p.name = 'Teddy' AND t.lang = 'en' AND INSTR(t.translated_text, '(higher rates)') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'records grooming salon clients 24/7', 'books grooming salon clients 24/7'), t.source = 'manual'
 WHERE p.name = 'AgentZap' AND t.lang = 'en' AND INSTR(t.translated_text, 'records grooming salon clients 24/7') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'Rates from', 'Plans from'), t.source = 'manual'
 WHERE p.name = 'AgentZap' AND t.lang = 'en' AND INSTR(t.translated_text, 'Rates from') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'Automatic recording in MoeGo', 'Automatic booking in MoeGo'), t.source = 'manual'
 WHERE p.name = 'AgentZap' AND t.lang = 'en' AND INSTR(t.translated_text, 'Automatic recording in MoeGo') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'Credit system on generation', 'Credit system for generations'), t.source = 'manual'
 WHERE p.name = 'Tryonr' AND t.lang = 'en' AND INSTR(t.translated_text, 'Credit system on generation') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'on all tariffs', 'on all plans'), t.source = 'manual'
 WHERE p.name = 'Tryonr' AND t.lang = 'en' AND INSTR(t.translated_text, 'on all tariffs') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'running entirely on its own hardware', 'running entirely on your own hardware'), t.source = 'manual'
 WHERE p.name = 'Tabby' AND t.lang = 'en' AND INSTR(t.translated_text, 'running entirely on its own hardware') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'Those who want a notepad that understands its own notes', 'Those who want a note-taking app that organizes their notes by itself'), t.source = 'manual'
 WHERE p.name = 'Mem' AND t.lang = 'en' AND INSTR(t.translated_text, 'Those who want a notepad that understands its own notes') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'Fast backlink notepad', 'Fast backlink-based note-taking app'), t.source = 'manual'
 WHERE p.name = 'Reflect' AND t.lang = 'en' AND INSTR(t.translated_text, 'Fast backlink notepad') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'powerful meeting notepad', 'powerful meeting note taker'), t.source = 'manual'
 WHERE p.name = 'Fathom' AND t.lang = 'en' AND INSTR(t.translated_text, 'powerful meeting notepad') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'A beautifully designed notepad', 'A beautifully designed document and note-taking app'), t.source = 'manual'
 WHERE p.name = 'Craft' AND t.lang = 'en' AND INSTR(t.translated_text, 'A beautifully designed notepad') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'an aesthetic document notepad with AI', 'an elegant document and note-taking app with AI'), t.source = 'manual'
 WHERE p.name = 'Craft' AND t.lang = 'en' AND INSTR(t.translated_text, 'an aesthetic document notepad with AI') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'a simple meeting notepad', 'a simple meeting note taker'), t.source = 'manual'
 WHERE p.name = 'Supernormal' AND t.lang = 'en' AND INSTR(t.translated_text, 'a simple meeting notepad') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'Markdown notepad for', 'Markdown note-taking app for'), t.source = 'manual'
 WHERE p.name = 'Bear' AND t.lang = 'en' AND INSTR(t.translated_text, 'Markdown notepad for') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'Object-based notepad', 'Object-based note-taking app'), t.source = 'manual'
 WHERE p.name = 'Capacities' AND t.lang = 'en' AND INSTR(t.translated_text, 'Object-based notepad') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'Free opensource block notepad-outliner', 'Free open-source block-based note-taking outliner'), t.source = 'manual'
 WHERE p.name = 'Logseq' AND t.lang = 'en' AND INSTR(t.translated_text, 'Free opensource block notepad-outliner') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'privacy-first notepad and', 'privacy-first note-taking app and'), t.source = 'manual'
 WHERE p.name = 'Anytype' AND t.lang = 'en' AND INSTR(t.translated_text, 'privacy-first notepad and') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'personalized mailings based', 'personalized emails based'), t.source = 'manual'
 WHERE p.name = 'Klaviyo' AND t.lang = 'en' AND INSTR(t.translated_text, 'personalized mailings based') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'simple mailing and automation tools', 'simple email marketing and automation tools'), t.source = 'manual'
 WHERE p.name = 'MailerLite' AND t.lang = 'en' AND INSTR(t.translated_text, 'simple mailing and automation tools') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'scaling cold mailings', 'scaling cold email'), t.source = 'manual'
 WHERE p.name = 'Smartlead' AND t.lang = 'en' AND INSTR(t.translated_text, 'scaling cold mailings') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'cold-mailing platforms', 'cold email platforms'), t.source = 'manual'
 WHERE p.name = 'Lyne.ai' AND t.lang = 'en' AND INSTR(t.translated_text, 'cold-mailing platforms') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'cold mailing platforms', 'cold email platforms'), t.source = 'manual'
 WHERE p.name = 'Lyne.ai' AND t.lang = 'en' AND INSTR(t.translated_text, 'cold mailing platforms') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'mass cold-mailing agencies', 'high-volume cold email agencies'), t.source = 'manual'
 WHERE p.name = 'Lyne.ai' AND t.lang = 'en' AND INSTR(t.translated_text, 'mass cold-mailing agencies') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'according to the tariff', 'depending on the plan'), t.source = 'manual'
 WHERE p.name = 'Rytr' AND t.lang = 'en' AND INSTR(t.translated_text, 'according to the tariff') > 0;
UPDATE product_translations t JOIN products p ON p.id = t.product_id SET t.translated_text = REPLACE(t.translated_text, 'Rummage tracking for feeding optimization', 'Rumination tracking to optimize feeding'), t.source = 'manual'
 WHERE p.name = 'Cowlar' AND t.lang = 'en' AND INSTR(t.translated_text, 'Rummage tracking for feeding optimization') > 0;

INSERT INTO product_translations (product_id, field_name, lang, translated_text, source, source_hash)
SELECT p.id, 'short_description', 'en', 'A library of crochet patterns with an AI assistant that also turns photos into patterns', 'manual', SHA1(CONVERT(COALESCE(p.short_description, '') USING utf8mb4))
  FROM products p WHERE p.name = 'Crochet Patterns AI'
   AND NOT EXISTS (SELECT 1 FROM product_translations x WHERE x.product_id = p.id AND x.lang = 'en' AND x.field_name = 'short_description');

SELECT 'EN-описи продуктів виправлено' AS result,
  (SELECT COUNT(*) FROM products p WHERE p.status = 'published' AND NOT EXISTS (SELECT 1 FROM product_translations t
    WHERE t.product_id = p.id AND t.lang = 'en' AND t.field_name = 'short_description' AND t.translated_text <> '')) AS without_en;
