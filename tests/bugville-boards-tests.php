<?php

declare(strict_types=1);

/**
 * AI LAB HUB — тест сцени «Дошка майстрів» (board_scene, Глава 2, Етап E): правила варіантів 4.2, 6.1, 6.2, 6.3
 * (app/bugville/bv-scene-board.php) без БД — генератори, публічний вигляд без відповідей, правильна розкладка, хибні
 * розкладки й пояснення, сміттєвий ввід, блокування після max_wrong; плюс світ (402 і 601–603 грабельні, Рівень 5 — ні).
 *   php tests/bugville-boards-tests.php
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

function act(array $r, array $state, mixed $at): array
{
    $in = bv_board_clean($r, 'board', ['at' => $at]);

    return $in === null ? [null, $state] : bv_scene_board_act($r, $state, 'board', $in);
}

/** Хибна, але допустима розкладка (усі картки на місцях дошки, крім pick). */
function wrong_at(array $r, int $n): array
{
    $a = $r['answer'];
    if ($r['mode'] === 'pick') {
        $other = array_values(array_filter(array_keys($a), static fn($k) => $a[$k] !== 'first'));
        $out = array_fill(0, count($a), null);
        $out[$other[$n % count($other)]] = 'first';

        return $out;
    }
    if ($r['mode'] === 'status') {
        $out = $r['start'];   // нічого не перенесено
        if ($n % 2 === 1) {   // або перенесено правильну картку
            $ok = array_values(array_filter(array_keys($a), static fn($k) => $r['kinds'][$k] === 'ok'));
            $out[$ok[0]] = $a[$ok[0]] === 'new' ? 'work' : 'new';
        }

        return $out;
    }
    // order / columns: дві картки міняються місцями
    $i = $n % count($a);
    $j = ($i + 1) % count($a);
    if ($a[$i] === $a[$j]) {
        $j = ($j + 1) % count($a);
    }
    [$a[$i], $a[$j]] = [$a[$j], $a[$i]];

    return $a;
}

$gens = [402 => 'board_steps', 601 => 'board_severity', 602 => 'board_priority', 603 => 'board_status'];
$N = 500;
foreach ($gens as $mid => $gen) {
    echo "\n== {$mid} {$gen} ({$N} варіантів) ==\n";
    $bad = ['shape' => 0, 'leak' => 0, 'text' => 0, 'solve' => 0, 'start' => 0, 'miss' => 0, 'why' => 0, 'lock' => 0, 'det' => 0, 'clean' => 0, 'pl' => 0];
    $seen = [];
    for ($i = 0; $i < $N; $i++) {
        $seed = 'bt' . $mid . '-' . $i;
        $r = bv_scene_rules($gen, $seed, $mid);
        if ($r === null || $r['type'] !== 'board_scene' || count($r['bugs']) !== 1 || $r['min_found'] !== 1
            || count($r['answer']) !== count($r['cards']) || count($r['start']) !== count($r['cards'])) {
            $bad['shape']++;
            continue;
        }
        if (json_encode(bv_scene_rules($gen, $seed, $mid)) !== json_encode($r)) {
            $bad['det']++;
        }
        $pub = bv_scene_public($r);
        $pj = json_encode($pub, JSON_UNESCAPED_UNICODE);
        if (preg_match('/"answer"|"kinds"|bug_defs|"show"|"hints"\s*:\s*\[/', $pj) || !isset($pub['cards'], $pub['places'], $pub['start'])) {
            $bad['leak']++;
        }
        $all = $pj . json_encode($r['bug_defs'], JSON_UNESCAPED_UNICODE);
        if (preg_match('/\{[a-z]+\}|  |\s[,.]|undefined|null»|«»/u', $all)) {
            $bad['text']++;
            if ($bad['text'] < 3) {
                echo "  text? {$seed}: " . mb_substr($all, 0, 300) . "\n";
            }
        }
        // числівники: «2 людини», «5 людей», «3 монети» — без «3 монет»
        if (preg_match('/\b([2-4]) (монет|людей|пасажирів|відвідувачів|карток)\b|\b1 (монети|людини|людей)\b/u', $all)) {
            $bad['pl']++;
        }
        $st0 = bv_scene_initial_state($r);
        [$x, $s1] = act($r, $st0, array_values($r['answer']));
        if (($x['result'] ?? '') !== 'bug' || ($x['bug']['title'] ?? '') === '' || bv_scene_summary($r, $s1)['found'] !== 1) {
            $bad['solve']++;
        }
        [$y] = act($r, $st0, $r['start']);
        if (($y['result'] ?? '') === 'bug') {
            $bad['start']++;
        }
        $state = $st0;
        for ($k = 0; $k < bv_board_max_wrong(); $k++) {
            [$z, $state] = act($r, $state, wrong_at($r, $k));
            if (($z['result'] ?? '') !== 'useless') {
                $bad['miss']++;
                break;
            }
            $t = (string) ($z['text'] ?? '');
            if ($t === '' || ($r['mode'] === 'pick' && !in_array($t, BV_BOARD_PRIORITY_WHY, true))) {
                $bad['why']++;
            }
            // реакція не називає правильного місця картки
            if ($r['mode'] === 'columns' && preg_match('/Критична:|Висока:|Середня:|Низька:/u', $t)) {
                $bad['why']++;
            }
        }
        [$l, $state] = act($r, $state, array_values($r['answer']));
        if (($l['locked'] ?? false) !== true || ($l['result'] ?? '') === 'bug' || (int) $state['u'] !== bv_board_max_wrong()) {
            $bad['lock']++;
        }
        // сміттєвий ввід
        $n = count($r['cards']);
        $junk = [['at' => array_fill(0, $n + 1, null)], ['at' => array_fill(0, $n, 'xxx')], ['at' => 'p1'], ['at' => array_values($r['answer']), 'found' => 1],
            ['at' => array_fill(0, $n, $r['places'][0]['key'])], ['at' => array_fill(0, $n, 5)]];
        foreach ($junk as $j) {
            $c = bv_board_clean($r, 'board', $j);
            if ($c !== null && !($r['mode'] === 'status' && $j['at'] === array_fill(0, $n, $r['places'][0]['key']))) {   // у статусах місця без обмеження
                $bad['clean']++;
            }
        }
        if (bv_board_clean($r, 'fix', ['line' => 0]) !== [] || bv_scene_board_act($r, $st0, 'fix', [])[0]['result'] !== 'info') {
            $bad['clean']++;
        }
        $seen[$r['place_title']] = true;
    }
    foreach ($bad as $k => $v) {
        check($v === 0, "{$k}: {$v}");
    }
    check(count($seen) >= ($mid === 603 ? 1 : 3), 'місця різні: ' . implode(', ', array_keys($seen)));
}

echo "\n== Окремі випадки ==\n";
$r = bv_scene_rules('board_steps', 'bt-extra', 402);
for ($i = 0; !in_array('aside', $r['answer'], true) && $i < 50; $i++) {
    $r = bv_scene_rules('board_steps', 'bt-extra' . $i, 402);
}
check(in_array('aside', $r['answer'], true) && count($r['cards']) === 5, '4.2: трапляється зайва картка (5 карток, одна — «Не стосується поломки»)');
$ex = array_search('aside', $r['answer'], true);
check(str_contains((string) $r['story'], mb_strtolower(mb_substr(BV_BOARD_EXTRA[array_search($r['cards'][$ex]['text'], array_column(BV_BOARD_EXTRA, 0), true)][1], 0, 6))),
    '4.2: зайву дію згадано в історії');
$at = array_values($r['answer']);
$k2 = array_search('p2', $at, true);
$at[$ex] = 'p2';
$at[$k2] = 'aside';
[$x] = act($r, bv_scene_initial_state($r), $at);
check(str_contains($x['text'], 'на своїх місцях 3 з 4') && str_contains($x['text'], 'не веде') && str_contains($x['text'], 'відклали крок'),
    '4.2: розбір рахує кроки й називає зайву та відкладену дію');
[$x] = act($r, bv_scene_initial_state($r), array_fill(0, count($r['cards']), null));
check($x['result'] === 'info' && str_contains($x['text'], 'у лотку 5 карток'), '4.2: порожня дошка — підказка, не хибна спроба');

$r = bv_scene_rules('board_status', 'bt-st', 603);
$moved = array_search('moved', $r['kinds'], true);
check($r['start'][$moved] !== $r['answer'][$moved] && count(array_filter(array_keys($r['start']), static fn($k) => $r['start'][$k] !== $r['answer'][$k])) === 1,
    '6.3: рівно одна картка стоїть не на своєму місці');
$last = end($r['cards'][$moved]['notes']);
check(str_contains($last, BV_BOARD_STATUS[$r['answer'][$moved]][0] === 'Новий' ? 'Ще не брався' : '—'), '6.3: історія картки показує справжній стан');
$at = $r['start'];
$at[$moved] = $r['answer'][$moved] === 'new' ? 'closed' : 'new';
if ($at[$moved] === $r['start'][$moved]) {
    $at[$moved] = 'work';
}
[$x] = act($r, bv_scene_initial_state($r), $at);
check($x['result'] === 'useless' && str_contains($x['text'], 'ви знайшли, але стовпець не той'), '6.3: знайдено картку, але не той стовпець');

$r = bv_scene_rules('board_priority', 'bt-pr', 602);
$at = array_fill(0, 3, null);
$at[0] = 'first';
$at[1] = 'first';
check(bv_board_clean($r, 'board', ['at' => $at]) === null, '6.2: дві картки в «Першим» — сміття');
[$x] = act($r, bv_scene_initial_state($r), array_fill(0, 3, null));
check($x['result'] === 'info', '6.2: без вибору — підказка, не хибна спроба');
$r = bv_scene_rules('board_severity', 'bt-sev', 601);
check(array_values(array_unique($r['answer'])) == $r['answer'] && count($r['answer']) === 4, '6.1: по одній картці на кожен стовпець');
check(str_contains($r['bug_defs'][0]['show']['got'], 'Критична: «') && str_contains($r['bug_defs'][0]['show']['got'], 'Низька: «'), '6.1: розбір показує всі стовпці по порядку');

echo "\n== Світ: Глава 2 ==\n";
bv_world(true);
bv_register_world_missions();
$all = bv_world_missions();
foreach ($gens as $mid => $gen) {
    check($all[$mid]['scene'] === 'board_scene' && $all[$mid]['scene_gen'] === $gen && bv_world_playable($mid), "{$mid} — «Дошка майстрів», грабельна");
}
check(!bv_world_playable(501) && !bv_world_playable(604) && !bv_world_playable(605), 'Рівень 5, 6.4 і 6.5 — поки «скоро»');
$ch1 = array_keys(array_filter($all, static fn($m) => $m['chapter'] === 1));
$wp = bv_world_progress(array_fill_keys($ch1, 3) + [401 => 3]);
check($wp['next'] === 402 && $wp['missions'][403] === 'locked', 'після 4.1 наступна 4.2, 4.3 закрита');
$wp = bv_world_progress(array_fill_keys(array_merge($ch1, [401, 402, 403, 404, 405]), 3));
check($wp['next'] === 601 && $wp['levels'][6]['open'] === true && $wp['levels'][5]['open'] === false && $wp['missions'][501] === 'soon',
    'після 4.5 наступна 6.1: Рівень 6 відкрито, Рівень 5 — «скоро»');
check(bv_world_next_playable(401) === 402 && bv_world_next_playable(405) === 601 && bv_world_next_playable(603) === null, '«Наступна місія»: 4.1 → 4.2, 4.5 → 6.1, після 6.3 — немає');

echo "\nПеревірок: {$total}, збоїв: {$fails}\n";
exit($fails === 0 ? 0 : 1);
