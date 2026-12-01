<?php

declare(strict_types=1);

/**
 * AI LAB HUB — тест сцени «Скринька звітів» (report_scene, Глава 2, Етап D): правила варіантів 4.1, 4.3, 4.4, 4.5
 * (app/bugville/bv-scene-report.php) без БД — генератори, публічний вигляд без відповідей, правильний розв'язок,
 * пастки, блокування після max_wrong; плюс світ (Глава 2 відкривається після 3.5).
 *   php tests/bugville-reports-tests.php
 * Лише CLI.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../app/bugville/bv-scene-play.php';
require_once __DIR__ . '/../app/bugville/bv-world.php';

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

/** Правильна дія для варіанта (як її зробив би гравець, що все зрозумів). */
function solve(array $r): array
{
    $d = $r['bug_defs'][0];

    return match ($r['mode']) {
        'fix' => ['fix', ['line' => $d['line'], 'card' => $d['card']]],
        'split' => ['split', $d['lines']],
        default => ['build', array_column(array_map(static fn($s) => ['k' => $s['key'], 'v' => $s['ok']], $r['slots']), 'v', 'k')],
    };
}

/** Хибна дія (інший рядок / не та картка / не ті рядки / не той варіант). */
function miss(array $r, int $n): array
{
    $d = $r['bug_defs'][0];
    if ($r['mode'] === 'fix') {
        return $n % 2 === 0 ? ['fix', ['line' => ($d['line'] + 1) % count($r['lines']), 'card' => $d['card']]]
            : ['fix', ['line' => $d['line'], 'card' => ($d['card'] + 1) % count($r['cards'])]];
    }
    if ($r['mode'] === 'split') {
        return $n % 2 === 0 ? ['split', [0]] : ['split', array_slice($d['lines'], 0, 1)];
    }
    $v = solve($r)[1];
    $k = $r['slots'][$n % count($r['slots'])];
    $v[$k['key']] = ($k['ok'] + 1) % count($k['options']);

    return ['build', $v];
}

$gens = [401 => 'report_title', 403 => 'report_result', 404 => 'report_issue', 405 => 'report_build'];
$N = 600;
foreach ($gens as $mid => $gen) {
    echo "\n== {$mid} {$gen} ({$N} варіантів) ==\n";
    $bad = ['shape' => 0, 'leak' => 0, 'text' => 0, 'dup' => 0, 'solve' => 0, 'miss' => 0, 'lock' => 0, 'det' => 0, 'clean' => 0];
    $kinds = [];
    for ($i = 0; $i < $N; $i++) {
        $seed = 'rt' . $mid . '-' . $i;
        $r = bv_scene_rules($gen, $seed, $mid);
        if ($r === null || $r['type'] !== 'report_scene' || count($r['bugs']) !== 1 || $r['min_found'] !== 1) {
            $bad['shape']++;
            continue;
        }
        $kinds[$r['place']] = true;
        if (json_encode(bv_scene_rules($gen, $seed, $mid)) !== json_encode($r)) {
            $bad['det']++;
        }
        // Публічний вигляд: без правильних індексів, видів пасток і карток знахідки.
        $pub = bv_scene_public($r);
        $pj = json_encode($pub, JSON_UNESCAPED_UNICODE);
        if (isset($pub['bug_defs']) || str_contains($pj, '"ok"') || str_contains($pj, '"kinds"') || str_contains($pj, '"show"')
            || str_contains($pj, '"line"') || isset($pub['hints']) && !is_int($pub['hints']) || str_contains($pj, 'split_title')) {
            $bad['leak']++;
        }
        // Тексти: без незаповнених шаблонів і подвійних пробілів; усі варіанти на вибір різні; зіпсований рядок — не серед карток.
        $texts = array_merge(array_column($r['lines'], 'text'), $r['facts'], $r['cards'] ?? [], [$r['story'] ?? '']);
        foreach ($r['slots'] ?? [] as $s) {
            $texts = array_merge($texts, $s['options']);
            if (count(array_unique($s['options'])) !== count($s['options'])) {
                $bad['dup']++;
            }
        }
        foreach ($texts as $t) {
            if (preg_match('/\{|\}|\s{2}|\s[,.]|\$/u', (string) $t) === 1) {
                $bad['text']++;
                echo "    text: {$t}\n";
                break;
            }
        }
        if ($r['mode'] === 'fix') {
            $d = $r['bug_defs'][0];
            if (count(array_unique($r['cards'])) !== count($r['cards']) || in_array($r['lines'][$d['line']]['text'], $r['cards'], true)) {
                $bad['dup']++;
            }
        }
        if ($r['mode'] === 'split') {
            $l = $r['bug_defs'][0]['lines'];
            if (in_array(0, $l, true) || count($l) < 2 || count($l) > 3 || $r['lines'][0]['label'] !== 'Заголовок') {
                $bad['shape']++;
            }
        }
        // Правильний розв'язок → знахідка; повтор після знахідки — info.
        $st = bv_scene_initial_state($r);
        [$op, $in] = solve($r);
        $cin = bv_report_clean($r, $op, $in);
        [$x, $st2] = bv_scene_report_act($r, $st, $op, (array) $cin);
        $sum = bv_scene_summary($r, $st2);
        if ($cin === null || $x['result'] !== 'bug' || $sum['found'] !== 1 || ($x['bug']['title'] ?? '') === '') {
            $bad['solve']++;
        }
        [$x2] = bv_scene_report_act($r, $st2, $op, (array) $cin);
        if ($x2['result'] !== 'info') {
            $bad['solve']++;
        }
        // Хибні дії: useless, лічильник росте; після max_wrong — блок, навіть правильна дія не зараховується.
        $s = $st;
        for ($k = 0; $k < bv_report_max_wrong(); $k++) {
            [$mop, $min] = miss($r, $k);
            $c = bv_report_clean($r, $mop, $min);
            [$mx, $s] = bv_scene_report_act($r, $s, $mop, (array) $c);
            if ($c === null || $mx['result'] !== 'useless' || ($mx['text'] ?? '') === '') {
                $bad['miss']++;
                break;
            }
        }
        [$lx, $s] = bv_scene_report_act($r, $s, $op, (array) $cin);
        if ($lx['result'] !== 'info' || empty($lx['locked']) || bv_scene_summary($r, $s)['found'] !== 0) {
            $bad['lock']++;
        }
        // Сміттєвий ввід відкидається.
        foreach ([['fix', ['line' => 99, 'card' => 0]], ['fix', ['line' => '0', 'card' => 0]], ['split', [0, 99]], ['split', ['a' => 1]],
                     ['build', ['x' => 1]], ['build', ['title' => 9]], ['fix', 'str']] as [$gop, $gin]) {
            $c = bv_report_clean($r, $gop, $gin);
            if ($c !== null && $c !== [] && $gop === $r['mode']) {
                $bad['clean']++;
            }
        }
    }
    check($bad['shape'] === 0, "правила й форма варіантів ({$bad['shape']} збоїв)");
    check($bad['det'] === 0, 'той самий seed → той самий варіант');
    check($bad['leak'] === 0, "публічний вигляд без відповідей ({$bad['leak']})");
    check($bad['text'] === 0, "тексти без шаблонних залишків ({$bad['text']})");
    check($bad['dup'] === 0, "варіанти на вибір різні, зіпсований рядок не серед карток ({$bad['dup']})");
    check($bad['solve'] === 0, "правильна дія зараховує знахідку один раз ({$bad['solve']})");
    check($bad['miss'] === 0, "хибні дії — useless з поясненням ({$bad['miss']})");
    check($bad['lock'] === 0, "після " . bv_report_max_wrong() . " хибних — блок ({$bad['lock']})");
    check($bad['clean'] === 0, "сміттєвий ввід відкидається ({$bad['clean']})");
    check(count($kinds) >= ($mid === 404 ? 3 : 3), 'усі три місця (автомат, пошта, бібліотека) трапляються: ' . implode(', ', array_keys($kinds)));
}

echo "\n== Світ: Глава 2 ==\n";
bv_world(true);
foreach ($gens as $mid => $gen) {
    bv_register_mission(['id' => $mid, 'variant_mode' => 'generator', 'generator_key' => null, 'generator_json' => [], 'skill' => 'x',
        'scene' => 'report_scene', 'scene_gen' => $gen]);
}
bv_register_world_missions();
$all = bv_world_missions();
check(isset($all[401], $all[405], $all[605]) && $all[401]['chapter'] === 2 && $all[401]['level'] === 4, 'місії 401…605 у Главі 2, Рівні 4–6');
check($all[401]['scene'] === 'report_scene' && $all[402]['scene'] === 'board_scene', '401 — «Скринька», 402 — «Дошка майстрів» (Етап E)');
check(array_diff(array_column($all, 'word'), array_keys(BV_WORDS)) === [] && count(array_unique(array_column($all, 'word'))) === 75, '75 різних чарівних слів (Глави 1–5), у кожного вимова');
$ch1 = array_filter($all, static fn($m) => $m['chapter'] === 1);
$wp = bv_world_progress([]);
check(($wp['levels'][4]['open'] ?? true) === false && $wp['next'] === 101, 'новий гравець: Рівень 4 закрито, наступна 101');
$wp = bv_world_progress(array_fill_keys(array_keys(array_filter($ch1, static fn($m) => $m['id'] !== 305)), 3));
check(($wp['levels'][4]['open'] ?? true) === false && $wp['next'] === 305, 'без 3.5 Глава 2 закрита');
$wp = bv_world_progress(array_fill_keys(array_keys($ch1), 3));
check($wp['levels'][4]['open'] === true && $wp['next'] === 401 && $wp['missions'][402] === 'locked', 'після 3.5 відкрито Рівень 4, наступна 401, 402 — закрита');
$wp = bv_world_progress(array_fill_keys(array_keys($ch1), 3) + [401 => 2]);
check($wp['next'] === 402 && $wp['levels'][5]['open'] === false, 'після 401 наступна 402, Рівень 5 закрито');
check(bv_world_next_playable(305) === 401 && bv_world_next_playable(401) === 402, '«Наступна місія» з 3.5 веде в 4.1, з 4.1 — у 4.2');

echo "\nПеревірок: {$total}, збоїв: {$fails}\n";
exit($fails === 0 ? 0 : 1);
