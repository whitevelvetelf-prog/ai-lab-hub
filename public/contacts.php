<?php

declare(strict_types=1);

/**
 * AI LAB HUB — Контакти.
 */

require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/translations.php';

// uk / en — з пари, інші мови — автопереклад українського тексту з черги (поки нема — англійський).
$tx = static fn(string $uk, string $enText): string => htmlspecialchars(tr_pair([$uk, $enText]), ENT_QUOTES);

?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars(current_lang(), ENT_QUOTES) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>AI LAB HUB — <?= $tx('Контакти', 'Contacts') ?></title>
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

        .stub__title {
            margin: 0 0 12px;
            font-size: clamp(1.8rem, 5vw, 2.6rem);
            font-weight: 800;
            letter-spacing: 0.02em;
        }

        .stub__text {
            margin: 0;
            font-size: 1.05rem;
            color: var(--text-muted);
        }

        .contact-grid {
            margin-top: 32px;
            display: grid;
            gap: 20px;
            grid-template-columns: repeat(2, 1fr);
        }

        @media (max-width: 620px) {
            .contact-grid {
                grid-template-columns: 1fr;
            }
        }

        .contact-card {
            padding: 24px;
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 16px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3);
        }

        .contact-card__title {
            margin: 0 0 8px;
            font-size: 1.2rem;
            font-weight: 700;
        }

        .contact-card__text {
            margin: 0 0 16px;
            font-size: 0.98rem;
            color: var(--text-muted);
        }

        .contact-card__mail {
            display: inline-block;
            font-size: 1rem;
            font-weight: 600;
            color: #bcd0ff;
            text-decoration: none;
            overflow-wrap: anywhere;
        }

        .contact-card__mail:hover {
            color: #ffffff;
        }
    </style>
    <link rel="stylesheet" href="/assets/css/site-nav.css">
    <?php include __DIR__ . '/../app/header.php'; ?>
</head>
<body>
    <?php include __DIR__ . '/../app/site-header.php'; ?>

    <main class="page">
        <h1 class="stub__title"><?= $tx('Контакти', 'Contacts') ?></h1>
        <p class="stub__text"><?= $tx('Оберіть, куди написати — і ми відповімо.', 'Choose where to write — and we will get back to you.') ?></p>

        <?php $showPartnerCards = false; // тимчасово приховано «Для партнерів» (2026-11-18); «Реклама» показується з promotion.ailabhub.directory@gmail.com; повернути — true ?>
        <div class="contact-grid">
            <section class="contact-card">
                <h2 class="contact-card__title"><?= $tx('Для користувачів', 'For users') ?></h2>
                <p class="contact-card__text">
                    <?= $tx('Питання щодо роботи платформи, пропозиції, повідомлення про проблему.', 'Questions about the platform, suggestions, reporting a problem.') ?>
                </p>
                <a class="contact-card__mail" href="mailto:hello.ailabhub.directory@gmail.com">hello.ailabhub.directory@<wbr>gmail.com</a>
            </section>

            <?php if ($showPartnerCards): ?>
            <section class="contact-card">
                <h2 class="contact-card__title"><?= $tx('Для партнерів', 'For partners') ?></h2>
                <p class="contact-card__text">
                    <?= $tx('Співпраця, розміщення AI-продукту, партнерські програми.', 'Cooperation, listing an AI product, partner programs.') ?>
                </p>
                <a class="contact-card__mail" href="mailto:partners.ailabhub.directory@gmail.com">partners.ailabhub.directory@<wbr>gmail.com</a>
            </section>
            <?php endif; ?>

            <section class="contact-card">
                <h2 class="contact-card__title"><?= $tx('Скарги та оскарження', 'Complaints and appeals') ?></h2>
                <p class="contact-card__text">
                    <?= $tx('Скарги на оголошення, заяви правовласників, оскарження рішень модерації.', 'Complaints about listings, rights-holder notices, appeals against moderation decisions.') ?>
                </p>
                <a class="contact-card__mail" href="mailto:abuse.ailabhub.directory@gmail.com">abuse.ailabhub.directory@<wbr>gmail.com</a>
            </section>

            <section class="contact-card">
                <h2 class="contact-card__title"><?= $tx('Реклама', 'Advertising') ?></h2>
                <p class="contact-card__text">
                    <?= $tx('Розміщення реклами на сайті, питання щодо рекламних кампаній.', 'Advertising on the site, questions about ad campaigns.') ?>
                </p>
                <a class="contact-card__mail" href="mailto:promotion.ailabhub.directory@gmail.com">promotion.ailabhub.directory@<wbr>gmail.com</a>
            </section>
        </div>
    </main>

    <?php include __DIR__ . '/../app/footer.php'; ?>
</body>
</html>
