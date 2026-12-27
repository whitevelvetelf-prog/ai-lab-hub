<?php

declare(strict_types=1);

/**
 * AI LAB HUB — «Багвіль», стара гра: місто з місіями (до 2026-12-27 — bugville.php; тепер там нова гра «30 місць»).
 * Тут відкриваються іспити, грамоти й налаштування рейтингу. Пошуковикам — noindex. Перша сторінка (Етап 0, еталон docs/bugville/prototype/bugville_prototype_home.html).
 * Вечірнє місто: смужка звання й XP, майстер Гайка, одна головна кнопка (Почати / Продовжити), три будинки-рівні з
 * крапками прогресу (закриті — затемнені із замком), шлях місій обраного будинку («???» для ще не досягнутих),
 * «Як грати», далі — Поломка дня, Книга слів, Майстерня, значки. Місії відкриваються по черзі (bv_world_progress);
 * закриту місію чи іспит закритого будинку сервер не віддає й за прямим посиланням (bugville-mission.php, bv-api.php).
 * Назви рівнів і місій — з bv_world_texts (міграція № 41). Без реклами, статистики переглядів і сторонніх ресурсів.
 * Видима для всіх лише з 'bugville_public' => true; інакше — лише admin (решті 404).
 * ?tab=rating — вкладка «Рейтинг» (app/bugville/bv-leaderboard-page.php, міграція № 42).
 */

require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/bugville/bv-player.php';
require_once __DIR__ . '/../app/bugville/bv-missions.php';
require_once __DIR__ . '/../app/bugville/bv-exam.php';
require_once __DIR__ . '/../app/bugville/bv-progress.php';
require_once __DIR__ . '/../app/bugville/bv-daily.php';
require_once __DIR__ . '/../app/bugville/bv-words.php';
require_once __DIR__ . '/../app/bugville/bv-workshop.php';
require_once __DIR__ . '/../app/bugville/bv-view.php';
require_once __DIR__ . '/../app/bugville/bv-parents.php';

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/database.php';
$account = auth_check() ? auth_current_user($pdo) : null;
if (!bv_pages_visible($account)) {
    bv_not_found();
}
header('X-Robots-Tag: noindex, follow');
bv_load_missions($pdo);

$saveId = null;
$stars = [];
$totals = ['xp' => 0, 'stars' => 0, 'coins' => 0];
$credXp = 0;
$cr = null;
try {
    $saveId = $account !== null && bv_age_confirmed($pdo, (int) $account['id']) ? (int) $account['id'] : null;
    if ($saveId !== null) {
        $cr = bv_credit_guest_session($pdo, $saveId);   // щойно ввійшли після гри гостем — зарахувати сеанс до показу
        $credXp = (int) ($cr['xp'] ?? 0);
    }
    $stars = bv_stars_by_mission($pdo, $saveId);
    $totals = $saveId !== null ? bv_totals($pdo, $saveId) : bv_guest_totals();
} catch (Throwable $e) {
    error_log('[bugville] home progress: ' . get_class($e));
}
// Звання, серія, значки (міграція № 36): акаунт 16+ — збережені; гість — звання за XP цього сеансу.
$prog = null;
if ($saveId !== null) {
    try {
        if (($cr['credited'] ?? 0) > 0) {
            bv_progress_update($pdo, $saveId, $totals['xp'] - $credXp, false);
        }
        $prog = bv_progress_summary($pdo, $saveId);
    } catch (Throwable $e) {
        error_log('[bugville] home rank/badges: ' . get_class($e));
    }
}
$ranks = bv_ranks($pdo);
$rk = $prog ?? bv_rank_for($ranks, (int) $totals['xp']);
$rankNo = 1;
foreach ($ranks as $i => $r) {
    if ($r['key'] === $rk['rank']['key']) {
        $rankNo = $i + 1;
    }
}
$rankFrom = (int) $rk['rank']['min_xp'];
$rankTo = $rk['next'] !== null ? (int) $rk['next']['min_xp'] : $rankFrom;
$rankPct = $rk['next'] === null ? 100 : (int) max(0, min(100, round(100 * ((int) $totals['xp'] - $rankFrom) / max(1, $rankTo - $rankFrom))));

$world = bv_world();
$all = bv_world_missions();
$wp = bv_world_progress($stars);
$nextId = $wp['next'];
$doneCount = count(array_filter($wp['missions'], static fn($s) => $s === 'done'));
$nextMs = $nextId !== null ? $all[$nextId] : null;
// Глави з контентом; показуємо одну: з ?ch=N (якщо вона відкрита), інакше ту, де наступна місія (усе пройдено — останню).
$openChapters = array_values(array_filter($world, static fn($c) => $c['status'] === 'open' && $c['levels'] !== []));
$chOpen = static fn(array $c): bool => ($wp['levels'][(int) $c['levels'][0]['id']]['open'] ?? false) === true;
$chapter = $openChapters[count($openChapters) - 1];
foreach ($openChapters as $c) {
    if ($nextMs !== null && (int) $c['id'] === (int) $nextMs['chapter']) {
        $chapter = $c;
    }
}
$askCh = (int) ($_GET['ch'] ?? 0);
foreach ($openChapters as $c) {
    if ((int) $c['id'] === $askCh && $chOpen($c)) {
        $chapter = $c;
    }
}
$levels = $chapter['levels'];
// Главу пройдено — показуємо її підсумковий екран (Глава 1: «це називається тестування», Глава 2: «bug report»,
// Глава 3: мініпроєкт «Свято Багвіля» від вимоги до випуску).
$chDone = static fn(array $c): bool => array_filter(array_merge(...array_map(static fn($l) => array_column($l['missions'], 'id'), $c['levels'])),
    static fn($id) => ($wp['missions'][$id] ?? 'soon') !== 'done' && ($wp['missions'][$id] ?? 'soon') !== 'soon') === [];
$ch1Done = $openChapters !== [] && $chDone($openChapters[0]);
$ch2Done = isset($openChapters[1]) && (int) $openChapters[1]['id'] === 2 && $chDone($openChapters[1]);
$ch3Done = isset($openChapters[2]) && (int) $openChapters[2]['id'] === 3 && $chDone($openChapters[2]);
$ch4Done = isset($openChapters[3]) && (int) $openChapters[3]['id'] === 4 && $chDone($openChapters[3]);
$ch5Done = isset($openChapters[4]) && (int) $openChapters[4]['id'] === 5 && $chDone($openChapters[4]);
// Обраний будинок: той, де наступна місія (інша глава або все пройдено — останній відкритий рівень глави).
$selLevel = (int) $levels[0]['id'];
foreach ($levels as $lv) {
    if (($wp['levels'][$lv['id']]['open'] ?? false) === true) {
        $selLevel = (int) $lv['id'];
    }
}
if ($nextMs !== null && (int) $nextMs['chapter'] === (int) $chapter['id']) {
    $selLevel = (int) $nextMs['level'];
}

// Смужка звання й рахунку — спільна для вкладок «Місто» і «Рейтинг».
ob_start(); ?>
    <header class="bvh-bar">
        <div class="bvh-rank" title="Звання зростає разом з XP">
            <span class="bvh-rank__no" aria-hidden="true"><?= (int) $rankNo ?></span>
            <span class="bvh-rank__t"><small>Ваше звання</small><b><?= bv_h($rk['rank']['title']) ?></b></span>
            <span class="bvh-meter" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $rankPct ?>"
                  aria-label="<?= $rk['next'] === null ? 'Найвище звання' : bv_h('До звання «' . $rk['next']['title'] . '»: ' . ((int) $totals['xp'] - $rankFrom) . ' із ' . ($rankTo - $rankFrom) . ' XP') ?>"><i style="width: <?= max(3, $rankPct) ?>%"></i></span>
        </div>
        <ul class="bvh-pills" aria-label="Ваш рахунок">
            <li><i>XP</i> <?= (int) $totals['xp'] ?></li>
            <li><i aria-label="Зірки">★</i> <?= (int) $totals['stars'] ?></li>
            <?php if ($saveId !== null): ?><li><i aria-label="Монети">●</i> <?= (int) $totals['coins'] ?></li><?php endif; ?>
        </ul>
        <?php if ($saveId === null && $doneCount > 0): ?>
            <p class="bvh-guestnote">Це прогрес цього сеансу. <a href="<?= bv_h(auth_login_url('bugville-classic.php', 'register.php')) ?>">Зареєструйтесь, щоб зберегти</a>.</p>
        <?php endif; ?>
    </header>
<?php
$barHtml = (string) ob_get_clean();

/** Вкладки першої сторінки гри: «Місто» і «Рейтинг» (звичайні посилання). */
function bvh_tabs(string $active): string
{
    $tabs = ['city' => ['Місто', 'bugville-classic.php'], 'rating' => ['Рейтинг', 'bugville-classic.php?tab=rating']];
    $h = '<nav class="bvh-tabs" aria-label="Розділи гри">';
    foreach ($tabs as $k => [$label, $href]) {
        $h .= '<a href="' . bv_h($href) . '"' . ($k === $active ? ' aria-current="page" class="is-on"' : '') . '>' . bv_h($label) . '</a>';
    }

    return $h . '</nav>';
}

// Вкладка «Рейтинг» (міграція № 42): окремий шаблон, без карти міста.
if (($_GET['tab'] ?? '') === 'rating') {
    require __DIR__ . '/../app/bugville/bv-leaderboard-page.php';

    return;
}

$examStatus = [];
foreach ($levels as $lv) {
    try {
        $examStatus[$lv['id']] = bv_exam_status($pdo, $saveId, bv_exam_id((int) $lv['id']));
    } catch (Throwable $e) {
        error_log('[bugville] exam status: ' . get_class($e));
    }
}

// Підсумкові іспити: Junior (9010) — картка на сторінці Глави 3, Middle (9120) — на сторінці Глави 5.
$finalExam = null;
$finalId = (int) array_search((int) $chapter['id'], array_map(static fn($f) => $f['chapter'], BV_EXAM_FINALS), true);
if ($finalId > 0) {
    try {
        $finalExam = bv_exam_status($pdo, $saveId, $finalId);
    } catch (Throwable $e) {
        error_log('[bugville] final exam status: ' . get_class($e));
    }
}

// Привітання майстра: HTML складається з власних рядків, імʼя й назва місії — лише через bv_h().
$name = $account !== null ? trim((string) ($account['name'] ?? '')) : '';
$name = mb_substr($name, 0, 40);
$hi = $name !== '' ? ', <span translate="no">' . bv_h($name) . '</span>' : '';
if ($nextMs === null) {
    $sayHtml = 'Ура! Усі відкриті місії пройдено. Зіграйте «Поломку дня» або складіть іспити рівнів. Нові місії вже готуються.';
    $go = ['text' => 'Поломка дня', 'href' => 'bugville-daily.php'];
} elseif ($doneCount === 0) {
    $sayHtml = 'Привіт' . $hi . '! Я майстер Гайка. У місті Багвіль усе ламається: автомати, пошта, бібліотека. '
        . 'Допоможи мені <em>знайти поломки</em>, і я розповім, як вони називаються.';
    $go = ['text' => 'Почати: ' . $nextMs['level_title'], 'href' => 'bugville-mission.php?m=' . (int) $nextId];
} elseif ((int) $nextMs['chapter'] > 1 && ($wp['levels'][(int) $nextMs['level']]['done'] ?? 0) === 0 && (int) $nextMs['level'] === (int) $chapter['levels'][0]['id']) {
    $sayHtml = match ((int) $nextMs['chapter']) {
        5 => 'Друга глава шляху Middle' . $hi . '! Тепер зазирнемо <em>за екран</em>: як програми пишуть одна одній, де лежать дані '
            . 'і як роботи самі проганяють перевірки. ',
        4 => 'Вітаю на шляху Middle' . $hi . '! Тепер учимося <em>планувати перевірки</em>: вирішувати, як перевіряти і що першим, '
            . 'ще до того, як щось натиснули. ',
        3 => 'Чудово' . $hi . '! Ви вже знаходите поломки й пишете звіти. Тепер <em>ніби справжня робота</em>: перевіряти за вимогами, '
            . 'складати перевірки й вирішувати, чи можна випускати. ',
        default => 'Чудово' . $hi . '! Поломки ви вже знаходите. Тепер навчимося <em>розповідати про них</em> так, щоб майстри одразу все зрозуміли. ',
    }
        . 'Глава ' . (int) $nextMs['chapter'] . ' починається в будинку «' . bv_h($nextMs['level_title']) . '».';
    $go = ['text' => 'Почати: ' . $nextMs['level_title'], 'href' => 'bugville-mission.php?m=' . (int) $nextId];
} else {
    $sayHtml = 'З поверненням' . $hi . '! Наступна поломка ховається в місії <em>«' . bv_h($nextMs['title']) . '»</em>.';
    $go = ['text' => 'Продовжити: ' . $nextMs['n'] . ' ' . $nextMs['title'], 'href' => 'bugville-mission.php?m=' . (int) $nextId];
}

/** Будинки (власні SVG із прототипу). */
function bvh_building_svg(string $icon): string
{
    return match ($icon) {
        'vending' => '<svg viewBox="0 0 210 190" aria-hidden="true" focusable="false"><rect x="62" y="8" width="86" height="168" rx="12" fill="#2dd4a7" stroke="#0d6b55" stroke-width="4"/>'
            . '<rect x="70" y="16" width="70" height="22" rx="6" fill="#ffd23f"/><rect x="70" y="44" width="46" height="82" rx="6" fill="#0f1a3d"/>'
            . '<g><rect x="76" y="52" width="10" height="22" rx="3" fill="#ffd23f"/><rect x="90" y="52" width="10" height="22" rx="3" fill="#9be15d"/><rect x="104" y="52" width="8" height="22" rx="3" fill="#ff9f43"/>'
            . '<rect x="76" y="82" width="10" height="22" rx="3" fill="#9be15d"/><rect x="90" y="82" width="10" height="22" rx="3" fill="#ff9f43"/><rect x="104" y="82" width="8" height="22" rx="3" fill="#ffd23f"/></g>'
            . '<rect x="122" y="44" width="18" height="30" rx="4" fill="#0b2a22"/><rect x="124" y="80" width="14" height="10" rx="3" fill="#e9fff7"/><rect x="124" y="94" width="14" height="10" rx="3" fill="#e9fff7"/>'
            . '<rect x="124" y="108" width="14" height="10" rx="3" fill="#ff6b5b"/><rect x="72" y="136" width="66" height="24" rx="6" fill="#0d1a38"/><path d="M20 176h170" stroke="#1b2a6e" stroke-width="4"/></svg>',
        'post' => '<svg viewBox="0 0 210 190" aria-hidden="true" focusable="false"><rect x="22" y="56" width="166" height="120" fill="#c9553f" stroke="#7a2a1c" stroke-width="4"/>'
            . '<path d="M14 58L105 8l91 50z" fill="#8a3524" stroke="#7a2a1c" stroke-width="4" stroke-linejoin="round"/><rect x="88" y="112" width="34" height="64" rx="4" fill="#3a2a00"/>'
            . '<rect x="40" y="76" width="34" height="30" rx="3" fill="#ffd23f"/><rect x="136" y="76" width="34" height="30" rx="3" fill="#ffd23f"/>'
            . '<rect x="180" y="124" width="22" height="52" rx="6" fill="#ff6b5b" stroke="#7a2a1c" stroke-width="3"/><rect x="184" y="132" width="14" height="4" fill="#3a2a00"/></svg>',
        // Глава 2: Ратуша (годинник і скринька), Вокзал (дах-арка й табло), Диспетчерська (вежа з антеною й дошкою).
        'townhall' => '<svg viewBox="0 0 210 190" aria-hidden="true" focusable="false"><rect x="30" y="70" width="150" height="106" fill="#f3e6c8" stroke="#6b4a12" stroke-width="4"/>'
            . '<rect x="82" y="20" width="46" height="52" fill="#e0c48a" stroke="#6b4a12" stroke-width="4"/><path d="M76 22L105 2l29 20z" fill="#b5462f" stroke="#6b4a12" stroke-width="4" stroke-linejoin="round"/>'
            . '<circle cx="105" cy="46" r="14" fill="#fffbe0" stroke="#6b4a12" stroke-width="3"/><path d="M105 46V36M105 46l7 4" stroke="#3a2a00" stroke-width="3" stroke-linecap="round"/>'
            . '<g fill="#7fb3ff" stroke="#6b4a12" stroke-width="2"><rect x="44" y="86" width="24" height="30" rx="12"/><rect x="142" y="86" width="24" height="30" rx="12"/></g>'
            . '<rect x="90" y="118" width="30" height="58" rx="15" fill="#6b4a12"/><rect x="138" y="134" width="30" height="26" rx="4" fill="#2116ad" stroke="#00032c" stroke-width="3"/>'
            . '<rect x="146" y="140" width="14" height="4" rx="2" fill="#ffd23f"/><path d="M20 176h170" stroke="#1b2a6e" stroke-width="4"/></svg>',
        'station' => '<svg viewBox="0 0 210 190" aria-hidden="true" focusable="false"><path d="M16 84Q105 10 194 84z" fill="#3f8f7a" stroke="#1d4b3f" stroke-width="4" stroke-linejoin="round"/>'
            . '<rect x="24" y="84" width="162" height="92" fill="#dff3ec" stroke="#1d4b3f" stroke-width="4"/><rect x="62" y="94" width="86" height="26" rx="4" fill="#0f1a3d"/>'
            . '<g fill="#ffd23f"><rect x="70" y="102" width="22" height="4"/><rect x="98" y="102" width="40" height="4"/><rect x="70" y="110" width="30" height="4"/><rect x="106" y="110" width="18" height="4"/></g>'
            . '<g fill="#9fd4c4" stroke="#1d4b3f" stroke-width="2"><rect x="36" y="128" width="20" height="34"/><rect x="154" y="128" width="20" height="34"/></g>'
            . '<rect x="86" y="130" width="38" height="46" rx="4" fill="#1d4b3f"/><circle cx="105" cy="48" r="10" fill="#fffbe0" stroke="#1d4b3f" stroke-width="3"/>'
            . '<path d="M8 182h194" stroke="#6b4a12" stroke-width="4"/><path d="M14 188h182" stroke="#6b4a12" stroke-width="2" stroke-dasharray="8 6"/></svg>',
        'dispatch' => '<svg viewBox="0 0 210 190" aria-hidden="true" focusable="false"><path d="M118 8v26" stroke="#2c3a85" stroke-width="4"/><circle cx="118" cy="8" r="6" fill="#ff6b5b"/>'
            . '<rect x="92" y="34" width="52" height="40" rx="6" fill="#ffd23f" stroke="#2c3a85" stroke-width="4"/><rect x="100" y="42" width="36" height="18" rx="3" fill="#0f1a3d"/>'
            . '<rect x="26" y="74" width="158" height="102" fill="#e8ecff" stroke="#2c3a85" stroke-width="4"/>'
            . '<rect x="40" y="88" width="74" height="54" rx="4" fill="#fff" stroke="#2c3a85" stroke-width="3"/>'
            . '<g><rect x="46" y="96" width="18" height="12" fill="#ff9f43"/><rect x="68" y="96" width="18" height="12" fill="#9be15d"/><rect x="90" y="96" width="18" height="12" fill="#7fb3ff"/>'
            . '<rect x="46" y="114" width="18" height="12" fill="#ffd23f"/><rect x="90" y="114" width="18" height="12" fill="#ff6b5b"/></g>'
            . '<rect x="132" y="116" width="34" height="60" rx="4" fill="#2c3a85"/><rect x="132" y="88" width="34" height="20" rx="3" fill="#b4bdf0" stroke="#2c3a85" stroke-width="2"/>'
            . '<path d="M16 176h178" stroke="#1b2a6e" stroke-width="4"/></svg>',
        // Глава 3: Пекарня (вітрина з тортом і кренделем), Ярмарок (смугастий намет із прапорцями), Вежа (годинник і табло застосунку).
        'bakery' => '<svg viewBox="0 0 210 190" aria-hidden="true" focusable="false"><rect x="26" y="64" width="158" height="112" fill="#fff1dc" stroke="#7a4a1e" stroke-width="4"/>'
            . '<path d="M18 66h174l-12-28H30z" fill="#e4572e" stroke="#7a4a1e" stroke-width="4" stroke-linejoin="round"/>'
            . '<g fill="#fff1dc"><rect x="44" y="40" width="16" height="22"/><rect x="80" y="40" width="16" height="22"/><rect x="116" y="40" width="16" height="22"/><rect x="152" y="40" width="16" height="22"/></g>'
            . '<rect x="38" y="82" width="86" height="58" rx="4" fill="#bfe3ff" stroke="#7a4a1e" stroke-width="3"/>'
            . '<rect x="56" y="112" width="50" height="20" rx="4" fill="#ff9fb2" stroke="#7a4a1e" stroke-width="2"/><rect x="62" y="98" width="38" height="16" rx="4" fill="#ffd8e0" stroke="#7a4a1e" stroke-width="2"/>'
            . '<circle cx="81" cy="94" r="4" fill="#e4572e"/><rect x="138" y="104" width="32" height="72" rx="4" fill="#7a4a1e"/>'
            . '<path d="M140 92c-8-14 10-20 14-8 4-12 22-6 14 8-4 6-24 6-28 0z" fill="#d9a44c" stroke="#7a4a1e" stroke-width="3"/>'
            . '<path d="M20 176h170" stroke="#1b2a6e" stroke-width="4"/></svg>',
        'fair' => '<svg viewBox="0 0 210 190" aria-hidden="true" focusable="false"><path d="M105 10L22 78h166z" fill="#ffd23f" stroke="#8a3524" stroke-width="4" stroke-linejoin="round"/>'
            . '<path d="M105 10L50 78h22zM105 10l11 68h22z" fill="#e4572e"/><path d="M105 10L22 78h166z" fill="none" stroke="#8a3524" stroke-width="4" stroke-linejoin="round"/>'
            . '<path d="M105 10V0" stroke="#8a3524" stroke-width="4"/><path d="M105 0l18 6-18 6z" fill="#2dd4a7"/>'
            . '<rect x="34" y="78" width="142" height="98" fill="#fff8e6" stroke="#8a3524" stroke-width="4"/>'
            . '<path d="M34 78q18 20 36 0q18 20 35 0q18 20 36 0q17 20 35 0" fill="#e4572e" stroke="#8a3524" stroke-width="3"/>'
            . '<rect x="52" y="116" width="106" height="26" rx="4" fill="#9be15d" stroke="#3d6b1f" stroke-width="3"/>'
            . '<g fill="#ff9f43"><circle cx="70" cy="112" r="7"/><circle cx="92" cy="112" r="7"/></g><g fill="#7fb3ff"><circle cx="120" cy="112" r="7"/><circle cx="142" cy="112" r="7"/></g>'
            . '<path d="M8 92l26-8M176 84l26 8" stroke="#8a3524" stroke-width="2"/><g fill="#2dd4a7"><path d="M12 92l6 10 6-12z"/><path d="M186 88l6 12 6-10z"/></g>'
            . '<path d="M20 176h170" stroke="#1b2a6e" stroke-width="4"/></svg>',
        'tower' => '<svg viewBox="0 0 210 190" aria-hidden="true" focusable="false"><path d="M105 4L68 46h74z" fill="#5b6fd6" stroke="#2c3a85" stroke-width="4" stroke-linejoin="round"/>'
            . '<rect x="72" y="46" width="66" height="130" fill="#e8ecff" stroke="#2c3a85" stroke-width="4"/>'
            . '<circle cx="105" cy="76" r="20" fill="#fffbe0" stroke="#2c3a85" stroke-width="4"/><path d="M105 76V62M105 76l10 6" stroke="#3a2a00" stroke-width="4" stroke-linecap="round"/>'
            . '<rect x="82" y="108" width="46" height="30" rx="5" fill="#0f1a3d" stroke="#2c3a85" stroke-width="3"/>'
            . '<g fill="#ffd23f"><rect x="88" y="114" width="20" height="4"/><rect x="88" y="122" width="30" height="4"/><rect x="88" y="130" width="14" height="4"/></g>'
            . '<rect x="94" y="146" width="22" height="30" rx="11" fill="#2c3a85"/><rect x="26" y="120" width="46" height="56" fill="#f3e6c8" stroke="#6b4a12" stroke-width="4"/>'
            . '<rect x="138" y="120" width="46" height="56" fill="#f3e6c8" stroke="#6b4a12" stroke-width="4"/>'
            . '<g fill="#7fb3ff" stroke="#6b4a12" stroke-width="2"><rect x="38" y="134" width="20" height="18"/><rect x="152" y="134" width="20" height="18"/></g>'
            . '<path d="M16 176h178" stroke="#1b2a6e" stroke-width="4"/></svg>',
        // Глава 4: Порт (маяк, хвилі й пором), Обсерваторія (купол із телескопом і зорі), Міст (арка з табло й датчиками).
        'port' => '<svg viewBox="0 0 210 190" aria-hidden="true" focusable="false"><rect x="150" y="30" width="24" height="118" fill="#fff8e6" stroke="#8a3524" stroke-width="4"/>'
            . '<g fill="#e4572e"><rect x="150" y="56" width="24" height="16"/><rect x="150" y="96" width="24" height="16"/></g>'
            . '<rect x="144" y="18" width="36" height="14" rx="3" fill="#ffd23f" stroke="#8a3524" stroke-width="3"/><path d="M144 18l18-12 18 12z" fill="#e4572e" stroke="#8a3524" stroke-width="3" stroke-linejoin="round"/>'
            . '<path d="M22 112h96l-10 26H34z" fill="#5b6fd6" stroke="#2c3a85" stroke-width="4" stroke-linejoin="round"/>'
            . '<rect x="42" y="88" width="56" height="24" rx="4" fill="#e8ecff" stroke="#2c3a85" stroke-width="3"/>'
            . '<g fill="#7fb3ff" stroke="#2c3a85" stroke-width="2"><circle cx="56" cy="100" r="5"/><circle cx="72" cy="100" r="5"/><circle cx="88" cy="100" r="5"/></g>'
            . '<rect x="66" y="70" width="10" height="18" fill="#2c3a85"/><path d="M14 150q12-10 24 0t24 0 24 0 24 0 24 0 24 0 24 0 24 0" fill="none" stroke="#2dd4a7" stroke-width="5" stroke-linecap="round"/>'
            . '<path d="M14 164q12-10 24 0t24 0 24 0 24 0 24 0 24 0 24 0 24 0" fill="none" stroke="#1fa786" stroke-width="5" stroke-linecap="round"/>'
            . '<path d="M16 176h178" stroke="#1b2a6e" stroke-width="4"/></svg>',
        'observatory' => '<svg viewBox="0 0 210 190" aria-hidden="true" focusable="false"><rect x="40" y="96" width="130" height="80" fill="#e8ecff" stroke="#2c3a85" stroke-width="4"/>'
            . '<path d="M40 96a65 62 0 0 1 130 0z" fill="#5b6fd6" stroke="#2c3a85" stroke-width="4"/>'
            . '<path d="M100 40l40-26 8 12-40 26z" fill="#ffd23f" stroke="#6b4a12" stroke-width="3" stroke-linejoin="round"/>'
            . '<rect x="96" y="40" width="18" height="56" fill="#0f1a3d"/><rect x="92" y="138" width="26" height="38" rx="12" fill="#2c3a85"/>'
            . '<g fill="#7fb3ff" stroke="#2c3a85" stroke-width="2"><circle cx="66" cy="128" r="10"/><circle cx="144" cy="128" r="10"/></g>'
            . '<g fill="#ffd23f"><path d="M24 30l3 7 7 3-7 3-3 7-3-7-7-3 7-3z"/><path d="M182 52l2 5 5 2-5 2-2 5-2-5-5-2 5-2z"/><circle cx="56" cy="22" r="3"/><circle cx="170" cy="20" r="3"/></g>'
            . '<path d="M16 176h178" stroke="#1b2a6e" stroke-width="4"/></svg>',
        'bridge' => '<svg viewBox="0 0 210 190" aria-hidden="true" focusable="false"><path d="M8 120h194" stroke="#2c3a85" stroke-width="8" stroke-linecap="round"/>'
            . '<path d="M20 120q85-96 170 0" fill="none" stroke="#e4572e" stroke-width="7"/>'
            . '<g stroke="#8a3524" stroke-width="3"><path d="M50 120V80M78 120V58M105 120V50M132 120V58M160 120V80"/></g>'
            . '<rect x="18" y="120" width="16" height="56" fill="#b4bdf0" stroke="#2c3a85" stroke-width="3"/><rect x="176" y="120" width="16" height="56" fill="#b4bdf0" stroke="#2c3a85" stroke-width="3"/>'
            . '<rect x="80" y="128" width="50" height="22" rx="4" fill="#0f1a3d" stroke="#2c3a85" stroke-width="3"/>'
            . '<g fill="#9be15d"><rect x="86" y="134" width="18" height="4"/><rect x="86" y="141" width="30" height="4"/></g>'
            . '<g fill="#ffd23f" stroke="#6b4a12" stroke-width="2"><circle cx="50" cy="114" r="5"/><circle cx="160" cy="114" r="5"/></g>'
            . '<path d="M40 166q14-8 28 0t28 0 28 0 28 0 28 0" fill="none" stroke="#2dd4a7" stroke-width="5" stroke-linecap="round"/>'
            . '<path d="M16 176h178" stroke="#1b2a6e" stroke-width="4"/></svg>',
        // Глава 5: Телеграф (будка з антеною й стрічкою повідомлень), Архів (шафи з шухлядами), Фабрика (цех із трубою й конвеєром).
        'telegraph' => '<svg viewBox="0 0 210 190" aria-hidden="true" focusable="false"><path d="M150 18v62M128 40h44M134 28l16-10 16 10" fill="none" stroke="#2c3a85" stroke-width="4" stroke-linecap="round"/>'
            . '<rect x="34" y="70" width="142" height="106" fill="#fff8e6" stroke="#8a3524" stroke-width="4"/><path d="M26 74l79-34 79 34z" fill="#e4572e" stroke="#8a3524" stroke-width="4" stroke-linejoin="round"/>'
            . '<rect x="50" y="90" width="110" height="40" rx="6" fill="#0f1a3d" stroke="#2c3a85" stroke-width="3"/>'
            . '<g fill="#4fe0b6"><rect x="58" y="100" width="14" height="5"/><rect x="76" y="100" width="6" height="5"/><rect x="86" y="100" width="20" height="5"/><rect x="58" y="114" width="28" height="5"/><rect x="90" y="114" width="6" height="5"/></g>'
            . '<rect x="90" y="140" width="30" height="36" rx="4" fill="#2c3a85"/><g fill="#ffd23f"><circle cx="150" cy="18" r="5"/></g>'
            . '<path d="M16 176h178" stroke="#1b2a6e" stroke-width="4"/></svg>',
        'archive' => '<svg viewBox="0 0 210 190" aria-hidden="true" focusable="false"><path d="M14 62L105 18l91 44z" fill="#5b6fd6" stroke="#2c3a85" stroke-width="4" stroke-linejoin="round"/>'
            . '<rect x="26" y="62" width="158" height="114" fill="#e8ecff" stroke="#2c3a85" stroke-width="4"/>'
            . '<g fill="#f3e6c8" stroke="#6b4a12" stroke-width="3"><rect x="40" y="76" width="56" height="28"/><rect x="40" y="110" width="56" height="28"/><rect x="40" y="144" width="56" height="28"/>'
            . '<rect x="114" y="76" width="56" height="28"/><rect x="114" y="110" width="56" height="28"/><rect x="114" y="144" width="56" height="28"/></g>'
            . '<g fill="#6b4a12"><rect x="60" y="88" width="16" height="5" rx="2"/><rect x="60" y="122" width="16" height="5" rx="2"/><rect x="60" y="156" width="16" height="5" rx="2"/>'
            . '<rect x="134" y="88" width="16" height="5" rx="2"/><rect x="134" y="122" width="16" height="5" rx="2"/><rect x="134" y="156" width="16" height="5" rx="2"/></g>'
            . '<path d="M16 176h178" stroke="#1b2a6e" stroke-width="4"/></svg>',
        'factory' => '<svg viewBox="0 0 210 190" aria-hidden="true" focusable="false"><rect x="150" y="22" width="22" height="70" fill="#b4bdf0" stroke="#2c3a85" stroke-width="4"/>'
            . '<path d="M156 16q6-10 14-4t14-6" fill="none" stroke="#8a93b8" stroke-width="5" stroke-linecap="round"/>'
            . '<path d="M22 176V92l42 24V92l42 24V92l42 24h34v60z" fill="#e8ecff" stroke="#2c3a85" stroke-width="4" stroke-linejoin="round"/>'
            . '<rect x="34" y="138" width="142" height="16" rx="8" fill="#2c3a85"/><g fill="#ffd23f" stroke="#6b4a12" stroke-width="2"><rect x="48" y="124" width="16" height="14"/><rect x="92" y="124" width="16" height="14"/><rect x="136" y="124" width="16" height="14"/></g>'
            . '<g fill="#9be15d"><circle cx="46" cy="146" r="4"/><circle cx="164" cy="146" r="4"/></g>'
            . '<path d="M16 176h178" stroke="#1b2a6e" stroke-width="4"/></svg>',
        default => '<svg viewBox="0 0 210 190" aria-hidden="true" focusable="false"><path d="M12 60L105 12l93 48z" fill="#5b6fd6" stroke="#2c3a85" stroke-width="4" stroke-linejoin="round"/>'
            . '<rect x="24" y="60" width="162" height="116" fill="#e8ecff" stroke="#2c3a85" stroke-width="4"/>'
            . '<g fill="#b4bdf0" stroke="#2c3a85" stroke-width="2"><rect x="38" y="68" width="16" height="100"/><rect x="72" y="68" width="16" height="100"/><rect x="122" y="68" width="16" height="100"/><rect x="156" y="68" width="16" height="100"/></g>'
            . '<rect x="92" y="108" width="26" height="68" rx="3" fill="#2c3a85"/><path d="M92 40h26v12H92z" fill="#ffd23f"/></svg>',
    };
}

/** Майстер Гайка (SVG із затвердженого прототипу; класи .bvs-mentor__svg — спільні анімації сцен). */
const BVH_MENTOR = '<svg class="bvs-mentor__svg bvh-mentor wave" viewBox="0 0 120 124" aria-hidden="true" focusable="false"><g class="hero">'
    . '<g class="ant"><line x1="60" y1="16" x2="60" y2="30" stroke="#f2f5ff" stroke-width="4"/><circle cx="60" cy="12" r="7" fill="#ffd23f"/></g>'
    . '<g class="armL"><line x1="26" y1="88" x2="16" y2="68" stroke="#3a2a00" stroke-width="3" stroke-linecap="round"/><circle cx="15" cy="64" r="8" fill="#ff6b5b" stroke="#3a2a00" stroke-width="2"/></g>'
    . '<g class="armR"><line x1="94" y1="88" x2="104" y2="68" stroke="#3a2a00" stroke-width="3" stroke-linecap="round"/><circle cx="105" cy="64" r="8" fill="#ff6b5b" stroke="#3a2a00" stroke-width="2"/></g>'
    . '<rect x="24" y="30" width="72" height="62" rx="20" fill="#ffd23f" stroke="#3a2a00" stroke-width="3"/><rect x="42" y="92" width="36" height="24" rx="8" fill="#ff6b5b" stroke="#3a2a00" stroke-width="3"/>'
    . '<g class="eyes"><circle cx="46" cy="56" r="9" fill="#fff"/><circle cx="74" cy="56" r="9" fill="#fff"/><circle cx="48" cy="58" r="4.5" fill="#1b2559"/><circle cx="76" cy="58" r="4.5" fill="#1b2559"/></g>'
    . '<path d="M46 74 Q60 88 74 74" fill="none" stroke="#3a2a00" stroke-width="4" stroke-linecap="round"/></g></svg>';

function bvh_stars(int $n): string
{
    $n = max(0, min(3, $n));

    return '<span class="bvh-st" aria-label="Зірок: ' . $n . ' з 3">' . str_repeat('<span class="is-on" aria-hidden="true">★</span>', $n)
        . str_repeat('<span aria-hidden="true">☆</span>', 3 - $n) . '</span>';
}

bv_page_start('Місто', ['user' => $account, 'back' => '/', 'next' => 'bugville-classic.php', 'body_class' => 'bv-home',
    'description' => 'Багвіль — навчальна гра: знаходьте поломки в автоматі, на пошті й у бібліотеці та вивчайте чарівні англійські слова.']);
?>
<main class="bv-main bvh" id="bv-main">
    <h1 class="bv-sr">Багвіль — місто поломок</h1>

    <?= bvh_tabs('city') ?>
    <?= $barHtml ?>

    <?php /* «Апарати» (bugville-play.php): чотири режими. Тексти — обома мовами вручну (translate="no"). */
    // Інші мови (de, fr…) — переклад українського з кешу Bugville (чого нема — у чергу), поки нема — англійський.
    $bvpL = bv_tr_lang() === 'en' ? 'en' : 'uk';
    $bvpOther = !in_array(bv_tr_lang(), ['uk', 'en'], true);
    $bvpModes = [
        ['campaign', '🗺️', ['Кампанія', 'Campaign'], ['18 апаратів по черзі: автомати, каси, банкомат, ліфт, форма на сайті.', '18 machines in a row: vending, tills, ATM, lift, a website form.']],
        ['free', '🎲', ['Вільна гра', 'Free play'], ['Обирай апарат і шукай поломки скільки хочеш — щоразу нові.', 'Pick a machine and hunt for bugs as long as you like — new every time.']],
        ['marathon', '🏃', ['Марафон', 'Marathon'], ['Апарат за апаратом, серія множить очки, три помилки — фініш.', 'Machine after machine, streaks multiply points, three mistakes — finish.']],
        ['me', '📈', ['Мій прогрес', 'My progress'], ['Бали, звання, найкраща серія і пройдені рівні.', 'Points, rank, best streak and completed levels.']],
    ];
    $bvpNav = ['Режими гри', 'Game modes'];
    $bvpPick = static fn(array $pair): string => $pair[$bvpL === 'en' ? 1 : 0];
    if ($bvpOther) {
        $bvpSrc = [$bvpNav[0]];
        foreach ($bvpModes as [, , $t, $d]) {
            $bvpSrc[] = $t[0];
            $bvpSrc[] = $d[0];
        }
        $bvpMap = bv_tr_many($bvpSrc, bv_tr_lang());
        $bvpPick = static fn(array $pair): string => $bvpMap[$pair[0]] ?? $pair[1];
    } ?>
    <nav class="bvh-modes" aria-label="<?= bv_h($bvpPick($bvpNav)) ?>" translate="no"<?= $bvpOther ? '' : ' lang="' . $bvpL . '"' ?>>
        <?php foreach ($bvpModes as [$k, $ico, $t, $d]): ?>
            <a class="bvh-mode" href="bugville-play.php?mode=<?= $k ?>"><span class="bvh-mode__i" aria-hidden="true"><?= $ico ?></span>
                <b><?= bv_h($bvpPick($t)) ?></b><small><?= bv_h($bvpPick($d)) ?></small></a>
        <?php endforeach; ?>
    </nav>

    <section class="bvh-town" aria-label="Місто Багвіль">
        <svg class="bvh-sky" viewBox="0 0 400 160" preserveAspectRatio="none" aria-hidden="true" focusable="false"><g fill="#fff" opacity=".9"><circle cx="30" cy="30" r="1.6"/><circle cx="90" cy="70" r="1.2"/><circle cx="150" cy="22" r="1.8"/><circle cx="240" cy="55" r="1.3"/><circle cx="310" cy="25" r="1.7"/><circle cx="370" cy="75" r="1.2"/><circle cx="200" cy="100" r="1"/><circle cx="60" cy="120" r="1.1"/><circle cx="270" cy="110" r="1.3"/></g></svg>
        <div class="bvh-moon" aria-hidden="true"></div>

        <div class="bvh-hello">
            <?= BVH_MENTOR ?>
            <p class="bvh-say" aria-live="polite"><?= $sayHtml ?></p>
        </div>

        <div class="bvh-cta">
            <a class="bvh-go" href="<?= bv_h($go['href']) ?>"><?= bv_h($go['text']) ?></a>
            <?php if ($saveId === null && $doneCount === 0): ?>
                <small>Грати можна одразу, без реєстрації. Зберегти прогрес можна пізніше.</small>
            <?php endif; ?>
        </div>

        <?php if (count($openChapters) > 1): ?>
            <nav class="bvh-chapters" aria-label="Глави гри">
                <?php foreach ($openChapters as $c): $isOn = (int) $c['id'] === (int) $chapter['id']; ?>
                    <?php if ($chOpen($c)): ?>
                        <a href="bugville-classic.php?ch=<?= (int) $c['id'] ?>"<?= $isOn ? ' aria-current="page" class="is-on"' : '' ?>>Глава <?= (int) $c['id'] ?><small><?= bv_h($c['title']) ?></small></a>
                    <?php else: ?>
                        <span class="is-locked"><span aria-hidden="true">🔒</span> Глава <?= (int) $c['id'] ?><small><?= bv_h($c['title']) ?> — відкриється після попередньої глави</small></span>
                    <?php endif; ?>
                <?php endforeach; ?>
            </nav>
        <?php endif; ?>
        <div class="bvh-street" role="group" aria-label="<?= bv_h('Будинки міста, глава ' . (int) $chapter['id']) ?>">
            <?php foreach ($levels as $i => $lv): $ls = $wp['levels'][$lv['id']] ?? ['open' => false, 'done' => 0, 'total' => 0];
                $prev = $levels[$i - 1] ?? null; ?>
                <button type="button" class="bvh-bld<?= $ls['open'] ? '' : ' is-locked' ?>" data-level="<?= (int) $lv['id'] ?>"
                        aria-controls="bvh-p<?= (int) $lv['id'] ?>" aria-pressed="<?= (int) $lv['id'] === $selLevel ? 'true' : 'false' ?>">
                    <?= bvh_building_svg((string) $lv['icon']) ?>
                    <?php if (!$ls['open'] && $prev !== null): ?>
                        <span class="bvh-lock"><span aria-hidden="true">🔒</span><span class="bvh-lock__t"> відкриється після: <?= bv_h($prev['title']) ?></span></span>
                    <?php endif; ?>
                    <span class="bvh-plate"><?= (int) $lv['id'] ?>. <?= bv_h($lv['title']) ?><small><?= bv_h($lv['subtitle'] ?? '') ?></small>
                        <span class="bvh-dots" aria-label="<?= bv_h('Пройдено ' . $ls['done'] . ' з ' . $ls['total']) ?>"><?php
                            foreach ($lv['missions'] as $ms): ?><i class="<?= ($wp['missions'][$ms['id']] ?? '') === 'done' ? 'on' : '' ?>"></i><?php endforeach; ?></span>
                        <?php if (!$ls['open']): ?><span class="bv-sr">(закрито)</span><?php endif; ?></span>
                </button>
            <?php endforeach; ?>
        </div>
        <div class="bvh-road" aria-hidden="true"></div>
    </section>

    <?php /* Резерв над шляхом місій: «Поломка дня» (окрема місія; картка — коли вона увімкнена). */
    $daily = bv_daily_card($pdo, $saveId); ?>
    <div class="bvh-daily-slot" id="bvh-daily"<?= $daily === null ? ' hidden' : '' ?>>
        <?php if ($daily !== null): $ds = $daily['streak']; ?>
            <section class="bvh-card bvh-daily<?= $daily['done'] ? ' is-done' : '' ?>" aria-labelledby="bvh-daily-h">
                <div class="bvh-daily__icon" aria-hidden="true"><svg viewBox="0 0 64 64" focusable="false"><rect x="8" y="12" width="48" height="44" rx="6" fill="#2dd4a7"/>
                    <rect x="8" y="12" width="48" height="12" rx="6" fill="#ff6b5b"/><rect x="8" y="18" width="48" height="6" fill="#ff6b5b"/>
                    <rect x="18" y="6" width="5" height="12" rx="2" fill="#ffd23f"/><rect x="41" y="6" width="5" height="12" rx="2" fill="#ffd23f"/>
                    <circle cx="32" cy="40" r="10" fill="#0f1a3d"/><circle cx="32" cy="40" r="4" fill="#ffd23f"/></svg></div>
                <div>
                    <h2 id="bvh-daily-h">Поломка дня<?php if ($daily['done']): ?> <span class="bvh-chip">✓ Пройдено</span><?php endif; ?></h2>
                    <p><?= bv_h($daily['teaser']) ?></p>
                    <?php if ($ds !== null): ?>
                        <p class="bvh-streak"><span class="bv-flame<?= (int) $ds['current'] > 0 ? '' : ' is-sleep' ?>" aria-hidden="true"><svg viewBox="0 0 24 28">
                            <path class="f-out" d="M12 1c1 5 7 8 7 15a7 7 0 0 1-14 0c0-4 2-6 3-8 0 3 1 4 2 5 0-5 1-8 2-12z" fill="#ff6b5b"/>
                            <path class="f-in" d="M12 12c.5 3 4 5 4 8.5a4 4 0 0 1-8 0c0-2 1-3 2-4 0 1.5.5 2 1 2.5 0-3 .5-5 1-7z" fill="#ffd23f"/></svg></span>Днів поспіль: <b><?= (int) $ds['current'] ?></b> · рекорд <b><?= (int) $ds['best'] ?></b></p>
                    <?php elseif ($account === null): ?>
                        <p><a href="<?= bv_h(auth_login_url('bugville-classic.php', 'register.php')) ?>">Зареєструйтесь</a>, щоб рахувати дні підряд.</p>
                    <?php endif; ?>
                    <p><a class="bvh-play" href="bugville-daily.php"><?= $daily['done'] ? 'Зіграти ще раз' : 'Грати' ?></a></p>
                </div>
            </section>
        <?php endif; ?>
    </div>

    <?php foreach ($levels as $i => $lv): $ls = $wp['levels'][$lv['id']] ?? ['open' => false]; $prev = $levels[$i - 1] ?? null; ?>
        <section class="bvh-path" id="bvh-p<?= (int) $lv['id'] ?>" data-level="<?= (int) $lv['id'] ?>" aria-labelledby="bvh-ph<?= (int) $lv['id'] ?>">
            <h2 id="bvh-ph<?= (int) $lv['id'] ?>"><?= bv_h($lv['title']) ?></h2>
            <p><?= bv_h($lv['intro']) ?></p>
            <ol class="bvh-steps">
                <?php if (!$ls['open']): ?>
                    <li class="bvh-step is-locked"><span class="bvh-n" aria-hidden="true">🔒</span>
                        <span><b>Ще закрито</b><small>Спершу пройдіть <?= bv_h($prev !== null ? '«' . $prev['title'] . '»' : 'попередні місії') ?>.</small></span><span></span></li>
                <?php else: foreach ($lv['missions'] as $ms): $state = $wp['missions'][$ms['id']] ?? 'soon'; $s = (int) ($stars[$ms['id']] ?? 0); ?>
                    <?php if ($state === 'done'): ?>
                        <li class="bvh-step is-done"><span class="bvh-n"><?= bv_h($ms['n']) ?></span>
                            <span><b><?= bv_h($ms['title']) ?></b><small>Пройдено</small></span>
                            <span class="bvh-step__end"><?= bvh_stars($s) ?><a class="bvh-again" href="bugville-mission.php?m=<?= (int) $ms['id'] ?>" aria-label="<?= bv_h('Зіграти ще раз: ' . $ms['n'] . ' ' . $ms['title']) ?>">Ще раз</a></span></li>
                    <?php elseif ($state === 'next'): ?>
                        <li class="bvh-step is-next"><span class="bvh-n"><?= bv_h($ms['n']) ?></span>
                            <span><b><?= bv_h($ms['title']) ?></b><small>Наступна місія</small></span>
                            <a class="bvh-play" href="bugville-mission.php?m=<?= (int) $ms['id'] ?>" aria-label="<?= bv_h('Грати: ' . $ms['n'] . ' ' . $ms['title']) ?>">Грати</a></li>
                    <?php elseif ($state === 'locked'): ?>
                        <li class="bvh-step is-locked"><span class="bvh-n"><?= bv_h($ms['n']) ?></span>
                            <span><b>???</b><small>Відкриється пізніше</small></span><?= bvh_stars(0) ?></li>
                    <?php else: ?>
                        <li class="bvh-step is-locked"><span class="bvh-n"><?= bv_h($ms['n']) ?></span>
                            <span><b><?= bv_h($ms['title']) ?></b><small>Скоро</small></span><span></span></li>
                    <?php endif; ?>
                <?php endforeach; endif; ?>
            </ol>
            <?php if ($ls['open']): $ex = $examStatus[$lv['id']] ?? null; ?>
                <p class="bvh-exam">
                    <?php if ($ex === null || !$ex['enabled']): ?>
                        <span class="bvh-chip is-muted">Іспит рівня — готується</span>
                    <?php elseif ($ex['passed']): ?>
                        <span class="bvh-chip">✓ Іспит складено</span>
                        <?php if ($ex['certificate'] !== null): ?><a href="bugville-certificate.php?c=<?= bv_h($ex['certificate']) ?>">Грамота</a><?php endif; ?>
                    <?php else: ?>
                        <a class="bvh-ghost" href="bugville-exam.php?e=<?= bv_exam_param(bv_exam_id((int) $lv['id'])) ?>">Іспит рівня</a>
                        <?php if ($saveId === null): ?><small class="bvh-note">Іспити — зі збереженим прогресом.</small><?php endif; ?>
                    <?php endif; ?>
                </p>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>

    <?php if ($saveId === null && $doneCount > 0): ?>
        <section class="bvh-card bvh-save" aria-labelledby="bvh-save-h">
            <h2 id="bvh-save-h">Зберегти прогрес?</h2>
            <?php /* Число — окремо від речень: інакше кожна кількість місій — новий рядок для перекладу, і банер
                     іншими мовами лишався українським, доки черга його не перекладе (bv_tr_html, app/bugville/bv-i18n.php). */ ?>
            <p class="bvh-save-done"><span>Пройдено місій</span> <b><?= $doneCount ?></b></p>
            <?php if ($account === null): ?>
                <p>Створіть акаунт, і зірки, звання та слова не загубляться.</p>
                <p class="bvh-row"><a class="bvh-play" href="<?= bv_h(auth_login_url('bugville-classic.php', 'register.php')) ?>">Зареєструватися</a>
                    <a class="bvh-ghost" href="<?= bv_h(auth_login_url('bugville-classic.php')) ?>">Увійти</a></p>
            <?php else: ?>
                <p>Щоб прогрес зберігся в акаунті, погодьтеся на збереження у вікні після наступної місії.</p>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <section class="bvh-how" aria-label="Як грати">
        <div><svg viewBox="0 0 48 48" aria-hidden="true" focusable="false"><circle cx="24" cy="24" r="22" fill="#ffd23f"/><path d="M14 26l6 6 14-16" fill="none" stroke="#3a2a00" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/></svg>
            <h3>Спробуй</h3><p>Натискай, вводь числа, заповнюй форми. Місто реагує на кожну дію.</p></div>
        <div><svg viewBox="0 0 48 48" aria-hidden="true" focusable="false"><circle cx="24" cy="24" r="22" fill="#ff6b5b"/><ellipse cx="24" cy="27" rx="9" ry="11" fill="#3a2a00"/><path d="M15 20l-6-4M33 20l6-4M15 30H8M33 30h7M16 37l-5 4M32 37l5 4" stroke="#3a2a00" stroke-width="3" stroke-linecap="round"/></svg>
            <h3>Знайди поломку</h3><p>Щось працює не так, як обіцяно? Це і є поломка. Отримуй зірки.</p></div>
        <div><svg viewBox="0 0 48 48" aria-hidden="true" focusable="false"><circle cx="24" cy="24" r="22" fill="#4fe0b6"/><rect x="11" y="13" width="26" height="22" rx="4" fill="#053b2d"/><path d="M16 20h16M16 26h10" stroke="#4fe0b6" stroke-width="3" stroke-linecap="round"/></svg>
            <h3>Збери слово</h3><p>За кожну місію отримуєш чарівне англійське слово. Збирай колекцію.</p></div>
    </section>

    <?php
    try {
        $wbook = $saveId !== null ? bv_words_book($pdo, (int) $saveId) : bv_words_book_guest($pdo);
    } catch (Throwable) {
        $wbook = [];
    }
    $wsLook = null;
    $wsCoins = 0;
    if ($saveId !== null) {
        try {
            $wsLook = bv_ws_look($pdo, (int) $saveId);
            $wsCoins = bv_ws_balance($pdo, (int) $saveId)['coins'];
        } catch (Throwable) {
            $wsLook = null;
        }
    }
    $wOpen = count(array_filter($wbook, static fn($w) => $w['state'] !== 'locked'));
    $wLearned = count(array_filter($wbook, static fn($w) => $w['state'] === 'learned')); ?>
    <section class="bvh-more" aria-label="Ще в місті">
        <?php if ($wbook !== []): ?>
            <a class="bvh-card bvh-link" href="bugville-words.php"><span class="bvh-link__i" aria-hidden="true">📖</span>
                <span><b>Книга чарівних слів</b><small><?= $saveId !== null ? 'Вивчено ' . $wLearned . ' з ' . count($wbook) . ' · відкрито ' . $wOpen
                    : 'Відкрито в цьому сеансі: ' . $wOpen . ' з ' . count($wbook) ?></small></span></a>
        <?php endif; ?>
        <a class="bvh-card bvh-link" href="bugville-workshop.php">
            <?php if ($wsLook !== null): ?>
                <span class="bvw-look bvw-bg--<?= bv_h($wsLook['background'] ?? 'none') ?>"><?= bv_ws_look_svg($wsLook, 48) ?></span>
                <span><b>Майстерня</b><small>Монети: <?= (int) $wsCoins ?> · рамки, наклейки й фони</small></span>
            <?php else: ?>
                <span class="bvh-link__i" aria-hidden="true">🛠</span>
                <span><b>Майстерня</b><small>Прикраси для героя за монети гри</small></span>
            <?php endif; ?>
        </a>
        <a class="bvh-card bvh-link" href="bugville-classic.php?tab=rating"><span class="bvh-link__i" aria-hidden="true">🏆</span>
            <span><b>Рейтинг гравців</b><small>Тиждень, місяць і весь час</small></span></a>
    </section>

    <?php if ($prog !== null && $prog['badges'] !== []): $got = count(array_filter($prog['badges'], static fn($b) => $b['earned'])); ?>
        <section class="bvh-card" aria-labelledby="bvh-badges-h">
            <h2 id="bvh-badges-h">Значки: <?= $got ?> з <?= count($prog['badges']) ?></h2>
            <ul class="bv-badges bvh-badges">
                <?php foreach ($prog['badges'] as $b): ?>
                    <li class="bv-badge-item<?= $b['earned'] ? ' is-earned' : '' ?>">
                        <span class="bv-badge-item__icon" aria-hidden="true"><?= $b['earned'] ? '★' : '☆' ?></span>
                        <span><strong><?= bv_h($b['title']) ?></strong><br><span class="bv-muted"><?= bv_h($b['description']) ?></span>
                            <span class="bv-sr"><?= $b['earned'] ? '(отримано)' : '(ще ні)' ?></span></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>

    <?php if ($ch1Done && (int) $chapter['id'] === 1): ?>
        <section class="bvh-card bvh-reveal" aria-labelledby="bvh-reveal-h">
            <h2 id="bvh-reveal-h">Тепер ви знаєте, що це називається тестування</h2>
            <p>Шукати поломки, перевіряти межі й описувати, що пішло не так, — це і є тестування. Нове чарівне слово: <strong lang="en">test</strong> [тест] — перевірка.</p>
        </section>
    <?php endif; ?>

    <?php if ($ch2Done && (int) $chapter['id'] === 2): ?>
        <section class="bvh-card bvh-reveal" aria-labelledby="bvh-reveal2-h">
            <h2 id="bvh-reveal2-h">Тепер ви вмієте писати bug report</h2>
            <p>Чіткий заголовок, кроки по порядку, очікувано й фактично, доказ і версія, а потім серйозність, пріоритет і перевірка
                після виправлення — так розповідають про поломку, щоб її полагодили. Нове чарівне слово: <strong lang="en">bug report</strong>
                [баг ріпóрт] — звіт про поломку.</p>
        </section>
    <?php endif; ?>

    <?php if ($finalExam !== null): $finalPath = BV_EXAM_FINALS[$finalId]['path']; ?>
        <section class="bvh-card" aria-labelledby="bvh-final-h">
            <h2 id="bvh-final-h">Підсумковий іспит «<?= $finalPath ?> Багвіля»</h2>
            <p><?= (int) $finalExam['tasks'] ?> завдань <?= $finalId === BV_EXAM_FINAL ? 'з усіх трьох глав' : 'з Глав 4 і 5' ?>, щоб скласти — <?= (int) $finalExam['pass_percent'] ?>%. За перше складання — значок
                «<?= $finalPath ?> Багвіля» і грамота <?= $finalPath ?>.</p>
            <p class="bvh-exam">
                <?php if ($saveId === null): ?>
                    <a class="bvh-ghost" href="bugville-exam.php?e=<?= bv_exam_param($finalId) ?>">Про іспит</a>
                    <small class="bvh-note">Іспити й грамота — лише для акаунтів <?= bv_min_age() ?>+.</small>
                <?php elseif ($finalExam['passed']): ?>
                    <span class="bvh-chip">✓ Іспит складено</span>
                    <?php if ($finalExam['certificate'] !== null): ?><a href="bugville-certificate.php?c=<?= bv_h($finalExam['certificate']) ?>">Грамота <?= $finalPath ?></a><?php endif; ?>
                <?php elseif (!$finalExam['enabled']): ?>
                    <span class="bvh-chip is-muted">Іспит готується</span>
                <?php elseif (!$finalExam['unlocked']): ?>
                    <span class="bvh-chip is-muted">🔒 Складено іспитів рівнів: <?= (int) $finalExam['final_done'] ?> з <?= (int) $finalExam['final_need'] ?></span>
                <?php else: ?>
                    <a class="bvh-ghost" href="bugville-exam.php?e=<?= bv_exam_param($finalId) ?>">Скласти підсумковий іспит</a>
                <?php endif; ?>
            </p>
        </section>
    <?php endif; ?>

    <?php if ($ch3Done && (int) $chapter['id'] === 3): ?>
        <section class="bvh-card bvh-reveal" aria-labelledby="bvh-reveal3-h">
            <h2 id="bvh-reveal3-h">Застосунок «Свято Багвіля» випущено — і ви були в команді</h2>
            <p>Уточнили розмиту вимогу, визначили межі перевірки, знайшли дірку в покритті, зупинили стоп-поломку й чесно сказали,
                чи можна випускати. Так тестувальник працює в справжній команді: від першої вимоги до рішення про випуск.
                Нове чарівне слово: <strong lang="en">QA</strong> [кʼю-éй] — quality assurance, турбота про якість продукту на кожному кроці.</p>
            <p><?= $saveId === null ? 'Підсумковий іспит Junior і грамота — для акаунтів ' . bv_min_age() . '+: створіть акаунт, і прогрес збережеться.'
                : 'Далі — підсумковий іспит Junior: він відкривається, коли складено всі девʼять іспитів рівнів.' ?></p>
        </section>
    <?php endif; ?>

    <?php if ($ch4Done && (int) $chapter['id'] === 4): ?>
        <section class="bvh-card bvh-reveal" aria-labelledby="bvh-reveal4-h">
            <h2 id="bvh-reveal4-h">Тепер ви плануєте перевірку до того, як натиснути</h2>
            <p>Таблиця рішень, стани, пари, досвід і сценарії; ризики, шкода, оцінка часу, план і умови завершення; деталь окремо й разом,
                приймання, швидкодія і зручність. Так працює тестувальник шляху Middle: спершу думає, що й у якому порядку перевіряти.
                Нове чарівне слово: <strong lang="en">test design</strong> [тест дизáйн] — складання перевірок.</p>
        </section>
    <?php endif; ?>

    <?php if ($ch5Done && (int) $chapter['id'] === 5): ?>
        <section class="bvh-card bvh-reveal" aria-labelledby="bvh-reveal5-h">
            <h2 id="bvh-reveal5-h">Тепер ви бачите, що відбувається за екраном</h2>
            <p>Запити й відповіді, коди й ключі, заглушка; пошук у базі, тестові дані, переїзд архіву й захист чужих даних;
                роботи, сценарії, нестабільні автотести й конвеєр. Це інструменти, з якими тестувальник бачить більше, ніж показує екран.
                Нове чарівне слово: <strong lang="en">QA engineer</strong> [кʼю-éй енджинíр] — інженер якості: перевіряє не лише руками, а й інструментами.</p>
            <p><?= $saveId === null ? 'Підсумковий іспит Middle і грамота — для акаунтів ' . bv_min_age() . '+: створіть акаунт, і прогрес збережеться.'
                : 'Далі — підсумковий іспит Middle: він відкривається, коли складено всі шість іспитів рівнів 10–15.' ?></p>
        </section>
    <?php endif; ?>

    <section class="bvh-card" aria-labelledby="bvh-next-h">
        <h2 id="bvh-next-h">Далі в місті</h2>
        <ul class="bvh-soon">
            <?php foreach ($world as $ch): if ($ch['status'] === 'open') { continue; } ?>
                <li><span class="bvh-path-tag"><?= bv_h($ch['path']) ?></span> Глава <?= (int) $ch['id'] ?>. <?= bv_h($ch['title']) ?> <span class="bvh-chip is-muted">скоро</span></li>
            <?php endforeach; ?>
        </ul>
    </section>
</main>
<?php
bv_page_end(bv_parents_text() !== null);
