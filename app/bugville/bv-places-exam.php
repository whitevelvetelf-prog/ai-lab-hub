<?php

declare(strict_types=1);

/**
 * Багвіль «30 місць»: іспит Junior (assets/js/bugville-places/exam.js) — збереження в акаунті.
 * Таблиці — database/bugville_exam.sql. Завдання перевіряє браузер; сервер перевіряє, що результат можливий:
 * типи, межі, сума балів і умова складання. Балів рейтингу й XP іспит не дає. Старі іспити (bv-exam.php) — окремо.
 */

require_once __DIR__ . '/bv-player.php';

/** Завдання іспиту. Має збігатися з X у exam.js (tests/bugville-junior-tests.php). */
const BVX_TASKS = ['form', 'edge', 'group', 'report', 'sev', 'kind', 'reqs', 'table', 'net', 'sql'];
const BVX_KEY_TASKS = ['form', 'report'];
const BVX_PASS = 75;
const BVX_KEY_MIN = 6;

function bvx_ready(PDO $pdo): bool
{
    try {
        $pdo->query('SELECT 1 FROM bv_place_exam LIMIT 0');
        $pdo->query('SELECT 1 FROM bv_place_exam_results LIMIT 0');

        return true;
    } catch (Throwable) {
        return false;
    }
}

/** Результат із браузера → перевірений, або null — неможливий. @return array{total:int, points:array<string,float>, passed:bool}|null */
function bvx_check(array $r): ?array
{
    $p = $r['points'] ?? null;
    if (($r['level'] ?? null) !== 'junior' || !is_int($r['total'] ?? null) || !is_bool($r['passed'] ?? null) || !is_array($p)
        || count($p) !== count(BVX_TASKS) || array_diff(BVX_TASKS, array_keys($p)) !== []) {
        return null;
    }
    $points = [];
    foreach (BVX_TASKS as $k) {
        $v = $p[$k];
        if ((!is_int($v) && !is_float($v)) || $v < 0 || $v > 10 || abs($v * 10 - round($v * 10)) > 1e-6) {
            return null;   // бали завдання — від 0 до 10 з одним знаком після коми
        }
        $points[$k] = round((float) $v, 1);
    }
    // У браузері total = Math.round(сума); рівно ,5 через похибку дробів могло округлитися в будь-який бік.
    if ($r['total'] < 0 || $r['total'] > 100 || abs($r['total'] - array_sum($points)) > 0.5 + 1e-6) {
        return null;
    }
    $passed = $r['total'] >= BVX_PASS;
    foreach (BVX_KEY_TASKS as $k) {
        $passed = $passed && $points[$k] >= BVX_KEY_MIN;
    }

    return $passed === $r['passed'] ? ['total' => $r['total'], 'points' => $points, 'passed' => $passed] : null;
}

/** @return array<string,int> пройдені тренування: лише відомі завдання */
function bvx_train(mixed $v): array
{
    $v = is_string($v) ? json_decode($v, true) : $v;
    $out = [];
    foreach (BVX_TASKS as $k) {
        if (is_array($v) && in_array($v[$k] ?? null, [1, true], true)) {
            $out[$k] = 1;
        }
    }

    return $out;
}

/** S.exam для гри; passed — мілісекунди (як у браузері), 0 — ще не складено. null — таблиць іспиту немає. */
function bvx_state(PDO $pdo, int $uid): ?array
{
    try {
        $st = $pdo->prepare('SELECT train_json, best, tries, passed_at FROM bv_place_exam WHERE user_id = :u');
        $st->execute([':u' => $uid]);
        $r = $st->fetch(PDO::FETCH_ASSOC) ?: ['train_json' => '', 'best' => 0, 'tries' => 0, 'passed_at' => null];
    } catch (Throwable) {
        return null;
    }

    return ['train' => (object) bvx_train($r['train_json']), 'best' => (int) $r['best'], 'tries' => (int) $r['tries'],
        'passed' => $r['passed_at'] === null ? 0 : 1000 * (int) strtotime($r['passed_at'] . ' UTC')];
}

/** Змінює рядок гравця під замком: $change(рядок) → нові train, best, tries, passed_at або null — без змін. */
function bvx_update(PDO $pdo, int $uid, callable $change): void
{
    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT IGNORE INTO bv_place_exam (user_id, created_at, updated_at) VALUES (:u, :t, :t2)')
            ->execute([':u' => $uid, ':t' => bv_now(), ':t2' => bv_now()]);
        $st = $pdo->prepare('SELECT train_json, best, tries, passed_at FROM bv_place_exam WHERE user_id = :u FOR UPDATE');
        $st->execute([':u' => $uid]);
        $r = (array) $st->fetch(PDO::FETCH_ASSOC);
        $new = $change(['train' => bvx_train($r['train_json']), 'best' => (int) $r['best'], 'tries' => (int) $r['tries'], 'passed_at' => $r['passed_at']]);
        if ($new !== null) {
            $pdo->prepare('UPDATE bv_place_exam SET train_json = :tr, best = :b, tries = :n, passed_at = :p, updated_at = :t WHERE user_id = :u')
                ->execute([':tr' => (string) json_encode((object) $new['train']), ':b' => $new['best'], ':n' => $new['tries'],
                    ':p' => $new['passed_at'], ':t' => bv_now(), ':u' => $uid]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function bvx_save_train(PDO $pdo, int $uid, array $train): void
{
    bvx_update($pdo, $uid, static fn(array $r): array => ['train' => $r['train'] + bvx_train($train)] + $r);
}

/** @return array{ok:bool, error?:string, duplicate?:bool, passed?:bool} */
function bvx_save_result(PDO $pdo, int $uid, string $key, array $result): array
{
    $c = bvx_check($result);
    if ($c === null || preg_match('/^[0-9a-f]{32}$/D', $key) !== 1) {
        return ['ok' => false, 'error' => 'bad_result'];
    }
    $dup = false;
    bvx_update($pdo, $uid, static function (array $r) use ($pdo, $uid, $key, $c, &$dup): ?array {
        $st = $pdo->prepare('INSERT IGNORE INTO bv_place_exam_results (user_id, result_key, total, points_json, passed, created_at) VALUES (:u, :k, :s, :p, :ok, :t)');
        $st->execute([':u' => $uid, ':k' => $key, ':s' => $c['total'], ':p' => (string) json_encode($c['points']), ':ok' => $c['passed'] ? 1 : 0, ':t' => bv_now()]);
        if ($st->rowCount() !== 1) {
            $dup = true;

            return null;
        }

        return ['train' => $r['train'], 'best' => max($r['best'], $c['total']), 'tries' => $r['tries'] + 1,
            'passed_at' => $r['passed_at'] ?? ($c['passed'] ? bv_now() : null)];
    });

    return ['ok' => true, 'duplicate' => $dup, 'passed' => $c['passed']];
}

/**
 * Прогрес гостя додається до акаунта: тренування разом, best — найбільший, tries — більше з двох, passed — найраніша дата.
 * Повторний виклик нічого не змінює. @return array{ok:bool, error?:string}
 */
function bvx_merge(PDO $pdo, int $uid, array $g): array
{
    $g += ['train' => [], 'best' => 0, 'tries' => 0, 'passed' => 0];
    if (!is_array($g['train']) || !is_int($g['best']) || !is_int($g['tries']) || !is_int($g['passed'])
        || $g['best'] < 0 || $g['best'] > 100 || $g['tries'] < 0 || $g['tries'] > 100000 || $g['passed'] < 0
        || ($g['best'] > 0 && $g['tries'] < 1) || ($g['passed'] > 0 && $g['best'] < BVX_PASS)) {
        return ['ok' => false, 'error' => 'impossible'];
    }
    $at = null;
    if ($g['passed'] > 0) {   // годинник пристрою міг помилятися: дата до появи іспиту чи з майбутнього — це «зараз»
        $s = intdiv($g['passed'], 1000);
        $at = $s < gmmktime(0, 0, 0, 12, 26, 2026) || $s > time() ? bv_now() : gmdate('Y-m-d H:i:s', $s);
    }
    bvx_update($pdo, $uid, static fn(array $r): array => ['train' => $r['train'] + bvx_train($g['train']), 'best' => max($r['best'], $g['best']),
        'tries' => max($r['tries'], $g['tries']), 'passed_at' => $r['passed_at'] !== null && $at !== null ? min($r['passed_at'], $at) : ($r['passed_at'] ?? $at)]);

    return ['ok' => true];
}
