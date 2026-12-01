<?php

declare(strict_types=1);

/**
 * Багвіль — сцена «Консоль запитів» (api_scene, Глава 5, Етап P). Каса порту й застосунок квитків обмінюються
 * повідомленнями через «телеграф міста» (API). Гравець складає запит із кнопок — дія (отримати / створити / скасувати),
 * адреса (/tickets, /tickets/N, /schedule), кількість квитків і перемикач «з ключем / без ключа» — і надсилає
 * (op 'send'); сервер повертає код відповіді й тіло рядками «поле: значення». Справжніх запитів у мережу немає:
 * каса — вигадана, відповіді рахує ця функція.
 *
 * Режими (від місії):
 *   compose (13.1 request)  — скласти запит, щоб каса виконала доручення (купити N квитків або скасувати квиток);
 *                             поломки немає, «знахідка» — правильний запит;
 *   find    (13.3 response) — одна з відповідей каси містить поле не того виду чи не те значення; гравець торкається
 *                             рядка відповіді й тисне «Це поломка!» (op 'flag' {f: ключ поля});
 *   token   (13.4 token)    — без ключа доступу каса мала б відповідати 401, але одна адреса однаково віддає дані;
 *                             «Це поломка!» про таку відповідь (рядок вибирати не треба).
 * Де поломка — лише в правилах від seed (bv_api_public() її не містить). Хибне «Це поломка!» рахується як марна спроба;
 * після bugville_table_max_wrong сцена блокується. Місії — з документа «Багвіль: Глава 5 — пропозиція»
 * (затверджено власницею 2026-12-01).
 */

require_once __DIR__ . '/bv-config.php';
require_once __DIR__ . '/bv-content.php';

/** Дії запиту: ключ → напис на кнопці (метод HTTP у дужках — те саме слово, яке побачать у справжніх інструментах). */
const BV_API_METHODS = ['get' => 'Отримати (GET)', 'post' => 'Створити (POST)', 'delete' => 'Скасувати (DELETE)'];
/** Каса тестова: дані не змінюються між запитами. */
const BV_API_TEST_NOTE = 'Каса тестова: кожен запит бачить ті самі початкові дані — продане й скасоване не зберігається.';
/** Найбільша кількість квитків у полі даних (0 — поле порожнє). */
const BV_API_MAX_N = 4;
/** Підписи полів відповіді: ключ → українською. */
const BV_API_FIELDS = ['route' => 'рейс', 'date' => 'відправлення', 'price' => 'ціна, грн', 'seats' => 'вільних місць', 'count' => 'квитків',
    'ids' => 'номери квитків', 'id' => 'номер квитка', 'owner' => 'власник', 'sold' => 'продано', 'sum' => 'до сплати, грн',
    'status' => 'стан', 'refund' => 'повернуто, грн', 'error' => 'помилка'];
/** Що означає код відповіді (для показу поруч із числом). */
const BV_API_CODES = [200 => 'усе гаразд', 400 => 'помилка в запиті', 401 => 'немає ключа доступу', 404 => 'не знайдено', 500 => 'помилка сервера'];

/** Поломки 13.3: ключ → [дія, адреса, поле, що показано не так (для картки), як мало бути]. */
const BV_API_FIND_BUGS = [
    'price_text'  => ['get', 'schedule', 'price', 'Ціна прийшла текстом «"{p}"» у лапках, а не числом: застосунок не зможе порахувати суму.', 'Ціна — число {p}, без лапок.'],
    'date_past'   => ['get', 'schedule', 'date', 'Дата відправлення — {old}, тобто в минулому: на такий рейс квиток не купиш.', 'Відправлення — {date}, у майбутньому.'],
    'seats_minus' => ['get', 'schedule', 'seats', 'Вільних місць: -3. Місць не може бути менше нуля.', 'Кількість місць — нуль або більше.'],
    'ticket_id'   => ['get', 'ticket', 'id', 'Просили квиток №{mine}, а прийшов №{wrong}.', 'У відповіді — той самий номер, що в адресі: {mine}.'],
    'list_count'  => ['get', 'tickets', 'count', 'Поле «квитків» каже {more}, а номерів у списку {n}.', 'Кількість квитків дорівнює кількості номерів у списку.'],
    'sum_wrong'   => ['post', 'tickets', 'sum', 'До сплати на {p} грн більше, ніж кількість × ціна.', 'До сплати = кількість × ціна.'],
    'refund_zero' => ['delete', 'ticket', 'refund', 'Квиток скасовано, але повернуто 0 грн.', 'За правилами каси при скасуванні повертають усю ціну: {p} грн.'],
];
/** Поломки 13.4: адреса й дія, які без ключа однаково віддають дані: ключ → [дія, адреса, що сталося]. */
const BV_API_TOKEN_BUGS = [
    'list'   => ['get', 'tickets', 'Без ключа каса віддала список квитків — і не ваших, а чужих.'],
    'one'    => ['get', 'ticket', 'Без ключа каса показала квиток разом з іменем власника.'],
    'cancel' => ['delete', 'ticket', 'Без ключа каса скасувала квиток: так будь-хто може скасувати чужу поїздку.'],
    'buy'    => ['post', 'tickets', 'Без ключа каса продала квитки — невідомо, на чий рахунок.'],
];

function bv_api_generators(): array
{
    return ['api_request' => 'bv_api_gen_request', 'api_response' => 'bv_api_gen_response', 'api_token' => 'bv_api_gen_token'];
}

function bv_api_max_wrong(): int
{
    return bv_scene_cfg_int('bugville_table_max_wrong', 6);
}

/** Спільна основа: рейс, дата, ціна, номери квитків — від seed. */
function bv_api_base(BvRng $rng): array
{
    $ferry = $rng->pick(['Чайка', 'Хвиля', 'Дельфін', 'Бриз', 'Маяк']);
    $isle = $rng->pick(['Острів Годинників', 'Зелений острів', 'Острів Маяка', 'Піщана коса']);
    $mine = $rng->int(3, 9);
    $other = $mine + $rng->int(2, 5);
    $day = $rng->int(10, 27);
    $month = $rng->pick(['06', '07', '08']);

    return ['ferry' => $ferry, 'isle' => $isle, 'route' => "{$ferry} → {$isle}", 'today' => "2026-{$month}-" . sprintf('%02d', $day - 2),
        'date' => "2026-{$month}-{$day} " . $rng->pick(['09:30', '11:00', '14:15', '17:40']), 'price' => 10 * $rng->int(2, 6),
        'seats' => $rng->int(6, 14), 'own' => [$mine, $other], 'mine' => $mine, 'missing' => $rng->int(90, 99),
        'stranger' => $rng->pick(['Оксана', 'Тарас', 'Ірина', 'Богдан', 'Леся'])];
}

/** Адреси консолі: ключ → текст (номери квитків — від seed). */
function bv_api_paths(array $r): array
{
    return ['tickets' => '/tickets', 'ticket' => '/tickets/' . $r['mine'], 'nope' => '/tickets/' . $r['missing'], 'schedule' => '/schedule'];
}

/** Запит одним рядком, як у журналі: «POST /tickets · кількість 2 · без ключа». */
function bv_api_req_text(array $r, array $q): string
{
    return strtoupper($q['m']) . ' ' . bv_api_paths($r)[$q['p']] . ($q['m'] === 'post' && $q['n'] > 0 ? ' · кількість ' . $q['n'] : '')
        . ($q['k'] ? '' : ' · без ключа');
}

function bv_api_rules(string $kind, string $mode, array $b, array $extra, array $def, array $hints, string $intro): array
{
    return ['type' => 'api_scene', 'kind' => $kind, 'mode' => $mode, 'place_title' => 'Каса порту · рейс «' . $b['route'] . '»'] + $b + $extra
        + ['bugs' => [$def['id']], 'bug_defs' => [$def], 'hints' => $hints, 'intro' => $intro];
}

/** 13.1 «Лист до каси» (request): доручення — купити N квитків або скасувати свій квиток. */
function bv_api_gen_request(BvRng $rng, int $missionId): array
{
    $b = bv_api_base($rng);
    $task = $rng->pick(['buy', 'buy', 'cancel']);
    $n = $rng->int(2, BV_API_MAX_N);
    $goal = $task === 'buy' ? ['m' => 'post', 'p' => 'tickets', 'n' => $n] : ['m' => 'delete', 'p' => 'ticket', 'n' => 0];
    $paths = bv_api_paths($b);
    $want = $task === 'buy' ? "купити <b>{$n} квитки</b> на рейс «{$b['route']}»" : "скасувати <b>квиток №{$b['mine']}</b>";
    $def = ['id' => 'request',
        'show' => ['title' => 'Запит складено', 'inp' => $task === 'buy' ? "Купити {$n} квитки" : "Скасувати квиток №{$b['mine']}",
            'got' => strtoupper($goal['m']) . ' ' . $paths[$goal['p']] . ($task === 'buy' ? " · кількість {$n}" : '') . ' · з ключем → 200',
            'exp' => 'Дія, адреса, дані й ключ доступу — кожна частина на своєму місці, і каса зрозуміла з першого разу.',
            'labels' => ['Доручення', 'Запит', 'Чому спрацювало'],
            'say' => 'Повідомлення, яке одна програма надсилає іншій, — це request, запит. У ньому дія, адреса, дані й ключ доступу.']];

    return bv_api_rules('request', 'compose', $b, ['goal' => $goal, 'task' => $task, 'facts' => ['Ваші квитки: №' . implode(', №', $b['own']) . '.',
        "Рейс «{$b['route']}», ціна квитка — {$b['price']} грн.", BV_API_TEST_NOTE]], $def,
        [$task === 'buy' ? 'Нові квитки — це «Створити» на адресі списку квитків /tickets, а скільки — у полі «кількість».'
            : 'Скасовують один конкретний квиток — його номер стоїть в адресі.', 'Без ключа доступу каса нічого не продає й не скасовує.'],
        "Застосунок квитків ще не вміє говорити з касою — запити складаємо вручну. Доручення: {$want}. "
        . 'Складіть запит із частин — <b>дія, адреса, дані, ключ</b> — і надішліть. Каса відповість кодом і повідомленням.');
}

/** 13.3 «Дивна відповідь» (response): одна відповідь каси — з полем не того виду чи не тим значенням. */
function bv_api_gen_response(BvRng $rng, int $missionId): array
{
    $b = bv_api_base($rng);
    $key = $rng->pick(array_keys(BV_API_FIND_BUGS));
    [$m, $p, $field, $got, $exp] = BV_API_FIND_BUGS[$key];
    $old = (2026 - $rng->int(3, 7)) . substr($b['date'], 4);
    $wrong = $b['mine'] + 1;
    $sub = ['{p}' => (string) $b['price'], '{old}' => $old, '{date}' => $b['date'], '{mine}' => (string) $b['mine'], '{wrong}' => (string) $wrong,
        '{more}' => (string) (count($b['own']) + 1), '{n}' => (string) count($b['own'])];
    $paths = bv_api_paths($b);
    $def = ['id' => 'response',
        'show' => ['title' => 'Дивна відповідь', 'inp' => strtoupper($m) . ' ' . $paths[$p], 'got' => strtr($got, $sub), 'exp' => strtr($exp, $sub),
            'labels' => ['Запит', 'Що у відповіді', 'Як мало бути'],
            'say' => 'Те, що програма надсилає у відповідь на запит, — це response, відповідь. Код 200 ще не означає, що в ній усе правильно: читайте кожне поле.']];

    return bv_api_rules('response', 'find', $b, ['bug' => ['key' => $key, 'm' => $m, 'p' => $p, 'k' => null, 'field' => $field, 'old' => $old, 'wrong' => $wrong],
        'facts' => bv_api_facts($b)], $def,
        ['Надішліть різні запити з ключем — «Отримати» розклад, список, свій квиток; «Створити» квитки; «Скасувати» квиток — і читайте кожен рядок відповіді.',
            'Звіряйте з правилами каси: число — без лапок, дата — у майбутньому, номер — той, що в адресі, суми — за ціною.'],
        'Каса відповідає застосунку кодом <b>200</b> — «усе гаразд». Але в одній відповіді щось не так: поле <b>не того виду</b> чи <b>не те значення</b>. '
        . 'Надсилайте запити, читайте відповіді й звіряйте з правилами каси. Знайшли — торкніться рядка й натисніть «Це поломка!».');
}

/** 13.4 «Без ключа» (token): одна адреса без ключа віддає дані замість 401. */
function bv_api_gen_token(BvRng $rng, int $missionId): array
{
    $b = bv_api_base($rng);
    $key = $rng->pick(array_keys(BV_API_TOKEN_BUGS));
    [$m, $p, $why] = BV_API_TOKEN_BUGS[$key];
    $paths = bv_api_paths($b);
    $def = ['id' => 'token',
        'show' => ['title' => 'Каса відповіла без ключа', 'inp' => strtoupper($m) . ' ' . $paths[$p] . ' · без ключа', 'got' => 'Код 200. ' . $why,
            'exp' => 'Без ключа — код 401 «немає ключа доступу», і жодних даних.', 'labels' => ['Запит', 'Що сталося', 'Як мало бути'],
            'say' => 'Ключ доступу, який доводить, що запит надіслала саме ця людина чи програма, — це token. Перевіряють і з ключем, і без нього: без ключа чужі дані не віддають.']];

    return bv_api_rules('token', 'token', $b, ['bug' => ['key' => $key, 'm' => $m, 'p' => $p, 'k' => false, 'field' => null],
        'facts' => bv_api_facts($b)], $def,
        ['Вимкніть ключ і по черзі надсилайте запити на кожну адресу: «Отримати», «Створити», «Скасувати».', 'Без ключа відповідь має бути 401 — крім розкладу: його бачать усі.'],
        'Кожен запит застосунку несе <b>ключ доступу</b> — так каса знає, чиї це квитки. Перевірте, що буде <b>без ключа</b>: каса має відмовляти кодом 401. '
        . 'Якщо якась адреса однаково віддасть дані чи щось змінить, натисніть «Це поломка!».');
}

/** Правила каси для 13.3–13.4 (те, з чим звіряють відповіді). */
function bv_api_facts(array $b): array
{
    return ['Правила каси:', "Сьогодні: {$b['today']}. Рейси — лише в майбутньому.", "Ціна квитка — {$b['price']} грн (число). До сплати = кількість × ціна.",
        'Скасування повертає всю ціну квитка.', 'Ваші квитки бачите лише ви — з вашим ключем доступу.', 'Розклад бачать усі, навіть без ключа.',
        BV_API_TEST_NOTE];
}

// ---------- Що відповідає каса ---------------------------------------------------------------------------------------

/**
 * Відповідь без поломок: [код, рядки [[ключ, значення], …]]. Каса тестова: кожен запит — з тими самими початковими даними
 * (продане й скасоване не зберігається), тож будь-яку відповідь можна отримати ще раз.
 */
function bv_api_respond_ok(array $r, array $q): array
{
    $err = static fn(int $c, string $t) => [$c, [['error', $t]]];
    if ($q['p'] === 'schedule') {
        return $q['m'] === 'get' ? [200, [['route', $r['route']], ['date', $r['date']], ['price', $r['price']], ['seats', $r['seats']]]]
            : $err(400, 'Розклад можна лише отримати (GET).');
    }
    if (!$q['k']) {
        return $err(401, 'Потрібен ключ доступу.');
    }
    if ($q['p'] === 'nope') {
        return $q['m'] === 'post' ? $err(400, 'Новий квиток створюють на адресі /tickets.') : $err(404, 'Квиток №' . $r['missing'] . ' не знайдено.');
    }
    if ($q['p'] === 'ticket') {
        return match ($q['m']) {
            'get' => [200, [['id', $r['mine']], ['route', $r['route']], ['date', $r['date']], ['price', $r['price']], ['owner', 'ви']]],
            'delete' => [200, [['id', $r['mine']], ['status', 'скасовано'], ['refund', $r['price']]]],
            default => $err(400, 'Новий квиток створюють на адресі /tickets.'),
        };
    }
    // /tickets
    if ($q['m'] === 'get') {
        return [200, [['count', count($r['own'])], ['ids', $r['own']], ['owner', 'ви']]];
    }
    if ($q['m'] === 'delete') {
        return $err(400, 'Який квиток скасувати? Номер ставлять в адресу: /tickets/номер.');
    }
    if ($q['n'] === 0) {
        return $err(400, 'Не вказано кількість квитків.');
    }
    $nx = max($r['own']) + 1;

    return [200, [['sold', $q['n']], ['ids', range($nx, $nx + $q['n'] - 1)], ['sum', $q['n'] * $r['price']]]];
}

/** Чи цей запит влучає в поломку варіанта (дія й адреса збігаються; для token — лише без ключа, для find — лише з ключем і з 200). */
function bv_api_bug_hits(array $r, array $q, int $code): bool
{
    $b = $r['bug'] ?? null;
    if (!is_array($b) || $b['m'] !== $q['m'] || $b['p'] !== $q['p']) {
        return false;
    }
    if ($r['mode'] === 'token') {
        return !$q['k'] && ($q['m'] !== 'post' || $q['n'] > 0);
    }

    return $code === 200 && ($q['k'] || $q['p'] === 'schedule');
}

/** Відповідь каси з поломкою варіанта: [код, рядки, чи це поломка]. */
function bv_api_respond(array $r, array $q): array
{
    if ($r['mode'] === 'token' && bv_api_bug_hits($r, $q, 200)) {
        [$code, $lines] = bv_api_respond_ok($r, ['k' => true] + $q);
        // Без ключа каса «не знає», чиї квитки, і віддає чужі.
        $lines = array_map(static fn(array $l) => $l[0] === 'owner' ? ['owner', $r['stranger']] : $l, $lines);

        return [$code, $lines, $code === 200];
    }
    [$code, $lines] = bv_api_respond_ok($r, $q);
    if ($r['mode'] !== 'find' || !bv_api_bug_hits($r, $q, $code)) {
        return [$code, $lines, false];
    }
    $b = $r['bug'];
    $more = 0;
    foreach ($lines as $i => [$k, $v]) {
        if ($k !== $b['field']) {
            continue;
        }
        $lines[$i][1] = match ($b['key']) {
            'price_text' => (string) $v,
            'date_past' => $b['old'],
            'seats_minus' => -3,
            'ticket_id' => $b['wrong'],
            'list_count' => $v + 1,
            'sum_wrong' => $v + $r['price'],
            'refund_zero' => 0,
            default => $v,
        };
        $more++;
    }

    return [$code, $lines, $more > 0];
}

// ---------- Публічний вигляд, ввід, дія ------------------------------------------------------------------------

function bv_api_public(array $r): array
{
    $pub = ['type' => 'api_scene', 'kind' => $r['kind'], 'mode' => $r['mode'], 'place_title' => $r['place_title'], 'methods' => BV_API_METHODS,
        'paths' => bv_api_paths($r), 'max_n' => BV_API_MAX_N, 'fields' => BV_API_FIELDS, 'codes' => BV_API_CODES, 'facts' => $r['facts'] ?? [],
        'total' => count($r['bugs']), 'min_found' => (int) $r['min_found'], 'intro' => $r['intro'], 'hints' => count($r['hints']),
        'max_actions' => bv_scene_max_actions(), 'max_wrong' => bv_api_max_wrong(), 'flag' => $r['mode'] !== 'compose',
        'pick_line' => $r['mode'] === 'find'];

    return $pub;
}

function bv_api_bug_card(array $r, string $bug): array
{
    foreach ($r['bug_defs'] as $b) {
        if ($b['id'] === $bug) {
            return $b['show'];
        }
    }

    return ['title' => 'Поломка', 'inp' => '', 'got' => '', 'exp' => '', 'say' => ''];
}

/**
 * Очищення вводу: send → {m, p, n, k}; flag → {} або {f: ключ поля}. null — сміття; [] — чужа дія.
 */
function bv_api_clean(array $r, string $op, mixed $input): ?array
{
    if ($op === 'flag') {
        if ($input === null || $input === []) {
            return ['flag' => true, 'f' => null];
        }
        if (is_array($input) && array_keys($input) === ['f'] && (is_null($input['f']) || (is_string($input['f']) && isset(BV_API_FIELDS[$input['f']])))) {
            return ['flag' => true, 'f' => $input['f']];
        }

        return null;
    }
    if ($op !== 'send') {
        return [];
    }
    if (!is_array($input)) {
        return null;
    }
    $keys = array_keys($input);
    sort($keys);
    if ($keys !== ['k', 'm', 'n', 'p'] || !is_string($input['m']) || !isset(BV_API_METHODS[$input['m']]) || !is_string($input['p'])
        || !isset(bv_api_paths($r)[$input['p']]) || !is_int($input['n']) || $input['n'] < 0 || $input['n'] > BV_API_MAX_N || !is_bool($input['k'])) {
        return null;
    }

    return ['m' => $input['m'], 'p' => $input['p'], 'n' => $input['n'], 'k' => $input['k']];
}

/** Чому відповідь правильна (пояснення хибної тривоги). */
function bv_api_why_ok(array $r, array $lr, ?string $field): string
{
    $code = (int) $lr['c'];
    if ($code !== 200) {
        return 'Каса правильно відповіла ' . $code . ' — «' . (BV_API_CODES[$code] ?? '') . '»: ' . bv_lcfirst((string) ($lr['l'][0][1] ?? '')) . '';
    }
    if ($r['mode'] === 'token') {
        return $lr['k'] ? 'З ключем каса й має віддавати ваші дані. Перевірте, що буде без ключа.'
            : 'Розклад бачать усі, навіть без ключа: тут 200 — правильно.';
    }
    foreach ($lr['l'] as [$k, $v]) {
        if ($k === $field) {
            return 'Рядок «' . $k . ': ' . bv_api_show($v) . '» правильний: він збігається з правилами каси.';
        }
    }

    return 'У цій відповіді все збігається з правилами каси.';
}

/** Значення, як його показує консоль: число — як є, текст — у лапках, список — у квадратних дужках. */
function bv_api_show(mixed $v): string
{
    return is_array($v) ? '[' . implode(', ', $v) . ']' : (is_int($v) ? (string) $v : '"' . $v . '"');
}

/** Підказка до запиту, що не виконав доручення 13.1. */
function bv_api_compose_hint(array $r, array $q, int $code): string
{
    $g = $r['goal'];
    if ($code === 200 && $q['m'] === $g['m'] && $q['p'] === $g['p'] && $q['n'] !== $g['n']) {
        return 'Каса продала ' . $q['n'] . ', а доручення — ' . $g['n'] . '. Змініть кількість.';
    }
    if ($code === 401) {
        return 'Без ключа доступу каса не знає, хто ви. Увімкніть «з ключем».';
    }
    if ($code === 200 && $q['m'] === 'get') {
        return 'Каса відповіла, але «Отримати» лише показує дані й нічого не змінює.';
    }
    if ($q['m'] !== $g['m']) {
        return $g['m'] === 'post' ? 'Нові квитки — це дія «Створити».' : 'Скасувати квиток — це дія «Скасувати».';
    }
    if ($q['p'] !== $g['p']) {
        return $g['p'] === 'tickets' ? 'Нові квитки створюють на адресі списку квитків: /tickets.' : 'Квиток скасовують на його власній адресі: /tickets/' . $r['mine'] . '.';
    }

    return 'Прочитайте, що відповіла каса, і змініть частину запиту.';
}

/**
 * Надіслати запит (send) або «Це поломка!» (flag). Реакція: tone, text, result (ok|bug|useless|info), code, code_text,
 * lines [[ключ, значення], …], req (запит рядком), wrong_left, locked.
 * Стан спроби: lr — остання відповідь {q, c, l, b (поломка?), k}.
 * @return array{0: array, 1: array}
 */
function bv_scene_api_act(array $r, array $state, string $op, array $in): array
{
    $info = static fn(string $t, array $more = []) => [['tone' => 'info', 'text' => $t, 'result' => 'info', 'wallet' => null] + $more, $state];
    if ($in === []) {
        return $info('Складіть запит і натисніть «Надіслати».');
    }
    $wrongMax = bv_api_max_wrong();
    $hit = null;
    if ($op === 'send') {
        $done = in_array($r['bugs'][0], (array) $state['f'], true);
        [$code, $lines, $isBug] = bv_api_respond($r, $in);
        $state['lr'] = ['q' => $in, 'c' => $code, 'l' => $lines, 'b' => $isBug, 'k' => $in['k']];
        $react = ['tone' => 'ok', 'result' => 'ok', 'wallet' => null, 'code' => $code, 'code_text' => BV_API_CODES[$code] ?? '', 'lines' => $lines,
            'req' => bv_api_req_text($r, $in), 'text' => 'Каса відповіла: ' . $code . ' — ' . (BV_API_CODES[$code] ?? '') . '.'];
        if ($r['mode'] === 'compose' && !$done) {
            $g = $r['goal'];
            if ($code === 200 && $in['m'] === $g['m'] && $in['p'] === $g['p'] && $in['n'] === $g['n']) {
                $hit = 'request';
                $react = ['tone' => 'bad', 'result' => 'bug', 'text' => 'Готово! Каса зрозуміла запит і виконала доручення.'] + $react;
            } else {
                $react['text'] .= ' ' . bv_api_compose_hint($r, $in, $code);
            }
        }
    } else {
        if ($r['mode'] === 'compose') {
            return $info('Тут поломки немає: складіть запит, щоб каса виконала доручення.');
        }
        if ((int) ($state['wr'] ?? 0) >= $wrongMax) {
            return $info('Забагато хибних спроб. Майстер просить почати з новою консоллю.', ['locked' => true]);
        }
        $lr = $state['lr'] ?? null;
        if (!is_array($lr)) {
            return $info('Спершу надішліть запит: майстрові потрібна відповідь, яку можна перевірити.');
        }
        if (in_array($r['bugs'][0], (array) $state['f'], true)) {
            return $info('Цю поломку ви вже знайшли. Здайте роботу майстру.');
        }
        $needField = $r['mode'] === 'find' && (int) $lr['c'] === 200;
        if ($needField && $in['f'] === null) {
            return $info('Торкніться рядка відповіді, у якому помилка, і тоді натисніть «Це поломка!».');
        }
        if ($needField && !in_array($in['f'], array_column($lr['l'], 0), true)) {
            return $info('Такого рядка в останній відповіді немає. Торкніться рядка відповіді.');
        }
        if ($lr['b'] === true && (!$needField || $in['f'] === $r['bug']['field'])) {
            $hit = $r['bugs'][0];
            $state['lr'] = null;
            $react = ['tone' => 'bad', 'result' => 'bug', 'wallet' => null,
                'text' => $r['mode'] === 'token' ? 'Так! Без ключа каса мала відповісти 401.' : 'Так! У цьому рядку відповідь не збігається з правилами каси.'];
        } else {
            $state['wr'] = (int) ($state['wr'] ?? 0) + 1;
            $state['u'] = (int) $state['u'] + 1;
            $text = $lr['b'] === true ? 'У цій відповіді справді щось не так, але не в цьому рядку. Перечитайте інші рядки.' : bv_api_why_ok($r, $lr, $in['f']);
            $react = ['tone' => 'ok', 'result' => 'useless', 'wallet' => null, 'text' => $text,
                'wrong_left' => max(0, $wrongMax - (int) $state['wr']), 'locked' => (int) $state['wr'] >= $wrongMax];
        }
    }
    if ($hit !== null) {
        $state['f'][] = $hit;
        $card = bv_api_bug_card($r, $hit);
        $react += ['bug' => $card, 'bugs' => [$card], 'repeat_bug' => false];
    }
    $state['a'][] = ['o' => $op, 'i' => $op === 'send' ? bv_api_req_text($r, $in) : (string) ($in['f'] ?? ''), 'r' => $react['result'], 'b' => $hit];

    return [$react, $state];
}
