<?php

declare(strict_types=1);

// Стаття має власні hreflang (мовні версії через &hl=) — спільні з app/header.php не виводимо.
$GLOBALS['alh_own_hreflang'] = true;

/**
 * AI LAB HUB — Блог: стаття.
 */

require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/translations.php';
require_once __DIR__ . '/../app/blog.php';
require_once __DIR__ . '/../app/analytics.php';
require_once __DIR__ . '/../app/promo.php';

$slug = (string) ($_GET['slug'] ?? '');

// Мова статті = мова сайту (глобальний перемикач у шапці).
// &hl= — адреса мовної версії для пошуковиків (hreflang/sitemap). Вона вмикає мову лише тому, хто мову ще
// не обирав (прийшов із пошуку); обраної людиною мови hl не перебиває — інакше посилання на статтю з &hl=en
// (переклад ще в черзі) мовчки перемикало б на англійську весь сайт. Лише відкриття сторінки, не фонові запити.
if (isset($_GET['hl']) && is_string($_GET['hl']) && !lang_chosen() && lang_request_is_navigation()) {
    set_lang($_GET['hl']);
}

$pageLang = current_lang();
// Чернетки (BLOG_DRAFTS) бачать лише працівники й адміністратори — для вичитки перед публікацією.
$article = $slug !== '' ? blog_load_article($slug, $pageLang, auth_has_role('employee', 'admin')) : null;
// Перекладу цією мовою ще немає — показуємо оригінал із позначкою.
$translationPending = $article !== null && $article['lang'] !== $pageLang;
if ($article === null) {
    // Неіснуюча стаття (чи чернетка для гостя) — справжній 404 (раніше 200, soft 404); сторінка для людей та сама.
    http_response_code(404);
}

if ($article !== null) {
    // Перегляд статті — у спільну аналітику (page_views, тип 'article').
    // Статті живуть у файлах, а не в БД, тож замість page_id — slug:
    // admin-stats.php рахує загальну суму й топ статей (усі мовні версії разом).
    /** @var PDO $pdo */
    $pdo = require __DIR__ . '/../config/database.php';
    analytics_log_view($pdo, 'article', null, $slug);

    // Відеореклама (місце blog_article): перед заголовком розділу (<h2>), до якого в статті
    // вже набралося щонайменше min_chars_before символів тексту, а після якого лишається
    // щонайменше min_chars_after (правило місця в ad_placements) — не на самому початку
    // й не в кінці. Таргетинг — за категоріями статті (теми з коду + призначені в адмінці).
    // Немає такого розділу або реклами — стаття без змін.
    [$promoCats, $promoSubs] = promo_blog_article_taxonomy($pdo, $slug);
    $promoSlotHtml = $article['draft'] ? '' : promo_slot($pdo, 'blog_article', $promoCats, $promoSubs, ['article' => $slug]);
    [$adPopupCats, $adPopupSubs, $adPopupPage] = [$promoCats, $promoSubs, ['article' => $slug]];   // для спливаючої реклами
    if ($promoSlotHtml !== '') {
        $minBefore = promo_placement_rule_int($pdo, 'blog_article', 'min_chars_before', 600);
        $minAfter = promo_placement_rule_int($pdo, 'blog_article', 'min_chars_after', 400);
        $textLen = static fn(string $html): int => mb_strlen(trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'))));
        $offset = 1;
        while (($pos = stripos($article['html'], '<h2', $offset)) !== false) {
            if ($textLen(substr($article['html'], 0, $pos)) >= $minBefore) {
                if ($textLen(substr($article['html'], $pos)) >= $minAfter) {
                    $article['html'] = substr($article['html'], 0, $pos) . $promoSlotHtml . substr($article['html'], $pos);
                }
                break;
            }
            $offset = $pos + 3;
        }
    }
}

?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars($pageLang, ENT_QUOTES) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php if ($article !== null): ?>
        <title><?= htmlspecialchars($article['title'], ENT_QUOTES) ?> — AI LAB HUB</title>
        <meta name="description" content="<?= htmlspecialchars($article['description'], ENT_QUOTES) ?>">
        <?php if ($article['draft']): ?>
            <meta name="robots" content="noindex, nofollow">
        <?php endif; ?>
        <link rel="canonical" href="<?= htmlspecialchars(blog_article_url($slug, $article['lang'], true), ENT_QUOTES) ?>">
        <?php foreach (blog_article_langs($slug) as $altLang): ?>
            <link rel="alternate" hreflang="<?= htmlspecialchars($altLang, ENT_QUOTES) ?>" href="<?= htmlspecialchars(blog_article_url($slug, $altLang, true), ENT_QUOTES) ?>">
        <?php endforeach; ?>
        <link rel="alternate" hreflang="x-default" href="<?= htmlspecialchars(blog_article_url($slug, BLOG_DEFAULT_LANG, true), ENT_QUOTES) ?>">
        <?php
        $canonicalUrl = blog_article_url($slug, $article['lang'], true);
        $ogImage = BLOG_SITE_URL . '/logo.png';
        // Структуровані дані статті: лише факти з frontmatter, без рейтингів і відгуків.
        $articleLd = [
            '@context' => 'https://schema.org',
            '@type' => 'Article',
            'headline' => $article['title'],
            'description' => $article['description'],
            'inLanguage' => $article['lang'],
            'mainEntityOfPage' => $canonicalUrl,
            'image' => $ogImage,
            'author' => ['@type' => 'Organization', 'name' => 'AI LAB HUB', 'url' => BLOG_SITE_URL . '/'],
            'publisher' => ['@type' => 'Organization', 'name' => 'AI LAB HUB', 'logo' => ['@type' => 'ImageObject', 'url' => $ogImage]],
        ];
        if ($article['date'] !== '') {
            $articleLd['datePublished'] = $article['date'];
            $articleLd['dateModified'] = $article['updated'] !== '' ? $article['updated'] : $article['date'];
        }
        ?>
        <meta property="og:type" content="article">
        <meta property="og:site_name" content="AI LAB HUB">
        <meta property="og:title" content="<?= htmlspecialchars($article['title'], ENT_QUOTES) ?>">
        <meta property="og:description" content="<?= htmlspecialchars(social_cut(social_plain((string) $article['description']), 200), ENT_QUOTES) ?>">
        <meta property="og:url" content="<?= htmlspecialchars($canonicalUrl, ENT_QUOTES) ?>">
        <meta property="og:image" content="<?= htmlspecialchars($ogImage, ENT_QUOTES) ?>">
        <meta property="og:locale" content="<?= $article['lang'] === 'en' ? 'en_US' : 'uk_UA' ?>">
        <?php if ($article['date'] !== ''): ?>
            <meta property="article:published_time" content="<?= htmlspecialchars($articleLd['datePublished'], ENT_QUOTES) ?>">
            <meta property="article:modified_time" content="<?= htmlspecialchars($articleLd['dateModified'], ENT_QUOTES) ?>">
        <?php endif; ?>
        <script type="application/ld+json"><?= json_encode($articleLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
    <?php else: social_og_off(); /* неіснуюча стаття — без превʼю (app/social.php) */ ?>
        <title><?= htmlspecialchars(t('blog_not_found'), ENT_QUOTES) ?> — AI LAB HUB</title>
        <meta name="robots" content="noindex, nofollow">
    <?php endif; ?>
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
            display: flex;
            flex-direction: column;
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

        .page {
            flex: 1;
            width: 100%;
            max-width: 760px;
            margin: 0 auto;
            padding: 48px 24px 64px;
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

        .translation-pending {
            margin: 0 0 20px;
            padding: 10px 14px;
            font-size: 0.95rem;
            color: var(--text-muted);
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 10px;
        }

        .stub__title {
            margin: 0 0 28px;
            font-size: clamp(1.8rem, 5vw, 2.6rem);
            font-weight: 800;
            letter-spacing: 0.02em;
        }

        .article h2 {
            margin: 36px 0 14px;
            font-size: 1.4rem;
            font-weight: 800;
        }

        .article h3 {
            margin: 28px 0 10px;
            font-size: 1.15rem;
            font-weight: 700;
        }

        .article p {
            margin: 0 0 16px;
            font-size: 1.02rem;
            color: var(--text-muted);
        }

        .article a {
            color: #bcd0ff;
            font-weight: 600;
        }

        .article a:hover {
            color: #ffffff;
        }

        .article strong {
            color: #ffffff;
        }

        .article hr {
            margin: 32px 0 24px;
            border: 0;
            border-top: 1px solid var(--card-border);
        }

        .article ul {
            margin: 0 0 16px;
            padding-left: 20px;
            color: var(--text-muted);
        }

        .article li {
            margin-bottom: 8px;
        }

        .blog-table-wrap {
            overflow-x: auto;
            margin: 0 0 24px;
            border: 1px solid var(--card-border);
            border-radius: 12px;
        }

        .article table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.95rem;
        }

        .article th,
        .article td {
            padding: 12px 14px;
            text-align: left;
            border-bottom: 1px solid var(--card-border);
            white-space: nowrap;
        }

        .article thead th {
            background: rgba(255, 255, 255, 0.06);
            font-weight: 700;
        }

        .article tbody tr:last-child td {
            border-bottom: none;
        }

        /* Таблиці до трьох колонок переносять текст, щоб на телефоні не було горизонтальної прокрутки. */
        .article table:not(:has(th:nth-child(4))) th,
        .article table:not(:has(th:nth-child(4))) td {
            white-space: normal;
        }

        .article p.blog-fine {
            margin-top: 8px;
            font-size: 0.82rem;
            color: rgba(255, 255, 255, 0.6);
        }

        .blog-note {
            margin: 0 0 24px;
            padding: 16px 20px;
            border: 1px solid rgba(188, 208, 255, 0.35);
            border-left: 4px solid #bcd0ff;
            border-radius: 12px;
            background: rgba(0, 3, 44, 0.45);
        }

        .article .blog-note p {
            margin: 0 0 10px;
            color: rgba(255, 255, 255, 0.92);
        }

        .article .blog-note p:last-child {
            margin-bottom: 0;
        }

        .article pre.blog-code {
            margin: 0 0 20px;
            padding: 14px 16px;
            overflow-x: auto;
            border: 1px solid rgba(188, 208, 255, 0.25);
            border-radius: 10px;
            background: rgba(0, 3, 44, 0.6);
            font-size: 0.88rem;
            line-height: 1.5;
        }

        .article pre.blog-code code {
            font-family: ui-monospace, SFMono-Regular, Consolas, "Liberation Mono", monospace;
            color: #e6ecff;
            white-space: pre;
        }

        .blog-draft {
            margin: 0 0 16px;
            padding: 10px 14px;
            border: 1px dashed rgba(255, 255, 255, 0.4);
            border-radius: 10px;
            color: var(--text-muted);
            font-size: 0.95rem;
        }

        .blog-not-found {
            color: var(--text-muted);
        }
    </style>
    <link rel="stylesheet" href="/assets/css/site-nav.css">
    <?php include __DIR__ . '/../app/header.php'; ?>
</head>
<body>
    <?php include __DIR__ . '/../app/site-header.php'; ?>

    <main class="page">
        <a class="back-link" href="blog.php"><?= htmlspecialchars(t('blog_back'), ENT_QUOTES) ?></a>

        <?php if ($article === null): ?>
            <h1 class="stub__title"><?= htmlspecialchars(t('blog_not_found'), ENT_QUOTES) ?></h1>
            <p class="blog-not-found"><?= htmlspecialchars(t('blog_not_found_text'), ENT_QUOTES) ?></p>
        <?php else: ?>
            <?php if ($article['draft']): ?>
                <p class="blog-draft">Чернетка: стаття ще не опублікована, її бачать лише працівники й адміністратори.</p>
            <?php endif; ?>
            <?php if ($translationPending): ?>
                <p class="translation-pending"><?= htmlspecialchars(t('blog_translation_pending'), ENT_QUOTES) ?></p>
            <?php endif; ?>
            <h1 class="stub__title" lang="<?= htmlspecialchars($article['lang'], ENT_QUOTES) ?>"><?= htmlspecialchars($article['title'], ENT_QUOTES) ?></h1>
            <div class="article" lang="<?= htmlspecialchars($article['lang'], ENT_QUOTES) ?>"><?= $article['html'] ?></div>
        <?php endif; ?>
    </main>

    <?php include __DIR__ . '/../app/footer.php'; ?>
</body>
</html>
