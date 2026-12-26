<?php

declare(strict_types=1);

/**
 * Багвіль — світ гри (крок 3): глави, рівні, місії й чарівні слова Етапу 1 (docs/bugville/MAIN_TASK.md, розділи 4–5).
 * Поки таблиць bv_chapters / bv_levels / bv_missions немає, структура — тут; крок «Контент» перенесе її в ідемпотентний
 * сид БД. Місія грається, коли є її генератор (app/bugville/bv-content.php), а для pool / mixed — ще й ≥ 6 активних варіантів пулу
 * (сид tools/bugville-seed.php).
 * Тексти без слова «тестування» (MAIN_TASK, розділ 1); назви — пропозиції, які власниця може змінити.
 */

require_once __DIR__ . '/bv-variants.php';
require_once __DIR__ . '/bv-config.php';
require_once __DIR__ . '/bv-scenes.php';

/** Чарівні слова Етапу 1: слово → [вимова українськими літерами, значення]. */
const BV_WORDS = [
    'bug'       => ['баг', 'поломка, помилка в програмі'],
    'check'     => ['чек', 'перевірка; перевірити'],
    'limit'     => ['лíміт', 'межа: найбільше, що дозволено'],
    'input'     => ['íнпут', 'те, що вводять: число, текст, натискання'],
    'boundary'  => ['бáундері', 'межа, край дозволеного діапазону'],
    'required'  => ['рікуáйерд', 'обовʼязковий'],
    'valid'     => ['вéлід', 'правильний, допустимий'],
    'invalid'   => ['інвéлід', 'недопустимий, неправильний'],
    'length'    => ['ленґс', 'довжина'],
    'duplicate' => ['дʼюплікет', 'копія, дубль'],
    'expected'  => ['ікспéктід', 'очікуваний: як має бути'],
    'actual'    => ['éкчуал', 'фактичний: як є насправді'],
    'missing'   => ['мíсінґ', 'відсутній, пропущений'],
    'mismatch'  => ['мíсметч', 'невідповідність'],
    'report'    => ['ріпóрт', 'звіт; повідомити про щось'],
    // Глава 2 «Розповісти про поломку»
    'title'       => ['тáйтл', 'заголовок, назва'],
    'steps'       => ['степс', 'кроки: дії по черзі'],
    'result'      => ['різáлт', 'результат: що вийшло насправді'],
    'issue'       => ['íшʼю', 'проблема; одна окрема поломка у звіті'],
    'description' => ['діскрíпшн', 'опис'],
    'reproduce'   => ['ріпродʼю́с', 'повторити: викликати поломку ще раз'],
    'environment' => ['енвáйронмент', 'середовище: де і на чому сталася поломка'],
    'screenshot'  => ['скрíншот', 'знімок екрана'],
    'log'         => ['лоґ', 'журнал подій'],
    'version'     => ['вéршн', 'версія'],
    'severity'    => ['севéріті', 'серйозність: наскільки погано'],
    'priority'    => ['прайóріті', 'пріоритет: що робити першим'],
    'status'      => ['стéйтус', 'стан: де зараз звіт'],
    'retest'      => ['рітéст', 'перевірити ще раз після виправлення'],
    'feature'     => ['фíчер', 'так задумано; можливість програми'],
    // Глава 3 «Ніби справжня робота»
    'requirement' => ['рікуáйермент', 'вимога: записане правило, як має працювати'],
    'case'        => ['кейс', 'тест-кейс: передумова, кроки й очікуваний результат'],
    'negative'    => ['нéґетів', 'негативна перевірка: дані, яким треба відмовити'],
    'class'       => ['клас', 'сімʼя значень, з якими програма поводиться однаково'],
    'checklist'   => ['чéкліст', 'короткий список того, що перевірити'],
    'smoke'       => ['смоук', 'швидка перша перевірка: чи працює головне'],
    'regression'  => ['ріґрéшн', 'перевірка, чи не зламалося старе після змін'],
    'run'         => ['ран', 'прогін: виконання перевірок одна за одною'],
    'explore'     => ['іксплóр', 'вільний пошук поломок без сценарію'],
    'summary'     => ['сáмері', 'підсумок: що перевірено і що знайдено'],
    'criteria'    => ['крайтíріа', 'критерії: за чим вирішують, що готово'],
    'scope'       => ['скоуп', 'межі роботи: що перевіряємо, а що ні'],
    'coverage'    => ['кáверидж', 'покриття: яку частину вимог перевірено'],
    'blocker'     => ['блóкер', 'поломка, яка зупиняє роботу чи випуск'],
    'release'     => ['рілíз', 'випуск нової версії для людей'],
    // Глава 4 «Планування перевірок» (Middle). Словосполучення — однією карткою (ключ із пробілом).
    'decision table' => ['дисíжн тейбл', 'таблиця рішень: усі поєднання умов і результат для кожного'],
    'state'          => ['стейт', 'стан: у якому положенні зараз програма чи прилад'],
    'pairwise'       => ['пéервайз', 'перевірка парами: кожна пара значень трапляється хоча б раз'],
    'guess'          => ['ґес', 'вгадування поломок із досвіду (error guessing)'],
    'use case'       => ['юз кейс', 'сценарій використання: як людина крок за кроком досягає мети'],
    'risk'           => ['ріск', 'ризик: що може піти не так і наскільки це ймовірно'],
    'impact'         => ['íмпект', 'шкода, вплив: що буде, якщо зламається'],
    'estimate'       => ['éстімейт', 'оцінка: скільки часу займе робота'],
    'test plan'      => ['тест план', 'план перевірки: що, де, хто, коли і коли закінчуємо'],
    'exit criteria'  => ['éксіт крайтíріа', 'умови, коли перевірку можна закінчити'],
    'unit'           => ['ю́ніт', 'окрема деталь програми, яку перевіряють саму по собі'],
    'integration'    => ['інтеґрéйшн', 'деталі разом: чи розуміють вони одна одну'],
    'acceptance'     => ['ексéптенс', 'приймання: замовник перевіряє, чи це те, що він просив'],
    'performance'    => ['перфóменс', 'швидкодія під навантаженням'],
    'usability'      => ['юзабíліті', 'зручність: чи легко людям користуватися'],
    // Глава 5 «Помічники й інструменти» (Middle).
    'request'        => ['ріквéст', 'запит: повідомлення, яке одна програма надсилає іншій'],
    'status code'    => ['стéйтус коуд', 'код відповіді: 200 — гаразд, 4xx — помилка в запиті, 5xx — помилка сервера'],
    'response'       => ['ріспóнс', 'відповідь програми на запит'],
    'token'          => ['тóукен', 'ключ доступу: доводить, хто надіслав запит'],
    'mock'           => ['мок', 'заглушка замість справжньої частини, якої ще немає'],
    'query'          => ['квíрі', 'запит до бази даних: які записи знайти'],
    'test data'      => ['тест дéйта', 'тестові дані: вигадані записи для перевірок'],
    'database'       => ['дéйтабейс', 'база даних: де програма зберігає записи'],
    'migration'      => ['майґрéйшн', 'переїзд даних у нову базу'],
    'privacy'        => ['прáйвесі', 'захист особистих даних людей'],
    'automation'     => ['отомéйшн', 'автоматичні перевірки, які проганяє програма-робот'],
    'script'         => ['скрипт', 'сценарій кроків для робота-перевіряльника'],
    'assert'         => ['ессéрт', 'перевірка «має бути саме так» в автотесті'],
    'flaky'          => ['флéйкі', 'нестабільний тест: то проходить, то ні без жодних змін'],
    'pipeline'       => ['пáйплайн', 'конвеєр: збірка → перевірки → випуск'],
];

/**
 * Глави: 1 — Етап 1 (відкрита), 2–7 — заглушки «скоро» (MAIN_TASK, розділ 4). access — 'free' / 'paid' (оплати немає).
 * Місія: id, n (номер на карті), title, word, mode (generator / pool / mixed), generator (ключ із bv_generators або null).
 */
function bv_world(bool $reset = false): array
{
    static $world = null;
    if ($reset) {
        $world = null;
    }
    if ($world !== null) {
        return $world;
    }
    // Генератор місії (app/bugville/bv-content.php): generator — уся поломка; mixed — числа для сюжетів пулу; pool — немає.
    $gen = [101 => 'change_due', 102 => 'zero_qty', 103 => 'over_limit', 104 => 'negative_input', 105 => 'boundary_mix',
        201 => 'required_field', 202 => 'email_valid', 203 => 'phone_digits', 204 => 'name_length',
        301 => 'bad_date', 302 => 'duplicate_row', 303 => 'empty_cell', 304 => 'swapped_columns', 305 => 'report_mix',
        // Глава 2 (Етап G): питання іспитів з тих самих генераторів сцен (app/bugville/bv-content-ch2.php).
        401 => 'ex_title', 402 => 'ex_steps', 403 => 'ex_result', 404 => 'ex_issue', 405 => 'ex_build',
        501 => 'ex_repro', 502 => 'ex_env', 503 => 'ex_shot', 504 => 'ex_log', 505 => 'ex_version',
        601 => 'ex_severity', 602 => 'ex_priority', 603 => 'ex_status', 604 => 'ex_retest', 605 => 'ex_feature',
        // Глава 3 (Етап K): питання іспитів 9007–9010 з тих самих генераторів сцен (app/bugville/bv-content-ch3.php).
        701 => 'ex_requirement', 702 => 'ex_case', 703 => 'ex_negative', 704 => 'ex_class', 705 => 'ex_checklist',
        801 => 'ex_smoke', 802 => 'ex_regression', 803 => 'ex_run', 804 => 'ex_explore', 805 => 'ex_summary',
        901 => 'ex_criteria', 902 => 'ex_scope', 903 => 'ex_coverage', 904 => 'ex_blocker', 905 => 'ex_release',
        // Глава 4 (Етап O): питання іспитів 9110–9112 з тих самих генераторів сцен (app/bugville/bv-content-ch4.php).
        1001 => 'ex_decision', 1002 => 'ex_state', 1003 => 'ex_pairwise', 1004 => 'ex_guess', 1005 => 'ex_usecase',
        1101 => 'ex_risk', 1102 => 'ex_impact', 1103 => 'ex_estimate', 1104 => 'ex_plan', 1105 => 'ex_exit',
        1201 => 'ex_unit', 1202 => 'ex_integration', 1203 => 'ex_acceptance', 1204 => 'ex_performance', 1205 => 'ex_usability',
        // Глава 5 (Етап S): питання іспитів 9113–9115 і 9120 з тих самих генераторів сцен (app/bugville/bv-content-ch5.php).
        1301 => 'ex_request', 1302 => 'ex_codes', 1303 => 'ex_response', 1304 => 'ex_token', 1305 => 'ex_mock',
        1401 => 'ex_query', 1402 => 'ex_data', 1403 => 'ex_database', 1404 => 'ex_migration', 1405 => 'ex_privacy',
        1501 => 'ex_robot', 1502 => 'ex_script', 1503 => 'ex_assert', 1504 => 'ex_flaky', 1505 => 'ex_pipeline'];
    // Інтерактивні сцени (app/bugville/bv-scenes.php): тип сцени й генератор правил. Генератор вибору ($gen) лишається для іспитів.
    $scene = [101 => 'machine_change', 102 => 'machine_zero', 103 => 'machine_limit', 104 => 'machine_minus', 105 => 'machine_boundary',
        201 => 'form_required', 202 => 'form_email', 203 => 'form_phone', 204 => 'form_length', 205 => 'form_duplicate',
        301 => 'table_date', 302 => 'table_twin', 303 => 'table_empty', 304 => 'table_swap', 305 => 'table_report',
        // Глава 2: «Скринька звітів» (Етап D), «Дошка майстрів» (Етап E), Вокзал — каса, журнали, знімки (Етап F).
        401 => 'report_title', 402 => 'board_steps', 403 => 'report_result', 404 => 'report_issue', 405 => 'report_build',
        501 => 'kiosk_repro', 502 => 'table_env', 503 => 'report_shot', 504 => 'table_log', 505 => 'report_version',
        601 => 'board_severity', 602 => 'board_priority', 603 => 'board_status', 604 => 'kiosk_retest', 605 => 'report_feature',
        // Глава 3: «Книга вимог» (spec_scene) і «Дошка майстрів» — Етап H (Рівень 7 «Пекарня»).
        701 => 'spec_violated', 702 => 'spec_case', 703 => 'board_negative', 704 => 'spec_classes', 705 => 'board_checklist',
        // Етап I (Рівень 8 «Ярмарок»): «Дошка майстрів», «Прогін» (run_scene), «Скринька звітів».
        801 => 'board_smoke', 802 => 'board_regression', 803 => 'run_cases', 804 => 'run_explore', 805 => 'report_summary',
        // Етап J (Рівень 9 «Вежа», мініпроєкт «Свято Багвіля»): «Книга вимог», «Дошка майстрів», «Таблиця», «Прогін», «Скринька звітів».
        901 => 'spec_unclear', 902 => 'board_scope', 903 => 'table_coverage', 904 => 'run_find', 905 => 'report_release',
        // Глава 4, Етап L (Рівень 10 «Порт»): «Таблиця», «Карта станів» (state_scene), «Книга вимог» (pairs), «Дошка майстрів».
        1001 => 'table_decision', 1002 => 'state_ferry', 1003 => 'spec_pairs', 1004 => 'board_guess', 1005 => 'board_usecase',
        // Етап M (Рівень 11 «Обсерваторія»): «Дошка майстрів», «Скринька звітів», «Таблиця».
        1101 => 'board_risk', 1102 => 'report_impact', 1103 => 'table_estimate', 1104 => 'report_plan', 1105 => 'table_exit',
        // Етап N (Рівень 12 «Міст»): «Дошка майстрів», «Таблиця», «Книга вимог».
        1201 => 'board_unit', 1202 => 'table_integration', 1203 => 'spec_acceptance', 1204 => 'table_performance', 1205 => 'board_usability',
        // Глава 5, Етап P (Рівень 13 «Телеграф»): «Консоль запитів» (api_scene), «Дошка майстрів», «Скринька звітів».
        1301 => 'api_request', 1302 => 'board_codes', 1303 => 'api_response', 1304 => 'api_token', 1305 => 'report_mock',
        // Етап Q (Рівень 14 «Архів»): «Скринька звітів», «Дошка майстрів», «Таблиця».
        1401 => 'report_query', 1402 => 'board_data', 1403 => 'table_database', 1404 => 'table_migration', 1405 => 'table_privacy',
        // Етап R (Рівень 15 «Фабрика»): «Дошка майстрів», «Книга вимог», «Таблиця».
        1501 => 'board_robot', 1502 => 'board_script', 1503 => 'spec_assert', 1504 => 'table_flaky', 1505 => 'table_pipeline'];
    $sceneType = static fn(string $g): string => match (explode('_', $g, 2)[0]) {
        'machine' => 'input_machine', 'form' => 'form_scene', 'table' => 'table_scene', 'board' => 'board_scene', 'kiosk' => 'kiosk_scene', 'spec' => 'spec_scene', 'run' => 'run_scene', 'state' => 'state_scene', 'api' => 'api_scene', default => 'report_scene'};
    $m = static fn(int $id, string $n, string $title, string $word, string $mode) =>
        ['id' => $id, 'n' => $n, 'title' => $title, 'word' => $word, 'mode' => $mode, 'generator' => $gen[$id] ?? null, 'generator_json' => [],
            'scene' => isset($scene[$id]) ? $sceneType($scene[$id]) : null, 'scene_gen' => $scene[$id] ?? null];
    $world = [
        ['id' => 1, 'path' => 'Junior', 'title' => 'Перші поломки', 'access' => 'free', 'status' => 'open', 'levels' => [
            ['id' => 1, 'icon' => 'vending', 'title' => 'Автомат', 'intro' => 'Торговий автомат приймає монети, рахує решту й видає смаколики. Іноді він помиляється.',
                'missions' => [
                    $m(101, '1.1', 'Скільки монет?', 'bug', 'generator'),
                    $m(102, '1.2', 'Нуль', 'check', 'generator'),
                    $m(103, '1.3', 'Забагато', 'limit', 'generator'),
                    $m(104, '1.4', 'Мінус', 'input', 'generator'),
                    $m(105, '1.5', 'Остання монета', 'boundary', 'mixed'),
                ]],
            ['id' => 2, 'icon' => 'post', 'title' => 'Пошта', 'intro' => 'На пошті заповнюють бланки: імʼя, адресу, телефон. Бланк має помічати, коли щось не так.',
                'missions' => [
                    $m(201, '2.1', 'Порожнє поле', 'required', 'generator'),
                    $m(202, '2.2', 'Дивна адреса', 'valid', 'generator'),
                    $m(203, '2.3', 'Літери замість цифр', 'invalid', 'generator'),
                    $m(204, '2.4', 'Задовге імʼя', 'length', 'generator'),
                    $m(205, '2.5', 'Двічі натиснули', 'duplicate', 'pool'),
                ]],
            ['id' => 3, 'icon' => 'library', 'title' => 'Бібліотека', 'intro' => 'У бібліотеці все записано в таблиці: книжки, дати, читачі. Знайдіть, де таблиця збилася.',
                'missions' => [
                    $m(301, '3.1', 'Не та дата', 'expected', 'generator'),
                    $m(302, '3.2', 'Двійник', 'actual', 'generator'),
                    $m(303, '3.3', 'Порожня клітинка', 'missing', 'generator'),
                    $m(304, '3.4', 'Переплутані стовпці', 'mismatch', 'generator'),
                    $m(305, '3.5', 'Історія бібліотекаря', 'report', 'mixed'),
                ]],
        ]],
        // Глава 2 — документ «Багвіль: Глава 2 — пропозиція», затверджено власницею 2026-11-28.
        ['id' => 2, 'path' => 'Junior', 'title' => 'Розповісти про поломку', 'access' => 'free', 'status' => 'open', 'levels' => [
            ['id' => 4, 'icon' => 'townhall', 'title' => 'Ратуша', 'intro' => 'У Ратуші є скринька для записок про поломки. Майстри скаржаться: записки незрозумілі. Перепишіть їх так, щоб можна було лагодити.',
                'missions' => [
                    $m(401, '4.1', 'Розмитий заголовок', 'title', 'generator'),
                    $m(402, '4.2', 'Кроки по порядку', 'steps', 'generator'),
                    $m(403, '4.3', 'Факт, а не здогадка', 'result', 'generator'),
                    $m(404, '4.4', 'Одна поломка — один звіт', 'issue', 'generator'),
                    $m(405, '4.5', 'Звіт від початку до кінця', 'description', 'generator'),
                ]],
            ['id' => 5, 'icon' => 'station', 'title' => 'Вокзал', 'intro' => 'На вокзалі каси, табло й журнали. Поломки тут хитріші: бувають не завжди й не скрізь.',
                'missions' => [
                    $m(501, '5.1', 'Ще раз!', 'reproduce', 'generator'),
                    $m(502, '5.2', 'Де саме?', 'environment', 'generator'),
                    $m(503, '5.3', 'Доказ', 'screenshot', 'generator'),
                    $m(504, '5.4', 'Журнал каси', 'log', 'generator'),
                    $m(505, '5.5', 'Після оновлення', 'version', 'generator'),
                ]],
            ['id' => 6, 'icon' => 'dispatch', 'title' => 'Диспетчерська', 'intro' => 'У Диспетчерській вирішують, що робити зі звітами: що серйозне, що першим і чи справді все полагоджено.',
                'missions' => [
                    $m(601, '6.1', 'Наскільки серйозно?', 'severity', 'generator'),
                    $m(602, '6.2', 'Що першим?', 'priority', 'generator'),
                    $m(603, '6.3', 'Шлях звіту', 'status', 'generator'),
                    $m(604, '6.4', 'Перевір виправлення', 'retest', 'generator'),
                    $m(605, '6.5', 'Так задумано?', 'feature', 'generator'),
                ]],
        ]],
        // Глава 3 — документ «Багвіль: Глава 3 — пропозиція», затверджено власницею 2026-11-30.
        ['id' => 3, 'path' => 'Junior', 'title' => 'Ніби справжня робота', 'access' => 'free', 'status' => 'open', 'levels' => [
            ['id' => 7, 'icon' => 'bakery', 'title' => 'Пекарня', 'intro' => 'Пекарня приймає замовлення тортів за записаними правилами. Перевірте, чи вона їх дотримується, і складіть перевірки, які повторить будь-хто.',
                'missions' => [
                    $m(701, '7.1', 'Що обіцяли?', 'requirement', 'generator'),
                    $m(702, '7.2', 'Тест-кейс', 'case', 'generator'),
                    $m(703, '7.3', 'Хороші й погані дані', 'negative', 'generator'),
                    $m(704, '7.4', 'Сімʼї значень', 'class', 'generator'),
                    $m(705, '7.5', 'Чекліст пекаря', 'checklist', 'generator'),
                ]],
            ['id' => 8, 'icon' => 'fair', 'title' => 'Ярмарок', 'intro' => 'День відкриття ярмарку: у приладів нові версії, а часу мало. Вирішіть, що перевірити першим, проженіть перевірки й чесно розкажіть, що вийшло.',
                'missions' => [
                    $m(801, '8.1', 'Перший погляд', 'smoke', 'generator'),
                    $m(802, '8.2', 'Не зламали старе?', 'regression', 'generator'),
                    $m(803, '8.3', 'Прогін', 'run', 'generator'),
                    $m(804, '8.4', 'Вільний пошук', 'explore', 'generator'),
                    $m(805, '8.5', 'Звіт про прогін', 'summary', 'generator'),
                ]],
            ['id' => 9, 'icon' => 'tower', 'title' => 'Вежа', 'intro' => 'Місто запускає застосунок «Свято Багвіля»: розклад і квитки. Ви — тестувальник у команді від першої вимоги до рішення про випуск.',
                'missions' => [
                    $m(901, '9.1', 'Неясна вимога', 'criteria', 'generator'),
                    $m(902, '9.2', 'Що перевіряємо', 'scope', 'generator'),
                    $m(903, '9.3', 'Нічого не забули?', 'coverage', 'generator'),
                    $m(904, '9.4', 'Стоп-поломка', 'blocker', 'generator'),
                    $m(905, '9.5', 'Випускати?', 'release', 'generator'),
                ]],
        ]],
        // Глава 4 — документ «Багвіль: Глава 4 — пропозиція», затверджено власницею 2026-12-01. access = 'free': оплати немає
        // (MAIN_TASK §13 — Middle може стати платним пізніше; тоді зміна буде лише в перевірці доступу до глави).
        ['id' => 4, 'path' => 'Middle', 'title' => 'Планування перевірок', 'access' => 'free', 'status' => 'open', 'levels' => [
            ['id' => 10, 'icon' => 'port', 'title' => 'Порт', 'intro' => 'У порту пором, каса й розклад. Перш ніж щось натискати, вирішіть, як перевіряти: таблиця рішень, стани, пари, досвід і сценарій.',
                'missions' => [
                    $m(1001, '10.1', 'Знижки порту', 'decision table', 'generator'),
                    $m(1002, '10.2', 'Стани порома', 'state', 'generator'),
                    $m(1003, '10.3', 'Кожна пара — раз', 'pairwise', 'generator'),
                    $m(1004, '10.4', 'Де ламалося раніше', 'guess', 'generator'),
                    $m(1005, '10.5', 'Квиток на пором', 'use case', 'generator'),
                ]],
            ['id' => 11, 'icon' => 'observatory', 'title' => 'Обсерваторія', 'intro' => 'Обсерваторія запускає нічні екскурсії. Оцініть ризики й час, складіть план і вирішіть, коли перевірку закінчено.',
                'missions' => [
                    $m(1101, '11.1', 'Що ризикованіше', 'risk', 'generator'),
                    $m(1102, '11.2', 'Що буде, якщо зламається', 'impact', 'generator'),
                    $m(1103, '11.3', 'Скільки часу', 'estimate', 'generator'),
                    $m(1104, '11.4', 'План перевірки', 'test plan', 'generator'),
                    $m(1105, '11.5', 'Коли досить', 'exit criteria', 'generator'),
                ]],
            ['id' => 12, 'icon' => 'bridge', 'title' => 'Міст', 'intro' => 'Новий міст із датчиками й табло. Що перевіряють окремо, що разом, що приймає місто і що буває «не поломкою, але погано».',
                'missions' => [
                    $m(1201, '12.1', 'Окрема деталь', 'unit', 'generator'),
                    $m(1202, '12.2', 'Деталі разом', 'integration', 'generator'),
                    $m(1203, '12.3', 'Місто приймає', 'acceptance', 'generator'),
                    $m(1204, '12.4', 'Скільки витримує', 'performance', 'generator'),
                    $m(1205, '12.5', 'Незручно — теж погано', 'usability', 'generator'),
                ]],
        ]],
        // Глава 5 — документ «Багвіль: Глава 5 — пропозиція», затверджено власницею 2026-12-01 (усі відповіді за замовчуванням).
        // access = 'free', як Глава 4: оплати немає (MAIN_TASK §13).
        ['id' => 5, 'path' => 'Middle', 'title' => 'Помічники й інструменти', 'access' => 'free', 'status' => 'open', 'levels' => [
            ['id' => 13, 'icon' => 'telegraph', 'title' => 'Телеграф', 'intro' => 'Каса, табло й застосунок квитків пишуть одне одному через телеграф міста. Складайте запити, читайте відповіді й ловіть, де програми зрозуміли одна одну не так.',
                'missions' => [
                    $m(1301, '13.1', 'Лист до каси', 'request', 'generator'),
                    $m(1302, '13.2', 'Що відповіли', 'status code', 'generator'),
                    $m(1303, '13.3', 'Дивна відповідь', 'response', 'generator'),
                    $m(1304, '13.4', 'Без ключа', 'token', 'generator'),
                    $m(1305, '13.5', 'Заглушка', 'mock', 'generator'),
                ]],
            ['id' => 14, 'icon' => 'archive', 'title' => 'Архів', 'intro' => 'Усі дані міста лежать у великій базі. Шукайте записи, готуйте тестові дані, звіряйте екран із базою й перевірте переїзд архіву.',
                'missions' => [
                    $m(1401, '14.1', 'Знайти в архіві', 'query', 'generator'),
                    $m(1402, '14.2', 'Дані для перевірки', 'test data', 'generator'),
                    $m(1403, '14.3', 'Екран і база', 'database', 'generator'),
                    $m(1404, '14.4', 'Переїзд архіву', 'migration', 'generator'),
                    $m(1405, '14.5', 'Чужі телефони', 'privacy', 'generator'),
                ]],
            ['id' => 15, 'icon' => 'factory', 'title' => 'Фабрика', 'intro' => 'Роботи-перевіряльники щоночі проганяють автоматичні перевірки. Вирішіть, що доручити роботам, складіть автотест і ловіть перевірки, яким не можна вірити.',
                'missions' => [
                    $m(1501, '15.1', 'Що доручити роботові', 'automation', 'generator'),
                    $m(1502, '15.2', 'Сценарій робота', 'script', 'generator'),
                    $m(1503, '15.3', 'Перевірка, що нічого не перевіряє', 'assert', 'generator'),
                    $m(1504, '15.4', 'То так, то ні', 'flaky', 'generator'),
                    $m(1505, '15.5', 'Конвеєр', 'pipeline', 'generator'),
                ]],
        ]],
        ['id' => 6, 'path' => 'Senior', 'title' => 'Команда й ризики', 'access' => 'paid', 'status' => 'soon', 'levels' => []],
        ['id' => 7, 'path' => 'Senior', 'title' => 'Якість усього продукту', 'access' => 'paid', 'status' => 'soon', 'levels' => []],
    ];
    // Назви й описи з бази (міграція № 41, bv_world_texts); без таблиці чи рядка — тексти вище.
    $txt = bv_world_texts();
    $sub = [1 => 'числа й межі', 2 => 'форми й поля', 3 => 'таблиці й дані', 4 => 'з чого складається звіт', 5 => 'повторити й довести',
        6 => 'що далі зі звітом', 7 => 'вимоги й перевірки', 8 => 'прогін перевірок', 9 => 'мініпроєкт',
        10 => 'техніки перевірок', 11 => 'ризики й план', 12 => 'рівні й види перевірок',
        13 => 'запити між програмами', 14 => 'дані й база', 15 => 'автоматизація'];
    foreach ($world as &$ch) {
        foreach ($ch['levels'] as &$lv) {
            $t = $txt['level'][$lv['id']] ?? null;
            $lv['subtitle'] = $t['subtitle'] ?? ($sub[$lv['id']] ?? '');
            if ($t !== null) {
                $lv['title'] = $t['title'];
                $lv['intro'] = $t['intro'] ?? $lv['intro'];
            }
            foreach ($lv['missions'] as &$ms) {
                if (isset($txt['mission'][$ms['id']])) {
                    $ms['title'] = $txt['mission'][$ms['id']]['title'];
                }
            }
            unset($ms);
        }
        unset($lv);
    }
    unset($ch);

    return $world;
}

/**
 * Тексти світу з bv_world_texts: ['level' => [id => рядок], 'mission' => [id => рядок]]. Викликати з $pdo раз на запит
 * (bv_load_missions) — далі повертає збережене. Без таблиці — порожньо (запасні тексти з коду).
 */
function bv_world_texts(?PDO $pdo = null, string $lang = 'uk'): array
{
    static $texts = ['level' => [], 'mission' => []];
    if ($pdo !== null) {
        $texts = ['level' => [], 'mission' => []];
        try {
            $st = $pdo->prepare("SELECT text_kind, ref_id, title, subtitle, intro FROM bv_world_texts WHERE lang = :l AND status = 'active'");
            $st->execute([':l' => bv_lang($lang)]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                if (isset($texts[$r['text_kind']]) && trim((string) $r['title']) !== '') {
                    $texts[$r['text_kind']][(int) $r['ref_id']] = $r;
                }
            }
        } catch (Throwable) {
            // таблиці ще немає (міграція № 41) — тексти з коду
        }
        bv_world(true);
    }

    return $texts;
}

/**
 * Хід гравця Главою 1 (Етап 0): місії відкриваються по черзі. По зірках гравця ($stars: mission_id => зірки) повертає
 * missions: id => 'done' | 'next' | 'locked' | 'soon' (без контенту), levels: id => ['open', 'done', 'total'],
 * next: id наступної місії або null (усе пройдено). Пройдена місія лишається відкритою для повтору; наступна — перша
 * непройдена грабельна за порядком; рівень відкритий, якщо в ньому є пройдена або наступна місія (перший — завжди).
 */
function bv_world_progress(array $stars): array
{
    $out = ['missions' => [], 'levels' => [], 'next' => null];
    $first = true;   // завжди відкритий лише перший рівень світу; рівні наступних глав — по черзі, як і місії
    foreach (bv_world() as $ch) {
        if ($ch['status'] !== 'open') {
            continue;
        }
        foreach ($ch['levels'] as $lv) {
            $open = $first;
            $first = false;
            $done = 0;
            $total = 0;
            foreach ($lv['missions'] as $ms) {
                $id = (int) $ms['id'];
                if (!bv_world_playable($id)) {
                    $out['missions'][$id] = 'soon';
                    continue;
                }
                $total++;
                if (($stars[$id] ?? 0) > 0) {
                    $out['missions'][$id] = 'done';
                    $done++;
                    $open = true;
                } elseif ($out['next'] === null) {
                    $out['missions'][$id] = 'next';
                    $out['next'] = $id;
                    $open = true;
                } else {
                    $out['missions'][$id] = 'locked';
                }
            }
            $out['levels'][(int) $lv['id']] = ['open' => $open, 'done' => $done, 'total' => $total];
        }
    }

    return $out;
}

/** Чи відкрита місія світу гравцеві (пройдена або наступна). Місії поза світом (Поломка дня, демо) — завжди так. */
function bv_world_mission_open(PDO $pdo, ?int $userId, int $missionId): bool
{
    if (!isset(bv_world_missions()[$missionId])) {
        return true;
    }
    $state = bv_world_progress(bv_stars_by_mission($pdo, $userId))['missions'][$missionId] ?? 'locked';

    return $state === 'done' || $state === 'next';
}

/** Чи відкритий гравцеві рівень (будинок) Глави 1. */
function bv_world_level_open(PDO $pdo, ?int $userId, int $levelId): bool
{
    return (bv_world_progress(bv_stars_by_mission($pdo, $userId))['levels'][$levelId]['open'] ?? false) === true;
}

/** Плоский список місій світу з рівнем і главою: id => місія + ['level' => …, 'chapter' => …]. */
function bv_world_missions(): array
{
    $out = [];
    foreach (bv_world() as $ch) {
        foreach ($ch['levels'] as $lv) {
            foreach ($lv['missions'] as $ms) {
                $out[$ms['id']] = $ms + ['level' => $lv['id'], 'level_title' => $lv['title'], 'chapter' => $ch['id']];
            }
        }
    }

    return $out;
}

/** Скільки активних варіантів пулу треба, щоб місія з пулом (pool / mixed) грались (план, розділ 3). */
const BV_POOL_MIN_ACTIVE = 6;

/**
 * Реєструє місії світу, в які можна грати: generator — є генератор; pool — ≥ 6 активних варіантів; mixed — є генератор
 * і ≥ 6 активних варіантів (без $pdo пули не перевіряються).
 */
function bv_register_world_missions(?PDO $pdo = null): void
{
    $gens = bv_generators();
    $active = [];
    if ($pdo !== null) {
        try {
            $active = array_map('intval', $pdo->query("SELECT mission_id, COUNT(*) FROM bv_mission_variants WHERE status = 'active'
                                                       GROUP BY mission_id")->fetchAll(PDO::FETCH_KEY_PAIR) ?: []);
        } catch (Throwable) {
            $active = [];
        }
    }
    foreach (bv_world_missions() as $ms) {
        $hasGen = $ms['generator'] !== null && isset($gens[$ms['generator']]);
        $hasPool = ($active[$ms['id']] ?? 0) >= BV_POOL_MIN_ACTIVE;
        $mode = $ms['mode'];
        $sceneGen = $ms['scene_gen'] !== null && isset(bv_scene_generators()[$ms['scene_gen']]) ? $ms['scene_gen'] : null;
        if ($sceneGen !== null) {   // місія-сцена грабельна за генератором сцени; режим варіантів лишається для іспитів
            bv_register_mission(['id' => $ms['id'], 'variant_mode' => $mode, 'generator_key' => $hasGen ? $ms['generator'] : null,
                'generator_json' => $ms['generator_json'], 'skill' => $ms['word'], 'scene' => $ms['scene'], 'scene_gen' => $sceneGen]);
            continue;
        }
        if ($mode === 'generator' && !$hasGen) {
            continue;
        }
        if ($mode !== 'generator' && !($mode === 'pool' && $hasPool) && !($mode === 'mixed' && $hasGen && $hasPool)) {
            continue;
        }
        bv_register_mission(['id' => $ms['id'], 'variant_mode' => $mode, 'generator_key' => $hasGen ? $ms['generator'] : null,
            'generator_json' => $ms['generator_json'], 'skill' => $ms['word']]);
    }
}

/** Чи можна вже грати місію (зареєстрована з генератором чи пулом). */
function bv_world_playable(int $missionId): bool
{
    return bv_mission($missionId) !== null;
}

/** Наступна місія світу, в яку можна грати, після $missionId (або null). */
function bv_world_next_playable(int $missionId): ?int
{
    $ids = array_keys(bv_world_missions());
    $pos = array_search($missionId, $ids, true);
    if ($pos === false) {
        return null;
    }
    foreach (array_slice($ids, $pos + 1) as $id) {
        if (bv_world_playable((int) $id)) {
            return (int) $id;
        }
    }

    return null;
}

/** Картка чарівного слова для браузера: ['word', 'say', 'meaning'] або null. */
function bv_word_card(string $word): ?array
{
    $w = BV_WORDS[$word] ?? null;

    return $w === null ? null : ['word' => $word, 'say' => $w[0], 'meaning' => $w[1]];
}

/**
 * Чи показувати сторінки гри цьому відвідувачу: 'bugville_public' => true (на хостингу — після кроку «Контент»)
 * або адміністратор (перевірка на живому сайті до відкриття). $user — рядок users або null.
 */
function bv_pages_visible(?array $user): bool
{
    return bv_cfg('bugville_public') === true || (($user['role'] ?? '') === 'admin');
}
