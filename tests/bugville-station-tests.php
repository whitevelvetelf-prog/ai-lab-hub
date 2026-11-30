<?php

declare(strict_types=1);

/**
 * AI LAB HUB — тест Глави 2, Етап F (Рівень 5 «Вокзал», 6.4, 6.5) без БД: генератори 501–505, 604, 605 — публічний вигляд
 * без відповідей, правильний шлях (як гравець), хибні відповіді й пояснення, «ворота» каси (висновок лише після власної
 * перевірки), сміттєвий ввід, блокування; плюс світ (Глава 2 уся грабельна, порядок місій).
 *   php tests/bugville-station-tests.php
 * Лише CLI.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../app/bugville/bv-scene-play.php';
require_once __DIR__ . '/../app/bugville/bv-world.php';
require_once __DIR__ . '/bugville-unlock-helper.php';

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

/** Одна дія через clean + act потрібної сцени. [реакція|null (сміття), стан] */
function play(array $r, array $st, string $op, mixed $in): array
{
    $c = match ($r['type']) {
        'table_scene' => bv_table_clean($r, $op, $in), 'report_scene' => bv_report_clean($r, $op, $in), default => bv_kiosk_clean($r, $op, $in)};
    if ($c === null) {
        return [null, $st];
    }

    return match ($r['type']) {
        'table_scene' => bv_scene_table_act($r, $st, $op, $c), 'report_scene' => bv_scene_report_act($r, $st, $op, $c), default => bv_scene_kiosk_act($r, $st, $op, $c)};
}

/** Хибна відповідь, що не знаходить поломки. */
function miss(array $r, int $n): array
{
    if ($r['type'] === 'kiosk_scene') {
        $bad = array_values(array_diff(array_keys($r['cards']), [$r['ok_card']]));

        return ['verdict', ['card' => $bad[$n % count($bad)]]];
    }
    if ($r['type'] === 'table_scene') {
        $cells = array_map(static fn($c) => $c[0] . ':' . $c[1], $r['bug_defs'][0]['cells']);
        for ($k = $n; ; $k++) {
            $cand = [$k % count($r['rows']), ($k * 7) % count($r['cols'])];
            if (!in_array($cand[0] . ':' . $cand[1], $cells, true)) {
                return ['check', [$cand]];
            }
        }
    }
    $d = $r['bug_defs'][0];
    if ($r['mode'] === 'shot') {
        return ['shot', ['card' => ($d['card'] + 1 + $n % 3) % count($r['shots'])]];
    }
    $v = array_combine(array_column($r['slots'], 'key'), array_column($r['slots'], 'ok'));
    $s = $r['slots'][$n % count($r['slots'])];
    $v[$s['key']] = ($s['ok'] + 1) % count($s['options']);

    return ['build', $v];
}

$gens = [501 => 'kiosk_repro', 502 => 'table_env', 503 => 'report_shot', 504 => 'table_log', 505 => 'report_version', 604 => 'kiosk_retest',
    605 => 'report_feature'];
$N = 400;
foreach ($gens as $mid => $gen) {
    echo "\n== {$mid} {$gen} ({$N} варіантів) ==\n";
    $bad = ['shape' => 0, 'leak' => 0, 'text' => 0, 'solve' => 0, 'miss' => 0, 'lock' => 0, 'det' => 0, 'junk' => 0];
    $seen = [];
    for ($i = 0; $i < $N; $i++) {
        $seed = 'st' . $mid . '-' . $i;
        $r = bv_scene_rules($gen, $seed, $mid);
        if ($r === null || count($r['bugs']) !== 1 || $r['min_found'] !== 1) {
            $bad['shape']++;
            continue;
        }
        if (json_encode(bv_scene_rules($gen, $seed, $mid)) !== json_encode($r)) {
            $bad['det']++;
        }
        $pj = json_encode(bv_scene_public($r), JSON_UNESCAPED_UNICODE);
        if (preg_match('/ok_card|card_kinds|"fixed"|bug_defs|"cells"|"kinds"|"show"|"ok"\s*:/', $pj)) {
            $bad['leak']++;
        }
        if (preg_match('/\{[a-z]+\}|  |\s[,.]|undefined|«»|У [А-ЯІЇЄҐ][а-яіїєґʼ]+ (лише|вже)/u', $pj . json_encode($r['bug_defs'], JSON_UNESCAPED_UNICODE))) {
            $bad['text']++;
            if ($bad['text'] < 3) {
                echo '  text? ' . mb_substr($pj, 0, 300) . "\n";
            }
        }
        $st = bv_scene_initial_state($r);
        $won = false;
        foreach (bvt_moves($r) as [$op, $in]) {
            [$x, $st] = play($r, $st, $op, $in);
            $won = $won || ($x['result'] ?? '') === 'bug';
        }
        if (!$won || bv_scene_summary($r, $st)['found'] !== 1) {
            $bad['solve']++;
        }
        // хибні відповіді (для каси — після того, як «ворота» пройдено чесними діями)
        $st = bv_scene_initial_state($r);
        if ($r['type'] === 'kiosk_scene') {
            foreach (array_slice(bvt_moves($r), 0, -1) as [$op, $in]) {
                [, $st] = play($r, $st, $op, $in);
            }
        }
        for ($k = 0; $k < 6; $k++) {
            [$op, $in] = miss($r, $k);
            [$z, $st] = play($r, $st, $op, $in);
            if (($z['result'] ?? '') !== 'useless' || trim((string) ($z['text'] ?? '')) === '') {
                $bad['miss']++;
                break;
            }
        }
        $mv = bvt_moves($r);
        [$l] = play($r, $st, ...$mv[count($mv) - 1]);
        if (($l['locked'] ?? false) !== true || ($l['result'] ?? '') === 'bug') {
            $bad['lock']++;
        }
        $junk = $r['type'] === 'kiosk_scene' ? [['verdict', ['card' => 9]], ['verdict', ['card' => '0']], ['kiosk', ['do' => 'buy']],
            ['kiosk', ['do' => 'sell', 'values' => array_column($r['fields'], 'value', 'key')]], ['kiosk', ['do' => 'buy', 'values' => ['zz' => '1']]]]
            : ($r['type'] === 'table_scene' ? [['check', [[99, 0]]], ['check', [[0, 0], [0, 1], [1, 0], [1, 1]]]]
                : [[$r['mode'] === 'shot' ? 'shot' : 'build', ['card' => 99, 'x' => 1]]]);
        foreach ($junk as [$op, $in]) {
            [$j] = play($r, bv_scene_initial_state($r), $op, $in);
            if ($j !== null) {
                $bad['junk']++;
            }
        }
        $seen[$r['variant'] ?? ($r['type'] === 'table_scene' ? preg_replace('/№ \d/u', '№', $r['bug_defs'][0]['card']['title']) : $r['place'])] = true;
    }
    foreach ($bad as $k => $v) {
        check($v === 0, "{$k}: {$v}");
    }
    check(count($seen) >= 2, 'варіанти різні: ' . implode(', ', array_keys($seen)));
}

echo "\n== Каса: ворота й поведінка ==\n";
for ($i = 0, $r = null; $i < 50; $i++) {
    $r = bv_scene_rules('kiosk_repro', 'kx' . $i, 501);
    if ($r['variant'] === 'extra') {
        break;
    }
}
$st = bv_scene_initial_state($r);
[$x, $st] = play($r, $st, 'verdict', ['card' => $r['ok_card']]);
check($x['result'] === 'info' && str_contains($x['text'], 'Спершу викличте поломку'), '5.1: висновок до відтворення — підказка, не зарахування');
[$x, $st] = play($r, $st, 'kiosk', ['do' => 'buy', 'values' => ['a' => '1']]);
check(empty($x['repro']) && str_contains(implode(' ', $x['receipt']), 'Надруковано: 1 квиток'), '5.1: один квиток — без поломки');
[$x, $st] = play($r, $st, 'kiosk', ['do' => 'buy', 'values' => ['a' => (string) $r['max']]]);
check(!empty($x['repro']) && str_contains(implode(' ', $x['receipt']), 'Надруковано: ' . ($r['max'] + 1)), '5.1: на межі — зайвий квиток (поломку відтворено)');
[$x, $st] = play($r, $st, 'kiosk', ['do' => 'plus', 'f' => 'a', 'values' => ['a' => (string) $r['max']]]);
check($x['values']['a'] === (string) $r['max'] && str_contains($x['text'], 'Більше'), '5.1: «+» не пускає за межу');
[$x, $st] = play($r, $st, 'kiosk', ['do' => 'buy', 'values' => ['a' => 'abc']]);
check($x['result'] === 'info' && str_contains($x['text'], 'числом'), '5.1: літери — «введіть числом»');

for ($i = 0, $fixedSeen = [], $r = null; $i < 300; $i++) {
    $r = bv_scene_rules('kiosk_retest', 'kr' . $i, 604);
    $fixedSeen[$r['variant'] . ($r['fixed'] ? ':fixed' : ':bug')] = true;
}
ksort($fixedSeen);
check(count($fixedSeen) === 4, '6.4: обидва види й обидва результати трапляються: ' . implode(', ', array_keys($fixedSeen)));
for ($i = 0; $i < 100; $i++) {
    $r = bv_scene_rules('kiosk_retest', 'kz' . $i, 604);
    if ($r['variant'] === 'zero' && !$r['fixed']) {
        break;
    }
}
$st = bv_scene_initial_state($r);
[$x, $st] = play($r, $st, 'kiosk', ['do' => 'buy', 'values' => ['a' => '0']]);
check($x['result'] === 'info' && str_contains($x['text'], 'від 1'), '6.4: 0 справді виправлено');
[$x, $st] = play($r, $st, 'verdict', ['card' => $r['ok_card']]);
check($x['result'] === 'info' && str_contains($x['text'], '−1'), '6.4: висновок без перевірки сусідів — підказка «перевірте й −1»');
[$x, $st] = play($r, $st, 'kiosk', ['do' => 'buy', 'values' => ['a' => '−2']]);
check(!empty($x['repro']) && str_contains(implode(' ', $x['receipt']), 'Повернено'), '6.4: мінус досі проходить (знак «−» теж)');
for ($i = 0; $i < 100; $i++) {
    $r = bv_scene_rules('kiosk_retest', 'km' . $i, 604);
    if ($r['variant'] === 'max' && !$r['fixed']) {
        break;
    }
}
$st = bv_scene_initial_state($r);
[$x, $st] = play($r, $st, 'kiosk', ['do' => 'plus', 'f' => 'a', 'values' => ['a' => (string) $r['max']]]);
check($x['values']['a'] === (string) ($r['max'] + 1) && !empty($x['repro']), '6.4: «+» перескакує межу, яку стереже поле');

echo "\n== Світ: Глава 2 ==\n";
bv_world(true);
bv_register_world_missions();
$all = bv_world_missions();
foreach ($gens as $mid => $gen) {
    check($all[$mid]['scene_gen'] === $gen && bv_world_playable($mid), "{$mid} — {$all[$mid]['scene']}, грабельна");
}
$ch2 = array_filter($all, static fn($m) => $m['chapter'] === 2);
check(count(array_filter($ch2, static fn($m) => bv_world_playable($m['id']))) === 15, 'Глава 2: усі 15 місій грабельні');
$ch1 = array_keys(array_filter($all, static fn($m) => $m['chapter'] === 1));
$wp = bv_world_progress(array_fill_keys(array_merge($ch1, [401, 402, 403, 404, 405]), 3));
check($wp['next'] === 501 && $wp['levels'][5]['open'] === true && $wp['levels'][6]['open'] === false, 'після 4.5 наступна 5.1: Рівень 5 відкрито, 6 — ні');
check(bv_world_next_playable(405) === 501 && bv_world_next_playable(505) === 601 && bv_world_next_playable(603) === 604
    && bv_world_next_playable(605) === 701, '«Наступна місія»: 4.5 → 5.1, 5.5 → 6.1, 6.3 → 6.4, після 6.5 — 7.1 (Глава 3)');

echo "\nПеревірок: {$total}, збоїв: {$fails}\n";
exit($fails === 0 ? 0 : 1);
