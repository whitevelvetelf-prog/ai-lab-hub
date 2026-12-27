<?php

declare(strict_types=1);

/**
 * AI LAB HUB — «Багвіль»: грамота за іспит Junior нової гри (bv_place_exam.passed_at). Показує лише власну грамоту того,
 * хто увійшов; без складеного іспиту — 404. Імʼя — псевдонім гравця. Для друку — print CSS.
 * Грамоти старої гри — bugville-certificate.php.
 */

require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/csrf.php';
require_once __DIR__ . '/../app/bugville/bv-places.php';
require_once __DIR__ . '/../app/bugville/bv-view.php';
require_once __DIR__ . '/../app/lang-switch.php';

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/database.php';
$account = auth_check() ? auth_current_user($pdo) : null;
$exam = $account !== null && bv_pages_visible($account) && bv_age_confirmed($pdo, (int) $account['id']) ? bvx_state($pdo, (int) $account['id']) : null;
if ($exam === null || $exam['passed'] === 0) {
    bv_not_found();
}
$uid = (int) $account['id'];
$lang = current_lang() === 'en' ? 'en' : 'uk';
$t = static fn(string $uk, string $en): string => $lang === 'en' ? $en : $uk;

$nick = bv_nick_state($pdo, $uid)['nickname'] ?? null;
$msg = '';
$raw = '';
$confirm = false;
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $nick === null) {
    $raw = is_string($_POST['nickname'] ?? null) ? $_POST['nickname'] : '';
    if (!csrf_ok()) {
        $msg = $t('Сторінка застаріла. Онови її й спробуй ще раз.', 'This page is out of date. Refresh it and try again.');
    } elseif (!bv_rate_hit($pdo, 'bvg_nick', 'u:' . $uid, 10)) {
        $msg = $t('Забагато спроб. Зачекай хвилину.', 'Too many attempts. Wait a minute.');
    } else {
        $r = bv_nick_set($pdo, $uid, $raw, isset($_POST['confirm']), null);
        if ($r['ok']) {
            header('Location: bugville-junior.php', true, 303);
            exit;
        }
        $msg = (string) $r['message'];
        if ($lang === 'en') {
            $msg = bv_tr_many([$msg], 'en')[$msg] ?? 'This nickname does not work. Please try another one.';
        }
        $confirm = $r['error'] === 'confirm';
    }
}
$date = (new DateTimeImmutable('@' . intdiv($exam['passed'], 1000)))->setTimezone(bv_day_tz())->format($lang === 'en' ? 'd/m/Y' : 'd.m.Y');

header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex');
header('Referrer-Policy: same-origin');
header('Cache-Control: private, no-store');
header('Content-Language: ' . $lang);
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="robots" content="noindex">
<title><?= bv_h($t('Грамота Junior Багвіля', 'Bugville Junior certificate')) ?></title>
<meta name="theme-color" content="#00032c">
<link rel="icon" href="/logo.png">
<link rel="stylesheet" href="<?= bv_h(bv_asset('assets/css/bugville-places.css')) ?>">
<link rel="stylesheet" href="<?= bv_h(bv_asset('assets/css/bugville-places-exam.css')) ?>">
</head>
<body class="certp">
<header class="w"><b><?= bv_h($t('Багвіль', 'Bugville')) ?></b><?= share_button_html('/bugville.php?lang=' . $lang, $t('Багвіль: іспит Junior', 'Bugville: the Junior exam')) ?><a class="btn" href="bugville-junior.php?lang=<?= $lang === 'en' ? 'uk' : 'en' ?>" hreflang="<?= $lang === 'en' ? 'uk' : 'en' ?>" aria-label="<?= bv_h($t('Switch to English', 'Українською')) ?>"><?= $t('EN', 'UA') ?></a></header>
<main class="w">
<article class="dip">
<p><?= bv_h($t('Майстер Гайка засвідчує:', 'Master Bolt certifies:')) ?></p>
<p class="nick" translate="no"><?= bv_h($nick ?? $t('Гравець Багвіля', 'Bugville player')) ?></p>
<h1>Junior <?= bv_h($t('Багвіля', 'of Bugville')) ?></h1>
<p><?= bv_h($t('Практичний іспит із десяти завдань складено', 'Passed the practical exam of ten tasks')) ?></p>
<p><?= bv_h($t('Найкращий результат', 'Best result')) ?>: <?= $exam['best'] ?> / 100 · <?= bv_h($date) ?></p>
<small><?= bv_h($t('Відзнака навчальної гри. Це не офіційна сертифікація.', 'An award of a learning game. Not an official certification.')) ?></small>
</article>
<?php if ($nick === null): ?>
<form method="post" class="np" action="bugville-junior.php">
<?= csrf_field() ?>
<label for="ni"><?= bv_h($t('Твій псевдонім для грамоти й рейтингу', 'Your nickname for the certificate and the leaderboard')) ?></label>
<div class="nf"><input id="ni" name="nickname" maxlength="20" autocomplete="off" spellcheck="false" required value="<?= bv_h($raw) ?>"><button class="ok"><?= bv_h($t('Зберегти', 'Save')) ?></button></div>
<?php if ($confirm): ?><label class="ck"><input type="checkbox" name="confirm" value="1"> <?= bv_h($t("Це не моє справжнє ім'я", 'This is not my real name')) ?></label><?php endif; ?>
<p class="sm" role="status"><?= bv_h($msg !== '' ? $msg : $t("Не вказуй справжнє ім'я, пошту чи телефон. 3–20 символів.", "Don't use your real name, email or phone. 3–20 characters.")) ?></p>
</form>
<?php endif; ?>
<p class="np acts"><button class="go" id="pr" type="button"><?= bv_h($t('Надрукувати', 'Print')) ?></button><a class="btn" href="bugville.php"><?= bv_h($t('До міста', 'To the town')) ?></a></p>
</main>
<script>document.getElementById('pr').addEventListener('click',()=>print())</script>
</body>
</html>
