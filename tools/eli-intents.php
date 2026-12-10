<?php

declare(strict_types=1);

/**
 * AI LAB HUB — початкові інтенти запасного пошуку Елі (таблиця search_intents).
 *
 *   php tools/eli-intents.php sql   > database/migration-…-intents.sql   — SQL без фіксованих id (за slug)
 *   php tools/eli-intents.php list                                        — таблиця для перевірки
 *
 * Формат рядка: [слова через кому, 'cat-slug', 'sub-slug' або null, вага]. Слова усікаються тим самим
 * стемером, що й запит (app/eli-search.php), тож писати їх можна у звичайній формі.
 * Лише CLI.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../app/eli-search.php';

const ELI_INTENTS = [
    // --- Освіта та знання
    ['вивчити, вивчати, навчитися, навчання, освіта, урок, уроки, школа, університет, студент, learn, study, education, lesson, school, student', 'education-knowledge', null, 1.0],
    ['курс, курси, course, courses', 'education-knowledge', 'courses', 1.0],
    ['історія, історичний, history, historical', 'education-knowledge', 'courses', 1.0],
    ['історія, history, бібліотека, книга, книги, читати, book, books, library', 'education-knowledge', 'library', 1.0],
    ['електронна книга, читалка, аудіокнига, rss, ebook, e-reader, audiobook', 'education-knowledge', 'reading-apps', 1.0],
    ['домашнє, домашка, завдання, homework, assignment, репетитор, tutor, tutoring, математика, math, maths, фізика, physics, хімія, chemistry', 'education-knowledge', 'tutoring', 1.0],
    ['тест, тести, екзамен, іспит, нмт, зно, exam, test, quiz', 'education-knowledge', 'tests', 1.0],
    ['сертифікат, certificate, certification', 'education-knowledge', 'certificates', 1.0],
    ['наука, наукова, дослідження, research, science, scientific, paper', 'education-knowledge', 'research-search', 1.0],
    ['вчитель, вчителя, учитель, викладач, teacher, teaching', 'education-knowledge', 'teacher-tools', 1.0],
    ['плагіат, plagiarism, детектор, detector', 'education-knowledge', 'detectors', 1.0],
    ['наставник, ментор, mentor, mentorship', 'education-knowledge', 'mentorship', 1.0],

    // --- Переклад та мови
    ['переклад, перекласти, перекладач, translate, translation, translator', 'translation-languages', 'translation', 1.0],
    ['мова, мову, мови, англійська, англійську, німецька, німецької, французька, польська, language, english, german, french, spanish', 'translation-languages', null, 1.0],
    ['розпізнавання, диктування, диктувати, speech, dictation', 'translation-languages', 'speech-recognition', 0.8],
    ["пам'ять перекладів, cat-інструмент, translation memory, cat tool", 'translation-languages', 'cat-tools', 1.0],
    ["локалізація, локалізувати, localization, localisation, i18n", 'translation-languages', 'localization', 1.0],
    ["субтитри, субтитрів, дубляж, subtitles, captions, dubbing", 'translation-languages', 'subtitles', 1.0],
    ["вивчення мов, вивчити мову, вивчати англійську, language learning, learn english, learn language", 'translation-languages', 'language-learning', 1.0],
    ["словник, словники, вимова, тлумачення слова, dictionary, pronunciation, thesaurus", 'translation-languages', 'dictionary', 1.0],
    ["синхронний переклад, усний переклад, перекладач-пристрій, simultaneous interpreting, live translation", 'translation-languages', 'interpreting', 1.0],

    // --- Мультимедіа
    ['відео, ролик, ролики, video, videos', 'multimedia', 'video-editing', 1.0],
    ['відео, video', 'multimedia', 'video-generation', 0.9],
    ['монтаж, змонтувати, стиснути, обрізати, кліп, edit, editing, compress, trim, clip, youtube, tiktok, reels, shorts', 'multimedia', 'video-editing', 1.0],
    ['фото, фотографія, світлина, photo, photos, photography', 'multimedia', 'photography', 1.0],
    ['зображення, картинка, картинки, малюнок, намалювати, ілюстрація, image, images, picture, illustration, draw, drawing', 'multimedia', 'image-generation', 1.0],
    ['stable diffusion, comfyui, fooocus, automatic1111, a1111, invokeai, diffusionbee, офлайн-генератор, локальний генератор', 'multimedia', 'local-image-generation', 0.8],
    ['музика, музику, пісня, пісню, мелодія, music, song, melody, soundtrack', 'multimedia', 'music', 1.0],
    ['звук, аудіо, подкаст, подкасти, audio, sound, podcast', 'multimedia', 'audio', 1.0],
    ['озвучка, озвучення, озвучити, голос, диктор, voiceover, voice, narration, narrator, tts', 'multimedia', 'voiceover', 1.0],
    ['транскрипція, транскрибувати, субтитри, розшифровка, transcribe, transcription, subtitles, captions', 'multimedia', 'transcription', 1.0],
    ['аватар, avatar', 'multimedia', 'ai-avatars', 1.0],
    ['фон, тло, background', 'multimedia', 'background-removal', 0.8],
    ['анімація, анімацію, 3d, animation, animate', 'multimedia', '3d-animation', 1.0],
    ['гра, ігри, ігор, гравець, геймер, game, games, gaming, gamer', 'multimedia', 'gaming', 1.0],

    // --- Текст та чат-боти
    ['текст, тексти, написати, писати, копірайтинг, text, write, writing, copywriting', 'text-chatbots', 'copywriting', 1.0],
    ['стаття, статтю, блог, публікація, article, blog, post', 'text-chatbots', 'publications', 0.9],
    ['чат, чатбот, бот, chatbot, chat, bot', 'text-chatbots', 'chatbots', 1.0],
    ['коротко, стисло, підсумувати, підсумок, стислий, summary, summarize, summarise, tldr', 'text-chatbots', 'summarizers', 1.0],
    ['граматика, перефразувати, переписати, помилки, grammar, paraphrase, rewrite, proofread', 'text-chatbots', 'paraphrasing-grammar', 1.0],
    ['промпт, промпти, prompt, prompts', 'text-chatbots', 'prompt-generators', 1.0],
    ['співрозмовник, компаньйон, companion, friend', 'text-chatbots', 'ai-companions', 0.8],

    // --- Розробка та IT
    ['код, кодувати, програмування, програмувати, програміст, розробник, code, coding, programming, developer, python, javascript, java, php, typescript', 'development-it', 'code-assistants', 1.0],
    ['рефакторинг, refactor, refactoring', 'development-it', 'refactoring', 1.0],
    ['сайт, вебсайт, лендинг, website, site', 'development-it', 'website-builders', 1.0],
    ['веброзробка, frontend, backend, html, css, react', 'development-it', 'web-development', 1.0],
    ['редактор коду, середовище розробки, code editor, integrated development environment', 'development-it', 'code-editors', 1.0],
    ['репозиторій, контроль версій, git repository, github, gitlab, version control', 'development-it', 'git-hosting', 1.0],
    ['мобільний, android, ios', 'development-it', 'mobile-development', 0.8],
    ['база, бази, sql, database, databases', 'development-it', 'databases', 1.0],
    ['тестування, testing, qa', 'development-it', 'testing', 1.0],
    ['api', 'development-it', 'api', 1.0],
    ['nocode, lowcode, конструктор', 'development-it', 'no-code-low-code', 1.0],
    ['розробка, гру, unity, unreal', 'development-it', 'game-development', 0.6],
    ['llm, локальна, модель, ollama', 'development-it', 'local-llm', 0.8],
    ['хмара, хмарний, cloud', 'development-it', 'cloud-services', 0.8],
    ['хостинг, домен, доменне ім’я, зареєструвати домен, web hosting, domain name, domain registrar', 'development-it', 'hosting-domains', 1.0],

    // --- Бізнес та маркетинг
    ['маркетинг, реклама, просуван, marketing, advertising, promotion', 'business-marketing', null, 1.0],
    ['smm, інстаграм, instagram, facebook, соцмережі, соцмереж, social', 'business-marketing', 'smm', 1.0],
    ['бізнес, бізнесплан, стартап, business, startup', 'business-marketing', null, 1.0],
    ['продажі, продаж, sales, sell', 'business-marketing', 'sales', 1.0],
    ['клієнти, клієнтів, підтримка, customer, support', 'business-marketing', 'customer-support', 0.9],
    ['crm', 'business-marketing', 'crm', 1.0],
    ['розсилка, розсилку, newsletter', 'business-marketing', 'email-marketing', 1.0],
    ['ip-телефонія, телефонія для бізнесу, віртуальна атс, колтрекінг, call tracking, business phone, voip', 'business-marketing', 'telephony', 1.0],
    ['sms-розсилка, смс-розсилка, viber-розсилка, sms marketing, bulk sms', 'business-marketing', 'sms-marketing', 1.0],
    ['аналітика, статистика, analytics', 'business-marketing', 'analytics', 1.0],
    ['аналітика сайту, відвідуваність сайту, теплова карта, web analytics, website analytics, heatmap', 'business-marketing', 'web-analytics', 1.0],
    ['рекрутинг, найм, кандидатів, recruiting, hiring, hr', 'business-marketing', 'hr-recruiting', 1.0],
    ['ліди, лідогенерація, leads', 'business-marketing', 'lead-generation', 1.0],
    ['інтернет-магазин, онлайн-магазин, e-commerce, ecommerce, дропшипінг, dropshipping, online store, print on demand', 'business-marketing', 'e-commerce', 1.0],
    ['рекламний кабінет, таргетована реклама, контекстна реклама, ppc, google ads, facebook ads, meta ads, ad creative', 'business-marketing', 'advertising', 1.0],
    ['опитування, анкета, анкети, квіз, форма опитування, survey, surveys, form builder, questionnaire, poll', 'business-marketing', 'forms-surveys', 1.0],

    // --- Продуктивність
    ['план, планування, спланувати, plan, planning, planner', 'productivity', 'planning', 1.0],
    ['розклад, календар, schedule, calendar', 'productivity', 'time-management', 0.9],
    ['нотатки, конспект, нотатку, notes, note', 'productivity', 'notes', 1.0],
    ['браузер, вебоглядач, web browser', 'productivity', 'web-browsers', 1.0],
    ['віддалений доступ, віддалений робочий стіл, керувати комп’ютером віддалено, remote desktop, remote access', 'productivity', 'remote-desktop', 1.0],
    ['передати файл, надіслати великий файл, передача файлів, file transfer, send large files', 'productivity', 'file-transfer', 1.0],
    ['офісний пакет, офісні програми, текстовий редактор, office suite, word processor', 'productivity', 'office-suites', 1.0],
    ['системні утиліти, архіватор, очистити комп’ютер, видалити програму, system utilities, file archiver, pc cleaner', 'productivity', 'system-utilities', 1.0],
    ['запис екрана, записати екран, скринкаст, screen recording, screen recorder, screencast', 'multimedia', 'screen-recording', 1.0],
    ['резервне копіювання, резервна копія, бекап, backup, back up', 'cybersecurity', 'backup', 1.0],
    ['хмарне сховище, зберігати файли, файлове сховище, cloud storage, file storage', 'productivity', 'cloud-storage', 1.0],
    ['онлайн-запис, запис на зустріч, планувальник зустрічей, appointment scheduling, meeting scheduler, booking page', 'productivity', 'scheduling', 1.0],
    ["відеозв'язок, відеодзвінок, відеоконференція, онлайн-зустріч, video call, video conferencing, online meeting", 'productivity', 'video-calls', 1.0],
    ["вебінар, вебінари, онлайн-трансляція, стрім, webinar, live streaming", 'productivity', 'webinars', 1.0],
    ["месенджер, месенджери, messenger, messaging app", 'productivity', 'messengers', 1.0],
    ["командний чат, корпоративний месенджер, team chat, workplace chat", 'productivity', 'team-chat', 1.0],
    ['презентація, презентацію, слайди, presentation, slides, deck, pitch', 'productivity', 'presentations', 1.0],
    ['таблиця, таблиці, excel, spreadsheet, sheets', 'productivity', 'spreadsheets', 1.0],
    ['проєкт, проект, проєкти, задачі, project, projects, tasks', 'productivity', 'project-management', 0.9],
    ['подорож, поїздка, поїздку, мандрівка, відпустка, туризм, маршрут, trip, travel, vacation, itinerary', 'productivity', 'travel', 1.0],
    ['пошта, лист, листи, email, mail, inbox', 'productivity', 'email-assistants', 0.9],
    ['поштовий клієнт, поштова скринька, електронна пошта, email client, email provider', 'productivity', 'email-clients', 1.0],
    ['асистент, помічник, assistant', 'productivity', 'ai-assistants', 0.7],
    ['браузер, browser', 'productivity', 'ai-browsers', 1.0],

    // --- SEO та контент
    ['seo, пошукова, оптимізація, ключові, трафік, traffic, keywords', 'seo-content', 'seo', 1.0],
    ['тренди, тренд, trends, trending', 'seo-content', 'trends', 1.0],
    ['підбір ключових слів, семантичне ядро, аналіз конкурентів, keyword research, competitor analysis', 'seo-content', 'keyword-research', 1.0],
    ['технічне seo, seo-аудит, аудит сайту, індексація сайту, краулер, search console, technical seo, site audit, crawler', 'seo-content', 'technical-seo', 1.0],
    ['беклінки, зворотні посилання, лінкбілдинг, backlinks, link building', 'seo-content', 'backlinks', 1.0],
    ['seo-текст, seo-статті, контент-бриф, seo content, content brief, content optimization', 'seo-content', 'content-optimization', 1.0],
    ['позиції сайту, відстеження позицій, rank tracker, rank tracking, serp checker', 'seo-content', 'rank-tracking', 1.0],
    ['локальне seo, google maps, профіль компанії в google, google business profile, local seo', 'seo-content', 'local-seo', 1.0],
    ['видимість в ai, видимість у chatgpt, ai visibility, generative engine optimization, answer engine optimization', 'seo-content', 'ai-search-visibility', 1.0],

    // --- Дизайн та креатив
    ['дизайн, design, designer', 'design-creative', null, 1.0],
    ['логотип, лого, банер, листівка, постер, logo, banner, poster, flyer, graphic', 'design-creative', 'graphic-design', 1.0],
    ['стокові фото, фотобанк, безкоштовні фото, стокове відео, stock photos, stock footage, royalty free', 'design-creative', 'stock-media', 1.0],
    ['шрифт, шрифти, іконки, font, fonts, icons, icon set', 'design-creative', 'fonts-icons', 1.0],
    ['інтерфейс, макет, прототип, ui, ux, figma, mockup, prototype', 'design-creative', 'ui-ux', 1.0],
    ['колір, кольори, палітра, color, colour, palette', 'design-creative', 'colors', 1.0],
    ['графік, діаграма, інфографіка, chart, graph, infographic, visualization', 'design-creative', 'data-visualization', 1.0],
    ['дані, даних, аналіз, data, analysis', 'design-creative', 'data-analysis', 0.9],
    ['звіт, звіти, report, reports', 'design-creative', 'reports', 0.8],
    ['тату, татуювання, tattoo', 'design-creative', 'tattoo-design', 1.0],

    // --- Фінанси та юридичні
    ['фінанси, гроші, бюджет, витрати, податки, бухгалтерія, finance, money, budget, tax, bookkeeping', 'finance-legal', 'finance', 1.0],
    ['бухгалтерія, бухгалтер, бухоблік, облік витрат, accounting software, bookkeeping, invoicing, expense report', 'finance-legal', 'accounting', 1.0],
    ['електронний підпис, підписати документ, кеп, ецп, e-signature, esignature, electronic signature', 'finance-legal', 'e-signature', 1.0],
    ['інвестиції, інвестувати, invest, investing, investment', 'finance-legal', 'investments', 1.0],
    ['онлайн-оплата, прийом платежів, еквайринг, платіжна система, payment gateway, accept payments, online payments', 'finance-legal', 'payments', 1.0],
    ['акції, біржа, трейдинг, stock, stocks, trading', 'finance-legal', 'stock-trading', 1.0],
    ['крипта, криптовалюта, біткоїн, crypto, bitcoin, blockchain', 'finance-legal', 'crypto-web3', 1.0],
    ['юрист, юридичний, закон, позов, legal, lawyer, law', 'finance-legal', 'legal-services', 1.0],
    ['документ, документи, договір, контракт, pdf, document, documents, contract', 'finance-legal', 'documents', 0.9],

    // --- Здоров'я та краса (чутливий розділ: лише за прямими словами)
    ['здоров, здоровя, лікар, медицина, медичний, хвороба, ліки, health, doctor, medical, medicine', 'health-beauty', 'medicine', 1.0],
    ['симптом, симптоми, symptom, symptoms', 'health-beauty', 'symptom-checkers', 1.0],
    ['сон, безсоння, sleep, insomnia', 'health-beauty', 'sleep', 1.0],
    ['харчування, дієта, раціон, схуднути, схуднення, калорії, nutrition, diet, calories', 'health-beauty', 'nutrition', 1.0],
    ['психолог, тривога, депресія, стрес, mental, anxiety, depression, stress, therapy', 'health-beauty', 'mental-health', 1.0],
    ['шкіра, шкіри, skin, skincare, acne', 'health-beauty', 'skin-care', 1.0],
    ['макіяж, краса, зачіска, стиль, makeup, beauty, hairstyle, style', 'health-beauty', 'beauty-style', 1.0],
    ['масаж, massage', 'health-beauty', 'massage-recovery', 1.0],
    ['реабілітація, фізіотерапія, rehabilitation, physiotherapy', 'health-beauty', 'rehabilitation-physiotherapy', 1.0],

    // --- Інструменти та автоматизація
    ['автоматизація, автоматизувати, automation, automate, workflow, zapier', 'tools-automation', 'automation', 1.0],
    ['інтеграція, integration, integrations', 'tools-automation', 'integrations', 1.0],
    ['агент, агенти, agent, agents', 'tools-automation', 'ai-agents', 1.0],
    ['розпізнати, сканувати, скан, ocr, scan', 'tools-automation', 'ocr', 1.0],
    ['плагін, розширення, plugin, extension', 'tools-automation', 'plugins', 1.0],

    // --- Мій дім
    ['рослина, рослини, кімнатні, plant, plants, houseplant', 'my-home', 'houseplants', 1.0],
    ['сад, садівництво, garden, gardening', 'my-home', 'garden', 1.0],
    ['город, грядки', 'my-home', 'kitchen-garden', 1.0],
    ['собака, собаку, пес, цуценя, dog, puppy', 'my-home', 'dog-training', 1.0],
    ['тварина, тварини, кіт, кішка, pet, pets, kitten', 'my-home', 'pets', 1.0],
    ['рецепт, рецепти, готувати, кулінарія, страва, вечеря, recipe, recipes, cook, cooking, meal', 'my-home', 'cooking', 1.0],
    ['авто, автомобіль, машина, машину, пдр, car, driving', 'my-home', 'auto', 1.0],
    ['інтерєр, interior', 'my-home', 'interior-design', 1.0],
    ['ремонт, будівництво, renovation, repair', 'my-home', 'renovation', 1.0],
    ['розумний, smart', 'my-home', 'smart-home', 0.7],
    ['погода, прогноз погоди, weather, weather forecast', 'my-home', 'weather', 1.0],
    ['фільми онлайн, серіали онлайн, стримінг, кінотеатр онлайн, відеоплеєр, streaming service, watch movies, media player', 'entertainment', 'streaming-video', 1.0],
    ['соцмережа, соціальна мережа, соцмережі, social network, social media app', 'entertainment', 'social-networks', 1.0],
    ['знайомства, застосунок для знайомств, dating app, online dating', 'entertainment', 'dating', 1.0],
    ['карта міста, онлайн-карта, навігатор, навігація, офлайн-карти, maps, navigation, gps', 'travel-tourism', 'maps-navigation', 1.0],
    ['таксі, викликати таксі, електросамокат, оренда самоката, taxi, ride hailing, e-scooter', 'travel-tourism', 'taxi-scooters', 1.0],
    ['доставка їжі, замовити їжу, доставка з ресторану, food delivery, order food', 'my-home', 'food-delivery', 1.0],
    ['свіжі новини, читати новини, новини дня, агрегатор новин, news app, world news, breaking news', 'education-knowledge', 'news-apps', 1.0],
    ['необанк, переказ за кордон, грошовий переказ, мультивалютний рахунок, neobank, money transfer, send money abroad', 'finance-legal', 'neobanks-transfers', 1.0],
    ['квитки на концерт, афіша подій, організувати подію, event tickets, concert tickets, events near me', 'entertainment', 'events-tickets', 1.0],
    ['краудфандинг, збір коштів, донати, благодійний збір, crowdfunding, fundraising, donations', 'finance-legal', 'crowdfunding-donations', 1.0],
    ['моніторинг сайту, аптайм, моніторинг серверів, інциденти, uptime monitoring, observability, incident management', 'development-it', 'monitoring-observability', 1.0],
    ['сапр, креслення, 3d-моделювання, 3д модель, cad, 3d modeling, 3d printing model', 'design-creative', 'cad-3d-modeling', 1.0],
    ['ci/cd, безперервна інтеграція, безперервна доставка, інфраструктура як код, continuous integration, continuous delivery, devops, infrastructure as code', 'development-it', 'ci-cd-devops', 1.0],
    ['скоротити посилання, коротке посилання, скорочувач посилань, qr-код, qr код, посилання в біо, url shortener, short link, qr code generator, link in bio', 'business-marketing', 'link-management', 1.0],
    ['трекер звичок, корисні звички, сформувати звичку, трекер цілей, habit tracker, build habits, goal tracker', 'productivity', 'habit-trackers', 1.0],
    ['менеджер закладок, прочитати пізніше, зберегти статтю, bookmark manager, read later, save articles', 'productivity', 'read-later', 1.0],
    ['mind map, ментальна карта, інтелект-карта, блок-схема, схема процесу, uml, mind mapping, flowchart', 'productivity', 'mind-maps-diagrams', 1.0],
    ['облік часу, облік робочого часу, трекер часу, табель, timesheet, time tracker, time tracking, billable hours', 'productivity', 'time-tracking', 1.0],
    ['медитація, медитувати, дихальні вправи, дихальна практика, уважність, mindfulness, breathwork, breathing exercises, meditation app', 'health-beauty', 'meditation-breathing', 1.0],
    ['особистий бюджет, сімейний бюджет, облік витрат, трекер витрат, budget app, expense tracker, personal budget, budgeting', 'finance-legal', 'personal-budget', 1.0],
    ['подкаст хостинг, хостинг подкастів, опублікувати подкаст, запустити подкаст, podcast hosting, publish podcast, start a podcast', 'multimedia', 'podcast-hosting', 1.0],
    ['флешкартки, флеш-картки, картки для запам’ятовування, інтервальне повторення, flashcards, flash cards, spaced repetition', 'education-knowledge', 'flashcards', 1.0],
    ['помодоро, таймер фокусу, блокувальник сайтів, відволікання, екранний час, pomodoro, focus timer, website blocker, screen time', 'productivity', 'focus-timers', 1.0],
    ['pdf, пдф, об’єднати pdf, стиснути pdf, редагувати pdf, конвертувати pdf, pdf editor, merge pdf, compress pdf', 'productivity', 'pdf-tools', 1.0],
    ['headless cms, хедлес cms, система керування контентом, contentful, strapi, sanity cms, content management system', 'development-it', 'headless-cms', 1.0],
    ['автентифікація, авторизація користувачів, вхід у застосунок, single sign-on, oauth, openid connect, authentication, user management, auth0', 'development-it', 'auth-identity', 1.0],
    ['feature flag, feature flags, фіче-флаг, фіче флаги, feature toggle, experimentation platform', 'development-it', 'feature-flags', 1.0],
    ['сліпий друк, сліпого друку, швидкість друку, клавіатурний тренажер, тренажер друку, touch typing, typing test, typing tutor, wpm', 'education-knowledge', 'typing-tutors', 1.0],
    ['pos система, pos-система, касова програма, касовий апарат, прро, програмний рро, каса для кафе, point of sale, pos system, cash register', 'business-marketing', 'pos-systems', 1.0],
    ['термінал для розробника, емулятор термінала, ssh клієнт, ssh-клієнт, terminal emulator, ssh client, командний рядок', 'development-it', 'terminals', 1.0],
    ['програмування для дітей, програмування дітям, курси програмування для дітей, scratch, coding for kids, kids coding', 'education-knowledge', 'coding-for-kids', 1.0],
    ['комікси, комікс, манга онлайн, читати мангу, манхва, вебтун, вебтуни, comics, manga, manhwa, webtoon', 'entertainment', 'comics-manga', 1.0],
    ['партнерська програма, партнерські програми, affiliate, афіліат, реферальна програма, affiliate program, referral program', 'business-marketing', 'affiliate-marketing', 1.0],
    ['інфлюенсер, інфлюенсери, блогери для реклами, реклама у блогерів, influencer marketing, influencers', 'business-marketing', 'influencer-marketing', 1.0],
    ['календар, календарі, календар зустрічей, спільний календар, calendar app, calendar', 'productivity', 'calendar-apps', 1.0],
    ['документація, база знань, бази знань, вікі для команди, технічна документація, documentation site, docs platform, knowledge base, wiki, api docs', 'development-it', 'documentation', 1.0],
    ['цифровий живопис, малювати на планшеті, програма для малювання, діджитал арт, digital painting, drawing app, painting app', 'design-creative', 'digital-painting', 1.0],
    ['астрономія, зоряне небо, карта зоряного неба, сузір’я, сузіря, телескоп, планетарій, astronomy, stargazing, star map, telescope', 'education-knowledge', 'astronomy', 1.0],
    ['генеалогія, родовід, родовідне дерево, генеалогічне дерево, пошук предків, предки, genealogy, family tree, ancestors', 'my-home', 'genealogy', 1.0],
    ['визначити птаха, визначник птахів, голоси птахів, спостереження за птахами, визначити рослину, bird id, birdwatching, bird sounds, plant identification', 'education-knowledge', 'nature-id', 1.0],
    ['графічний калькулятор, розв’язати рівняння, розвязати рівняння, математичний калькулятор, тренажер з математики, geometry, graphing calculator, math solver, algebra', 'education-knowledge', 'math-tools', 1.0],
    ['пошук по сайту, пошук на сайті, пошуковий рушій для сайту, повнотекстовий пошук, site search, search engine for website, full-text search, elasticsearch alternative', 'development-it', 'site-search', 1.0],
    ['etl, elt, дата-пайплайн, пайплайн даних, конвеєр даних, інтеграція даних, оркестрація даних, data pipeline, data integration, data orchestration', 'development-it', 'data-pipelines', 1.0],
    ['email api, транзакційні листи, сервіс розсилки для розробників, smtp, transactional email, email delivery api, email sending api', 'development-it', 'email-api', 1.0],
    ['фідбек користувачів, відгуки користувачів про продукт, дорожня карта продукту, публічна дорожня карта, ux-дослідження, юзабіліті-тестування, product feedback, feature requests, product roadmap, user research, usability testing', 'business-marketing', 'product-feedback', 1.0],
    ['нагадування про ліки, прийом ліків, таблетки, діабет, глюкоза, глюкометр, артеріальний тиск, тонометр, хронічна хвороба, хронічний біль, головний біль, medication reminder, pill reminder, diabetes, glucose, blood pressure, chronic illness, chronic pain, migraine', 'health-beauty', 'chronic-conditions', 1.0],
    ['розвивальні ігри для дітей, навчальні ігри для дітей, застосунок для дошкільнят, дошкільнята, вчити букви, абетка для дітей, educational games for kids, preschool, kids learning app, phonics', 'education-knowledge', 'kids-learning', 1.0],
    ['туристичний похід, піший похід, туристичні маршрути, гірські маршрути, хайкінг, скелелазіння, hiking, hiking trails, trail map, rock climbing', 'travel-tourism', 'hiking-outdoor', 1.0],
    ['батьківський контроль, дитячий телефон, екранний час дитини, обмежити телефон дитині, parental control, parental controls, screen time for kids', 'cybersecurity', 'parental-control', 1.0],
    ['облік складу, складський облік, облік товарів, залишки на складі, інвентаризація, inventory management, stock control, warehouse management', 'business-marketing', 'inventory-management', 1.0],
    ['адмін-панель, адмінка, внутрішні інструменти, внутрішній застосунок, internal tools, admin panel, low-code internal apps', 'development-it', 'internal-tools', 1.0],
    ['генератор статичних сайтів, статичний сайт, static site generator, static site, jamstack', 'development-it', 'static-site-generators', 1.0],
    ['черга повідомлень, брокер повідомлень, фонові задачі, message queue, message broker, event streaming, background jobs, pub/sub, mqtt', 'development-it', 'message-queues', 1.0],
    ['залученість працівників, оцінка ефективності, performance review, опитування працівників, okr, цілі команди, employee engagement, employee survey', 'business-marketing', 'employee-engagement', 1.0],
    ['доставка для інтернет-магазину, етикетки доставки, фулфілмент, відстеження посилок, shipping software, shipping labels, fulfillment, parcel tracking', 'business-marketing', 'shipping-fulfillment', 1.0],
    ['караоке, співати пісні, мінусовка, мінусовки, karaoke, singing app, backing tracks', 'entertainment', 'karaoke', 1.0],
    ['симуляції з фізики, віртуальна лабораторія, віртуальні лабораторії, фізичні симуляції, science simulations, virtual lab, physics simulation', 'education-knowledge', 'science-simulations', 1.0],
    ['вікторина, вікторини, географічна гра, вгадати країну, прапори країн, trivia, quiz game, geography game, map quiz', 'entertainment', 'trivia-quizzes', 1.0],
    ['зареєструвати компанію, реєстрація компанії, відкрити компанію в сша, llc, компанія в естонії, e-residency, company formation, incorporate, register a company', 'finance-legal', 'company-formation', 1.0],
    ['найм за кордоном, employer of record, eor, зарплата працівникам за кордоном, payroll, global payroll, hire abroad, contractor payments', 'business-marketing', 'payroll-eor', 1.0],
    ['податкова декларація, подати декларацію, податки з криптовалют, електронний кабінет платника, tax return, tax filing, crypto taxes', 'finance-legal', 'tax-filing', 1.0],
    ['api gateway, апі шлюз, api-шлюз, rate limiting, api management', 'development-it', 'api-gateways', 1.0],
    ['керування секретами, сховище секретів, зберігання api-ключів, secrets management, secrets manager, api keys', 'development-it', 'secrets-management', 1.0],
    ['esim, есім, інтернет за кордоном, роумінг, мобільний інтернет у подорожі, travel esim, roaming data', 'travel-tourism', 'travel-esim', 1.0],
    ['страхування подорожей, туристична страховка, страховка для подорожі, медичне страхування за кордоном, travel insurance, trip insurance', 'travel-tourism', 'travel-insurance', 1.0],
    ['тренування мозку, тренування пам’яті, ігри для мозку, покращити пам’ять, когнітивні вправи, brain training, brain games, memory training', 'health-beauty', 'brain-training', 1.0],
    ['інтервальне голодування, голодування 16:8, трекер голодування, intermittent fasting, fasting tracker, fasting app', 'health-beauty', 'intermittent-fasting', 1.0],
    ['cdn, мережа доставки контенту, прискорити сайт, кешування контенту, content delivery network', 'development-it', 'cdn', 1.0],
    ['лінтер, форматер коду, форматування коду, статичний аналіз коду, linter, code formatter, eslint, prettier', 'development-it', 'linters-formatters', 1.0],
    ['піксель-арт, піксельна графіка, спрайти, малювати пікселями, pixel art, sprite editor', 'design-creative', 'pixel-art', 1.0],
    ['моушн-дизайн, анімація інтерфейсу, lottie, анімація для сайту, motion design, ui animation, motion graphics', 'design-creative', 'motion-design', 1.0],
    ['мокап, мокапи, макет на футболці, mockup, mockups, device mockup', 'design-creative', 'mockups', 1.0],
    ['програма для майстрів, виїзний сервіс, диспетчеризація майстрів, field service, home service software, job scheduling', 'business-marketing', 'field-service', 1.0],
    ['оплата частинами, покупка частинами, розстрочка, купуй зараз плати потім, bnpl, buy now pay later, pay in 4', 'finance-legal', 'bnpl', 1.0],
    ['програма лояльності, бонусна програма, кешбек для клієнтів, картка лояльності, loyalty program, rewards program', 'business-marketing', 'loyalty-programs', 1.0],
    ['відгуки клієнтів, збирати відгуки, віджет відгуків, репутація компанії, reviews widget, review management, customer reviews', 'business-marketing', 'review-management', 1.0],
    ['paas, хостинг застосунків, розгорнути застосунок, деплой застосунку, альтернатива heroku, app hosting, deploy app', 'development-it', 'paas-hosting', 1.0],
    ['весілля, планування весілля, весільний сайт, запрошення на весілля, онлайн-запрошення, wedding planner, wedding website, wedding invitations', 'my-home', 'wedding-planning', 1.0],
    ['другий номер, віртуальний номер, тимчасовий номер, second phone number, virtual number, burner number', 'productivity', 'second-phone-number', 1.0],
    ['вагітність, трекер вагітності, календар вагітності, тиждень вагітності, pregnancy app, pregnancy tracker', 'health-beauty', 'pregnancy', 1.0],
    ['де моя дитина, геолокація дитини, сімейний локатор, gps трекер для дитини, family locator, find my family, location sharing', 'my-home', 'family-locator', 1.0],
    ['цифрова візитка, електронна візитка, nfc візитка, digital business card, business card scanner', 'business-marketing', 'digital-business-cards', 1.0],
    ['скрапінг, парсинг сайтів, парсер сайту, зібрати дані з сайту, web scraping, web scraper, data extraction', 'tools-automation', 'web-scraping', 1.0],
    ['забронювати столик, бронювання ресторану, бронювання столиків, restaurant reservation, book a table', 'travel-tourism', 'restaurant-reservations', 1.0],
    ['кишенькові гроші, дитяча картка, картка для дитини, фінансова грамотність дітей, kids debit card, allowance app, pocket money', 'finance-legal', 'kids-money', 1.0],
    ['розмітка даних, анотування даних, датасет для навчання, data labeling, data annotation, labeling tool', 'development-it', 'data-labeling', 1.0],
    ['блокувальник реклами, прибрати рекламу, блокування трекерів, ad blocker, adblock, block ads', 'cybersecurity', 'ad-blockers', 1.0],
    ['статус-сторінка, сторінка статусу, сторінка стану сервісу, status page, statuspage, uptime page', 'development-it', 'status-pages', 1.0],
    ['видати книжку, самвидав, самостійна публікація книги, self-publishing, self publish book, kdp', 'text-chatbots', 'self-publishing', 1.0],
    ['написати сценарій, програма для сценаріїв, сценарій фільму, screenwriting, screenplay software, script writing', 'multimedia', 'screenwriting', 1.0],
    ['написати роман, програма для письменників, написати книгу, novel writing, book writing software, writing app for authors', 'text-chatbots', 'fiction-writing', 1.0],
    ['човен, яхта, оренда човна, морська навігація, яхтинг, boating app, sailing app, boat rental, marine navigation', 'travel-tourism', 'boating-sailing', 1.0],
    ['кешбек, купони, промокоди, знижки на покупки, cashback, cash back app, coupons, promo codes', 'my-home', 'cashback-coupons', 1.0],
    ['холодні листи, холодна розсилка, аутріч, cold email, cold outreach, email outreach tool', 'business-marketing', 'cold-email', 1.0],
    ['онлайн-лікар, лікар онлайн, телемедицина, відеоконсультація лікаря, telehealth, online doctor, telemedicine', 'health-beauty', 'telehealth', 1.0],
    ['аудіокниги, слухати книги, аудіокнига, audiobooks, audiobook app', 'education-knowledge', 'audiobooks', 1.0],
    ['друк фото, фотокнига, надрукувати фото, фотоальбом, photo printing, photo book, print photos', 'multimedia', 'photo-printing', 1.0],
    ['бронювання столів в офісі, бронювання робочого місця, облік відвідувачів, гібридний офіс, desk booking, visitor management, hot desking', 'business-marketing', 'workplace-management', 1.0],
    ['автопарк, керування автопарком, gps трекінг авто, fleet management, fleet tracking, telematics', 'business-marketing', 'fleet-management', 1.0],
    ['планування маршрутів, маршрут доставки, оптимізація маршрутів, route planner, route optimization, last mile delivery', 'business-marketing', 'route-planning', 1.0],
    ['будівництво, керування будівництвом, будівельний проєкт, кошторис, construction management, construction software', 'business-marketing', 'construction-management', 1.0],
    ['управління нерухомістю, здача квартири, орендодавцю, орендарі, property management, landlord software, rent collection', 'finance-legal', 'property-management', 1.0],
    ['баг-баунті, баг баунті, винагорода за вразливості, bug bounty, vulnerability disclosure, crowdsourced pentest', 'cybersecurity', 'bug-bounty', 1.0],
    ['програма для салону краси, запис у салон, програма для барбершопу, salon software, salon booking, spa software', 'business-marketing', 'salon-software', 1.0],
    ['програма для готелю, менеджер каналів, подобова оренда, керування апартаментами, hotel pms, channel manager, vacation rental software, airbnb management', 'travel-tourism', 'vacation-rental-pms', 1.0],
    ['програма для юристів, програма для адвоката, юридична фірма, legal practice management, law firm software', 'finance-legal', 'legal-practice', 1.0],
    ['благодійний фонд, облік донорів, фандрейзинг, crm для неприбуткових, nonprofit crm, donor management, fundraising software', 'business-marketing', 'nonprofit-crm', 1.0],
    ['галерея для фотографа, crm для фотографа, клієнтська галерея, photography crm, client gallery, photographer website', 'multimedia', 'photographer-tools', 1.0],
    ['програма для автосервісу, автомайстерня, auto repair software, garage management, repair shop software', 'business-marketing', 'auto-repair-shop', 1.0],
    ['програма для стоматології, стоматологічна клініка, dental software, dental practice management, dental ai', 'health-beauty', 'dental-practice', 1.0],
    ['програма для ветклініки, ветеринарна клініка, veterinary software, vet practice management, vet pims', 'business-marketing', 'vet-practice', 1.0],
    ['crm для рієлтора, crm для агентства нерухомості, програма для рієлтора, real estate crm, realtor crm', 'finance-legal', 'real-estate-crm', 1.0],
    ['програма для страхового агента, страхова агенція, insurance agency software, insurance crm, agency management system', 'finance-legal', 'insurance-agency', 1.0],
    ['програма для дитсадка, програма для садочка, приватний садочок, ясла, childcare software, daycare software, preschool app', 'education-knowledge', 'childcare-management', 1.0],
    ['програма для танцювальної студії, програма для гуртка, спортивна секція, студія танців, dance studio software, class management software', 'business-marketing', 'activity-studios', 1.0],
    ['коворкінг, програма для коворкінгу, coworking software, flex space management', 'business-marketing', 'coworking-management', 1.0],
    ['керування членством, членські внески, програма для асоціації, membership management, association management software', 'business-marketing', 'membership-management', 1.0],
    ['банкетний зал, івент-зал, оренда залу для подій, venue management, event venue software, catering software', 'business-marketing', 'venue-management', 1.0],
    ['клінінгова компанія, клінінг, прибирання квартир, cleaning business software, maid service software, janitorial software', 'business-marketing', 'cleaning-business', 1.0],
    ['написати музику, музичний редактор, бітмейкінг, аудіостанція, music production, beat making', 'multimedia', 'music-production', 1.0],
    ['слухати музику, музичний сервіс, подкаст, подкасти, music streaming, podcast, podcasts', 'entertainment', 'music-podcasts', 1.0],
    // чутлива підкатегорія (search_only_on_match): лише прямі слова про померлих і пам'ять про них
    ["помер, померла, померли, померлий, померлого, померлої, померлих, покійний, покійна, покійного, загиблий, загиблих, меморіал, меморіальний, поминки, горювання, оживити, оживлення, deceased, died, memorial, griefbot, griefbots, deadbot, deadbots, afterlife, bereavement, bereaved, mourning", 'my-home', 'digital-memory-legacy', 1.0],
    ["пам'ять, пам'яті, памяті, двійник, двійника, remembrance, memories", 'my-home', 'digital-memory-legacy', 0.5],
    ['діти, дитина, дитини, дітей, батьки, виховання, kids, child, children, parenting', 'my-home', 'parenting', 1.0],
    ['покупки, магазин, shopping, shop', 'my-home', 'shopping', 0.8],
    ['енергія, сонячні, генератор, energy, solar', 'my-home', 'home-energy', 1.0],

    // --- Спорт
    ['спорт, фітнес, тренування, тренуватися, вправи, sport, sports, fitness, workout, exercise', 'sports', 'sports-fitness', 1.0],
    ['тренер, coach, coaching', 'sports', 'coaching-tools', 1.0],
    ['кіберспорт, esports', 'sports', 'esports', 1.0],
    ['йога, йоги, асана, асани, yoga, asana, asanas', 'sports', 'yoga', 1.0],

    // --- Кар'єра та робота
    ['резюме, cv, resume', 'career', 'resume-builders', 1.0],
    ['супровідний, cover, letter', 'career', 'resume-builders', 0.8],
    ['співбесіда, співбесіду, interview', 'career', 'interview-prep', 1.0],
    ['робота, роботу, вакансія, вакансії, job, jobs, vacancy', 'career', 'job-search', 1.0],
    ['фриланс, фрилансер, freelance, freelancer', 'career', 'freelance', 1.0],
    ['карєра, career', 'career', 'career-growth', 1.0],

    // --- Кібербезпека
    ['пароль, паролі, password, passwords', 'cybersecurity', 'password-managers', 1.0],
    ['vpn, приватність, анонімність, privacy', 'cybersecurity', 'vpn-privacy', 1.0],
    ['вірус, віруси, антивірус, virus, antivirus, malware', 'cybersecurity', 'device-protection', 1.0],
    ['шахрай, шахраї, шахрайство, шахрайський, дипфейк, дипфейки, діпфейк, підробка, підроблений, фейк, фейковий, переадресація, scam, scams, scammer, fraud, deepfake, deepfakes, fake, phishing, фішинг', 'cybersecurity', 'anti-scam-deepfakes', 1.0],
    ['клонування, клонований, spoofing, переадресацію', 'cybersecurity', 'anti-scam-deepfakes', 0.6],
    ['безпека, захист, хакер, security, hacker, protect', 'cybersecurity', null, 0.8],

    // --- Доступність
    ['незрячий, незрячих, сліпий, слабозорий, blind, vision', 'accessibility', 'blind-low-vision', 1.0],
    ['глухий, глухих, слабочуючий, deaf, hearing', 'accessibility', 'deaf-hard-of-hearing', 1.0],
    ['дислексія, dyslexia, adhd', 'accessibility', 'reading-neurodiversity', 1.0],
    ['доступність, інклюзивність, accessibility', 'accessibility', null, 1.0],

    // --- Релігія (чутливий розділ: лише за прямими словами)
    ['релігія, церква, церкви, молитва, молитви, помолитися, помолитись, молитися, бог, віра, духовний, духовність, біблія, коран, храм, мечеть, православя, християнство, religion, church, prayer, god, faith, bible, quran, mosque, temple', 'religion', null, 1.0],
    ['медитація, meditation', 'religion', null, 0.4],
    ['медитація, meditation', 'health-beauty', 'mental-health', 0.6],

    // --- Езотерика (чутливий розділ: лише за прямими словами)
    ['езотерика, езотеричний, окультизм, окультний, містика, містичний, esoteric, esoterics, occult, mystic, mysticism, metaphysical', 'esoterics', null, 1.0],
    ['гороскоп, гороскопи, астрологія, астролог, зодіак, знак зодіаку, ретроградний, horoscope, horoscopes, astrology, astrologer, zodiac', 'esoterics', 'astrology', 1.0],
    ['натальна, натальну, натальна карта, асцендент, синастрія, ефемериди, natal, ascendant, synastry, ephemeris', 'esoterics', 'astro-software', 1.0],
    ['джйотіш, кундлі, кундалі, панчанг, ведична астрологія, jyotish, kundli, kundali, panchang, vedic astrology', 'esoterics', 'vedic-astrology', 1.0],
    ['фен-шуй, феншуй, бацзи, ба цзи, feng shui, bazi', 'esoterics', 'feng-shui', 1.0],
    ['таро, тарот, оракул, оракули, ленорман, tarot, oracle, lenormand', 'esoterics', 'tarot', 1.0],
    ['нумерологія, нумеролог, ангельські числа, numerology, numerologist, angel numbers', 'esoterics', 'numerology', 1.0],
    ['ворожіння, ворожити, гадання, гадати, руни, рунічний, хіромантія, долоня, і-цзин, маятник, divination, runes, palmistry, palm reading, i ching, pendulum, dowsing', 'esoterics', 'divination', 1.0],
    ['екстрасенс, екстрасенси, медіум, медіуми, ясновидець, psychic, psychics, clairvoyant', 'esoterics', 'psychics', 1.0],
    ['чаклунство, відьма, відьми, відьомство, вікка, язичництво, заклинання, witch, witchcraft, wicca, pagan', 'esoterics', 'witchcraft', 1.0],
    ['оберіг, обереги, амулет, амулети, талісман, зле око, зурочення, пристріт, захист від зла, amulet, amulets, talisman, evil eye, hamsa', 'esoterics', 'protection', 1.0],
    ['кристал, кристали, мінерал, мінерали, crystal, crystals, gemstone, gemstones', 'esoterics', 'crystals', 0.9],
    ['пахощі, ладан, шавлія, пало санто, ритуальні свічки, incense, frankincense, sage, palo santo, smudge', 'esoterics', 'incense-candles', 1.0],
    ['рейкі, чакра, чакри, аура, цигун, reiki, chakra, chakras, aura, qigong', 'esoterics', 'energy-practices', 1.0],
    ['дизайн людини, бодіграф, human design, bodygraph, gene keys', 'esoterics', 'human-design', 1.0],
    ['сонник, наснилося, снилося, усвідомлені сни, dream, dreams, lucid dreaming', 'esoterics', 'dreams', 1.0],
    ['місячний календар, фаза місяця, молодик, moon calendar, moon phase, full moon, new moon', 'esoterics', 'moon-calendars', 1.0],

    // --- Українські додатки (чутливий розділ: не АІ, лише за прямими словами)
    ['український застосунок, українські застосунки, український додаток, українські додатки, ukrainian app, ukrainian apps', 'ukrainian-apps', null, 1.0],
    ['дія, держпослуги, державні послуги, пенсійний фонд, пенсія, податкова, моя податкова, diia', 'ukrainian-apps', 'ua-gov', 1.0],
    ['резерв+, армія+, військовий облік, відстрочка, тцк, впо, military id', 'ukrainian-apps', 'ua-military', 1.0],
    ['банк, банки, мобільний банк, монобанк, приват24, приватбанк, ощадбанк, картка, bank, banking, monobank, privatbank', 'ukrainian-apps', 'ua-banks', 1.0],
    ['комуналка, комунальні, оплата рахунків, платіж, платежі, переказ, utilities, bills', 'ukrainian-apps', 'ua-payments', 1.0],
    ['світло, електроенергія, відключення, графік відключень, обленерго, газ, вода, водоканал, показники лічильника, лічильник, electricity, outage, outages', 'ukrainian-apps', 'ua-energy', 1.0],
    ['тривога, повітряна тривога, укриття, сирена, ппо, шахед, air alert, air raid, shelter', 'ukrainian-apps', 'ua-alerts', 1.0],
    ['міський застосунок, паркування, проїзд, петиція, city app, parking', 'ukrainian-apps', 'ua-city', 1.0],
    ['укрзалізниця, потяг, поїзд, квитки на потяг, автобус, таксі, громадський транспорт, train, train tickets, taxi', 'ukrainian-apps', 'ua-transport', 1.0],
    ['азс, заправка, пальне, бензин, зарядна станція, електромобіль, штрафи пдр, fuel, petrol, ev charging', 'ukrainian-apps', 'ua-auto', 1.0],
    ['страховка, страхування, автоцивілка, осцпв, зелена карта, insurance', 'ukrainian-apps', 'ua-insurance', 1.0],
    ['нова пошта, укрпошта, посилка, посилки, доставка посилок, вантажоперевезення, доставка квітів, parcel, parcels', 'ukrainian-apps', 'ua-delivery', 1.0],
    ['аптека, аптеки, ліки, запис до лікаря, клініка, pharmacy', 'ukrainian-apps', 'ua-health', 0.8],
    ['супермаркет, продукти, доставка продуктів, groceries, supermarket', 'ukrainian-apps', 'ua-groceries', 1.0],
    ['київстар, водафон, лайфсел, мобільний оператор, тариф, kyivstar, vodafone, lifecell', 'ukrainian-apps', 'ua-telecom', 1.0],
    ['телебачення, телеканал, телеканали, радіостанція, радіо, онлайн-кінотеатр', 'ukrainian-apps', 'ua-media', 0.8],
    ['донат, донати, збір, збори, благодійність, волонтер, волонтерство, переселенці, правова допомога, donate, donation, charity', 'ukrainian-apps', 'ua-charity', 1.0],
    ['фоп, рро, прро, документообіг, кеп, sole trader', 'ukrainian-apps', 'ua-business', 1.0],
    ['онлайн-запис, онлайн запис, запис клієнтів, запис до майстра, журнал записів, crm для салону, салон краси, бʼюті-майстер, booking, appointment', 'ukrainian-apps', 'ua-booking', 1.0],
    ['ресторан, ресторани, доставка їжі, замовити їжу, піца, піцерія, суші, роли, food delivery, restaurant, pizza, sushi', 'ukrainian-apps', 'ua-restaurants', 1.0],
    ['кавʼярня, кав\'ярня, кавʼярні, кав\'ярні, кава, пекарня, круасан, coffee shop, cafe, bakery', 'ukrainian-apps', 'ua-cafes', 1.0],
    ['спортзал, тренажерний зал, фітнес-клуб, фітнес клуб, абонемент у зал, падел, gym, fitness club', 'ukrainian-apps', 'ua-fitness', 1.0],
    ['трц, торговий центр, торгові центри, торговельний центр, mall, shopping mall', 'ukrainian-apps', 'ua-malls', 1.0],
    ['кіно, кінотеатр, кінотеатри, квитки в кіно, концерт, концерти, квитки на концерт, вистава, театр, стендап, cinema, concert tickets', 'ukrainian-apps', 'ua-tickets', 1.0],
    ['салон краси, салони краси, барбершоп, барбер, перукарня, стрижка, манікюр, брови, beauty salon, barbershop, haircut, manicure', 'ukrainian-apps', 'ua-beauty', 1.0],
    ['ветклініка, ветеринар, ветеринарна клініка, ветлікар, зоомагазин, товари для тварин, щеплення тварин, vet, veterinary, pet store', 'ukrainian-apps', 'ua-pets', 1.0],
    ['автосервіс, ремонт авто, шиномонтаж, автомийка, мийка самообслуговування, автозапчастини, запчастини, car service, car repair, car wash, car parts', 'ukrainian-apps', 'ua-car-service', 1.0],
    ['клініка, клініки, приватна клініка, медичний центр, медцентр, пологовий будинок, телемедицина, онлайн-консультація лікаря, clinic, medical center, telemedicine', 'ukrainian-apps', 'ua-clinics', 1.0],
    ['стоматологія, стоматолог, стоматологічна клініка, зубний лікар, лікування зубів, ортодонт, брекети, елайнери, dentist, dental, orthodontist', 'ukrainian-apps', 'ua-dental', 1.0],
    ['лабораторія, медична лабораторія, здати аналізи, аналізи крові, аналіз крові, результати аналізів, blood test, lab test', 'ukrainian-apps', 'ua-labs', 1.0],
    ['нерухомість, оренда квартири, зняти квартиру, оренда житла, купити квартиру, новобудова, новобудови, житловий комплекс, забудовник, ріелтор, рієлтор, осбб, real estate, flat rent, apartment rent', 'ukrainian-apps', 'ua-realty', 1.0],
    ['страхова компанія, медичне страхування, страхування життя, поліс', 'ukrainian-apps', 'ua-insurance', 1.0],
    ['електронний щоденник, електронний журнал, щоденник учня, дитячий садок, садочок, абітурієнт, вступна кампанія, вступ до університету', 'ukrainian-apps', 'ua-schools', 1.0],
    ['нмт, зно, мультитест, підготовка до нмт, тести нмт, єві, єфвв', 'ukrainian-apps', 'ua-exams', 1.0],
    ['онлайн-школа, онлайн школа, it-курси, айті курси, курси англійської, англійська для дітей, логопед, english school', 'ukrainian-apps', 'ua-courses', 1.0],
    ['фільми онлайн, серіали онлайн, онлайн-кінотеатр, дивитися фільми, дивитися серіали, українське кіно, українські фільми, movies online', 'ukrainian-apps', 'ua-movies', 1.0],
    ['радіо, радіостанція, fm радіо, українська музика, українські пісні, слухати радіо, radio', 'ukrainian-apps', 'ua-music', 1.0],
    ['ігри українською, гра українською, аліас, крокодил, кросворд, кросворди, сканворд, вікторина, гра в слова, ігри для компанії, party game', 'ukrainian-apps', 'ua-games', 1.0],
    ['казки, казка на ніч, казки на ніч, аудіоказки, аудіоказка, абетка, український алфавіт, вчимося читати, навчити дитину читати, букварик', 'ukrainian-apps', 'ua-kids', 1.0],
    ['правопис, суржик, без суржику, українська мова, словник української, тлумачний словник, державна мова, іспит з державної мови, наголоси', 'ukrainian-apps', 'ua-language', 1.0],
    ['агроном, аграрій, аграріям, фермер, фермерам, засоби захисту рослин, ззр, облік полів, земельний банк, пасіка, пасічник, бджільництво, бджолярам', 'ukrainian-apps', 'ua-agro', 1.0],
    ['вболівальник, вболівальникам, уболівальник, футбольний клуб, шахтар, кривбас, уаф, українська асоціація футболу, українська прем’єр-ліга, упл, футбольні новини, забіг, бігові забіги', 'ukrainian-apps', 'ua-sport', 1.0],
    ['пцу, православна церква україни, угкц, греко-католицька, церковний календар, молитовник, іменини, день ангела, парафія, біблія українською, біблія огієнка', 'ukrainian-apps', 'ua-faith', 1.0],
    ['українські компанії, українська розробка, зроблено в україні, made in ukraine, readdle, macpaw, petcube, reface, promova, headway', 'ukrainian-apps', 'ua-global', 1.0],
];

/** @return list<array{stem:string, cat:string, sub:?string, w:float}> */
function eli_intents_rows(): array
{
    $rows = [];
    foreach (ELI_INTENTS as [$words, $cat, $sub, $w]) {
        foreach (array_filter(array_map('trim', explode(',', $words))) as $word) {
            $stem = eli_search_stem(eli_search_clean($word));
            $rows[$stem . '|' . $cat . '|' . ($sub ?? '')] = ['stem' => $stem, 'cat' => $cat, 'sub' => $sub, 'w' => $w];
        }
    }

    return array_values($rows);
}

$mode = $argv[1] ?? 'list';
$rows = eli_intents_rows();

if ($mode === 'list') {
    $by = [];
    foreach ($rows as $r) {
        $by[$r['cat'] . ($r['sub'] ? ' / ' . $r['sub'] : '') . ' (×' . $r['w'] . ')'][] = $r['stem'];
    }
    foreach ($by as $k => $stems) {
        echo $k . ': ' . implode(', ', $stems) . "\n";
    }
    echo "\nУсього: " . count($rows) . " основ-зв'язків, " . count(array_unique(array_column($rows, 'stem'))) . " різних основ\n";
    exit;
}

$q = static fn(string $s): string => "'" . str_replace(["\\", "'"], ["\\\\", "''"], $s) . "'";
foreach ($rows as $r) {
    $catSql = '(SELECT id FROM categories WHERE slug = ' . $q($r['cat']) . ' LIMIT 1)';
    $subSql = $r['sub'] === null ? 'NULL'
        : '(SELECT s.id FROM subcategories s JOIN categories c ON c.id = s.category_id WHERE c.slug = ' . $q($r['cat']) . ' AND s.slug = ' . $q($r['sub']) . ' LIMIT 1)';
    echo 'INSERT INTO search_intents (term_stem, category_id, subcategory_id, weight) SELECT ' . $q($r['stem']) . ', ' . $catSql . ', ' . $subSql . ', ' . $r['w']
        . ' FROM DUAL WHERE ' . $catSql . ' IS NOT NULL' . ($r['sub'] !== null ? ' AND ' . $subSql . ' IS NOT NULL' : '')
        . ' AND NOT EXISTS (SELECT 1 FROM search_intents si WHERE si.term_stem = ' . $q($r['stem'])
        . ' AND si.category_id <=> ' . $catSql . ' AND si.subcategory_id <=> ' . $subSql . ");\n";
}
