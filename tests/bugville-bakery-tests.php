<?php

declare(strict_types=1);

/**
 * AI LAB HUB — тест Рівня 7 «Пекарня» (Глава 3, Етап H) без БД: «Книга вимог» (spec_scene: 7.1 violated, 7.2 case,
 * 7.4 classes) і нові дошки (7.3 negative, 7.5 checklist). Генератори, публічний вигляд без відповідей, правильна відповідь,
 * хибні відповіді з поясненнями, сміттєвий ввід, блокування після max_wrong, детермінованість; світ і слова Глави 3.
 *   php tests/bugville-bakery-tests.php
 * Лише CLI.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../app/bugville/bv-scene-play.php';
require_once __DIR__ . '/../app/bugville/bv-world.php';
require_once __DIR__ . '/../app/bugville/bv-words.php';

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

function spec(array $r, array $state, mixed $input): array
{
    $in = bv_spec_clean($r, 'spec', $input);

    return $in === null ? [null, $state] : bv_scene_spec_act($r, $state, 'spec', $in);
}

function board(array $r, array $state, array $at): array
{
    $in = bv_board_clean($r, 'board', ['at' => $at]);

    return $in === null ? [null, $state] : bv_scene_board_act($r, $state, 'board', $in);
}

/** Правильна відповідь «Книги вимог» з правил сервера. */
function spec_right(array $r): array
{
    return match ($r['mode']) {
        'violated' => ['pick' => $r['answer']['pick']],
        'case' => ['slots' => $r['answer']],
        'classes' => ['picks' => (static function (array $cls): array {
            $out = [];
            foreach (array_keys(BV_SPEC_CLASS_LABELS) as $c) {
                $out[] = (int) array_search($c, $cls, true);
            }
            sort($out);

            return $out;
        })($r['answer']['classes'])],
    };
}

/** Хибна, але допустима відповідь (варіант $n). */
function spec_wrong(array $r, int $n): array
{
    if ($r['mode'] === 'violated') {
        return ['pick' => ($r['answer']['pick'] + 1 + $n % (count($r['reqs']) - 1)) % count($r['reqs'])];
    }
    if ($r['mode'] === 'case') {
        $s = $r['answer'];
        $k = $r['slots'][$n % 3]['key'];
        $s[$k] = ($s[$k] + 1 + $n % 2) % 3;

        return ['slots' => $s];
    }
    $right = spec_right($r)['picks'];
    if ($n % 2 === 0) {   // одна сімʼя не перевірена
        array_pop($right);

        return ['picks' => $right];
    }
    $cls = $r['answer']['classes'];   // дві з однієї сімʼї
    foreach ($cls as $i => $c) {
        if (!in_array($i, $right, true) && $c === 'in') {
            $right[] = $i;
            break;
        }
    }
    sort($right);

    return ['picks' => $right];
}

$state0 = static fn(array $r) => bv_scene_initial_state($r);

// ---------- «Книга вимог» ----------
$specGens = [701 => 'spec_violated', 702 => 'spec_case', 704 => 'spec_classes'];
$N = 400;
foreach ($specGens as $mid => $gen) {
    echo "\n== {$mid} {$gen} ({$N} варіантів) ==\n";
    $bad = ['shape' => 0, 'leak' => 0, 'solve' => 0, 'why' => 0, 'lock' => 0, 'det' => 0, 'clean' => 0, 'card' => 0];
    $seen = [];
    for ($i = 0; $i < $N; $i++) {
        $seed = 'bk' . $mid . '-' . $i;
        $r = bv_scene_rules($gen, $seed, $mid);
        if ($r === null || $r['type'] !== 'spec_scene' || $r['min_found'] !== 1 || count($r['bugs']) !== 1 || count($r['hints']) < 2) {
            $bad['shape']++;
            continue;
        }
        $seen[json_encode([$r['reqs'], $r['facts'], $r['values'], $r['slots']], JSON_UNESCAPED_UNICODE)] = true;
        if ($r !== bv_scene_rules($gen, $seed, $mid)) {
            $bad['det']++;
        }
        $pub = bv_scene_public($r);
        $js = json_encode($pub, JSON_UNESCAPED_UNICODE);
        if (isset($pub['answer']) || isset($pub['why']) || isset($pub['bug_defs']) || str_contains($js, '"low"') || str_contains($js, '"high"')
            || ($r['mode'] === 'violated' && $pub['select'] !== 'one')) {
            $bad['leak']++;
        }
        if ($r['mode'] === 'violated' && (count($r['reqs']) !== 5 || count($r['facts']) !== 7)) {
            $bad['shape']++;
        }
        if ($r['mode'] === 'case' && (count($r['slots']) !== 3 || $r['focus'] === null || $r['case_title'] === '')) {
            $bad['shape']++;
        }
        if ($r['mode'] === 'classes' && (count($r['values']) !== 8 || count(array_unique($r['values'])) !== 8
            || array_diff(array_keys(BV_SPEC_CLASS_LABELS), $r['answer']['classes']) !== [])) {
            $bad['shape']++;
        }
        // правильна відповідь
        [$x, $st] = spec($r, $state0($r), spec_right($r));
        if ($x === null || $x['result'] !== 'bug' || $st['f'] !== [$r['bugs'][0]] || ($x['bug']['say'] ?? '') === '') {
            $bad['solve']++;
        }
        [$x2] = spec($r, $st, spec_right($r));
        if (($x2['result'] ?? '') !== 'info') {
            $bad['solve']++;
        }
        $card = bv_scene_bug_card($r, $r['bugs'][0]);
        if (($card['title'] ?? 'Поломка') === 'Поломка') {
            $bad['card']++;
        }
        // хибні відповіді з поясненням
        $st = $state0($r);
        for ($n = 0; $n < bv_spec_max_wrong(); $n++) {
            [$x, $st] = spec($r, $st, spec_wrong($r, $n));
            if ($x === null || $x['result'] !== 'useless' || trim((string) $x['text']) === '') {
                $bad['why']++;
                break;
            }
        }
        [$x] = spec($r, $st, spec_right($r));
        if (($x['locked'] ?? false) !== true || $x['result'] !== 'info') {
            $bad['lock']++;
        }
        // сміття
        foreach ([['pick' => 99], ['pick' => '1'], ['picks' => [0, 0]], ['picks' => [99]], ['slots' => ['zz' => 1]], ['slots' => ['pre' => 7]], ['foo' => 1], [1, 2]] as $junk) {
            if ($junk === ['slots' => ['pre' => 7]] && $r['mode'] !== 'case') {
                continue;
            }
            if (bv_spec_clean($r, 'spec', $junk) !== null) {
                $bad['clean']++;
            }
        }
        if (bv_spec_clean($r, 'board', ['pick' => 0]) !== []) {
            $bad['clean']++;
        }
    }
    foreach ($bad as $k => $v) {
        check($v === 0, "{$mid}: {$k} — хиб: {$v}");
    }
    check(count($seen) >= 60, "{$mid}: різних варіантів " . count($seen) . ' ≥ 60');
}

// Конкретні пояснення
$r = bv_scene_rules('spec_case', 'case-why', 702);
$s = $r['answer'];
$k = 'steps';
$vague = array_search('steps_vague', $r['why'][$k], true);
$s[$k] = $vague;
[$x] = spec($r, $state0($r), ['slots' => $s]);
check(str_contains($x['text'], 'точні') && $x['slots_wrong'] === ['Кроки'], '702: розмиті кроки — пояснення й slots_wrong');
[$x] = spec($r, $state0($r), ['slots' => ['pre' => 0]]);
check($x['result'] === 'info', '702: не всі слоти — лише підказка, без хибної спроби');
$r = bv_scene_rules('spec_classes', 'cls-why', 704);
$right = spec_right($r)['picks'];
[$x] = spec($r, $state0($r), ['picks' => array_slice($right, 0, 3)]);
check(str_contains($x['text'], 'Не перевірено'), '704: пропущена сімʼя названа');
[$x] = spec($r, $state0($r), ['picks' => []]);
check($x['result'] === 'info', '704: нічого не вибрано — підказка');

// ---------- Дошки 7.3 і 7.5 ----------
foreach ([703 => 'board_negative', 705 => 'board_checklist'] as $mid => $gen) {
    echo "\n== {$mid} {$gen} ({$N} варіантів) ==\n";
    $bad = ['shape' => 0, 'leak' => 0, 'solve' => 0, 'swap' => 0, 'why' => 0, 'det' => 0];
    $seen = [];
    for ($i = 0; $i < $N; $i++) {
        $seed = 'bb' . $mid . '-' . $i;
        $r = bv_scene_rules($gen, $seed, $mid);
        if ($r === null || $r['type'] !== 'board_scene' || $r['mode'] !== 'columns') {
            $bad['shape']++;
            continue;
        }
        $seen[json_encode(array_column($r['cards'], 'text'), JSON_UNESCAPED_UNICODE)] = true;
        if ($r !== bv_scene_rules($gen, $seed, $mid)) {
            $bad['det']++;
        }
        $cnt = array_count_values($r['answer']);
        if ($mid === 703 && (count($r['cards']) !== 6 || ($cnt['yes'] ?? 0) < 2 || ($cnt['no'] ?? 0) < 2)) {
            $bad['shape']++;
        }
        if ($mid === 705 && (count($r['cards']) !== 7 || ($cnt['in'] ?? 0) !== 4 || count(array_unique(array_column($r['cards'], 'text'))) !== 7)) {
            $bad['shape']++;
        }
        $js = json_encode(bv_scene_public($r), JSON_UNESCAPED_UNICODE);
        if (str_contains($js, '"answer"') || str_contains($js, 'swap_pairs') || str_contains($js, '"kinds"')) {
            $bad['leak']++;
        }
        [$x, $st] = board($r, $state0($r), $r['answer']);
        if ($x === null || $x['result'] !== 'bug') {
            $bad['solve']++;
        }
        if ($mid === 705) {   // повтор і оригінал помінялися — однаково правильно
            [$a, $b] = $r['swap_pairs'][0];
            $at = $r['answer'];
            [$at[$a], $at[$b]] = [$at[$b], $at[$a]];
            [$x] = board($r, $state0($r), $at);
            if ($x === null || $x['result'] !== 'bug') {
                $bad['swap']++;
            }
            $at = $r['answer'];   // обидва в чекліст — хибно
            $at[$a] = $at[$b] = 'in';
            [$x] = board($r, $state0($r), $at);
            if ($x === null || $x['result'] !== 'useless') {
                $bad['swap']++;
            }
        }
        $at = $r['answer'];
        $j = (int) array_search($mid === 703 ? 'no' : 'aside', $at, true);
        $at[$j] = $mid === 703 ? 'yes' : 'in';
        [$x] = board($r, $state0($r), $at);
        if ($x === null || $x['result'] !== 'useless' || !str_contains($x['text'], 'Не в тому стовпці') || str_contains($x['text'], 'серйозності')
            || ($x['cards_wrong'] ?? []) === []) {
            $bad['why']++;
        }
    }
    foreach ($bad as $k => $v) {
        check($v === 0, "{$mid}: {$k} — хиб: {$v}");
    }
    check(count($seen) >= 60, "{$mid}: різних варіантів " . count($seen) . ' ≥ 60');
}

// ---------- Світ і слова ----------
echo "\n== Світ і слова Глави 3 ==\n";
bv_register_world_missions();
$ms = bv_world_missions();
$ch3 = array_filter($ms, static fn($m) => (int) $m['chapter'] === 3);
check(count($ch3) === 15 && isset($ms[701], $ms[905]), 'Глава 3: 15 місій 701–905');
foreach ([701, 702, 703, 704, 705] as $id) {
    check(bv_world_playable($id), "{$id} грається");
}
foreach ([801, 805, 901, 905] as $id) {
    check(!bv_world_playable($id), "{$id} — «скоро»");
}
check($ms[701]['scene'] === 'spec_scene' && $ms[703]['scene'] === 'board_scene', 'типи сцен 701 / 703');
$words = array_column($ch3, 'word');
check(count(array_unique($words)) === 15 && array_diff($words, array_keys(BV_WORDS)) === [] && array_diff($words, array_keys(BV_WORD_EXAMPLES)) === [],
    'Глава 3: 15 різних слів із вимовою, значенням і прикладом');
$allWords = array_column($ms, 'word');
check(count($allWords) === count(array_unique($allWords)), 'слова не повторюються між главами');
$prog = bv_world_progress(array_fill_keys(array_keys(array_filter($ms, static fn($m) => (int) $m['chapter'] < 3)), 3));
check($prog['next'] === 701 && $prog['levels'][7]['open'] === true && $prog['levels'][8]['open'] === false, 'після 6.5 наступна — 7.1, Рівень 8 закритий');
check(bv_world_progress([])['missions'][701] === 'locked', 'новий гравець: 7.1 закрита');

echo "\n" . ($fails === 0 ? "Усі {$total} перевірок пройдено." : "ПРОВАЛЕНО {$fails} з {$total}.") . "\n";
exit($fails === 0 ? 0 : 1);
