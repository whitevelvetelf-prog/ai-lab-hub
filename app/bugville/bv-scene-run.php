<?php

declare(strict_types=1);

/**
 * Багвіль — сцена «Прогін» (run_scene, Глава 3, Етап I): живий прилад ярмарку — каса каруселі (дорослі й дитячі квитки)
 * і, у режимі run, список тест-кейсів поруч.
 *
 * Режими (поле mode):
 *   run     — 8.3 run: 4 тест-кейси; гравець сам виконує кроки на касі (op 'run' {a, c}) і ставить кожному позначку
 *             «пройшла / не пройшла / заблокована» (op 'mark' {marks: [...]}). Позначку приймають лише для виконаних кроків.
 *             Одна поломка ламає рівно один тест-кейс; у половині варіантів дитячі квитки недоступні — один кейс заблоковано;
 *   explore — 8.4 explore: без сценарію, 2 сховані поломки; після покупки гравець може сказати «Це поломка!» (op 'flag')
 *             про останній результат. Покупок не більше bugville_run_explore_buys (за замовчуванням 15).
 * Як поводиться каса, які кейси ламаються й що правильно — лише на сервері (bv_run_buy — чиста функція).
 * Місії — з документа «Багвіль: Глава 3 — пропозиція», затвердженого власницею 2026-11-30.
 */

require_once __DIR__ . '/bv-config.php';
require_once __DIR__ . '/bv-content.php';

/** Поломки каси: ключ → назва картки (що сталося й як мало бути — bv_run_bug_show). */
const BV_RUN_BUGS = [
    'child_full' => 'Дитячий квиток за повною ціною',
    'zero'       => 'Покупка без квитків',
    'over'       => 'Зайвий квиток понад межу',
    'bulk'       => 'Зайва плата за велику покупку',
    'combo'      => 'Дитячі квитки не надрукувалися',
];

const BV_RUN_RIDES = ['каруселі «Зоряний кінь»', 'колеса огляду', 'гойдалок «Ластівка»', 'автодрому'];

function bv_run_generators(): array
{
    return ['run_cases' => 'bv_run_gen_cases', 'run_explore' => 'bv_run_gen_explore'];
}

function bv_run_max_wrong(): int
{
    return bv_scene_cfg_int('bugville_table_max_wrong', 6);
}

function bv_run_explore_buys(): int
{
    return bv_scene_cfg_int('bugville_run_explore_buys', 15);
}

/** Каса: ціни, межа за раз, назва атракціону. */
function bv_run_kiosk(BvRng $rng): array
{
    $p = 5 * $rng->int(4, 8);
    $c = 5 * (int) ceil($p / 10);
    if ($c === $p) {
        $c = $p - 5;
    }

    return ['p' => $p, 'c' => $c, 'm' => $rng->int(4, 6), 'ride' => $rng->pick(BV_RUN_RIDES), 'kid_off' => false, 'bug_kinds' => []];
}

function bv_run_sticker(array $k): string
{
    return "Квиток до {$k['ride']}: дорослий — {$k['p']} грн, дитячий — {$k['c']} грн. За раз — від 1 до {$k['m']} квитків.";
}

/** Скільки квитків: «1 дорослий», «3 дитячі». */
function bv_run_tickets(int $a, int $c): string
{
    $parts = [];
    if ($a > 0 || $c === 0) {
        $parts[] = bv_pl($a, 'дорослий', 'дорослі', 'дорослих');
    }
    if ($c > 0) {
        $parts[] = bv_pl($c, 'дитячий', 'дитячі', 'дитячих');
    }

    return implode(' і ', $parts);
}

/**
 * Покупка на касі. $a, $c — уже цілі 0…99 (або null — не число). Результат: ok (квитки надруковано), refused, text,
 * bugs (які поломки проявилися), kid_off (спрацювала недоступність дитячих).
 */
function bv_run_buy(array $k, ?int $a, ?int $c): array
{
    $bugs = array_flip($k['bug_kinds']);
    $out = static fn(bool $ok, string $t, array $b = [], bool $off = false) => ['ok' => $ok, 'refused' => !$ok, 'text' => $t, 'bugs' => $b, 'kid_off' => $off];
    if ($a === null || $c === null) {
        return $out(false, 'Каса: «Введіть кількість цифрами: 0, 1, 2…»');
    }
    if ($k['kid_off'] && $c > 0) {
        return $out(false, 'Каса: «Дитячі квитки сьогодні недоступні: принтер дитячих квитків вимкнено»', [], true);
    }
    $n = $a + $c;
    if ($n === 0) {
        if (isset($bugs['zero'])) {
            return $out(true, "Каса: «Надруковано 0 квитків. До сплати: {$k['p']} грн»", ['zero']);
        }

        return $out(false, 'Каса: «Виберіть хоча б один квиток»');
    }
    $found = [];
    if ($n > $k['m']) {
        if (!(isset($bugs['over']) && $n === $k['m'] + 1)) {
            return $out(false, "Каса: «За раз — не більше {$k['m']} квитків»");
        }
        $found[] = 'over';
    }
    $cp = $k['c'];
    if (isset($bugs['child_full']) && $c > 0) {
        $cp = $k['p'];
        $found[] = 'child_full';
    }
    $sum = $a * $k['p'] + $c * $cp;
    if (isset($bugs['bulk']) && $n >= 3) {
        $sum += $k['p'];
        $found[] = 'bulk';
    }
    $pc = $c;
    if (isset($bugs['combo']) && $a > 0 && $c > 0) {
        $pc = 0;
        $found[] = 'combo';
    }

    return $out(true, 'Каса: «Надруковано: ' . bv_run_tickets($a, $pc) . ". До сплати: {$sum} грн»", $found);
}

/** Правильна поведінка (для очікуваного результату тест-кейсу). */
function bv_run_expected(array $k, int $a, int $c): string
{
    $n = $a + $c;
    if ($n === 0) {
        return 'Каса відмовляє: «Виберіть хоча б один квиток»';
    }
    if ($n > $k['m']) {
        return "Каса відмовляє: «За раз — не більше {$k['m']} квитків»";
    }

    return 'Надруковано: ' . bv_run_tickets($a, $c) . '. До сплати: ' . ($a * $k['p'] + $c * $k['c']) . ' грн';
}

// ---------- 8.3 «Прогін» (run) ----------------------------------------------------------------------------------

function bv_run_gen_cases(BvRng $rng, int $missionId): array
{
    $k = bv_run_kiosk($rng);
    $m = $k['m'];
    $tpl = [
        'adult' => ['Два дорослі квитки', 2, 0], 'mix' => ['Дорослий і дитячий разом', 1, 1], 'child' => ['Два дитячі квитки', 0, 2],
        'bulk' => ['Три дорослі квитки', 3, 0], 'over' => ['На один квиток більше за межу', $m + 1, 0], 'zero' => ['Нуль квитків', 0, 0],
    ];
    for ($try = 0; $try < 200; $try++) {
        $keys = array_slice($rng->shuffle(array_keys($tpl)), 0, 4);
        $kidOff = $rng->int(0, 1) === 1;
        $bug = $rng->pick(array_keys(BV_RUN_BUGS));
        $kk = $k + ['bug_kinds' => [$bug]];
        $kk['bug_kinds'] = [$bug];
        $kk['kid_off'] = $kidOff;
        $status = [];
        foreach ($keys as $key) {
            [, $a, $c] = $tpl[$key];
            $res = bv_run_buy($kk, $a, $c);
            $status[] = $res['kid_off'] ? 'blocked' : ($res['bugs'] !== [] ? 'fail' : 'pass');
        }
        $cnt = array_count_values($status);
        if (($cnt['fail'] ?? 0) === 1 && ($cnt['blocked'] ?? 0) === ($kidOff ? 1 : 0)) {
            break;
        }
    }
    $k = $kk;
    $cases = [];
    foreach ($keys as $i => $key) {
        [$title, $a, $c] = $tpl[$key];
        $cases[] = ['n' => $i + 1, 'title' => $title, 'a' => $a, 'c' => $c,
            'steps' => "Ввести дорослих: {$a}, дитячих: {$c} і натиснути «Купити»", 'exp' => bv_run_expected($k, $a, $c)];
    }
    $def = ['id' => 'run',
        'show' => ['title' => 'Прогін завершено', 'inp' => '4 тест-кейси на касі', 'got' => implode('; ', array_map(static fn($cs, $s) => $cs['n'] . ' — '
            . ['pass' => 'пройшла', 'fail' => 'не пройшла', 'blocked' => 'заблокована'][$s], $cases, $status)),
            'exp' => 'Кожна позначка — з того, що каса показала насправді.', 'labels' => ['Що прогнали', 'Позначки', 'Чому так'],
            'say' => 'Виконати перевірки одну за одною й чесно позначити кожну — це test run, прогін. «Заблокована» — коли перевірку не вдалося навіть виконати.']];

    return ['type' => 'run_scene', 'kind' => 'run', 'mode' => 'run', 'kiosk' => $k, 'sticker' => bv_run_sticker($k), 'cases' => $cases,
        'status' => $status, 'bugs' => ['run'], 'bug_defs' => [$def],
        'hints' => ['Для кожного тест-кейсу введіть саме ті числа, що в кроках, і порівняйте відповідь каси з очікуваним.',
            'Якщо каса не дала навіть виконати кроки, перевірка не пройшла і не провалилася — вона заблокована.'],
        'intro' => 'Ярмарок відкривається! Нову касу треба прогнати за <b>тест-кейсами</b>: виконайте кроки кожного на касі, '
            . 'поставте позначку «пройшла», «не пройшла» або «заблокована» й віддайте результати майстру.'];
}

// ---------- 8.4 «Вільний пошук» (explore) -----------------------------------------------------------------------

function bv_run_gen_explore(BvRng $rng, int $missionId): array
{
    $k = bv_run_kiosk($rng);
    $k['bug_kinds'] = array_slice($rng->shuffle(array_keys(BV_RUN_BUGS)), 0, 2);
    $defs = [];
    foreach ($k['bug_kinds'] as $b) {
        $defs[] = ['id' => $b, 'show' => bv_run_bug_show($k, $b)];
    }

    return ['type' => 'run_scene', 'kind' => 'explore', 'mode' => 'explore', 'kiosk' => $k, 'sticker' => bv_run_sticker($k), 'cases' => [],
        'status' => [], 'bugs' => $k['bug_kinds'], 'bug_defs' => $defs,
        'hints' => ['Спробуйте різне: лише дорослі, лише дитячі, обидва разом, нуль, межу й на крок за нею, велику покупку.',
            'Після кожної покупки порахуйте самі: скільки квитків мало надрукуватися і скільки треба заплатити.'],
        'intro' => 'Сценарію немає — лише наліпка з правилами і ' . bv_run_explore_buys() . ' покупок. Пошукайте поломки самі: це <b>вільний пошук</b>. '
            . 'Коли каса відповіла не так, як на наліпці, натисніть «Це поломка!». Знайдіть <b>2 поломки</b>.'];
}

function bv_run_bug_show(array $k, string $b): array
{
    $m = $k['m'];
    [$inp, $got, $exp] = match ($b) {
        'child_full' => ['Дитячий квиток', "Дитячий квиток коштує {$k['p']} грн, як дорослий", "Дитячий — {$k['c']} грн"],
        'zero'       => ['0 квитків', "Каса взяла {$k['p']} грн і не дала жодного квитка", 'Відмовити: «Виберіть хоча б один квиток»'],
        'over'       => [($m + 1) . ' квитків', 'Каса продала ' . ($m + 1) . " квитків, хоча за раз — до {$m}", "Відмовити: не більше {$m} за раз"],
        'bulk'       => ['3 квитки й більше', "До суми додано ще {$k['p']} грн", 'Сума — лише за квитки'],
        default      => ['Дорослий і дитячий разом', 'Дитячі квитки не надрукувалися, а гроші за них узято', 'Надрукувати всі квитки'],
    };

    return ['title' => BV_RUN_BUGS[$b], 'inp' => $inp, 'got' => $got, 'exp' => $exp,
        'say' => 'Знайдено без сценарію — просто пробуючи різне. Такий пошук — exploratory testing, коротко explore.'];
}

// ---------- Публічний вигляд, ввід, дія ------------------------------------------------------------------------

function bv_run_public(array $r): array
{
    $cases = array_map(static fn(array $c) => ['n' => $c['n'], 'title' => $c['title'], 'steps' => $c['steps'], 'exp' => $c['exp']], $r['cases']);

    return ['type' => 'run_scene', 'kind' => $r['kind'], 'mode' => $r['mode'], 'ride' => $r['kiosk']['ride'], 'sticker' => $r['sticker'],
        'cases' => $cases, 'total' => count($r['bugs']), 'min_found' => (int) $r['min_found'], 'intro' => $r['intro'], 'hints' => count($r['hints']),
        'max_actions' => bv_scene_max_actions(), 'max_wrong' => bv_run_max_wrong(), 'max_buys' => $r['mode'] === 'explore' ? bv_run_explore_buys() : null];
}

function bv_run_bug_card(array $r, string $bug): array
{
    foreach ($r['bug_defs'] as $b) {
        if ($b['id'] === $bug) {
            return $b['show'];
        }
    }

    return ['title' => 'Поломка', 'inp' => '', 'got' => '', 'exp' => '', 'say' => ''];
}

/** Рядок кількості → ціле 0…99 або null. */
function bv_run_int(mixed $v): ?int
{
    if (is_int($v)) {
        $v = (string) $v;
    }
    if (!is_string($v)) {
        return null;
    }
    $v = trim($v);

    return preg_match('/^\d{1,2}$/', $v) === 1 ? (int) $v : null;
}

/**
 * Очищення: run {a, c} (рядки до 6 символів), mark {marks: [pass|fail|blocked|null × кейси]}, flag {}. null — сміття; [] — чужа дія.
 */
function bv_run_clean(array $r, string $op, mixed $input): ?array
{
    if (!in_array($op, ['run', 'mark', 'flag'], true)) {
        return [];
    }
    if ($op === 'run') {
        if (!is_array($input) || array_diff(array_keys($input), ['a', 'c']) !== [] || count($input) !== 2) {
            return null;
        }
        foreach (['a', 'c'] as $key) {
            if (!(is_string($input[$key]) || is_int($input[$key])) || mb_strlen((string) $input[$key]) > 6) {
                return null;
            }
        }

        return ['a' => (string) $input['a'], 'c' => (string) $input['c']];
    }
    if ($op === 'flag') {
        return $r['mode'] === 'explore' && (is_array($input) && $input === []) ? ['flag' => true] : null;
    }
    if ($r['mode'] !== 'run' || !is_array($input) || array_keys($input) !== ['marks'] || !is_array($input['marks'])
        || !array_is_list($input['marks']) || count($input['marks']) !== count($r['cases'])) {
        return null;
    }
    foreach ($input['marks'] as $m) {
        if ($m !== null && !in_array($m, ['pass', 'fail', 'blocked'], true)) {
            return null;
        }
    }

    return ['marks' => $input['marks']];
}

const BV_RUN_MARK_NAMES = ['pass' => '«пройшла»', 'fail' => '«не пройшла»', 'blocked' => '«заблокована»'];

/**
 * Дія: run — покупка (реакція: kiosk_text, ok, buys_left, ran — номер кейсу, кроки якого виконано); mark — позначки;
 * flag — «Це поломка!» про останню покупку (explore).
 * @return array{0: array, 1: array}
 */
function bv_scene_run_act(array $r, array $state, string $op, array $in): array
{
    $info = static fn(string $t, array $more = []) => [['tone' => 'info', 'text' => $t, 'result' => 'info', 'wallet' => null] + $more, $state];
    if ($in === []) {
        return $info('Скористайтеся касою або поставте позначки.');
    }
    $k = $r['kiosk'];
    $wrongMax = bv_run_max_wrong();
    if ($op === 'run') {
        $buys = (int) ($state['buys'] ?? 0);
        if ($r['mode'] === 'explore' && $buys >= bv_run_explore_buys()) {
            return $info('Покупки скінчилися. Здайте те, що знайшли, або почніть з новою касою.', ['buys_left' => 0]);
        }
        $a = bv_run_int($in['a']);
        $c = bv_run_int($in['c']);
        $res = bv_run_buy($k, $a, $c);
        $state['buys'] = $buys + 1;
        $state['lb'] = $res['bugs'];   // поломки останньої покупки (для «Це поломка!»)
        $ran = null;
        foreach ($r['cases'] as $i => $cs) {
            if ($cs['a'] === $a && $cs['c'] === $c) {
                $state['ex'] = array_values(array_unique(array_merge((array) ($state['ex'] ?? []), [$i])));
                $ran = $cs['n'];
            }
        }
        $state['a'][] = ['o' => 'run', 'i' => mb_substr($in['a'] . '/' . $in['c'], 0, 20), 'r' => 'info', 'b' => null];

        return [['tone' => $res['ok'] ? 'ok' : 'info', 'text' => $res['text'], 'result' => 'info', 'wallet' => null, 'kiosk_ok' => $res['ok'],
            'ran' => $ran, 'buys_left' => $r['mode'] === 'explore' ? max(0, bv_run_explore_buys() - $state['buys']) : null], $state];
    }
    if ((int) ($state['wr'] ?? 0) >= $wrongMax) {
        return $info('Забагато хибних спроб. Майстер просить почати з новою касою.', ['locked' => true]);
    }
    $hit = null;
    $text = '';
    if ($op === 'flag') {
        if (!isset($state['lb'])) {
            return $info('Спершу купіть щось на касі, а тоді скажіть, чи це поломка.');
        }
        $new = array_values(array_diff((array) $state['lb'], (array) $state['f']));
        if ($new !== []) {
            $hit = $new[0];
        } elseif ((array) $state['lb'] !== []) {
            unset($state['lb']);

            return $info('Цю поломку ви вже записали. Пошукайте іншу.');
        } else {
            $text = 'Майстер перерахував: каса відповіла саме так, як написано на наліпці. Це не поломка.';
        }
        unset($state['lb']);
    } else {   // mark
        if (in_array(null, $in['marks'], true)) {
            return $info('Поставте позначку кожному тест-кейсу.');
        }
        $ex = (array) ($state['ex'] ?? []);
        foreach ($r['cases'] as $i => $cs) {
            if (!in_array($i, $ex, true)) {
                return $info("Спершу виконайте кроки тест-кейсу {$cs['n']} на касі: позначку ставлять лише після перевірки.");
            }
        }
        foreach ($r['cases'] as $i => $cs) {
            $got = $in['marks'][$i];
            $truth = $r['status'][$i];
            if ($got === $truth) {
                continue;
            }
            $text = "Тест-кейс {$cs['n']}: " . match (true) {
                $truth === 'blocked' => 'кроки не вдалося навіть виконати — каса не продає дитячих квитків. Це не «пройшла» і не «не пройшла», а «заблокована».',
                $got === 'blocked' => 'кроки вдалося виконати до кінця, тож він не заблокований.',
                $truth === 'fail' => 'каса відповіла не так, як в очікуваному результаті. Це «не пройшла».',
                default => 'відповідь каси збігається з очікуваним результатом. Це «пройшла».',
            };
            break;
        }
        if ($text === '') {
            $hit = 'run';
        }
    }
    if ($hit !== null) {
        $state['f'][] = $hit;
        $card = bv_run_bug_card($r, $hit);
        $react = ['tone' => 'bad', 'result' => 'bug', 'bug' => $card, 'bugs' => [$card], 'repeat_bug' => false, 'wallet' => null,
            'text' => $op === 'flag' ? 'Так, це поломка! Майстер записав її.' : 'Майстер перевірив позначки: усе чесно!'];
    } else {
        $state['wr'] = (int) ($state['wr'] ?? 0) + 1;
        $state['u'] = (int) $state['u'] + 1;
        $react = ['tone' => 'ok', 'result' => 'useless', 'text' => $text, 'wallet' => null, 'wrong_left' => max(0, $wrongMax - (int) $state['wr']),
            'locked' => (int) $state['wr'] >= $wrongMax];
    }
    $state['a'][] = ['o' => $op, 'i' => mb_substr(json_encode($in, JSON_UNESCAPED_UNICODE), 0, 200), 'r' => $react['result'], 'b' => $hit];

    return [$react, $state];
}
