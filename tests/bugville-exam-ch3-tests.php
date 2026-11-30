<?php

declare(strict_types=1);

/**
 * AI LAB HUB — іспити Глави 3 (Етап K) на рушії іспитів, без HTTP:
 *   9007 «Пекарня», 9008 «Ярмарок», 9009 «Вежа» — пул 5 місій рівня, вага 15; 5 завдань із вибором без правильної відповіді
 *   в JSON; 5 з 5 → складено, грамота, значок «Іспит: …»; 3 з 5 → не складено.
 *   9010 «Junior Багвіля» — пул 45 місій (вага 45 = 3 × 15); закритий, доки не складено всі 9 іспитів рівнів (гравець справді
 *   складає 9001–9009); 15 завдань — по 5 з кожної глави, без повторів; 12 з 15 → 80 %, складено, +150 XP, +100 монет,
 *   грамота й значок «Junior Багвіля»; 11 з 15 → не складено; повтор — через 24 год (cooldown).
 *   php tests/bugville-exam-ch3-tests.php
 * Локальна БД із сидом (tools/bugville-seed.php). Тестові акаунти видаляються. Лише CLI.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../app/bugville/bv-missions.php';
require_once __DIR__ . '/../app/bugville/bv-exam.php';
require_once __DIR__ . '/../app/bugville/bv-progress.php';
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

/** Правильна чи хибна відповідь на n-те завдання: вибір (single / multi) або число (Глава 1). */
function task_answer(PDO $pdo, string $token, int $n, bool $right): mixed
{
    $st = $pdo->prepare('SELECT t.* FROM bv_exam_tasks t JOIN bv_attempts a ON a.id = t.attempt_id WHERE a.token = :t AND t.n = :n');
    $st->execute([':t' => $token, ':n' => $n]);
    $t = $st->fetch(PDO::FETCH_ASSOC);
    $v = bv_build_variant($pdo, bv_mission((int) $t['mission_id']), $t['variant_id'] !== null ? (int) $t['variant_id'] : null, $t['seed'], 'uk');
    $map = (array) json_decode((string) $t['opt_map_json'], true);
    $type = (string) ($v['answer']['type'] ?? '');
    if ($type === 'number') {
        $val = (float) $v['answer']['value'];

        return (string) ($right ? $val : $val + 1000);
    }
    if ($type === 'multi') {
        $want = array_map('strval', (array) $v['answer']['correct']);
        $ids = array_map('strval', array_keys(array_filter($map, static fn($i) => in_array((string) $i, $want, true))));

        return $right ? $ids : [array_values(array_diff(array_map('strval', array_keys($map)), $ids))[0] ?? $ids[0]];
    }
    $ok = (string) array_search($v['answer']['correct'], $map, true);

    return $right ? $ok : (string) current(array_filter(array_keys($map), static fn($i) => (string) $i !== $ok));
}

/** Іспит від старту до завершення: перші $right відповідей правильні. */
function run_exam(PDO $pdo, int $exam, array $ctx, int $right): array
{
    $s = bv_exam_start($pdo, $exam, $ctx);
    if (!($s['ok'] ?? false)) {
        return ['start' => $s];
    }
    foreach ($s['tasks'] as $t) {
        bv_exam_answer($pdo, $s['token'], $t['n'], task_answer($pdo, $s['token'], $t['n'], $t['n'] <= $right), $ctx);
    }

    return ['start' => $s, 'finish' => bv_exam_finish($pdo, $s['token'], $ctx)];
}

$tag = bin2hex(random_bytes(3));
$users = [];
$mkUser = static function (string $n) use ($pdo, $tag, &$users): int {
    $pdo->prepare("INSERT INTO users (name, email, password_hash, role, created_at) VALUES (:n, :e, :h, 'user', NOW())")
        ->execute([':n' => "BV exam3 $n", ':e' => "bv-exam3-$n-$tag@example.test", ':h' => password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT)]);
    $users[] = $id = (int) $pdo->lastInsertId();
    bv_confirm_age($pdo, $id);

    return $id;
};
$ctxOf = static fn(int $uid, string $ip) => ['user_id' => $uid, 'guest_key' => null, 'ip' => $ip, 'lang' => 'uk'];

try {
    echo "Генератори питань\n";
    $gens = bv_generators();
    $missing = [];
    foreach ([7, 8, 9] as $lv) {
        foreach (range(1, 5) as $k) {
            $m = bv_mission($lv * 100 + $k);
            if ($m === null || !isset($gens[(string) $m['generator_key']])) {
                $missing[] = $lv * 100 + $k;
            }
        }
    }
    check($missing === [], 'у всіх 15 місій Глави 3 є генератор питань для іспиту' . ($missing ? ' (без: ' . implode(', ', $missing) . ')' : ''));

    $GLOBALS['bv_cfg_override'] = ['bugville_exam_retry_minutes' => 0, 'bugville_starts_per_min_player' => 1000, 'bugville_starts_per_min_ip' => 1000,
        'bugville_checks_per_min_player' => 10000, 'bugville_checks_per_min_ip' => 10000];
    foreach ([9007 => 'Пекарня', 9008 => 'Ярмарок', 9009 => 'Вежа'] as $exam => $title) {
        $lv = $exam - 9000;
        echo "\nІспит {$exam} «{$title}»\n";
        $pool = bv_exam_pool($pdo, $exam);
        check($pool['ok'] && count($pool['items']) === 5 && $pool['weight'] === 15
            && array_column($pool['items'], 'mission_id') == range($lv * 100 + 1, $lv * 100 + 5), 'пул: 5 місій рівня, вага 15');
        $uid = $mkUser((string) $exam);
        $ctx = $ctxOf($uid, '203.0.113.' . $lv);
        $r = run_exam($pdo, $exam, $ctx, 5);
        $tasks = $r['start']['tasks'] ?? [];
        $js = json_encode($tasks, JSON_UNESCAPED_UNICODE);
        check(count($tasks) === 5, 'старт: 5 завдань');
        check(!preg_match('/"correct"|"bug"\s*:|explain|"answer"|"kinds"|bug_kinds/', $js), 'у завданнях немає правильних відповідей і розборів');
        $opts = array_map(static fn($t) => count($t['scene']['options'] ?? []), $tasks);
        check(min($opts) >= 2 && array_filter($tasks, static fn($t) => trim((string) ($t['scene']['question'] ?? '')) === '') === [], 'кожне завдання — питання з вибором');
        $f = $r['finish'];
        check(($f['passed'] ?? false) && $f['score'] === 100 && ($f['earned']['xp'] ?? 0) === 50 && !empty($f['certificate']), '5 з 5 → 100 %, складено, +50 XP, грамота');
        bv_badges_check($pdo, $uid);
        $have = $pdo->query("SELECT badge_key FROM bv_user_badges WHERE user_id = {$uid}")->fetchAll(PDO::FETCH_COLUMN);
        check(in_array("exam_{$lv}", $have, true), "значок «Іспит: {$title}» отримано");
        $u2 = $mkUser($exam . 'b');
        $f2 = run_exam($pdo, $exam, $ctxOf($u2, '203.0.113.9' . $lv), 3)['finish'];
        check(!($f2['passed'] ?? true) && $f2['score'] === 60 && empty($f2['certificate']), '3 з 5 → 60 %, не складено');
    }

    echo "\nПідсумковий іспит 9010 «Junior Багвіля»\n";
    $pool = bv_exam_pool($pdo, BV_EXAM_FINAL);
    check($pool['ok'] && count($pool['items']) === 45 && $pool['weight'] === 45 && $pool['need'] === 45, 'пул: 45 місій, вага 45 = 3 × 15');
    check(bv_exam_level(BV_EXAM_FINAL)['title'] === 'Junior Багвіля' && bv_exam_tasks_count(BV_EXAM_FINAL) === 15 && bv_exam_rule(BV_EXAM_FINAL, 'pass_percent') === 80
        && bv_exam_rule(BV_EXAM_FINAL, 'retry_minutes') === 1440 && bv_exam_tasks_count(9001) === 5, 'правила: 15 завдань, 80 %, повтор 24 год; іспити рівнів — як були');
    $j = $mkUser('junior');
    $ctx = $ctxOf($j, '203.0.113.200');
    check(!bv_exam_open_for($pdo, $j, BV_EXAM_FINAL) && !bv_exam_open_for($pdo, null, BV_EXAM_FINAL), 'закритий: новий акаунт і гість');
    foreach (range(9001, 9008) as $ex) {
        run_exam($pdo, $ex, $ctx, 5);
    }
    $st = bv_exam_status($pdo, $j, BV_EXAM_FINAL);
    check(!bv_exam_open_for($pdo, $j, BV_EXAM_FINAL) && $st['final_done'] === 8 && $st['unlocked'] === false && $st['tasks'] === 15, 'після 8 іспитів рівнів — ще закритий (8 з 9)');
    run_exam($pdo, 9009, $ctx, 5);
    check(bv_exam_open_for($pdo, $j, BV_EXAM_FINAL) && bv_exam_status($pdo, $j, BV_EXAM_FINAL)['unlocked'] === true, 'після всіх 9 — відкритий');

    $GLOBALS['bv_cfg_override']['bugville_exam_retry_minutes'] = 60;   // іспитам рівнів; підсумковий має власні 24 год
    $fail = run_exam($pdo, BV_EXAM_FINAL, $ctx, 11);
    $tasks = $fail['start']['tasks'] ?? [];
    $ms = $pdo->query("SELECT t.mission_id FROM bv_exam_tasks t JOIN bv_attempts a ON a.id = t.attempt_id WHERE a.token = " . $pdo->quote($fail['start']['token']) . ' ORDER BY t.n')
        ->fetchAll(PDO::FETCH_COLUMN);
    $chs = array_count_values(array_map(static fn($m) => intdiv((int) $m, 100) <= 3 ? 1 : (intdiv((int) $m, 100) <= 6 ? 2 : 3), $ms));
    check(count($tasks) === 15 && count(array_unique($ms)) === 15 && $chs == [1 => 5, 2 => 5, 3 => 5], '15 завдань, без повторів, по 5 з кожної глави');
    $f = $fail['finish'];
    check(!($f['passed'] ?? true) && $f['score'] === 73 && empty($f['certificate']) && ($f['earned']['xp'] ?? 0) === 0, '11 з 15 → 73 %, не складено, без нагороди');
    $again = bv_exam_start($pdo, BV_EXAM_FINAL, $ctx);
    $wait = isset($again['retry_at']) ? strtotime($again['retry_at'] . ' UTC') - time() : 0;
    check(($again['error'] ?? '') === 'cooldown' && $wait > 23 * 3600 && $wait <= 24 * 3600, 'повтор — лише через 24 год (' . round($wait / 3600, 1) . ' год)');
    $pdo->prepare("UPDATE bv_attempts SET finished_at = DATE_SUB(finished_at, INTERVAL 25 HOUR) WHERE user_id = :u AND mission_id = 9010")->execute([':u' => $j]);

    $xp0 = bv_totals($pdo, $j)['xp'];
    $pass = run_exam($pdo, BV_EXAM_FINAL, $ctx, 12)['finish'];
    check(($pass['passed'] ?? false) && $pass['score'] === 80 && ($pass['earned'] ?? []) == ['xp' => 150, 'stars' => 0, 'coins' => 100] && !empty($pass['certificate']),
        '12 з 15 → 80 %, складено, +150 XP, +100 монет, грамота');
    check(bv_totals($pdo, $j)['xp'] - $xp0 === 150, 'XP у журналі +150');
    $new = array_column(bv_badges_check($pdo, $j), 'title');
    $have = $pdo->query("SELECT badge_key FROM bv_user_badges WHERE user_id = {$j}")->fetchAll(PDO::FETCH_COLUMN);
    check(in_array('exam_10', $have, true) && in_array('Junior Багвіля', $new, true), 'значок «Junior Багвіля»');
    $cert = $pdo->query("SELECT exam_id, score FROM bv_certificates WHERE user_id = {$j} AND exam_id = 9010")->fetch(PDO::FETCH_ASSOC);
    check($cert !== false && (int) $cert['score'] === 80, 'грамота Junior у bv_certificates (9010, 80 %)');
    $st = bv_exam_status($pdo, $j, BV_EXAM_FINAL);
    check($st['passed'] && $st['certificate'] === $pass['certificate'] && $st['final'] === true, 'стан: складено, код грамоти');
} catch (Throwable $e) {
    check(false, 'виняток: ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
} finally {
    foreach ($users as $id) {
        bv_delete_player_data($pdo, $id);
        $pdo->prepare('DELETE FROM users WHERE id = :id')->execute([':id' => $id]);
    }
}

echo "\nПеревірок: {$total}, збоїв: {$fails}\n";
exit($fails === 0 ? 0 : 1);
