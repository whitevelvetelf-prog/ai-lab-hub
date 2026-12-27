<?php

declare(strict_types=1);

/**
 * AI LAB HUB — каталог AI-інструментів.
 *
 * Список продуктів завантажується з БД (лише status = 'published').
 *
 * Параметри:
 *   ?category={id}    — продукти цієї категорії (через product_categories);
 *   ?subcategory={id} — продукти цієї підкатегорії (через product_subcategories);
 *   ?search={текст}   — повнотекстова видача пошуку з шапки (Enter без
 *                       вибору підказки веде саме сюди, api-search.php
 *                       живить сам випадаючий список під час вводу).
 *
 *   ?page={n}         — сторінка списку: по CATALOG_PER_PAGE карток.
 *
 * Категорія/підкатегорія — звичайний перегляд розділу, заголовок дорівнює
 * його назві. Пошук — окрема гілка нижче, заголовок містить сам запит.
 */

require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/translations.php';
require_once __DIR__ . '/../app/paw-icon.php';
require_once __DIR__ . '/../app/promo.php';
require_once __DIR__ . '/../app/search.php';
require_once __DIR__ . '/../app/analytics.php';
require_once __DIR__ . '/../app/search-log.php';
require_once __DIR__ . '/../app/subcategory-note.php';

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/database.php';

/** Карток на сторінці списку: ділиться на 3, 2 і 1 колонку сітки. */
const CATALOG_PER_PAGE = 60;

$subcategoryId = (int) ($_GET['subcategory'] ?? 0);
$categoryId    = (int) ($_GET['category'] ?? 0);
$searchQuery   = mb_substr(trim((string) preg_replace('/\s+/u', ' ', (string) ($_GET['search'] ?? ''))), 0, SEARCH_MAX_QUERY);
// Будь-який ?search= — сторінка пошуку (і коротка чи порожня — теж: не весь каталог).
$isSearch      = array_key_exists('search', $_GET);
$searchResult  = null;
$searchSections = [];
$searchBroadCats = [];

// page_slug — вид сторінки каталогу для ємності місць реклами (app/promo-placements.php):
// sub:<id> — підкатегорія, cat:<id> — усі продукти категорії, search — пошук, all — усі продукти.
analytics_log_view($pdo, 'other', null, $isSearch ? 'search'
    : ($subcategoryId > 0 ? 'sub:' . $subcategoryId : ($categoryId > 0 ? 'cat:' . $categoryId : 'all')));

$pageHeading = t('catalog_default_title');
$backLink    = null;
$listTotal   = 0;
$listPages   = 1;
$listNo      = 1;

/** Одна сторінка списку опублікованих продуктів; кількість і номер сторінки — у $listTotal / $listPages / $listNo. */
$listPage = static function (string $join = '', string $where = '1 = 1', array $params = []) use ($pdo, &$listTotal, &$listPages, &$listNo): array {
    $cnt = $pdo->prepare("SELECT COUNT(*) FROM products p $join WHERE $where AND p.status = 'published'");
    $cnt->execute($params);
    $listTotal = (int) $cnt->fetchColumn();
    $listPages = max(1, (int) ceil($listTotal / CATALOG_PER_PAGE));
    $listNo = min($listPages, max(1, (int) (is_scalar($_GET['page'] ?? 1) ? $_GET['page'] ?? 1 : 1)));
    $st = $pdo->prepare("SELECT p.id, p.name, p.short_description FROM products p $join
                          WHERE $where AND p.status = 'published' ORDER BY p.id
                          LIMIT " . CATALOG_PER_PAGE . ' OFFSET ' . (($listNo - 1) * CATALOG_PER_PAGE));
    $st->execute($params);

    return $st->fetchAll();
};

if ($isSearch) {
    $pageHeading = sprintf(t('search_results_heading'), $searchQuery);
    $products = [];
    if (!search_rate_ok($pdo)) {
        http_response_code(429);
        $searchResult = ['status' => 'limited', 'total' => 0, 'ids' => [], 'page' => 1, 'pages' => 1, 'layout' => null];
    } else {
        $searchResult = search_products($pdo, $searchQuery, (int) ($_GET['page'] ?? 1));
        if ($searchResult['ids'] !== []) {
            $byId = [];
            $in = implode(',', $searchResult['ids']);
            foreach ($pdo->query("SELECT id, name, short_description FROM products WHERE id IN ($in) AND status = 'published'") as $row) {
                $byId[(int) $row['id']] = $row;
            }
            foreach ($searchResult['ids'] as $sid) {
                if (isset($byId[$sid])) {
                    $products[] = $byId[$sid];
                }
            }
        }
        if ($searchResult['status'] === 'broad') {
            $searchBroadCats = $pdo->query(
                "SELECT c.id, c.name, c.name_en, COUNT(pc.product_id) AS cnt FROM categories c
                 JOIN product_categories pc ON pc.category_id = c.id
                 JOIN products p ON p.id = pc.product_id AND p.status = 'published'
                 GROUP BY c.id, c.name, c.name_en ORDER BY c.id"
            )->fetchAll();
        } elseif ($searchResult['status'] === 'empty' || $searchResult['status'] === 'invalid') {
            $searchSections = search_matching_sections($pdo, $searchQuery);
        }
        if ($searchResult['status'] === 'empty' && (int) ($_GET['page'] ?? 1) <= 1) {
            search_log_zero($pdo, $searchQuery, current_lang());
        }
        search_log_query($pdo, $searchQuery, 'catalog', (int) $searchResult['total']);
    }
} elseif ($subcategoryId > 0) {
    $subStmt = $pdo->prepare("SELECT id, name, name_en, slug, category_id FROM subcategories WHERE id = :id");
    $subStmt->execute([':id' => $subcategoryId]);
    $subcategory = $subStmt->fetch();

    if ($subcategory === false) {
        $pageHeading = t('catalog_subcategory_not_found');
        $products = [];
    } else {
        $pageHeading = localized_name($subcategory);
        $backLink = ['href' => 'category.php?id=' . (int) $subcategory['category_id'], 'label' => t('back_to_direction')];

        $products = $listPage("JOIN product_subcategories ps ON ps.product_id = p.id", 'ps.subcategory_id = :id', [':id' => $subcategoryId]);
    }
} elseif ($categoryId > 0) {
    $catStmt = $pdo->prepare("SELECT id, name, name_en FROM categories WHERE id = :id");
    $catStmt->execute([':id' => $categoryId]);
    $category = $catStmt->fetch();

    if ($category === false) {
        $pageHeading = t('category_not_found');
        $products = [];
    } else {
        $pageHeading = localized_name($category);
        $backLink = ['href' => 'category.php?id=' . (int) $category['id'], 'label' => t('back_to_direction')];

        $products = $listPage("JOIN product_categories pc ON pc.product_id = p.id", 'pc.category_id = :id', [':id' => $categoryId]);
    }
} else {
    $products = $listPage();
}

// Тарифні плани — для бейджа ціни на картці.
// Короткі описи карток поточною мовою (готові переклади одним запитом, без машинного перекладу).
$shortDescs = localized_short_descriptions($pdo, $products);

$plansByProduct = [];
if ($products !== []) {
    $planIds = implode(',', array_map(static fn($p) => (int) $p['id'], $products));
    foreach ($pdo->query("SELECT product_id, price, period FROM pricing_plans WHERE product_id IN ($planIds) ORDER BY price ASC") as $plan) {
        $plansByProduct[(int) $plan['product_id']][] = $plan;
    }
}

// Які продукти вже в добірці поточного користувача — для стану кнопки-лапки.
$savedIds = [];
if (auth_check()) {
    $savedStmt = $pdo->prepare('SELECT product_id FROM saved_products WHERE user_id = :uid');
    $savedStmt->execute([':uid' => auth_user_id()]);
    $savedIds = array_map('intval', $savedStmt->fetchAll(PDO::FETCH_COLUMN));
}

/** Бейдж ціни: [текст, чи безкоштовний]. */
function price_badge(array $plans): array
{
    // Тарифів немає зовсім — ціна невідома, а не «безкоштовно».
    if ($plans === []) {
        return [t('price_not_specified'), false];
    }
    $paid = array_filter($plans, static fn($p) => $p['period'] !== 'free' && (float) $p['price'] > 0);
    if ($paid === []) {
        // Тариф без ціни (price NULL, не 'free') — «за запитом», а не безкоштовний.
        $onRequest = array_filter($plans, static fn($p) => $p['period'] !== 'free' && $p['price'] === null);
        return $onRequest !== [] ? [t('price_on_request'), false] : [t('price_free'), true];
    }
    usort($paid, static fn($a, $b) => (float) $a['price'] <=> (float) $b['price']);
    $cheapest = $paid[0];
    $periods = [
        'week' => '/' . t('unit_week'),
        'month' => '/' . t('unit_month'),
        'year' => '/' . t('unit_year'),
        'one_time' => ' ' . t('unit_one_time'),
    ];
    $price = rtrim(rtrim(number_format((float) $cheapest['price'], 2, '.', ''), '0'), '.');
    return [t('price_from') . ' $' . $price . ($periods[$cheapest['period']] ?? ''), false];
}

// Палітра квадратів-заглушок замість логотипів (за порядком продуктів).
// Тимчасово: просто колір, без тексту — поки продукт не отримає реальний
// логотип при доданні через CRM.
$cardColors = [
    'linear-gradient(135deg, #2116ad, #5b8cff)',
    'linear-gradient(135deg, #0f9d58, #34d399)',
    'linear-gradient(135deg, #db2777, #f472b6)',
    'linear-gradient(135deg, #d97706, #fbbf24)',
    'linear-gradient(135deg, #4f46e5, #818cf8)',
    'linear-gradient(135deg, #0891b2, #22d3ee)',
];

?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars(current_lang(), ENT_QUOTES) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>AI LAB HUB — <?= htmlspecialchars($pageHeading, ENT_QUOTES) ?><?= !$isSearch && $listNo > 1 ? ' — ' . htmlspecialchars(sprintf(t('search_page_of'), $listNo, $listPages), ENT_QUOTES) : '' ?></title>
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

        .catalog__title {
            margin: 0 0 32px;
            font-size: clamp(1.8rem, 5vw, 2.6rem);
            font-weight: 800;
            letter-spacing: 0.02em;
        }

        .catalog__empty {
            color: var(--text-muted);
        }

        .catalog__empty a {
            color: #bcd0ff;
        }

        /* Сітка: 3 / 2 / 1 колонки */
        .catalog-grid {
            display: grid;
            gap: 20px;
            grid-template-columns: repeat(3, 1fr);
        }

        @media (max-width: 900px) {
            .catalog-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 560px) {
            .catalog-grid {
                grid-template-columns: 1fr;
            }
        }

        /* Картка продукту */
        .product-card {
            display: flex;
            flex-direction: column;
            padding: 22px;
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 16px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3);
            transition: transform 0.15s ease, border-color 0.15s ease;
        }

        .product-card:hover {
            transform: translateY(-3px);
            border-color: rgba(91, 140, 255, 0.5);
        }

        /* Тимчасовий квадрат-заглушка замість логотипа продукту */
        .product-card__logo {
            width: 52px;
            height: 52px;
            border-radius: 12px;
            box-shadow: 0 6px 18px rgba(0, 0, 0, 0.35);
        }

        .product-card__name {
            margin: 16px 0 8px;
            font-size: 1.2rem;
            font-weight: 700;
        }

        .product-card__desc {
            margin: 0 0 18px;
            font-size: 0.95rem;
            color: var(--text-muted);
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }

        .product-card__footer {
            margin-top: auto;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
        }

        .price-badge {
            display: inline-block;
            padding: 6px 14px;
            border-radius: 999px;
            font-size: 0.82rem;
            font-weight: 600;
            letter-spacing: 0.02em;
            background: rgba(91, 140, 255, 0.2);
            border: 1px solid rgba(91, 140, 255, 0.5);
            white-space: nowrap;
        }

        .price-badge--free {
            background: rgba(52, 211, 153, 0.18);
            border-color: rgba(52, 211, 153, 0.5);
        }

        .btn {
            display: inline-block;
            padding: 9px 18px;
            border-radius: 999px;
            font-size: 0.9rem;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid rgba(255, 255, 255, 0.4);
            color: #ffffff;
            background: transparent;
            white-space: nowrap;
            transition: background 0.15s ease;
        }

        .btn:hover {
            background: rgba(255, 255, 255, 0.1);
        }

        /* Пошук: лічильник, «надто загальний», плитки розділів, пагінація, Еля. */
        .search-note { margin: -8px 0 18px; color: var(--text-muted); font-size: 0.95rem; }
        .search-note--broad { color: #ffffff; font-weight: 600; }
        .search-subtitle { margin: 24px 0 12px; font-size: 1.1rem; }
        .search-tiles { display: flex; flex-wrap: wrap; gap: 8px; margin: 0 0 16px; }
        .search-tile {
            display: inline-block; padding: 8px 14px; border-radius: 999px; text-decoration: none; color: #ffffff;
            background: var(--card-bg); border: 1px solid var(--card-border); font-size: 0.9rem;
        }
        .search-tile:hover { background: rgba(255, 255, 255, 0.1); }
        .search-tile span { color: var(--text-muted); }
        .search-pager { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; justify-content: center; margin: 24px 0 8px; }
        .search-pager__num { min-width: 42px; padding: 9px 12px; text-align: center; }
        .search-pager__num.is-current { background: rgba(91, 140, 255, 0.35); border-color: var(--accent); }
        .search-eli { margin: 16px 0; }
        .search-eli--small { text-align: center; font-size: 0.85rem; }
        .search-eli--small a { color: var(--text-muted); }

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
        <?php if ($backLink !== null): ?>
        <a class="back-link" href="<?= htmlspecialchars($backLink['href'], ENT_QUOTES) ?>"><?= htmlspecialchars($backLink['label'], ENT_QUOTES) ?></a>
        <?php endif; ?>

        <h1 class="catalog__title"><?= htmlspecialchars($pageHeading, ENT_QUOTES) ?></h1>

        <?php if (!$isSearch && !empty($subcategory)): ?>
        <?= subcategory_note_html([(string) $subcategory['slug']]) ?>
        <?php endif; ?>

        <?php
        $eliHref = 'eli.php' . ($searchQuery !== '' ? '?q=' . rawurlencode($searchQuery) : '');
        $sStatus = $searchResult['status'] ?? '';
        ?>
        <?php if ($isSearch && $sStatus === 'limited'): ?>
        <p class="catalog__empty"><?= htmlspecialchars(t('search_rate_limited'), ENT_QUOTES) ?></p>
        <?php elseif ($isSearch && $sStatus === 'broad'): ?>
        <p class="search-note search-note--broad"><?= htmlspecialchars(t('search_too_broad'), ENT_QUOTES) ?></p>
        <div class="search-tiles">
            <?php foreach ($searchBroadCats as $bc): ?>
            <a class="search-tile" href="category.php?id=<?= (int) $bc['id'] ?>"><?= htmlspecialchars(localized_name($bc), ENT_QUOTES) ?> <span>(<?= (int) $bc['cnt'] ?>)</span></a>
            <?php endforeach; ?>
        </div>
        <?php if ($products !== []): ?><h2 class="search-subtitle"><?= htmlspecialchars(t('search_broad_top'), ENT_QUOTES) ?></h2><?php endif; ?>
        <?php elseif ($isSearch && $sStatus === 'ok'): ?>
        <p class="search-note"><?= htmlspecialchars(sprintf(t('search_found'), (int) $searchResult['total']), ENT_QUOTES) ?><?php if (!empty($searchResult['layout'])): ?> · <?= htmlspecialchars(sprintf(t('search_layout_note'), $searchResult['layout']), ENT_QUOTES) ?><?php endif; ?></p>
        <?php endif; ?>

        <?php if ($products === [] && $isSearch && $sStatus !== 'broad' && $sStatus !== 'limited'): ?>
        <p class="catalog__empty"><?= htmlspecialchars(t('search_no_results'), ENT_QUOTES) ?></p>
        <?php if ($searchSections !== []): ?>
        <h2 class="search-subtitle"><?= htmlspecialchars(t('search_matching_sections'), ENT_QUOTES) ?></h2>
        <div class="search-tiles">
            <?php foreach ($searchSections as $sec): ?>
            <a class="search-tile" href="<?= $sec['type'] === 'category' ? 'category.php?id=' . $sec['id'] : 'catalog.php?subcategory=' . $sec['id'] ?>"><?= htmlspecialchars(localized_name($sec), ENT_QUOTES) ?></a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <p class="search-eli"><a class="btn" href="<?= htmlspecialchars($eliHref, ENT_QUOTES) ?>"><?= htmlspecialchars(t('search_not_found_eli'), ENT_QUOTES) ?></a></p>
        <?php elseif ($products === [] && $isSearch): ?>
        <?php elseif ($products === []): ?>
        <p class="catalog__empty"><?= htmlspecialchars(t('catalog_empty'), ENT_QUOTES) ?></p>
        <?php else: ?>
        <?php
        // Реклама — спливаючим вікном (app/ad-popup.php з підвалу); тут лише категорії сторінки для таргетингу.
        if (!$isSearch && !empty($subcategory)) {
            $adPopupCats = [(int) $subcategory['category_id']];
            $adPopupSubs = [(int) $subcategory['id']];
        } elseif (!$isSearch && !empty($category)) {
            $adPopupCats = [(int) $category['id']];
        }
        ?>
        <?php if (!$isSearch && $listPages > 1): ?>
        <p class="search-note"><?= htmlspecialchars(sprintf(t('catalog_shown'), ($listNo - 1) * CATALOG_PER_PAGE + 1, ($listNo - 1) * CATALOG_PER_PAGE + count($products), $listTotal), ENT_QUOTES) ?></p>
        <?php endif; ?>
        <div class="catalog-grid">
            <?php foreach ($products as $i => $product): ?>
                <?php
                $pid = (int) $product['id'];
                [$priceText, $isFree] = price_badge($plansByProduct[$pid] ?? []);
                $color = $cardColors[$i % count($cardColors)];
                $isSaved = in_array($pid, $savedIds, true);
                $saveLabel = $isSaved ? t('saved_btn_unsave') : t('saved_btn_save');
                ?>
                <article class="product-card">
                    <button type="button"
                            class="save-btn<?= $isSaved ? ' is-saved' : '' ?>"
                            data-product-id="<?= $pid ?>"
                            data-saved="<?= $isSaved ? '1' : '0' ?>"
                            aria-pressed="<?= $isSaved ? 'true' : 'false' ?>"
                            aria-label="<?= htmlspecialchars($saveLabel, ENT_QUOTES) ?>"
                            title="<?= htmlspecialchars($saveLabel, ENT_QUOTES) ?>"><?= paw_icon_use() ?></button>
                    <div class="product-card__logo" style="background: <?= htmlspecialchars($color, ENT_QUOTES) ?>;"></div>
                    <h2 class="product-card__name"><?= htmlspecialchars($product['name'], ENT_QUOTES) ?></h2>
                    <?php $desc = $shortDescs[$pid] ?? ['text' => (string) $product['short_description'], 'fallback' => false]; ?>
                    <?= $desc['fallback'] ? lang_only_note(translation_source_lang()) : '' ?>
                    <p class="product-card__desc"<?= $desc['fallback'] ? ' lang="' . htmlspecialchars(translation_source_lang(), ENT_QUOTES) . '"' : '' ?>><?= htmlspecialchars($desc['text'], ENT_QUOTES) ?></p>
                    <div class="product-card__footer">
                        <span class="price-badge<?= $isFree ? ' price-badge--free' : '' ?>">
                            <?= htmlspecialchars($priceText, ENT_QUOTES) ?>
                        </span>
                        <a class="btn" href="product.php?id=<?= $pid ?>"><?= htmlspecialchars(t('btn_details'), ENT_QUOTES) ?></a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
        <?php
        $pg = $isSearch ? (int) ($searchResult['page'] ?? 1) : $listNo;
        $pages = $isSearch ? ($sStatus === 'ok' ? (int) $searchResult['pages'] : 1) : $listPages;
        if ($pages > 1):
            $pgBase = $isSearch ? ['search' => $searchQuery]
                : ($subcategoryId > 0 ? ['subcategory' => $subcategoryId] : ($categoryId > 0 ? ['category' => $categoryId] : []));
            $pgUrl = static function (int $n) use ($pgBase): string {
                $q = http_build_query($pgBase + ($n > 1 ? ['page' => $n] : []));

                return 'catalog.php' . ($q !== '' ? '?' . $q : '');
            };
            // Номери: перша, остання й по одній біля поточної.
            $pgNums = array_values(array_filter(array_unique([1, $pg - 1, $pg, $pg + 1, $pages]), static fn(int $n): bool => $n >= 1 && $n <= $pages));
        ?>
        <nav class="search-pager" aria-label="<?= htmlspecialchars(sprintf(t('search_page_of'), $pg, $pages), ENT_QUOTES) ?>">
            <?php if ($pg > 1): ?><a class="btn" href="<?= htmlspecialchars($pgUrl($pg - 1), ENT_QUOTES) ?>" rel="prev"><?= htmlspecialchars(t('search_page_prev'), ENT_QUOTES) ?></a><?php endif; ?>
            <?php foreach ($pgNums as $k => $n): ?>
            <?php if ($k > 0 && $n - $pgNums[$k - 1] > 1): ?><span aria-hidden="true">…</span><?php endif; ?>
            <?php if ($n === $pg): ?><span class="btn search-pager__num is-current" aria-current="page"><?= $n ?></span><?php else: ?><a class="btn search-pager__num" href="<?= htmlspecialchars($pgUrl($n), ENT_QUOTES) ?>" aria-label="<?= htmlspecialchars(sprintf(t('search_page_of'), $n, $pages), ENT_QUOTES) ?>"><?= $n ?></a><?php endif; ?>
            <?php endforeach; ?>
            <?php if ($pg < $pages): ?><a class="btn" href="<?= htmlspecialchars($pgUrl($pg + 1), ENT_QUOTES) ?>" rel="next"><?= htmlspecialchars(t('search_page_next'), ENT_QUOTES) ?></a><?php endif; ?>
        </nav>
        <?php endif; ?>
        <?php if ($isSearch): ?>
        <p class="search-eli search-eli--small"><a href="<?= htmlspecialchars($eliHref, ENT_QUOTES) ?>"><?= htmlspecialchars(t('search_ask_eli_small'), ENT_QUOTES) ?></a></p>
        <?php endif; ?>
        <?php endif; ?>
    </div>
    <?php include __DIR__ . '/../app/footer.php'; ?>
</body>
</html>
