<?php

declare(strict_types=1);

/**
 * AI LAB HUB — картка AI-продукту.
 *
 * Дані конкретного продукту (?id=N) завантажуються з БД разом із
 * категоріями, підкатегоріями та тарифними планами.
 */

require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/translations.php';
require_once __DIR__ . '/../app/analytics.php';
require_once __DIR__ . '/../app/subcategory-note.php';
require_once __DIR__ . '/../app/paw-icon.php';
require_once __DIR__ . '/../app/promo.php';
require_once __DIR__ . '/../app/blog.php';
require_once __DIR__ . '/../app/product-translation.php';

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/database.php';

$productId = (int) ($_GET['id'] ?? 0);

$stmt = $pdo->prepare(
    "SELECT id, name, logo_url, official_url, affiliate_url,
            short_description, full_description, main_features, target_audience,
            platform, skill_level, status
     FROM products
     WHERE id = :id"
);
$stmt->execute([':id' => $productId]);
$product = $stmt->fetch();

$categories = [];
$subcategories = [];
$plans = [];

if ($product !== false) {
    analytics_log_view($pdo, 'product', (int) $product['id']);

    // Чи продукт уже в добірці поточного користувача — для стану кнопки-лапки.
    $isSaved = false;
    if (auth_check()) {
        $savedStmt = $pdo->prepare('SELECT 1 FROM saved_products WHERE user_id = :uid AND product_id = :pid LIMIT 1');
        $savedStmt->execute([':uid' => auth_user_id(), ':pid' => $productId]);
        $isSaved = (bool) $savedStmt->fetchColumn();
    }


    $catStmt = $pdo->prepare(
        "SELECT c.id, c.name, c.name_en, c.slug
         FROM product_categories pc
         JOIN categories c ON c.id = pc.category_id
         WHERE pc.product_id = :id
         ORDER BY c.name"
    );
    $catStmt->execute([':id' => $productId]);
    $categories = $catStmt->fetchAll();

    $subStmt = $pdo->prepare(
        "SELECT s.id, s.name, s.name_en, s.slug, sc.slug AS category_slug
         FROM product_subcategories ps
         JOIN subcategories s ON s.id = ps.subcategory_id
         JOIN categories sc ON sc.id = s.category_id
         WHERE ps.product_id = :id
         ORDER BY s.name"
    );
    $subStmt->execute([':id' => $productId]);
    $subcategories = $subStmt->fetchAll();

    $planStmt = $pdo->prepare(
        "SELECT id, plan_name, price, period, description
         FROM pricing_plans
         WHERE product_id = :id
         ORDER BY price ASC, id ASC"
    );
    $planStmt->execute([':id' => $productId]);
    $plans = $planStmt->fetchAll();
}

/** Переклад поля картки продукту поточною мовою (кеш у product_translations; ліміт повторного перекладу — app/product-translation.php). */
function localized_product_field(PDO $pdo, array $product, string $field): string
{
    return product_localized_field($pdo, $product, $field);
}

/** Переклад поля тарифного плану поточною мовою (кеш у pricing_plan_translations). */
function localized_plan_field(PDO $pdo, array $plan, string $field): string
{
    return localized_field($pdo, 'pricing_plan_translations', 'plan_id', $plan, $field);
}

/** Ініціали для логотипа-заглушки (по словах / CamelCase). */
function product_initials(string $name): string
{
    $parts = preg_split('/\s+|(?<=\p{Ll})(?=\p{Lu})/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    if (count($parts) >= 2) {
        return mb_strtoupper(mb_substr($parts[0], 0, 1) . mb_substr($parts[1], 0, 1));
    }
    return mb_strtoupper(mb_substr($name, 0, 2));
}

/** Людські назви платформ ("web,mobile" -> "Веб / Мобільний"). */
function platform_label(?string $platform): string
{
    if ($platform === null || $platform === '') {
        return '—';
    }
    $map = ['web' => t('platform_web'), 'mobile' => t('platform_mobile'), 'desktop' => t('platform_desktop')];
    $out = [];
    foreach (explode(',', $platform) as $p) {
        $out[] = $map[$p] ?? $p;
    }
    return implode(' / ', $out);
}

/** Людський опис рівня навичок. */
function skill_label(string $level): string
{
    return match ($level) {
        'basic' => t('skill_basic'),
        'course' => t('skill_course'),
        default => t('skill_none'),
    };
}

/** HTML ціни тарифу для блоку планів (напр. '$9 <span>/ міс</span>'). */
function plan_price(array $plan): string
{
    // Ціна не вказана (NULL) — «за запитом», а не «$0».
    if ($plan['price'] === null && $plan['period'] !== 'free') {
        return htmlspecialchars(t('price_on_request'), ENT_QUOTES);
    }
    $amount = (float) $plan['price'];
    $price = '$' . rtrim(rtrim(number_format($amount, 2, '.', ''), '0'), '.');
    if ($plan['period'] === 'free' || $amount <= 0) {
        return $price;
    }
    $periods = [
        'week' => '/ ' . t('unit_week'),
        'month' => '/ ' . t('unit_month'),
        'year' => '/ ' . t('unit_year'),
        'one_time' => t('unit_one_time'),
    ];
    $suffix = $periods[$plan['period']] ?? '';
    return $suffix !== '' ? $price . ' <span>' . $suffix . '</span>' : $price;
}

$pageTitle = $product !== false ? $product['name'] : t('product_not_found');
if ($product === false) {
    social_og_off();   // неіснуючий продукт — без превʼю
    // Справжній 404 (раніше 200 «Продукт не знайдено», soft 404); сторінка для людей та сама.
    http_response_code(404);
}

?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars(current_lang(), ENT_QUOTES) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>AI LAB HUB — <?= htmlspecialchars($pageTitle, ENT_QUOTES) ?></title>
    <?php if ($product === false): ?><meta name="robots" content="noindex, nofollow"><?php endif; ?>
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
            max-width: 960px;
            margin: 0 auto;
            padding: 24px 24px 72px;
        }

        /* 1. Логотип + назва продукту */
        .product-head {
            display: flex;
            align-items: center;
            gap: 18px;
            flex-wrap: wrap;
        }

        .product-head__logo {
            width: 64px;
            height: 64px;
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.6rem;
            font-weight: 800;
            background: linear-gradient(135deg, #2116ad, #5b8cff);
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.35);
        }

        .product-head__logo--img {
            overflow: hidden;
            background: #ffffff;
        }

        .product-head__logo--img img {
            display: block;
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .product-head__name {
            margin: 0;
            font-size: clamp(1.8rem, 5vw, 2.6rem);
            font-weight: 800;
            letter-spacing: 0.02em;
        }

        /* Лапка «зберегти в добірку» поряд із назвою — трохи більша, ніж у картці. */
        .product-head .save-btn {
            width: 48px;
            height: 48px;
            flex-shrink: 0;
        }

        .product-head .save-btn .paw-icon,
        .product-head .save-btn svg {
            width: 28px;
            height: 28px;
        }

        /* Кнопки */
        .btn {
            display: inline-block;
            padding: 12px 24px;
            border-radius: 999px;
            font-size: 1rem;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid transparent;
            transition: transform 0.15s ease, background 0.15s ease, border-color 0.15s ease;
        }

        .btn:active {
            transform: translateY(1px);
        }

        .btn--primary {
            background: #ffffff;
            color: #00032c;
        }

        .btn--primary:hover {
            background: rgba(255, 255, 255, 0.88);
        }

        .btn--ghost {
            background: transparent;
            color: #ffffff;
            border-color: rgba(255, 255, 255, 0.4);
        }

        .btn--ghost:hover {
            background: rgba(255, 255, 255, 0.1);
        }

        .btn--block {
            display: block;
            width: 100%;
            text-align: center;
        }

        .product-cta {
            margin-top: 24px;
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .affiliate-badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            font-size: 0.78rem;
            color: rgba(255, 255, 255, 0.55);
            cursor: help;
        }

        .affiliate-badge svg {
            width: 14px;
            height: 14px;
            flex-shrink: 0;
        }

        /* 3. Короткий опис */
        .orig-lang-note {
            margin: 24px 0 0;
            padding: 8px 14px;
            border: 1px solid rgba(251, 191, 36, 0.5);
            border-radius: 12px;
            background: rgba(251, 191, 36, 0.12);
            font-size: 0.85rem;
        }
        .product-summary {
            margin-top: 32px;
        }

        .product-summary p {
            margin: 0 0 16px;
            font-size: 1.08rem;
            color: var(--text-muted);
            max-width: 62ch;
        }

        /* 4. Бейджі */
        .badges {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 28px;
        }

        .badge {
            display: inline-block;
            padding: 6px 14px;
            border-radius: 999px;
            font-size: 0.85rem;
            font-weight: 600;
            letter-spacing: 0.02em;
            background: var(--card-bg);
            border: 1px solid var(--card-border);
        }

        .badge--accent {
            background: rgba(91, 140, 255, 0.2);
            border-color: rgba(91, 140, 255, 0.5);
        }

        /* Секції */
        .section {
            margin-top: 48px;
        }

        .section__title {
            margin: 0 0 18px;
            font-size: 1.4rem;
            font-weight: 700;
        }

        .feature-list {
            margin: 0;
            padding: 0;
            list-style: none;
            display: grid;
            gap: 12px;
        }

        .feature-list li {
            position: relative;
            padding: 14px 18px 14px 46px;
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 12px;
            color: var(--text-muted);
        }

        .feature-list li::before {
            content: "";
            position: absolute;
            left: 18px;
            top: 50%;
            width: 10px;
            height: 10px;
            margin-top: -5px;
            border-radius: 50%;
            background: var(--accent);
            box-shadow: 0 0 0 4px rgba(91, 140, 255, 0.25);
        }

        .section__text {
            margin: 0;
            font-size: 1.05rem;
            color: var(--text-muted);
            max-width: 62ch;
        }

        /* 8. Статті на цю тему */
        .related-articles {
            margin: 0;
            padding: 0;
            list-style: none;
            display: grid;
            gap: 12px;
        }

        .related-articles li {
            padding: 16px 18px;
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 12px;
        }

        .related-articles__link {
            color: #bcd0ff;
            font-weight: 700;
            text-decoration: none;
            overflow-wrap: anywhere;
        }

        .related-articles__link:hover {
            color: #ffffff;
            text-decoration: underline;
        }

        .related-articles__desc {
            margin: 6px 0 0;
            font-size: 0.95rem;
            color: var(--text-muted);
        }

        /* 7. Тарифні плани */
        .plans {
            display: grid;
            gap: 18px;
            grid-template-columns: 1fr;
        }

        .plan {
            display: flex;
            flex-direction: column;
            padding: 24px;
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 16px;
        }

        .plan--featured {
            border-color: rgba(91, 140, 255, 0.6);
            background: rgba(91, 140, 255, 0.12);
        }

        .plan__name {
            margin: 0 0 6px;
            font-size: 1.15rem;
            font-weight: 700;
        }

        .plan__price {
            margin: 0 0 14px;
            font-size: 1.9rem;
            font-weight: 800;
        }

        .plan__price span {
            font-size: 0.95rem;
            font-weight: 500;
            color: var(--text-muted);
        }

        .plan__desc {
            margin: 0 0 20px;
            font-size: 0.98rem;
            color: var(--text-muted);
            flex: 1;
        }

        /* Порівняльна таблиця планів — від 768px */
        @media (min-width: 768px) {
            .plans {
                grid-template-columns: repeat(3, 1fr);
                align-items: stretch;
            }
        }

        /* 8. Нижні бейджі */
        .footer-badges {
            margin-top: 56px;
            padding-top: 28px;
            border-top: 1px solid var(--card-border);
            display: flex;
            flex-wrap: wrap;
            gap: 24px;
        }

        .footer-badge {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .footer-badge__label {
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: rgba(255, 255, 255, 0.55);
        }

        .footer-badge__value {
            font-size: 1rem;
            font-weight: 600;
        }

        @media (max-width: 600px) {
            .site-header {
                justify-content: center;
                padding: 16px;
                flex-wrap: wrap;
                gap: 12px;
            }

            .product-head {
                justify-content: center;
                text-align: center;
            }
        }
    </style>
    <?php include __DIR__ . '/../app/header.php'; ?>
</head>
<body>
    <?php include __DIR__ . '/../app/site-header.php'; ?>

    <div class="page">
        <?php include __DIR__ . '/../app/back-button.php'; ?>
<?php if ($product === false): ?>
        <div class="product-head">
            <h1 class="product-head__name"><?= htmlspecialchars(t('product_not_found'), ENT_QUOTES) ?></h1>
        </div>
        <div class="product-summary">
            <p><?= htmlspecialchars(t('product_not_found_text'), ENT_QUOTES) ?></p>
            <a class="btn btn--ghost" href="index.php"><?= htmlspecialchars(t('back_to_directions'), ENT_QUOTES) ?></a>
        </div>
<?php else: ?>
        <?php
        $shortDescription = localized_product_field($pdo, $product, 'short_description');
        $fullDescription = localized_product_field($pdo, $product, 'full_description');
        // Превʼю посилання (app/social.php): назва, короткий опис і логотип продукту, якщо він є.
        social_og(['title' => $product['name'] . ' — AI LAB HUB', 'description' => $shortDescription, 'type' => 'product']);
        $summaryText = $fullDescription !== '' ? $fullDescription : $shortDescription;
        $targetAudience = localized_product_field($pdo, $product, 'target_audience');
        $features = array_values(array_filter(array_map(
            'trim',
            preg_split('/\r\n|\r|\n/', localized_product_field($pdo, $product, 'main_features')) ?: []
        ), static fn($f) => $f !== ''));
        $planCount = count($plans);
        $isAffiliateLink = !empty($product['affiliate_url']);
        $visitUrl = $isAffiliateLink ? $product['affiliate_url'] : $product['official_url'];
        ?>
        <!-- 1. Логотип + назва продукту -->
        <div class="product-head">
            <?php
            // Логотип — лише локальний файл із assets/images/logos (CRM-завантаження або іконка з магазину); інакше ініціали.
            $logoRel = ltrim((string) ($product['logo_url'] ?? ''), '/');
            $hasLogo = preg_match('#^assets/images/logos/[A-Za-z0-9._-]+\.(png|jpe?g|webp|svg)$#', $logoRel) === 1 && is_file(__DIR__ . '/' . $logoRel);
            if ($hasLogo && !str_ends_with($logoRel, '.svg')) {
                social_og(['image' => '/' . $logoRel]);
            }
            ?>
            <?php if ($hasLogo): ?>
            <div class="product-head__logo product-head__logo--img"><img src="/<?= htmlspecialchars($logoRel, ENT_QUOTES) ?>" alt="" width="64" height="64"></div>
            <?php else: ?>
            <div class="product-head__logo"><?= htmlspecialchars(product_initials($product['name']), ENT_QUOTES) ?></div>
            <?php endif; ?>
            <h1 class="product-head__name"><?= htmlspecialchars($product['name'], ENT_QUOTES) ?></h1>
            <?php $saveLabel = $isSaved ? t('saved_btn_unsave') : t('saved_btn_save'); ?>
            <button type="button"
                    class="save-btn<?= $isSaved ? ' is-saved' : '' ?>"
                    data-product-id="<?= (int) $product['id'] ?>"
                    data-saved="<?= $isSaved ? '1' : '0' ?>"
                    aria-pressed="<?= $isSaved ? 'true' : 'false' ?>"
                    aria-label="<?= htmlspecialchars($saveLabel, ENT_QUOTES) ?>"
                    title="<?= htmlspecialchars($saveLabel, ENT_QUOTES) ?>"><?= paw_icon_use() ?></button>
        </div>

        <!-- 2. Кнопка переходу на сайт -->
        <div class="product-cta">
            <a class="btn btn--primary" href="<?= $visitUrl ? 'go.php?product_id=' . (int) $product['id'] : '#' ?>"<?= $visitUrl ? ' target="_blank" rel="noopener' . ($isAffiliateLink ? ' sponsored' : '') . '"' : '' ?>><?= htmlspecialchars(t('product_visit_site'), ENT_QUOTES) ?></a>
            <?php if ($isAffiliateLink): ?>
            <span class="affiliate-badge" title="<?= htmlspecialchars(t('product_affiliate_tooltip'), ENT_QUOTES) ?>">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
                <?= htmlspecialchars(t('product_affiliate_badge'), ENT_QUOTES) ?>
            </span>
            <?php endif; ?>
        </div>

        <!-- 3. Короткий опис -->
        <?php if (!empty($GLOBALS['tr_original_shown'])): // перекладу ще нема (ліміт / черга) — чесно кажемо, що це оригінал ?>
        <p class="orig-lang-note" role="note"><?= htmlspecialchars(sprintf(t('mp_original_lang'), 'UA'), ENT_QUOTES) ?></p>
        <?php endif; ?>
        <div class="product-summary">
            <p<?= !empty($GLOBALS['tr_original_shown']) ? ' lang="' . htmlspecialchars(translation_source_lang(), ENT_QUOTES) . '"' : '' ?>><?= htmlspecialchars($summaryText, ENT_QUOTES) ?></p>
            <a class="btn btn--ghost" href="#"><?= htmlspecialchars(t('btn_details'), ENT_QUOTES) ?></a>
        </div>

        <!-- 4. Бейджі категорії та підкатегорії -->
        <div class="badges">
            <?php foreach ($categories as $categoryRow): ?>
                <span class="badge"><?= htmlspecialchars(localized_name($categoryRow), ENT_QUOTES) ?></span>
            <?php endforeach; ?>
            <?php foreach ($subcategories as $subcategoryRow): ?>
                <span class="badge badge--accent"><?= htmlspecialchars(localized_name($subcategoryRow), ENT_QUOTES) ?></span>
            <?php endforeach; ?>
        </div>

        <?= subcategory_note_html(array_column($subcategories, 'slug')) ?>
        <?= product_note_html($pdo, (int) $product['id']) ?>

        <!-- Відеореклама (product_page): під описом; без реклами нічого не видно -->
        <?php
        // Таргетинг спливаючої реклами (app/ad-popup.php з підвалу).
        $adPopupCats = array_map('intval', array_column($categories, 'id'));
        $adPopupSubs = array_map('intval', array_column($subcategories, 'id'));
        $adPopupPage = ['product' => (int) $product['id']];
        ?>
        <?= promo_slot($pdo, 'product_page', array_map('intval', array_column($categories, 'id')), array_map('intval', array_column($subcategories, 'id')), ['product' => (int) $product['id']]) ?>

        <!-- 5. Основні функції -->
        <?php if ($features !== []): ?>
        <section class="section">
            <h2 class="section__title"><?= htmlspecialchars(t('product_features_title'), ENT_QUOTES) ?></h2>
            <ul class="feature-list">
                <?php foreach ($features as $feature): ?>
                    <li><?= htmlspecialchars($feature, ENT_QUOTES) ?></li>
                <?php endforeach; ?>
            </ul>
        </section>
        <?php endif; ?>

        <!-- 6. Для кого призначений -->
        <?php if ($targetAudience !== ''): ?>
        <section class="section">
            <h2 class="section__title"><?= htmlspecialchars(t('product_audience_title'), ENT_QUOTES) ?></h2>
            <p class="section__text"><?= htmlspecialchars($targetAudience, ENT_QUOTES) ?></p>
        </section>
        <?php endif; ?>

        <!-- 7. Тарифні плани -->
        <?php if ($planCount > 0): ?>
        <section class="section">
            <h2 class="section__title"><?= htmlspecialchars(t('product_plans_title'), ENT_QUOTES) ?></h2>
            <div class="plans">
                <?php foreach ($plans as $idx => $plan): ?>
                    <?php $featured = $planCount === 3 && $idx === 1; ?>
                    <div class="plan<?= $featured ? ' plan--featured' : '' ?>">
                        <h3 class="plan__name"><?= htmlspecialchars(localized_plan_field($pdo, $plan, 'plan_name'), ENT_QUOTES) ?></h3>
                        <p class="plan__price"><?= plan_price($plan) ?></p>
                        <p class="plan__desc"><?= htmlspecialchars(localized_plan_field($pdo, $plan, 'description'), ENT_QUOTES) ?></p>
                        <a class="btn <?= $featured ? 'btn--primary' : 'btn--ghost' ?> btn--block" href="#"><?= htmlspecialchars(t('product_plan_select'), ENT_QUOTES) ?></a>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>

        <!-- 8. Статті блогу на тему продукту (за підкатегоріями й категоріями, BLOG_ARTICLE_TOPICS) -->
        <?php
        $relatedArticles = blog_articles_for_taxonomy(
            array_column($categories, 'slug'),
            array_map(static fn(array $s): string => $s['category_slug'] . '/' . $s['slug'], $subcategories),
            current_lang()
        );
        ?>
        <?php if ($relatedArticles !== []): ?>
        <section class="section">
            <h2 class="section__title"><?= htmlspecialchars(t('product_related_articles_title'), ENT_QUOTES) ?></h2>
            <ul class="related-articles">
                <?php foreach ($relatedArticles as $relatedArticle): ?>
                    <li>
                        <a class="related-articles__link" href="<?= htmlspecialchars(blog_article_url($relatedArticle['slug'], current_lang()), ENT_QUOTES) ?>" lang="<?= htmlspecialchars($relatedArticle['lang'], ENT_QUOTES) ?>"><?= htmlspecialchars($relatedArticle['title'], ENT_QUOTES) ?></a>
                        <?php if ($relatedArticle['description'] !== ''): ?>
                            <p class="related-articles__desc" lang="<?= htmlspecialchars($relatedArticle['lang'], ENT_QUOTES) ?>"><?= htmlspecialchars($relatedArticle['description'], ENT_QUOTES) ?></p>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
        <?php endif; ?>

        <!-- 9. Нижні бейджі: платформа і рівень навичок -->
        <div class="footer-badges">
            <div class="footer-badge">
                <span class="footer-badge__label"><?= htmlspecialchars(t('product_platform_label'), ENT_QUOTES) ?></span>
                <span class="footer-badge__value"><?= htmlspecialchars(platform_label($product['platform']), ENT_QUOTES) ?></span>
            </div>
            <div class="footer-badge">
                <span class="footer-badge__label"><?= htmlspecialchars(t('product_skill_label'), ENT_QUOTES) ?></span>
                <span class="footer-badge__value"><?= htmlspecialchars(skill_label((string) $product['skill_level']), ENT_QUOTES) ?></span>
            </div>
        </div>
<?php endif; ?>
    </div>
    <?php include __DIR__ . '/../app/footer.php'; ?>
</body>
</html>
