<?php

declare(strict_types=1);

/**
 * AI LAB HUB — сторінка «Не знайдено» (HTTP 404).
 *
 * Відкривається для будь-якої адреси, якої немає на сайті (public/.htaccess: файл і каталог не існують → 404.php).
 * Звичайна сторінка сайту: спільна шапка з перемикачем мови (app/site-header.php) і підвал. Перемикач веде на ту
 * саму адресу з ?lang=xx — людина лишається на цій же сторінці. <base href="/">: відносні посилання шапки й підвалу
 * (index.php тощо) працюють і з «глибоких» адрес на кшталт /a/b/c.
 */

require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/translations.php';

http_response_code(404);
header('Cache-Control: no-store');

?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars(current_lang(), ENT_QUOTES) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <base href="/">
    <meta name="robots" content="noindex">
    <title>AI LAB HUB — <?= htmlspecialchars(t('err404_title'), ENT_QUOTES) ?></title>
    <style>
        *,
        *::before,
        *::after {
            box-sizing: border-box;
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
            background: linear-gradient(160deg, #00032c 0%, #2116ad 100%);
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
            padding: 64px 24px;
            text-align: center;
        }

        .nf__code {
            margin: 0;
            font-size: clamp(3.5rem, 14vw, 6rem);
            font-weight: 800;
            line-height: 1;
            color: rgba(255, 255, 255, 0.9);
        }

        .nf__title {
            margin: 12px 0;
            font-size: clamp(1.5rem, 5vw, 2.2rem);
            font-weight: 800;
        }

        .nf__text {
            margin: 0 auto 28px;
            max-width: 520px;
            font-size: 1.05rem;
            color: rgba(255, 255, 255, 0.75);
        }

        .nf__actions {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 12px;
        }

        .nf__btn {
            display: inline-flex;
            align-items: center;
            min-height: 44px;
            padding: 0 22px;
            border-radius: 999px;
            border: 1px solid rgba(255, 255, 255, 0.35);
            color: #ffffff;
            font-weight: 700;
            text-decoration: none;
        }

        .nf__btn--main {
            border-color: transparent;
            background: #ffffff;
            color: #2116ad;
        }

        .nf__btn:focus-visible {
            outline: 2px solid #ffffff;
            outline-offset: 3px;
        }
    </style>
    <link rel="stylesheet" href="/assets/css/site-nav.css">
    <?php include __DIR__ . '/../app/header.php'; ?>
</head>
<body>
    <?php include __DIR__ . '/../app/site-header.php'; ?>

    <main class="page">
        <p class="nf__code" aria-hidden="true">404</p>
        <h1 class="nf__title"><?= htmlspecialchars(t('err404_title'), ENT_QUOTES) ?></h1>
        <p class="nf__text"><?= htmlspecialchars(t('err404_text'), ENT_QUOTES) ?></p>
        <div class="nf__actions">
            <a class="nf__btn nf__btn--main" href="index.php"><?= htmlspecialchars(t('err404_home'), ENT_QUOTES) ?></a>
            <a class="nf__btn" href="catalog.php"><?= htmlspecialchars(t('err404_catalog'), ENT_QUOTES) ?></a>
        </div>
    </main>

    <?php include __DIR__ . '/../app/footer.php'; ?>
</body>
</html>
