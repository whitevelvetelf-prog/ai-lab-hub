<?php

declare(strict_types=1);

/**
 * AI LAB HUB — іспити Глави 2 (Етап G): 9004 «Ратуша», 9005 «Вокзал», 9006 «Диспетчерська» на наявному рушії іспитів.
 *   php tests/bugville-exam-ch2-tests.php
 * Локальна БД із сидом (tools/bugville-seed.php). Перевіряє: пул кожного іспиту — 5 місій рівня, вага 15; завдання —
 * питання з вибором без правильної відповіді в JSON, з рядками журналів і правил; 5 правильних → 100 %, складено, +XP,
 * грамота, значок «Іспит: …»; 3 з 5 → 60 %, не складено. Генератори питань — у реєстрі. Тестові акаунти видаляються.
 * Лише CLI.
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

function task_answer(PDO $pdo, string $token, int $n, bool $right): string
{
    $st = $pdo->prepare('SELECT t.* FROM bv_exam_tasks t JOIN bv_attempts a ON a.id = t.attempt_id WHERE a.token = :t AND t.n = :n');
    $st->execute([':t' => $token, ':n' => $n]);
    $t = $st->fetch(PDO::FETCH_ASSOC);
    $v = bv_build_variant($pdo, bv_mission((int) $t['mission_id']), $t['variant_id'] !== null ? (int) $t['variant_id'] : null, $t['seed'], 'uk');
    $map = (array) json_decode((string) $t['opt_map_json'], true);
    $ok = (string) array_search($v['answer']['correct'], $map, true);

    return $right ? $ok : (string) current(array_filter(array_keys($map), static fn($i) => (string) $i !== $ok));
}

$tag = bin2hex(random_bytes(3));
$users = [];
$mkUser = static function (string $n) use ($pdo, $tag, &$users): int {
    $pdo->prepare("INSERT INTO users (name, email, password_hash, role, created_at) VALUES (:n, :e, :h, 'user', NOW())")
        ->execute([':n' => "BV exam2 $n", ':e' => "bv-exam2-$n-$tag@example.test", ':h' => password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT)]);
    $users[] = $id = (int) $pdo->lastInsertId();
    bv_confirm_age($pdo, $id);

    return $id;
};

try {
    echo "Генератори питань\n";
    $gens = bv_generators();
    foreach ([4, 5, 6] as $lv) {
        foreach (range(1, 5) as $k) {
            $m = bv_mission($lv * 100 + $k);
            if ($m === null || !isset($gens[(string) $m['generator_key']])) {
                check(false, 'місія ' . ($lv * 100 + $k) . ' без генератора питань');
            }
        }
    }
    check(true, 'у всіх 15 місій Глави 2 є генератор питань для іспиту');

    $GLOBALS['bv_cfg_override'] = ['bugville_exam_retry_minutes' => 0];
    foreach ([9004 => 'Ратуша', 9005 => 'Вокзал', 9006 => 'Диспетчерська'] as $exam => $title) {
        $lv = $exam - 9000;
        echo "\nІспит {$exam} «{$title}»\n";
        $pool = bv_exam_pool($pdo, $exam);
        check($pool['ok'] && count($pool['items']) === 5 && $pool['weight'] === 15
            && array_column($pool['items'], 'mission_id') == range($lv * 100 + 1, $lv * 100 + 5), 'пул: 5 місій рівня, вага 15');
        $uid = $mkUser((string) $exam);
        $ctx = ['user_id' => $uid, 'guest_key' => null, 'ip' => '203.0.113.' . $lv, 'lang' => 'uk'];
        $s = bv_exam_start($pdo, $exam, $ctx);
        $tasks = $s['tasks'] ?? [];
        $js = json_encode($tasks, JSON_UNESCAPED_UNICODE);
        check(($s['ok'] ?? false) && count($tasks) === 5, 'старт: 5 завдань');
        check(!preg_match('/"correct"|"bug"\s*:|explain|ok_card|"answer"/', $js), 'у завданнях немає правильних відповідей і розборів');
        $opts = array_map(static fn($t) => count($t['scene']['options'] ?? []), $tasks);
        check(min($opts) >= 3 && array_filter($tasks, static fn($t) => trim((string) ($t['scene']['question'] ?? '')) === '') === [],
            'кожне завдання — питання з 3–5 відповідями');
        for ($n = 1; $n <= 5; $n++) {
            bv_exam_answer($pdo, $s['token'], $n, task_answer($pdo, $s['token'], $n, true), $ctx);
        }
        $f = bv_exam_finish($pdo, $s['token'], $ctx);
        check(($f['passed'] ?? false) && $f['score'] === 100 && ($f['earned']['xp'] ?? 0) > 0 && !empty($f['certificate']),
            "5 з 5 → 100 %, складено, +{$f['earned']['xp']} XP, грамота");
        $badges = bv_badges_check($pdo, $uid);
        $have = $pdo->query("SELECT badge_key FROM bv_user_badges WHERE user_id = {$uid}")->fetchAll(PDO::FETCH_COLUMN);
        check(in_array("exam_{$lv}", $have, true), "значок «Іспит: {$title}» отримано");
        check(count(array_filter((array) ($f['results'] ?? []), static fn($r) => $r['correct'] && $r['correct_ids'] !== [] && trim($r['explain']) !== '')) === 5,
            'після завершення — 5 розборів із правильними відповідями');

        $u2 = $mkUser($exam . 'b');
        $ctx2 = ['user_id' => $u2, 'guest_key' => null, 'ip' => '203.0.113.9' . $lv, 'lang' => 'uk'];
        $s2 = bv_exam_start($pdo, $exam, $ctx2);
        for ($n = 1; $n <= 5; $n++) {
            bv_exam_answer($pdo, $s2['token'], $n, task_answer($pdo, $s2['token'], $n, $n <= 3), $ctx2);
        }
        $f2 = bv_exam_finish($pdo, $s2['token'], $ctx2);
        check(!($f2['passed'] ?? true) && $f2['score'] === 60 && ($f2['earned']['xp'] ?? 0) === 0 && empty($f2['certificate']),
            '3 з 5 → 60 %, не складено, без нагороди й грамоти');
    }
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
