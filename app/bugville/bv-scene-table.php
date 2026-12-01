<?php

declare(strict_types=1);

/**
 * Багвіль — сцена «Бібліотека» (table_scene, Етап C). Таблиця видачі книжок; гравець позначає клітинки, що суперечать
 * правилу чи одна одній, і натискає «Перевірити позначене» — сервер порівнює позначене з відомими помилками варіанта.
 * 3.5 «Історія бібліотекаря» — таблиця з сюжету й короткий звіт «Очікувано / Фактично», який перевіряє сервер.
 *
 * Поломка варіанта: ['id', 'cells' => [[рядок, стовпець], …] — будь-яка з цих клітинок зараховує знахідку, 'card'].
 * Захист від «позначити все»: за одну перевірку не більше bugville_table_max_marks клітинок; після
 * bugville_table_max_wrong хибних позначок таблиця блокується (здати можна, якщо вже знайдено мінімум, інакше — нова спроба).
 * Місії, ідеї й тексти розборів — з документа «Багвіль — приклади варіантів Глави 1» (рівень 3).
 */

require_once __DIR__ . '/bv-config.php';
require_once __DIR__ . '/bv-content.php';

const BV_MONTH_DAYS = [1 => 31, 2 => 28, 3 => 31, 4 => 30, 5 => 31, 6 => 30, 7 => 31, 8 => 31, 9 => 30, 10 => 31, 11 => 30, 12 => 31];
const BV_MONTH_GEN = [1 => 'січні', 2 => 'лютому', 3 => 'березні', 4 => 'квітні', 5 => 'травні', 6 => 'червні', 7 => 'липні', 8 => 'серпні',
    9 => 'вересні', 10 => 'жовтні', 11 => 'листопаді', 12 => 'грудні'];

function bv_table_generators(): array
{
    return ['table_date' => 'bv_table_gen_date', 'table_twin' => 'bv_table_gen_twin', 'table_empty' => 'bv_table_gen_empty',
        'table_swap' => 'bv_table_gen_swap', 'table_report' => 'bv_table_gen_report',
        'table_env' => 'bv_table_gen_env', 'table_log' => 'bv_table_gen_log', 'table_coverage' => 'bv_table_gen_coverage',
        'table_decision' => 'bv_table_gen_decision', 'table_estimate' => 'bv_table_gen_estimate', 'table_exit' => 'bv_table_gen_exit'];
}

function bv_table_max_marks(): int
{
    return bv_scene_cfg_int('bugville_table_max_marks', 3);
}

function bv_table_max_wrong(): int
{
    return bv_scene_cfg_int('bugville_table_max_wrong', 6);
}

/** Дата «дд.мм» року 2026 (не високосний). */
function bv_dm(DateTimeImmutable $d): string
{
    return $d->format('d.m');
}

/** Видача + 14 днів: [видано, повернути] як DateTimeImmutable. */
function bv_table_loan(BvRng $rng, int $month): array
{
    $issue = new DateTimeImmutable(sprintf('2026-%02d-%02d', $month, $rng->int(1, 25)));

    return [$issue, $issue->modify('+14 days')];
}

/** Рядки «книжка · читач · видано · повернути» з різними книжками. */
function bv_table_loans(BvRng $rng, int $n): array
{
    $books = array_slice($rng->shuffle(BV_BOOKS), 0, $n);
    $month = $rng->int(2, 10);
    $rows = [];
    foreach ($books as $b) {
        [$i, $r] = bv_table_loan($rng, $month);
        $rows[] = [$b, $rng->pick(BV_NAMES), bv_dm($i), bv_dm($r)];
    }

    return $rows;
}

function bv_table_rules(BvRng $rng, string $kind, string $caption, array $cols, array $rows, array $bugs, array $hints, string $intro, array $extra = []): array
{
    return ['type' => 'table_scene', 'kind' => $kind, 'caption' => $caption, 'cols' => $cols, 'rows' => $rows,
        'bugs' => array_column($bugs, 'id'), 'bug_defs' => $bugs, 'hints' => $hints, 'intro' => $intro, 'mode' => 'mark'] + $extra;
}

/** Перемішує рядки й переносить координати поломок. */
function bv_table_shuffle(BvRng $rng, array $rows, array $bugs): array
{
    $order = $rng->shuffle(array_keys($rows));
    $pos = array_flip($order);   // старий індекс → новий
    $out = [];
    foreach ($order as $old) {
        $out[] = $rows[$old];
    }
    foreach ($bugs as &$b) {
        $b['cells'] = array_map(static fn($c) => [$pos[$c[0]], $c[1]], $b['cells']);
    }

    return [$out, $bugs];
}

/** 3.1 «Не та дата» (expected): неможлива дата і повернення раніше видачі. */
function bv_table_gen_date(BvRng $rng, int $missionId): array
{
    $rows = bv_table_loans($rng, 6);
    // неможлива дата повернення в рядку 0
    $m = $rng->pick([2, 4, 6, 9, 11]);
    $badDay = $m === 2 ? $rng->pick([29, 30]) : 31;
    $issue = new DateTimeImmutable(sprintf('2026-%02d-%02d', $m, $rng->int(10, 20)));
    $rows[0][2] = bv_dm($issue);
    $rows[0][3] = sprintf('%02d.%02d', $badDay, $m);
    // повернення раніше видачі в рядку 1
    [$i, $r] = bv_table_loan($rng, $rng->int(3, 10));
    $rows[1][2] = bv_dm($r);
    $rows[1][3] = bv_dm($i);
    $bugs = [
        ['id' => 'impossible', 'cells' => [[0, 3]], 'card' => ['title' => 'Неможлива дата', 'inp' => "«{$rows[0][0]}» · повернути {$rows[0][3]}",
            'got' => "У таблиці стоїть {$rows[0][3]}.", 'exp' => 'Справжня дата: у ' . BV_MONTH_GEN[$m] . ' лише ' . BV_MONTH_DAYS[$m] . ' днів.',
            'say' => 'У ' . BV_MONTH_GEN[$m] . ' ' . BV_MONTH_DAYS[$m] . " днів, {$rows[0][3]} не буває. Очікували справжню дату — отримали неможливу."]],
        ['id' => 'order', 'cells' => [[1, 2], [1, 3]], 'card' => ['title' => 'Повернення раніше видачі', 'inp' => "«{$rows[1][0]}» · видано {$rows[1][2]}, повернути {$rows[1][3]}",
            'got' => 'Дата повернення раніша за дату видачі.', 'exp' => 'Дата повернення — після дати видачі.',
            'say' => 'Повернути книжку раніше, ніж її видали, не можна. Очікувано: дата повернення після дати видачі.']],
    ];
    [$rows, $bugs] = bv_table_shuffle($rng, $rows, $bugs);

    return bv_table_rules($rng, 'date', 'Видача книжок. Книжку видають на 14 днів.', ['Книжка', 'Читач', 'Видано', 'Повернути'], $rows, $bugs,
        ['Перевірте кожну дату: чи буває такий день у цьому місяці?', 'Порівняйте «Видано» і «Повернути» в одному рядку: що має бути раніше?'],
        'Привіт! Я майстер Гайка. У бібліотеці всі видачі записують у таблицю. Хтось наплутав із <b>датами</b>. '
        . 'Позначте клітинки, яких не може бути, і натисніть <b>«Перевірити позначене»</b>. Знайдіть <b>поломку</b>.');
}

/** 3.2 «Двійник» (actual): повний дубль рядка й один інвентарний номер у двох різних книжок. */
function bv_table_gen_twin(BvRng $rng, int $missionId): array
{
    $books = array_slice($rng->shuffle(BV_BOOKS), 0, 6);
    $nums = bv_distinct($rng, 101, 299, 6);
    $month = $rng->int(2, 10);
    $rows = [];
    foreach (array_slice($books, 0, 5) as $k => $b) {
        $rows[] = [(string) $nums[$k], $b, $rng->pick(BV_NAMES), bv_dm(bv_table_loan($rng, $month)[0])];
    }
    $rows[] = $rows[0];                                                           // 5: повний двійник рядка 0
    $rows[] = [(string) $nums[1], $books[5], $rng->pick(BV_NAMES), bv_dm(bv_table_loan($rng, $month)[0])];   // 6: номер рядка 1
    $allCells = static fn(int $r) => [[$r, 0], [$r, 1], [$r, 2], [$r, 3]];
    $bugs = [
        ['id' => 'twin', 'cells' => array_merge($allCells(0), $allCells(5)), 'card' => ['title' => 'Двійник рядка',
            'inp' => "«{$rows[0][1]}» · № {$rows[0][0]}", 'got' => 'Той самий запис стоїть у таблиці двічі.',
            'exp' => 'Одна видача — один рядок.', 'say' => 'Фактично книжок на полиці менше, ніж рядків: один рядок — двійник із тим самим номером.']],
        ['id' => 'same_no', 'cells' => [[1, 0], [6, 0]], 'card' => ['title' => 'Один номер — дві книжки', 'inp' => "№ {$rows[1][0]}",
            'got' => "«{$rows[1][1]}» і «{$rows[6][1]}» мають той самий номер.", 'exp' => 'У кожної книжки свій інвентарний номер.',
            'say' => 'Один номер — одна книжка. Дві різні книжки з одним номером — плутанина в каталозі.']],
    ];
    [$rows, $bugs] = bv_table_shuffle($rng, $rows, $bugs);

    return bv_table_rules($rng, 'twin', 'Каталог видачі. На полиці 6 книжок, а в таблиці 7 рядків.', ['№', 'Книжка', 'Читач', 'Видано'], $rows, $bugs,
        ['Порівняйте рядки між собою: чи немає двох однакових?', 'Подивіться на стовпець «№»: у кожної книжки має бути свій номер.'],
        'Привіт! Я майстер Гайка. На полиці менше книжок, ніж рядків у таблиці. Десь ховається <b>двійник</b>. '
        . 'Позначте клітинки, що суперечать одна одній, і натисніть <b>«Перевірити позначене»</b>. Знайдіть <b>поломку</b>.');
}

/** 3.3 «Порожня клітинка» (missing): дві порожні клітинки в різних рядках і стовпцях. */
function bv_table_gen_empty(BvRng $rng, int $missionId, int $n = 2): array
{
    $rows = bv_table_loans($rng, 6);
    $cols = ['Книжка', 'Читач', 'Видано', 'Повернути'];
    $cs = array_slice($rng->shuffle([1, 2, 3]), 0, max(1, min($n, 3)));   // різні стовпці, по одному в рядках 0, 1, 2
    $say = [1 => 'Книжку видали, але не записали кому. Бракує даних — її не знайдуть.', 2 => 'Без дати видачі не порахувати, коли книжку повертати.',
        3 => 'Без дати повернення ніхто не нагадає про книжку.'];
    $bugs = [];
    foreach ($cs as $r => $c) {
        $id = 'empty_' . chr(97 + $r);
        $bugs[] = ['id' => $id, 'cells' => [[$r, $c]], 'card' => ['title' => "Порожня клітинка «{$cols[$c]}»", 'inp' => "«{$rows[$r][0]}» · {$cols[$c]}: (порожньо)",
            'got' => 'Книжку видали без цього запису.', 'exp' => "Заповнити «{$cols[$c]}».", 'say' => $say[$c]]];
        $rows[$r][$c] = '';
    }
    [$rows, $bugs] = bv_table_shuffle($rng, $rows, $bugs);

    return bv_table_rules($rng, 'empty', 'Видача книжок. Кожну клітинку треба заповнити.', $cols, $rows, $bugs,
        ['Пройдіться по кожному рядку: чи все в ньому записано?', 'Порожню клітинку легко пропустити оком — дивіться повільно, стовпець за стовпцем.'],
        'Привіт! Я майстер Гайка. Бібліотекарка поспішала й дещо <b>не записала</b>. Позначте клітинки, де бракує даних, '
        . 'і натисніть <b>«Перевірити позначене»</b>. Знайдіть <b>поломку</b>.');
}

/** 3.4 «Переплутані стовпці» (mismatch): у двох рядках значення стоять не у своїх стовпцях. */
function bv_table_gen_swap(BvRng $rng, int $missionId, int $n = 2): array
{
    $books = array_slice($rng->shuffle(BV_BOOKS), 0, 6);
    $rows = [];
    foreach ($books as $b) {
        $rows[] = [$b, $rng->pick(BV_AUTHORS), (string) $rng->int(2005, 2025), $rng->pick(BV_NAMES)];
    }
    $cols = ['Книжка', 'Автор', 'Рік', 'Читач'];
    $pairs = $rng->shuffle([[1, 2], [2, 3], [1, 3]]);
    $bugs = [];
    foreach (array_slice($pairs, 0, max(1, min($n, 3))) as $r => [$a, $b]) {
        $id = 'swap_' . chr(97 + $r);
        [$rows[$r][$a], $rows[$r][$b]] = [$rows[$r][$b], $rows[$r][$a]];
        $bugs[] = ['id' => $id, 'cells' => [[$r, $a], [$r, $b]], 'card' => ['title' => 'Переплутані стовпці',
            'inp' => "«{$rows[$r][0]}»: {$cols[$a]} = {$rows[$r][$a]}", 'got' => "У «{$cols[$a]}» стоїть {$rows[$r][$a]}, а в «{$cols[$b]}» — {$rows[$r][$b]}.",
            'exp' => 'Кожне значення — у своєму стовпці.', 'say' => "Значення не відповідають своїм стовпцям: «{$cols[$a]}» і «{$cols[$b]}» помінялися місцями."]];
    }
    [$rows, $bugs] = bv_table_shuffle($rng, $rows, $bugs);

    return bv_table_rules($rng, 'swap', 'Каталог бібліотеки.', $cols, $rows, $bugs,
        ['Перевірте, чи в кожному стовпці стоїть те, що написано в заголовку.', 'Рік — це число, автор — імʼя й прізвище, читач — імʼя.'],
        'Привіт! Я майстер Гайка. Хтось записував каталог дуже поспіхом і <b>переплутав стовпці</b>. Позначте клітинки, '
        . 'де стоїть не те, і натисніть <b>«Перевірити позначене»</b>. Знайдіть <b>поломку</b>.');
}

/** 3.5 «Історія бібліотекаря» (report): 6 сюжетів, гравець пише «Очікувано / Фактично». */
function bv_table_gen_report(BvRng $rng, int $missionId): array
{
    $name = $rng->pick(['Ніна', 'Ольга', 'Тамара', 'Галина', 'Віра']);
    $story = $rng->int(0, 5);
    $cols = [];
    $rows = [];
    switch ($story) {
        case 0:   // полиця
            $n = $rng->int(8, 12);
            $cols = ['№', 'Книжка'];
            foreach (array_slice($rng->shuffle(BV_BOOKS), 0, $n - 1) as $k => $b) {
                $rows[] = [(string) ($k + 1), $b];
            }
            [$caption, $exp, $act, $unit] = ["Бібліотекарка {$name}: «За списком на полиці має бути " . bv_pl($n, 'книжка', 'книжки', 'книжок') . '». Ось що стоїть на полиці:', $n, $n - 1, 'книжок'];
            break;
        case 1:   // розклад
            $open = $rng->pick(['8:00', '9:00', '10:00']);
            $late = str_replace(':00', ':30', $open);
            $cols = ['День', 'Замок відчинив'];
            $bad = $rng->int(0, 4);
            foreach (['Понеділок', 'Вівторок', 'Середа', 'Четвер', 'Пʼятниця'] as $k => $d) {
                $rows[] = [$d, $k === $bad ? $late : $open];
            }
            [$caption, $exp, $act, $unit] = ["За розкладом читальна зала відкривається о {$open}. Журнал електронного замка:", $open, $late, 'час'];
            break;
        case 2:   // черга
            $n = $rng->int(4, 7);
            $cols = ['Місце', 'Читач'];
            foreach (array_slice($rng->shuffle(BV_NAMES), 0, $n - 1) as $k => $p) {
                $rows[] = [(string) ($k + 1), $p];
            }
            [$caption, $exp, $act, $unit] = ['На «Острів годинників» записалися ' . bv_pl($n, 'читач', 'читачі', 'читачів') . '. Черга в таблиці:', $n, $n - 1, 'читачів'];
            break;
        case 3:   // штраф
            $per = $rng->int(2, 4);
            $cols = ['Читач', 'Днів запізнення', 'Штраф, грн'];
            $bad = $rng->int(0, 3);
            $expV = $actV = 0;
            foreach (array_slice($rng->shuffle(BV_NAMES), 0, 4) as $k => $p) {
                $days = $rng->int(1, 6);
                $fine = $days * $per;
                if ($k === $bad) {
                    $expV = $fine;
                    $actV = $fine + $rng->pick([-1, 1]) * $rng->int(1, 2);
                    $fine = $actV;
                }
                $rows[] = [$p, (string) $days, (string) $fine];
            }
            [$caption, $exp, $act, $unit] = ["Штраф — {$per} грн за кожен день запізнення. Журнал штрафів:", $expV, $actV, 'грн'];
            break;
        case 4:   // температура
            $norm = $rng->int(16, 20);
            $cols = ['Час', 'Температура, °C'];
            $bad = $rng->int(0, 4);
            $hot = $norm + $rng->int(4, 8);
            foreach (['8:00', '10:00', '12:00', '14:00', '16:00'] as $k => $t) {
                $rows[] = [$t, (string) ($k === $bad ? $hot : $norm)];
            }
            [$caption, $exp, $act, $unit] = ["В архіві рідкісних книжок має бути рівно {$norm} °C. Журнал датчика:", $norm, $hot, '°C'];
            break;
        default:  // стільці
            $need = $rng->int(16, 24);
            $cols = ['Ряд', 'Стільців'];
            $counts = [intdiv($need, 4), intdiv($need, 4), intdiv($need, 4), $need - 3 * intdiv($need, 4)];
            $short = $rng->int(1, 2);
            $counts[$rng->int(0, 3)] -= $short;
            foreach ($counts as $k => $c) {
                $rows[] = [(string) ($k + 1), (string) $c];
            }
            [$caption, $exp, $act, $unit] = ['У читальній залі має бути ' . bv_pl($need, 'стілець', 'стільці', 'стільців') . '. Лічильник по рядах:', $need, $need - $short, 'стільців'];
    }

    return ['type' => 'table_scene', 'kind' => 'report', 'mode' => 'report', 'caption' => $caption, 'cols' => $cols, 'rows' => $rows,
        'bugs' => ['report'], 'expected' => (string) $exp, 'actual' => (string) $act,
        'bug_defs' => [['id' => 'report', 'cells' => [], 'card' => ['title' => 'Звіт для майстра', 'inp' => "Очікувано: {$exp}. Фактично: {$act}.",
            'got' => "Фактично: {$act}" . ($unit === 'час' ? '' : " ({$unit})") . '.', 'exp' => "Очікувано: {$exp}.",
            'say' => 'Хороший запис поломки каже, чого чекали і що побачили, без догадок. Це й є короткий звіт — report.']]],
        'hints' => ['Очікувано — те, що мало бути за правилом. Фактично — те, що ви бачите в таблиці.', 'Порахуйте рядки або знайдіть рядок, що відрізняється від правила.'],
        'intro' => 'Привіт! Я майстер Гайка. Бібліотекарка помітила, що щось не так. Прочитайте таблицю й запишіть <b>короткий звіт</b>: '
            . 'що мало бути (<b>очікувано</b>) і що є насправді (<b>фактично</b>). Знайдіть <b>поломку</b>.'];
}

// ---------- Глава 2, Рівень 5 «Вокзал» (Етап F): журнали каси в оформленні вокзалу -------------------------------

/** Час «гг:хв» для журналу: $n різних моментів одного дня, за зростанням. */
function bv_table_times(BvRng $rng, int $n, int $fromHour = 7, int $toHour = 21): array
{
    $mins = bv_distinct($rng, $fromHour * 60, $toHour * 60, $n);
    sort($mins);

    return array_map(static fn(int $m) => sprintf('%02d:%02d', intdiv($m, 60), $m % 60), $mins);
}

/**
 * 5.2 «Де саме?» (environment): журнал спостережень «Каса · Час · Екран · Результат», 6 рядків. Поломка буває не скрізь:
 * у рядках із поломкою одна умова спільна (каса № k або маленький екран), решта різна. Позначити клітинку цієї умови.
 */
function bv_table_gen_env(BvRng $rng, int $missionId): array
{
    $times = $rng->shuffle(bv_table_times($rng, 6));
    $rows = [];
    $cells = [];
    if ($rng->int(0, 1) === 0) {   // А: усі поломки на одній касі; час і екран різні
        $k = $rng->int(1, 4);
        $others = array_values(array_diff([1, 2, 3, 4], [$k]));
        $badScreens = $rng->shuffle(['великий', 'маленький', $rng->pick(['великий', 'маленький'])]);
        $fail = $rng->pick(['Квиток не надруковано, гроші списано', 'Каса зависла після оплати', 'Надруковано порожній квиток']);
        for ($i = 0; $i < 6; $i++) {
            $bad = $i < 3;
            $rows[] = [$bad ? "№ {$k}" : '№ ' . $others[$i % 3], $times[$i], $bad ? $badScreens[$i] : $rng->pick(['великий', 'маленький']),
                $bad ? $fail : 'Квиток надруковано'];
        }
        $cond = "каса № {$k}";
        $cond2 = "Поломка лише на касі № {$k}: час і екран бувають різні.";
        $col = 0;
    } else {   // Б: поломка лише на маленькому екрані; каси й час різні
        $kas = $rng->shuffle([1, 2, 3, 4]);
        $fail = $rng->pick(['Кнопка «Оплатити» за краєм екрана', 'Ціну не видно — обрізана', 'Кнопка «Купити» сховалася під рамкою']);
        for ($i = 0; $i < 6; $i++) {
            $bad = $i < 3;
            // каси рядків без поломки повторюють каси з поломкою — отже, справа не в касі
            $rows[] = ['№ ' . $kas[$i % 3], $times[$i], $bad ? 'маленький' : 'великий', $bad ? $fail : 'Оплачено, квиток видано'];
        }
        $cond = 'маленький екран';
        $cond2 = 'Поломка лише на маленькому екрані: каса й час бувають різні.';
        $col = 2;
    }
    for ($i = 0; $i < 3; $i++) {
        $cells[] = [$i, $col];
    }
    $bugs = [['id' => 'env', 'cells' => $cells, 'card' => ['title' => 'Умова поломки: ' . $cond, 'inp' => 'Три рядки з поломкою',
        'got' => $cond2, 'exp' => 'У звіті пишемо, де саме сталася поломка: каса, екран, час.',
        'say' => 'Де і на чому сталася поломка — це environment, середовище. Без нього майстер шукатиме не там.']]];
    [$rows, $bugs] = bv_table_shuffle($rng, $rows, $bugs);

    return bv_table_rules($rng, 'env', 'Журнал спостережень вокзалу. Поломка трапляється не на кожній покупці.', ['Каса', 'Час', 'Екран', 'Результат'],
        $rows, $bugs, ['Спершу знайдіть рядки з поломкою (стовпець «Результат»). Що в них однакове?',
            'Порівняйте рядки з поломкою і без: умова, що є лише в рядках з поломкою, — це і є «де саме».'],
        'Привіт! Я майстер Гайка. На вокзалі каси ламаються <b>не завжди</b>. Знайдіть рядки з поломкою й позначте клітинку '
        . '<b>умови, спільної для них усіх</b>: каси, часу чи екрана. Потім натисніть <b>«Перевірити позначене»</b>.',
        ['org' => 'Вокзал Багвіля']);
}

/**
 * 5.4 «Журнал каси» (log): «Час · Подія», 8–10 рядків по порядку (рядки не перемішуються — у журналі важливий порядок).
 * А: після однієї оплати два «Видано квиток» поспіль. Б: серед звичайних цін — «Ціна квитка: −5 грн».
 */
function bv_table_gen_log(BvRng $rng, int $missionId): array
{
    $price = 5 * $rng->int(3, 8);
    $no = $rng->int(1200, 8800);
    $events = ['Каса увімкнулася'];
    $badRow = 0;
    if ($rng->int(0, 1) === 0) {
        $dup = $rng->int(0, 3);
        for ($p = 0; $p < 4; $p++) {
            $events[] = "Оплата {$price} грн";
            $events[] = 'Видано квиток № ' . ($no++);
            if ($p === $dup) {
                $badRow = count($events);
                $events[] = 'Видано квиток № ' . ($no++);
            }
        }
        $card = ['title' => 'Два квитки за одну оплату', 'inp' => 'Журнал каси', 'got' => 'Після однієї оплати каса двічі поспіль видала квиток.',
            'exp' => 'Одна оплата — один квиток.', 'say' => 'Журнал подій показує, що сталося і в якому порядку. Це log — у ньому видно поломку, яку легко пропустити.'];
        $hint = 'Після кожної оплати має бути рівно один квиток. Шукайте два «Видано квиток» підряд.';
    } else {
        $neg = $rng->int(0, 2);
        for ($p = 0; $p < 3; $p++) {
            if ($p === $neg) {
                $badRow = count($events);
                $events[] = 'Ціна квитка: −' . $rng->pick([5, 10]) . ' грн';
            } else {
                $events[] = "Ціна квитка: {$price} грн";
            }
            $events[] = 'Видано квиток № ' . ($no++);
        }
        $events[] = 'Видано решту ' . $rng->pick([5, 10]) . ' грн';
        $card = ['title' => 'Відʼємна ціна', 'inp' => 'Журнал каси', 'got' => 'У журналі є ціна квитка з мінусом.',
            'exp' => "Ціна квитка — {$price} грн, мінуса бути не може.", 'say' => 'Журнал подій показує, що сталося і в якому порядку. Це log — у ньому видно поломку, яку легко пропустити.'];
        $hint = 'Ціна квитка завжди однакова. Яка ціна в журналі не така, як інші?';
    }
    $times = bv_table_times($rng, count($events), 8, 11);
    $rows = [];
    foreach ($events as $i => $e) {
        $rows[] = [$times[$i], $e];
    }
    // А: зараховується будь-який із двох квитків поспіль; Б — рядок із мінусовою ціною.
    $okRows = str_starts_with($rows[$badRow][1], 'Видано') ? [$badRow - 1, $badRow] : [$badRow];
    $cells = [];
    foreach ($okRows as $rr) {
        $cells[] = [$rr, 0];
        $cells[] = [$rr, 1];
    }
    $bugs = [['id' => 'log', 'cells' => $cells, 'card' => $card]];

    return bv_table_rules($rng, 'log', 'Журнал каси № ' . $rng->int(1, 4) . ". Квиток коштує {$price} грн.", ['Час', 'Подія'], $rows, $bugs,
        [$hint, 'Читайте журнал по порядку, рядок за рядком.'],
        'Каса поводилася дивно, і майстер приніс її <b>журнал подій</b>. Знайдіть рядок, якого не мало бути, позначте його '
        . 'й натисніть <b>«Перевірити позначене»</b>.',
        ['org' => 'Вокзал Багвіля']);
}

/**
 * 9.3 «Нічого не забули?» (coverage): таблиця «Вимога · Тест-кейс · Що перевіряє» застосунку «Свято Багвіля», 6 рядків.
 * А: в однієї вимоги тест-кейсу ще немає. Б: у вимоги записано чужий тест-кейс — він перевіряє іншу вимогу.
 * Позначити будь-яку клітинку рядка з діркою.
 */
function bv_table_gen_coverage(BvRng $rng, int $missionId): array
{
    $p = 10 * $rng->int(10, 25);
    $c = 10 * intdiv($p, 20);
    $m = $rng->int(4, 8);
    $t = $rng->pick([5, 10, 15]);
    $reqs = [
        'adult'    => ["Дорослий квиток — {$p} грн", "Купівля дорослого квитка: до сплати {$p} грн"],
        'child'    => ["Дитячий квиток — {$c} грн", "Купівля дитячого квитка: до сплати {$c} грн"],
        'limit'    => ["За одне замовлення — до {$m} квитків", 'Замовлення на ' . ($m + 1) . ' квитків — відмова'],
        'schedule' => ['Розклад показує дату, час і сцену', 'Розклад: дата, час і сцена кожного концерту'],
        'mail'     => ["Квиток приходить на пошту за {$t} хв", "Лист із квитком приходить за {$t} хв"],
        'search'   => ['Пошук знаходить концерт від 3 літер назви', 'Пошук концерту за 3 літерами назви'],
    ];
    $keys = $rng->shuffle(array_keys($reqs));
    $ids = array_slice($rng->shuffle(range(1, 12)), 0, 6);
    $hole = $rng->int(0, 5);
    $rows = [];
    $variantA = $rng->int(0, 1) === 0;
    $donor = ($hole + $rng->int(1, 5)) % 6;
    foreach ($keys as $i => $k) {
        [$req, $chk] = $reqs[$k];
        $tc = 'ТК-' . $ids[$i];
        if ($i === $hole) {
            if ($variantA) {
                [$tc, $chk] = ['—', '—'];
            } else {
                $tc = 'ТК-' . $ids[$donor];
                $chk = $reqs[$keys[$donor]][1];
            }
        }
        $rows[] = ['В' . ($i + 1) . '. ' . $req, $tc, $chk];
    }
    $holeReq = $reqs[$keys[$hole]][0];
    $card = ['title' => 'Вимога без перевірки', 'inp' => $holeReq,
        'got' => $variantA ? 'Для цієї вимоги ще немає жодного тест-кейсу.' : 'Тест-кейс у цьому рядку перевіряє іншу вимогу, а цю — ніхто.',
        'exp' => 'Кожна вимога має тест-кейс, який перевіряє саме її.',
        'say' => 'Яку частину вимог перевіряють тест-кейси — це coverage, покриття. Вимога без перевірки — дірка в покритті.'];
    $bugs = [['id' => 'coverage', 'cells' => [[$hole, 0], [$hole, 1], [$hole, 2]], 'card' => $card]];

    return bv_table_rules($rng, 'coverage', 'Таблиця покриття: кожна вимога застосунку → тест-кейс, який її перевіряє.',
        ['Вимога', 'Тест-кейс', 'Що перевіряє тест-кейс'], $rows, $bugs,
        ['Читайте рядок цілком: чи справді тест-кейс перевіряє саме цю вимогу?', 'Один тест-кейс може стояти лише біля тієї вимоги, яку він перевіряє.'],
        'Перед випуском застосунку <b>«Свято Багвіля»</b> команда склала таблицю: яка перевірка покриває яку вимогу. '
        . 'Знайдіть <b>вимогу, яку ніщо не перевіряє</b>, позначте її рядок і натисніть <b>«Перевірити позначене»</b>.',
        ['org' => 'Застосунок «Свято Багвіля»']);
}

// ---------- Глава 4, Рівень 10 «Порт» (Етап L): 10.1 «Знижки порту» (decision table) ----------------------------------

/**
 * Таблиця рішень каси порту: усі 8 поєднань «член клубу × вихідний × дитина» і знижка для кожного. Правила від seed:
 * клуб — c1 % (у вихідні c2 %), дитина — d %, знижки не додаються (береться більша). В одному рядку знижка хибна —
 * позначити будь-яку клітинку цього рядка. Рядки стоять у звичному порядку таблиці рішень (не перемішуються).
 */
function bv_table_gen_decision(BvRng $rng, int $missionId): array
{
    $c1 = $rng->pick([10, 15]);
    $c2 = $rng->pick([20, 25, 30]);
    $d = $rng->pick([40, 50]);
    $yn = static fn(bool $v) => $v ? 'так' : 'ні';
    $rows = [];
    $want = [];
    foreach ([false, true] as $club) {
        foreach ([false, true] as $weekend) {
            foreach ([false, true] as $child) {
                $disc = max($club ? ($weekend ? $c2 : $c1) : 0, $child ? $d : 0);
                $want[] = $disc;
                $rows[] = [$yn($club), $yn($weekend), $yn($child), $disc . '%'];
            }
        }
    }
    // Хибні рішення, які трапляються насправді: [рядок, хибна знижка, пояснення].
    $traps = [
        [7, $d + $c2, "знижки додали: {$d} + {$c2}, хоча береться більша"],
        [5, $d + $c1, "знижки додали: {$d} + {$c1}, хоча береться більша"],
        [6, $c1, "у вихідні члену клубу дали буденну знижку {$c1}% замість {$c2}%"],
        [2, $c2, 'знижку вихідного дня дали тому, хто не член клубу'],
        [4, $c2, "у будень члену клубу дали знижку вихідного дня {$c2}%"],
        [1, 0, 'дитині забули дати знижку'],
        [3, $c2, "дитині у вихідні дали {$c2}% замість {$d}%"],
    ];
    [$row, $bad, $why] = $rng->pick($traps);
    $rows[$row][3] = $bad . '%';
    $cols = ['Член клубу', 'Вихідний', 'Дитина', 'Знижка'];
    $combo = "Член клубу: {$rows[$row][0]} · Вихідний: {$rows[$row][1]} · Дитина: {$rows[$row][2]}";
    $bugs = [['id' => 'decision', 'cells' => [[$row, 0], [$row, 1], [$row, 2], [$row, 3]], 'card' => ['title' => 'Хибне рішення в таблиці',
        'inp' => $combo, 'got' => "У таблиці: {$bad}% — {$why}.", 'exp' => "За правилами: {$want[$row]}%.",
        'say' => 'Таблиця рішень перебирає всі поєднання умов і каже результат для кожного. Це decision table: у ній видно поєднання, яке порахували хибно.']]];
    $rule = "Член клубу — знижка {$c1}%, у вихідні — {$c2}%. Дитина — {$d}%. Знижки не додаються: береться більша.";

    return bv_table_rules($rng, 'decision', $rule, $cols, $rows, $bugs,
        ['Для кожного рядка самі порахуйте знижку за правилами й порівняйте з останнім стовпцем.', 'Знижки не додаються: якщо підходять дві, береться більша.'],
        'Каса порту рахує знижки на пором. Майстер склав <b>таблицю рішень</b>: усі поєднання умов і знижка для кожного. '
        . 'Знайдіть рядок, де знижка <b>не відповідає правилам</b>, позначте його й натисніть <b>«Перевірити позначене»</b>.',
        ['org' => 'Порт Багвіля']);
}

// ---------- Глава 4, Рівень 11 «Обсерваторія»: 11.3 «Скільки часу» (estimate) і 11.5 «Коли досить» (exit criteria) -------

/** Завдання для оцінки: [назва, перевірок від–до, хвилин на одну від–до]. */
const BV_TABLE_ESTIMATE_TASKS = [
    ['Бронювання місця', 4, 8, 5, 10], ['Оплата квитка', 3, 6, 10, 15], ['Нагадування на пошту', 2, 4, 15, 20],
    ['Розклад екскурсій', 3, 6, 5, 10], ['Квиток із кодом', 2, 5, 10, 15], ['Скасування бронювання', 2, 4, 10, 15],
];

/**
 * 11.3: «Завдання · Перевірок · Хвилин на одну · Разом, хв» + рядок «Усього». Правило: разом = перевірок × хвилин,
 * перед прогоном — підготовка (тестові дані й телефони) 30 хв. Поломка (одна): хибне множення в рядку, хибна сума
 * в «Усього» або підготовку записано як 0 хв.
 */
function bv_table_gen_estimate(BvRng $rng, int $missionId): array
{
    $prep = 30;
    $tasks = array_slice($rng->shuffle(BV_TABLE_ESTIMATE_TASKS), 0, 4);
    $rows = [];
    $sum = 0;
    foreach ($tasks as [$t, $nLo, $nHi, $mLo, $mHi]) {
        $n = $rng->int($nLo, $nHi);
        $m = 5 * $rng->int(intdiv($mLo, 5), intdiv($mHi, 5));
        $rows[] = [$t, (string) $n, (string) $m, (string) ($n * $m)];
        $sum += $n * $m;
    }
    $rows = $rng->shuffle($rows);
    array_unshift($rows, ['Підготовка: тестові дані й телефони', '1', (string) $prep, (string) $prep]);
    $sum += $prep;
    $rows[] = ['Усього', '', '', (string) $sum];
    $kind = $rng->pick(['mul', 'sum', 'prep']);
    $last = count($rows) - 1;
    switch ($kind) {
        case 'mul':
            $r = $rng->int(1, $last - 1);
            $good = (int) $rows[$r][3];
            $bad = $good + $rng->pick([-1, 1]) * (int) $rows[$r][2];
            $rows[$r][3] = (string) $bad;
            $rows[$last][3] = (string) ($sum - $good + $bad);   // «Усього» рахували з хибного рядка — сума сходиться, хибний сам рядок
            $card = ['title' => 'Хибне множення', 'inp' => "«{$rows[$r][0]}»: {$rows[$r][1]} × {$rows[$r][2]} хв",
                'got' => "У таблиці: {$bad} хв.", 'exp' => "Має бути {$good} хв."];
            break;
        case 'sum':
            $r = $last;
            $bad = $sum + $rng->pick([-1, 1]) * 10 * $rng->int(1, 3);
            $rows[$r][3] = (string) $bad;
            $card = ['title' => 'Хибна сума', 'inp' => 'Рядок «Усього»', 'got' => "У таблиці: {$bad} хв.", 'exp' => "Сума рядків — {$sum} хв."];
            break;
        default:
            $r = 0;
            $rows[0][2] = '0';
            $rows[0][3] = '0';
            $rows[$last][3] = (string) ($sum - $prep);
            $card = ['title' => 'Забули підготовку', 'inp' => 'Рядок «Підготовка»', 'got' => 'У таблиці: 0 хв.', 'exp' => "За правилом — {$prep} хв перед прогоном."];
    }
    $card['say'] = 'Скільки часу займе робота — це estimate, оцінка. Її складають із частин і перевіряють арифметику, щоб не пообіцяти неможливого.';
    $bugs = [['id' => 'estimate', 'cells' => [[$r, 0], [$r, 1], [$r, 2], [$r, 3]], 'card' => $card]];

    return bv_table_rules($rng, 'estimate', "Оцінка часу на перевірку застосунку. Разом = перевірок × хвилин на одну. Перед прогоном — підготовка {$prep} хв.",
        ['Завдання', 'Перевірок', 'Хвилин на одну', 'Разом, хв'], $rows, $bugs,
        ['Перемножте числа в кожному рядку, а потім складіть стовпець «Разом».', "Чи є в таблиці підготовка — і скільки хвилин на неї записано?"],
        'Майстриня обсерваторії питає: <b>скільки часу</b> займе перевірка застосунку? Помічник склав оцінку, але в одному рядку помилка. '
        . 'Знайдіть її, позначте рядок і натисніть <b>«Перевірити позначене»</b>.',
        ['org' => 'Обсерваторія Багвіля']);
}

/** Умови завершення для 11.5: функція (BvRng, виконано?) → [умова, потрібно, зараз]. */
function bv_table_exit_pool(): array
{
    return [
        'book' => static function (BvRng $rng, bool $met): array {
            $n = $rng->int(8, 14);
            return ['Пройдено перевірок бронювання', "усі {$n}", ($met ? $n : $n - $rng->int(1, 2)) . " з {$n}"];
        },
        'pay' => static function (BvRng $rng, bool $met): array {
            $n = $rng->int(5, 10);
            return ['Пройдено перевірок оплати', "усі {$n}", ($met ? $n : $n - 1) . " з {$n}"];
        },
        'blockers' => static function (BvRng $rng, bool $met): array {
            return ['Відкритих стоп-поломок', '0', $met ? '0' : (string) $rng->int(1, 2)];
        },
        'major' => static function (BvRng $rng, bool $met): array {
            $max = $rng->int(1, 3);
            return ['Відкритих серйозних поломок', "не більше {$max}", (string) ($met ? $rng->int(0, $max) : $max + 1)];
        },
        'phones' => static function (BvRng $rng, bool $met): array {
            $two = $rng->pick([['Android', 'iPhone'], ['телефон', 'планшет']]);
            return ['Перевірено на пристроях', "{$two[0]} і {$two[1]}", $met ? "{$two[0]} і {$two[1]}" : "лише {$two[0]}"];
        },
        'retest' => static function (BvRng $rng, bool $met): array {
            $n = $rng->int(3, 6);
            return ['Виправлення перевірено ще раз', "усі {$n}", ($met ? $n : $n - 1) . " з {$n}"];
        },
    ];
}

/** 11.5: «Умова · Потрібно · Зараз · Виконано?» — усі позначено «так», але одна насправді не виконана. */
function bv_table_gen_exit(BvRng $rng, int $missionId): array
{
    $pool = bv_table_exit_pool();
    $keys = array_slice($rng->shuffle(array_keys($pool)), 0, 5);
    $badK = $rng->pick($keys);
    $rows = [];
    $bad = 0;
    foreach ($keys as $i => $k) {
        [$c, $need, $now] = $pool[$k]($rng, $k !== $badK);
        $rows[] = [$c, $need, $now, 'так ✓'];
        if ($k === $badK) {
            $bad = $i;
        }
    }
    $card = ['title' => 'Умову не виконано', 'inp' => '«' . $rows[$bad][0] . '»: потрібно ' . $rows[$bad][1],
        'got' => 'Зараз: ' . $rows[$bad][2] . ', а позначено «так».', 'exp' => 'Позначити «ні» й продовжити перевірку, доки умову не виконано.',
        'say' => 'Умови, за яких перевірку можна закінчити, — це exit criteria. Їх записують заздалегідь і звіряють чесно, а не «на око».'];
    $bugs = [['id' => 'exit', 'cells' => [[$bad, 0], [$bad, 1], [$bad, 2], [$bad, 3]], 'card' => $card]];

    return bv_table_rules($rng, 'exit', 'Умови завершення перевірки застосунку нічних екскурсій. Помічник позначив: усе виконано.',
        ['Умова', 'Потрібно', 'Зараз', 'Виконано?'], $rows, $bugs,
        ['Для кожного рядка порівняйте «Потрібно» і «Зараз», не дивлячись на позначку.', '«Не більше 2» — це 0, 1 або 2. «Усі 8» — це 8 з 8.'],
        'Помічник каже: «Усі умови виконано, перевірку закінчуємо!» Звірте журнал: яка умова <b>насправді ще не виконана</b>? '
        . 'Позначте її рядок і натисніть <b>«Перевірити позначене»</b>.',
        ['org' => 'Обсерваторія Багвіля']);
}

// ---------- Що бачить браузер -----------------------------------------------------------------------------------

function bv_table_public(array $r): array
{
    return ['type' => 'table_scene', 'kind' => $r['kind'], 'mode' => $r['mode'], 'caption' => $r['caption'], 'cols' => $r['cols'],
        'rows' => $r['rows'], 'total' => count($r['bugs']), 'min_found' => (int) $r['min_found'], 'intro' => $r['intro'],
        'hints' => count($r['hints']), 'max_actions' => bv_scene_max_actions(), 'max_input' => bv_scene_max_input(),
        'max_marks' => bv_table_max_marks(), 'max_wrong' => bv_table_max_wrong(), 'org' => $r['org'] ?? 'Бібліотека Багвіля'];
}

function bv_table_bug_card(array $r, string $bug): array
{
    foreach ($r['bug_defs'] as $b) {
        if ($b['id'] === $bug) {
            return $b['card'];
        }
    }

    return ['title' => 'Поломка', 'inp' => '', 'got' => '', 'exp' => '', 'say' => ''];
}

/** Очищення вводу: check → список [рядок, стовпець] (унікальні, у межах таблиці, ≤ max_marks); report → {expected, actual}. */
function bv_table_clean(array $r, string $op, mixed $input): ?array
{
    if (!is_array($input)) {
        return null;
    }
    if ($op === 'report') {
        if (array_diff(array_keys($input), ['expected', 'actual']) !== []) {
            return null;
        }
        $e = bv_scene_clean_input($input['expected'] ?? '');
        $a = bv_scene_clean_input($input['actual'] ?? '');

        return $e === null || $a === null ? null : ['expected' => $e, 'actual' => $a];
    }
    if (count($input) > bv_table_max_marks() || !array_is_list($input)) {
        return null;
    }
    $out = [];
    foreach ($input as $c) {
        if (!is_array($c) || count($c) !== 2 || !is_int($c[0] ?? null) || !is_int($c[1] ?? null)
            || $c[0] < 0 || $c[0] >= count($r['rows']) || $c[1] < 0 || $c[1] >= count($r['cols'])) {
            return null;
        }
        $out[$c[0] . ':' . $c[1]] = [$c[0], $c[1]];
    }

    return array_values($out);
}

/** «9:30», «09.30», «9 30» → хвилини; число → ціле; інакше — рядок без пробілів у нижньому регістрі. */
function bv_table_norm(string $v): string
{
    $v = trim(mb_strtolower($v));
    if (preg_match('/^(\d{1,2})[:.\s](\d{2})$/', $v, $m) === 1) {
        return 't' . ((int) $m[1] * 60 + (int) $m[2]);
    }
    if (preg_match('/^-?\d+/', $v, $m) === 1) {
        return 'n' . (int) $m[0];
    }

    return 's' . preg_replace('/\s+/u', '', $v);
}

/**
 * Дія в таблиці: check (позначені клітинки) або report (звіт). Реакція: tone, text, result (bug|ok|info|useless),
 * marks [{r, c, res: bug|repeat|wrong}], bug/bugs, wrong_left, locked.
 * @return array{0: array, 1: array}
 */
function bv_scene_table_act(array $r, array $state, string $op, array $in): array
{
    $react = ['tone' => 'ok', 'text' => '', 'result' => 'ok', 'marks' => [], 'wallet' => null];
    $hits = [];
    $wrongMax = bv_table_max_wrong();
    if ($r['mode'] === 'report') {
        if ($op !== 'report') {
            return [['tone' => 'info', 'text' => 'Тут потрібно записати звіт: очікувано й фактично.', 'result' => 'info', 'wallet' => null], $state];
        }
        $e = bv_table_norm($in['expected'] ?? '');
        $a = bv_table_norm($in['actual'] ?? '');
        $we = bv_table_norm($r['expected']);
        $wa = bv_table_norm($r['actual']);
        if (trim((string) ($in['expected'] ?? '')) === '' || trim((string) ($in['actual'] ?? '')) === '') {
            $react = ['tone' => 'info', 'text' => 'Заповніть обидва поля звіту: очікувано і фактично.', 'result' => 'info'];
        } elseif ($e === $we && $a === $wa) {
            $react['text'] = 'Майстер прочитав звіт: усе зрозуміло, поломку записано.';
            $hits[] = 'report';
        } elseif ($e === $wa && $a === $we) {
            $react = ['tone' => 'ok', 'text' => 'Навпаки! Очікувано — те, що мало бути за правилом, фактично — те, що є насправді.', 'result' => 'useless'];
        } else {
            $react = ['tone' => 'ok', 'text' => 'Майстер не зрозумів звіт: числа не збігаються з тим, що в таблиці. Перевірте ще раз.', 'result' => 'useless'];
        }
    } elseif ($op !== 'check') {
        return [['tone' => 'info', 'text' => 'Позначте клітинки й натисніть «Перевірити позначене».', 'result' => 'info', 'wallet' => null], $state];
    } elseif ((int) ($state['wr'] ?? 0) >= $wrongMax) {
        $react = ['tone' => 'info', 'text' => 'Забагато хибних позначок. Майстер просить почати з новою таблицею.', 'result' => 'info', 'locked' => true];
    } elseif ($in === []) {
        $react = ['tone' => 'info', 'text' => 'Спочатку позначте клітинку, яка здається неправильною.', 'result' => 'info'];
    } else {
        $wrong = 0;
        foreach ($in as [$row, $col]) {
            $res = 'wrong';
            foreach ($r['bug_defs'] as $b) {
                if (in_array([$row, $col], $b['cells'], true)) {
                    $res = in_array($b['id'], $state['f'], true) || in_array($b['id'], $hits, true) ? 'repeat' : 'bug';
                    if ($res === 'bug') {
                        $hits[] = $b['id'];
                    }
                    break;
                }
            }
            if ($res === 'wrong') {
                $wrong++;
            }
            $react['marks'][] = ['r' => $row, 'c' => $col, 'res' => $res];
        }
        $state['wr'] = (int) ($state['wr'] ?? 0) + $wrong;
        $state['u'] = (int) $state['u'] + $wrong;
        $parts = [];
        if ($hits !== []) {
            $parts[] = 'Так, тут справді помилка!';
        }
        if ($wrong > 0) {
            $parts[] = "Хибних позначок: {$wrong} — там усе гаразд.";
        }
        if ($hits === [] && $wrong === 0) {
            $parts[] = 'Цю помилку ви вже знайшли.';
        }
        $react['text'] = implode(' ', $parts);
        $react['result'] = $hits !== [] ? 'bug' : ($wrong > 0 ? 'useless' : 'ok');
        $react['wrong_left'] = max(0, $wrongMax - (int) $state['wr']);
        $react['locked'] = (int) $state['wr'] >= $wrongMax;
    }
    $new = [];
    foreach ($hits as $b) {
        if (!in_array($b, $state['f'], true)) {
            $state['f'][] = $b;
            $new[] = bv_table_bug_card($r, $b);
        }
    }
    if ($new !== []) {
        $react['tone'] = 'bad';
        $react['result'] = 'bug';
        $react['bug'] = $new[0];
        $react['bugs'] = $new;
        $react['repeat_bug'] = false;
    }
    if ($r['mode'] === 'report' && $react['result'] === 'useless') {
        $state['u'] = (int) $state['u'] + 1;
    }
    $react['wallet'] = null;
    $state['a'][] = ['o' => $op, 'i' => mb_substr(json_encode($in, JSON_UNESCAPED_UNICODE), 0, 200), 'r' => $react['result'], 'b' => $hits[0] ?? null];

    return [$react, $state];
}
