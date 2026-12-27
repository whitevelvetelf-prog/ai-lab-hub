<?php

declare(strict_types=1);

/**
 * AI LAB HUB — сторінка однієї категорії (?id={category_id}).
 *
 * Показує назву категорії та список її підкатегорій як картки-кнопки.
 * Кожна картка веде на перегляд продуктів підкатегорії
 * (catalog.php?subcategory={id}).
 */

require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/translations.php';
require_once __DIR__ . '/../app/analytics.php';
require_once __DIR__ . '/../app/promo.php';

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/database.php';

$categoryId = (int) ($_GET['id'] ?? 0);

$catStmt = $pdo->prepare("SELECT id, name, name_en, slug FROM categories WHERE id = :id");
$catStmt->execute([':id' => $categoryId]);
$category = $catStmt->fetch();

$subcategories = [];
$otherCategories = [];
if ($category !== false) {
    analytics_log_view($pdo, 'category', (int) $category['id']);

    $subStmt = $pdo->prepare(
        "SELECT id, name, name_en, slug
         FROM subcategories
         WHERE category_id = :id
         ORDER BY id"
    );
    $subStmt->execute([':id' => $categoryId]);
    $subcategories = $subStmt->fetchAll();

    // «Інші категорії» під списком підкатегорій — щоб сторінка не
    // закінчувалась одразу після кількох карток. Порядок — як на головній.
    $otherStmt = $pdo->prepare(
        "SELECT id, name, name_en, slug
         FROM categories
         WHERE id <> :id
         ORDER BY id"
    );
    $otherStmt->execute([':id' => $categoryId]);
    $otherCategories = $otherStmt->fetchAll();
}

/**
 * Тематичні піктограми Lucide (за slug). Перелік: https://lucide.dev/icons/
 * $categoryIcons — запасний варіант для підкатегорії без власної іконки.
 */
$categoryIcons = [
    'multimedia'            => 'film',
    'text-chatbots'         => 'message-circle',
    'development-it'        => 'code',
    'business-marketing'    => 'trending-up',
    'data-analytics'        => 'bar-chart-3',
    'productivity'          => 'target',
    'seo-content'           => 'search',
    'design-creative'       => 'palette',
    'education-knowledge'   => 'graduation-cap',
    'translation-languages' => 'languages',
    'finance-legal'         => 'scale',
    'health-beauty'         => 'heart-pulse',
    'tools-automation'      => 'settings',
    'sports'                => 'trophy',
    'religion'              => 'hand-heart',
    'career'                => 'briefcase',
    'cybersecurity'         => 'shield',
    'accessibility'         => 'accessibility',
    'entertainment'         => 'party-popper',
    'esoterics'             => 'sparkles',
    'ukrainian-apps'        => 'flag',
    'travel-tourism'        => 'plane',
];

$subcategoryIcons = [
    // Мультимедіа
    'video-generation'   => 'video',
    'image-generation'   => 'image',
    'local-image-generation' => 'image-down',
    'voiceover'          => 'mic',
    'audio'              => 'volume-2',
    'photography'        => 'camera',
    'video-editing'      => 'clapperboard',
    'music-production'   => 'piano',
    'screen-recording'   => 'screen-share',
    'music'              => 'music',
    '3d-animation'       => 'box',
    // Текст та Чат-боти
    'notes'              => 'sticky-note',
    'chatbots'           => 'bot',
    'copywriting'        => 'pen-tool',
    'publications'       => 'newspaper',
    // Розробка та IT
    'code-assistants'    => 'terminal',
    'refactoring'        => 'git-branch',
    'code-autocomplete'  => 'braces',
    'web-development'     => 'globe',
    'code-editors'        => 'square-code',
    'git-hosting'         => 'git-branch',
    'mobile-development'  => 'smartphone',
    'databases'          => 'database',
    'cloud-services'     => 'cloud',
    'hosting-domains'    => 'server',
    'testing'            => 'bug',
    'qa-practice'        => 'flask-conical',
    'api'                => 'webhook',
    'game-development'   => 'joystick',
    'gaming'             => 'gamepad',
    // Бізнес та маркетинг
    'advertising'        => 'megaphone',
    'meeting-summaries'  => 'clipboard-list',
    'smm'                => 'share-2',
    'link-management'    => 'link-2',
    'analytics'          => 'line-chart',
    'web-analytics'      => 'chart-line',
    'lead-generation'    => 'user-plus',
    'email-marketing'    => 'mail',
    'e-commerce'         => 'shopping-cart',
    'crm'                => 'users',
    'telephony'          => 'phone-call',
    'sms-marketing'      => 'message-square-text',
    'forms-surveys'      => 'clipboard-list',
    // Дані та аналітика
    'sql-queries'        => 'table',
    'data-visualization' => 'pie-chart',
    'reports'            => 'file-text',
    // Продуктивність
    'planning'           => 'list-todo',
    'web-browsers'       => 'app-window',
    'habit-trackers'     => 'calendar-check-2',
    'read-later'         => 'bookmark',
    'mind-maps-diagrams' => 'network',
    'time-tracking'      => 'timer',
    'meditation-breathing' => 'wind',
    'personal-budget'    => 'piggy-bank',
    'podcast-hosting'    => 'podcast',
    'flashcards'         => 'layers',
    'focus-timers'       => 'hourglass',
    'pdf-tools'          => 'file-text',
    'headless-cms'       => 'layout-template',
    'auth-identity'      => 'key-square',
    'feature-flags'      => 'toggle-right',
    'typing-tutors'      => 'keyboard',
    'pos-systems'        => 'receipt',
    'terminals'          => 'square-terminal',
    'coding-for-kids'    => 'code-xml',
    'comics-manga'       => 'book-image',
    'affiliate-marketing' => 'handshake',
    'influencer-marketing' => 'user-round-check',
    'calendar-apps'      => 'calendar-days',
    'documentation'    => 'book-text',
    'digital-painting' => 'paintbrush',
    'astronomy'        => 'telescope',
    'genealogy'        => 'network',
    'nature-id'        => 'bird',
    'math-tools'       => 'calculator',
    'site-search'        => 'search-code',
    'data-pipelines'     => 'workflow',
    'email-api'          => 'mail-check',
    'product-feedback'   => 'message-square-heart',
    'chronic-conditions' => 'pill',
    'kids-learning'      => 'blocks',
    'hiking-outdoor'     => 'mountain-snow',
    'parental-control'   => 'shield-half',
    'inventory-management' => 'warehouse',
    'internal-tools'     => 'panels-top-left',
    'static-site-generators' => 'file-code',
    'message-queues'     => 'radio-tower',
    'employee-engagement' => 'smile-plus',
    'shipping-fulfillment' => 'package-check',
    'karaoke'            => 'mic-vocal',
    'science-simulations' => 'atom',
    'trivia-quizzes'     => 'globe-2',
    'company-formation'  => 'building-2',
    'payroll-eor'        => 'banknote',
    'tax-filing'         => 'receipt-text',
    'api-gateways'       => 'router',
    'secrets-management' => 'key-round',
    'travel-esim'        => 'card-sim',
    'travel-insurance'   => 'shield-plus',
    'brain-training'     => 'brain',
    'intermittent-fasting' => 'timer',
    'cdn'                => 'globe-lock',
    'linters-formatters' => 'list-checks',
    'pixel-art'          => 'grid-3x3',
    'motion-design'      => 'move',
    'mockups'            => 'monitor-smartphone',
    'field-service'      => 'wrench',
    'bnpl'               => 'credit-card',
    'loyalty-programs'   => 'gift',
    'review-management'  => 'star',
    'paas-hosting'       => 'server',
    'wedding-planning'   => 'heart-handshake',
    'second-phone-number' => 'phone-forwarded',
    'pregnancy'          => 'baby',
    'family-locator'     => 'map-pin',
    'digital-business-cards' => 'contact',
    'web-scraping'       => 'scan-search',
    'restaurant-reservations' => 'utensils-crossed',
    'kids-money'         => 'piggy-bank',
    'data-labeling'      => 'tags',
    'ad-blockers'        => 'shield-ban',
    'status-pages'       => 'activity',
    'self-publishing'    => 'book-up',
    'screenwriting'      => 'clapperboard',
    'fiction-writing'    => 'feather',
    'boating-sailing'    => 'sailboat',
    'cashback-coupons'   => 'ticket-percent',
    'cold-email'         => 'mail-plus',
    'telehealth'         => 'stethoscope',
    'audiobooks'         => 'headphones',
    'photo-printing'     => 'printer',
    'workplace-management' => 'armchair',
    'fleet-management'   => 'truck',
    'route-planning'     => 'route',
    'construction-management' => 'hard-hat',
    'property-management' => 'key-round',
    'bug-bounty'         => 'bug',
    'salon-software'     => 'scissors',
    'vacation-rental-pms' => 'bed-double',
    'legal-practice'     => 'scale',
    'nonprofit-crm'      => 'hand-heart',
    'photographer-tools' => 'images',
    'auto-repair-shop'   => 'car',
    'dental-practice'    => 'smile-plus',
    'vet-practice'       => 'paw-print',
    'real-estate-crm'    => 'house',
    'insurance-agency'   => 'shield-check',
    'childcare-management' => 'baby',
    'activity-studios'   => 'calendar-check',
    'coworking-management' => 'building-2',
    'membership-management' => 'id-card',
    'venue-management'   => 'party-popper',
    'cleaning-business'  => 'spray-can',
    'remote-desktop'     => 'monitor-smartphone',
    'file-transfer'      => 'send',
    'office-suites'      => 'file-stack',
    'system-utilities'   => 'wrench',
    'email-clients'      => 'inbox',
    'cloud-storage'      => 'cloud-upload',
    'scheduling'         => 'calendar-clock',
    'video-calls'        => 'video',
    'webinars'           => 'presentation',
    'messengers'         => 'message-circle',
    'team-chat'          => 'messages-square',
    'goal-management'    => 'target',
    'storage'            => 'hard-drive',
    'calendar'           => 'calendar',
    'time-management'    => 'clock',
    // SEO та контент
    'seo'                => 'search',
    'hashtags'           => 'hash',
    'link-building'      => 'link',
    'trends'             => 'trending-up',
    'keyword-research'   => 'key-round',
    'technical-seo'      => 'scan-search',
    'backlinks'          => 'link',
    'content-optimization' => 'file-pen-line',
    'rank-tracking'      => 'chart-no-axes-column-increasing',
    'local-seo'          => 'map-pin',
    'ai-search-visibility' => 'bot-message-square',
    // Дизайн та креатив
    'graphic-design'     => 'palette',
    'stock-media'        => 'images',
    'fonts-icons'        => 'type',
    'cad-3d-modeling'    => 'drafting-compass',
    'ui-ux'              => 'layout-dashboard',
    'typography'         => 'type',
    'colors'             => 'droplet',
    'data-analysis'      => 'bar-chart-3',
    // Освіта та знання
    'courses'            => 'book-open',
    'certificates'       => 'award',
    'mentorship'         => 'user-check',
    'library'            => 'library',
    'reading-apps'       => 'book-open',
    'news-apps'          => 'newspaper',
    'tests'              => 'clipboard-check',
    'detectors'          => 'scan-search',
    // Переклад та мови
    'translation'        => 'languages',
    'dictionary'         => 'book',
    'speech-recognition' => 'mic',
    'subtitles'          => 'captions',
    'cat-tools'          => 'book-open-text',
    'localization'       => 'globe',
    'language-learning'  => 'graduation-cap',
    'interpreting'       => 'headphones',
    // Фінанси та юридичні
    'finance'            => 'wallet',
    'investments'        => 'trending-up',
    'neobanks-transfers' => 'arrow-left-right',
    'crowdfunding-donations' => 'hand-coins',
    'payments'           => 'credit-card',
    'legal-services'     => 'scale',
    'documents'          => 'file-text',
    'e-signature'        => 'signature',
    'data-security'      => 'shield',
    'accounting'         => 'calculator',
    // Здоровʼя та краса
    'medicine'           => 'stethoscope',
    'beauty-style'       => 'sparkles',
    'rehabilitation-physiotherapy' => 'activity',
    // Спорт
    'sports-fitness'     => 'dumbbell',
    'coaching-tools'     => 'notebook-pen',
    'technique-biomechanics'   => 'person-standing',
    'load-recovery-monitoring' => 'gauge',
    'sports-analytics-scouting' => 'binoculars',
    'esports'            => 'gamepad-2',
    'yoga'               => 'flower-2',
    // Кар'єра та робота
    'resume-builders'    => 'file-user',
    'interview-prep'     => 'messages-square',
    'job-search'         => 'search',
    'freelance'          => 'laptop',
    'career-growth'      => 'trending-up',
    // Кібербезпека
    'password-managers'   => 'key-round',
    'vpn-privacy'         => 'lock',
    'device-protection'   => 'shield-check',
    'backup'              => 'database-backup',
    'identity-protection' => 'user-lock',
    'business-security'   => 'building-2',
    'appsec'              => 'bug',
    'anti-scam-deepfakes' => 'shield-alert',
    // Доступність
    'blind-low-vision'       => 'eye',
    'deaf-hard-of-hearing'   => 'ear',
    'speech-aac'             => 'message-square-text',
    'reading-neurodiversity' => 'book-open-text',
    'hands-free'             => 'mouse-pointer-click',
    'digital-accessibility'  => 'globe',
    // Езотерика
    'astrology'              => 'star',
    'astro-software'         => 'orbit',
    'vedic-astrology'        => 'sun',
    'feng-shui'              => 'compass',
    'tarot'                  => 'layers',
    'tarot-decks'            => 'library',
    'numerology'             => 'hash',
    'divination'             => 'dices',
    'psychics'               => 'eye',
    'witchcraft'             => 'wand-sparkles',
    'protection'             => 'shield-check',
    'crystals'               => 'gem',
    'incense-candles'        => 'flame',
    'energy-practices'       => 'zap',
    'human-design'           => 'fingerprint',
    'dreams'                 => 'cloud-moon',
    'moon-calendars'         => 'moon',
    'esoteric-learning'      => 'book-open-text',
    // Розважальні
    'funny-filters'          => 'smile-plus',
    'dancing-animals'        => 'paw-print',
    'age-transform'          => 'hourglass',
    'cartoon-avatars'        => 'smile',
    'photo-animation'        => 'image-play',
    'voice-changers'         => 'mic-vocal',
    'memes'                  => 'laugh',
    'streaming-video'        => 'tv',
    'social-networks'        => 'users',
    'events-tickets'         => 'ticket',
    'dating'                 => 'heart-handshake',
    'music-podcasts'         => 'headphones',
    // Українські додатки
    'ua-gov'                 => 'landmark',
    'ua-military'            => 'medal',
    'ua-banks'               => 'wallet',
    'ua-payments'            => 'receipt',
    'ua-energy'              => 'zap',
    'ua-alerts'              => 'siren',
    'ua-city'                => 'building',
    'ua-transport'           => 'train-front',
    'ua-auto'                => 'fuel',
    'ua-insurance'           => 'umbrella',
    'ua-delivery'            => 'package',
    'ua-shopping'            => 'shopping-bag',
    'ua-groceries'           => 'shopping-cart',
    'ua-health'              => 'pill',
    'ua-telecom'             => 'smartphone',
    'ua-media'               => 'tv',
    'ua-books'               => 'book-open',
    'ua-education'           => 'graduation-cap',
    'ua-jobs'                => 'briefcase',
    'ua-classifieds'         => 'house',
    'ua-charity'             => 'hand-heart',
    'ua-business'            => 'briefcase-business',
    'ua-booking'             => 'calendar-check',
    'ua-restaurants'         => 'utensils',
    'ua-cafes'               => 'coffee',
    'ua-fitness'             => 'dumbbell',
    'ua-malls'               => 'store',
    'ua-tickets'             => 'clapperboard',
    'ua-beauty'              => 'scissors',
    'ua-pets'                => 'paw-print',
    'ua-car-service'         => 'wrench',
    'ua-clinics'             => 'stethoscope',
    'ua-dental'              => 'smile',
    'ua-labs'                => 'test-tube',
    'ua-realty'              => 'building-2',
    'ua-schools'             => 'school',
    'ua-exams'               => 'clipboard-check',
    'ua-courses'             => 'book-open',
    'ua-movies'              => 'film',
    'ua-music'               => 'music',
    'ua-games'               => 'gamepad-2',
    'ua-kids'                => 'baby',
    'ua-language'            => 'spell-check',
    'ua-agro'                => 'tractor',
    'ua-sport'               => 'trophy',
    'ua-faith'               => 'church',
    'ua-global'              => 'globe',
    // Подорожі та туризм
    'hotel-booking'          => 'hotel',
    'vacation-rentals'       => 'bed-double',
    'hotel-loyalty'          => 'key-round',
    'flights'                => 'plane-takeoff',
    'ground-transport'       => 'train-front',
    'maps-navigation'        => 'map',
    'taxi-scooters'          => 'car-taxi-front',
    'tours-activities'       => 'ticket',
    'trip-planners'          => 'map-pinned',
    // Розробка та IT: LLM-інструменти
    'local-llm'          => 'cpu',
    'llm-inference'      => 'server',
    'llm-frameworks'     => 'blocks',
    'llmops'             => 'activity',
    'monitoring-observability' => 'gauge',
    'ci-cd-devops'       => 'git-merge',
    'vector-databases'   => 'database-zap',
    'mental-health-eating-behavior' => 'heart-handshake',
    // Релігія
    'christianity'       => 'church',
    'islam'              => 'moon-star',
    'judaism'            => 'star',
    'hinduism'           => 'flame',
    'buddhism'           => 'flower-2',
    'sikhism'            => 'shield',
    'taoism-confucianism' => 'scroll-text',
    'shinto'             => 'mountain',
    'jainism'            => 'hand',
    'bahai'              => 'sparkles',
    'interfaith'         => 'globe',
    'kabbalah'           => 'network',
    'jehovahs-witnesses' => 'book-open',
    'latter-day-saints'  => 'landmark',
    'seventh-day-adventists' => 'calendar-heart',
    'hare-krishna'       => 'music',
    'scientology'        => 'triangle',
    'brahma-kumaris'     => 'sun',
    'soka-gakkai'        => 'flower',
    'transcendental-meditation' => 'leaf',
    'osho'               => 'wind',
    'ahmadiyya'          => 'moon',
    'ismailis'           => 'gem',
    'christian-science'  => 'book-heart',
    'isha-foundation'    => 'mountain-snow',
    'self-realization-fellowship' => 'sunrise',
    'art-of-living'      => 'heart-handshake',
    'sahaja-yoga'        => 'sprout',
    'eckankar'           => 'audio-lines',
    // Мій дім
    'houseplants'        => 'leaf',
    'garden'             => 'flower',
    'kitchen-garden'     => 'carrot',
    'pets'               => 'dog',
    'livestock'          => 'beef',
    'poultry'            => 'egg',
    'fish'               => 'fish',
    'beekeeping'         => 'hexagon',
    'cooking'            => 'chef-hat',
    'pet-grooming-vet'   => 'stethoscope',
    'handicraft'         => 'scissors',
    'auto'               => 'car',
    'interior-design'    => 'sofa',
    'shopping'           => 'shopping-bag',
    'smart-home'         => 'lightbulb',
    'weather'            => 'cloud-sun',
    'food-delivery'      => 'utensils-crossed',
    'home-security'      => 'shield-check',
    'renovation'         => 'hammer',
    'real-estate'        => 'building-2',
    'household'          => 'list-checks',
    'home-energy'        => 'battery-charging',
    'drinks'             => 'cup-soda',
    'parenting'          => 'baby',
    'dog-training'       => 'bone',
    'working-dogs'       => 'shield-half',
    'digital-memory-legacy' => 'book-heart',
    // Інструменти та автоматизація
    'plugins'            => 'puzzle',
    'automation'         => 'zap',
    'integrations'       => 'plug',
    'navigation'         => 'compass',
];

$pageTitle = $category !== false ? localized_name($category) : t('category_not_found');
// Превʼю посилання (app/social.php). Неіснуюча категорія — без превʼю.
if ($category !== false) {
    social_og(['title' => $pageTitle . ' — AI LAB HUB', 'description' => tr_fmt([
        'Додатки й сервіси категорії «{category}» на AI LAB HUB: описи, ціни й посилання.',
        'Apps and AI tools in the “{category}” category on AI LAB HUB: descriptions, pricing and links.',
    ], ['category' => $pageTitle])]);
} else {
    social_og_off();
    // Неіснуюча категорія — справжній 404 (раніше 200 «Категорію не знайдено», soft 404); сторінка для людей та сама.
    http_response_code(404);
}

?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars(current_lang(), ENT_QUOTES) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>AI LAB HUB — <?= htmlspecialchars($pageTitle, ENT_QUOTES) ?></title>
    <?php if ($category === false): ?><meta name="robots" content="noindex, nofollow"><?php endif; ?>
    <style>
        *,
        *::before,
        *::after {
            box-sizing: border-box;
        }

        :root {
            --bg-start: #00032c;
            --bg-end: #2116ad;
            --card-bg: rgba(255, 255, 255, 0.05);
            --card-border: rgba(255, 255, 255, 0.14);
            --text-muted: rgba(255, 255, 255, 0.75);
            --accent: #5b8cff;
        }

        html,
        body {
            margin: 0;
            padding: 0;
        }

        body {
            min-height: 100vh;
            font-family: "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            color: #ffffff;
            background: linear-gradient(160deg, var(--bg-start) 0%, var(--bg-end) 100%);
            background-attachment: fixed;
            line-height: 1.6;
        }

        .site-header {
            display: flex;
            align-items: center;
            padding: 20px 32px;
        }

        .site-header__brand {
            display: flex;
            align-items: center;
            gap: 12px;
            text-decoration: none;
            color: #ffffff;
        }

        .site-header__logo {
            height: 42px;
            width: auto;
            display: block;
            border-radius: 10px;
        }

        .site-nav {
            margin-left: auto;
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .site-nav__link {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 9px 16px;
            border-radius: 999px;
            font-size: 0.9rem;
            font-weight: 600;
            text-decoration: none;
            color: var(--text-muted);
            transition: color 0.15s ease, background 0.15s ease;
        }

        .site-nav__link:hover {
            color: #ffffff;
            background: rgba(255, 255, 255, 0.08);
        }

        /* Заклик до дії — виділений пункт меню «Викликати Асистента» */
        .site-nav__link--cta {
            color: #00032c;
            background: linear-gradient(135deg, #5b8cff, #a5c0ff);
            box-shadow: 0 6px 18px rgba(91, 140, 255, 0.4);
        }

        .site-nav__link--cta:hover {
            color: #00032c;
            background: linear-gradient(135deg, #6f9bff, #b8ceff);
        }

        .site-nav__link--cta svg {
            width: 16px;
            height: 16px;
        }

        .page {
            max-width: 1080px;
            margin: 0 auto;
            padding: 24px 24px 72px;
        }

        .back-link {
            display: inline-block;
            margin: 0 0 20px;
            font-size: 0.95rem;
            font-weight: 600;
            color: var(--text-muted);
            text-decoration: none;
        }

        .back-link:hover {
            color: #ffffff;
        }

        .category__title {
            margin: 0 0 32px;
            font-size: clamp(1.8rem, 5vw, 2.6rem);
            font-weight: 800;
            letter-spacing: 0.02em;
        }

        .category__empty {
            color: var(--text-muted);
        }

        /* Сітка карток підкатегорій: 3 / 2 / 1 колонки */
        .subcategory-grid {
            display: grid;
            gap: 20px;
            grid-template-columns: repeat(3, 1fr);
        }

        @media (max-width: 900px) {
            .subcategory-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 560px) {
            .subcategory-grid {
                grid-template-columns: 1fr;
            }
        }

        /* Картка-кнопка підкатегорії — той самий стиль, що й напрямки на головній */
        .subcategory-card {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            gap: 16px;
            padding: 22px;
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 16px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3);
            color: #ffffff;
            text-decoration: none;
            transition: transform 0.15s ease, border-color 0.15s ease;
        }

        .subcategory-card:hover {
            transform: translateY(-3px);
            border-color: rgba(91, 140, 255, 0.5);
        }

        .subcategory-card__icon {
            width: 52px;
            height: 52px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--accent);
            background: rgba(91, 140, 255, 0.12);
            border: 1px solid rgba(91, 140, 255, 0.25);
        }

        .subcategory-card__icon svg {
            width: 26px;
            height: 26px;
        }

        .subcategory-card__name {
            margin: 0;
            font-size: 1.2rem;
            font-weight: 700;
        }

        /* «Інші категорії» — компактні «пігулки» з іконкою, що переносяться
           в рядки: не розтягують сторінку так, як великі картки. */
        .other-categories {
            margin-top: 48px;
        }

        .other-categories__title {
            margin: 0 0 16px;
            font-size: 1.3rem;
            font-weight: 800;
        }

        .other-categories__list {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin: 0;
            padding: 0;
            list-style: none;
        }

        .other-categories__link {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 9px 16px;
            border-radius: 999px;
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            color: #ffffff;
            font-size: 0.92rem;
            font-weight: 600;
            text-decoration: none;
            transition: border-color 0.15s ease, background 0.15s ease;
        }

        .other-categories__link:hover {
            border-color: rgba(91, 140, 255, 0.5);
            background: rgba(91, 140, 255, 0.12);
        }

        .other-categories__link svg {
            width: 16px;
            height: 16px;
            color: var(--accent);
            flex-shrink: 0;
        }

        /* Мобільний: дві рівні колонки — у ряд по одній «пігулці» (~180px
           на 316px) блок розтягувався до ~700px. Довга назва переноситься. */
        @media (max-width: 560px) {
            .other-categories {
                margin-top: 36px;
            }

            .other-categories__list {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 8px;
            }

            .other-categories__link {
                display: flex;
                height: 100%;
                padding: 8px 12px;
                border-radius: 14px;
                font-size: 0.85rem;
                line-height: 1.3;
            }
        }

        @media (max-width: 600px) {
            .site-header {
                justify-content: center;
                padding: 16px;
                flex-wrap: wrap;
                gap: 12px;
            }
        }
    </style>
    <?php include __DIR__ . '/../app/header.php'; ?>
</head>
<body>
    <?php include __DIR__ . '/../app/site-header.php'; ?>

    <div class="page">
        <a class="back-link" href="index.php"><?= htmlspecialchars(t('back_to_all_directions'), ENT_QUOTES) ?></a>

<?php if ($category === false): ?>
        <h1 class="category__title"><?= htmlspecialchars(t('category_not_found'), ENT_QUOTES) ?></h1>
        <p class="category__empty"><?= htmlspecialchars(t('category_not_found_text'), ENT_QUOTES) ?></p>
<?php else: ?>
        <h1 class="category__title"><?= htmlspecialchars(localized_name($category), ENT_QUOTES) ?></h1>

        <?php if ($subcategories === []): ?>
        <p class="category__empty"><?= htmlspecialchars(t('category_empty'), ENT_QUOTES) ?></p>
        <?php else: ?>
        <?php $adPopupCats = [(int) $category['id']]; /* таргетинг спливаючої реклами (app/ad-popup.php) */ ?>
        <div class="subcategory-grid">
            <?php foreach (array_values($subcategories) as $i => $subcategory): ?>
                <?php
                $sid = (int) $subcategory['id'];
                $icon = $subcategoryIcons[$subcategory['slug']]
                    ?? $categoryIcons[$category['slug']]
                    ?? 'shapes';
                ?>
                <a class="subcategory-card" href="catalog.php?subcategory=<?= $sid ?>">
                    <span class="subcategory-card__icon">
                        <i data-lucide="<?= htmlspecialchars($icon, ENT_QUOTES) ?>"></i>
                    </span>
                    <h2 class="subcategory-card__name"><?= htmlspecialchars(localized_name($subcategory), ENT_QUOTES) ?></h2>
                </a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php if ($otherCategories !== []): ?>
        <nav class="other-categories" aria-labelledby="otherCategoriesTitle">
            <h2 class="other-categories__title" id="otherCategoriesTitle"><?= htmlspecialchars(t('category_others'), ENT_QUOTES) ?></h2>
            <ul class="other-categories__list">
                <?php foreach ($otherCategories as $other): ?>
                <li>
                    <a class="other-categories__link" href="category.php?id=<?= (int) $other['id'] ?>">
                        <i data-lucide="<?= htmlspecialchars($categoryIcons[$other['slug']] ?? 'shapes', ENT_QUOTES) ?>"></i>
                        <?= htmlspecialchars(localized_name($other), ENT_QUOTES) ?>
                    </a>
                </li>
                <?php endforeach; ?>
            </ul>
        </nav>
        <?php endif; ?>
<?php endif; ?>
    </div>

    <script src="/assets/js/vendor/lucide-1.71.0.min.js"></script>
    <script>lucide.createIcons();</script>

    <?php include __DIR__ . '/../app/footer.php'; ?>
</body>
</html>
