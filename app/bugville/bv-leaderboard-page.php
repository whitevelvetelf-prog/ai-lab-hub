<?php

declare(strict_types=1);

/**
 * Багвіль — вкладка «Рейтинг» першої сторінки (public/bugville.php?tab=rating), у стилі bugville_prototype_home.html.
 * Підключається з bugville-classic.php, коли вже відомі $pdo, $account, $saveId і готова смужка звання $barHtml.
 *
 * Перемикач «Тиждень / Місяць / За весь час» (звичайні посилання — працює без JS і з клавіатури), справжня <table>
 * з заголовками: місце, псевдонім, звання, значки (ховаються на вузькому екрані), бали, зміна місця. Топ-3 виділені.
 * Рядок «Ваше місце» (у <tfoot>, якщо гравець поза топом) і скільки балів до місця вище — без тиску й без слів
 * «програв» / «останній». Гостю — мʼякий рядок «Зареєструйтесь, щоб потрапити в рейтинг».
 * Форми (POST + CSRF, далі переадресація): псевдонім, «Показувати мене в рейтингу», скарга на псевдонім.
 * Усе виводиться лише через bv_h(): псевдонім із <script> показується як текст.
 *
 * @var PDO $pdo
 * @var ?array $account
 * @var ?int $saveId
 * @var string $barHtml
 */

require_once __DIR__ . '/bv-leaderboard.php';

$accountId = $account !== null ? (int) $account['id'] : null;
$period = (string) ($_GET['period'] ?? 'week');
$period = isset(BV_LB_PERIODS[$period]) ? $period : 'week';
$selfUrl = static fn(array $q = []): string => 'bugville-classic.php?' . http_build_query(['tab' => 'rating', 'period' => $period] + $q);

if (!bv_lb_view_rate_ok($pdo, (string) ($_SERVER['REMOTE_ADDR'] ?? ''))) {
    http_response_code(429);
    header('Retry-After: 60');
    bv_page_start('Рейтинг', ['user' => $account, 'back' => 'bugville-classic.php', 'next' => 'bugville-classic.php?tab=rating', 'body_class' => 'bv-home']);
    echo '<main class="bv-main bvh" id="bv-main"><section class="bvh-card"><h1 class="bvl-h1">Рейтинг</h1>'
        . '<p>Забагато запитів поспіль. Зачекайте хвилинку й оновіть сторінку.</p></section></main>';
    bv_page_end(false);
    exit;
}

// ---------- Форми -------------------------------------------------------------------------------------------------
$flashKey = 'bv_lb_flash';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $act = (string) ($_POST['lb_action'] ?? '');
    $flash = ['type' => 'bad', 'text' => 'Сторінка застаріла. Оновіть її й спробуйте ще раз.'];
    if (csrf_ok() && $accountId !== null) {
        if ($act === 'nick') {
            if ($saveId === null) {
                $flash = ['type' => 'bad', 'text' => bv_nick_message('not_player')];
            } else {
                $show = isset($_POST['first']) ? isset($_POST['show']) : null;
                $r = bv_nick_set($pdo, $saveId, (string) ($_POST['nickname'] ?? ''), isset($_POST['confirm_name']), $show);
                $flash = $r['ok'] ? ['type' => 'ok', 'text' => 'Псевдонім збережено: «' . $r['nickname'] . '». Він зʼявиться в таблиці після наступного оновлення.']
                    : ['type' => 'bad', 'text' => $r['message'] ?? bv_nick_message('blocked'), 'confirm' => $r['error'] === 'confirm' ? $r['nickname'] : null];
            }
        } elseif ($act === 'visibility') {
            $on = ($_POST['show'] ?? '') === '1';
            $flash = $saveId !== null && bv_nick_set_visible($pdo, $saveId, $on)
                ? ['type' => 'ok', 'text' => $on ? 'Тепер вас видно в рейтингу (після наступного оновлення).' : 'Вас більше не видно в рейтингу.']
                : ['type' => 'bad', 'text' => bv_nick_message('not_player')];
        } elseif ($act === 'report') {
            $r = bv_lb_report($pdo, $accountId, (string) ($_POST['snap'] ?? ''), (string) ($_POST['period'] ?? ''), (int) ($_POST['ref'] ?? 0),
                (string) ($_POST['reason'] ?? ''));
            $msgs = ['self' => 'На власний псевдонім поскаржитися не можна — його можна змінити нижче.',
                'duplicate' => 'Ви вже поскаржилися на цей псевдонім. Ми його перевіримо.',
                'limit' => 'Сьогодні ви вже надіслали багато скарг. Спробуйте завтра.'];
            $flash = $r['ok'] ? ['type' => 'ok', 'text' => 'Дякуємо! Скаргу надіслано, адміністратор перевірить псевдонім.']
                : ['type' => 'bad', 'text' => $msgs[$r['error']] ?? 'Не вдалося надіслати скаргу. Оновіть сторінку й спробуйте ще раз.'];
        }
    }
    $_SESSION[$flashKey] = $flash;
    header('Location: ' . $selfUrl() . ($act === 'report' ? '' : '#bvl-me'), true, 303);
    exit;
}
$flash = $_SESSION[$flashKey] ?? null;
unset($_SESSION[$flashKey]);

bv_lb_ensure_today($pdo);
$view = bv_lb_view($pdo, $period, $accountId);
$me = $view['me'];
$myRef = ($me['state'] ?? '') === 'in' && ($me['in_top'] ?? false) ? (int) $me['row']['ref'] : null;
$nickState = $saveId !== null ? bv_nick_state($pdo, $saveId) : null;
$reportRef = isset($_GET['report']) ? (int) $_GET['report'] : 0;
$reportRow = null;
foreach ($view['rows'] as $r) {
    if ($r['ref'] === $reportRef && $r['ref'] !== $myRef) {
        $reportRow = $r;
    }
}
$cap = (int) (bv_cfg('bugville_daily_xp_cap') ?? 0);

/** Клітинка «зміна місця». */
$changeCell = static function (array $c): string {
    return match ($c['type']) {
        'up' => '<span class="bvl-ch is-up"><span aria-hidden="true">▲ ' . (int) $c['n'] . '</span><span class="bv-sr">вище на ' . (int) $c['n'] . '</span></span>',
        'down' => '<span class="bvl-ch is-down"><span aria-hidden="true">▼ ' . (int) $c['n'] . '</span><span class="bv-sr">нижче на ' . (int) $c['n'] . '</span></span>',
        'new' => '<span class="bvl-ch is-new">новий</span>',
        default => '<span class="bvl-ch"><span aria-hidden="true">—</span><span class="bv-sr">без змін</span></span>',
    };
};
$posCell = static function (int $pos): string {
    return $pos <= 3 ? '<span class="bvl-medal bvl-medal--' . $pos . '">' . $pos . '</span>' : (string) $pos;
};
$gapText = static function (array $me): string {
    $pos = (int) $me['row']['pos'];

    return $pos <= 1 ? 'Ви на першому місці. Так тримати!'
        : 'До ' . ($pos - 1) . '-го місця: ще ' . (int) $me['gap'] . ' XP.';
};

bv_page_start('Рейтинг', ['user' => $account, 'back' => 'bugville-classic.php', 'next' => 'bugville-classic.php?tab=rating', 'body_class' => 'bv-home',
    'description' => 'Рейтинг гравців Багвіля: псевдоніми й бали за тиждень, місяць і весь час.']);
?>
<main class="bv-main bvh bvl" id="bv-main">
    <h1 class="bv-sr">Багвіль — рейтинг гравців</h1>
    <?= bvh_tabs('rating') ?>
    <?= $barHtml ?>

    <?php if (is_array($flash)): ?>
        <p class="bvl-msg bvl-msg--<?= $flash['type'] === 'ok' ? 'ok' : 'bad' ?>" role="<?= $flash['type'] === 'ok' ? 'status' : 'alert' ?>"><?= bv_h($flash['text']) ?></p>
    <?php endif; ?>

    <section class="bvh-card bvl-board" aria-labelledby="bvl-h">
        <div class="bvl-head">
            <h2 id="bvl-h">Рейтинг гравців</h2>
            <p class="bvl-upd">Оновлено: <?= $view['updated_at'] !== null ? '<time datetime="' . bv_h(str_replace(' ', 'T', $view['updated_at']) . 'Z') . '">'
                . bv_h(bv_lb_fmt_time($view['updated_at'])) . '</time>' : 'ще не було' ?></p>
        </div>
        <nav class="bvl-periods" aria-label="Період рейтингу">
            <?php foreach (BV_LB_PERIODS as $k => $label): ?>
                <a href="<?= bv_h('bugville-classic.php?' . http_build_query(['tab' => 'rating', 'period' => $k])) ?>"<?= $k === $period ? ' aria-current="page" class="is-on"' : '' ?>><?= bv_h($label) ?></a>
            <?php endforeach; ?>
        </nav>

        <?php if ($reportRow !== null): ?>
            <form class="bvl-report" id="bvl-report" method="post" action="<?= bv_h($selfUrl()) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="lb_action" value="report">
                <input type="hidden" name="snap" value="<?= bv_h($view['snap_date']) ?>">
                <input type="hidden" name="period" value="<?= bv_h($period) ?>">
                <input type="hidden" name="ref" value="<?= (int) $reportRow['ref'] ?>">
                <h3>Скарга на псевдонім «<span translate="no"><?= bv_h($reportRow['nickname']) ?></span>»</h3>
                <?php if ($accountId === null): ?>
                    <p>Скаргу можуть надіслати зареєстровані гравці. <a href="<?= bv_h(auth_login_url('bugville-classic.php?tab=rating')) ?>">Увійти</a></p>
                <?php else: ?>
                    <fieldset>
                        <legend>Що не так?</legend>
                        <?php foreach (BV_LB_REPORT_REASONS as $k => $label): ?>
                            <label class="bvl-radio"><input type="radio" name="reason" value="<?= bv_h($k) ?>"<?= $k === 'rude' ? ' checked' : '' ?>> <?= bv_h($label) ?></label>
                        <?php endforeach; ?>
                    </fieldset>
                    <p class="bvh-row"><button type="submit" class="bvh-play">Надіслати скаргу</button>
                        <a class="bvh-ghost" href="<?= bv_h($selfUrl()) ?>">Скасувати</a></p>
                <?php endif; ?>
            </form>
        <?php endif; ?>

        <p class="bvl-period"><?= bv_h(bv_lb_period_label($period, $view['period_start'], $view['as_of'])) ?></p>
        <?php if ($view['rows'] === []): ?>
            <p class="bvl-empty">Поки що тут порожньо. Пройдіть місію — і ваш псевдонім може зʼявитися тут після наступного оновлення.</p>
        <?php else: ?>
            <div class="bvl-wrap">
                <table class="bvl-table">
                    <caption class="bv-sr"><?= bv_h('Рейтинг: ' . BV_LB_PERIODS[$period] . '. Топ-' . bv_lb_top()) ?></caption>
                    <thead>
                    <tr>
                        <th scope="col" class="bvl-c-pos">Місце</th>
                        <th scope="col">Псевдонім</th>
                        <th scope="col" class="bvl-c-rank">Звання</th>
                        <th scope="col" class="bvl-c-badges">Значки</th>
                        <th scope="col" class="bvl-c-num">Бали</th>
                        <th scope="col" class="bvl-c-ch">Зміна</th>
                        <th scope="col" class="bvl-c-act"><span class="bv-sr">Скарга</span></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($view['rows'] as $r): $isMe = $r['ref'] === $myRef; ?>
                        <tr class="<?= trim(($r['pos'] <= 3 ? 'is-top is-top' . $r['pos'] : '') . ($isMe ? ' is-me' : '')) ?>"<?= $isMe ? ' id="bvl-me-row"' : '' ?>>
                            <td class="bvl-c-pos"><?= $posCell($r['pos']) ?></td>
                            <th scope="row" class="bvl-nick"><span translate="no"><?= bv_h($r['nickname']) ?></span><?= $isMe ? ' <span class="bvh-chip">це ви</span>' : '' ?><span class="bvl-rank-m"><?= bv_h($r['rank_title']) ?></span></th>
                            <td class="bvl-c-rank"><?= bv_h($r['rank_title']) ?></td>
                            <td class="bvl-c-badges"><?= (int) $r['badges'] ?></td>
                            <td class="bvl-c-num"><?= (int) $r['score'] ?><span class="bvl-ch-m"><?= $changeCell($r['change']) ?></span></td>
                            <td class="bvl-c-ch"><?= $changeCell($r['change']) ?></td>
                            <td class="bvl-c-act"><?php if (!$isMe): ?><a class="bvl-flag" href="<?= bv_h($selfUrl(['report' => $r['ref']]) . '#bvl-report') ?>"
                                    aria-label="<?= bv_h('Поскаржитись на псевдонім ' . $r['nickname']) ?>" title="Поскаржитись на псевдонім"><span aria-hidden="true">⚑</span></a><?php endif; ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                    <?php if (($me['state'] ?? '') === 'in' && !$me['in_top']): $r = $me['row']; ?>
                        <tfoot>
                        <tr class="is-me" id="bvl-me-row">
                            <td class="bvl-c-pos"><?= (int) $r['pos'] ?></td>
                            <th scope="row" class="bvl-nick"><span class="bvl-me-label">Ваше місце</span> <span translate="no"><?= bv_h($r['nickname']) ?></span><span class="bvl-rank-m"><?= bv_h($r['rank_title']) ?></span></th>
                            <td class="bvl-c-rank"><?= bv_h($r['rank_title']) ?></td>
                            <td class="bvl-c-badges"><?= (int) $r['badges'] ?></td>
                            <td class="bvl-c-num"><?= (int) $r['score'] ?><span class="bvl-ch-m"><?= $changeCell($r['change']) ?></span></td>
                            <td class="bvl-c-ch"><?= $changeCell($r['change']) ?></td>
                            <td class="bvl-c-act"></td>
                        </tr>
                        </tfoot>
                    <?php endif; ?>
                </table>
            </div>
        <?php endif; ?>

        <div class="bvl-mine" id="bvl-me">
            <?php if ($accountId === null): ?>
                <p class="bvl-soft">Зареєструйтесь, щоб потрапити в рейтинг. <a href="<?= bv_h(auth_login_url('bugville-classic.php?tab=rating', 'register.php')) ?>">Зареєструватися</a></p>
            <?php elseif (($me['state'] ?? '') === 'in'): ?>
                <p class="bvl-soft"><b>Ваше місце: <?= (int) $me['row']['pos'] ?>.</b> <?= bv_h($gapText($me)) ?></p>
            <?php elseif (($me['state'] ?? '') === 'not_player'): ?>
                <p class="bvl-soft">Щоб бути в рейтингу, збережіть прогрес у грі: пройдіть місію й погодьтеся на збереження в акаунті.</p>
            <?php elseif (($me['state'] ?? '') === 'no_nick'): ?>
                <p class="bvl-soft">Оберіть ігровий псевдонім нижче — і після наступного оновлення ви зʼявитеся в рейтингу.</p>
            <?php elseif (($me['state'] ?? '') === 'off'): ?>
                <p class="bvl-soft">Вас зараз не видно в рейтингу. Увімкнути можна нижче.</p>
            <?php elseif (($me['state'] ?? '') === 'paused'): ?>
                <p class="bvl-soft">Ваш рядок тимчасово не показується в рейтингу. Якщо це помилка, напишіть нам через «Контакти».</p>
            <?php else: ?>
                <p class="bvl-soft">Ви зʼявитеся тут після наступного оновлення, коли заробите бали за цей період.</p>
            <?php endif; ?>
        </div>
    </section>

    <?php if ($nickState !== null): $first = $nickState['nickname'] === null; $confirmNick = is_array($flash) ? ($flash['confirm'] ?? null) : null; ?>
        <section class="bvh-card bvl-settings" aria-labelledby="bvl-set-h">
            <h2 id="bvl-set-h"><?= $first ? 'Оберіть ігровий псевдонім' : 'Мій псевдонім у рейтингу' ?></h2>
            <?php if (!$first): ?><p>Зараз: <b class="bvl-nick-now" translate="no"><?= bv_h($nickState['nickname']) ?></b></p><?php endif; ?>
            <?php if (!$first && $nickState['next_change_at'] !== null && $confirmNick === null): ?>
                <p>Змінити псевдонім можна раз на <?= (int) (bv_cfg('bugville_nickname_change_days') ?: 30) ?> днів. Наступна зміна — з
                    <?= bv_h((new DateTimeImmutable($nickState['next_change_at'], new DateTimeZone('UTC')))->setTimezone(bv_lb_tz())->format('d.m.Y')) ?>.</p>
            <?php elseif (!$nickState['blocked']): ?>
                <form class="bvl-form" method="post" action="<?= bv_h($selfUrl()) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="lb_action" value="nick">
                    <?php if ($first): ?><input type="hidden" name="first" value="1"><?php endif; ?>
                    <label for="bvl-nick"><?= $first ? 'Псевдонім' : 'Новий псевдонім' ?></label>
                    <input id="bvl-nick" name="nickname" type="text" required minlength="<?= BV_NICK_MIN ?>" maxlength="<?= BV_NICK_MAX ?>" autocomplete="off"
                           spellcheck="false" aria-describedby="bvl-nick-hint" value="<?= bv_h($confirmNick ?? '') ?>">
                    <p class="bvl-hint" id="bvl-nick-hint"><?= bv_h(BV_NICK_HINT) ?> 3–20 символів: літери, цифри, пробіл, «_» і «-».
                        <?php if (!$first): ?>Змінювати можна раз на <?= (int) (bv_cfg('bugville_nickname_change_days') ?: 30) ?> днів.<?php endif; ?></p>
                    <?php if ($confirmNick !== null): ?>
                        <label class="bvl-check"><input type="checkbox" name="confirm_name" value="1"> Це не моє справжнє імʼя</label>
                    <?php endif; ?>
                    <?php if ($first): ?>
                        <label class="bvl-check"><input type="checkbox" name="show" value="1" checked> Показувати мене в рейтингу</label>
                        <p class="bvl-hint">У рейтингу видно лише псевдонім, бали, звання й кількість значків. Вимкнути можна тут будь-коли.</p>
                    <?php endif; ?>
                    <p><button type="submit" class="bvh-play"><?= $first ? 'Зберегти псевдонім' : 'Змінити псевдонім' ?></button></p>
                </form>
            <?php endif; ?>
            <?php if (!$first): ?>
                <form class="bvl-form bvl-vis" method="post" action="<?= bv_h($selfUrl()) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="lb_action" value="visibility">
                    <input type="hidden" name="show" value="<?= $nickState['visible'] ? '0' : '1' ?>">
                    <p><b>Показувати мене в рейтингу:</b> <?= $nickState['visible'] ? 'так' : 'ні' ?></p>
                    <p><button type="submit" class="bvh-ghost"><?= $nickState['visible'] ? 'Не показувати мене' : 'Показувати мене' ?></button></p>
                </form>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <section class="bvh-card bvl-rules" aria-labelledby="bvl-rules-h">
        <h2 id="bvl-rules-h">Як рахується рейтинг</h2>
        <ul>
            <li>Бали — це XP, зароблений у грі: за тиждень (з понеділка), за місяць або за весь час.</li>
            <li>У новій грі «30 місць» рахується кожна завершена зміна.</li>
            <?php if ($cap > 0): ?><li>За один день у рейтинг іде не більше <?= $cap ?> XP зі старої гри.</li><?php endif; ?>
            <li>Якщо балів порівну, вище той, хто набрав їх раніше.</li>
            <li>Таблиця оновлюється раз на добу, після півночі за київським часом. У таблиці — лише зареєстровані гравці.</li>
            <li>Видно лише псевдонім, бали, звання й кількість значків. Побачили образливий псевдонім — натисніть ⚑ біля нього.</li>
        </ul>
    </section>
</main>
<?php
bv_page_end(bv_parents_text() !== null);
