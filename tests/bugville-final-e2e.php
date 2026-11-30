<?php

declare(strict_types=1);

/**
 * AI LAB HUB — наскрізний тест підсумкового іспиту Junior (9010, Глава 3, Етап K) через HTTP.
 *   php tests/bugville-final-e2e.php [http://ai-lab-hub.test]
 * Гість: сторінка bugville-exam.php?e=10 — замок і пропозиція акаунта 16+, exam_start → 403; e=11 → 404.
 * Акаунт без іспитів рівнів: замок «Складено: 0 з 9», exam_start → 403 locked.
 * Акаунт, що склав 9001–9009 (рушієм, напряму): сторінка іспиту, 15 завдань без відповідей у JSON, усі правильні →
 * 100 %, +150 XP, грамота; сторінка грамоти — «Грамота Junior». Тестові акаунти видаляються. Лише CLI.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$base = rtrim($argv[1] ?? 'http://ai-lab-hub.test', '/');
/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../app/bugville/bv-missions.php';
require_once __DIR__ . '/../app/bugville/bv-exam.php';
bv_load_missions($pdo);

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

/** @return array{code:int, body:string} */
function page(string $jar, string $url, ?array $post = null): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_TIMEOUT => 30,
        CURLOPT_USERAGENT => 'Mozilla/5.0 bugville-final-e2e']);
    if ($post !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    $body = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    unset($ch);

    return ['code' => $code, 'body' => $body];
}

/** @return array{code:int, json:array, raw:string} */
function api(string $base, string $jar, string $csrf, array $data): array
{
    $ch = curl_init($base . '/bv-api.php');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($data), CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-CSRF-Token: ' . $csrf, 'Origin: ' . $base]]);
    $raw = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    unset($ch);

    return ['code' => $code, 'json' => (array) json_decode($raw, true), 'raw' => $raw];
}

function csrf_of(string $html): string
{
    return preg_match('/name="csrf-token" content="([a-f0-9]{64})"/', $html, $m) === 1 ? $m[1]
        : (preg_match('/name="csrf" value="([a-f0-9]{64})"/', $html, $m2) === 1 ? $m2[1] : '');
}

/** Правильна відповідь n-го завдання (вибір або число). */
function right_answer(PDO $pdo, string $token, int $n): string
{
    $st = $pdo->prepare('SELECT t.* FROM bv_exam_tasks t JOIN bv_attempts a ON a.id = t.attempt_id WHERE a.token = :t AND t.n = :n');
    $st->execute([':t' => $token, ':n' => $n]);
    $t = $st->fetch(PDO::FETCH_ASSOC);
    $v = bv_build_variant($pdo, bv_mission((int) $t['mission_id']), $t['variant_id'] !== null ? (int) $t['variant_id'] : null, $t['seed'], 'uk');
    if (($v['answer']['type'] ?? '') === 'number') {
        return (string) $v['answer']['value'];
    }

    return (string) array_search($v['answer']['correct'], (array) json_decode((string) $t['opt_map_json'], true), true);
}

$tag = bin2hex(random_bytes(3));
$pass = 'E2e-' . bin2hex(random_bytes(6));
$users = [];
$jars = [];
$mkUser = static function (string $n) use ($pdo, $tag, $pass, &$users): array {
    $email = "bv-final-$n-$tag@example.test";
    $pdo->prepare("INSERT INTO users (name, email, password_hash, role, created_at) VALUES (:n, :e, :h, 'user', NOW())")
        ->execute([':n' => "BV final $n", ':e' => $email, ':h' => password_hash($pass, PASSWORD_DEFAULT)]);
    $users[] = $id = (int) $pdo->lastInsertId();
    bv_confirm_age($pdo, $id);

    return ['id' => $id, 'email' => $email];
};
$newJar = static function () use (&$jars): string {
    return $jars[] = (string) tempnam(sys_get_temp_dir(), 'bvf');
};
$login = static function (string $jar, array $u) use ($base, $pass): void {
    $p = page($jar, $base . '/login.php');
    page($jar, $base . '/login.php', ['csrf' => csrf_of($p['body']), 'email' => $u['email'], 'password' => $pass]);
};

try {
    echo "1. Гість\n";
    $g = $newJar();
    $p = page($g, $base . '/bugville-exam.php?e=10');
    check($p['code'] === 200 && str_contains($p['body'], 'Підсумковий іспит «Junior Багвіля»') && str_contains($p['body'], 'Створити акаунт')
        && !str_contains($p['body'], 'id="bv-exam"'), 'сторінка: замок і пропозиція акаунта 16+, без іспиту');
    check(page($g, $base . '/bugville-exam.php?e=11')['code'] === 404, 'e=11 — 404');
    $csrf = csrf_of($p['body']);
    $st = api($base, $g, $csrf, ['action' => 'exam_state', 'exam' => 9010]);
    check(($st['json']['ok'] ?? false) && ($st['json']['final'] ?? false) === true && ($st['json']['tasks'] ?? 0) === 15 && ($st['json']['pass_percent'] ?? 0) === 80,
        'exam_state: підсумковий, 15 завдань, 80 %');
    check(api($base, $g, $csrf, ['action' => 'exam_start', 'exam' => 9010])['code'] === 403, 'exam_start гостя — 403');

    echo "2. Акаунт без іспитів рівнів\n";
    $a = $mkUser('a');
    $ja = $newJar();
    $login($ja, $a);
    $p = page($ja, $base . '/bugville-exam.php?e=10');
    check(str_contains($p['body'], 'Складено: 0 з 9') && !str_contains($p['body'], 'id="bv-exam"'), 'замок «Складено: 0 з 9»');
    $r = api($base, $ja, csrf_of($p['body']), ['action' => 'exam_start', 'exam' => 9010]);
    check($r['code'] === 403 && ($r['json']['error'] ?? '') === 'locked', 'exam_start — 403 locked');

    echo "3. Акаунт, що склав усі 9 іспитів рівнів\n";
    $b = $mkUser('b');
    $GLOBALS['bv_cfg_override'] = ['bugville_starts_per_min_player' => 1000, 'bugville_starts_per_min_ip' => 1000,
        'bugville_checks_per_min_player' => 10000, 'bugville_checks_per_min_ip' => 10000];
    $ctx = ['user_id' => $b['id'], 'guest_key' => null, 'ip' => '203.0.113.210', 'lang' => 'uk'];
    foreach (range(9001, 9009) as $ex) {
        $s = bv_exam_start($pdo, $ex, $ctx);
        foreach ($s['tasks'] as $t) {
            bv_exam_answer($pdo, $s['token'], $t['n'], right_answer($pdo, $s['token'], $t['n']), $ctx);
        }
        bv_exam_finish($pdo, $s['token'], $ctx);
    }
    check(bv_exam_final_progress($pdo, $b['id']) === 9, 'складено 9 з 9 іспитів рівнів');
    $jb = $newJar();
    $login($jb, $b);
    $p = page($jb, $base . '/bugville-exam.php?e=10');
    check(str_contains($p['body'], 'data-exam="9010"') && str_contains($p['body'], '15 завдань') && str_contains($p['body'], '80%') && str_contains($p['body'], '24 год'),
        'сторінка іспиту: 15 завдань, 80 %, повтор через 24 год');
    $csrf = csrf_of($p['body']);
    $r = api($base, $jb, $csrf, ['action' => 'exam_start', 'exam' => 9010]);
    $tok = (string) ($r['json']['token'] ?? '');
    $tasks = (array) ($r['json']['tasks'] ?? []);
    check(($r['json']['ok'] ?? false) && count($tasks) === 15, 'старт: 15 завдань');
    check(!preg_match('/"correct"|explain|"answer"|bug_kinds|"kinds"/', $r['raw']), 'JSON старту без відповідей і розборів');
    $okAll = true;
    foreach ($tasks as $t) {
        for ($try = 0; $try < 3; $try++) {   // ліміт перевірок гравця за хвилину (рушій щойно склав 9 іспитів) — чекаємо наступну хвилину
            $x = api($base, $jb, $csrf, ['action' => 'exam_answer', 'token' => $tok, 'n' => $t['n'], 'answer' => right_answer($pdo, $tok, (int) $t['n'])]);
            if (($x['json']['error'] ?? '') !== 'rate_limited') {
                break;
            }
            sleep(61 - (int) date('s'));
        }
        $okAll = $okAll && ($x['json']['ok'] ?? false);
        if (!($x['json']['ok'] ?? false)) {
            echo '    ' . $x['raw'] . "
";
        }
    }
    check($okAll, '15 відповідей прийнято');
    $f = api($base, $jb, $csrf, ['action' => 'exam_finish', 'token' => $tok])['json'];
    check(($f['passed'] ?? false) && ($f['score'] ?? 0) === 100 && ($f['earned']['xp'] ?? 0) === 150 && ($f['earned']['coins'] ?? 0) === 100 && !empty($f['certificate']),
        'завершено: 100 %, +150 XP, +100 монет, грамота');
    $c = page($jb, $base . '/bugville-certificate.php?c=' . urlencode((string) ($f['certificate'] ?? '')));
    check($c['code'] === 200 && str_contains($c['body'], 'Грамота Junior') && str_contains($c['body'], 'підсумковий іспит') && str_contains($c['body'], 'Junior Багвіля'),
        'сторінка грамоти: «Грамота Junior»');
    check(page($ja, $base . '/bugville-certificate.php?c=' . urlencode((string) ($f['certificate'] ?? '')))['code'] === 404, 'чужа грамота — 404');
    $again = api($base, $jb, $csrf, ['action' => 'exam_state', 'exam' => 9010])['json'];
    check(($again['passed'] ?? false) && ($again['retry_at'] ?? null) !== null, 'стан: складено, наступна спроба — пізніше');
} catch (Throwable $e) {
    check(false, 'виняток: ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
} finally {
    foreach ($users as $id) {
        bv_delete_player_data($pdo, $id);
        $pdo->prepare('DELETE FROM users WHERE id = :id')->execute([':id' => $id]);
    }
    foreach ($jars as $j) {
        @unlink($j);
    }
}

echo "\nПеревірок: {$total}, збоїв: {$fails}\n";
exit($fails === 0 ? 0 : 1);
