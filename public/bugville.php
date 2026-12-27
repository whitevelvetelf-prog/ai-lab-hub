<?php

declare(strict_types=1);

/**
 * AI LAB HUB — «Багвіль: 30 місць»: головна сторінка гри (з 2026-12-27; стара — bugville-classic.php).
 *
 * Гра — assets/js/bugville-places/ (дані places.js і texts.js, звук audio.js, фони scenes.js, іспит Junior exam.js, хід гри game.js, звʼязок із сайтом
 * cloud.js); стилі — assets/css/bugville-places.css. Гість грає без реєстрації (localStorage), акаунт 16+ — прогрес у БД
 * через bv-places-api.php (app/bugville/bv-places.php). Обидві мови — на одній адресі (?lang=uk / ?lang=en).
 * Без реклами, статистики переглядів і сторонніх ресурсів. Видимість — 'bugville_public', як у всієї гри.
 */

require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/bugville/bv-places.php';
require_once __DIR__ . '/../app/bugville/bv-missions.php';
require_once __DIR__ . '/../app/bugville/bv-view.php';
require_once __DIR__ . '/../app/bugville/bv-parents.php';

// Старі адреси (?tab=rating, ?ch=N) ведуть у стару гру.
$tab = ($_GET['tab'] ?? '') === 'rating';
if ($tab || isset($_GET['ch'])) {
    $q = array_filter(['tab' => $tab ? 'rating' : null, 'period' => $_GET['period'] ?? null, 'ch' => $tab ? null : (int) $_GET['ch']], is_scalar(...));
    header('Location: bugville-classic.php?' . http_build_query($q), true, 302);
    exit;
}

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/database.php';
$account = auth_check() ? auth_current_user($pdo) : null;
if (!bv_pages_visible($account)) {
    bv_not_found();
}

$lang = current_lang() === 'en' ? 'en' : 'uk';
$titles = ['uk' => 'Багвіль — гра про місто, де все ламається', 'en' => 'Bugville — a game about the town where everything breaks'];
$descriptions = [
    'uk' => 'Багвіль — безкоштовна гра AI LAB HUB: 30 місць, де все ламається. Знаходь поломки в зоопарку, піцерії й замку з привидами та збирай чарівні англійські слова.',
    'en' => 'Bugville is a free game by AI LAB HUB: 30 places where everything breaks. Hunt for bugs in a zoo, a pizzeria and a haunted castle, and collect magic testing words.',
];
$intro = [
    'uk' => ['Місто, де все ламається', 'Обирай будь-яке місце й шукай поломки скільки хочеш. Полагодиш — у вікні загориться світло.', 'Для гри потрібен увімкнений JavaScript.'],
    'en' => ['The town where everything breaks', 'Pick any place and hunt for bugs as long as you like. Fix one and its window lights up.', 'The game needs JavaScript to be turned on.'],
][$lang];

$uid = $account !== null ? (int) $account['id'] : null;
$state = null;
$ageOk = false;
$ready = false;
if ($uid !== null) {
    try {
        $ready = bvg_ready($pdo);
        $ageOk = bv_age_confirmed($pdo, $uid);
        $state = $ready && $ageOk ? bvg_state($pdo, $uid) : null;
    } catch (Throwable $e) {
        error_log('[bugville] places page: ' . get_class($e) . ' ' . $e->getMessage());
    }
}

$canonical = (social_site_base() ?? 'https://ailabhub-directory.com') . '/bugville.php';
$data = [
    'api' => 'bv-places-api.php', 'csrf' => csrf_token(), 'lang' => $lang, 'langFixed' => lang_chosen(), 'titles' => $titles,
    'logged' => $uid !== null, 'saving' => $state !== null, 'askAge' => $uid !== null && $ready && !$ageOk, 'minAge' => bv_min_age(),
    'key' => $uid !== null ? substr(hash('sha256', 'bvg-queue|' . $uid), 0, 12) : '', 'state' => $state,
    'urls' => ['login' => auth_login_url('bugville.php'), 'register' => auth_login_url('bugville.php', 'register.php'), 'account' => 'account.php',
        'privacy' => 'privacy.php', 'classic' => 'bugville-classic.php', 'ratingSettings' => 'bugville-classic.php?tab=rating#bvl-me',
        'parents' => bv_parents_text() !== null ? 'bugville-parents.php' : null, 'share' => $canonical],
];

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Content-Language: ' . $lang);
header('Vary: Cookie');
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<title><?= bv_h($titles[$lang]) ?></title>
<meta name="description" content="<?= bv_h($descriptions[$lang]) ?>">
<link rel="canonical" href="<?= bv_h(lang_canonical($canonical)) ?>">
<?= lang_hreflang_tags() ?>
<meta name="theme-color" content="#00032c">
<link rel="icon" href="/logo.png">
<link rel="stylesheet" href="<?= bv_h(bv_asset('assets/css/bugville-places.css')) ?>">
<?php lang_switch_assets(); // той самий перемикач мови, що на всьому сайті ?>
<link rel="stylesheet" href="<?= bv_h(bv_asset('assets/css/bugville-places-exam.css')) ?>">
</head>
<body>
<canvas id="bg" aria-hidden="true"></canvas><canvas id="fx" aria-hidden="true"></canvas>
<header class="w"><a id="hub" href="/" aria-label="AI LAB HUB"><img src="/logo.png" alt="" width="28" height="28"></a><b id="brand"><?= $lang === 'uk' ? 'Багвіль' : 'Bugville' ?></b><button data-a="share" id="shr" aria-label="<?= $lang === 'uk' ? 'Поділитися' : 'Share' ?>"><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M8.6 13.5l6.8 4M15.4 6.5l-6.8 4" stroke="currentColor" stroke-width="2.2"/><g fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/></g></svg></button><button data-a="snd" id="snd"></button><button data-a="help" id="help">?</button><button data-a="set" id="set">⚙️</button><?= lang_switch_html() ?></header>
<main id="home"><div id="hero"><svg id="town" viewBox="0 0 760 430" role="img"></svg><div class="w"><h1 id="h1"><?= bv_h($intro[0]) ?></h1><p id="lead"><?= bv_h($intro[1]) ?></p><button class="go" data-a="mix" id="mix"></button></div></div>
<div class="w"><noscript><p><?= bv_h($intro[2]) ?></p></noscript><nav class="nv" id="nav" aria-label="AI LAB HUB"></nav><div class="stat" id="stat"></div><p id="oldr" hidden></p><button data-a="exams" id="exb"></button><p id="exc" hidden></p><div id="places"></div><p id="foot" style="margin:26px 0;font-size:14px;color:var(--soft)"></p></div></main>
<main id="play" class="w" hidden>
<div class="hud"><button data-a="quit" id="quit"></button><span id="hearts"></span><span id="score"></span><span id="streak"></span></div>
<div class="bar" id="bar"><i></i></div><div class="who" id="who"></div><div id="tags"></div><div id="stage"></div>
</main>
<main id="over" class="w" hidden></main>
<div id="sheet" role="alertdialog" aria-live="assertive" hidden></div>
<div id="toasts" aria-live="polite"></div>
<div id="pop" role="dialog" aria-modal="true" hidden></div><div id="wipe"></div>
<script>window.BV_PLACES=<?= json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_THROW_ON_ERROR) ?></script>
<?php foreach (['places', 'texts', 'audio', 'scenes', 'exam', 'cloud', 'game'] as $js): ?>
<script src="<?= bv_h(bv_asset('assets/js/bugville-places/' . $js . '.js')) ?>"></script>
<?php endforeach; ?>
</body>
</html>
