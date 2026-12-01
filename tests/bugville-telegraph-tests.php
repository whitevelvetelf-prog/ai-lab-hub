<?php

declare(strict_types=1);

/**
 * AI LAB HUB — тест Рівня 13 «Телеграф» (Глава 5, Етап P) без БД:
 * 13.1 request, 13.3 response, 13.4 token («Консоль запитів», api_scene), 13.2 status code («Дошка майстрів»),
 * 13.5 mock («Скринька звітів», build). Генератори, публічний вигляд без відповідей, правильні й хибні дії з поясненнями,
 * сміття, детермінованість; каса без поломок відповідає за правилами; світ (1301–1305 граються, 1401+ — «скоро»), слова.
 *   php tests/bugville-telegraph-tests.php
 * Лише CLI.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../app/bugville/bv-scene-play.php';
require_once __DIR__ . '/../app/bugville/bv-world.php';
require_once __DIR__ . '/../app/bugville/bv-words.php';
require_once __DIR__ . '/../app/bugville/bv-exam.php';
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

function play(array $r, array $st, string $op, mixed $in): array
{
    $fn = ['board_scene' => ['bv_board_clean', 'bv_scene_board_act'], 'report_scene' => ['bv_report_clean', 'bv_scene_report_act'],
        'api_scene' => ['bv_api_clean', 'bv_scene_api_act']][$r['type']];
    $c = $fn[0]($r, $op, $in);

    return $c === null ? [null, $st] : $fn[1]($r, $st, $op, $c);
}

/** Усі запити консолі. @return list<array> */
function all_requests(array $r): array
{
    $out = [];
    foreach (array_keys(BV_API_METHODS) as $m) {
        foreach (array_keys(bv_api_paths($r)) as $p) {
            foreach ([0, 2] as $n) {
                foreach ([true, false] as $k) {
                    $out[] = ['m' => $m, 'p' => $p, 'n' => $n, 'k' => $k];
                }
            }
        }
    }

    return $out;
}

$N = 400;

// ---------- 13.1 request ----------
echo "\n== 1301 api_request ({$N} варіантів) ==\n";
$bad = ['shape' => 0, 'leak' => 0, 'solve' => 0, 'others' => 0, 'hint' => 0, 'noflag' => 0, 'det' => 0, 'once' => 0];
$tasks = [];
for ($i = 0; $i < $N; $i++) {
    $r = bv_scene_rules('api_request', "t1301-{$i}", 1301);
    if ($r !== bv_scene_rules('api_request', "t1301-{$i}", 1301)) {
        $bad['det']++;
    }
    $tasks[$r['task'] . $r['goal']['n']] = true;
    $pub = bv_scene_public($r);
    $js = json_encode($pub, JSON_UNESCAPED_UNICODE);
    if ($pub['type'] !== 'api_scene' || $pub['mode'] !== 'compose' || $pub['flag'] !== false || count($pub['paths']) !== 4 || count($pub['methods']) !== 3) {
        $bad['shape']++;
    }
    if (str_contains($js, '"goal"') || str_contains($js, 'bug_defs') || str_contains($js, '"own"')) {
        $bad['leak']++;
    }
    $g = $r['goal'];
    $goal = ['m' => $g['m'], 'p' => $g['p'], 'n' => $g['n'], 'k' => true];
    // Будь-який інший запит не виконує доручення й не штрафує.
    $st = bv_scene_initial_state($r);
    foreach (all_requests($r) as $q) {
        if ($q === $goal || ($g['m'] === 'delete' && $q['m'] === 'delete' && $q['p'] === 'ticket' && $q['k'])) {
            continue;
        }
        [$x, $st] = play($r, $st, 'send', $q);
        if (($x['result'] ?? '') !== 'ok' || (int) $st['u'] !== 0) {
            $bad['others']++;
            break;
        }
        if ($q['k'] === false && $q['p'] !== 'schedule' && ($x['code'] !== 401 || !str_contains($x['text'], 'ключ'))) {
            $bad['hint']++;
            break;
        }
    }
    [$x, $st] = play($r, $st, 'flag', []);
    if (($x['result'] ?? '') !== 'info') {
        $bad['noflag']++;
    }
    [$x, $st] = play($r, $st, 'send', $goal);
    if (($x['result'] ?? '') !== 'bug' || $x['code'] !== 200 || !str_contains($x['bug']['say'] ?? '', 'request') || bv_scene_summary($r, $st)['found'] !== 1) {
        $bad['solve']++;
    }
    [$x2] = play($r, $st, 'send', $goal);
    if (($x2['result'] ?? '') !== 'ok') {
        $bad['once']++;
    }
}
foreach ($bad as $k => $v) {
    check($v === 0, "1301: {$k} — хиб: {$v}");
}
check(isset($tasks['cancel0'], $tasks['buy2'], $tasks['buy3'], $tasks['buy4']), '1301: доручення — купити 2–4 квитки або скасувати квиток (' . implode(', ', array_keys($tasks)) . ')');
// Підказка «не та кількість».
$r = bv_scene_rules('api_request', 't1301-0', 1301);
for ($i = 0; $r['task'] !== 'buy'; $i++) {
    $r = bv_scene_rules('api_request', "t1301-b{$i}", 1301);
}
[$x] = play($r, bv_scene_initial_state($r), 'send', ['m' => 'post', 'p' => 'tickets', 'n' => $r['goal']['n'] === 4 ? 3 : 4, 'k' => true]);
check($x['result'] === 'ok' && str_contains($x['text'], 'Змініть кількість'), '1301: купили не стільки — підказка про кількість');
[$x] = play($r, bv_scene_initial_state($r), 'send', ['m' => 'post', 'p' => 'tickets', 'n' => 0, 'k' => true]);
check($x['code'] === 400 && str_contains($x['lines'][0][1], 'кількість'), '1301: без кількості — 400 «не вказано кількість»');
[$x] = play($r, bv_scene_initial_state($r), 'send', ['m' => 'get', 'p' => 'nope', 'n' => 0, 'k' => true]);
check($x['code'] === 404, '1301: неіснуючий квиток — 404');
[$x] = play($r, bv_scene_initial_state($r), 'send', ['m' => 'get', 'p' => 'schedule', 'n' => 0, 'k' => false]);
check($x['code'] === 200 && is_int(array_column($x['lines'], 1, 0)['price']), '1301: розклад без ключа — 200, ціна числом');
// Сміття.
check(play($r, bv_scene_initial_state($r), 'send', ['m' => 'put', 'p' => 'tickets', 'n' => 0, 'k' => true])[0] === null, '1301: невідома дія — сміття');
check(play($r, bv_scene_initial_state($r), 'send', ['m' => 'get', 'p' => '/admin', 'n' => 0, 'k' => true])[0] === null, '1301: невідома адреса — сміття');
check(play($r, bv_scene_initial_state($r), 'send', ['m' => 'post', 'p' => 'tickets', 'n' => 9, 'k' => true])[0] === null, '1301: кількість понад 4 — сміття');
check(play($r, bv_scene_initial_state($r), 'send', ['m' => 'post', 'p' => 'tickets', 'n' => '2', 'k' => true])[0] === null, '1301: кількість рядком — сміття');
check(play($r, bv_scene_initial_state($r), 'send', ['m' => 'get', 'p' => 'tickets', 'n' => 0, 'k' => 1])[0] === null, '1301: ключ не true/false — сміття');
check(play($r, bv_scene_initial_state($r), 'send', ['m' => 'get', 'p' => 'tickets', 'n' => 0, 'k' => true, 'x' => 1])[0] === null, '1301: зайвий ключ — сміття');
check(play($r, bv_scene_initial_state($r), 'board', ['at' => []])[0]['result'] === 'info', '1301: чужа дія — підказка');
check(str_contains(bv_scene_explain(bv_scene_summary($r, bv_scene_initial_state($r)), 'api_scene', $r), 'Доручення ще не виконано'), '1301: розбір без знахідки');

// ---------- 13.3 response ----------
echo "\n== 1303 api_response ({$N} варіантів) ==\n";
$bad = ['shape' => 0, 'leak' => 0, 'solve' => 0, 'wrongline' => 0, 'clean' => 0, 'once' => 0, 'det' => 0, 'noline' => 0, 'noreq' => 0, 'err' => 0];
$keys = [];
for ($i = 0; $i < $N; $i++) {
    $r = bv_scene_rules('api_response', "t1303-{$i}", 1303);
    if ($r !== bv_scene_rules('api_response', "t1303-{$i}", 1303)) {
        $bad['det']++;
    }
    $b = $r['bug'];
    $keys[$b['key']] = true;
    $pub = bv_scene_public($r);
    $js = json_encode($pub, JSON_UNESCAPED_UNICODE);
    if ($pub['mode'] !== 'find' || $pub['pick_line'] !== true || $pub['flag'] !== true || count($pub['facts']) < 5) {
        $bad['shape']++;
    }
    if (str_contains($js, '"bug"') || str_contains($js, 'bug_defs') || str_contains($js, $b['key'])) {
        $bad['leak']++;
    }
    [$x] = play($r, bv_scene_initial_state($r), 'flag', ['f' => 'price']);
    if (($x['result'] ?? '') !== 'info') {
        $bad['noreq']++;
    }
    // Каса без поломки: усі запити, крім поломкового, — відповідь, у якій «Це поломка!» на будь-якому рядку хибне.
    $bugQ = ['m' => $b['m'], 'p' => $b['p'], 'n' => $b['m'] === 'post' ? 2 : 0, 'k' => true];
    $clean = true;
    foreach ([['m' => 'get', 'p' => 'schedule', 'n' => 0, 'k' => true], ['m' => 'get', 'p' => 'tickets', 'n' => 0, 'k' => true],
        ['m' => 'get', 'p' => 'ticket', 'n' => 0, 'k' => true], ['m' => 'post', 'p' => 'tickets', 'n' => 2, 'k' => true],
        ['m' => 'delete', 'p' => 'ticket', 'n' => 0, 'k' => true]] as $q) {
        if ($q['m'] === $bugQ['m'] && $q['p'] === $bugQ['p']) {
            continue;
        }
        [$x, $st] = play($r, bv_scene_initial_state($r), 'send', $q);
        [$y, $st] = play($r, $st, 'flag', ['f' => $x['lines'][0][0]]);
        $clean = $clean && $x['code'] === 200 && ($y['result'] ?? '') === 'useless' && str_contains($y['text'], 'правильний') && (int) $st['u'] === 1;
    }
    if (!$clean) {
        $bad['clean']++;
    }
    // Відповідь з помилкою (404) — «правильно відповіла 404».
    [$x, $st] = play($r, bv_scene_initial_state($r), 'send', ['m' => 'get', 'p' => 'nope', 'n' => 0, 'k' => true]);
    [$y] = play($r, $st, 'flag', ['f' => null]);
    if ($x['code'] !== 404 || ($y['result'] ?? '') !== 'useless' || !str_contains($y['text'], 'правильно відповіла 404')) {
        $bad['err']++;
    }
    // Поломковий запит: без рядка — підказка; не той рядок — хибно з підказкою «не в цьому рядку»; той — знахідка.
    [$x, $st] = play($r, bv_scene_initial_state($r), 'send', $bugQ);
    [$y, $st] = play($r, $st, 'flag', ['f' => null]);
    if (($y['result'] ?? '') !== 'info' || (int) ($st['wr'] ?? 0) !== 0) {
        $bad['noline']++;
    }
    $other = null;
    foreach ($x['lines'] as [$k]) {
        if ($k !== $b['field']) {
            $other = $k;
            break;
        }
    }
    [$y, $st] = play($r, $st, 'flag', ['f' => $other]);
    if (($y['result'] ?? '') !== 'useless' || !str_contains($y['text'], 'не в цьому рядку')) {
        $bad['wrongline']++;
    }
    [$y, $st] = play($r, $st, 'flag', ['f' => $b['field']]);
    if (($y['result'] ?? '') !== 'bug' || !str_contains($y['bug']['say'] ?? '', 'response') || bv_scene_summary($r, $st)['found'] !== 1) {
        $bad['solve']++;
    }
    [$y] = play($r, $st, 'flag', ['f' => $b['field']]);
    if (($y['result'] ?? '') !== 'info') {
        $bad['once']++;
    }
}
foreach ($bad as $k => $v) {
    check($v === 0, "1303: {$k} — хиб: {$v}");
}
check(count($keys) === count(BV_API_FIND_BUGS), '1303: трапляються всі ' . count(BV_API_FIND_BUGS) . ' поломок (' . count($keys) . ')');
// Ціна текстом — справді рядок у відповіді, а без поломки — число.
for ($i = 0, $r = null; $i < 200; $i++) {
    $r = bv_scene_rules('api_response', "t1303-p{$i}", 1303);
    if ($r['bug']['key'] === 'price_text') {
        break;
    }
}
[$x] = play($r, bv_scene_initial_state($r), 'send', ['m' => 'get', 'p' => 'schedule', 'n' => 0, 'k' => true]);
check(is_string(array_column($x['lines'], 1, 0)['price']) && bv_api_show(array_column($x['lines'], 1, 0)['price']) === '"' . $r['price'] . '"', '1303: price_text — ціна рядком у лапках');
check(play($r, bv_scene_initial_state($r), 'flag', ['f' => 'secret'])[0] === null, '1303: невідоме поле — сміття');
check(play($r, bv_scene_initial_state($r), 'flag', ['f' => 'price', 'x' => 1])[0] === null, '1303: зайвий ключ у «Це поломка!» — сміття');
[$x, $st] = play($r, bv_scene_initial_state($r), 'send', ['m' => 'get', 'p' => 'schedule', 'n' => 0, 'k' => true]);
[$y] = play($r, $st, 'flag', ['f' => 'sum']);
check(($y['result'] ?? '') === 'info' && str_contains($y['text'], 'немає'), '1303: поле, якого немає в останній відповіді, — підказка');
// Блок після 6 хибних «Це поломка!».
$st = bv_scene_initial_state($r);
$locked = false;
for ($k = 0; $k < 7; $k++) {
    [$x, $st] = play($r, $st, 'send', ['m' => 'get', 'p' => 'nope', 'n' => 0, 'k' => true]);
    [$x, $st] = play($r, $st, 'flag', ['f' => null]);
    $locked = $locked || ($x['locked'] ?? false);
}
check($locked && ($x['result'] ?? '') === 'info', '1303: після 6 хибних «Це поломка!» консоль заблоковано');
check(str_contains(bv_scene_explain(bv_scene_summary($r, $st), 'api_scene', $r), 'Код 200 ще не все'), '1303: розбір про поля відповіді');

// ---------- 13.4 token ----------
echo "\n== 1304 api_token ({$N} варіантів) ==\n";
$bad = ['shape' => 0, 'leak' => 0, 'solve' => 0, 'withkey' => 0, 'refused' => 0, 'schedule' => 0, 'stranger' => 0, 'det' => 0, 'post0' => 0];
$keys = [];
for ($i = 0; $i < $N; $i++) {
    $r = bv_scene_rules('api_token', "t1304-{$i}", 1304);
    if ($r !== bv_scene_rules('api_token', "t1304-{$i}", 1304)) {
        $bad['det']++;
    }
    $b = $r['bug'];
    $keys[$b['key']] = true;
    $pub = bv_scene_public($r);
    $js = json_encode($pub, JSON_UNESCAPED_UNICODE);
    if ($pub['mode'] !== 'token' || $pub['pick_line'] !== false || $pub['flag'] !== true) {
        $bad['shape']++;
    }
    if (str_contains($js, '"bug"') || str_contains($js, 'bug_defs') || str_contains($js, $r['stranger'])) {
        $bad['leak']++;
    }
    $bugQ = ['m' => $b['m'], 'p' => $b['p'], 'n' => $b['m'] === 'post' ? 2 : 0, 'k' => false];
    // Той самий запит з ключем — правильна відповідь, «Це поломка!» хибне.
    [$x, $st] = play($r, bv_scene_initial_state($r), 'send', ['k' => true] + $bugQ);
    [$y] = play($r, $st, 'flag', []);
    if ($x['code'] !== 200 || ($y['result'] ?? '') !== 'useless' || !str_contains($y['text'], 'З ключем')) {
        $bad['withkey']++;
    }
    // Інші адреси без ключа — 401, «Це поломка!» хибне з поясненням.
    $other = $b['p'] === 'tickets' && $b['m'] === 'get' ? ['m' => 'get', 'p' => 'ticket', 'n' => 0, 'k' => false] : ['m' => 'get', 'p' => 'tickets', 'n' => 0, 'k' => false];
    [$x, $st] = play($r, bv_scene_initial_state($r), 'send', $other);
    [$y] = play($r, $st, 'flag', []);
    if ($x['code'] !== 401 || ($y['result'] ?? '') !== 'useless' || !str_contains($y['text'], 'правильно відповіла 401')) {
        $bad['refused']++;
    }
    // Розклад без ключа — 200 і це правильно.
    [$x, $st] = play($r, bv_scene_initial_state($r), 'send', ['m' => 'get', 'p' => 'schedule', 'n' => 0, 'k' => false]);
    [$y] = play($r, $st, 'flag', []);
    if ($x['code'] !== 200 || ($y['result'] ?? '') !== 'useless' || !str_contains($y['text'], 'Розклад бачать усі')) {
        $bad['schedule']++;
    }
    if ($b['m'] === 'post') {
        [$x] = play($r, bv_scene_initial_state($r), 'send', ['n' => 0] + $bugQ);   // без ключа й без кількості — спершу 401
        if ($x['code'] !== 401) {
            $bad['post0']++;
        }
    }
    [$x, $st] = play($r, bv_scene_initial_state($r), 'send', $bugQ);
    if ($x['code'] !== 200 || (in_array('owner', array_column($x['lines'], 0), true) && array_column($x['lines'], 1, 0)['owner'] !== $r['stranger'])) {
        $bad['stranger']++;
    }
    [$y, $st] = play($r, $st, 'flag', []);
    if (($y['result'] ?? '') !== 'bug' || !str_contains($y['bug']['say'] ?? '', 'token') || bv_scene_summary($r, $st)['found'] !== 1) {
        $bad['solve']++;
    }
}
foreach ($bad as $k => $v) {
    check($v === 0, "1304: {$k} — хиб: {$v}");
}
check(count($keys) === count(BV_API_TOKEN_BUGS), '1304: трапляються всі ' . count(BV_API_TOKEN_BUGS) . ' поломки (' . count($keys) . ')');
check(str_contains(bv_scene_explain(['found' => 1, 'total' => 1, 'missing' => 0, 'useless' => 0, 'min_found' => 1], 'api_scene', $r), 'з ключем, і без нього'), '1304: розбір про ключ');

// ---------- 13.2 status code і 13.5 mock ----------
foreach ([1302 => ['board_codes', 'board_scene', 'status code', 'codes'], 1305 => ['report_mock', 'report_scene', 'mock', 'mock']] as $mid => [$gen, $type, $word, $kind]) {
    echo "\n== {$mid} {$gen} ({$N} варіантів) ==\n";
    $bad = ['shape' => 0, 'leak' => 0, 'solve' => 0, 'wrong' => 0, 'det' => 0];
    $variants = [];
    for ($i = 0; $i < $N; $i++) {
        $r = bv_scene_rules($gen, "t{$mid}-{$i}", $mid);
        if ($r !== bv_scene_rules($gen, "t{$mid}-{$i}", $mid)) {
            $bad['det']++;
        }
        if ($r['type'] !== $type || $r['kind'] !== $kind) {
            $bad['shape']++;
        }
        $js = json_encode(bv_scene_public($r), JSON_UNESCAPED_UNICODE);
        if (str_contains($js, '"answer"') || str_contains($js, '"kinds"') || str_contains($js, '"ok":') || str_contains($js, 'bug_defs')) {
            $bad['leak']++;
        }
        $mv = bvt_moves($r);
        [$x, $st] = play($r, bv_scene_initial_state($r), $mv[0][0], $mv[0][1]);
        if (($x['result'] ?? '') !== 'bug' || !str_contains($x['bug']['say'] ?? '', $word)) {
            $bad['solve']++;
        }
        if ($type === 'board_scene') {
            $variants[implode('|', array_column($r['cards'], 'text'))] = true;
            $at = array_values($r['answer']);
            $j = array_search('client', $at, true);
            $at[$j] = 'server';
            [$x, $st] = play($r, bv_scene_initial_state($r), 'board', ['at' => $at]);
            if (($x['result'] ?? '') !== 'useless' || (int) $st['u'] !== 1 || count($r['cards']) !== 7) {
                $bad['wrong']++;
            }
        } else {
            $variants[$r['place_title']] = true;
            $in = $mv[0][1];
            $slot = $r['slots'][$i % 4];
            $in[$slot['key']] = ($slot['ok'] + 1) % 3;
            [$x, $st] = play($r, bv_scene_initial_state($r), 'build', $in);
            $why = BV_REPORT_WHY[$slot['kinds'][$in[$slot['key']]]] ?? '';
            if (($x['result'] ?? '') !== 'useless' || $why === '' || !str_contains($x['text'], bv_lcfirst($why)) || count($r['slots']) !== 4) {
                $bad['wrong']++;
            }
        }
    }
    foreach ($bad as $k => $v) {
        check($v === 0, "{$mid}: {$k} — хиб: {$v}");
    }
    check(count($variants) >= ($type === 'board_scene' ? 50 : 3), "{$mid}: різних варіантів: " . count($variants));
    $sum = ['found' => 1, 'total' => 1, 'missing' => 0, 'useless' => 0, 'min_found' => 1];
    check(str_contains(bv_scene_explain($sum, $type, $r), $type === 'board_scene' ? 'Перша цифра коду' : 'Заглушка відповідає'), "{$mid}: свій розбір");
}

echo "\n== Світ ==\n";
bv_register_world_missions();
$ms = bv_world_missions();
check(array_filter([1301, 1302, 1303, 1304, 1305], static fn($id) => !bv_world_playable($id)) === [], '1301–1305 граються');
check(!bv_world_playable(1401) && !bv_world_playable(1501), 'Рівні 14–15 — ще «скоро»');
check(bv_world_next_playable(1205) === 1301, 'після 12.5 — 13.1 (Глава 5)');
$ch5 = bv_world()[4];
check($ch5['id'] === 5 && $ch5['status'] === 'open' && $ch5['access'] === 'free' && array_column($ch5['levels'], 'title') === ['Телеграф', 'Архів', 'Фабрика'],
    'Глава 5 відкрита, безкоштовна, рівні Телеграф / Архів / Фабрика');
check(array_column(array_filter(bv_world(), static fn($c) => $c['status'] === 'soon'), 'id') === [6, 7], '«скоро» — лише глави 6–7');
$words = array_map(static fn($id) => $ms[$id]['word'], array_filter(array_keys($ms), static fn($id) => $id >= 1301));
check(count($words) === 15 && count(array_unique($words)) === 15, 'Глава 5: 15 різних слів');
check(array_filter($words, static fn($w) => !isset(BV_WORDS[$w]) || !isset(BV_WORD_EXAMPLES[$w])) === [], 'кожне слово має вимову, значення й приклад');
check(array_intersect($words, array_map(static fn($id) => $ms[$id]['word'], array_filter(array_keys($ms), static fn($id) => $id < 1301))) === [], 'слова не повторюють глав 1–4');
check(array_filter($words, static fn($w) => preg_match('/^[a-z]+(?: [a-z]+)?$/', $w) !== 1 || strlen($w) > 32) === [], 'ключі слів проходять перевірку API');
check(count(bv_words_content()) === 75, 'запасна Книга слів: 75 слів');
check(bv_exam_id(13) === 9113 && bv_exam_id(15) === 9115 && bv_exam_param(9113) === 113, 'іспити Глави 5: 9113–9115, сторінка e=113');
check(in_array('send', BV_SCENE_OPS, true) && in_array('api_scene', BV_SCENE_TYPES, true), 'op send і тип api_scene зареєстровано');

echo "\nУсього перевірок: {$total}, хибних: {$fails}\n";
exit($fails === 0 ? 0 : 1);
