<?php

declare(strict_types=1);

/**
 * AI LAB HUB — вхід у акаунт.
 */

require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/csrf.php';
require_once __DIR__ . '/../app/translations.php';
require_once __DIR__ . '/../app/oauth.php';

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/database.php';

// ?next=… — повернення після входу на сторінку, з якої прийшли (лише внутрішні сторінки, app/auth.php).
auth_remember_next_from_request();

if (auth_check()) {
    header('Location: ' . auth_after_login_url());
    exit;
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES);
}

$error = null;
$old = ['email' => ''];

// Помилка входу через соцмережу (public/auth-google-callback.php).
if (isset($_SESSION['oauth_error'])) {
    $error = (string) $_SESSION['oauth_error'];
    unset($_SESSION['oauth_error']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !csrf_ok()) {
    $old['email'] = trim((string) ($_POST['email'] ?? ''));
    $error = t('csrf_expired');   // форма не з цієї сесії / сторінки — вхід не виконується
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['email'] = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    $stmt = $pdo->prepare('SELECT id, password_hash, role FROM users WHERE email = :email');
    $stmt->execute([':email' => $old['email']]);
    $user = $stmt->fetch();

    if ($user !== false && password_verify($password, (string) $user['password_hash'])) {
        auth_login(['id' => (int) $user['id'], 'role' => $user['role']]);

        header('Location: ' . auth_after_login_url());
        exit;
    }

    $error = t('login_error_invalid');
}

?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars(current_lang(), ENT_QUOTES) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?= htmlspecialchars(t('title_login'), ENT_QUOTES) ?></title>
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

        .page {
            max-width: 440px;
            margin: 0 auto;
            padding: 24px 24px 72px;
        }

        .auth-card {
            padding: 32px;
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 20px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3);
        }

        .auth-card__title {
            margin: 0 0 6px;
            font-size: clamp(1.5rem, 4vw, 2rem);
            font-weight: 800;
            letter-spacing: 0.02em;
        }

        .auth-card__sub {
            margin: 0 0 24px;
            color: var(--text-muted);
            font-size: 0.95rem;
        }

        .field {
            margin-bottom: 18px;
        }

        .field__label {
            display: block;
            margin-bottom: 7px;
            font-size: 0.9rem;
            font-weight: 700;
        }

        .input {
            width: 100%;
            padding: 12px 14px;
            border-radius: 10px;
            border: 1px solid rgba(255, 255, 255, 0.3);
            background: rgba(255, 255, 255, 0.08);
            color: #ffffff;
            font-size: 1rem;
            font-family: inherit;
        }

        .input:focus {
            outline: none;
            border-color: var(--accent);
            background: rgba(255, 255, 255, 0.12);
        }

        /* Поле пароля з кнопкою «Показати» */
        .pw-field {
            position: relative;
        }

        .pw-field .input {
            padding-right: 92px;
        }

        .pw-toggle {
            position: absolute;
            top: 50%;
            right: 8px;
            transform: translateY(-50%);
            padding: 6px 12px;
            border: 1px solid rgba(0, 0, 0, 0.25);
            border-radius: 8px;
            /* Світлий контрастний чип: помітний і на темному полі,
               і на світлому (автозаповнення) фоні незалежно від стану. */
            background: #dbe4ff;
            color: #00032c;
            font-family: inherit;
            font-size: 0.8rem;
            font-weight: 700;
            cursor: pointer;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.25);
            transition: background 0.15s ease, border-color 0.15s ease;
        }

        .pw-toggle:hover {
            background: #eaf0ff;
            border-color: var(--accent);
        }

        .field__hint-link {
            margin: 8px 0 0;
            text-align: right;
            font-size: 0.85rem;
        }

        .field__hint-link a {
            color: #bcd0ff;
            text-decoration: none;
        }

        .field__hint-link a:hover {
            text-decoration: underline;
        }

        .btn {
            display: inline-block;
            padding: 12px 24px;
            border-radius: 999px;
            font-size: 1rem;
            font-weight: 600;
            font-family: inherit;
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

        .btn--block {
            display: block;
            width: 100%;
            text-align: center;
        }

        .auth-card__foot {
            margin: 20px 0 0;
            font-size: 0.9rem;
            color: var(--text-muted);
            text-align: center;
        }

        .auth-card__foot a {
            color: #bcd0ff;
        }

        .notice {
            margin-bottom: 20px;
            padding: 14px 16px;
            border-radius: 12px;
            border: 1px solid rgba(252, 165, 165, 0.6);
            background: rgba(252, 165, 165, 0.12);
        }

        @media (max-width: 600px) {
            .site-header {
                justify-content: center;
                padding: 16px;
            }

            .auth-card {
                padding: 24px;
            }
        }

<?= OAUTH_BUTTONS_CSS ?>
    </style>
    <?php include __DIR__ . '/../app/header.php'; ?>
</head>
<body>
    <header class="site-header">
        <a class="site-header__brand" href="index.php">
            <img class="site-header__logo" src="/logo.png" alt="AI LAB HUB">
        </a>
    </header>

    <div class="page">
        <section class="auth-card">
            <h1 class="auth-card__title"><?= htmlspecialchars(t('login_heading'), ENT_QUOTES) ?></h1>
            <p class="auth-card__sub"><?= htmlspecialchars(t('login_subtitle'), ENT_QUOTES) ?></p>

            <?php if ($error !== null): ?>
                <div class="notice"><?= e($error) ?></div>
            <?php endif; ?>

            <form method="post" action="login.php" novalidate>
                <?= csrf_field() ?>
                <div class="field">
                    <label class="field__label" for="email">Email</label>
                    <input class="input" type="email" id="email" name="email" value="<?= e($old['email']) ?>" required autofocus>
                </div>
                <div class="field">
                    <label class="field__label" for="password"><?= htmlspecialchars(t('field_password'), ENT_QUOTES) ?></label>
                    <div class="pw-field">
                        <input class="input" type="password" id="password" name="password" required>
                        <button type="button" class="pw-toggle" data-pw-toggle="password" aria-label="<?= htmlspecialchars(t('pw_show_aria'), ENT_QUOTES) ?>"><?= htmlspecialchars(t('pw_show'), ENT_QUOTES) ?></button>
                    </div>
                    <p class="field__hint-link"><a href="forgot-password.php"><?= htmlspecialchars(t('forgot_password_link'), ENT_QUOTES) ?></a></p>
                </div>
                <button type="submit" class="btn btn--primary btn--block"><?= htmlspecialchars(t('nav_login'), ENT_QUOTES) ?></button>
            </form>

            <?= oauth_buttons_html('social_or_login') ?>

            <p class="auth-card__foot"><?= htmlspecialchars(t('login_no_account'), ENT_QUOTES) ?> <a href="register.php"><?= htmlspecialchars(t('action_register'), ENT_QUOTES) ?></a></p>
        </section>
    </div>

    <script>
        var PW_SHOW = <?= json_encode(t('pw_show'), JSON_UNESCAPED_UNICODE) ?>;
        var PW_HIDE = <?= json_encode(t('pw_hide'), JSON_UNESCAPED_UNICODE) ?>;
        var PW_SHOW_ARIA = <?= json_encode(t('pw_show_aria'), JSON_UNESCAPED_UNICODE) ?>;
        var PW_HIDE_ARIA = <?= json_encode(t('pw_hide_aria'), JSON_UNESCAPED_UNICODE) ?>;
        document.querySelectorAll('[data-pw-toggle]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var input = document.getElementById(btn.getAttribute('data-pw-toggle'));
                if (!input) {
                    return;
                }
                var reveal = input.type === 'password';
                input.type = reveal ? 'text' : 'password';
                btn.textContent = reveal ? PW_HIDE : PW_SHOW;
                btn.setAttribute('aria-label', reveal ? PW_HIDE_ARIA : PW_SHOW_ARIA);
            });
        });
    </script>
    <?php include __DIR__ . '/../app/footer.php'; ?>
</body>
</html>
