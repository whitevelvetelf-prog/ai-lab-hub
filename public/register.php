<?php

declare(strict_types=1);

/**
 * AI LAB HUB — реєстрація нового користувача.
 *
 * Роль за замовчуванням — 'user'. Після успіху одразу входимо в акаунт
 * і перенаправляємо на account.php.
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
    // Старе посилання чи закладка на реєстрацію (зокрема з реклами ?ref=house-…): не мовчазний редирект,
    // а коротке повідомлення в кабінеті.
    $dest = auth_after_login_url();
    if (str_starts_with($dest, 'account.php')) {
        $_SESSION['account_flash'] = t('register_already_logged_in');
    }
    header('Location: ' . $dest);
    exit;
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES);
}

$errors = [];
$old = ['name' => '', 'email' => ''];

// Реєстрація з гри «Багвіль» (next=bugville…): необовʼязковий чекбокс «Мені виповнилося N років» → bv_players.
// Без нього акаунт грає як гість, доки не підтвердить вік у самій грі.
$bvFromGame = str_starts_with((string) ($_SESSION['after_login_next'] ?? ''), 'bugville');
$bvMinAge = 16;
if ($bvFromGame) {
    require_once __DIR__ . '/../app/bugville/bv-player.php';
    $bvMinAge = bv_min_age();
}
$bvAge = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['name'] = trim((string) ($_POST['name'] ?? ''));
    $old['email'] = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $passwordConfirm = (string) ($_POST['password_confirm'] ?? '');
    $bvAge = $bvFromGame && ($_POST['bv_age'] ?? '') === '1';

    if ($old['name'] === '') {
        $errors[] = t('err_name_required');
    } elseif (mb_strlen($old['name']) > 255) {
        $errors[] = t('err_name_too_long');
    }

    if ($old['email'] === '') {
        $errors[] = t('err_email_required');
    } elseif (!filter_var($old['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($old['email']) > 255) {
        $errors[] = t('err_email_invalid');
    }

    if (mb_strlen($password) < 8) {
        $errors[] = t('err_password_short');
    }
    if ($password !== $passwordConfirm) {
        $errors[] = t('err_password_mismatch');
    }

    if (!csrf_ok()) {
        $errors[] = t('csrf_expired');
    }
    if ($errors === []) {
        $check = $pdo->prepare('SELECT id FROM users WHERE email = :email');
        $check->execute([':email' => $old['email']]);
        if ($check->fetch() !== false) {
            $errors[] = t('err_email_taken');
        }
    }

    if ($errors === []) {
        try {
            $insert = $pdo->prepare(
                'INSERT INTO users (name, email, password_hash, role)
                 VALUES (:name, :email, :hash, :role)'
            );
            $insert->execute([
                ':name' => $old['name'],
                ':email' => $old['email'],
                ':hash' => password_hash($password, PASSWORD_DEFAULT),
                ':role' => 'user',
            ]);

            $newUserId = (int) $pdo->lastInsertId();
            acq_signup_record($pdo, $newUserId);   // реєстрація з реклами ?ref=house-… → ad_house_signups
            auth_login(['id' => $newUserId, 'role' => 'user']);
            if ($bvAge) {
                try {
                    bv_confirm_age($pdo, $newUserId);
                } catch (Throwable $bvEx) {
                    error_log('[bugville] confirm age on register: ' . get_class($bvEx));   // таблиць гри немає — підтвердить у грі
                }
            }

            header('Location: ' . auth_after_login_url());
            exit;
        } catch (PDOException $ex) {
            $errors[] = $ex->getCode() === '23000'
                ? t('err_email_taken')
                : t('err_register_failed');
        }
    }
}

?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars(current_lang(), ENT_QUOTES) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?= htmlspecialchars(t('title_register'), ENT_QUOTES) ?></title>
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

        .notice ul {
            margin: 0;
            padding-left: 20px;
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
            <h1 class="auth-card__title"><?= htmlspecialchars(t('register_heading'), ENT_QUOTES) ?></h1>
            <p class="auth-card__sub"><?= htmlspecialchars(t('register_subtitle'), ENT_QUOTES) ?></p>

            <?php if ($errors !== []): ?>
                <div class="notice">
                    <ul>
                        <?php foreach ($errors as $error): ?>
                            <li><?= e($error) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="post" action="register.php" novalidate>
                <?= csrf_field() ?>
                <div class="field">
                    <label class="field__label" for="name"><?= htmlspecialchars(t('field_name'), ENT_QUOTES) ?></label>
                    <input class="input" type="text" id="name" name="name" value="<?= e($old['name']) ?>" required autofocus>
                </div>
                <div class="field">
                    <label class="field__label" for="email">Email</label>
                    <input class="input" type="email" id="email" name="email" value="<?= e($old['email']) ?>" required>
                </div>
                <div class="field">
                    <label class="field__label" for="password"><?= htmlspecialchars(t('field_password'), ENT_QUOTES) ?></label>
                    <div class="pw-field">
                        <input class="input" type="password" id="password" name="password" minlength="8" required>
                        <button type="button" class="pw-toggle" data-pw-toggle="password" aria-label="<?= htmlspecialchars(t('pw_show_aria'), ENT_QUOTES) ?>"><?= htmlspecialchars(t('pw_show'), ENT_QUOTES) ?></button>
                    </div>
                </div>
                <div class="field">
                    <label class="field__label" for="password_confirm"><?= htmlspecialchars(t('field_password_confirm'), ENT_QUOTES) ?></label>
                    <div class="pw-field">
                        <input class="input" type="password" id="password_confirm" name="password_confirm" minlength="8" required>
                        <button type="button" class="pw-toggle" data-pw-toggle="password_confirm" aria-label="<?= htmlspecialchars(t('pw_show_aria'), ENT_QUOTES) ?>"><?= htmlspecialchars(t('pw_show'), ENT_QUOTES) ?></button>
                    </div>
                </div>
                <?php if ($bvFromGame): ?>
                <div class="field">
                    <label class="field__check" style="display:flex;gap:10px;align-items:flex-start;min-height:44px;cursor:pointer">
                        <input type="checkbox" name="bv_age" value="1" style="width:22px;height:22px;margin-top:2px;flex:0 0 22px"<?= $bvAge ? ' checked' : '' ?>>
                        <span>Мені виповнилося <?= (int) $bvMinAge ?> років — зберігати мій прогрес у грі «Багвіль»</span>
                    </label>
                </div>
                <?php endif; ?>
                <button type="submit" class="btn btn--primary btn--block"><?= htmlspecialchars(t('action_register'), ENT_QUOTES) ?></button>
            </form>

            <?= oauth_buttons_html('social_or_register') ?>

            <p class="auth-card__foot"><?= htmlspecialchars(t('register_have_account'), ENT_QUOTES) ?> <a href="login.php"><?= htmlspecialchars(t('nav_login'), ENT_QUOTES) ?></a></p>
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
