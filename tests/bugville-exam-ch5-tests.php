<?php

declare(strict_types=1);

/**
 * AI LAB HUB — іспити Глави 5 (Етап S) на рушії іспитів, без HTTP:
 *   генератори питань 15 місій 1301–1505 (по 300 варіантів: 3–7 різних відповідей, рівно одна правильна, розбір і підказка);
 *   9113 «Телеграф», 9114 «Архів», 9115 «Фабрика» — пул 5 місій рівня, вага 15; 5 з 5 → складено, грамота, значок
 *   «Іспит: …» (exam_113…115); 3 з 5 → не складено.
 *   9120 «Middle Багвіля» — пул 30 місій (вага 60, потрібно 48); закритий до 6 іспитів 9110–9115; 16 завдань — по 8 з Глав 4 і 5
 *   без повторів; 12 з 16 (75 %) → не складено, повтор через 24 год; 13 з 16 (81 %) → +200 XP, +150 монет, грамота, значок.
 *   Підсумковий Junior 9010 не змінився: 45 місій Глав 1–3, 9 іспитів.
 *   php tests/bugville-exam-ch5-tests.php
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
        ->execute([':n' => "BV exam5 $n", ':e' => "bv-exam5-$n-$tag@example.test", ':h' => password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT)]);
    $users[] = $id = (int) $pdo->lastInsertId();
    bv_confirm_age($pdo, $id);

    return $id;
};
$ctxOf = static fn(int $uid, string $ip) => ['user_id' => $uid, 'guest_key' => null, 'ip' => $ip, 'lang' => 'uk'];

try {
    echo "Генератори питань\n";
    $gens = bv_generators();
    $ids = [];
    foreach ([13, 14, 15] as $lv) {
        foreach (range(1, 5) as $k) {
            $ids[] = $lv * 100 + $k;
        }
    }
    $missing = array_values(array_filter($ids, static fn($id) => bv_mission($id) === null || !isset($gens[(string) bv_mission($id)['generator_key']])));
    check($missing === [], 'у всіх 15 місій Глави 5 є генератор питань для іспиту' . ($missing ? ' (без: ' . implode(', ', $missing) . ')' : ''));
    foreach ($ids as $id) {
        $key = (string) bv_mission($id)['generator_key'];
        $bad = 0;
        $texts = [];
        for ($i = 0; $i < 300; $i++) {
            $v = $gens[$key]($pdo, new BvRng("ex5|{$id}|{$i}"), [], 'uk');
            $opts = array_column($v['payload']['options'], 'text');
            $ok = $v['answer']['correct'] ?? null;
            $oids = array_column($v['payload']['options'], 'id');
            if (count($opts) < 3 || count($opts) > 7 || count(array_unique($opts)) !== count($opts) || !in_array($ok, $oids, true)
                || trim($v['explain']['text']) === '' || trim($v['hint']['text']) === '' || trim($v['payload']['question']) === '') {
                $bad++;
            }
            $texts[$v['payload']['text'] . '|' . $v['payload']['question'] . '|' . implode('|', $opts) . '|'
                . implode('|', array_column($v['payload']['items'] ?? [], 'text'))] = true;
        }
        check($bad === 0 && count($texts) >= 30, "{$id} {$key}: 300 варіантів, хибних {$bad}, різних " . count($texts));
    }

    $GLOBALS['bv_cfg_override'] = ['bugville_exam_retry_minutes' => 0, 'bugville_starts_per_min_player' => 1000, 'bugville_starts_per_min_ip' => 1000,
        'bugville_checks_per_min_player' => 10000, 'bugville_checks_per_min_ip' => 10000];
    foreach ([9113 => 'Телеграф', 9114 => 'Архів', 9115 => 'Фабрика'] as $exam => $title) {
        $lv = $exam - 9100;
        echo "\nІспит {$exam} «{$title}»\n";
        check(bv_exam_id($lv) === $exam && (bv_exam_level($exam)['title'] ?? '') === $title, "рівень {$lv} → іспит {$exam}");
        $pool = bv_exam_pool($pdo, $exam);
        check($pool['ok'] && count($pool['items']) === 5 && $pool['weight'] === 15
            && array_column($pool['items'], 'mission_id') == range($lv * 100 + 1, $lv * 100 + 5), 'пул: 5 місій рівня, вага 15');
        $uid = $mkUser((string) $exam);
        $ctx = $ctxOf($uid, '203.0.113.' . $lv);
        $r = run_exam($pdo, $exam, $ctx, 5);
        $tasks = $r['start']['tasks'] ?? [];
        $js = json_encode($tasks, JSON_UNESCAPED_UNICODE);
        check(count($tasks) === 5, 'старт: 5 завдань' . (count($tasks) === 5 ? '' : ' — ' . json_encode($r['start'], JSON_UNESCAPED_UNICODE)));
        check(!preg_match('/"correct"|"bug"\s*:|explain|"answer"|"kinds"|"combos"|"cells"/', $js), 'у завданнях немає правильних відповідей і розборів');
        $f = $r['finish'] ?? [];
        check(($f['passed'] ?? false) && ($f['score'] ?? 0) === 100 && ($f['earned']['xp'] ?? 0) === 50 && !empty($f['certificate']), '5 з 5 → 100 %, складено, +50 XP, грамота');
        bv_badges_check($pdo, $uid);
        $have = $pdo->query("SELECT badge_key FROM bv_user_badges WHERE user_id = {$uid}")->fetchAll(PDO::FETCH_COLUMN);
        check(in_array('exam_' . ($exam - 9000), $have, true) && !in_array('exam_10', $have, true), "значок «Іспит: {$title}» (exam_" . ($exam - 9000) . '), не Junior');
        $cert = $pdo->query("SELECT exam_id FROM bv_certificates WHERE user_id = {$uid}")->fetchColumn();
        check((int) $cert === $exam, "грамота записана на іспит {$exam}");
        $u2 = $mkUser($exam . 'b');
        $f2 = run_exam($pdo, $exam, $ctxOf($u2, '203.0.113.9' . $lv), 3)['finish'] ?? [];
        check(!($f2['passed'] ?? true) && ($f2['score'] ?? 0) === 60 && empty($f2['certificate']), '3 з 5 → 60 %, не складено');
    }

    echo "\nПідсумковий іспит Junior не змінився\n";
    $pool = bv_exam_pool($pdo, BV_EXAM_FINAL);
    check($pool['ok'] && count($pool['items']) === 45 && max(array_column($pool['items'], 'mission_id')) === 905, 'пул 9010: ті самі 45 місій Глав 1–3');
    check(BV_EXAM_FINAL_NEEDS === range(9001, 9009), 'для Junior потрібні ті самі 9 іспитів рівнів');
    $badges = array_column(bv_badges_content(), 'title', 'key');
    check(($badges['level_13'] ?? '') === 'Телеграфіст' && ($badges['level_14'] ?? '') === 'Архіваріус' && ($badges['level_15'] ?? '') === 'Майстер конвеєра'
        && isset($badges['exam_113'], $badges['exam_114'], $badges['exam_115'], $badges['exam_120']) && count($badges) === 41, '7 нових значків, разом ' . count($badges));

    echo "\nПідсумковий іспит 9120 «Middle Багвіля»\n";
    $m = BV_EXAM_FINAL_MIDDLE;
    $pool = bv_exam_pool($pdo, $m);
    $poolIds = array_column($pool['items'], 'mission_id');
    check($m === 9120 && bv_exam_param($m) === 120 && $pool['ok'] && count($poolIds) === 30 && $pool['weight'] === 60 && $pool['need'] === 48
        && min($poolIds) === 1001 && max($poolIds) === 1505, 'пул: 30 місій Глав 4–5, вага 60 / потрібно 48');
    check(bv_exam_level($m)['title'] === 'Middle Багвіля' && array_map(static fn($k) => bv_exam_rule($m, $k), ['tasks', 'pass_percent', 'retry_minutes', 'xp', 'coins']) === [16, 80, 1440, 200, 150]
        && bv_exam_rule(BV_EXAM_FINAL, 'xp') === 150, 'правила: 16 завдань, 80 %, 24 год, 200 XP, 150 монет; Junior — як був');
    check(BV_EXAM_FINALS[$m]['needs'] === range(9110, 9115), 'потрібні 6 іспитів рівнів 9110–9115');
    $u = $mkUser('middle');
    $ctx = $ctxOf($u, '203.0.113.120');
    foreach (range(9110, 9114) as $ex) {
        run_exam($pdo, $ex, $ctx, 5);
    }
    $s5 = bv_exam_status($pdo, $u, $m);
    check(!bv_exam_open_for($pdo, $u, $m) && $s5['final'] && $s5['final_done'] === 5 && $s5['final_need'] === 6 && !$s5['unlocked'] && !bv_exam_open_for($pdo, null, $m), 'після 5 іспитів — ще закритий (5 з 6), гостю — теж');
    run_exam($pdo, 9115, $ctx, 5);
    check(bv_exam_open_for($pdo, $u, $m) && !bv_exam_open_for($pdo, $u, BV_EXAM_FINAL), 'після всіх 6 — відкритий без Junior; Junior лишається закритим');
    $fail = run_exam($pdo, $m, $ctx, 12);
    $token = $fail['start']['token'];
    $st = $pdo->prepare('SELECT t.mission_id FROM bv_exam_tasks t JOIN bv_attempts a ON a.id = t.attempt_id WHERE a.token = :t');
    $st->execute([':t' => $token]);
    $mids = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    check(count($mids) === 16 && count(array_unique($mids)) === 16 && count(array_filter($mids, static fn($x) => $x < 1300)) === 8, '16 завдань: по 8 з Глав 4 і 5, без повторів');
    check(!$fail['finish']['passed'] && $fail['finish']['score'] === 75 && empty($fail['finish']['certificate']), '12 з 16 → 75 %, не складено');
    $again = bv_exam_start($pdo, $m, $ctx);
    check(($again['error'] ?? '') === 'cooldown', 'повтор одразу — cooldown (24 год)');
    $pdo->exec("UPDATE bv_attempts SET finished_at = DATE_SUB(finished_at, INTERVAL 25 HOUR) WHERE user_id = {$u} AND mission_id = 9120");
    $ok = run_exam($pdo, $m, $ctx, 13)['finish'] ?? [];
    check(($ok['passed'] ?? false) && $ok['score'] === 81 && $ok['earned']['xp'] === 200 && $ok['earned']['coins'] === 150 && !empty($ok['certificate']), '13 з 16 → 81 %, складено, +200 XP, +150 монет, грамота');
    bv_badges_check($pdo, $u);
    $have = $pdo->query("SELECT badge_key FROM bv_user_badges WHERE user_id = {$u}")->fetchAll(PDO::FETCH_COLUMN);
    check(in_array('exam_120', $have, true) && !in_array('exam_10', $have, true), 'значок «Middle Багвіля», не Junior');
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
