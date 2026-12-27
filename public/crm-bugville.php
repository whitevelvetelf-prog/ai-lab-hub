<?php

declare(strict_types=1);

/**
 * AI LAB HUB — CRM гри «Багвіль» (крок 5 плану; MAIN_TASK, розділ 12). Лише admin (роль за БД); зміни — POST + CSRF;
 * без видалення (статус «off»).
 *   ?view=missions (типово) — місії Етапу 1: режим, генератор, активні варіанти, попередження («менше 6», «немає генератора»,
 *                              «варіанти перевіряють різне»).
 *   ?view=mission&m=ID       — варіанти пулу (додавання / редагування), перегляд будь-якого варіанта чи seed очима гравця
 *                              з панеллю «відповідь і розбір», «Згенерувати 5 прикладів».
 *   ?view=exams              — пул кожного іспиту: завдання, вага, статус, лічильник «пул / потрібно» (іспит вмикається сам,
 *                              коли пул ≥ 3 × завдань).
 *   ?view=workshop           — каталог Майстерні (перегляд): предмет, вид, ціна, статус, скільки разів куплено.
 *   ?view=words              — Книга чарівних слів: слова з bv_words, статус, скільки гравців вивчили (перегляд).
 *   ?view=leaderboard        — рейтинг (міграція № 42): скарги на псевдоніми, підозрілі (flagged), приховані й заблоковані
 *                              гравці; дії — скинути псевдонім на «Гравець№…», приховати / показати, заблокувати / розблокувати,
 *                              зняти позначку «підозрілий», відхилити скаргу. Кожна дія пишеться в bv_admin_log.
 * Звання, значки й майстерня зʼявляться тут разом із їхніми таблицями.
 */

require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/csrf.php';
require_once __DIR__ . '/../app/bugville/bv-missions.php';
require_once __DIR__ . '/../app/bugville/bv-crm.php';
require_once __DIR__ . '/../app/bugville/bv-words.php';
require_once __DIR__ . '/../app/bugville/bv-workshop.php';
require_once __DIR__ . '/../app/bugville/bv-leaderboard.php';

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
header('Cache-Control: no-store');
bv_load_missions($pdo);

$e = static fn(mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$view = (string) ($_GET['view'] ?? 'missions');
$all = bv_world_missions();
$errors = [];
$form = null;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    if (!csrf_ok()) {
        $errors[] = 'Сторінка застаріла. Оновіть її й спробуйте ще раз.';
    } elseif ($action === 'save_variant') {
        $m = (int) ($_POST['m'] ?? 0);
        $vid = (int) ($_POST['id'] ?? 0);
        if (!isset($all[$m])) {
            $errors[] = 'Невідома місія.';
        } else {
            [$errors, $clean] = bv_crm_check_variant($_POST);
            if ($errors === []) {
                $saved = bv_crm_save_variant($pdo, $vid, $m, $clean);
                $_SESSION['bv_crm_flash'] = 'Варіант №' . $saved . ' збережено.';
                header('Location: crm-bugville.php?view=mission&m=' . $m . '&preview=' . $saved);
                exit;
            }
        }
        $view = 'mission';
        $_GET['m'] = (string) $m;
        $form = $_POST;
    } elseif ($action === 'save_item') {
        $errors = bv_crm_save_exam_item($pdo, (int) ($_POST['id'] ?? 0), $_POST);
        if ($errors === []) {
            $_SESSION['bv_crm_flash'] = 'Завдання іспиту збережено.';
            header('Location: crm-bugville.php?view=exams');
            exit;
        }
        $view = 'exams';
    } elseif ($action === 'save_ranks') {
        $errors = bv_crm_save_ranks($pdo, (array) ($_POST['rank'] ?? []));
        if ($errors === []) {
            $_SESSION['bv_crm_flash'] = 'Звання збережено.';
            header('Location: crm-bugville.php?view=progress');
            exit;
        }
        $view = 'progress';
    } elseif ($action === 'save_badge') {
        $errors = bv_crm_save_badge($pdo, (string) ($_POST['key'] ?? ''), $_POST);
        if ($errors === []) {
            $_SESSION['bv_crm_flash'] = 'Значок збережено.';
            header('Location: crm-bugville.php?view=progress');
            exit;
        }
        $view = 'progress';
    } elseif ($action === 'lb_admin') {
        $act = (string) ($_POST['act'] ?? '');
        $rid = (int) ($_POST['report'] ?? 0);
        try {
            $r = bv_lb_admin_action($pdo, (int) $uid, $act, (int) ($_POST['user'] ?? 0), $rid > 0 ? $rid : null);
        } catch (Throwable $ex) {
            error_log('[bugville] lb admin: ' . get_class($ex));
            $r = ['ok' => false, 'error' => 'db'];
        }
        if ($r['ok']) {
            $labels = ['nick_reset' => 'Псевдонім скинуто' . (isset($r['nickname']) ? ' на «' . $r['nickname'] . '»' : ''), 'hide' => 'Гравця приховано з рейтингу',
                'unhide' => 'Гравця знову показано', 'block' => 'Гравця заблоковано в рейтингу', 'unblock' => 'Гравця розблоковано',
                'unflag' => 'Позначку «підозрілий» знято', 'report_dismiss' => 'Скаргу відхилено'];
            $_SESSION['bv_crm_flash'] = ($labels[$act] ?? 'Готово') . '. Дію записано в журнал.';
            header('Location: crm-bugville.php?view=leaderboard');
            exit;
        }
        $errors[] = 'Не вдалося виконати дію (' . $r['error'] . ').';
        $view = 'leaderboard';
    } else {
        $errors[] = 'Невідома дія.';
    }
}
$flash = (string) ($_SESSION['bv_crm_flash'] ?? '');
unset($_SESSION['bv_crm_flash']);

/** Сцена очима гравця (без позначки правильної відповіді). */
$scene = static function (array $p) use ($e): string {
    $h = '<p>' . $e($p['text'] ?? '') . '</p>';
    if (!empty($p['items'])) {
        $h .= '<ul>' . implode('', array_map(static fn($i) => '<li>' . $e($i['text'] ?? '') . '</li>', (array) $p['items'])) . '</ul>';
    }
    $h .= '<p><strong>' . $e($p['question'] ?? '') . '</strong></p>';
    if (!empty($p['options'])) {
        $h .= '<ol>' . implode('', array_map(static fn($o) => '<li>' . $e($o['text'] ?? '') . ' <code>' . $e($o['id'] ?? '') . '</code></li>', (array) $p['options'])) . '</ol>';
    }
    if (($p['input'] ?? '') === 'number') {
        $h .= '<p><em>Поле для числа</em></p>';
    }

    return $h;
};
$adminPanel = static function (array $pv) use ($e): string {
    return '<div class="bvc-answer"><p><strong>Відповідь:</strong> ' . $e(implode(' · ', $pv['correct_text']) ?: json_encode($pv['answer'], JSON_UNESCAPED_UNICODE))
        . '</p><p><strong>Розбір:</strong> ' . $e($pv['explain']) . '</p>'
        . ($pv['hint'] !== '' ? '<p><strong>Підказка:</strong> ' . $e($pv['hint']) . '</p>' : '')
        . '<p class="rep__note">Ключ варіанта: ' . $e($pv['key']) . ($pv['seed'] !== null ? ' · seed ' . $e($pv['seed']) : '') . '</p></div>';
};
$tabs = ['missions' => 'Місії', 'exams' => 'Іспити', 'progress' => 'Звання й значки', 'words' => 'Слова', 'workshop' => 'Майстерня', 'leaderboard' => 'Рейтинг'];
/** Кнопка дії адміна над гравцем рейтингу (POST + CSRF). */
$lbBtn = static function (string $act, int $user, string $label, int $report = 0) use ($e): string {
    return '<form method="post" action="crm-bugville.php?view=leaderboard" style="display:inline">' . csrf_field()
        . '<input type="hidden" name="action" value="lb_admin"><input type="hidden" name="act" value="' . $e($act) . '">'
        . '<input type="hidden" name="user" value="' . $user . '">' . ($report > 0 ? '<input type="hidden" name="report" value="' . $report . '">' : '')
        . '<button type="submit" class="rep-btn">' . $e($label) . '</button></form> ';
};
?>
<!DOCTYPE html>
<html lang="uk">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <title>AI LAB HUB — Багвіль (CRM)</title>
    <link rel="stylesheet" href="<?= '/assets/css/admin-report.css?v=' . (int) @filemtime(__DIR__ . '/assets/css/admin-report.css') ?>">
    <style>
        .bvc-tabs { display: flex; flex-wrap: wrap; gap: 8px; margin: 0 0 18px; }
        .bvc-warn { color: #fde047; }
        .bvc-ok { color: #bbf7d0; }
        /* фони Майстерні — ті самі правила, що в assets/css/bugville.css */
        .bvw-swatch { display: inline-block; width: 56px; height: 36px; border-radius: 8px; border: 1px solid #3a4a9a; }
        .bvw-bg--bg_sunset { background: linear-gradient(180deg, #ff9f43 0%, #ff6b5b 55%, #6a3a8f 100%); }
        .bvw-bg--bg_night { background: radial-gradient(circle at 20% 25%, #fff 0 1.5px, transparent 2px), radial-gradient(circle at 70% 15%, #fff 0 1.2px, transparent 2px), radial-gradient(circle at 85% 60%, #fff 0 1.5px, transparent 2px), radial-gradient(circle at 35% 75%, #ffd23f 0 1.4px, transparent 2px), linear-gradient(180deg, #141c4a, #27408f); }
        .bvw-bg--bg_meadow { background: linear-gradient(180deg, #bfe8ff 0%, #bfe8ff 55%, #9be15d 55.5%, #5fae3a 100%); }
        .bvw-bg--bg_city { background: linear-gradient(180deg, transparent 62%, #1b2a6e 62%), linear-gradient(90deg, transparent 10%, #ffd23f 10% 14%, transparent 14% 60%, #ffd23f 60% 64%, transparent 64%) 0 70% / 100% 8% no-repeat, linear-gradient(180deg, #27408f, #3a5ab0); }
        .bvc-bad { color: #fecaca; }
        .bvc-grid { display: grid; gap: 12px; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); }
        .bvc-card { border: 1px solid var(--card-border); border-radius: 12px; padding: 12px; background: rgba(255, 255, 255, 0.04); overflow-wrap: anywhere; }
        .bvc-answer { margin-top: 8px; padding: 8px 10px; border-radius: 10px; background: rgba(52, 211, 153, 0.12); border: 1px solid rgba(52, 211, 153, 0.45); }
        .bvc-form label { display: block; margin: 10px 0 4px; font-weight: 600; font-size: 0.9rem; }
        .bvc-form textarea, .bvc-form input, .bvc-form select { box-sizing: border-box; width: 100%; min-height: 44px; padding: 8px 10px; border-radius: 10px;
            border: 1px solid rgba(255, 255, 255, 0.25); background: #11163f; color: #fff; font: inherit; font-size: 16px; }
        .bvc-form textarea { min-height: 140px; font-family: ui-monospace, Consolas, monospace; font-size: 14px; }
        .bvc-inline { display: flex; flex-wrap: wrap; gap: 8px; align-items: flex-end; }
        .bvc-inline > * { flex: 1 1 140px; }
        .bvc-msg { padding: 10px 12px; border-radius: 10px; margin: 0 0 14px; }
        .bvc-msg--ok { background: rgba(52, 211, 153, 0.15); border: 1px solid rgba(52, 211, 153, 0.5); }
        .bvc-msg--bad { background: rgba(248, 113, 113, 0.15); border: 1px solid rgba(248, 113, 113, 0.5); }
        code { font-size: 0.85em; opacity: 0.8; }
    </style>
    <?php include __DIR__ . '/../app/header.php'; ?>
</head>
<body>
<?php require_once __DIR__ . '/../app/lang-switch.php'; lang_switch_bar(); // перемикач мови UA/EN (сторінка без спільного підвалу) ?>
<main class="rep">
    <a class="rep__back" href="account.php#acc-crm">← Кабінет</a>
    <h1 class="rep__title">Багвіль</h1>
    <p class="rep__sub">Місії, варіанти поломок, пул іспитів і слова. Нічого не видаляється: непотрібне — статус «off».
        <?= bv_cfg('bugville_public') === true ? 'Гра відкрита для всіх.' : 'Гра поки видна лише адміністраторам (bugville_public = false).' ?>
        <a href="bugville.php">Відкрити гру</a></p>
    <nav class="bvc-tabs">
        <?php foreach ($tabs as $k => $label): ?>
            <a class="rep-btn<?= ($view === $k || ($view === 'mission' && $k === 'missions')) ? ' is-active' : '' ?>" href="crm-bugville.php?view=<?= $e($k) ?>"><?= $e($label) ?></a>
        <?php endforeach; ?>
    </nav>
    <?php if ($flash !== ''): ?><p class="bvc-msg bvc-msg--ok" role="status"><?= $e($flash) ?></p><?php endif; ?>
    <?php if ($errors !== []): ?><div class="bvc-msg bvc-msg--bad" role="alert"><?php foreach ($errors as $er): ?><p><?= $e($er) ?></p><?php endforeach; ?></div><?php endif; ?>

<?php if ($view === 'mission' && isset($all[(int) ($_GET['m'] ?? 0)])):
    $ms = $all[(int) $_GET['m']];
    $st = $pdo->prepare('SELECT * FROM bv_mission_variants WHERE mission_id = :m ORDER BY id');
    $st->execute([':m' => (int) $ms['id']]);
    $variants = $st->fetchAll(PDO::FETCH_ASSOC);
    $editId = (int) ($_GET['edit'] ?? ($form['id'] ?? 0));
    $edit = null;
    foreach ($variants as $v) {
        if ((int) $v['id'] === $editId) {
            $edit = $v;
        }
    }
    $fv = $form ?? ($edit ?? ['payload_json' => '{"text": "", "question": "", "options": [{"id": "o1", "text": ""}, {"id": "o2", "text": ""}]}',
        'answer_json' => '{"type": "single", "correct": "o1"}', 'explain_json' => '{"text": "", "hint": ""}', 'skill' => $ms['word'], 'status' => 'draft']);
    $previewVid = isset($_GET['preview']) ? (int) $_GET['preview'] : null;
    $seed = isset($_GET['seed']) && preg_match('/^[a-z0-9]{1,32}$/i', (string) $_GET['seed']) === 1 ? (string) $_GET['seed'] : null;
    ?>
    <h2 class="rep__h2"><?= $e($ms['n'] . ' ' . $ms['title']) ?> <code>#<?= (int) $ms['id'] ?></code></h2>
    <p class="rep__note">Режим: <?= $e($ms['mode']) ?> · генератор: <?= $e($ms['generator'] ?? '—') ?> · слово: <?= $e($ms['word']) ?>
        · <a href="bugville-mission.php?m=<?= (int) $ms['id'] ?>">у грі</a></p>

    <?php if ($ms['mode'] !== 'pool'): ?>
        <p><a class="rep-btn" href="crm-bugville.php?view=mission&amp;m=<?= (int) $ms['id'] ?>&amp;gen=5">Згенерувати 5 прикладів</a></p>
    <?php endif; ?>

    <?php if (isset($_GET['gen']) && $ms['mode'] !== 'pool'): ?>
        <h3 class="rep__h2">5 випадкових прикладів</h3>
        <div class="bvc-grid">
            <?php for ($i = 0; $i < 5; $i++):
                $pv = bv_crm_preview($pdo, $ms, $ms['mode'] === 'mixed' ? (int) ($variants[$i % max(1, count($variants))]['id'] ?? 0) : null, null); ?>
                <div class="bvc-card">
                    <?php if ($pv === null): ?><p class="bvc-warn">Немає генератора<?= $ms['mode'] === 'mixed' ? ' або варіантів пулу' : '' ?> — прикладів не буде.</p>
                    <?php else: ?><?= $scene($pv['payload']) ?><?= $adminPanel($pv) ?><?php endif; ?>
                </div>
            <?php endfor; ?>
        </div>
    <?php endif; ?>

    <?php if ($previewVid !== null || $seed !== null):
        $pv = bv_crm_preview($pdo, $ms, $previewVid, $seed); ?>
        <h3 class="rep__h2">Перегляд <?= $previewVid !== null ? 'варіанта №' . (int) $previewVid : 'seed ' . $e($seed) ?></h3>
        <div class="bvc-card"><?= $pv === null ? '<p class="bvc-warn">Не вдалося зібрати варіант.</p>' : $scene($pv['payload']) . $adminPanel($pv) ?></div>
    <?php endif; ?>

    <?php if ($ms['mode'] !== 'pool'): ?>
        <form class="bvc-form bvc-inline" method="get" action="crm-bugville.php">
            <input type="hidden" name="view" value="mission"><input type="hidden" name="m" value="<?= (int) $ms['id'] ?>">
            <label>Переглянути seed<input name="seed" pattern="[A-Za-z0-9]{1,32}" placeholder="напр. a1b2c3" value="<?= $e($seed ?? '') ?>"></label>
            <button class="rep-btn" type="submit">Показати</button>
        </form>
    <?php endif; ?>

    <h3 class="rep__h2">Варіанти пулу (<?= count($variants) ?>)</h3>
    <?php if ($variants === []): ?><p class="rep__note">Варіантів ще немає.</p><?php else: ?>
        <div class="rep-table-wrap"><table class="rep-table">
            <thead><tr><th>№</th><th>Статус</th><th>Навичка</th><th>Сцена</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($variants as $v): $p = (array) json_decode((string) $v['payload_json'], true); ?>
                <tr>
                    <td><?= (int) $v['id'] ?></td>
                    <td class="<?= $v['status'] === 'active' ? 'bvc-ok' : 'bvc-warn' ?>"><?= $e($v['status']) ?></td>
                    <td><?= $e($v['skill']) ?></td>
                    <td><?= $e(mb_strimwidth((string) ($p['text'] ?? ''), 0, 90, '…')) ?></td>
                    <td><a href="crm-bugville.php?view=mission&amp;m=<?= (int) $ms['id'] ?>&amp;preview=<?= (int) $v['id'] ?>">перегляд</a>
                        · <a href="crm-bugville.php?view=mission&amp;m=<?= (int) $ms['id'] ?>&amp;edit=<?= (int) $v['id'] ?>#bvc-form">редагувати</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>

    <h3 class="rep__h2" id="bvc-form"><?= $editId > 0 ? 'Редагувати варіант №' . $editId : 'Новий варіант' ?></h3>
    <form class="bvc-form" method="post" action="crm-bugville.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_variant">
        <input type="hidden" name="m" value="<?= (int) $ms['id'] ?>">
        <input type="hidden" name="id" value="<?= (int) $editId ?>">
        <label for="bvc-p">Сцена (payload JSON: text, question, options [{id, text}] або input "number"; у змішаному режимі — {{плейсхолдери}})</label>
        <textarea id="bvc-p" name="payload_json"><?= $e($fv['payload_json'] ?? '') ?></textarea>
        <label for="bvc-a">Відповідь (answer JSON: {"type":"single","correct":"o2"} / multi / {"type":"number","value":12,"tolerance":0})</label>
        <textarea id="bvc-a" name="answer_json"><?= $e($fv['answer_json'] ?? '') ?></textarea>
        <label for="bvc-x">Розбір (explain JSON: {"text": "…", "hint": "…"})</label>
        <textarea id="bvc-x" name="explain_json"><?= $e($fv['explain_json'] ?? '') ?></textarea>
        <div class="bvc-inline">
            <label>Навичка<input name="skill" maxlength="64" value="<?= $e($fv['skill'] ?? '') ?>"></label>
            <label>Статус
                <select name="status">
                    <?php foreach (BV_VARIANT_STATUSES as $s): ?><option value="<?= $e($s) ?>"<?= ($fv['status'] ?? '') === $s ? ' selected' : '' ?>><?= $e($s) ?></option><?php endforeach; ?>
                </select>
            </label>
            <button class="rep-btn" type="submit">Зберегти</button>
        </div>
    </form>

<?php elseif ($view === 'exams'): ?>
    <?php
    // Іспити рівнів відкритих глав і підсумкові: Junior (9010, Глави 1–3) та Middle (9120, Глави 4–5), завдання порівну з кожної глави.
    $examLevels = [];
    foreach (bv_world() as $ch) {
        foreach ($ch['levels'] as $lv) {
            $examLevels[] = $lv;
        }
    }
    foreach (BV_EXAM_FINALS as $fid => $f) {
        $examLevels[] = ['missions' => array_values(array_filter($all, static fn($mm) => in_array((int) ($mm['chapter'] ?? 0), $f['chapters'], true)))]
            + bv_exam_level($fid) + ['exam_id' => $fid];
    }
    foreach ($examLevels as $lv):
        $exId = $lv['exam_id'] ?? bv_exam_id((int) $lv['id']);
        $data = bv_crm_exam_items($pdo, $exId);
        $pool = $data['pool']; ?>
        <h2 class="rep__h2"><?= !empty($lv['final']) ? 'Підсумковий іспит «' . $e($lv['title']) . '» (' . bv_exam_tasks_count($exId) . ' завдань, ' . bv_exam_rule($exId, 'pass_percent') . '%, після ' . count(BV_EXAM_FINALS[$exId]['needs']) . ' іспитів рівнів)'
            : 'Іспит рівня «' . $e($lv['title']) . '»' ?> <code>#<?= $exId ?></code></h2>
        <p class="<?= $pool['ok'] ? 'bvc-ok' : 'bvc-warn' ?>">Пул: <?= (int) $pool['weight'] ?> / потрібно <?= (int) $pool['need'] ?> —
            <?= $pool['ok'] ? 'іспит увімкнено' : 'іспит вимкнено, доки пул замалий (рахуються лише активні завдання з місіями, в які можна грати)' ?>.</p>
        <?php if ($data['rows'] !== []): ?>
            <div class="rep-table-wrap"><table class="rep-table">
                <thead><tr><th>№</th><th>Місія</th><th>Вага</th><th>Статус</th><th>Змінити</th></tr></thead>
                <tbody>
                <?php foreach ($data['rows'] as $r): $mm = $all[(int) $r['mission_id']] ?? null; ?>
                    <tr>
                        <td><?= (int) $r['id'] ?></td>
                        <td><?= $e($mm !== null ? $mm['n'] . ' ' . $mm['title'] : '#' . $r['mission_id']) ?><?= $mm !== null && bv_mission((int) $mm['id']) === null ? ' <span class="bvc-warn">(немає контенту)</span>' : '' ?></td>
                        <td><?= (int) $r['weight'] ?></td>
                        <td class="<?= $r['status'] === 'active' ? 'bvc-ok' : 'bvc-warn' ?>"><?= $e($r['status']) ?></td>
                        <td>
                            <form class="bvc-form bvc-inline" method="post" action="crm-bugville.php">
                                <?= csrf_field() ?><input type="hidden" name="action" value="save_item"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                                <input type="hidden" name="exam_id" value="<?= $exId ?>"><input type="hidden" name="mission_id" value="<?= (int) $r['mission_id'] ?>">
                                <label>Вага<input type="number" name="weight" min="1" max="50" value="<?= (int) $r['weight'] ?>"></label>
                                <label>Статус<select name="status"><option value="active"<?= $r['status'] === 'active' ? ' selected' : '' ?>>active</option><option value="off"<?= $r['status'] === 'off' ? ' selected' : '' ?>>off</option></select></label>
                                <button class="rep-btn" type="submit">Зберегти</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php endif; ?>
        <form class="bvc-form bvc-inline" method="post" action="crm-bugville.php">
            <?= csrf_field() ?><input type="hidden" name="action" value="save_item"><input type="hidden" name="id" value="0"><input type="hidden" name="exam_id" value="<?= $exId ?>">
            <label>Додати місію
                <select name="mission_id">
                    <?php foreach ($lv['missions'] as $mm): ?><option value="<?= (int) $mm['id'] ?>"><?= $e($mm['n'] . ' ' . $mm['title']) ?></option><?php endforeach; ?>
                </select>
            </label>
            <label>Вага<input type="number" name="weight" min="1" max="50" value="3"></label>
            <input type="hidden" name="status" value="active">
            <button class="rep-btn" type="submit">Додати</button>
        </form>
    <?php endforeach; ?>

<?php elseif ($view === 'progress'): $ranks = bv_ranks($pdo); $badgesRaw = bv_crm_badges_raw($pdo); ?>
    <h2 class="rep__h2">Звання за XP</h2>
    <p class="rep__note">Звання гравця — найвище, поріг якого не більший за його XP. Найнижчий поріг — 0.</p>
    <form class="bvc-form" method="post" action="crm-bugville.php">
        <?= csrf_field() ?><input type="hidden" name="action" value="save_ranks">
        <div class="rep-table-wrap"><table class="rep-table">
            <thead><tr><th>Назва</th><th>Від XP</th></tr></thead>
            <tbody>
            <?php foreach ($ranks as $r): ?>
                <tr>
                    <td><input name="rank[<?= $e($r['key']) ?>][title]" maxlength="80" value="<?= $e($r['title']) ?>" aria-label="Назва звання"></td>
                    <td><input type="number" min="0" name="rank[<?= $e($r['key']) ?>][min_xp]" value="<?= (int) $r['min_xp'] ?>" aria-label="Поріг XP"></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <p><button class="rep-btn" type="submit">Зберегти звання</button></p>
    </form>

    <h2 class="rep__h2">Значки</h2>
    <p class="rep__note">Умову значка задає код; тут — назва, опис, поріг (де він є; {n} у тексті підставляє поріг) і статус.
        Вимкнений значок більше не видається, але в тих, хто його вже має, лишається.</p>
    <?php if ($badgesRaw === []): ?><p class="bvc-warn">Значків немає: виконайте міграцію № 36 і сид tools/bugville-seed.php.</p><?php endif; ?>
    <?php foreach ($badgesRaw as $b): ?>
        <form class="bvc-form bvc-inline" method="post" action="crm-bugville.php" style="margin-bottom: 10px">
            <?= csrf_field() ?><input type="hidden" name="action" value="save_badge"><input type="hidden" name="key" value="<?= $e($b['badge_key']) ?>">
            <label>Назва <code><?= $e($b['badge_key']) ?></code><input name="title" maxlength="80" value="<?= $e($b['title']) ?>"></label>
            <label style="flex-basis: 280px">Опис<input name="description" maxlength="255" value="<?= $e($b['description']) ?>"></label>
            <?php if ($b['param'] !== null): ?><label>Поріг<input type="number" min="1" max="365" name="param" value="<?= (int) $b['param'] ?>"></label><?php endif; ?>
            <label>Статус<select name="status"><option value="active"<?= $b['status'] === 'active' ? ' selected' : '' ?>>active</option><option value="off"<?= $b['status'] === 'off' ? ' selected' : '' ?>>off</option></select></label>
            <button class="rep-btn" type="submit">Зберегти</button>
        </form>
    <?php endforeach; ?>

<?php elseif ($view === 'words'): ?>
    <?php
    $wrows = [];
    $wlearned = [];
    $wsource = 'БД (bv_words)';
    try {
        $wrows = $pdo->query("SELECT word_key, say, meaning, example_en, example_tr, mission_id, status FROM bv_words WHERE lang = 'uk' ORDER BY sort, word_key")->fetchAll(PDO::FETCH_ASSOC);
        $wlearned = $pdo->query('SELECT word_key, COUNT(*) FROM bv_user_words GROUP BY word_key')->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
    } catch (Throwable) {
        $wrows = [];
    }
    if ($wrows === []) {
        $wsource = 'запасні тексти з коду (таблиця bv_words порожня — запустіть сид)';
        foreach (bv_words_content() as $w) {
            $wrows[] = ['word_key' => $w['key'], 'say' => $w['say'], 'meaning' => $w['meaning'], 'example_en' => $w['example_en'],
                'example_tr' => $w['example_tr'], 'mission_id' => $w['mission_id'], 'status' => 'active'];
        }
    }
    ?>
    <p class="rep__note">Книга чарівних слів: <?= count($wrows) ?> слів, джерело — <?= $e($wsource) ?>. Перегляд; тексти змінюються сидом
        (нові слова) або в БД. «Вивчили» — скільки гравців правильно виконали вправу.</p>
    <div class="rep-table-wrap"><table class="rep-table">
        <thead><tr><th>Слово</th><th>Вимова</th><th>Значення</th><th>Приклад</th><th>Місія</th><th>Статус</th><th>Вивчили</th></tr></thead>
        <tbody>
        <?php foreach ($wrows as $w): $ms = $all[(int) $w['mission_id']] ?? null; ?>
            <tr><td lang="en"><strong><?= $e($w['word_key']) ?></strong></td><td><?= $e($w['say']) ?></td><td><?= $e($w['meaning']) ?></td>
                <td><span lang="en"><?= $e($w['example_en']) ?></span><br><span class="rep__note"><?= $e($w['example_tr']) ?></span></td>
                <td><?= $e($ms !== null ? $ms['n'] . ' ' . $ms['title'] : '#' . $w['mission_id']) ?></td>
                <td class="<?= $w['status'] === 'active' ? 'bvc-ok' : 'bvc-warn' ?>"><?= $e($w['status']) ?></td>
                <td><?= (int) ($wlearned[$w['word_key']] ?? 0) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>

<?php elseif ($view === 'workshop'):
    $irows = [];
    $ibought = [];
    $isource = 'БД (bv_workshop_items)';
    try {
        $irows = $pdo->query("SELECT item_key, kind, title, description, price, status FROM bv_workshop_items WHERE lang = 'uk' ORDER BY sort, item_key")->fetchAll(PDO::FETCH_ASSOC);
        $ibought = $pdo->query('SELECT item_key, COUNT(*) FROM bv_user_items GROUP BY item_key')->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
    } catch (Throwable) {
        $irows = [];
    }
    if ($irows === []) {
        $isource = 'запасний каталог із коду (таблиця bv_workshop_items порожня — запустіть сид)';
        foreach (bv_ws_items_content() as $it) {
            $irows[] = ['item_key' => $it['key'], 'kind' => $it['kind'], 'title' => $it['title'], 'description' => $it['description'], 'price' => $it['price'], 'status' => 'active'];
        }
    } ?>
    <p class="rep__note">Каталог Майстерні: <?= count($irows) ?> предметів, джерело — <?= $e($isource) ?>. Перегляд: каталог змінюється сидом
        (MAIN_TASK §7), малюнки — у коді (app/bugville/bv-workshop.php). Лише монети гри, реальних грошей немає. Аватари (безкоштовно): <?= $e(implode(', ', BV_WS_AVATARS)) ?>.</p>
    <div class="rep-table-wrap"><table class="rep-table">
        <thead><tr><th>Малюнок</th><th>Предмет</th><th>Вид</th><th>Ціна, монет</th><th>Статус</th><th>Куплено</th></tr></thead>
        <tbody>
        <?php foreach ($irows as $it): $art = ['key' => $it['item_key'], 'kind' => $it['kind'], 'title' => $it['title']]; ?>
            <tr><td><?= $it['kind'] === 'background' ? '<span class="bvw-swatch bvw-bg--' . $e($it['item_key']) . '"></span>' : (bv_ws_has_art($art) ? bv_ws_item_svg($art) : '—') ?></td>
                <td><strong><?= $e($it['title']) ?></strong> <code><?= $e($it['item_key']) ?></code><br><span class="rep__note"><?= $e($it['description']) ?></span></td>
                <td><?= $e(BV_WS_KINDS[$it['kind']] ?? $it['kind']) ?></td><td><?= (int) $it['price'] ?></td>
                <td class="<?= $it['status'] === 'active' ? 'bvc-ok' : 'bvc-warn' ?>"><?= $e($it['status']) ?></td><td><?= (int) ($ibought[$it['item_key']] ?? 0) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>

<?php elseif ($view === 'leaderboard'):
    $lbOk = true;
    try {
        $reports = $pdo->query("SELECT r.id, r.reported_user_id, r.reporter_id, r.nickname, r.reason, r.created_at, p.nickname AS now_nick,
                                       p.hidden_by_admin, p.blocked_by_admin,
                                       (SELECT COUNT(*) FROM bv_nickname_reports r2 WHERE r2.reported_user_id = r.reported_user_id AND r2.status = 'open') AS open_cnt
                                FROM bv_nickname_reports r LEFT JOIN bv_players p ON p.user_id = r.reported_user_id
                                WHERE r.status = 'open' ORDER BY r.created_at LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
        $flaggedRows = $pdo->query('SELECT user_id, nickname, flag_reason, flagged_at FROM bv_players WHERE flagged = 1 ORDER BY flagged_at DESC LIMIT 100')
            ->fetchAll(PDO::FETCH_ASSOC);
        $restricted = $pdo->query('SELECT user_id, nickname, hidden_by_admin, blocked_by_admin FROM bv_players
                                   WHERE hidden_by_admin = 1 OR blocked_by_admin = 1 ORDER BY user_id LIMIT 200')->fetchAll(PDO::FETCH_ASSOC);
        $log = $pdo->query('SELECT created_at, admin_id, action, target_user_id, details FROM bv_admin_log ORDER BY id DESC LIMIT 40')
            ->fetchAll(PDO::FETCH_ASSOC);
        $lbLatest = bv_lb_latest($pdo);
        $lbCount = 0;
        if ($lbLatest !== null) {
            $cst = $pdo->prepare("SELECT COUNT(*) FROM bv_leaderboard_snapshots WHERE snap_date = :d AND period = 'all'");
            $cst->execute([':d' => $lbLatest['snap_date']]);
            $lbCount = (int) $cst->fetchColumn();
        }
    } catch (Throwable) {
        $lbOk = false;
    }
    $actNames = ['nick_reset' => 'скинуто псевдонім', 'hide' => 'приховано', 'unhide' => 'показано', 'block' => 'заблоковано', 'unblock' => 'розблоковано',
        'unflag' => 'знято «підозрілий»', 'report_dismiss' => 'скаргу відхилено'];
    ?>
    <?php if (!$lbOk): ?>
        <p class="bvc-warn">Таблиць рейтингу ще немає — застосуйте міграцію database/migration-2026-11-27-bugville-leaderboard.sql (№ 42).</p>
    <?php else: ?>
        <p class="rep__note">Останній знімок: <?= $lbLatest !== null ? $e(bv_lb_fmt_time($lbLatest['finished_at'])) . ' (дата ' . $e($lbLatest['snap_date']) . ', у таблиці «за весь час» — ' . $lbCount . ' гравців)' : 'ще не було' ?>.
            Приховування, блокування й скидання псевдоніма діють на сторінці рейтингу одразу; знімок перераховується щодня о 00:05.
            <a href="bugville-classic.php?tab=rating">Відкрити рейтинг</a></p>

        <h2 class="rep__h2">Скарги на псевдоніми (<?= count($reports) ?>)</h2>
        <?php if ($reports === []): ?><p class="bvc-ok">Нових скарг немає.</p><?php else: ?>
        <div class="rep-table-wrap"><table class="rep-table">
            <thead><tr><th>Коли</th><th>Псевдонім у скарзі</th><th>Зараз</th><th>Причина</th><th>Скарг на гравця</th><th>Гравець / хто скаржився</th><th>Дії</th></tr></thead>
            <tbody>
            <?php foreach ($reports as $rp): $tu = (int) $rp['reported_user_id']; ?>
                <tr><td><?= $e(bv_lb_fmt_time($rp['created_at'])) ?></td><td><strong><?= $e($rp['nickname']) ?></strong></td>
                    <td><?= $e($rp['now_nick'] ?? '—') ?><?= (int) ($rp['hidden_by_admin'] ?? 0) ? ' <span class="bvc-warn">(прихований)</span>' : '' ?><?= (int) ($rp['blocked_by_admin'] ?? 0) ? ' <span class="bvc-bad">(заблокований)</span>' : '' ?></td>
                    <td><?= $e(BV_LB_REPORT_REASONS[$rp['reason']] ?? $rp['reason']) ?></td><td><?= (int) $rp['open_cnt'] ?></td>
                    <td><code>#<?= $tu ?></code> / <code>#<?= (int) $rp['reporter_id'] ?></code></td>
                    <td><?= $lbBtn('nick_reset', $tu, 'Скинути псевдонім', (int) $rp['id']) . $lbBtn('hide', $tu, 'Приховати', (int) $rp['id'])
                        . $lbBtn('block', $tu, 'Заблокувати', (int) $rp['id']) . $lbBtn('report_dismiss', $tu, 'Відхилити', (int) $rp['id']) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>

        <h2 class="rep__h2">Підозріла активність (<?= count($flaggedRows) ?>)</h2>
        <p class="rep__note">Позначені автоматично під час щоденного перерахунку. До розгляду їх немає в рейтингу. «Зняти позначку» — гравець повертається
            в рейтинг з наступного оновлення, і автоматично його більше не позначатимуть.</p>
        <?php if ($flaggedRows === []): ?><p class="bvc-ok">Немає.</p><?php else: ?>
        <div class="rep-table-wrap"><table class="rep-table">
            <thead><tr><th>Гравець</th><th>Псевдонім</th><th>Причина</th><th>Коли</th><th>Дії</th></tr></thead>
            <tbody>
            <?php foreach ($flaggedRows as $fr): $tu = (int) $fr['user_id']; ?>
                <tr><td><code>#<?= $tu ?></code></td><td><?= $e($fr['nickname'] ?? '—') ?></td><td><?= $e($fr['flag_reason'] ?? '') ?></td>
                    <td><?= $e(bv_lb_fmt_time($fr['flagged_at'])) ?></td>
                    <td><?= $lbBtn('unflag', $tu, 'Зняти позначку') . $lbBtn('block', $tu, 'Заблокувати') ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>

        <h2 class="rep__h2">Приховані й заблоковані (<?= count($restricted) ?>)</h2>
        <?php if ($restricted === []): ?><p class="bvc-ok">Немає.</p><?php else: ?>
        <div class="rep-table-wrap"><table class="rep-table">
            <thead><tr><th>Гравець</th><th>Псевдонім</th><th>Стан</th><th>Дії</th></tr></thead>
            <tbody>
            <?php foreach ($restricted as $rr): $tu = (int) $rr['user_id']; ?>
                <tr><td><code>#<?= $tu ?></code></td><td><?= $e($rr['nickname'] ?? '—') ?></td>
                    <td><?= (int) $rr['hidden_by_admin'] ? 'прихований ' : '' ?><?= (int) $rr['blocked_by_admin'] ? 'заблокований' : '' ?></td>
                    <td><?= ((int) $rr['hidden_by_admin'] ? $lbBtn('unhide', $tu, 'Показати') : '') . ((int) $rr['blocked_by_admin'] ? $lbBtn('unblock', $tu, 'Розблокувати') : '') ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>

        <h2 class="rep__h2">Журнал дій</h2>
        <?php if ($log === []): ?><p class="rep__note">Поки порожньо.</p><?php else: ?>
        <div class="rep-table-wrap"><table class="rep-table">
            <thead><tr><th>Коли</th><th>Адмін</th><th>Дія</th><th>Гравець</th><th>Деталі</th></tr></thead>
            <tbody>
            <?php foreach ($log as $l): ?>
                <tr><td><?= $e(bv_lb_fmt_time($l['created_at'])) ?></td><td><code>#<?= (int) $l['admin_id'] ?></code></td>
                    <td><?= $e($actNames[$l['action']] ?? $l['action']) ?></td><td><?= $l['target_user_id'] !== null ? '<code>#' . (int) $l['target_user_id'] . '</code>' : '—' ?></td>
                    <td><?= $e($l['details'] ?? '') ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    <?php endif; ?>

<?php else: $rows = bv_crm_missions($pdo); $warn = count(array_filter($rows, static fn($r) => $r['warnings'] !== [])); ?>
    <?php $building = count(array_filter($rows, static fn($r) => !empty($r['building']))); ?>
    <p class="<?= $warn > 0 ? 'bvc-warn' : 'bvc-ok' ?>"><?= $warn > 0 ? "Місій із попередженнями: $warn з " . count($rows) . '.' : 'Усі місії готові.' ?>
        <?= $building > 0 ? $e(" Ще будуються: $building (глава в роботі, у грі — «скоро»).") : '' ?></p>
    <div class="rep-table-wrap"><table class="rep-table">
        <thead><tr><th>Місія</th><th>Режим</th><th>Генератор</th><th>Варіанти (активні / усі)</th><th>У грі</th><th>Попередження</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): $ms = $r['mission']; ?>
            <tr>
                <td><a href="crm-bugville.php?view=mission&amp;m=<?= (int) $ms['id'] ?>"><?= $e($ms['n'] . ' ' . $ms['title']) ?></a></td>
                <td><?= $e($ms['mode']) ?></td>
                <td class="<?= $r['has_generator'] ? 'bvc-ok' : '' ?>"><?= $e($r['generator'] ?? '—') ?></td>
                <td><?= (int) $r['active'] ?> / <?= (int) $r['total'] ?></td>
                <td class="<?= $r['playable'] ? 'bvc-ok' : (!empty($r['building']) ? '' : 'bvc-warn') ?>"><?= $r['playable'] ? 'так' : (!empty($r['building']) ? 'будується' : 'ні') ?></td>
                <td class="bvc-warn"><?= $e(implode('; ', $r['warnings'])) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
<?php endif; ?>
</main>
</body>
</html>
