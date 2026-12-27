<?php

declare(strict_types=1);

/**
 * AI LAB HUB — наскрізний тест вкладки «Рейтинг» (bugville-classic.php?tab=rating), API leaderboard і CRM «Рейтинг».
 * php tests/bugville-leaderboard-e2e.php [http://ai-lab-hub.test] [--keep | --cleanup]
 *   --keep    — не видаляти тестові дані (для скріншотів); сесії гравців — у файлі, шлях якого друкується.
 *   --cleanup — лише видалити дані, лишені запуском з --keep.
 * Потрібно локально: міграції гри (№ 33–42), 'bugville_public' => true.
 *
 * Перевіряє: гість бачить таблицю (справжня <table> із заголовками), «Оновлено», топ-3, мʼякий рядок «Зареєструйтесь»;
 * псевдонім із <script> показано як текст; у HTML і API немає пошти, імені акаунта, user_id, IP; гравець у топі — «це ви»
 * і скільки до місця вище; гравець поза топом — рядок «Ваше місце» в <tfoot>; без слів «програв» / «останній»;
 * перемикач «Показувати мене» — зникає одразу; вибір псевдоніма (дружня відмова, попередження «справжнє імʼя»,
 * перемикач увімкнено за замовчуванням); скарга → CRM; адмін скидає псевдонім → на сторінці одразу шаблонний;
 * cron-скрипт недоступний з браузера. Лише CLI.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$args = array_slice($argv, 1);
$keep = in_array('--keep', $args, true);
$cleanupOnly = in_array('--cleanup', $args, true);
$base = rtrim((string) (array_values(array_filter($args, static fn($a) => !str_starts_with($a, '--')))[0] ?? 'http://ai-lab-hub.test'), '/');
/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../app/bugville/bv-player.php';
require_once __DIR__ . '/../app/bugville/bv-leaderboard.php';

$fails = 0;
$total = 0;
function check(bool $cond, string $label): void
{
    global $fails, $total;
    $total++;
    echo ($cond ? '  OK   ' : '  FAIL ') . $label . "\n";
    if (!$cond) {
        $fails++;
    }
}

/** @return array{code:int, body:string, location:string} */
function page(string $jar, string $url, ?array $post = null): array
{
    $ch = curl_init($url);
    $loc = '';
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_TIMEOUT => 60,
        CURLOPT_USERAGENT => 'Mozilla/5.0 bugville-lb-e2e', CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HEADERFUNCTION => static function ($c, $h) use (&$loc) {
            if (stripos($h, 'Location:') === 0) {
                $loc = trim(substr($h, 9));
            }

            return strlen($h);
        }]);
    if ($post !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    $body = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    unset($ch);

    return ['code' => $code, 'body' => $body, 'location' => $loc];
}

function api(string $base, string $jar, string $csrf, array $data): array
{
    $ch = curl_init($base . '/bv-api.php');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($data + ['lang' => 'uk']), CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-CSRF-Token: ' . $csrf,
            'Origin: ' . $base]]);
    $body = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    unset($ch);

    return ['code' => $code, 'raw' => $body] + (array) json_decode($body, true);
}

function csrf_of(string $html): string
{
    return preg_match('/name="csrf-token" content="([a-f0-9]{64})"/', $html, $m) === 1 ? $m[1]
        : (preg_match('/name="csrf" value="([a-f0-9]{64})"/', $html, $m2) === 1 ? $m2[1] : '');
}

const E_SNAP = '2031-06-02';     // понеділок; знімок — стан на кінець неділі 01.06
const E_FROM = '2031-01-01';
const E_TO = '2031-12-31';
$GLOBALS['bv_lb_purge_from'] = E_FROM;
$stateFile = sys_get_temp_dir() . '/bv-lb-e2e-state.json';

$cleanup = static function (array $ids) use ($pdo): void {
    $pdo->prepare('DELETE FROM bv_leaderboard_snapshots WHERE snap_date BETWEEN :a AND :b')->execute([':a' => E_FROM, ':b' => E_TO]);
    $pdo->prepare('DELETE FROM bv_leaderboard_lock WHERE snap_date BETWEEN :a AND :b')->execute([':a' => E_FROM, ':b' => E_TO]);
    foreach ($ids as $id) {
        bv_delete_player_data($pdo, (int) $id);
        $pdo->prepare('DELETE FROM bv_admin_log WHERE target_user_id = :u OR admin_id = :u2')->execute([':u' => $id, ':u2' => $id]);
        $pdo->prepare('DELETE FROM users WHERE id = :u')->execute([':u' => $id]);
    }
    bv_lb_cache_clear();
};

if ($cleanupOnly) {
    $st = is_file($stateFile) ? (array) json_decode((string) file_get_contents($stateFile), true) : [];
    $cleanup(array_map('intval', (array) ($st['users'] ?? [])));
    foreach ((array) ($st['jars'] ?? []) as $j) {
        @unlink((string) $j);
    }
    @unlink($stateFile);
    echo "cleaned\n";
    exit(0);
}
if (bv_cfg('bugville_public') !== true) {
    fwrite(STDERR, "set 'bugville_public' => true in config/bugville.local.php\n");
    exit(2);
}

$suffix = substr(bin2hex(random_bytes(3)), 0, 4);
$pass = 'Lb-' . bin2hex(random_bytes(6));
$users = [];
$jars = [];
$emails = [];
$attemptId = 3800000000 + random_int(0, 9000000) * 10;
$mk = static function (string $nick = null, int $score = 0, bool $age = true, string $role = 'user') use ($pdo, $pass, &$users, &$emails, &$attemptId, $suffix): array {
    $email = 'bv-lbe-' . bin2hex(random_bytes(4)) . '@example.test';
    $pdo->prepare("INSERT INTO users (name, email, password_hash, role, created_at) VALUES ('LB E2E Name', :e, :h, :r, NOW())")
        ->execute([':e' => $email, ':h' => password_hash($pass, PASSWORD_DEFAULT), ':r' => $role]);
    $users[] = $id = (int) $pdo->lastInsertId();
    $emails[] = $email;
    if ($age) {
        bv_confirm_age($pdo, $id);
        if ($nick !== null) {
            $pdo->prepare('UPDATE bv_players SET nickname = :n, nickname_norm = :nn WHERE user_id = :u')
                ->execute([':n' => $nick, ':nn' => bv_nick_norm($nick) . '-' . $id, ':u' => $id]);
        }
    }
    if ($score > 0) {
        $pdo->prepare("INSERT INTO bv_xp_log (user_id, attempt_id, mission_id, xp, stars, coins, source, created_at) VALUES (:u, :a, 101, :x, 0, 0, 'play', :t)")
            ->execute([':u' => $id, ':a' => ++$attemptId, ':x' => $score, ':t' => '2031-06-01 0' . ($id % 10) . ':00:00']);
    }

    return ['id' => $id, 'email' => $email];
};
$login = static function (array $u) use ($base, $pass, &$jars): string {
    $jar = $jars[] = (string) tempnam(sys_get_temp_dir(), 'bvl');
    $lp = page($jar, $base . '/login.php');
    page($jar, $base . '/login.php', ['csrf' => csrf_of($lp['body']), 'email' => $u['email'], 'password' => $pass]);

    return $jar;
};
$url = static fn(string $period = 'all', array $q = []): string => $base . '/bugville-classic.php?' . http_build_query(['tab' => 'rating', 'period' => $period] + $q);
$tbody = static function (string $html): string {
    return preg_match('~<tbody>(.*?)</tbody>~s', $html, $m) === 1 ? $m[1] : '';
};

try {
    // 52 гравці (бали нижче денної межі 300 XP); «поза топом» — 52-й; XSS-псевдонім (обхід перевірки прямо в БД) — 3-й.
    $top = $mk('Лідер' . $suffix, 299);
    $second = $mk('Другий' . $suffix, 290);
    $xss = $mk('<script>x()</script>', 285);
    for ($i = 3; $i < 51; $i++) {
        $mk('Гравець' . $suffix . 'x' . $i, 280 - ($i - 3) * 4);
    }
    $outside = $mk('Поза' . $suffix, 40);
    $noNick = $mk(null, 30);
    $admin = $mk('Адм' . $suffix, 0, true, 'admin');
    $r = bv_lb_build($pdo, E_SNAP, 'cron', true);
    check($r['status'] === 'built' && $r['rows'] >= 3 * 52, 'знімок для тесту пораховано (' . $r['rows'] . ' рядків)');

    echo "Гість\n";
    $g = $jars[] = (string) tempnam(sys_get_temp_dir(), 'bvl');
    $h = page($g, $url('all'));
    $html = $h['body'];
    check($h['code'] === 200 && str_contains($html, 'class="bvh-tabs"') && str_contains($html, 'aria-current="page" class="is-on">Рейтинг</a>'), 'вкладка «Рейтинг» на першій сторінці гри');
    check(str_contains($html, '<table class="bvl-table">') && str_contains($html, '<th scope="col" class="bvl-c-pos">Місце</th>')
        && str_contains($html, '<th scope="row" class="bvl-nick">') && str_contains($html, '<caption'), 'справжня таблиця із заголовками стовпців і рядків');
    check(substr_count($tbody($html), '<tr') === 50, 'топ-50');
    check(str_contains($html, 'Оновлено: <time') && str_contains($html, 'За весь час'), '«Оновлено: дата й час»');
    check(substr_count($html, 'bvl-medal--') === 3 && str_contains($html, 'is-top1'), 'топ-3 виділено');
    check(str_contains($html, 'Зареєструйтесь, щоб потрапити в рейтинг'), 'гостю — мʼякий рядок «Зареєструйтесь»');
    check(str_contains($html, '&lt;script&gt;x()&lt;/script&gt;') && !str_contains($html, '<script>x()'), 'псевдонім із <script> — лише текст (без XSS)');
    $leak = false;
    foreach ($emails as $em) {
        $leak = $leak || str_contains($html, $em);
    }
    check(!$leak && !str_contains($html, 'LB E2E Name') && !str_contains($html, 'user_id') && !preg_match('/127\.0\.0\.1|REMOTE_ADDR/', $html),
        'у HTML немає пошти, імені акаунта, user_id, IP');
    check(!preg_match('/програв|останн/ui', $html), 'без слів «програв» / «останній»');
    check(str_contains($html, 'aria-label="Поскаржитись на псевдонім'), 'біля рядків — «Поскаржитись на псевдонім»');
    check(str_contains($html, 'aria-current="page" class="is-on">За весь час</a>') && str_contains(page($g, $url('week'))['body'], 'Тиждень 26 травня–1 червня'),
        'перемикач «Тиждень / Місяць / За весь час»');
    check(!str_contains($tbody($html), 'LB E2E') && !str_contains($tbody($html), (string) $noNick['id']), 'гравця без псевдоніма в таблиці немає');

    $csrf = csrf_of($html);
    $a = api($base, $g, $csrf, ['action' => 'leaderboard', 'period' => 'all']);
    $leakApi = false;
    foreach ($emails as $em) {
        $leakApi = $leakApi || str_contains($a['raw'], $em);
    }
    check($a['code'] === 200 && ($a['ok'] ?? false) && count($a['leaderboard']['rows'] ?? []) === 50 && array_key_exists('me', (array) ($a['leaderboard'] ?? [])) && $a['leaderboard']['me'] === null,
        'API leaderboard: 50 рядків, гостю me = null');
    check(!$leakApi && !str_contains($a['raw'], 'user_id') && !str_contains($a['raw'], 'LB E2E Name') && !str_contains($a['raw'], 'ip_hash')
        && !str_contains($a['raw'], 'age_confirmed_at'), 'у відповіді API немає пошти, імені акаунта, user_id, IP, віку');
    $keys = array_keys((array) ($a['leaderboard']['rows'][0] ?? []));
    sort($keys);
    check($keys === ['badges', 'change', 'nickname', 'pos', 'rank_title', 'ref', 'score'], 'у рядку API — лише місце, псевдонім, бали, звання, значки, зміна');

    echo "Гравець у топі\n";
    $j2 = $login($second);
    $h2 = page($j2, $url('all'))['body'];
    check(str_contains($h2, 'id="bvl-me-row"') && str_contains($h2, 'це ви') && str_contains($h2, 'Ваше місце: 2.') && str_contains($h2, 'До 1-го місця: ще 10 XP.'),
        'рядок підсвічено «це ви», місце 2, до 1-го — 10 XP');

    echo "Гравець поза топом\n";
    $j3 = $login($outside);
    $h3 = page($j3, $url('all'))['body'];
    check(preg_match('~<tfoot>.*Ваше місце.*Поза' . $suffix . '.*</tfoot>~s', $h3) === 1 && str_contains($h3, 'Ваше місце: 52.'),
        'окремий рядок «Ваше місце» (52) у <tfoot>');
    check(str_contains($h3, 'До 51-го місця: ще') && !preg_match('/програв|останн/ui', $h3), 'скільки балів до місця вище — без тиску');

    echo "Показувати мене в рейтингу\n";
    $p = page($j2, $url('all'), ['csrf' => csrf_of($h2), 'lb_action' => 'visibility', 'show' => '0']);
    check(str_contains($p['body'], 'Вас більше не видно в рейтингу') && !str_contains($tbody($p['body']), 'Другий' . $suffix),
        'вимкнув — зник з таблиці одразу');
    check(str_contains($p['body'], 'Показувати мене в рейтингу:</b> ні'), 'у налаштуваннях — «ні»');
    check(str_contains(page($g, $url('all'))['body'], 'Лідер' . $suffix) && !str_contains($tbody(page($g, $url('all'))['body']), 'Другий' . $suffix),
        'і для інших відвідувачів теж');
    $p = page($j2, $url('all'), ['csrf' => csrf_of($p['body']), 'lb_action' => 'visibility', 'show' => '1']);
    check(str_contains($tbody($p['body']), 'Другий' . $suffix), 'увімкнув — знову в таблиці');

    echo "Вибір псевдоніма\n";
    $j4 = $login($noNick);
    $h4 = page($j4, $url('all'))['body'];
    check(str_contains($h4, 'Оберіть ігровий псевдонім') && str_contains($h4, 'Не вказуйте справжнє імʼя, прізвище, пошту чи номер телефону')
        && preg_match('~name="show" value="1" checked~', $h4) === 1, 'форма: підказка, «Показувати мене в рейтингу» увімкнено за замовчуванням');
    $p = page($j4, $url('all'), ['csrf' => csrf_of($h4), 'lb_action' => 'nick', 'first' => '1', 'show' => '1', 'nickname' => 'сука']);
    check(str_contains($p['body'], 'Такий псевдонім не підійде') && !str_contains($p['body'], 'сука'), 'недопустимий — дружня відмова, слово не повторюється');
    $p = page($j4, $url('all'), ['csrf' => csrf_of($p['body']), 'lb_action' => 'nick', 'first' => '1', 'show' => '1', 'nickname' => 'Олена Петренко']);
    check(str_contains($p['body'], 'Схоже на справжнє імʼя') && str_contains($p['body'], 'name="confirm_name"'), '«Імʼя Прізвище» — попередження й підтвердження');
    $myNick = 'Їжак' . $suffix;
    $p = page($j4, $url('all'), ['csrf' => csrf_of($p['body']), 'lb_action' => 'nick', 'first' => '1', 'show' => '1', 'nickname' => $myNick]);
    check(str_contains($p['body'], 'Псевдонім збережено') && bv_nick_state($pdo, $noNick['id'])['nickname'] === $myNick, 'псевдонім збережено');
    check(str_contains($p['body'], 'Ви зʼявитеся тут після наступного оновлення'), 'до наступного знімка — «зʼявитеся після оновлення»');

    echo "Скарга й CRM\n";
    preg_match('~href="([^"]*report=(\d+)[^"]*)"[^>]*aria-label="Поскаржитись на псевдонім Лідер' . $suffix . '"~u', html_entity_decode($h3), $m);
    $ref = (int) ($m[2] ?? 0);
    $rf = page($j3, $url('all', ['report' => $ref]))['body'];
    check($ref > 0 && str_contains($rf, 'Скарга на псевдонім «<span translate="no">Лідер' . $suffix . '</span>»'), 'форма скарги на рядок');
    $p = page($j3, $url('all'), ['csrf' => csrf_of($rf), 'lb_action' => 'report', 'snap' => E_SNAP, 'period' => 'all', 'ref' => $ref, 'reason' => 'rude']);
    check(str_contains($p['body'], 'Скаргу надіслано'), 'скаргу надіслано');
    $ja = $login($admin);
    $crm = page($ja, $base . '/crm-bugville.php?view=leaderboard')['body'];
    check(str_contains($crm, 'Скарги на псевдоніми') && str_contains($crm, 'Лідер' . $suffix) && str_contains($crm, 'Скинути псевдонім'), 'CRM: скарга видна адміну');
    $rid = (int) $pdo->query('SELECT MAX(id) FROM bv_nickname_reports WHERE reported_user_id = ' . (int) $top['id'])->fetchColumn();
    $p = page($ja, $base . '/crm-bugville.php?view=leaderboard', ['csrf' => csrf_of($crm), 'action' => 'lb_admin', 'act' => 'nick_reset',
        'user' => $top['id'], 'report' => $rid]);
    $newNick = (string) bv_nick_state($pdo, $top['id'])['nickname'];
    check(str_contains($p['body'], 'Псевдонім скинуто на «' . $newNick . '»') && str_contains($p['body'], 'скинуто псевдонім'), 'CRM: псевдонім скинуто, дія в журналі');
    $after = page($g, $url('all'))['body'];
    check(str_contains($after, $newNick) && !str_contains($after, 'Лідер' . $suffix), 'на сторінці рейтингу одразу шаблонний псевдонім');
    $rs = $pdo->prepare('SELECT status FROM bv_nickname_reports WHERE id = :i');
    $rs->execute([':i' => $rid]);
    check($rs->fetchColumn() === 'done', 'скарга позначена розглянутою');
    check(page($g, $base . '/crm-bugville.php?view=leaderboard')['code'] !== 200 || !str_contains(page($g, $base . '/crm-bugville.php?view=leaderboard')['body'], 'Скарги на псевдоніми'),
        'CRM недоступна гостю');

    echo "cron-скрипт з браузера\n";
    $c = page($g, $base . '/cron/bugville_leaderboard.php');
    $c2 = page($g, $base . '/../cron/bugville_leaderboard.php');
    check($c['code'] === 404 && $c2['code'] === 404 && !str_contains($c['body'], 'snapshot'), 'cron/bugville_leaderboard.php з браузера — 404');
} finally {
    if ($keep) {
        $sessions = [];
        foreach ($jars as $j) {
            if (preg_match('/\t(PHPSESSID|[A-Za-z0-9_]*sess[A-Za-z0-9_]*)\t(\S+)$/mi', (string) @file_get_contents($j), $mm) === 1) {
                $sessions[] = ['jar' => $j, 'name' => $mm[1], 'value' => $mm[2]];
            }
        }
        file_put_contents($stateFile, json_encode(['users' => $users, 'jars' => $jars, 'sessions' => $sessions, 'top' => $second['id'] ?? null,
            'outside' => $outside['id'] ?? null]));
        echo "\nkept test data; state: $stateFile\n";
    } else {
        $cleanup($users);
        foreach ($jars as $j) {
            @unlink($j);
        }
    }
}
if (!$keep) {
    $in = implode(',', array_fill(0, max(1, count($users)), '?'));
    $st = $pdo->prepare("SELECT (SELECT COUNT(*) FROM users WHERE id IN ($in)) + (SELECT COUNT(*) FROM bv_players WHERE user_id IN ($in))
                         + (SELECT COUNT(*) FROM bv_leaderboard_snapshots WHERE snap_date BETWEEN ? AND ?) + (SELECT COUNT(*) FROM bv_nickname_reports WHERE reported_user_id IN ($in))");
    $ids = $users !== [] ? $users : [0];
    $st->execute(array_merge($ids, $ids, [E_FROM, E_TO], $ids));
    check((int) $st->fetchColumn() === 0, 'тестові дані видалено');
}

echo "\n" . ($total - $fails) . "/$total\n";
exit($fails === 0 ? 0 : 1);
