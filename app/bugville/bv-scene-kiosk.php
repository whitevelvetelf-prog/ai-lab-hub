<?php

declare(strict_types=1);

/**
 * Багвіль — сцена «Квиткова каса» вокзалу (kiosk_scene, Глава 2, Етап F). Гравець сам купує квитки: вводить кількість
 * у поле або кнопками «−» / «+», натискає «Купити» і бачить чек. Потім віддає майстрові висновок карткою.
 *
 *   5.1 «Ще раз!» (reproduce): поломка буває не завжди. Викликати її самому й вибрати картку умови («лише коли квитків 4»,
 *       «від 2 дитячих квитків»). Висновок приймається лише після того, як поломку справді відтворено.
 *   6.4 «Перевір виправлення» (retest): майстер каже «виправлено». Перевірити і виправлене, і сусідні шляхи (мінус,
 *       кнопка «+»), а тоді повернути звіт із приміткою або закрити. Приблизно в третині варіантів виправлено все.
 * Як поводиться каса (де поломка, чи виправлено) — лише в правилах від seed спроби; браузер отримує bv_kiosk_public()
 * без них. Після bugville_table_max_wrong хибних висновків — нова спроба (як у таблицях).
 * Ідеї й приклади — з документа «Багвіль: Глава 2 — пропозиція» (5.1, 6.4), затвердженого власницею 2026-11-28.
 * Окремо від «Автомата» Глави 1 (bv-scenes.php), бо той рахує пляшки й монети гаманця; оформлення — те саме.
 */

require_once __DIR__ . '/bv-config.php';
require_once __DIR__ . '/bv-content.php';

const BV_KIOSK_WHY = [
    'always'   => 'Ні: у більшості покупок усе гаразд, отже, поломка буває не щоразу.',
    'one'      => 'Ні: з одним квитком каса працює правильно.',
    'over'     => 'Ні: більше дозволеного каса взагалі не продає.',
    'c_always' => 'Ні: з одним дитячим квитком ціна правильна.',
    'noadult'  => 'Ні: дорослий квиток тут ні до чого.',
    'many'     => 'Ні: справа не в загальній кількості квитків.',
    'close'    => 'Рано закривати: поломка ще трапляється. Перевірте сусідні шляхи.',
    'fixed_ok' => 'Майстер перевірив: це вже працює правильно.',
    'same'     => 'Майстер перевірив: саме це вже виправлено.',
];

function bv_kiosk_generators(): array
{
    return ['kiosk_repro' => 'bv_kiosk_gen_repro', 'kiosk_retest' => 'bv_kiosk_gen_retest'];
}

function bv_kiosk_max_wrong(): int
{
    return bv_scene_cfg_int('bugville_table_max_wrong', 6);
}

function bv_tickets(int $n): string
{
    return bv_pl($n, 'квиток', 'квитки', 'квитків');
}

/** Картки висновку: [[текст, вид], …] з видом 'ok' → перемішані тексти, індекс правильної, види. */
function bv_kiosk_cards(BvRng $rng, array $cards): array
{
    $cards = $rng->shuffle($cards);
    $ok = (int) array_search('ok', array_column($cards, 1), true);

    return [array_column($cards, 0), $ok, array_column($cards, 1)];
}

function bv_kiosk_field(string $key, string $label, int $value, int $min, int $max): array
{
    return ['key' => $key, 'label' => $label, 'value' => (string) $value, 'min' => $min, 'max' => $max];
}

/** 5.1 «Ще раз!» (reproduce): А — зайвий квиток лише на межі «за раз»; Б — дитячий за ціною дорослого від 2 дитячих. */
function bv_kiosk_gen_repro(BvRng $rng, int $missionId): array
{
    if ($rng->int(0, 1) === 0) {
        $max = $rng->int(4, 6);
        $p = 5 * $rng->int(2, 8);
        [$cards, $ok, $kinds] = bv_kiosk_cards($rng, [["Лише коли квитків {$max}", 'ok'], ['За будь-якої кількості', 'always'],
            ['Лише коли квиток один', 'one'], ['Коли квитків більше ' . $max, 'over']]);
        $show = ['title' => 'Поломку відтворено', 'inp' => 'Купили ' . bv_tickets($max), 'got' => 'Надруковано ' . ($max + 1) . ", оплачено {$max}.",
            'exp' => "Умова: лише коли квитків {$max}, на самій межі."];

        return bv_kiosk_rules('repro', 'extra', $rng, ['Квиток — ' . $p . ' грн', "Від 1 до {$max} квитків за раз"],
            'Пасажир: «Іноді каса друкує зайвий квиток».', null, [bv_kiosk_field('a', 'Квитки', 1, 1, $max)],
            ['price' => $p, 'max' => $max], $cards, $ok, $kinds, $show,
            ['Купіть різну кількість квитків і порівняйте чек: скільки оплачено, скільки надруковано?', 'Поломки люблять межі: спробуйте найбільшу кількість.']);
    }
    $p = 10 * $rng->int(2, 4);
    $c = intdiv($p, 2);
    [$cards, $ok, $kinds] = bv_kiosk_cards($rng, [['Від 2 дитячих квитків', 'ok'], ['Щоразу, коли є дитячий квиток', 'c_always'],
        ['Лише без дорослого квитка', 'noadult'], ['Лише коли всіх квитків більше 4', 'many']]);
    $show = ['title' => 'Поломку відтворено', 'inp' => 'Купили 2 дитячі квитки', 'got' => "Дитячий квиток коштував {$p} грн замість {$c}.",
        'exp' => 'Умова: від 2 дитячих квитків. З одним дитячим ціна правильна.'];

    return bv_kiosk_rules('repro', 'child', $rng, ["Дорослий квиток — {$p} грн", "Дитячий квиток — {$c} грн", 'До 6 квитків кожного виду'],
        'Пасажирка: «Дитячий квиток іноді коштує як дорослий».', null,
        [bv_kiosk_field('a', 'Дорослі', 1, 0, 6), bv_kiosk_field('c', 'Дитячі', 0, 0, 6)], ['price' => $p, 'child_price' => $c], $cards, $ok, $kinds, $show,
        ['Купуйте з різною кількістю дитячих квитків і дивіться на чек.', 'Один дитячий квиток коштує правильно. А якщо їх більше?']);
}

/** 6.4 «Перевір виправлення» (retest): А — «0 виправлено», а мінус проходить; Б — поле не пускає більше межі, а «+» пускає. */
function bv_kiosk_gen_retest(BvRng $rng, int $missionId): array
{
    $fixed = $rng->int(0, 2) === 0;
    $max = $rng->int(4, 6);
    $p = 5 * $rng->int(2, 8);
    $no = $rng->int(100, 999);
    if ($rng->int(0, 1) === 0) {
        [$cards, $ok, $kinds] = bv_kiosk_cards($rng, [['Закрити звіт: усе виправлено', $fixed ? 'ok' : 'close'],
            ['Повернути: мінус досі приймається', $fixed ? 'fixed_ok' : 'ok'], ['Повернути: 0 досі приймається', 'same']]);
        $show = ['title' => $fixed ? 'Виправлено, звіт закрито' : 'Виправлено не до кінця', 'inp' => 'Майстер: «Кількість 0 виправлено»',
            'got' => $fixed ? 'Перевірено: 0 і мінус не приймаються.' : 'Звіт повернуто: мінус досі приймається.',
            'exp' => 'Після виправлення перевіряємо і те, що лагодили, і сусідні значення.'];

        return bv_kiosk_rules('retest', 'zero', $rng, ['Квиток — ' . $p . ' грн', "Від 1 до {$max} квитків за раз"],
            null, "Звіт № {$no}: «Каса продає 0 квитків і списує гроші». Майстер: «Кількість 0 виправлено»",
            [bv_kiosk_field('a', 'Квитки', 1, 1, $max)], ['price' => $p, 'max' => $max, 'fixed' => $fixed], $cards, $ok, $kinds, $show,
            ['Спершу перевірте те, що лагодили: 0.', 'А що з числами поруч, наприклад −1? Мінус можна ввести в поле.']);
    }
    [$cards, $ok, $kinds] = bv_kiosk_cards($rng, [['Закрити звіт: усе виправлено', $fixed ? 'ok' : 'close'],
        ['Повернути: кнопкою «+» можна набрати ' . ($max + 1), $fixed ? 'fixed_ok' : 'ok'], ['Повернути: у поле досі можна ввести ' . ($max + 1), 'same']]);
    $show = ['title' => $fixed ? 'Виправлено, звіт закрито' : 'Виправлено не до кінця', 'inp' => "Майстер: «Більше {$max} ввести не можна»",
        'got' => $fixed ? 'Перевірено: ні поле, ні кнопка «+» не пускають більше межі.' : 'Звіт повернуто: кнопкою «+» можна набрати ' . ($max + 1) . '.',
        'exp' => 'Одне й те саме можна зробити різними шляхами. Перевіряємо кожен.'];

    return bv_kiosk_rules('retest', 'max', $rng, ['Квиток — ' . $p . ' грн', "Від 1 до {$max} квитків за раз"],
        null, "Звіт № {$no}: «У поле кількості можна ввести " . ($max + 1) . "». Майстер: «Більше {$max} ввести не можна»",
        [bv_kiosk_field('a', 'Квитки', 1, 1, $max)], ['price' => $p, 'max' => $max, 'fixed' => $fixed], $cards, $ok, $kinds, $show,
        ['Перевірте поле: чи справді більше межі не вводиться?', 'Кількість можна змінити й кнопками. Дійдіть «+» до межі й натисніть ще раз.']);
}

function bv_kiosk_rules(string $kind, string $variant, BvRng $rng, array $sign, ?string $complaint, ?string $report, array $fields, array $cfg,
    array $cards, int $ok, array $kinds, array $show, array $hints): array
{
    $say = $kind === 'repro'
        ? 'Викликати поломку ще раз і з\'ясувати, коли саме вона буває, — це reproduce. Тепер майстер повторить її з першого разу.'
        : 'Перевірка після виправлення — це retest. Перевіряємо і те, що лагодили, і все поруч.';
    $intro = $kind === 'repro'
        ? 'Пасажири скаржаться, але поломка буває <b>не завжди</b>. Купуйте квитки, <b>викличте поломку самі</b>, а тоді виберіть, '
            . 'коли саме вона трапляється.'
        : 'Майстер каже, що поломку <b>виправлено</b>. Перевірте це самі: і те, що лагодили, і <b>сусідні шляхи</b>. '
            . 'Тоді закрийте звіт або поверніть його майстрові з приміткою.';

    return ['type' => 'kiosk_scene', 'kind' => $kind, 'variant' => $variant, 'sign' => $sign, 'complaint' => $complaint, 'report' => $report,
        'fields' => $fields, 'cards' => $cards, 'ok_card' => $ok, 'card_kinds' => $kinds, 'fixed' => (bool) ($cfg['fixed'] ?? false),
        'price' => (int) $cfg['price'], 'child_price' => (int) ($cfg['child_price'] ?? 0), 'max' => (int) ($cfg['max'] ?? 6),
        'bugs' => [$kind], 'bug_defs' => [['id' => $kind, 'show' => $show + ['say' => $say, 'labels' => ['Що', 'Що сталося', 'Висновок']]]],
        'hints' => $hints, 'intro' => $intro];
}

// ---------- Публічний вигляд, ввід, дія ------------------------------------------------------------------------

function bv_kiosk_public(array $r): array
{
    return ['type' => 'kiosk_scene', 'kind' => $r['kind'], 'variant' => $r['variant'], 'sign' => $r['sign'], 'complaint' => $r['complaint'],
        'report' => $r['report'], 'fields' => array_map(static fn(array $f) => ['key' => $f['key'], 'label' => $f['label'], 'value' => $f['value']], $r['fields']),
        'cards' => $r['cards'], 'total' => count($r['bugs']), 'min_found' => (int) $r['min_found'], 'intro' => $r['intro'],
        'hints' => count($r['hints']), 'max_actions' => bv_scene_max_actions(), 'max_input' => bv_scene_max_input(), 'max_wrong' => bv_kiosk_max_wrong()];
}

function bv_kiosk_bug_card(array $r, string $bug): array
{
    return $r['bug_defs'][0]['show'] ?? ['title' => 'Поломка', 'inp' => '', 'got' => '', 'exp' => '', 'say' => ''];
}

/** Очищення вводу. kiosk: {do: buy|plus|minus, f?: ключ поля, values: {ключ: рядок ≤ max_input}}; verdict: {card: індекс}. */
function bv_kiosk_clean(array $r, string $op, mixed $input): ?array
{
    if (!is_array($input)) {
        return null;
    }
    if ($op === 'verdict') {
        $c = $input['card'] ?? null;

        return array_keys($input) === ['card'] && is_int($c) && $c >= 0 && $c < count($r['cards']) ? ['card' => $c] : null;
    }
    if ($op !== 'kiosk') {
        return [];
    }
    $keys = array_column($r['fields'], 'key');
    $do = $input['do'] ?? null;
    $vals = $input['values'] ?? null;
    if (!in_array($do, ['buy', 'plus', 'minus'], true) || !is_array($vals) || array_diff(array_keys($input), ['do', 'f', 'values']) !== []
        || array_diff(array_keys($vals), $keys) !== [] || count($vals) !== count($keys)) {
        return null;
    }
    $f = $input['f'] ?? $keys[0];
    if ($do !== 'buy' && !in_array($f, $keys, true)) {
        return null;
    }
    $out = [];
    foreach ($keys as $k) {
        $v = bv_scene_clean_input($vals[$k]);
        if ($v === null) {
            return null;
        }
        $out[$k] = trim($v);
    }

    return ['do' => $do, 'f' => $f, 'values' => $out];
}

/** Ціле з поля («−2», «3»); null — не число. */
function bv_kiosk_int(string $s): ?int
{
    $s = str_replace('−', '-', $s);
    if (preg_match('/^-?\d{1,6}$/', $s) !== 1) {
        return null;
    }

    return (int) $s;
}

/**
 * Дія біля каси. Реакція: tone, text, result (ok | info | bug | useless), receipt (рядки чека), values (нові значення полів),
 * repro (true — поломку щойно викликано), wrong_left, locked.
 * @return array{0: array, 1: array}
 */
function bv_scene_kiosk_act(array $r, array $state, string $op, array $in): array
{
    $k = (array) ($state['k'] ?? []);
    $info = static function (string $t, array $more = []) use (&$state, &$k): array {
        $state['k'] = $k;

        return [['tone' => 'info', 'text' => $t, 'result' => 'info', 'wallet' => null] + $more, $state];
    };
    if ($in === []) {
        return $info('Купуйте квитки кнопкою «Купити», а висновок віддайте карткою.');
    }
    $max = (int) $r['max'];
    $p = (int) $r['price'];
    $v = $r['variant'];
    $react = ['tone' => 'ok', 'text' => '', 'result' => 'ok', 'wallet' => null];
    if ($op === 'verdict') {
        if ((int) ($state['wr'] ?? 0) >= bv_kiosk_max_wrong()) {
            return $info('Забагато хибних висновків. Майстер просить почати з новою касою.', ['locked' => true]);
        }
        if (in_array($r['kind'], (array) $state['f'], true)) {
            return $info('Висновок уже прийнято. Здайте роботу майстру.');
        }
        $gate = match ($v) {
            'extra', 'child' => empty($k['rep']) ? 'Спершу викличте поломку самі: купуйте квитки й дивіться на чек.' : null,
            'zero' => empty($k['t0']) || empty($k['tn']) ? 'Перш ніж вирішувати, перевірте самі: і 0, і числа поруч, наприклад −1.' : null,
            default => empty($k['tf']) || empty($k['tp']) ? 'Перш ніж вирішувати, перевірте самі: і поле кількості, і кнопку «+» біля межі.' : null,
        };
        if ($gate !== null) {
            return $info($gate);
        }
        $card = $in['card'];
        if ($card === $r['ok_card']) {
            $state['f'][] = $r['kind'];
            $c = bv_kiosk_bug_card($r, $r['kind']);
            $react = ['tone' => 'bad', 'result' => 'bug', 'bug' => $c, 'bugs' => [$c], 'repeat_bug' => false, 'wallet' => null,
                'text' => 'Майстер погодився з висновком.'];
        } else {
            $state['wr'] = (int) ($state['wr'] ?? 0) + 1;
            $state['u'] = (int) $state['u'] + 1;
            $react = ['tone' => 'ok', 'result' => 'useless', 'wallet' => null, 'text' => BV_KIOSK_WHY[$r['card_kinds'][$card] ?? 'always'] ?? '',
                'wrong_left' => max(0, bv_kiosk_max_wrong() - (int) $state['wr']), 'locked' => (int) $state['wr'] >= bv_kiosk_max_wrong()];
        }
        $state['k'] = $k;
        $state['a'][] = ['o' => $op, 'i' => (string) $card, 'r' => $react['result'], 'b' => $react['result'] === 'bug' ? $r['kind'] : null];

        return [$react, $state];
    }

    $vals = $in['values'];
    $fields = array_column($r['fields'], null, 'key');
    if ($in['do'] !== 'buy') {   // «−» / «+» — сервер сам рахує нове значення
        $f = $fields[$in['f']];
        $n = bv_kiosk_int($vals[$in['f']]) ?? (int) $f['min'];
        if ($in['do'] === 'plus') {
            if ($n < (int) $f['max']) {
                $n = max((int) $f['min'], $n + 1);
            } elseif ($v === 'max' && $n === $max) {
                $k['tp'] = true;
                if (!$r['fixed']) {
                    $n = $max + 1;   // поломка: кнопка «+» перескакує межу, яку поле вже стереже
                    $k['rep'] = true;
                    $react['repro'] = true;
                } else {
                    $react['text'] = "Більше {$max} не можна.";
                }
            } else {
                $react['text'] = 'Більше ' . $f['max'] . ' не можна.';
            }
        } elseif ($n > (int) $f['min']) {
            $n = min((int) $f['max'], $n - 1);
        } else {
            $react['text'] = 'Менше ' . $f['min'] . ' не можна.';
        }
        $vals[$in['f']] = (string) $n;
        $react['values'] = $vals;
        $react['result'] = 'info';
        if ($react['text'] === '') {
            $react['text'] = $f['label'] . ': ' . $n . '.';
        }
        $state['k'] = $k;
        $state['a'][] = ['o' => $op, 'i' => $in['do'] . ':' . $n, 'r' => 'info', 'b' => null];

        return [$react, $state];
    }

    $nums = [];
    foreach ($vals as $key => $s) {
        $n = bv_kiosk_int($s);
        if ($n === null) {
            return $info('Введіть кількість числом.');
        }
        $nums[$key] = $n;
    }
    $receipt = null;
    if ($v === 'child') {
        $a = $nums['a'];
        $c = $nums['c'];
        if ($a < 0 || $c < 0 || $a > 6 || $c > 6 || $a + $c < 1) {
            return $info('Можна від 0 до 6 квитків кожного виду, разом — хоча б один.');
        }
        $cp = $c >= 2 ? $p : (int) $r['child_price'];   // поломка: від 2 дитячих кожен коштує як дорослий
        if ($c >= 2) {
            $k['rep'] = true;
            $react['repro'] = true;
        }
        $receipt = ["Дорослі: {$a} × {$p} грн", "Дитячі: {$c} × {$cp} грн", 'Разом: ' . ($a * $p + $c * $cp) . ' грн',
            'Надруковано: ' . bv_tickets($a + $c)];
    } else {
        $n = $nums['a'];
        if ($v === 'zero' && $n === 0) {
            $k['t0'] = true;
        }
        if ($v === 'zero' && $n < 0) {
            $k['tn'] = true;
        }
        if ($v === 'max' && $n > $max) {
            $k['tf'] = true;
        }
        if ($v === 'zero' && $n < 0 && !$r['fixed']) {   // поломка: виправили лише 0, мінус проходить
            $k['rep'] = true;
            $react['repro'] = true;
            $receipt = ['Продано: ' . str_replace('-', '−', bv_tickets($n)), 'Повернено: ' . (-$n * $p) . ' грн'];
        } elseif ($n < 1 || $n > $max) {
            $react['text'] = "Кількість має бути від 1 до {$max}.";
            $react['result'] = 'info';
        } elseif ($v === 'extra' && $n === $max) {   // поломка: на самій межі друкує зайвий квиток
            $k['rep'] = true;
            $react['repro'] = true;
            $receipt = ['Оплачено: ' . bv_tickets($n) . ' × ' . $p . ' грн = ' . ($n * $p) . ' грн', 'Надруковано: ' . bv_tickets($n + 1)];
        } else {
            $receipt = ['Оплачено: ' . bv_tickets($n) . ' × ' . $p . ' грн = ' . ($n * $p) . ' грн', 'Надруковано: ' . bv_tickets($n)];
        }
    }
    if ($receipt !== null) {
        $react['receipt'] = $receipt;
        $react['text'] = 'Каса надрукувала чек.';
    }
    if (!empty($react['repro'])) {
        $react['tone'] = 'bad';
    }
    $state['k'] = $k;
    $state['a'][] = ['o' => $op, 'i' => mb_substr(json_encode($nums), 0, 200), 'r' => $react['result'], 'b' => null];

    return [$react, $state];
}
