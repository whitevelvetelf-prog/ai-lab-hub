<?php

declare(strict_types=1);

/**
 * Багвіль — сцена «Дошка майстрів» (board_scene, Глава 2, Етап E). Картки поломок і кроків розкладають по місцях дошки:
 * без перетягування — дотик до картки, потім до місця (кнопки від 44 px, клавіатура, екранний читач).
 *
 * Режими (поле mode):
 *   order   — 4.2 steps: картки кроків розкласти в порядку з історії мешканця; зайву дію — у «Не стосується поломки»;
 *   columns — 6.1 severity: по одній картці в стовпці Критична / Висока / Середня / Низька за правилами на екрані;
 *   pick    — 6.2 priority: одну картку з трьох — у «Першим у роботу» (де саме зараз найбільше людей);
 *   status  — 6.3 status: картки вже стоять у стовпцях Новий → … → Закрито; одна стоїть не там, де каже її історія.
 * Ввід — розкладка: список «місце для кожної картки» (ключ місця або null — картка в лотку). Оцінювання лише на сервері:
 * правильна розкладка (answer) і види карток (kinds) є тільки в правилах від seed спроби; браузер отримує
 * bv_board_public() без них. Після bugville_table_max_wrong хибних розкладок дошка блокується (як таблиця бібліотеки).
 * Місії й приклади — з документа «Багвіль: Глава 2 — пропозиція» (4.2, 6.1–6.3), затвердженого власницею 2026-11-28.
 */

require_once __DIR__ . '/bv-config.php';
require_once __DIR__ . '/bv-content.php';
require_once __DIR__ . '/bv-scene-report.php';
require_once __DIR__ . '/bv-scene-spec.php';

const BV_BOARD_EXTRA = [
    ['Полити квіти', 'поливає квіти біля входу'],
    ['Подивитися на годинник', 'дивиться на годинник'],
    ['Привітатися з сусідом', 'вітається із сусідом'],
    ['Поправити окуляри', 'поправляє окуляри'],
];

/** Правила серйозності (6.1): ключ стовпця → [назва, коли]. Однакові в кожному варіанті й написані на екрані. */
const BV_BOARD_SEVERITY = [
    'crit' => ['Критична', 'хтось втрачає гроші'],
    'high' => ['Висока', 'неправильний результат: видає, рахує чи показує не те'],
    'mid'  => ['Середня', 'заважає, але все працює'],
    'low'  => ['Низька', 'лише вигляд'],
];

/** Картки для 6.1: місце → стовпець → варіанти тексту ({acc}, {p} — з генератора). */
const BV_BOARD_SEVERITY_CARDS = [
    'automat' => [
        'crit' => ['Автомат забирає монети й не видає {acc}', 'Автомат списує {p} за кількість 0'],
        'high' => ['Решта на 1 монету менша, ніж треба', 'На екрані ціна — {p}, а на наліпці інша'],
        'mid'  => ['Кнопку «Купити» треба натискати двічі', 'Монети приймаються лише з другого разу'],
        'low'  => ['У слові «пляшка» на наліпці помилка: «пляжка»', 'Напис «Ціна» на екрані трохи кривий'],
    ],
    'station' => [
        'crit' => ['Каса списує гроші за квиток двічі', 'Каса бере гроші, а квиток не друкує'],
        'high' => ['Табло показує не ту платформу', 'На квитку не та дата поїздки'],
        'mid'  => ['Кнопка «Оплатити» заходить за край, але натискається', 'Касу треба торкнутися двічі, щоб вона прокинулася'],
        'low'  => ['На квитку не той колір', 'Назву вокзалу на квитку надруковано задрібно'],
    ],
    'post' => [
        'crit' => ['Бланк двічі списує плату за доставку'],
        'high' => ['Посилку записано на іншу адресу, ніж у бланку'],
        'mid'  => ['Після помилки бланк стирає всі поля, і їх доводиться вписувати знову'],
        'low'  => ['Кнопка «Надіслати» не того кольору, що інші'],
    ],
    'library' => [
        'crit' => ['Бібліотека бере штраф за книжку, яку вже повернули'],
        'high' => ['Таблиця показує не ту дату повернення'],
        'mid'  => ['Пошук книжки спрацьовує лише з другого разу'],
        'low'  => ['У назві стовпця «Читач» зайвий пробіл'],
    ],
];

const BV_BOARD_PLACE_TITLES = ['automat' => 'Автомат біля парку', 'station' => 'Вокзал', 'post' => 'Пошта', 'library' => 'Бібліотека'];

/** Стовпці шляху звіту (6.3): ключ → [назва, що означає]. */
const BV_BOARD_STATUS = [
    'new'     => ['Новий', 'звіт записали, майстер ще не брався'],
    'work'    => ['У роботі', 'майстер лагодить'],
    'fixed'   => ['Виправлено', 'майстер каже «готово», але ніхто ще не перевірив'],
    'checked' => ['Перевірено', 'перевірили: поломки більше немає'],
    'closed'  => ['Закрито', 'після перевірки звіт закрили'],
];

const BV_BOARD_STATUS_BUGS = ['Каса друкує зайвий квиток', 'Табло показує час 25:10', 'Решта на 1 монету менша', 'Поле «Телефон» приймає літери',
    'Книжку записано двічі', 'Кнопка «Оплатити» заходить за край', 'Автомат списує монети за кількість 0', 'Бланк приймає адресу без @'];

/** Чому вибір у 6.2 не перший (вид картки → пояснення майстра). */
const BV_BOARD_PRIORITY_WHY = [
    'closed' => 'Ця поломка серйозніша, але там зараз нікого немає. Серйозність каже «наскільки погано», а пріоритет — «що раніше».',
    'later'  => 'Ця поломка знадобиться лише ввечері — до того майстер встигне. Першим — те, що заважає людям уже зараз.',
    'few'    => 'Тут поломка заважає лише кільком людям. Першим — те, що заважає найбільшій кількості людей.',
];

function bv_board_generators(): array
{
    return ['board_steps' => 'bv_board_gen_steps', 'board_severity' => 'bv_board_gen_severity', 'board_priority' => 'bv_board_gen_priority',
        'board_status' => 'bv_board_gen_status', 'board_negative' => 'bv_board_gen_negative', 'board_checklist' => 'bv_board_gen_checklist',
        'board_smoke' => 'bv_board_gen_smoke', 'board_regression' => 'bv_board_gen_regression', 'board_scope' => 'bv_board_gen_scope'];
}

function bv_board_max_wrong(): int
{
    return bv_scene_cfg_int('bugville_table_max_wrong', 6);
}

/** Місце дошки: key, label, cap (скільки карток уміщує; 0 — без обмеження), note (підпис під назвою). */
function bv_bp(string $key, string $label, int $cap, string $note = ''): array
{
    return ['key' => $key, 'label' => $label, 'cap' => $cap, 'note' => $note];
}

/** Основа правил дошки. cards: [['text', 'tags' => [...], 'notes' => [...]], …]; answer, kinds — за індексом картки. */
function bv_board_rules(string $kind, string $mode, string $placeTitle, array $places, array $cards, array $answer, array $def, array $hints,
    string $intro, array $extra = []): array
{
    return ['type' => 'board_scene', 'kind' => $kind, 'mode' => $mode, 'place_title' => $placeTitle, 'places' => $places, 'cards' => $cards,
        'answer' => $answer, 'start' => $extra['start'] ?? array_fill(0, count($cards), null), 'story' => $extra['story'] ?? null,
        'facts' => $extra['facts'] ?? [], 'rules_text' => $extra['rules_text'] ?? [], 'kinds' => $extra['kinds'] ?? [],
        'wrong_hint' => $extra['wrong_hint'] ?? 'Перечитайте правила серйозності.', 'swap_pairs' => $extra['swap_pairs'] ?? [],
        'bugs' => [$def['id']], 'bug_defs' => [$def], 'hints' => $hints, 'intro' => $intro];
}

/** Перемішати картки: [[картка, відповідь, вид], …] → cards, answer, kinds в одному новому порядку. */
function bv_board_shuffle(BvRng $rng, array $rows): array
{
    $rows = $rng->shuffle($rows);

    return [array_column($rows, 0), array_column($rows, 1), array_column($rows, 2)];
}

function bv_board_card(string $text, array $tags = [], array $notes = []): array
{
    return ['text' => $text, 'tags' => $tags, 'notes' => $notes];
}

// ---------- 4.2 «Кроки по порядку» (steps) --------------------------------------------------------------------

/**
 * Історія для 4.2: кроки [картка, як це звучить в історії], що сталося в кінці, місце. Середні кроки, які можна робити
 * в будь-якому порядку, міняються місцями від seed — тож порядок треба взяти з історії, а не з досвіду.
 */
function bv_board_story(BvRng $rng): array
{
    $good = $rng->pick(BV_SCENE_BOTTLE_GOODS);
    $acc = BV_REPORT_GOODS_ACC[$good] ?? $good;
    $paid = $rng->pick([10, 20]);
    $kind = $rng->pick(['zero', 'change', 'phone', 'empty', 'date', 'dup']);
    $swap = $rng->int(0, 1) === 1;
    switch ($kind) {
        case 'zero':
            $mid = [['Ввести кількість 0', 'вводить кількість 0'], ["Вкинути {$paid} монет", "вкидає {$paid} монет"]];
            $s = ['place' => 'automat', 'first' => ["Вибрати {$acc}", "вибирає {$acc}"], 'last' => ['Натиснути «Купити»', 'натискає «Купити»'],
                'end' => 'Автомат забирає монети й нічого не видає.'];
            break;
        case 'change':
            $paid = 20;
            $p = $rng->int(3, 9);
            $q = $rng->int(1, 2);
            $due = $paid - $p * $q;
            $mid = [["Ввести кількість {$q}", "вводить кількість {$q}"], ["Вкинути {$paid} монет", "вкидає {$paid} монет"]];
            $s = ['place' => 'automat', 'first' => ["Вибрати {$acc}", "вибирає {$acc} по " . bv_coins($p)], 'last' => ['Натиснути «Купити»', 'натискає «Купити»'],
                'end' => 'Решти мало бути ' . bv_coins($due) . ', а на лотку лише ' . bv_coins($due - 1) . '.'];
            $swap = false;   // спершу кількість, потім оплата: інакше решта незрозуміла
            break;
        case 'phone':
            $val = '0' . $rng->pick(['67', '50', '63']) . $rng->pick(['абв', 'ооо', 'хх']) . $rng->int(1000, 9999);
            $who = $rng->pick(BV_NAMES);
            $mid = [["Вписати імʼя {$who}", "вписує імʼя отримувача — {$who}"], ["Ввести в «Телефон» {$val}", "вводить у «Телефон» {$val}"]];
            $s = ['place' => 'post', 'first' => ['Відкрити бланк посилки', 'відкриває бланк посилки'], 'last' => ['Натиснути «Надіслати»', 'натискає «Надіслати»'],
                'end' => 'Бланк каже «Прийнято!», хоча в телефоні літери.'];
            break;
        case 'empty':
            $city = $rng->pick(['Липова, 3', 'Садова, 12', 'Річкова, 7', 'Зелена, 5']);
            $mid = [["Вписати адресу {$city}", "вписує адресу {$city}"], ['Залишити «Імʼя» порожнім', 'пропускає поле «Імʼя»']];
            $s = ['place' => 'post', 'first' => ['Відкрити бланк посилки', 'відкриває бланк посилки'], 'last' => ['Натиснути «Надіслати»', 'натискає «Надіслати»'],
                'end' => 'Бланк каже «Прийнято!», хоча «Імʼя» — обовʼязкове поле.'];
            break;
        case 'date':
            $book = $rng->pick(BV_BOOKS);
            $d = $rng->pick(['30.02', '31.02', '31.04', '31.06', '31.09', '31.11']);
            $mid = [["Вписати книжку «{$book}»", "вписує книжку «{$book}»"], ["Вписати дату повернення {$d}", "вписує дату повернення {$d}"]];
            $s = ['place' => 'library', 'first' => ['Відкрити таблицю видачі', 'відкриває таблицю видачі'], 'last' => ['Натиснути «Зберегти»', 'натискає «Зберегти»'],
                'end' => "Таблиця зберігає неможливу дату {$d} без жодної помилки."];
            break;
        default:   // dup
            $book = $rng->pick(BV_BOOKS);
            $mid = [["Вписати книжку «{$book}»", "вписує книжку «{$book}»"], ['Натиснути «Зберегти»', 'натискає «Зберегти»']];
            $s = ['place' => 'library', 'first' => ['Відкрити таблицю видачі', 'відкриває таблицю видачі'], 'last' => ['Ще раз натиснути «Зберегти»', 'ще раз натискає «Зберегти»'],
                'end' => "Книжка «{$book}» тепер записана двічі."];
            $swap = false;
            $kind = 'dup';
    }
    if ($swap) {
        $mid = array_reverse($mid);
    }

    return ['kind' => $kind, 'place' => $s['place'], 'steps' => array_merge([$s['first']], $mid, [$s['last']]), 'end' => $s['end']];
}

function bv_board_gen_steps(BvRng $rng, int $missionId): array
{
    $name = $rng->pick(BV_NAMES);
    $st = bv_board_story($rng);
    $hasExtra = $rng->int(0, 1) === 1;
    $extra = $rng->pick(BV_BOARD_EXTRA);
    $ph = array_column($st['steps'], 1);
    // Зайву дію історія теж згадує: вона була, але до поломки не веде.
    $story = $name . ' ' . ($hasExtra ? $extra[1] . ', потім ' : '') . $ph[0] . '. Далі ' . $ph[1] . ', ' . $ph[2] . ' і нарешті ' . $ph[3] . '. ' . $st['end'];
    $rows = [];
    foreach ($st['steps'] as $k => $step) {
        $rows[] = [bv_board_card($step[0]), 'p' . ($k + 1), 'step'];
    }
    if ($hasExtra) {
        $rows[] = [bv_board_card($extra[0]), 'aside', 'extra'];
    }
    [$cards, $answer, $kinds] = bv_board_shuffle($rng, $rows);
    $places = [];
    for ($k = 1; $k <= 4; $k++) {
        $places[] = bv_bp('p' . $k, "Крок {$k}", 1);
    }
    $places[] = bv_bp('aside', 'Не стосується поломки', 0, 'сюди — дії, без яких поломка однаково сталася б');
    $def = ['id' => 'steps',
        'show' => ['title' => 'Кроки по порядку', 'inp' => 'Картки впереміш', 'got' => implode(' → ', array_column($st['steps'], 0)),
            'exp' => 'Майстер повторить кроки один за одним і побачить ту саму поломку.', 'labels' => ['Було', 'Стало', 'Чому так краще'],
            'say' => 'Тепер поломку можна повторити. Дії, які до неї ведуть, по порядку — це steps.']];

    return bv_board_rules('steps', 'order', BV_BOARD_PLACE_TITLES[$st['place']], $places, $cards, $answer, $def,
        ['Перечитайте історію: що мешканець зробив спершу, а що — наприкінці?', 'Кроки — лише дії, які ведуть до поломки. Усе інше відкладіть.'],
        'Майстер хоче повторити поломку, але кроки в записці перемішалися. Прочитайте історію й розкладіть <b>кроки по порядку</b>: '
        . 'торкніться картки, потім місця на дошці.',
        ['story' => $story, 'kinds' => $kinds]);
}

// ---------- 6.1 «Наскільки серйозно?» (severity) ----------------------------------------------------------------

function bv_board_gen_severity(BvRng $rng, int $missionId): array
{
    $place = $rng->pick(['automat', 'automat', 'station', 'station', 'post', 'library']);
    $good = $rng->pick(BV_SCENE_BOTTLE_GOODS);
    $vars = ['{acc}' => BV_REPORT_GOODS_ACC[$good] ?? $good, '{p}' => bv_coins($rng->int(3, 9))];
    $rows = [];
    foreach (BV_BOARD_SEVERITY_CARDS[$place] as $col => $texts) {
        $rows[] = [bv_board_card(strtr($rng->pick($texts), $vars)), $col, $col];
    }
    [$cards, $answer, $kinds] = bv_board_shuffle($rng, $rows);
    $places = [];
    $rulesText = [];
    foreach (BV_BOARD_SEVERITY as $key => [$label, $when]) {
        $places[] = bv_bp($key, $label, 1, $when);
        $rulesText[] = "{$label} — {$when}";
    }
    $got = [];
    foreach (BV_BOARD_SEVERITY as $col => [$label]) {
        $got[] = $label . ': «' . $cards[(int) array_search($col, $answer, true)]['text'] . '»';
    }
    $def = ['id' => 'severity',
        'show' => ['title' => 'Кожній поломці — своя серйозність', 'inp' => 'Чотири звіти без позначки',
            'got' => implode('; ', $got),
            'exp' => 'Майстри бачать, де втрачають гроші, а де лише вигляд.', 'labels' => ['Було', 'Стало', 'Чому так краще'],
            'say' => 'Наскільки погано, коли поломка трапляється, — це severity. Правила однакові для всіх звітів.']];

    return bv_board_rules('severity', 'columns', BV_BOARD_PLACE_TITLES[$place], $places, $cards, $answer, $def,
        ['Спершу знайдіть звіт, де хтось втрачає гроші, — він критичний.', 'Якщо все працює і змінюється лише вигляд — серйозність низька.'],
        'У Диспетчерській на дошці чотири звіти. Правила серйозності — на синій картці. Покладіть <b>по одному звіту в кожен стовпець</b>.',
        ['rules_text' => $rulesText, 'kinds' => $kinds]);
}

// ---------- 6.2 «Що першим?» (priority) -------------------------------------------------------------------------

function bv_board_gen_priority(BvRng $rng, int $missionId): array
{
    $sc = $rng->pick(['fair', 'station', 'library']);
    $n = 10 * $rng->int(15, 40);
    $few = $rng->int(2, 5);
    $good = $rng->pick(BV_SCENE_BOTTLE_GOODS);
    $acc = BV_REPORT_GOODS_ACC[$good] ?? $good;
    switch ($sc) {
        case 'fair':
            $when = 'до завтрашнього ярмарку';
            $facts = ['Завтра біля сцени ярмарок', 'Майстер встигне полагодити лише одну поломку'];
            $rows = [
                [bv_board_card('Автомат дає решту на 1 монету меншу', ['Біля сцени ярмарку', "завтра тут близько {$n} людей"]), 'first', 'ok'],
                [bv_board_card("Автомат забирає монети й не видає {$acc}", ['Крило Ратуші, закрите на ремонт', 'зараз тут нікого']), null, 'closed'],
                [bv_board_card('Кнопку «Купити» треба натискати двічі', ['Автомат на складі', bv_pl($few, 'людина', 'людини', 'людей') . ' на тиждень']), null, 'few'],
            ];
            $placeTitle = 'Автомати Багвіля';
            break;
        case 'station':
            $when = 'у понеділок зранку';
            $facts = ['Понеділок, 8:00 — найбільше пасажирів за тиждень', 'Майстер встигне полагодити лише одну поломку'];
            $rows = [
                [bv_board_card('Табло показує не ту платформу', ['Головна зала', "зранку тут близько {$n} пасажирів"]), 'first', 'ok'],
                [bv_board_card('Каса списує гроші за квиток двічі', ['Каса нічного рейсу', 'відкривається о 22:00']), null, 'later'],
                [bv_board_card('На квитку не той колір', ['Каса приміських потягів', bv_pl($few, 'пасажир', 'пасажири', 'пасажирів') . ' за ранок']), null, 'few'],
            ];
            $placeTitle = 'Вокзал';
            break;
        default:   // library
            $when = 'сьогодні';
            $facts = ["Сьогодні день читання: прийде близько {$n} школярів", 'Майстер встигне полагодити лише одну поломку'];
            $rows = [
                [bv_board_card('Пошук у дитячій залі не знаходить жодної книжки', ['Дитяча зала', "сьогодні тут близько {$n} школярів"]), 'first', 'ok'],
                [bv_board_card('Каса штрафів бере гроші двічі', ['Каса штрафів', 'сьогодні вихідний, зачинено']), null, 'closed'],
                [bv_board_card('У назві стовпця «Читач» зайвий пробіл', ['Архів', bv_pl($few, 'відвідувач', 'відвідувачі', 'відвідувачів') . ' на місяць']), null, 'few'],
            ];
            $placeTitle = 'Бібліотека';
    }
    [$cards, $answer, $kinds] = bv_board_shuffle($rng, $rows);
    $okIdx = (int) array_search('first', $answer, true);
    $def = ['id' => 'priority',
        'show' => ['title' => 'Спершу — те, що заважає зараз', 'inp' => 'Три звіти, а час є на один', 'got' => 'Першим: «' . $cards[$okIdx]['text'] . '»',
            'exp' => 'Тут поломка заважає найбільшій кількості людей саме тоді, коли треба.', 'labels' => ['Було', 'Стало', 'Чому так'],
            'say' => 'Серйозність каже «наскільки погано», а пріоритет — «що раніше». Що робити першим — це priority.']];

    return bv_board_rules('priority', 'pick', $placeTitle, [bv_bp('first', 'Першим у роботу', 1, 'лише одна картка')], $cards, $answer, $def,
        ['Подивіться на сірі позначки під кожним звітом: де це і скільки там людей?', 'Найсерйозніша поломка не завжди перша, якщо там зараз нікого немає.'],
        "Майстер має час лише на одну поломку {$when}. Виберіть, що він лагодить <b>першим</b>: туди, де поломка заважає найбільшій кількості людей.",
        ['facts' => $facts, 'kinds' => $kinds, 'rules_text' => ['Першим — те, що заважає найбільшій кількості людей саме тоді, коли треба']]);
}

// ---------- 6.3 «Шлях звіту» (status) ---------------------------------------------------------------------------

function bv_board_gen_status(BvRng $rng, int $missionId): array
{
    $keys = array_keys(BV_BOARD_STATUS);
    // Помилки, які трапляються насправді: закрили без перевірки, «виправлено» без роботи, «перевірено» без перевірки.
    [$true, $shown] = $rng->pick([['fixed', 'closed'], ['new', 'fixed'], ['work', 'checked'], ['fixed', 'checked'], ['work', 'closed']]);
    $bugs = array_slice($rng->shuffle(BV_BOARD_STATUS_BUGS), 0, 4);
    $others = array_slice($rng->shuffle($keys), 0, 3);
    $day = $rng->int(3, 12);
    $hist = static function (string $state, BvRng $rng, int $day, bool $note) use ($keys): array {
        $ev = ['звіт записано', 'майстер узявся лагодити', 'майстер: «Виправлено»', 'перевірка: поломки більше немає', 'звіт закрито'];
        $out = [];
        $upto = (int) array_search($state, $keys, true);
        for ($k = 0; $k <= $upto; $k++) {
            $out[] = sprintf('%02d.11', $day) . ' — ' . $ev[$k];
            $day += $rng->int(1, 2);
        }
        if ($note && $state === 'new') {
            $out[] = sprintf('%02d.11', $day) . ' — майстер: «Ще не брався, руки не дійшли»';
        }

        return $out;
    };
    $rows = [[bv_board_card($bugs[0], [], $hist($true, $rng, $day, true)), $true, 'moved', $shown]];
    foreach ($others as $k => $st) {
        $rows[] = [bv_board_card($bugs[$k + 1], [], $hist($st, $rng, $rng->int(3, 12), false)), $st, 'ok', $st];
    }
    $rows = $rng->shuffle($rows);
    $places = [];
    $rulesText = [];
    foreach (BV_BOARD_STATUS as $key => [$label, $mean]) {
        $places[] = bv_bp($key, $label, 0, $mean);
        $rulesText[] = "{$label} — {$mean}";
    }
    $def = ['id' => 'status',
        'show' => ['title' => 'Звіт там, де каже історія', 'inp' => '«' . $bugs[0] . '» у стовпці «' . BV_BOARD_STATUS[$shown][0] . '»',
            'got' => 'Перенесено в «' . BV_BOARD_STATUS[$true][0] . '»', 'exp' => 'Останній запис в історії картки: ' . BV_BOARD_STATUS[$true][1] . '.',
            'labels' => ['Було', 'Стало', 'Чому так'],
            'say' => 'Звіт не стрибає через перевірку. Де звіт зараз на своєму шляху — це status.']];

    return bv_board_rules('status', 'status', 'Диспетчерська', $places, array_column($rows, 0), array_column($rows, 1), $def,
        ['Для кожної картки подивіться на останній запис у її історії.', 'Закрити чи позначити «Перевірено» можна лише після перевірки.'],
        'На дошці Диспетчерської звіти стоять у стовпцях свого шляху. Одна картка стоїть <b>не там</b>, де каже її історія. Знайдіть її й перенесіть.',
        ['start' => array_column($rows, 3), 'kinds' => array_column($rows, 2), 'rules_text' => $rulesText]);
}

// ---------- Глава 3: 7.3 «Хороші й погані дані» (negative) і 7.5 «Чекліст пекаря» (checklist) ---------------------

/** 7.3: картки-перевірки бланка пекарні — у «Має прийняти» чи «Має відмовити» за правилами з книги вимог. */
function bv_board_gen_negative(BvRng $rng, int $missionId): array
{
    $p = bv_spec_bakery($rng);
    $dw = static fn(int $d) => bv_pl($d, 'день', 'дні', 'днів');
    $yes = [['Торт на ' . $p['max'] . ' кг', 'weight'], ['Торт на ' . $p['min'] . ' кг', 'weight'], ['Торт на ' . intdiv($p['min'] + $p['max'], 2) . ' кг', 'weight'],
        ['Напис із ' . $p['len'] . ' знаків', 'text'], ['Напис із ' . ($p['len'] - 5) . ' знаків', 'text'],
        ['Замовлення за ' . $dw($p['days']) . ' до свята', 'days'], ['Замовлення за ' . $dw($p['days'] + 4) . ' до свята', 'days'],
        ['Начинка «' . $p['fill'][0] . '»', 'filling']];
    $no = [['Торт на ' . ($p['max'] + 1) . ' кг', 'weight'], ['Торт на 0 кг', 'weight'], ['Торт на −2 кг', 'weight'],
        ['Напис із ' . ($p['len'] + 1) . ' знаків', 'text'], ['Напис із ' . ($p['len'] + 9) . ' знаків', 'text'],
        ['Замовлення за ' . $dw($p['days'] - 1) . ' до свята', 'days'], ['Замовлення сьогодні на сьогодні', 'days'],
        ['Начинка «' . $p['other_fill'] . '»', 'filling']];
    $nYes = $rng->int(2, 4);
    $rows = [];
    foreach (array_slice($rng->shuffle($yes), 0, $nYes) as [$t]) {
        $rows[] = [bv_board_card($t), 'yes', 'positive'];
    }
    foreach (array_slice($rng->shuffle($no), 0, 6 - $nYes) as [$t]) {
        $rows[] = [bv_board_card($t), 'no', 'negative'];
    }
    [$cards, $answer, $kinds] = bv_board_shuffle($rng, $rows);
    $rulesText = [$p['rules']['weight'], $p['rules']['text'], $p['rules']['days'], $p['rules']['filling']];
    $places = [bv_bp('yes', 'Має прийняти', 0, 'позитивна перевірка: дані за правилами'),
        bv_bp('no', 'Має відмовити', 0, 'негативна перевірка: дані порушують правило')];
    $def = ['id' => 'negative',
        'show' => ['title' => 'Перевірки розкладено', 'inp' => '6 карток із даними', 'got' => bv_pl($nYes, 'картка', 'картки', 'карток') . ' — «прийняти», '
            . bv_pl(6 - $nYes, 'картка', 'картки', 'карток') . ' — «відмовити»',
            'exp' => 'Бланк перевірено і з правильними, і з неправильними даними.', 'labels' => ['Було', 'Стало', 'Чому так краще'],
            'say' => 'Бланк має не лише приймати правильне, а й відмовляти неправильному. Перевірка з поганими даними — це negative test.']];

    return bv_board_rules('negative', 'columns', 'Пекарня «Рум\'яна скоринка»', $places, $cards, $answer, $def,
        ['Для кожної картки знайдіть її правило на синій картці: вага, напис, дні чи начинка.', 'Межа входить у дозволене: «до 5 кг» означає, що 5 кг — можна.'],
        'Майстер склав перевірки для бланка замовлень. Розкладіть картки: що бланк <b>має прийняти</b>, а чому — <b>відмовити</b>. Правила — на синій картці.',
        ['rules_text' => $rulesText, 'kinds' => $kinds, 'wrong_hint' => 'Звірте кожну з правилами на синій картці: межа входить у дозволене.']);
}

/** 7.5: чекліст для бланка замовлення — конкретні перевірки по одному разу; повтор, «смак» і «усе працює» — убік. */
function bv_board_gen_checklist(BvRng $rng, int $missionId): array
{
    $p = bv_spec_bakery($rng);
    $late = bv_pl($p['days'] - 1, 'день', 'дні', 'днів');
    $good = [
        'over' => ['Торт на ' . ($p['max'] + 1) . ' кг не приймається', 'Ще раз: замовити ' . ($p['max'] + 1) . ' кг не вдається'],
        'min'  => ['Торт на ' . $p['min'] . ' кг приймається', 'Перевірити, що ' . $p['min'] . ' кг теж можна замовити'],
        'text' => ['Напис із ' . ($p['len'] + 1) . ' знаків не приймається', 'Задовгий напис (' . ($p['len'] + 1) . ' знаків) бланк зупиняє'],
        'days' => ["Замовлення за {$late} до свята не приймається", "Запізніле замовлення (за {$late}) бланк зупиняє"],
        'free' => ["Від {$p['free']} грн доставка — 0 грн", "Рівно {$p['free']} грн — і доставка безкоштовна"],
        'tel'  => ['Порожнє поле «Телефон» не приймається', 'Бланк без телефону не надсилається'],
    ];
    $pick = array_slice($rng->shuffle(array_keys($good)), 0, 4);
    $rows = [];
    foreach ($pick as $k) {
        $rows[] = [bv_board_card($good[$k][0]), 'in', 'ok'];
    }
    $dupOf = $rng->pick($pick);
    $rows[] = [bv_board_card($good[$dupOf][1]), 'aside', 'dup'];
    $noise = $rng->shuffle([['Торт смачний', 'taste'], ['Вітрина пекарні чиста', 'noise'], ['Перевірити, що все працює', 'vague'], ['Пекар усміхається', 'noise']]);
    foreach (array_slice($noise, 0, 2) as [$t, $kind]) {
        $rows[] = [bv_board_card($t), 'aside', $kind];
    }
    [$cards, $answer, $kinds] = bv_board_shuffle($rng, $rows);
    $texts = array_column($cards, 'text');
    // Повтор і його «оригінал» кажуть те саме: у чеклісті може лишитися будь-який із двох.
    $pair = [(int) array_search($good[$dupOf][0], $texts, true), (int) array_search($good[$dupOf][1], $texts, true)];
    $places = [bv_bp('in', 'Чекліст бланка', 0, 'конкретні перевірки, кожна один раз'), bv_bp('aside', 'Не потрібно', 0, 'повтори й те, що бланк не перевіряє')];
    $def = ['id' => 'checklist',
        'show' => ['title' => 'Чекліст готовий', 'inp' => '7 карток', 'got' => implode('; ', array_map(static fn($k) => $good[$k][0], $pick)),
            'exp' => 'Кожен пункт можна позначити «так» чи «ні», і нічого не повторюється.', 'labels' => ['Було', 'У чеклісті', 'Чому так краще'],
            'say' => 'Короткий список того, що перевірити, без повторів і загальних слів, — це checklist.']];

    return bv_board_rules('checklist', 'columns', 'Пекарня «Рум\'яна скоринка»', $places, $cards, $answer, $def,
        ['Пункт чекліста — одна конкретна перевірка бланка. «Усе працює» — не перевірка.', 'Дві картки кажуть те саме іншими словами — одну з них відкладіть.'],
        'Пекар просить чекліст для бланка замовлення торта. Покладіть у <b>чекліст</b> лише конкретні перевірки бланка, кожну один раз. Решту — у «Не потрібно».',
        ['rules_text' => array_values($p['rules']), 'kinds' => $kinds, 'wrong_hint' => 'У чеклісті — лише конкретні перевірки бланка, без повторів.',
            'swap_pairs' => [$pair]]);
}

// ---------- Глава 3: 8.1 «Перший погляд» (smoke) і 8.2 «Не зламали старе?» (regression) ---------------------------

/** Прилади ярмарку для 8.1: головне (без чого прилад не працює) і другорядне. */
const BV_BOARD_SMOKE = [
    'kiosk' => ['Каса каруселі', ['Каса вмикається й показує ціни', 'Можна купити один дорослий квиток', 'Оплата карткою проходить', 'Квиток друкується'],
        ['Знижка на кожну 20-ту покупку за день', 'Напис «Дякуємо!» потрібним шрифтом', 'Звіт продажів за минулий місяць', 'Нічна тема екрана']],
    'lottery' => ['Лотерея ярмарку', ['Барабан лотереї крутиться', 'Можна купити один білет', 'Номер білета видно на екрані', 'Виграш показується після розіграшу'],
        ['Святкова мелодія після виграшу', 'Історія розіграшів за рік', 'Анімація конфеті', 'Переклад правил іншою мовою']],
    'map' => ['Табло з мапою ярмарку', ['Табло вмикається й показує мапу', 'На мапі є всі входи', 'Пошук атракціону за назвою знаходить його', 'Стрілка «Ви тут» на своєму місці'],
        ['Погода на завтра в куточку', 'Фото атракціонів у високій якості', 'Список минулорічних ярмарків', 'Кнопка «Поділитися мапою»']],
];

function bv_board_gen_smoke(BvRng $rng, int $missionId): array
{
    $key = $rng->pick(array_keys(BV_BOARD_SMOKE));
    [$title, $core, $extra] = BV_BOARD_SMOKE[$key];
    $rows = [];
    foreach (array_slice($rng->shuffle($core), 0, 3) as $t) {
        $rows[] = [bv_board_card($t), 'smoke', 'core'];
    }
    foreach (array_slice($rng->shuffle($extra), 0, 3) as $t) {
        $rows[] = [bv_board_card($t), 'later', 'extra'];
    }
    [$cards, $answer, $kinds] = bv_board_shuffle($rng, $rows);
    $ver = $rng->int(2, 4) . '.' . $rng->int(0, 9);
    $places = [bv_bp('smoke', 'Перевірити першим', 3, '3 місця: без цього прилад не працює'), bv_bp('later', 'Потім', 0, 'важливе, але не головне')];
    $def = ['id' => 'smoke',
        'show' => ['title' => 'Головне перевірено першим', 'inp' => "{$title}, версія {$ver}", 'got' => implode('; ', array_map(static fn($i) => $cards[$i]['text'],
            array_keys($answer, 'smoke', true))), 'exp' => 'Якщо головне не працює, решту перевіряти марно — версію повертають майстрам.',
            'labels' => ['Нова версія', 'Першим', 'Чому так'],
            'say' => 'Швидка перевірка, чи нова версія взагалі працює в головному, — це smoke test. Його роблять першим.']];

    return bv_board_rules('smoke', 'columns', $title, $places, $cards, $answer, $def,
        ['Для кожної картки спитайте: якщо це зламано, чи зможе хтось узагалі скористатися приладом?', 'Знижки, шрифти, анімації й звіти — важливі, але не головні.'],
        "Прилад «{$title}» щойно отримав версію {$ver}. До відкриття ярмарку 5 хвилин: встигнете лише <b>3 перевірки</b>. "
        . 'Покладіть у «Перевірити першим» те, без чого прилад не працює.',
        ['kinds' => $kinds, 'facts' => ["Нова версія: {$ver}", 'До відкриття: 5 хвилин', 'Часу — на 3 перевірки'],
            'wrong_hint' => 'Першим — головне: без чого прилад узагалі не працює.']);
}

/** Зміни для 8.2: що змінили → [перевірки, яких зміна торкається]; решта — з чужих змін і загальних. */
const BV_BOARD_REGRESSION = [
    'child' => ['Майстер змінив, як рахується ціна дитячого квитка', ['Ціна одного дитячого квитка', 'Сума за дорослий і дитячий квиток разом', 'Дитячий квиток у чеку']],
    'limit' => ['Майстер змінив межу: тепер за раз можна до 8 квитків', ['Покупка рівно 8 квитків', 'Покупка 9 квитків — відмова', 'Сума за велику покупку']],
    'print' => ['Майстер замінив принтер квитків', ['Квиток друкується', 'На квитку видно дату', 'Чек друкується разом із квитком']],
];
const BV_BOARD_REGRESSION_OTHER = ['Години роботи на табло', 'Колір кнопок на екрані', 'Мапа ярмарку на табло', 'Мелодія під час розіграшу лотереї'];

function bv_board_gen_regression(BvRng $rng, int $missionId): array
{
    $key = $rng->pick(array_keys(BV_BOARD_REGRESSION));
    [$change, $related] = BV_BOARD_REGRESSION[$key];
    $others = [];
    foreach (BV_BOARD_REGRESSION as $k2 => [, $rel]) {
        if ($k2 !== $key) {
            $others = array_merge($others, $rel);
        }
    }
    $rows = [];
    foreach ($related as $t) {
        $rows[] = [bv_board_card($t), 'again', 'related'];
    }
    $unrel = array_merge(array_slice($rng->shuffle(BV_BOARD_REGRESSION_OTHER), 0, 2), array_slice($rng->shuffle($others), 0, 1));
    foreach ($unrel as $t) {
        $rows[] = [bv_board_card($t), 'skip', 'unrelated'];
    }
    [$cards, $answer, $kinds] = bv_board_shuffle($rng, $rows);
    $places = [bv_bp('again', 'Перевірити ще раз', 0, 'чого зміна могла торкнутися'), bv_bp('skip', 'Не стосується зміни', 0, 'інша частина, її не чіпали')];
    $def = ['id' => 'regression',
        'show' => ['title' => 'Після зміни перевірено сусіднє', 'inp' => $change, 'got' => implode('; ', $related),
            'exp' => 'Зміна в одному місці може зламати сусіднє, що вже працювало.', 'labels' => ['Зміна', 'Перевірити ще раз', 'Чому так'],
            'say' => 'Перевірка після змін, чи не зламалося те, що вже працювало, — це regression testing.']];

    return bv_board_rules('regression', 'columns', 'Каса каруселі', $places, $cards, $answer, $def,
        ['Для кожної картки спитайте: чи бере вона участь у тому, що змінили?', 'Колір, мапа й години роботи не залежать від ціни, межі чи принтера.'],
        'Учора все працювало. Сьогодні: «' . $change . '». Виберіть, що <b>перевірити ще раз</b>, — усе, чого зміна могла торкнутися.',
        ['kinds' => $kinds, 'facts' => ['Зміна: ' . $change, 'Учора всі перевірки пройшли'],
            'wrong_hint' => 'Ще раз перевіряють усе, чого зміна могла торкнутися, і не витрачають час на інше.']);
}

// ---------- Глава 3: 9.2 «Що перевіряємо» (scope) — застосунок «Свято Багвіля» -----------------------------------------

/** Частини застосунку: ключ → [назва в листі, перевірки]. Випуск бере 2 частини, решта — «не цього разу». */
const BV_BOARD_SCOPE = [
    'tickets'  => ['купівля квитків', ['Купівля дорослого квитка', 'Купівля дитячого квитка', 'Межа квитків за одне замовлення']],
    'schedule' => ['розклад концертів', ['Розклад показує дату й час', 'Сцена концерту в розкладі', 'Пошук концерту за назвою']],
    'mail'     => ['квиток на пошту', ['Квиток приходить на пошту', 'У листі правильна дата концерту']],
    'reviews'  => ['відгуки про концерти', ['Залишити відгук про концерт', 'Зірочки у відгуку']],
    'gifts'    => ['подарункові сертифікати', ['Купити подарунковий сертифікат', 'Оплатити квиток сертифікатом']],
    'dark'     => ['темна тема', ['Темна тема в розкладі', 'Темна тема на сторінці оплати']],
];

function bv_board_gen_scope(BvRng $rng, int $missionId): array
{
    $keys = $rng->shuffle(array_keys(BV_BOARD_SCOPE));
    // У випуск завжди потрапляє одна з «основних» частин, щоб лист звучав правдоподібно.
    $core = $rng->pick(['tickets', 'schedule']);
    $in = [$core, $rng->pick(array_values(array_diff(['tickets', 'schedule', 'mail'], [$core])))];
    $out = array_values(array_diff($keys, $in));
    $rows = [];
    foreach ($in as $k) {
        foreach (array_slice($rng->shuffle(BV_BOARD_SCOPE[$k][1]), 0, 2) as $t) {
            $rows[] = [bv_board_card($t), 'now', 'in'];
        }
    }
    $outNames = [];
    foreach (array_slice($out, 0, 3) as $k) {
        $outNames[] = BV_BOARD_SCOPE[$k][0];
        $rows[] = [bv_board_card($rng->pick(BV_BOARD_SCOPE[$k][1])), 'later', 'out'];
    }
    [$cards, $answer, $kinds] = bv_board_shuffle($rng, $rows);
    $inNames = array_map(static fn($k) => BV_BOARD_SCOPE[$k][0], $in);
    $scopeLine = 'У цьому випуску: ' . implode(' і ', $inNames) . '.';
    $outLine = 'Не цього разу: ' . implode(', ', $outNames) . ' — їх доробляють.';
    $places = [bv_bp('now', 'Перевіряємо зараз', 0, 'те, що входить у випуск'), bv_bp('later', 'Не цього разу', 0, 'ще не готове або не у випуску')];
    $def = ['id' => 'scope',
        'show' => ['title' => 'Межі перевірки визначено', 'inp' => $scopeLine, 'got' => implode('; ', array_map(static fn($i) => $cards[$i]['text'],
            array_keys($answer, 'now', true))), 'exp' => 'Два дні йдуть на те, що люди отримають у цьому випуску.',
            'labels' => ['Лист команди', 'Перевіряємо зараз', 'Чому так'],
            'say' => 'Що входить у перевірку цього разу, а що ні, — це scope, межі роботи. Їх домовляються записати заздалегідь.']];

    return bv_board_rules('scope', 'columns', 'Застосунок «Свято Багвіля»', $places, $cards, $answer, $def,
        ['Для кожної картки спитайте: про яку частину застосунку вона? Чи є ця частина в рядку «У цьому випуску»?',
            'Те, що ще доробляють, перевіряти зараз марно: воно однаково зміниться.'],
        'До випуску застосунку <b>«Свято Багвіля»</b> — два дні. Команда надіслала лист, що входить у випуск. Розкладіть перевірки: '
        . '<b>«Перевіряємо зараз»</b> чи <b>«Не цього разу»</b>.',
        ['kinds' => $kinds, 'facts' => ['Лист команди:', $scopeLine, $outLine, 'До випуску: 2 дні'],
            'wrong_hint' => 'Зараз перевіряють лише те, що є в рядку «У цьому випуску».']);
}

// ---------- Публічний вигляд, ввід, дія ------------------------------------------------------------------------

/** Що бачить браузер: картки, місця, правила, початкова розкладка — без правильної розкладки й видів карток. */
function bv_board_public(array $r): array
{
    return ['type' => 'board_scene', 'kind' => $r['kind'], 'mode' => $r['mode'], 'place_title' => $r['place_title'], 'places' => $r['places'],
        'cards' => $r['cards'], 'start' => $r['start'], 'story' => $r['story'], 'facts' => $r['facts'], 'rules_text' => $r['rules_text'],
        'total' => count($r['bugs']), 'min_found' => (int) $r['min_found'], 'intro' => $r['intro'], 'hints' => count($r['hints']),
        'max_actions' => bv_scene_max_actions(), 'max_wrong' => bv_board_max_wrong()];
}

function bv_board_bug_card(array $r, string $bug): array
{
    foreach ($r['bug_defs'] as $b) {
        if ($b['id'] === $bug) {
            return $b['show'];
        }
    }

    return ['title' => 'Поломка', 'inp' => '', 'got' => '', 'exp' => '', 'say' => ''];
}

/**
 * Очищення вводу: {at: [ключ місця або null, …]} — по одному на картку; місця з дошки, не більше cap карток у місці.
 * null — сміття; [] — чужа дія (реакція «info»).
 */
function bv_board_clean(array $r, string $op, mixed $input): ?array
{
    if ($op !== 'board') {
        return [];
    }
    if (!is_array($input) || array_keys($input) !== ['at'] || !is_array($input['at']) || !array_is_list($input['at'])
        || count($input['at']) !== count($r['cards'])) {
        return null;
    }
    $caps = array_column($r['places'], 'cap', 'key');
    $used = [];
    foreach ($input['at'] as $v) {
        if ($v === null) {
            continue;
        }
        if (!is_string($v) || !array_key_exists($v, $caps)) {
            return null;
        }
        $used[$v] = ($used[$v] ?? 0) + 1;
        if ($caps[$v] > 0 && $used[$v] > $caps[$v]) {
            return null;
        }
    }

    return $input['at'];
}

/**
 * Дія на дошці («Віддати дошку майстру»). Реакція: tone, text, result (bug|useless|info), wrong_left, locked,
 * cards_wrong (індекси карток не на місці — для 6.1 і 6.3, без правильного місця).
 * @return array{0: array, 1: array}
 */
function bv_scene_board_act(array $r, array $state, string $op, array $at): array
{
    $info = static fn(string $t, array $more = []) => [['tone' => 'info', 'text' => $t, 'result' => 'info', 'wallet' => null] + $more, $state];
    if ($op !== 'board' || $at === []) {
        return $info('Розкладіть картки на дошці й натисніть «Віддати дошку майстру».');
    }
    $wrongMax = bv_board_max_wrong();
    if ((int) ($state['wr'] ?? 0) >= $wrongMax) {
        return $info('Забагато хибних спроб. Майстер просить почати з новою дошкою.', ['locked' => true]);
    }
    $def = $r['bug_defs'][0];
    if (in_array($def['id'], (array) $state['f'], true)) {
        return $info('Дошку вже розкладено. Здайте роботу майстру.');
    }
    $n = count($r['cards']);
    $answer = $r['answer'];
    foreach ((array) ($r['swap_pairs'] ?? []) as [$i, $j]) {   // дві картки про те саме — рівноцінні місцями
        if (($at[$i] ?? null) === $answer[$j] && ($at[$j] ?? null) === $answer[$i]) {
            [$answer[$i], $answer[$j]] = [$answer[$j], $answer[$i]];
        }
    }
    $title = static fn(int $k): string => '«' . $r['cards'][$k]['text'] . '»';
    if ($r['mode'] === 'pick') {
        $chosen = array_keys($at, 'first', true);
        if ($chosen === []) {
            return $info('Покладіть одну картку в «Першим у роботу».');
        }
        $wrong = $at !== array_map(static fn($a) => $a === 'first' ? 'first' : null, $answer) ? $chosen : [];
        $text = $wrong === [] ? '' : (BV_BOARD_PRIORITY_WHY[$r['kinds'][$chosen[0]] ?? 'few'] ?? '');
    } else {
        $empty = count(array_filter($at, static fn($v) => $v === null));
        if ($empty > 0) {
            return $info('На дошці ще не всі картки: у лотку ' . bv_pl($empty, 'картка', 'картки', 'карток') . '.');
        }
        $wrong = [];
        for ($k = 0; $k < $n; $k++) {
            if ($at[$k] !== $answer[$k]) {
                $wrong[] = $k;
            }
        }
        $text = '';
        if ($wrong !== [] && $r['mode'] === 'order') {
            $steps = count(array_filter($answer, static fn($a) => $a !== 'aside'));
            $okSteps = count(array_filter(array_keys($answer), static fn($k) => $answer[$k] !== 'aside' && $at[$k] === $answer[$k]));
            $parts = ["Майстер спробував повторити: на своїх місцях {$okSteps} з {$steps} кроків."];
            foreach ($wrong as $k) {
                if ($answer[$k] === 'aside') {
                    $parts[] = 'Серед кроків є дія, яка до поломки не веде.';
                } elseif ($at[$k] === 'aside') {
                    $parts[] = 'Ви відклали крок, без якого поломку не повторити.';
                }
            }
            $text = implode(' ', array_unique($parts));
        } elseif ($wrong !== [] && $r['mode'] === 'columns') {
            $text = 'Не в тому стовпці: ' . implode(', ', array_map($title, $wrong)) . '. ' . ($r['wrong_hint'] ?? 'Перечитайте правила серйозності.');
        } elseif ($wrong !== []) {   // status
            $moved = array_keys($r['kinds'], 'moved', true)[0] ?? -1;
            $ok = array_values(array_filter($wrong, static fn($k) => $k !== $moved));
            if ($ok !== []) {
                $text = 'Картка ' . $title($ok[0]) . ' стояла правильно: її історія збігається зі стовпцем.';
            } elseif ($at[$moved] !== $r['start'][$moved]) {
                $text = 'Картку ' . $title($moved) . ' ви знайшли, але стовпець не той. Подивіться на останній запис у її історії.';
            } else {
                $text = 'Одна картка досі не на своєму місці. Порівняйте останній запис в історії кожної картки з назвою стовпця.';
            }
        }
    }
    if ($wrong === []) {
        $state['f'][] = $def['id'];
        $card = bv_board_bug_card($r, $def['id']);
        $react = ['tone' => 'bad', 'result' => 'bug', 'bug' => $card, 'bugs' => [$card], 'repeat_bug' => false, 'wallet' => null,
            'text' => 'Майстер подивився на дошку: усе на своїх місцях!'];
    } else {
        $state['wr'] = (int) ($state['wr'] ?? 0) + 1;
        $state['u'] = (int) $state['u'] + 1;
        $react = ['tone' => 'ok', 'result' => 'useless', 'text' => $text, 'wallet' => null, 'wrong_left' => max(0, $wrongMax - (int) $state['wr']),
            'locked' => (int) $state['wr'] >= $wrongMax];
        if ($r['mode'] === 'columns') {
            $react['cards_wrong'] = $wrong;
        }
    }
    $state['a'][] = ['o' => $op, 'i' => mb_substr(json_encode($at, JSON_UNESCAPED_UNICODE), 0, 200), 'r' => $react['result'],
        'b' => $react['result'] === 'bug' ? $def['id'] : null];

    return [$react, $state];
}
