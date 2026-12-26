<?php

declare(strict_types=1);

/**
 * Багвіль — сцена «Книга вимог» (spec_scene, Глава 3, Етап H). Зліва — книга з правилами (вимогами), справа — робота:
 * замовлення, чернетка тест-кейсу або набір значень. Без перетягування: дотик до правила / значення, радіокнопки слотів.
 *
 * Режими (поле mode):
 *   violated — 7.1 requirement: пекарня прийняла замовлення; одне правило з книги порушено — торкнутися його;
 *              (так само 12.3 — умова приймання й 15.3 assert — автотест, що нічого не перевіряє; pick_say — своя підказка);
 *   case     — 7.2 case: зібрати тест-кейс до виділеного правила: передумова, кроки, очікуваний результат (по 3 варіанти);
 *   classes  — 7.4 class: вибрати найменше значень, щоб перевірити кожну сімʼю значень (по одному з кожної);
 *   unclear  — 9.1 criteria: застосунок «Свято Багвіля»; одна вимога розмита — торкнутися її й вибрати уточнювальне питання;
 *   pairs    — 10.3 pairwise (Глава 4): каса порту, 12 поєднань «квиток × багаж × оплата»; вибрати найменший набір рядків
 *              (6), у якому кожна пара значень двох умов трапляється хоча б раз.
 * Ввід (op 'spec'): {pick: індекс правила | null, picks: [індекси значень], slots: {ключ: індекс варіанта}}.
 * Оцінювання лише на сервері: правильне правило, правильні варіанти й сімʼї значень є тільки в правилах від seed спроби;
 * браузер отримує bv_spec_public() без них. Після bugville_table_max_wrong хибних спроб книга блокується (як дошка).
 * Місії — з документа «Багвіль: Глава 3 — пропозиція», затвердженого власницею 2026-11-30.
 */

require_once __DIR__ . '/bv-config.php';
require_once __DIR__ . '/bv-content.php';

const BV_SPEC_FILLINGS = ['шоколадна', 'вишнева', 'ванільна', 'горіхова', 'полунична', 'карамельна', 'лимонна', 'макова'];
const BV_SPEC_TEXTS = ['Вітаємо!', 'Для мами', 'Щастя тобі', 'Ура, канікули!', 'Найкращому татові', 'З днем народження!', 'З ювілеєм, бабусю!'];
const BV_SPEC_CAKES = ['Медовик', 'Наполеон', 'Празький', 'Київський', 'Чізкейк', 'Червоний оксамит'];

function bv_spec_generators(): array
{
    return ['spec_violated' => 'bv_spec_gen_violated', 'spec_case' => 'bv_spec_gen_case', 'spec_classes' => 'bv_spec_gen_classes',
        'spec_unclear' => 'bv_spec_gen_unclear', 'spec_pairs' => 'bv_spec_gen_pairs', 'spec_acceptance' => 'bv_spec_gen_acceptance',
        'spec_assert' => 'bv_spec_gen_assert'];
}

function bv_spec_max_wrong(): int
{
    return bv_scene_cfg_int('bugville_table_max_wrong', 6);
}

/** Довжина напису «зі знаками й пробілами», як рахує бланк. */
function bv_spec_len(string $s): int
{
    return mb_strlen($s);
}

/** Правила пекарні від seed: межі ваги, довжина напису, безкоштовна доставка, за скільки днів, начинки. */
function bv_spec_bakery(BvRng $rng): array
{
    $min = $rng->int(1, 2);
    $max = $rng->int(4, 6);
    $len = $rng->pick([12, 15]);
    $free = 100 * $rng->int(5, 9);
    $days = $rng->int(2, 3);
    $fill = array_slice($rng->shuffle(BV_SPEC_FILLINGS), 0, 4);
    $rules = [
        'weight'   => "Вага торта — від {$min} до {$max} кг.",
        'text'     => "Напис на торті — не довше {$len} знаків (разом із пробілами).",
        'delivery' => "Доставка безкоштовна, якщо замовлення від {$free} грн. Інакше — 50 грн.",
        'days'     => "Замовляти треба щонайменше за {$days} дні до свята.",
        'filling'  => 'Начинки: ' . implode(', ', $fill) . '. Інших немає.',
    ];

    return ['min' => $min, 'max' => $max, 'len' => $len, 'free' => $free, 'days' => $days, 'fill' => $fill,
        'other_fill' => $rng->pick(array_values(array_diff(BV_SPEC_FILLINGS, $fill))), 'rules' => $rules];
}

/** Основа правил сцени. */
function bv_spec_rules(string $kind, string $mode, array $book, array $def, array $hints, string $intro, array $extra = []): array
{
    return ['type' => 'spec_scene', 'kind' => $kind, 'mode' => $mode, 'place_title' => $extra['place_title'] ?? 'Пекарня «Рум\'яна скоринка»',
        'book_title' => $extra['book_title'] ?? 'Книга вимог пекарні', 'reqs' => $book, 'focus' => $extra['focus'] ?? null,
        'facts_title' => $extra['facts_title'] ?? '', 'facts' => $extra['facts'] ?? [], 'values' => $extra['values'] ?? [],
        'slots' => $extra['slots'] ?? [], 'case_title' => $extra['case_title'] ?? '', 'answer' => $extra['answer'] ?? [],
        'why' => $extra['why'] ?? [], 'qkinds' => $extra['qkinds'] ?? [], 'pick_say' => $extra['pick_say'] ?? null, 'bugs' => [$def['id']], 'bug_defs' => [$def], 'hints' => $hints, 'intro' => $intro];
}

// ---------- 7.1 «Що обіцяли?» (requirement) ----------------------------------------------------------------------

function bv_spec_gen_violated(BvRng $rng, int $missionId): array
{
    $p = bv_spec_bakery($rng);
    $keys = array_keys($p['rules']);
    $broken = $rng->pick($keys);
    $name = $rng->pick(BV_NAMES);
    $cake = $rng->pick(BV_SPEC_CAKES);
    // Звичайні значення (правило виконано) і хибні (правило порушено, а пекарня однаково прийняла).
    $short = array_values(array_filter(BV_SPEC_TEXTS, static fn($t) => bv_spec_len($t) <= $p['len']));
    $long = array_values(array_filter(BV_SPEC_TEXTS, static fn($t) => bv_spec_len($t) > $p['len']));
    $w = $broken === 'weight' ? $p['max'] + $rng->int(1, 2) : $rng->int($p['min'], $p['max']);
    $text = $broken === 'text' ? $rng->pick($long) : $rng->pick($short);
    $d = $broken === 'days' ? $p['days'] - 1 : $p['days'] + $rng->int(0, 3);
    $fill = $broken === 'filling' ? $p['other_fill'] : $rng->pick($p['fill']);
    if ($broken === 'delivery') {
        $sum = $p['free'] + 10 * $rng->int(0, 20);
        $ship = 50;
    } else {
        $over = $rng->int(0, 1) === 1;
        $sum = $over ? $p['free'] + 10 * $rng->int(0, 20) : $p['free'] - 10 * $rng->int(5, 30);
        $ship = $over ? 0 : 50;
    }
    $dw = bv_pl($d, 'день', 'дні', 'днів');
    $facts = [
        "Замовник: {$name}",
        "Торт «{$cake}», начинка — {$fill}",
        "Вага: {$w} кг",
        "Напис: «{$text}» (" . bv_pl(bv_spec_len($text), 'знак', 'знаки', 'знаків') . ')',
        "Свято через {$dw}",
        "Сума замовлення: {$sum} грн",
        'Пекарня: «Замовлення прийнято!» Доставка: ' . $ship . ' грн',
    ];
    $why = [
        'weight'   => "Вага {$w} кг — у межах від {$p['min']} до {$p['max']} кг. Це правило виконано.",
        'text'     => 'Напис має ' . bv_pl(bv_spec_len($text), 'знак', 'знаки', 'знаків') . ", а можна до {$p['len']}. Це правило виконано.",
        'delivery' => $sum >= $p['free'] ? "Сума {$sum} грн — від {$p['free']}, доставка 0 грн. Це правило виконано." : "Сума {$sum} грн — менше за {$p['free']}, тож доставка 50 грн. Це правило виконано.",
        'days'     => "Свято через {$dw}, а треба щонайменше за {$p['days']}. Це правило виконано.",
        'filling'  => "Начинка «{$fill}» є в списку. Це правило виконано.",
    ];
    $order = $rng->shuffle($keys);
    $book = array_map(static fn($k) => $p['rules'][$k], $order);
    $ans = (int) array_search($broken, $order, true);
    $got = ['weight' => "Прийнято торт на {$w} кг", 'text' => "Прийнято напис із " . bv_spec_len($text) . ' знаків',
        'delivery' => "За замовлення на {$sum} грн узяли 50 грн доставки", 'days' => "Прийнято замовлення за {$dw} до свята",
        'filling' => "Прийнято начинку «{$fill}», якої немає в списку"][$broken];
    $def = ['id' => 'requirement',
        'show' => ['title' => 'Пекарня порушила правило', 'inp' => $p['rules'][$broken], 'got' => $got,
            'exp' => 'Пекарня мала відмовити або порахувати за правилом.', 'labels' => ['Правило', 'Що сталося', 'Як мало бути'],
            'say' => 'Перевіряємо не «як мені здається», а за записаними правилами. Записане правило — це requirement.']];

    return bv_spec_rules('requirement', 'violated', $book, $def,
        ['Беріть правила по одному й шукайте в замовленні відповідне число чи слово.', 'Порівняйте кожне число із замовлення з межами в книзі: вага, знаки, дні, сума.'],
        'Пекарня прийняла замовлення торта. У книзі вимог записано, якими мають бути замовлення. Одне правило пекарня <b>порушила</b>. '
        . 'Торкніться цього правила в книзі й натисніть «Віддати майстру».',
        ['facts_title' => 'Замовлення', 'facts' => $facts, 'answer' => ['pick' => $ans], 'why' => array_map(static fn($k) => $why[$k], $order)]);
}

// ---------- 7.2 «Тест-кейс» (case) -------------------------------------------------------------------------------

/** Варіанти тест-кейсу до правила: назва, кроки (правильні / з іншим числом), очікувано (правильне / протилежне). */
function bv_spec_case_variant(BvRng $rng, array $p): array
{
    $mid = intdiv($p['min'] + $p['max'], 2);
    $variants = [
        'weight_over' => ['rule' => 'weight', 'title' => "Торт, важчий за {$p['max']} кг, не приймається",
            'steps' => ['Ввести вагу ' . ($p['max'] + 1) . ' кг і натиснути «Замовити»', "Ввести вагу {$mid} кг і натиснути «Замовити»"],
            'exp' => ["Пекарня не приймає замовлення й пише: вага від {$p['min']} до {$p['max']} кг", 'Пекарня приймає замовлення на ' . ($p['max'] + 1) . ' кг']],
        'weight_edge' => ['rule' => 'weight', 'title' => "Торт рівно {$p['max']} кг приймається",
            'steps' => ["Ввести вагу {$p['max']} кг і натиснути «Замовити»", 'Ввести вагу ' . ($p['max'] + 1) . ' кг і натиснути «Замовити»'],
            'exp' => ["Замовлення прийнято, у ньому вага {$p['max']} кг", 'Пекарня відмовляє: «Забагато»']],
        'text_long' => ['rule' => 'text', 'title' => "Напис, довший за {$p['len']} знаків, не приймається",
            'steps' => ['Вписати напис із ' . ($p['len'] + 1) . ' знаків і натиснути «Замовити»', 'Вписати напис із ' . ($p['len'] - 4) . ' знаків і натиснути «Замовити»'],
            'exp' => ["Бланк не приймає напис і пише: не довше {$p['len']} знаків", 'Торт замовлено з усім написом']],
        'days_late' => ['rule' => 'days', 'title' => "Замовлення менш ніж за {$p['days']} дні до свята не приймається",
            'steps' => ['Вибрати дату свята через ' . bv_pl($p['days'] - 1, 'день', 'дні', 'днів') . ' і натиснути «Замовити»',
                'Вибрати дату свята через ' . bv_pl($p['days'] + 3, 'день', 'дні', 'днів') . ' і натиснути «Замовити»'],
            'exp' => ["Пекарня пише: замовляйте щонайменше за {$p['days']} дні до свята", 'Замовлення прийнято']],
        'delivery_free' => ['rule' => 'delivery', 'title' => "Від {$p['free']} грн доставка безкоштовна",
            'steps' => ["Додати торти рівно на {$p['free']} грн і перейти до оплати", 'Додати торти на ' . ($p['free'] - 100) . ' грн і перейти до оплати'],
            'exp' => ['Доставка — 0 грн', 'Доставка — 50 грн']],
    ];

    return $variants[$rng->pick(array_keys($variants))];
}

function bv_spec_gen_case(BvRng $rng, int $missionId): array
{
    $p = bv_spec_bakery($rng);
    $v = bv_spec_case_variant($rng, $p);
    $keys = $rng->shuffle(array_keys($p['rules']));
    $book = array_map(static fn($k) => $p['rules'][$k], $keys);
    $focus = (int) array_search($v['rule'], $keys, true);
    // Кожен слот: [текст, вид] — ok, а решта з причиною, чому майстер не прийме.
    $raw = [
        'pre'   => ['Передумова', [['Відкрито бланк замовлення торта на сайті пекарні', 'ok'], ['Торт уже спечено й доставлено', 'pre_after'],
            ['Пекар зранку в гарному настрої', 'pre_noise']]],
        'steps' => ['Кроки', [[$v['steps'][0], 'ok'], [$v['steps'][1], 'steps_other'], ['Замовити якийсь торт і подивитися, що буде', 'steps_vague']]],
        'exp'   => ['Очікуваний результат', [[$v['exp'][0], 'ok'], [$v['exp'][1], 'exp_opposite'], ['Усе працює добре', 'exp_vague']]],
    ];
    $slots = [];
    $answer = [];
    $why = [];
    foreach ($raw as $key => [$label, $opts]) {
        $opts = $rng->shuffle($opts);
        $slots[] = ['key' => $key, 'label' => $label, 'options' => array_column($opts, 0)];
        $answer[$key] = (int) array_search('ok', array_column($opts, 1), true);
        $why[$key] = array_column($opts, 1);
    }
    $def = ['id' => 'case',
        'show' => ['title' => 'Тест-кейс готовий', 'inp' => $v['title'], 'got' => $v['steps'][0], 'exp' => $v['exp'][0],
            'labels' => ['Назва', 'Кроки', 'Очікуваний результат'],
            'say' => 'Тепер цю перевірку повторить будь-хто і скаже «так» чи «ні». Передумова, кроки й очікуваний результат — це test case.']];

    return bv_spec_rules('case', 'case', $book, $def,
        ['Назва тест-кейсу каже, яке число перевіряємо. Кроки мають використати саме його.', 'Очікуваний результат — те, що обіцяє виділене правило, словами, які можна перевірити.'],
        'Майстер Гайка хоче, щоб перевірку міг повторити будь-хто. Зберіть <b>тест-кейс</b> до виділеного правила: '
        . 'виберіть передумову, кроки й очікуваний результат.',
        ['focus' => $focus, 'slots' => $slots, 'case_title' => $v['title'], 'answer' => $answer, 'why' => $why]);
}

// ---------- 7.4 «Сімʼї значень» (class) --------------------------------------------------------------------------

const BV_SPEC_CLASS_LABELS = ['low' => 'менше за дозволене', 'in' => 'у межах', 'high' => 'більше за дозволене', 'text' => 'не число'];

function bv_spec_gen_classes(BvRng $rng, int $missionId): array
{
    $subj = $rng->pick([
        ['Кількість свічок на торті', 1, 2, 9, 14, 'свічок'],
        ['Кількість гостей на дегустації', 2, 4, 12, 20, 'гостей'],
        ['Кількість тістечок у коробці', 2, 3, 8, 12, 'тістечок'],
    ]);
    [$what, $aLo, $aHi, $bLo, $bHi] = $subj;
    $a = $rng->int($aLo, $aHi);
    $b = $rng->int($bLo, $bHi);
    $low = array_slice($rng->shuffle(array_values(array_unique([$a - 1, 0, -1, -3]))), 0, 2);
    $in = array_slice($rng->shuffle(range($a + 1, $b - 1)), 0, 3);
    $high = array_slice($rng->shuffle([$b + 1, $b + 3, $b * 2]), 0, 2);
    $text = $rng->pick(['десять', '5а', 'багато']);
    $rows = [];
    foreach ($low as $v) {
        $rows[] = [(string) $v, 'low'];
    }
    foreach ($in as $v) {
        $rows[] = [(string) $v, 'in'];
    }
    foreach ($high as $v) {
        $rows[] = [(string) $v, 'high'];
    }
    $rows[] = [$text, 'text'];
    $rows = $rng->shuffle($rows);
    $req = "{$what} — від {$a} до {$b}. Вводять цифрами.";
    $book = [$req, 'Якщо значення не підходить, бланк пише, що саме не так.'];
    $def = ['id' => 'class',
        'show' => ['title' => 'Кожна сімʼя перевірена', 'inp' => $req, 'got' => 'Чотири значення — по одному з кожної сімʼї',
            'exp' => 'Менше роботи, а нічого не пропущено.', 'labels' => ['Правило', 'Вибрано', 'Чому так краще'],
            'say' => 'Значення, з якими бланк поводиться однаково, — одна сімʼя: досить перевірити одне з них. Така сімʼя — це equivalence class, коротко class.']];

    return bv_spec_rules('class', 'classes', $book, $def,
        ['Сімʼї тут чотири: ' . implode(', ', BV_SPEC_CLASS_LABELS) . '.', "Значення {$in[0]} і {$in[1]} з однієї сімʼї: якщо працює одне, працює й друге."],
        'Часу мало, а значень багато. Виберіть <b>найменше</b> значень, щоб перевірити кожну сімʼю: торкніться значень, '
        . 'з якими бланк поводитиметься по-різному.',
        ['focus' => 0, 'values' => array_column($rows, 0), 'answer' => ['classes' => array_column($rows, 1)], 'facts_title' => 'Значення для перевірки']);
}

// ---------- 9.1 «Неясна вимога» (criteria) — застосунок «Свято Багвіля» ---------------------------------------------

/** Розмиті вимоги: ключ → [текст, правильне уточнювальне питання, назва для розбору]. */
const BV_SPEC_VAGUE = [
    'fast'  => ['Застосунок має відкриватися швидко.', 'За скільки секунд застосунок має відкритися і на якому телефоні це перевіряти?', 'швидко'],
    'many'  => ['Застосунок витримує багато покупців одночасно.', 'Скільки покупців одночасно — 100, 1000? І що означає «витримує»: кожен купить квиток за хвилину?', 'багато'],
    'nice'  => ['Розклад має гарний вигляд на будь-якому телефоні.', 'На яких телефонах і розмірах екрана перевіряємо і що означає «гарний вигляд»: усе видно без прокрутки вбік?', 'гарний вигляд'],
    'easy'  => ['Купити квиток має бути легко.', 'Що означає «легко»: за скільки кроків чи натискань людина має купити квиток?', 'легко'],
];
/** Хибні питання: [текст, вид]. vague_noise — не про вимоги; known — відповідь уже є в книзі. */
const BV_SPEC_VAGUE_NOISE = ['Який колір буде в кнопки «Купити»?', 'Хто з майстрів писав цей застосунок?', 'Чи сподобається застосунок мерові?'];

/** Чіткі правила застосунку «Свято Багвіля» від seed: [ключ => [текст, питання, відповідь на яке вже є в цьому правилі]]. */
function bv_spec_fest(BvRng $rng): array
{
    $p = 10 * $rng->int(10, 25);
    $c = 10 * intdiv($p, 20);
    $m = $rng->int(4, 8);
    $t = $rng->pick([5, 10, 15]);

    return [
        'price'    => ["Квиток на концерт: дорослий — {$p} грн, дитячий — {$c} грн.", 'Скільки коштує дитячий квиток?'],
        'limit'    => ["За одне замовлення — від 1 до {$m} квитків.", 'Скільки квитків можна купити за одне замовлення?'],
        'schedule' => ['Розклад показує дату, час і сцену кожного концерту.', 'Що саме показує розклад про кожен концерт?'],
        'mail'     => ["Після оплати квиток приходить на пошту протягом {$t} хвилин.", 'За скільки хвилин квиток приходить на пошту?'],
        'search'   => ['Пошук знаходить концерт за назвою, якщо введено щонайменше 3 літери.', 'Зі скількох літер пошук знаходить концерт?'],
    ];
}

function bv_spec_gen_unclear(BvRng $rng, int $missionId): array
{
    $fest = bv_spec_fest($rng);
    $vk = $rng->pick(array_keys(BV_SPEC_VAGUE));
    [$vText, $vAsk, $vWord] = BV_SPEC_VAGUE[$vk];
    $clear = array_slice($rng->shuffle(array_keys($fest)), 0, 4);
    $items = array_map(static fn($k) => [$fest[$k][0], 'clear'], $clear);
    $items[] = [$vText, 'vague'];
    $items = $rng->shuffle($items);
    $book = array_column($items, 0);
    $ans = (int) array_search('vague', array_column($items, 1), true);
    $known = $fest[$rng->pick($clear)][1];
    $opts = $rng->shuffle([[$vAsk, 'ok'], [$known, 'known'], [$rng->pick(BV_SPEC_VAGUE_NOISE), 'noise']]);
    $slots = [['key' => 'q', 'label' => 'Уточнювальне питання до вибраної вимоги', 'options' => array_column($opts, 0)]];
    $why = [];
    foreach ($items as $i => [$t, $kind]) {
        $why[$i] = $kind === 'clear' ? 'Це правило чітке: у ньому є числа чи точні слова, тож після перевірки можна сказати «так» чи «ні».' : '';
    }
    $def = ['id' => 'criteria',
        'show' => ['title' => 'Розмиту вимогу уточнено', 'inp' => $vText, 'got' => $vAsk,
            'exp' => "Після відповіді «{$vWord}» стане числом чи списком, і перевірка скаже «так» чи «ні».", 'labels' => ['Вимога', 'Питання', 'Навіщо'],
            'say' => 'Точні умови, за якими вирішують, що вимогу виконано, — це acceptance criteria, критерії приймання. Без них «швидко» в кожного своє.']];

    return bv_spec_rules('criteria', 'unclear', $book, $def,
        ['Для кожної вимоги спитайте: чи можна після перевірки чесно сказати «так» чи «ні»?', "Слова на кшталт «швидко», «багато», «гарний», «легко» кожен розуміє по-своєму."],
        'Місто запускає застосунок <b>«Свято Багвіля»</b>: розклад концертів і квитки. Одна вимога в книзі <b>розмита</b> — її неможливо '
        . 'перевірити. Торкніться її, виберіть питання, яке поставите майстрам, і натисніть «Віддати майстру».',
        ['place_title' => 'Застосунок «Свято Багвіля»', 'book_title' => 'Вимоги до застосунку', 'slots' => $slots,
            'answer' => ['pick' => $ans, 'q' => (int) array_search('ok', array_column($opts, 1), true)], 'why' => $why,
            'qkinds' => array_column($opts, 1)]);
}

const BV_SPEC_UNCLEAR_WHY = [
    'known' => 'Відповідь на це питання вже записана в книзі вимог — його ставити не треба.',
    'noise' => 'Це питання не робить вимогу перевірюваною. Питайте про те, що зробить розмите слово числом чи списком.',
];

// ---------- 10.3 «Кожна пара — раз» (pairwise) — каса порту, Глава 4 -----------------------------------------------

/** Умови квитка на пором: [назва, варіанти значень]. Перша й третя — по 2 значення, друга — 3 (разом 12 поєднань). */
const BV_SPEC_PAIR_FACTORS = [
    'ticket' => [['Квиток', ['Дорослий', 'Дитячий']], ['Квиток', ['Звичайний', 'Пільговий']]],
    'bag'    => [['Багаж', ['Без багажу', 'Валіза', 'Велосипед']], ['Багаж', ['Без багажу', 'Валіза', 'Собака в переносці']],
                 ['Місце', ['Палуба', 'Салон', 'Каюта']]],
    'pay'    => [['Оплата', ['Готівка', 'Картка']], ['Оплата', ['Картка', 'Телефон']]],
];
/** Найменший набір, у якому трапляються всі пари (2 × 3 пар «квиток × багаж»). */
const BV_SPEC_PAIRS_MIN = 6;

/** Пари значень рядка [квиток, багаж, оплата]: 't0|b1', 't0|p1', 'b1|p1'. */
function bv_spec_row_pairs(array $combo): array
{
    return ["t{$combo[0]}|b{$combo[1]}", "t{$combo[0]}|p{$combo[2]}", "b{$combo[1]}|p{$combo[2]}"];
}

function bv_spec_gen_pairs(BvRng $rng, int $missionId): array
{
    $f = [];
    foreach (BV_SPEC_PAIR_FACTORS as $k => $variants) {
        $f[$k] = $rng->pick($variants);
    }
    $combos = [];
    foreach (array_keys($f['ticket'][1]) as $t) {
        foreach (array_keys($f['bag'][1]) as $b) {
            foreach (array_keys($f['pay'][1]) as $p) {
                $combos[] = [$t, $b, $p];
            }
        }
    }
    $combos = $rng->shuffle($combos);
    $label = static fn(array $c) => $f['ticket'][1][$c[0]] . ' · ' . $f['bag'][1][$c[1]] . ' · ' . $f['pay'][1][$c[2]];
    $names = ['t' => $f['ticket'], 'b' => $f['bag'], 'p' => $f['pay']];
    $book = [
        $f['ticket'][0] . ': ' . mb_strtolower(implode(' або ', $f['ticket'][1])) . '.',
        $f['bag'][0] . ': ' . mb_strtolower(implode(', ', $f['bag'][1])) . '.',
        $f['pay'][0] . ': ' . mb_strtolower(implode(' або ', $f['pay'][1])) . '.',
        'Каса порту рахує ціну для кожного поєднання.',
    ];
    $def = ['id' => 'pairwise',
        'show' => ['title' => 'Кожна пара — раз', 'inp' => '12 поєднань умов', 'got' => BV_SPEC_PAIRS_MIN . ' рядків, і кожна пара значень є хоча б раз',
            'exp' => 'Удвічі менше перевірок, а пари, на яких найчастіше ламається, — усі.', 'labels' => ['Було', 'Вибрано', 'Чому так краще'],
            'say' => 'Більшість поломок трапляється через одне значення або пару значень. Набір, де кожна пара трапляється хоча б раз, — це pairwise.']];

    return bv_spec_rules('pairwise', 'pairs', $book, $def,
        ['Пар «' . mb_strtolower($f['ticket'][0]) . ' × ' . mb_strtolower($f['bag'][0]) . '» — шість, тож менше ніж 6 рядків не вистачить.',
            'Для кожного значення першої умови візьміть по рядку з кожним значенням другої, а третю чергуйте.'],
        'Каса порту продає квитки на пором. Усіх поєднань <b>12</b>, а часу — на половину. Виберіть <b>найменше</b> рядків, щоб '
        . '<b>кожна пара</b> значень двох умов трапилася хоча б раз.',
        ['place_title' => 'Каса порту Багвіля', 'book_title' => 'Умови квитка на пором', 'facts_title' => 'Усі 12 поєднань',
            'values' => array_map($label, $combos), 'answer' => ['combos' => $combos, 'names' => $names]]);
}

/** Назва пари для пояснення: «Дитячий» + «Картка». */
function bv_spec_pair_label(array $r, string $pair): string
{
    $out = [];
    foreach (explode('|', $pair) as $part) {
        $out[] = '«' . $r['answer']['names'][$part[0]][1][(int) substr($part, 1)] . '»';
    }

    return implode(' + ', $out);
}

// ---------- 12.3 «Місто приймає» (acceptance) — новий міст, Глава 4 ----------------------------------------------------

/**
 * Умови приймання моста від міста й протокол замірів. Режим violated (як 7.1): одну умову міст не виконав — торкнутися її.
 * Кожна умова: [текст, рядок протоколу «виконано», рядок «не виконано», пояснення «виконано»].
 */
function bv_spec_bridge(BvRng $rng): array
{
    $load = 10 * $rng->int(3, 6);
    $wind = $rng->pick([15, 18, 20]);
    $sec = $rng->pick([2, 3]);
    $lanes = $rng->pick([2, 4]);
    $path = $rng->pick([150, 200]);
    $lightOk = $rng->int(40, 59);

    return [
        'load'  => ["Міст витримує вантажівку на {$load} т.", "Вантажівка на {$load} т проїхала, прогин у нормі", 'Вантажівка на ' . ($load - 10) . " т проїхала; на {$load} т не перевіряли",
            "Перевірено саме {$load} т — умову виконано."],
        'wind'  => ["Шлагбаум закривається, коли вітер від {$wind} м/с.", "Вітер {$wind} м/с — шлагбаум закрився", 'Вітер ' . ($wind + 3) . ' м/с — шлагбаум лишився відкритим',
            "При {$wind} м/с шлагбаум закрився — умову виконано."],
        'board' => ["Табло оновлюється не довше ніж за {$sec} с.", 'Табло оновилося за ' . ($sec - 1) . ',5 с', 'Табло оновилося за ' . ($sec + 2) . ',5 с',
            'Табло встигає швидше, ніж за ' . $sec . ' с, — умову виконано.'],
        'lanes' => ["Для машин — {$lanes} смуги руху.", "Розмічено {$lanes} смуги", 'Розмічено ' . bv_pl($lanes - 1, 'смугу', 'смуги', 'смуг'),
            "Смуг рівно {$lanes} — умову виконано."],
        'path'  => ["Пішохідна доріжка — не вужча за {$path} см.", 'Ширина доріжки ' . ($path + 20) . ' см', 'Ширина доріжки ' . ($path - 30) . ' см',
            "Доріжка ширша за {$path} см — умову виконано."],
        'light' => ['Уночі міст освітлено від краю до краю.', 'Горять усі ' . bv_pl($lightOk, 'ліхтар', 'ліхтарі', 'ліхтарів'),
            'Горить ' . ($lightOk - 6) . " ліхтарів із {$lightOk}, середина моста темна",
            'Горять усі ліхтарі — умову виконано.'],
    ];
}

function bv_spec_gen_acceptance(BvRng $rng, int $missionId): array
{
    $all = bv_spec_bridge($rng);
    $keys = array_slice($rng->shuffle(array_keys($all)), 0, 5);
    $broken = $rng->pick($keys);
    $book = array_map(static fn($k) => $all[$k][0], $keys);
    $facts = [];
    foreach ($rng->shuffle($keys) as $k) {
        $facts[] = $k === $broken ? $all[$k][2] : $all[$k][1];
    }
    $facts[] = 'Підрядник: «Міст готовий, приймайте!»';
    $ans = (int) array_search($broken, $keys, true);
    $def = ['id' => 'acceptance',
        'show' => ['title' => 'Місто не приймає міст', 'inp' => $all[$broken][0], 'got' => $all[$broken][2],
            'exp' => 'Приймати, лише коли виконано всі умови міста.', 'labels' => ['Умова міста', 'Протокол', 'Як мало бути'],
            'say' => 'Коли замовник перевіряє, чи зроблено саме те, що він просив, — це acceptance testing, приймання. Умови приймання записують заздалегідь.']];

    return bv_spec_rules('acceptance', 'violated', $book, $def,
        ['Для кожної умови знайдіть у протоколі рядок про те саме: вагу, вітер, табло, смуги, доріжку чи світло.', 'Перевірено має бути саме те число, що в умові, а не менше.'],
        'Підрядник каже: «Міст готовий!» Але місто приймає міст лише за своїми <b>умовами приймання</b>. Звірте їх із протоколом замірів, торкніться умови, '
        . 'яку міст <b>не виконав</b>, і натисніть «Віддати майстру».',
        ['place_title' => 'Новий міст Багвіля', 'book_title' => 'Умови приймання від міста', 'facts_title' => 'Протокол замірів',
            'facts' => $facts, 'answer' => ['pick' => $ans], 'why' => array_map(static fn($k) => $all[$k][3], $keys)]);
}

// ---------- Глава 5, Рівень 15 «Фабрика»: 15.3 «Перевірка, що нічого не перевіряє» (assert) -------------------------

/** Перевірки, істинні завжди: що б програма не показала, робот скаже «пройшов». */
const BV_SPEC_EMPTY_ASSERTS = ['1 = 1', 'на екрані те, що на екрані', 'на екрані щось є або нічого немає'];

/**
 * Пʼять автотестів «назва · що робить робот · перевірка» і звіт робота: усі «пройшли». В одного перевірка завжди істинна, тож він
 * не помітив, що на екрані хибне значення. Знайти можна і за текстом перевірки, і порахувавши, що мало бути на екрані.
 */
function bv_spec_gen_assert(BvRng $rng, int $missionId): array
{
    $p = 5 * $rng->int(3, 8);
    $n = $rng->int(3, 6);
    $free = $rng->int(12, 30);
    $d = $rng->int(10, 25);
    $m = $rng->int(4, 9);
    $date = static fn(int $x): string => sprintf('%02d.%02d', $x, $m);
    // Назва → [дія, перевірка, на екрані правильно, на екрані хибно].
    $all = [
        'Сума покупки' => ['купує ' . bv_pl($n, 'квиток', 'квитки', 'квитків'), 'сума = ' . $n * $p . ' грн', $n * $p . ' грн', ($n - 1) * $p . ' грн'],
        'Решта' => ['платить 100 грн за один квиток', 'решта = ' . (100 - $p) . ' грн', (100 - $p) . ' грн', (90 - $p) . ' грн'],
        'Нуль квитків' => ['вводить кількість 0', 'на екрані «Введіть число від 1»', '«Введіть число від 1»', '«Дякуємо за покупку!»'],
        'Вільні місця' => ["купує 2 квитки, коли вільних місць {$free}", 'вільних місць = ' . ($free - 2), 'вільних місць ' . ($free - 2), "вільних місць {$free}"],
        'Порожній пароль' => ['входить без пароля', 'на екрані «Введіть пароль»', '«Введіть пароль»', '«Вітаємо!»'],
        'Дата квитка' => ['купує квиток на ' . $date($d), 'на квитку ' . $date($d), 'дата ' . $date($d), 'дата ' . $date($d + 1)],
    ];
    $names = array_slice($rng->shuffle(array_keys($all)), 0, 5);
    $ans = $rng->int(0, 4);
    $empty = $rng->pick(BV_SPEC_EMPTY_ASSERTS);
    $book = [];
    $why = [];
    $facts = ["Один квиток коштує {$p} грн."];
    foreach ($names as $i => $name) {
        [$do, $assert, $ok, $bad] = $all[$name];
        $book[] = "«{$name}». Робот {$do}. Перевірка: " . ($i === $ans ? $empty : $assert) . '.';
        $why[] = 'Ця перевірка називає точний результат. Якби програма показала щось інше, робот сказав би «не пройшов». Шукайте інший автотест.';
        $facts[] = "✓ «{$name}» — на екрані: " . ($i === $ans ? $bad : $ok);
    }
    $facts[] = 'Робот: «Усі 5 автотестів пройшли!»';
    [, $assert, $ok, $bad] = $all[$names[$ans]];
    $def = ['id' => 'assert',
        'show' => ['title' => 'Перевірка, що нічого не перевіряє', 'inp' => "Перевірка: {$empty}", 'got' => "Автотест пройшов, хоча на екрані: {$bad}", 'exp' => "Перевірка: {$assert}",
            'labels' => ['Автотест', 'Що сталося', 'Як має бути'],
            'say' => 'Рядок автотесту «має бути саме так» — це assert. Якщо він істинний завжди, автотест зелений навіть тоді, коли програма зламана.']];

    return bv_spec_rules('assert', 'violated', $book, $def,
        ['Для кожного автотесту запитайте себе: що має показати програма, щоб він не пройшов?', 'Порахуйте самі, що мало бути на екрані, і порівняйте зі звітом робота.'],
        'Робот звітує: усі автотести пройшли. Але програма однаково помиляється! Один автотест <b>нічого не перевіряє</b>: він пройде, хоч би що сталося. '
        . 'Торкніться його й натисніть «Віддати майстру».',
        ['place_title' => 'Фабрика: цех роботів', 'book_title' => 'Автотести робота', 'facts_title' => 'Звіт робота за ніч', 'facts' => $facts,
            'answer' => ['pick' => $ans], 'why' => $why, 'pick_say' => 'Торкніться автотесту, який нічого не перевіряє.']);
}

// ---------- Публічний вигляд, ввід, дія ------------------------------------------------------------------------

function bv_spec_public(array $r): array
{
    return ['type' => 'spec_scene', 'kind' => $r['kind'], 'mode' => $r['mode'], 'place_title' => $r['place_title'], 'book_title' => $r['book_title'],
        'reqs' => $r['reqs'], 'focus' => $r['focus'], 'facts_title' => $r['facts_title'], 'facts' => $r['facts'], 'values' => $r['values'],
        'slots' => $r['slots'], 'case_title' => $r['case_title'], 'select' => in_array($r['mode'], ['violated', 'unclear'], true) ? 'one' : 'none', 'pairs_min' => $r['mode'] === 'pairs' ? BV_SPEC_PAIRS_MIN : null,
        'pick_say' => $r['pick_say'],
        'total' => count($r['bugs']), 'min_found' => (int) $r['min_found'], 'intro' => $r['intro'], 'hints' => count($r['hints']),
        'max_actions' => bv_scene_max_actions(), 'max_wrong' => bv_spec_max_wrong()];
}

function bv_spec_bug_card(array $r, string $bug): array
{
    foreach ($r['bug_defs'] as $b) {
        if ($b['id'] === $bug) {
            return $b['show'];
        }
    }

    return ['title' => 'Поломка', 'inp' => '', 'got' => '', 'exp' => '', 'say' => ''];
}

/**
 * Очищення вводу: {pick?: int|null, picks?: [int], slots?: {key: int}}. Лише відомі ключі й індекси в межах.
 * null — сміття; [] — чужа дія.
 */
function bv_spec_clean(array $r, string $op, mixed $input): ?array
{
    if ($op !== 'spec') {
        return [];
    }
    if (!is_array($input) || array_is_list($input) && $input !== [] || array_diff(array_keys($input), ['pick', 'picks', 'slots']) !== []) {
        return null;
    }
    $out = ['pick' => null, 'picks' => [], 'slots' => []];
    if (array_key_exists('pick', $input) && $input['pick'] !== null) {
        if (!is_int($input['pick']) || $input['pick'] < 0 || $input['pick'] >= count($r['reqs'])) {
            return null;
        }
        $out['pick'] = $input['pick'];
    }
    if (isset($input['picks'])) {
        $p = $input['picks'];
        if (!is_array($p) || !array_is_list($p) || count($p) > count($r['values'])) {
            return null;
        }
        foreach ($p as $v) {
            if (!is_int($v) || $v < 0 || $v >= count($r['values'])) {
                return null;
            }
        }
        if (count(array_unique($p)) !== count($p)) {
            return null;
        }
        sort($p);
        $out['picks'] = $p;
    }
    if (isset($input['slots'])) {
        $s = $input['slots'];
        if (!is_array($s)) {
            return null;
        }
        $known = array_column($r['slots'], 'options', 'key');
        foreach ($s as $k => $v) {
            if (!is_string($k) || !isset($known[$k])) {
                return null;
            }
            if ($v === null) {
                continue;
            }
            if (!is_int($v) || $v < 0 || $v >= count($known[$k])) {
                return null;
            }
            $out['slots'][$k] = $v;
        }
    }

    return $out;
}

/** Чому майстер не прийняв варіант слоту тест-кейсу (вид варіанта → пояснення). */
const BV_SPEC_CASE_WHY = [
    'pre_after'    => 'Передумова — стан до перевірки: що відкрито і звідки починаємо. Доставлений торт — це вже кінець історії.',
    'pre_noise'    => 'Настрій пекаря не впливає на бланк. Передумова — лише те, без чого кроки не виконати.',
    'steps_other'  => 'Ці кроки беруть інше число, ніж каже назва тест-кейсу. Перевіряйте саме те, що обіцяє назва.',
    'steps_vague'  => '«Якийсь торт» — так перевірку не повторити. Кроки мають бути точні: що ввести і що натиснути.',
    'exp_opposite' => 'Цей результат суперечить виділеному правилу.',
    'exp_vague'    => '«Усе працює добре» — так не скажеш «так» чи «ні». Очікуваний результат має бути конкретним.',
];

/**
 * Дія «Віддати майстру». Реакція: tone, text, result (bug|useless|info), wrong_left, locked,
 * slots_wrong (назви слотів, де помилка), values_wrong (індекси значень-зайвих).
 * @return array{0: array, 1: array}
 */
function bv_scene_spec_act(array $r, array $state, string $op, array $in): array
{
    $info = static fn(string $t, array $more = []) => [['tone' => 'info', 'text' => $t, 'result' => 'info', 'wallet' => null] + $more, $state];
    if ($op !== 'spec' || $in === []) {
        return $info('Зробіть вибір і натисніть «Віддати майстру».');
    }
    $wrongMax = bv_spec_max_wrong();
    if ((int) ($state['wr'] ?? 0) >= $wrongMax) {
        return $info('Забагато хибних спроб. Майстер просить почати з новою книгою.', ['locked' => true]);
    }
    $def = $r['bug_defs'][0];
    if (in_array($def['id'], (array) $state['f'], true)) {
        return $info('Роботу вже прийнято. Здайте її майстру.');
    }
    $more = [];
    $text = '';
    $ok = false;
    switch ($r['mode']) {
        case 'violated':
            if ($in['pick'] === null) {
                return $info($r['pick_say'] ?? 'Торкніться правила в книзі, яке пекарня порушила.');
            }
            $ok = $in['pick'] === $r['answer']['pick'];
            $text = $ok ? '' : (string) ($r['why'][$in['pick']] ?? 'Це правило виконано.') . ($r['pick_say'] === null ? ' Шукайте інше.' : '');
            break;
        case 'case':
            $missing = array_diff(array_column($r['slots'], 'key'), array_keys($in['slots']));
            if ($missing !== []) {
                return $info('Виберіть варіант у кожній частині: передумова, кроки, очікуваний результат.');
            }
            $bad = [];
            $parts = [];
            foreach ($r['slots'] as $s) {
                $k = $s['key'];
                if ($in['slots'][$k] !== $r['answer'][$k]) {
                    $bad[] = $s['label'];
                    $parts[] = BV_SPEC_CASE_WHY[$r['why'][$k][$in['slots'][$k]]] ?? '';
                }
            }
            $ok = $bad === [];
            $text = $ok ? '' : 'Майстер не зміг виконати перевірку. ' . implode(' ', array_filter($parts));
            $more = ['slots_wrong' => $bad];
            break;
        case 'classes':
            if ($in['picks'] === []) {
                return $info('Торкніться значень, які перевірите.');
            }
            $cls = $r['answer']['classes'];
            $by = [];
            foreach ($in['picks'] as $i) {
                $by[$cls[$i]][] = $i;
            }
            $dups = array_values(array_filter($by, static fn($l) => count($l) > 1));
            $miss = array_values(array_diff(array_keys(BV_SPEC_CLASS_LABELS), array_keys($by)));
            $ok = $dups === [] && $miss === [];
            $parts = [];
            if ($dups !== []) {
                $d = $dups[0];
                $parts[] = '«' . $r['values'][$d[0]] . '» і «' . $r['values'][$d[1]] . '» з однієї сімʼї: якщо працює одне, працює й друге. Залиште одне.';
                $more['values_wrong'] = array_merge(...array_map(static fn($l) => array_slice($l, 1), $dups));
            }
            if ($miss !== []) {
                $parts[] = 'Не перевірено ' . (count($miss) === 1 ? 'сімʼю' : 'сімʼї') . ': ' . implode(', ', array_map(static fn($c) => '«' . BV_SPEC_CLASS_LABELS[$c] . '»', $miss)) . '.';
            }
            $text = implode(' ', $parts);
            break;
        case 'unclear':
            if ($in['pick'] === null) {
                return $info('Торкніться в книзі вимоги, яку неможливо перевірити.');
            }
            if ($in['pick'] !== $r['answer']['pick']) {
                $text = (string) ($r['why'][$in['pick']] ?? '') . ' Шукайте вимогу, після перевірки якої «так» чи «ні» не скажеш.';
                break;
            }
            if (!isset($in['slots']['q'])) {
                return $info('Вимогу вибрано. Тепер виберіть уточнювальне питання.');
            }
            $ok = $in['slots']['q'] === $r['answer']['q'];
            if (!$ok) {
                $text = 'Вимогу вибрано правильно. ' . (BV_SPEC_UNCLEAR_WHY[$r['qkinds'][$in['slots']['q']] ?? ''] ?? '');
                $more = ['slots_wrong' => [$r['slots'][0]['label']]];
            }
            break;
        case 'pairs':
            if ($in['picks'] === []) {
                return $info('Торкніться рядків, які перевірите.');
            }
            $combos = $r['answer']['combos'];
            $all = [];
            foreach ($combos as $c) {
                $all = array_merge($all, bv_spec_row_pairs($c));
            }
            $have = [];
            foreach ($in['picks'] as $i) {
                foreach (bv_spec_row_pairs($combos[$i]) as $pp) {
                    $have[$pp] = ($have[$pp] ?? 0) + 1;
                }
            }
            $miss = array_values(array_diff(array_unique($all), array_keys($have)));
            if ($miss !== []) {
                $text = 'Не трапляється ' . (count($miss) === 1 ? 'пара' : 'пари') . ': ' . implode('; ', array_map(static fn($p) => bv_spec_pair_label($r, $p), array_slice($miss, 0, 2)))
                    . (count($miss) > 2 ? ' і ще ' . (count($miss) - 2) : '') . '. Додайте рядок, де вона є.';
                break;
            }
            if (count($in['picks']) > BV_SPEC_PAIRS_MIN) {
                // Зайві — рядки, усі пари яких є і в інших вибраних рядках.
                $extra = array_values(array_filter($in['picks'], static function (int $i) use ($combos, $have): bool {
                    foreach (bv_spec_row_pairs($combos[$i]) as $pp) {
                        if ($have[$pp] < 2) {
                            return false;
                        }
                    }

                    return true;
                }));
                $text = 'Усі пари є, але рядків ' . count($in['picks']) . '. Можна обійтися ' . BV_SPEC_PAIRS_MIN . ': приберіть рядки, усі пари яких уже є в інших.';
                $more = ['values_wrong' => $extra];
                break;
            }
            $ok = true;
            break;
        default:
            return $info('Майстер не знає, що з цим робити.');
    }
    if ($ok) {
        $state['f'][] = $def['id'];
        $card = bv_spec_bug_card($r, $def['id']);
        $react = ['tone' => 'bad', 'result' => 'bug', 'bug' => $card, 'bugs' => [$card], 'repeat_bug' => false, 'wallet' => null,
            'text' => 'Майстер перевірив: усе правильно!'];
    } else {
        $state['wr'] = (int) ($state['wr'] ?? 0) + 1;
        $state['u'] = (int) $state['u'] + 1;
        $react = ['tone' => 'ok', 'result' => 'useless', 'text' => $text, 'wallet' => null, 'wrong_left' => max(0, $wrongMax - (int) $state['wr']),
            'locked' => (int) $state['wr'] >= $wrongMax] + $more;
    }
    $state['a'][] = ['o' => $op, 'i' => mb_substr(json_encode($in, JSON_UNESCAPED_UNICODE), 0, 200), 'r' => $react['result'],
        'b' => $react['result'] === 'bug' ? $def['id'] : null];

    return [$react, $state];
}
