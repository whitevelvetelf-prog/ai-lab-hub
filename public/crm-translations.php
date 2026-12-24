<?php

declare(strict_types=1);

/**
 * AI LAB HUB — CRM: переклад сайту (лише admin, роль перевіряється за БД).
 *
 *   1. Стан: активний і запасний провайдер (DeepL Free / Google), ключі (маска — останні 4 символи), використано / ліміт
 *      символів за місяць, попередження на 80 % і 100 %, пауза після збоїв, остання помилка, кнопка «Вимкнути переклад».
 *   2. Мови: лише увімкнені в config/translation.php (uk + en) — заповненість у %, черга, dry-run. Вмикання інших мов і
 *      «поставити все в чергу» приховано (довідник languages лишається для майбутнього).
 *   3. «Розібрати чергу зараз» — невеликою порцією (на хостингу, якщо cron ще не налаштовано).
 *   4. Глосарій (translation_glossary): терміни, що не перекладаються або мають фіксований переклад. Без видалення —
 *      лише вимкнення.
 *   5. Останні помилки API і рядки черги, що не перекладаються (з кнопкою «спробувати ще раз»).
 * POST — лише з CSRF, PRG (303 на цю ж сторінку з повідомленням у сесії).
 */

require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/translate-worker.php';
require_once __DIR__ . '/../app/blog.php';

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/database.php';

$uid = auth_user_id();
$roleSt = $pdo->prepare('SELECT role FROM users WHERE id = :u');
$roleSt->execute([':u' => (int) $uid]);
if ($uid === null || $roleSt->fetchColumn() !== 'admin') {
    header('Location: account.php');
    exit;
}
header('X-Robots-Tag: noindex, nofollow');

if (empty($_SESSION['tr_admin_csrf']) || !is_string($_SESSION['tr_admin_csrf'])) {
    $_SESSION['tr_admin_csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['tr_admin_csrf'];
$ready = true;
try {
    $pdo->query('SELECT 1 FROM languages LIMIT 1');
    $pdo->query('SELECT 1 FROM translation_queue LIMIT 1');
} catch (Throwable $e) {
    $ready = false;
}
$src = translation_source_lang();
$cfg = tr_settings();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $ready) {
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, (string) $_POST['csrf'])) {
        http_response_code(400);
        exit('CSRF');
    }
    $action = (string) ($_POST['action'] ?? '');
    $lang = (string) ($_POST['lang'] ?? '');
    $known = isset(tr_languages()[$lang]);
    $flash = ['ok' => false, 'msg' => 'Невідома дія.'];
    $enabledCodes = tr_enabled_codes();
    if ($action === 'tr_off' || $action === 'tr_on') {
        if (!tr_control_ready()) {
            $flash = ['ok' => false, 'msg' => 'Спершу застосуйте міграцію database/migration-2026-12-24-translation-providers.sql.'];
        } else {
            tr_set_switched_off($action === 'tr_off');
            if ($action === 'tr_on') {
                foreach (['deepl', 'google', 'gemini'] as $pn) {
                    tr_state_save($pn, ['paused_until' => null, 'fail_count' => 0]);
                }
            }
            $flash = ['ok' => true, 'msg' => $action === 'tr_off'
                ? 'Машинний переклад вимкнено: нові тексти не перекладаються, сайт показує готові переклади або оригінал.'
                : 'Машинний переклад увімкнено (паузи після збоїв скинуто).'];
        }
    } elseif (in_array($action, ['toggle', 'fill', 'bv_redo'], true) && !in_array($lang, $enabledCodes, true)) {
        $flash = ['ok' => false, 'msg' => 'Сайт працює лише мовами ' . implode(', ', $enabledCodes) . ' (enabled_languages у config/translation.php).'];
    } elseif ($action === 'fill' && empty($cfg['bulk_fill'])) {
        $flash = ['ok' => false, 'msg' => 'Фонове масове наповнення вимкнене: каталог перекладається пакетами вручну (tools/translate-export.php → tools/translate-import.php).'];
    } elseif ($action === 'toggle' && $known && $lang !== $src) {
        $on = (int) ($_POST['on'] ?? 0) === 1 ? 1 : 0;
        $pdo->prepare('UPDATE languages SET is_enabled = :on WHERE code = :c')->execute([':on' => $on, ':c' => $lang]);
        $flash = ['ok' => true, 'msg' => ($on ? 'Увімкнено' : 'Вимкнено') . ' мову ' . $lang . '.'
            . ($on ? ' Поки перекладу нема, відвідувачі бачать англійську версію; щоб наповнити мову одразу — «Поставити все в чергу».' : '')];
    } elseif ($action === 'sort' && $known) {
        $ord = (int) ($_POST['sort_order'] ?? 0);
        if ($ord < 0 || $ord > 9999) {
            $flash = ['ok' => false, 'msg' => 'Порядок — ціле число від 0 до 9999.'];
        } else {
            $pdo->prepare('UPDATE languages SET sort_order = :o WHERE code = :c')->execute([':o' => $ord, ':c' => $lang]);
            $flash = ['ok' => true, 'msg' => 'Порядок мови ' . $lang . ': ' . $ord . '. Менше число — вище в перемикачі.'];
        }
    } elseif (($action === 'dry' || $action === 'fill') && $known && $lang !== $src) {
        @set_time_limit(120);
        $res = tr_fill_language($lang, $action === 'dry');
        if (isset($res['error'])) {
            $flash = ['ok' => false, 'msg' => 'Не поставлено в чергу: ' . $res['error'] . '.'];
        } else {
            $parts = [];
            foreach ($res['sections'] as $sec => $s) {
                if ($s['items'] > 0) {
                    $parts[] = $sec . ': ' . $s['items'] . ' (' . number_format($s['chars'], 0, ',', ' ') . ' симв.)';
                }
            }
            $flash = ['ok' => true, 'msg' => ($action === 'dry' ? 'Dry-run ' : 'У черзі — ') . $lang . ': ' . $res['items'] . ' текстів без перекладу, '
                . number_format($res['chars'], 0, ',', ' ') . ' символів.' . ($parts !== [] ? ' ' . implode('; ', $parts) . '.' : '')];
        }
    } elseif ($action === 'bv_redo' && $known && $lang !== $src) {
        @set_time_limit(120);
        $n = tr_requeue_bugville($lang);
        $flash = ['ok' => true, 'msg' => 'Багвіль мовою ' . $lang . ': ' . $n . ' автоматичних перекладів поставлено на перепереклад (ручні не змінюються). '
            . 'Поки черга не дійде, гравці бачать старий переклад.'];
    } elseif ($action === 'process') {
        @set_time_limit(150);
        $s = tr_queue_process(['max_chars' => min(40000, (int) $cfg['run_max_chars']), 'limit_rows' => 400]);
        $flash = ['ok' => $s['failed'] === 0, 'msg' => sprintf('Черга: перекладено %d, помилок %d, відкладено %d, символів %d%s.',
            $s['done'], $s['failed'], $s['skipped_budget'], $s['chars'], $s['stopped'] ? ' (зупинка: ' . $s['stopped'] . ')' : '')];
    } elseif ($action === 'retry') {
        $n = $pdo->exec("UPDATE translation_queue SET status = 'pending', attempts = 0 WHERE status = 'failed'");
        $flash = ['ok' => true, 'msg' => 'Повернуто в чергу: ' . (int) $n . '.'];
    } elseif ($action === 'gl_add') {
        $term = trim((string) ($_POST['term'] ?? ''));
        $gl = trim((string) ($_POST['gl_lang'] ?? '*'));
        $tr = trim((string) ($_POST['translation'] ?? ''));
        $note = trim((string) ($_POST['note'] ?? ''));
        if ($term === '' || mb_strlen($term) > 150 || ($gl !== '*' && !isset(tr_languages()[$gl])) || mb_strlen($tr) > 150) {
            $flash = ['ok' => false, 'msg' => 'Термін (до 150 символів) і мова — обов\'язкові.'];
        } else {
            $pdo->prepare('INSERT INTO translation_glossary (term, lang, translation, note, is_active) VALUES (:t, :l, :tr, :n, 1)
                           ON DUPLICATE KEY UPDATE translation = VALUES(translation), note = VALUES(note), is_active = 1')
                ->execute([':t' => $term, ':l' => $gl, ':tr' => $tr !== '' ? $tr : null, ':n' => $note !== '' ? mb_substr($note, 0, 255) : null]);
            $flash = ['ok' => true, 'msg' => 'Глосарій: «' . $term . '» збережено. Діє для нових перекладів.'];
        }
    } elseif ($action === 'gl_toggle') {
        $pdo->prepare('UPDATE translation_glossary SET is_active = 1 - is_active WHERE id = :id')->execute([':id' => (int) ($_POST['id'] ?? 0)]);
        $flash = ['ok' => true, 'msg' => 'Глосарій оновлено.'];
    }
    $_SESSION['tr_admin_flash'] = $flash;
    header('Location: crm-translations.php', true, 303);
    exit;
}
$flash = $_SESSION['tr_admin_flash'] ?? null;
unset($_SESSION['tr_admin_flash']);

// ---- Дані для звіту
$langs = array_intersect_key(tr_languages(true), array_flip(tr_enabled_codes()));
$status = tr_status_summary();
$queue = [];
$usage = ['today' => [], 'month' => [], 'all' => []];
$cover = [];
$errors = [];
$failed = [];
$glossary = [];
if ($ready) {
    foreach ($pdo->query("SELECT lang, status, COUNT(*) FROM translation_queue GROUP BY lang, status")->fetchAll(PDO::FETCH_NUM) as [$l, $s, $n]) {
        $queue[$l][$s] = (int) $n;
    }
    foreach (['today' => gmdate('Y-m-d 00:00:00'), 'month' => gmdate('Y-m-01 00:00:00'), 'all' => '1970-01-01 00:00:00'] as $k => $since) {
        $st = $pdo->prepare('SELECT provider, COUNT(*), SUM(chars), SUM(input_tokens), SUM(output_tokens), SUM(1 - ok)
                               FROM translation_usage_log WHERE created_at >= :d GROUP BY provider');
        $st->execute([':d' => $since]);
        foreach ($st->fetchAll(PDO::FETCH_NUM) as $r) {
            $usage[$k][$r[0]] = ['calls' => (int) $r[1], 'chars' => (int) $r[2], 'in' => (int) $r[3], 'out' => (int) $r[4], 'err' => (int) $r[5]];
        }
    }
    $errors = $pdo->query('SELECT created_at, provider, lang, texts, error FROM translation_usage_log WHERE ok = 0 OR error IS NOT NULL ORDER BY id DESC LIMIT 15')->fetchAll(PDO::FETCH_ASSOC);
    $failed = $pdo->query("SELECT tbl, item_key, lang, attempts, last_error, updated_at FROM translation_queue WHERE status = 'failed' ORDER BY updated_at DESC LIMIT 15")->fetchAll(PDO::FETCH_ASSOC);
    $glossary = $pdo->query('SELECT id, term, lang, translation, note, is_active FROM translation_glossary ORDER BY is_active DESC, term')->fetchAll(PDO::FETCH_ASSOC);

    // Заповненість ≈ готові рядки перекладу / усі тексти сайту (знаменник — за мовою оригіналу).
    $q1 = static fn(string $sql): int => (int) $pdo->query($sql)->fetchColumn();
    $base = [
        'ui' => count(array_filter($GLOBALS['TRANSLATIONS'] ?? [], static fn($t): bool => is_string($t) && trim($t) !== '')),
        'prod' => $q1("SELECT COALESCE(SUM((COALESCE(short_description, '') <> '') + (COALESCE(full_description, '') <> '') + (COALESCE(main_features, '') <> '') + (COALESCE(target_audience, '') <> '')), 0)
                       FROM products WHERE status = 'published' AND is_archived = 0"),
        'plan' => $q1("SELECT COALESCE(SUM((pp.plan_name <> '') + (COALESCE(pp.description, '') <> '')), 0) FROM pricing_plans pp JOIN products p ON p.id = pp.product_id
                       WHERE p.status = 'published' AND p.is_archived = 0"),
        'cat' => $q1('SELECT COUNT(DISTINCT name) FROM (SELECT name FROM categories UNION ALL SELECT name FROM subcategories) x'),
        'blog' => count(BLOG_ARTICLES),
    ];
    try {
        $base['mp'] = $q1("SELECT COUNT(*) FROM mp_listings WHERE status = 'published'");
        $base['bv'] = $q1("SELECT COUNT(*) FROM bv_translations WHERE lang = 'en'");
    } catch (Throwable $e) {
        $base['mp'] = $base['bv'] = 0;
    }
    $have = [];
    $count = static function (string $sql) use ($pdo, &$have): void {
        try {
            foreach ($pdo->query($sql)->fetchAll(PDO::FETCH_NUM) as [$l, $n]) {
                $have[(string) $l] = ($have[(string) $l] ?? 0) + (int) $n;
            }
        } catch (Throwable $e) {
        }
    };
    $count("SELECT lang, COUNT(*) FROM ui_translations WHERE translated_text <> '' AND key_name NOT LIKE 'tx\\_%' AND key_name NOT LIKE 'mp\\_platform\\_%' GROUP BY lang");
    $count("SELECT lang, COUNT(*) FROM product_translations WHERE translated_text <> '' GROUP BY lang");
    $count("SELECT lang, COUNT(*) FROM pricing_plan_translations WHERE translated_text <> '' GROUP BY lang");
    $count('SELECT lang, COUNT(*) FROM mp_listing_translations GROUP BY lang');
    $count('SELECT lang, COUNT(*) FROM blog_translations GROUP BY lang');
    $count('SELECT lang, COUNT(*) FROM bv_translations GROUP BY lang');
    foreach ($langs as $code => $l) {
        if ($code === $src) {
            continue;
        }
        $den = $base['ui'] + $base['prod'] + $base['plan'] + $base['mp'] + $base['bv'] + ($code === 'en' ? 0 : $base['cat'] + $base['blog']);
        // EN: статті блогу й назви категорій — окремими файлами / колонкою name_en, у знаменник не входять.
        $num = $have[$code] ?? 0;
        $cover[$code] = $den > 0 ? min(100, (int) floor($num / $den * 100)) : 0;
    }
}
$charsToday = array_sum(array_column($usage['today'], 'chars'));
$pending = array_sum(array_map(static fn(array $q): int => $q['pending'] ?? 0, $queue));
$failedN = array_sum(array_map(static fn(array $q): int => $q['failed'] ?? 0, $queue));
$e = static fn(mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES);
$fmt = static fn(int|float $n): string => number_format((float) $n, 0, ',', ' ');
?>
<!DOCTYPE html>
<html lang="uk">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>AI LAB HUB — Переклад сайту (CRM)</title>
    <link rel="stylesheet" href="<?= '/assets/css/admin-report.css?v=' . (int) @filemtime(__DIR__ . '/assets/css/admin-report.css') ?>">
    <style>
        .tr-btn { padding: 6px 14px; border-radius: 999px; border: 0; background: var(--accent); color: #ffffff; font: inherit; font-size: .85rem; font-weight: 600; cursor: pointer; }
        .tr-btn--ghost { background: transparent; border: 1px solid rgba(255, 255, 255, .35); }
        .tr-inline { display: inline; margin: 0; }
        .tr-sort { display: inline-flex; gap: 4px; align-items: center; }
        .tr-sort input { width: 64px; padding: 4px 6px; }
        .tr-flash { margin: 0 0 16px; padding: 10px 14px; border-radius: 10px; }
        .tr-flash--ok { background: rgba(52, 211, 153, .15); border: 1px solid rgba(52, 211, 153, .5); }
        .tr-flash--warn { background: rgba(251, 191, 36, .15); border: 1px solid rgba(251, 191, 36, .55); }
        .tr-btn--danger { background: #b91c1c; }
        .tr-flash--error { background: rgba(248, 113, 113, .15); border: 1px solid rgba(248, 113, 113, .55); }
        .tr-bar { display: inline-block; width: 90px; height: 8px; border-radius: 4px; background: rgba(255, 255, 255, .12); vertical-align: middle; overflow: hidden; }
        .tr-bar > i { display: block; height: 100%; background: linear-gradient(90deg, #2116ad, #5b8cff); }
        .tr-off td { opacity: .6; }
        .tr-form { display: flex; flex-wrap: wrap; gap: 8px; align-items: flex-end; margin: 10px 0 0; }
        .tr-form input, .tr-form select { padding: 7px 10px; border-radius: 10px; border: 1px solid rgba(255, 255, 255, .25); background: #11163f; color: #fff; font: inherit; font-size: .9rem; }
        .tr-filter { margin: 0 0 8px; padding: 7px 10px; border-radius: 10px; border: 1px solid rgba(255, 255, 255, .25); background: #11163f; color: #fff; font: inherit; width: min(320px, 100%); }
        .tr-muted { color: var(--text-muted); font-size: .85rem; }
    </style>
    <?php include __DIR__ . '/../app/header.php'; ?>
</head>
<body>
<?php require_once __DIR__ . '/../app/lang-switch.php'; lang_switch_bar(); ?>
<main class="rep">
    <a class="rep__back" href="account.php#acc-crm">← Кабінет</a>
    <h1 class="rep__title">Переклад сайту</h1>
    <p class="rep__sub">Основний провайдер — <b><?= $e($status['provider']) ?></b>, запасний — <b><?= $e($status['fallback']) ?></b> (config/translation.php). Мови сайту: <?= $e(implode(', ', $status['languages'])) ?>. Відвідувач ніколи не чекає на API: чого ще нема — показується мовою оригіналу з позначкою і стає в чергу; чергу розбирає cron кожні 5 хв. Кожен провайдер — лише в межах місячного ліміту символів; вичерпано → оригінал, без платного продовження.</p>

    <?php if (is_array($flash)): ?>
    <div class="tr-flash <?= !empty($flash['ok']) ? 'tr-flash--ok' : 'tr-flash--error' ?>" role="status"><?= $e($flash['msg'] ?? '') ?></div>
    <?php endif; ?>

    <?php if (!$ready): ?>
    <div class="tr-flash tr-flash--error">Таблиць перекладу ще нема — застосуйте database/migration-2026-12-13-translation-engine.sql у phpMyAdmin.</div>
    <?php else: ?>

    <?php if (!$status['ready']): ?>
    <div class="tr-flash tr-flash--error">Таблиць лічильника ще нема — застосуйте database/migration-2026-12-24-translation-providers.sql. До того машинний переклад не запускається (сайт показує оригінал).</div>
    <?php endif; ?>
    <?php if ($status['off']): ?>
    <div class="tr-flash tr-flash--error">Машинний переклад ВИМКНЕНО кнопкою. Нові тексти не перекладаються; сайт показує готові переклади або оригінал.</div>
    <?php elseif ($status['paused_until'] !== null): ?>
    <div class="tr-flash tr-flash--error">Переклад на паузі до <?= $e($status['paused_until']) ?> UTC після збоїв поспіль<?= $status['last_error'] ? ' (' . $e($status['last_error']) . ')' : '' ?>.</div>
    <?php endif; ?>
    <?php foreach ($status['providers'] as $pn => $ps): if (!in_array($pn, $status['chain'], true) || $ps['limit'] <= 0) { continue; } ?>
        <?php if ($ps['pct'] >= 100): ?>
    <div class="tr-flash tr-flash--error" role="alert"><?= $e($pn) ?>: місячний ліміт вичерпано (<?= $fmt($ps['used']) ?> / <?= $fmt($ps['limit']) ?> символів). Нові переклади цим провайдером не запускаються до 1-го числа.</div>
        <?php elseif ($ps['pct'] >= $status['warn_percent']): ?>
    <div class="tr-flash tr-flash--warn" role="alert"><?= $e($pn) ?>: використано <?= (int) $ps['pct'] ?> % місячного ліміту (<?= $fmt($ps['used']) ?> / <?= $fmt($ps['limit']) ?> символів).</div>
        <?php endif; ?>
    <?php endforeach; ?>

    <h2 class="rep__h2">Провайдери · <?= $e($status['month']) ?></h2>
    <div class="rep-table-wrap">
        <table class="rep-table">
            <thead><tr><th>Провайдер</th><th>Роль</th><th>Ключ</th><th>Використано / ліміт за місяць</th><th>Стан</th><th>Остання помилка</th></tr></thead>
            <tbody>
            <?php foreach ($status['providers'] as $pn => $ps): if ($ps['role'] === '—' && !$ps['configured']) { continue; } ?>
            <tr>
                <td><?= $e($pn) ?></td>
                <td><?= $e($ps['role']) ?></td>
                <td><?= $e($ps['key_mask']) ?></td>
                <td><span class="tr-bar"><i style="width: <?= min(100, (int) $ps['pct']) ?>%<?= $ps['pct'] >= 100 ? '; background: #f87171' : ($ps['pct'] >= $status['warn_percent'] ? '; background: #fbbf24' : '') ?>"></i></span>
                    <?= $fmt($ps['used']) ?> / <?= $fmt($ps['limit']) ?> (<?= (int) $ps['pct'] ?> %)</td>
                <td><?= $ps['paused_until'] !== null ? 'пауза до ' . $e($ps['paused_until']) : (!$ps['configured'] ? 'нема ключа' : 'готовий') ?><?= $ps['last_ok_at'] ? '<br><span class="tr-muted">успіх: ' . $e($ps['last_ok_at']) . '</span>' : '' ?></td>
                <td class="tr-muted"><?= $ps['last_error'] ? $e($ps['last_error']) . ' · ' . $e($ps['last_error_at']) : '—' ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <p style="margin-top: 12px;">
        <form method="post" class="tr-inline"><input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="action" value="<?= $status['off'] ? 'tr_on' : 'tr_off' ?>">
            <button class="tr-btn<?= $status['off'] ? '' : ' tr-btn--danger' ?>" type="submit"><?= $status['off'] ? 'Увімкнути переклад' : 'Вимкнути переклад' ?></button></form>
    </p>

    <div class="rep-cards">
        <div class="rep-card"><p class="rep-card__label">Мови сайту</p><p class="rep-card__value"><?= $e(implode(' + ', $status['languages'])) ?></p></div>
        <div class="rep-card"><p class="rep-card__label">У черзі</p><p class="rep-card__value"><?= $fmt($pending) ?></p></div>
        <div class="rep-card"><p class="rep-card__label">Не перекладаються</p><p class="rep-card__value"><?= $fmt($failedN) ?></p></div>
        <div class="rep-card"><p class="rep-card__label">Символів сьогодні (ліміт)</p><p class="rep-card__value"><?= $fmt($charsToday) ?> <span class="tr-muted">/ <?= $fmt((int) $cfg['daily_max_chars']) ?></span></p></div>
    </div>
    <?php foreach (['today' => 'Сьогодні', 'month' => 'Цей місяць', 'all' => 'За весь час'] as $k => $label): if ($usage[$k] === []) { continue; } ?>
    <p class="tr-muted"><?= $label ?>: <?php foreach ($usage[$k] as $p => $u): ?><?= $e($p) ?> — <?= $fmt($u['calls']) ?> запитів, <?= $fmt($u['chars']) ?> симв., <?= $fmt($u['in']) ?> / <?= $fmt($u['out']) ?> токенів, помилок <?= $u['err'] ?>; <?php endforeach; ?></p>
    <?php endforeach; ?>
    <p style="margin-top: 12px;">
        <form method="post" class="tr-inline"><input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="action" value="process">
            <button class="tr-btn" type="submit">Розібрати чергу зараз (до 40 000 символів)</button></form>
        <?php if ($failedN > 0): ?>
        <form method="post" class="tr-inline"><input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="action" value="retry">
            <button class="tr-btn tr-btn--ghost" type="submit">Повернути «не перекладаються» в чергу</button></form>
        <?php endif; ?>
    </p>

    <h2 class="rep__h2">Мови</h2>
    <p class="rep__sub">Сайт працює лише мовами з enabled_languages (config/translation.php). Заповненість — приблизна: готові переклади / усі тексти сайту. Dry-run рахує, скільки текстів і символів ще без перекладу, без запитів до API. Наявний каталог перекладається пакетами вручну: tools/translate-export.php → tools/translate-import.php.</p>
    <div class="rep-table-wrap">
        <table class="rep-table" id="trLangs">
            <thead><tr><th>Мова</th><th>Код</th><th>Напрям</th><th>Порядок</th><th>Заповненість</th><th class="num">Черга</th><th>Стан</th><th>Дії</th></tr></thead>
            <tbody>
            <?php foreach ($langs as $code => $l): $isSrc = $code === $src; ?>
            <tr data-q="<?= $e(mb_strtolower($l['name_native'] . ' ' . $l['name_en'] . ' ' . $code)) ?>">
                <td><?= $e($l['name_native']) ?> <span class="tr-muted"><?= $e($l['name_en']) ?></span></td>
                <td><?= $e($code) ?></td>
                <td><?= $e($l['dir']) ?></td>
                <td><?= (int) $l['sort_order'] ?></td>
                <td><?php if ($isSrc): ?>оригінал<?php else: ?><span class="tr-bar"><i style="width: <?= (int) ($cover[$code] ?? 0) ?>%"></i></span> ≈<?= (int) ($cover[$code] ?? 0) ?>%<?php endif; ?></td>
                <td class="num"><?= $fmt($queue[$code]['pending'] ?? 0) ?><?php if (!empty($queue[$code]['failed'])): ?> <span class="tr-muted">(+<?= (int) $queue[$code]['failed'] ?> помилок)</span><?php endif; ?></td>
                <td><?= $isSrc ? 'оригінал' : 'увімкнена' ?></td>
                <td>
                    <?php if (!$isSrc): ?>
                    <form method="post" class="tr-inline"><input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="action" value="dry"><input type="hidden" name="lang" value="<?= $e($code) ?>">
                        <button class="tr-btn tr-btn--ghost" type="submit">Dry-run</button></form>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <h2 class="rep__h2">Глосарій</h2>
    <p class="rep__sub">Терміни, які провайдер не перекладає (порожній переклад) або перекладає завжди однаково. Мова «*» — для всіх мов. Назви продуктів у картках не перекладаються й без глосарію.</p>
    <div class="rep-table-wrap">
        <table class="rep-table">
            <thead><tr><th>Термін</th><th>Мова</th><th>Переклад</th><th>Примітка</th><th>Стан</th></tr></thead>
            <tbody>
            <?php foreach ($glossary as $g): ?>
            <tr class="<?= (int) $g['is_active'] === 1 ? '' : 'tr-off' ?>">
                <td><?= $e($g['term']) ?></td><td><?= $e($g['lang']) ?></td>
                <td><?= $g['translation'] !== null && $g['translation'] !== '' ? $e($g['translation']) : '<span class="tr-muted">не перекладати</span>' ?></td>
                <td class="tr-muted"><?= $e($g['note'] ?? '') ?></td>
                <td><form method="post" class="tr-inline"><input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="action" value="gl_toggle"><input type="hidden" name="id" value="<?= (int) $g['id'] ?>">
                    <button class="tr-btn tr-btn--ghost" type="submit"><?= (int) $g['is_active'] === 1 ? 'Вимкнути' : 'Увімкнути' ?></button></form></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <form method="post" class="tr-form">
        <input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="action" value="gl_add">
        <input name="term" maxlength="150" placeholder="Термін (оригінал)" required>
        <select name="gl_lang"><option value="*">усі мови (*)</option><?php foreach ($langs as $code => $l): if ($code === $src) { continue; } ?><option value="<?= $e($code) ?>"><?= $e($code . ' — ' . $l['name_native']) ?></option><?php endforeach; ?></select>
        <input name="translation" maxlength="150" placeholder="Переклад (порожньо — не перекладати)">
        <input name="note" maxlength="255" placeholder="Примітка">
        <button class="tr-btn" type="submit">Зберегти</button>
    </form>

    <h2 class="rep__h2">Останні помилки</h2>
    <div class="rep-table-wrap">
        <table class="rep-table">
            <thead><tr><th>Час (UTC)</th><th>Рушій</th><th>Мова</th><th class="num">Текстів</th><th>Помилка</th></tr></thead>
            <tbody>
            <?php if ($errors === []): ?><tr><td class="rep-empty" colspan="5">Немає.</td></tr><?php endif; ?>
            <?php foreach ($errors as $r): ?>
            <tr><td><?= $e($r['created_at']) ?></td><td><?= $e($r['provider']) ?></td><td><?= $e($r['lang']) ?></td><td class="num"><?= (int) $r['texts'] ?></td><td><?= $e($r['error']) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($failed !== []): ?>
    <h2 class="rep__h2">Не перекладаються (після <?= (int) $cfg['max_attempts'] ?> спроб)</h2>
    <div class="rep-table-wrap">
        <table class="rep-table">
            <thead><tr><th>Таблиця</th><th>Ключ</th><th>Мова</th><th class="num">Спроб</th><th>Помилка</th></tr></thead>
            <tbody>
            <?php foreach ($failed as $r): ?>
            <tr><td><?= $e($r['tbl']) ?></td><td><?= $e($r['item_key']) ?></td><td><?= $e($r['lang']) ?></td><td class="num"><?= (int) $r['attempts'] ?></td><td><?= $e($r['last_error']) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
    <?php endif; ?>
</main>
<script>
    (function () {
        var f = document.getElementById('trFilter');
        if (!f) { return; }
        f.addEventListener('input', function () {
            var q = f.value.trim().toLowerCase();
            document.querySelectorAll('#trLangs tbody tr').forEach(function (tr) {
                tr.hidden = q !== '' && tr.getAttribute('data-q').indexOf(q) === -1;
            });
        });
    })();
</script>
</body>
</html>
