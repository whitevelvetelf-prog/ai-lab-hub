<?php

declare(strict_types=1);

/**
 * AI LAB HUB — Багвіль: «Апарати». Одна сторінка для режимів: ?mode=campaign (карта рівнів, за замовчуванням),
 * ?mode=free (вільна гра), ?mode=marathon, ?mode=me (мій прогрес). Сцену малює assets/js/bv-play.js за даними
 * public/bv-play-api.php. Корінь має translate="no": тексти вже обома мовами (app/bugville/bv-play-text.php і апарати),
 * машинний переклад bugville-i18n.js їх не чіпає; перемикач UA/EN змінює все на місці, без переходів.
 */

require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/bugville/bv-player.php';
require_once __DIR__ . '/../app/bugville/bv-world.php';
require_once __DIR__ . '/../app/bugville/bv-view.php';
require_once __DIR__ . '/../app/bugville/bv-play-engine.php';

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/database.php';
$account = auth_check() ? auth_current_user($pdo) : null;
if (!bv_pages_visible($account)) {
    bv_not_found();
}
$mode = (string) ($_GET['mode'] ?? 'campaign');
if (!in_array($mode, ['campaign', 'free', 'marathon', 'me'], true)) {
    $mode = 'campaign';
}
$cfg = [
    'mode' => $mode,
    'level' => max(0, (int) ($_GET['level'] ?? 0)),
    'machine' => preg_match('/^[a-z]{2,16}$/', (string) ($_GET['machine'] ?? '')) ? (string) $_GET['machine'] : '',
    'lang' => bvp_lang(bv_tr_lang()),
    'str' => bvp_ui_strings(),
    'api' => 'bv-play-api.php',
    'register' => auth_login_url('bugville-play.php', 'register.php'),
    'login' => auth_login_url('bugville-play.php'),
    'rating' => 'bugville-classic.php?tab=rating',
    'story' => 'bugville-classic.php',
];
$L = $cfg['lang'];

bv_page_start('Апарати', ['user' => $account, 'back' => 'bugville-classic.php', 'next' => 'bugville-play.php', 'body_class' => 'bvp-body',
    'description' => 'Багвіль — шукай поломки в автоматах, касах, банкоматах і формах на сайті: кампанія, вільна гра й марафон.']);
?>
<link rel="stylesheet" href="<?= bv_h(bv_asset('assets/css/bv-play.css')) ?>">
<main class="bv-main bvp" id="bv-main" data-bv-live translate="no" lang="<?= bv_h($L) ?>">
    <noscript><p class="bvp-card"><?= bv_h(bvp_t($L, 'Для гри потрібен JavaScript.', 'The game needs JavaScript.')) ?></p></noscript>
    <div id="bvp-app" aria-live="polite"><p class="bvp-loading"><?= bv_h(bvp_t($L, 'Завантаження…', 'Loading…')) ?></p></div>
</main>
<script type="application/json" id="bvp-config"><?= json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script src="<?= bv_h(bv_asset('assets/js/bv-play.js')) ?>" defer></script>
<?php
bv_page_end(true);
