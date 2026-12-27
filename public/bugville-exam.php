<?php

declare(strict_types=1);

/**
 * AI LAB HUB — «Багвіль»: іспит рівня (крок 4). ?e=<номер рівня>. Сервер віддає лише оболонку; завдання, відповіді
 * й підсумок бере assets/js/bugville.js через bv-api.php (exam_state / exam_start / exam_answer / exam_finish).
 * Гостям і акаунтам без підтвердженого віку — пропозиція реєстрації (exam_start → 403).
 */

require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/bugville/bv-missions.php';
require_once __DIR__ . '/../app/bugville/bv-exam.php';
require_once __DIR__ . '/../app/bugville/bv-view.php';
require_once __DIR__ . '/../app/bugville/bv-parents.php';

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/database.php';
$account = auth_check() ? auth_current_user($pdo) : null;
if (!bv_pages_visible($account)) {
    bv_not_found();
}
bv_load_missions($pdo);

$level = filter_var($_GET['e'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$lv = $level === false ? null : bv_exam_level(BV_EXAM_BASE + (int) $level);
if ($lv === null) {
    bv_not_found();
}
$examId = BV_EXAM_BASE + (int) $level;
$self = 'bugville-exam.php?e=' . (int) $level;
$enabled = bv_exam_pool($pdo, $examId)['ok'];
// Етап 0: іспит закритого будинку (рівня) за прямим посиланням не відкривається.
try {
    $progressUid = $account !== null && bv_age_confirmed($pdo, (int) $account['id']) ? (int) $account['id'] : null;
} catch (Throwable) {
    $progressUid = null;
}
// Підсумкові іспити: Junior (e=10 → 9010) — після 9 іспитів рівнів 1–9, Middle (e=120 → 9120) — після 6 іспитів рівнів 10–15.
$final = bv_exam_is_final($examId);
$finalNeed = $final ? count(BV_EXAM_FINALS[$examId]['needs']) : 0;
$isMiddle = $examId === BV_EXAM_FINAL_MIDDLE;
$locked = !bv_exam_open_for($pdo, $progressUid, $examId);
$finalDone = $final ? bv_exam_final_progress($pdo, $progressUid, $examId) : 0;
$heading = $final ? 'Підсумковий іспит «' . $lv['title'] . '»' : 'Іспит рівня «' . $lv['title'] . '»';

bv_page_start($final ? 'Підсумковий іспит ' . $lv['path'] : 'Іспит: ' . $lv['title'], ['user' => $account, 'back' => 'bugville-classic.php', 'next' => $self]);
?>
<main class="bv-main" id="bv-main">
    <nav class="bv-crumbs" aria-label="Де ви"><a href="bugville-classic.php">Карта</a> › <?= $final ? 'Підсумковий іспит' : 'Рівень ' . (int) $lv['id'] . '. ' . bv_h($lv['title']) ?></nav>
    <h1 class="bv-title"><?= bv_h($heading) ?></h1>
    <?php if ($locked && $final): ?>
        <section class="bv-card bv-locked" role="status">
            <p><span aria-hidden="true">🔒</span> Підсумковий іспит відкриється, коли ви складете всі <?= $finalNeed ?> іспитів рівнів<?= $isMiddle ? ' 10–15' : '' ?>.
                <?= $progressUid !== null ? 'Складено: ' . $finalDone . ' з ' . $finalNeed . '.' : 'Іспити — лише для акаунтів ' . bv_min_age() . '+.' ?></p>
            <?php if ($progressUid === null): ?>
                <p><a class="bv-btn" href="<?= bv_h(auth_login_url($self, 'register.php')) ?>">Створити акаунт <?= bv_min_age() ?>+</a>
                    <a class="bv-btn bv-btn--ghost" href="<?= bv_h(auth_login_url($self)) ?>">Увійти</a></p>
            <?php else: ?>
                <p><a class="bv-btn" href="bugville-classic.php">До міста</a></p>
            <?php endif; ?>
        </section>
    <?php elseif ($locked): ?>
        <section class="bv-card bv-locked" role="status">
            <p><span aria-hidden="true">🔒</span> Цей будинок ще закритий. Іспит відкриється разом із ним.</p>
            <p><a class="bv-btn" href="bugville-classic.php">До міста</a></p>
        </section>
    <?php elseif (!$enabled): ?>
        <section class="bv-card">
            <p>Іспит цього рівня ще готується. Поки що можна потренуватися в місіях.</p>
            <p><a class="bv-btn" href="bugville-classic.php">До карти</a></p>
        </section>
    <?php else: ?>
        <p class="bv-lead"><?= bv_exam_tasks_count($examId) ?> завдань у нових варіантах<?= $final ? ($isMiddle ? ' — з Глав 4 і 5' : ' — з усіх трьох глав') : '' ?>. Щоб скласти, потрібно <?= bv_exam_rule($examId, 'pass_percent') ?>% правильних відповідей.
            Підказок немає, відповіді й розбір — наприкінці.<?= $final ? ' Якщо не вийде, наступна спроба — не раніше ніж через ' . intdiv(bv_exam_rule($examId, 'retry_minutes'), 60) . ' год.' : '' ?></p>
        <div id="bv-exam" class="bv-game"
             data-exam="<?= (int) $examId ?>"
             data-login="<?= bv_h(auth_login_url($self)) ?>"
             data-register="<?= bv_h(auth_login_url($self, 'register.php')) ?>"
             data-min-age="<?= bv_min_age() ?>">
            <section class="bv-card" id="bv-scene" aria-live="polite" aria-busy="true">
                <p class="bv-loading">Завантажуємо іспит…</p>
            </section>
            <noscript><section class="bv-card"><p>Для іспиту потрібен увімкнений JavaScript.</p></section></noscript>
        </div>
    <?php endif; ?>
</main>
<?php
bv_page_end(bv_parents_text() !== null);
