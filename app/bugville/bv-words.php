<?php

declare(strict_types=1);

/**
 * Багвіль — Книга чарівних слів (MAIN_TASK, розділи 3 і 6; міграція № 37). Лише для акаунтів із підтвердженим віком.
 *
 * Слово відкривається, коли пройдено його місію (є зірки). Вправа: «Що означає …?» — 4 варіанти значення; одноразові
 * id варіантів і правильний — лише в сесії ($_SESSION['bv_word_quiz']), браузер правильного не бачить. Правильна
 * відповідь → «вивчено» (bv_user_words, один раз) і перевірка значків «Слова-початківець», «Усі слова рівня».
 * Тексти — bv_words (CRM / сид), запасні — bv_words_content().
 */

require_once __DIR__ . '/bv-progress.php';

/** Приклади речень до слів Етапу 1 (англійською + переклад). Вимова й значення — BV_WORDS. */
const BV_WORD_EXAMPLES = [
    'bug'       => ['We found a bug in the vending machine.', 'Ми знайшли поломку в торговому автоматі.'],
    'check'     => ['Please check the change.', 'Будь ласка, перевір решту.'],
    'limit'     => ['The limit is five chocolates.', 'Межа — пʼять шоколадок.'],
    'input'     => ['The input must be a number.', 'Введене має бути числом.'],
    'boundary'  => ['Bugs like to hide at the boundary.', 'Поломки люблять ховатися на межі.'],
    'required'  => ['This field is required.', 'Це поле обовʼязкове.'],
    'valid'     => ['Is this email address valid?', 'Ця адреса пошти правильна?'],
    'invalid'   => ['The phone number is invalid.', 'Номер телефону неправильний.'],
    'length'    => ['The length of the name is 28.', 'Довжина імені — 28.'],
    'duplicate' => ['This row is a duplicate.', 'Цей рядок — дубль.'],
    'expected'  => ['Expected: twelve books.', 'Очікувано: дванадцять книжок.'],
    'actual'    => ['Actual: eleven books.', 'Фактично: одинадцять книжок.'],
    'missing'   => ["The reader's name is missing.", 'Імені читача бракує.'],
    'mismatch'  => ['There is a mismatch in the columns.', 'У стовпцях невідповідність.'],
    'report'    => ['Write a short bug report.', 'Напиши короткий звіт про поломку.'],
    // Глава 2 «Розповісти про поломку»
    'title'       => ['The title says what is broken.', 'Заголовок каже, що зламалося.'],
    'steps'       => ['Write the steps one by one.', 'Запиши кроки по черзі.'],
    'result'      => ['The result was three coins.', 'Результат — три монети.'],
    'issue'       => ['One issue, one report.', 'Одна поломка — один звіт.'],
    'description' => ['The description has all the steps.', 'В описі є всі кроки.'],
    'reproduce'   => ['Can you reproduce the bug?', 'Ти можеш повторити поломку?'],
    'environment' => ['The bug happens only in this environment.', 'Поломка буває лише в цьому середовищі.'],
    'screenshot'  => ['Add a screenshot to the report.', 'Додай знімок екрана до звіту.'],
    'log'         => ['The log shows two tickets.', 'Журнал показує два квитки.'],
    'version'     => ['The bug appeared in version 2.0.', 'Поломка зʼявилася у версії 2.0.'],
    'severity'    => ['The severity of this bug is high.', 'Серйозність цієї поломки висока.'],
    'priority'    => ['Fix the top priority first.', 'Спершу виправ найважливіше.'],
    'status'      => ['The status is «Fixed».', 'Стан — «Виправлено».'],
    'retest'      => ['Please retest the fix.', 'Будь ласка, перевір виправлення ще раз.'],
    'feature'     => ['It is not a bug, it is a feature.', 'Це не поломка, так задумано.'],
    // Глава 3 «Ніби справжня робота»
    'requirement' => ['Check the order against the requirement.', 'Перевір замовлення за вимогою.'],
    'case'        => ['Anyone can repeat this test case.', 'Цей тест-кейс повторить будь-хто.'],
    'negative'    => ['A negative test uses bad data.', 'Негативна перевірка бере погані дані.'],
    'class'       => ['One value from each class is enough.', 'Досить одного значення з кожної сімʼї.'],
    'checklist'   => ['Tick every item on the checklist.', 'Познач кожен пункт чекліста.'],
    'smoke'       => ['Start with a quick smoke test.', 'Почни зі швидкої першої перевірки.'],
    'regression'  => ['Run a regression test after the change.', 'Після зміни перевір, чи не зламалося старе.'],
    'run'         => ['The test run took ten minutes.', 'Прогін тривав десять хвилин.'],
    'explore'     => ['Explore the app and look for bugs.', 'Досліди застосунок і пошукай поломки.'],
    'summary'     => ['The summary says three tests failed.', 'Підсумок каже: три перевірки не пройшли.'],
    'criteria'    => ['The criteria tell us when it is done.', 'Критерії кажуть, коли готово.'],
    'scope'       => ['Payments are out of scope today.', 'Оплата сьогодні поза межами перевірки.'],
    'coverage'    => ['Every requirement has coverage.', 'Кожну вимогу перевірено.'],
    'blocker'     => ['This bug is a blocker.', 'Ця поломка зупиняє випуск.'],
    'release'     => ['The release is on Friday.', 'Випуск — у пʼятницю.'],
    // Глава 4 «Планування перевірок»
    'decision table' => ['The decision table shows every combination.', 'Таблиця рішень показує кожне поєднання.'],
    'state'          => ['The ferry is in the boarding state.', 'Пором у стані «Посадка».'],
    'pairwise'       => ['Pairwise testing needs fewer rows.', 'Перевірці парами треба менше рядків.'],
    'guess'          => ['I guess the bug is in the payment again.', 'Здогадуюся, поломка знову в оплаті.'],
    'use case'       => ['The use case has a main path and an alternative path.', 'У сценарії є основний і запасний шлях.'],
    'risk'           => ['Payment is the biggest risk.', 'Оплата — найбільший ризик.'],
    'impact'         => ['The impact of this bug is huge.', 'Шкода від цієї поломки величезна.'],
    'estimate'       => ['My estimate is two hours.', 'За моєю оцінкою — дві години.'],
    'test plan'      => ['The test plan is ready.', 'План перевірки готовий.'],
    'exit criteria'  => ['We met the exit criteria.', 'Умови завершення виконано.'],
    'unit'           => ['Each unit is tested alone.', 'Кожну деталь перевіряють окремо.'],
    'integration'    => ['Integration tests check parts together.', 'Перевірки взаємодії дивляться на деталі разом.'],
    'acceptance'     => ['The city signed the acceptance.', 'Місто підписало приймання.'],
    'performance'    => ['Performance drops when the bridge is full.', 'Коли на мосту людно, швидкодія падає.'],
    'usability'      => ['Usability matters too.', 'Зручність теж важлива.'],
    // Глава 5 «Помічники й інструменти»
    'request'        => ['The app sends a request to the ticket office.', 'Застосунок надсилає запит до каси.'],
    'status code'    => ['The status code is 404.', 'Код відповіді — 404.'],
    'response'       => ['Read every field of the response.', 'Прочитайте кожне поле відповіді.'],
    'token'          => ['Send the request without a token.', 'Надішліть запит без ключа доступу.'],
    'mock'           => ['The mock answers like the real payment service.', 'Заглушка відповідає, як справжня платіжка.'],
    'query'          => ['The query finds all late books.', 'Запит знаходить усі прострочені книжки.'],
    'test data'      => ['We need test data for every case.', 'Нам потрібні тестові дані для кожного випадку.'],
    'database'       => ['The screen must match the database.', 'Екран має збігатися з базою даних.'],
    'migration'      => ['After the migration some rows are missing.', 'Після переїзду бракує кількох рядків.'],
    'privacy'        => ['Privacy means no real phone numbers in tests.', 'Захист даних — жодних справжніх телефонів у перевірках.'],
    'automation'     => ['Automation runs every night.', 'Автоматичні перевірки йдуть щоночі.'],
    'script'         => ['The script opens the page and clicks the button.', 'Сценарій відкриває сторінку й натискає кнопку.'],
    'assert'         => ['This assert checks nothing.', 'Ця перевірка нічого не перевіряє.'],
    'flaky'          => ['The flaky test fails every other night.', 'Нестабільний тест падає через ніч.'],
    'pipeline'       => ['The pipeline stopped at the tests.', 'Конвеєр зупинився на перевірках.'],
];

/** Слова Етапу 1 для сиду й запасного показу. @return list<array> */
function bv_words_content(): array
{
    $out = [];
    $i = 0;
    foreach (bv_world_missions() as $ms) {
        $w = $ms['word'];
        $out[] = ['key' => $w, 'say' => BV_WORDS[$w][0], 'meaning' => BV_WORDS[$w][1], 'example_en' => BV_WORD_EXAMPLES[$w][0],
            'example_tr' => BV_WORD_EXAMPLES[$w][1], 'mission_id' => (int) $ms['id'], 'sort' => ++$i * 10];
    }

    return $out;
}

/** Активні слова (з БД; без таблиці чи рядків — запасні). @return array<string, array> word_key => слово */
function bv_words_all(PDO $pdo, string $lang = 'uk'): array
{
    $rows = [];
    try {
        $st = $pdo->prepare("SELECT word_key AS `key`, say, meaning, example_en, example_tr, mission_id, sort FROM bv_words
                             WHERE lang = :l AND status = 'active' ORDER BY sort, word_key");
        $st->execute([':l' => bv_lang($lang)]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable) {
        $rows = [];
    }
    if ($rows === []) {
        $rows = bv_words_content();
    } else {
        // Слова нової глави, яких у БД ще немає зовсім (сид не застосовано), — з коду. Вимкнені в CRM (є в БД, не active) не повертаються.
        try {
            $st = $pdo->prepare('SELECT DISTINCT word_key FROM bv_words WHERE lang = :l');
            $st->execute([':l' => bv_lang($lang)]);
            $known = array_flip(array_map('strval', $st->fetchAll(PDO::FETCH_COLUMN) ?: []));
            foreach (bv_words_content() as $w) {
                if (!isset($known[$w['key']])) {
                    $rows[] = $w;
                }
            }
        } catch (Throwable) {
            // лишаємо слова з БД
        }
    }
    $out = [];
    foreach ($rows as $r) {
        $out[(string) $r['key']] = ['key' => (string) $r['key'], 'say' => (string) $r['say'], 'meaning' => (string) $r['meaning'],
            'example_en' => (string) $r['example_en'], 'example_tr' => (string) $r['example_tr'], 'mission_id' => (int) $r['mission_id']];
    }

    return $out;
}

/** Вивчені слова акаунта. @return array<string,string> word_key => learned_at */
function bv_words_learned(PDO $pdo, int $userId): array
{
    $st = $pdo->prepare('SELECT word_key, learned_at FROM bv_user_words WHERE user_id = :u');
    $st->execute([':u' => $userId]);

    return $st->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
}

/** Книга для акаунта: слова зі станом locked / open / learned. @return list<array> */
function bv_words_book(PDO $pdo, int $userId): array
{
    $stars = bv_stars_by_mission($pdo, $userId);
    $learned = bv_words_learned($pdo, $userId);
    $missions = bv_world_missions();
    $out = [];
    foreach (bv_words_all($pdo) as $w) {
        $state = isset($learned[$w['key']]) ? 'learned' : (($stars[$w['mission_id']] ?? 0) > 0 ? 'open' : 'locked');
        $ms = $missions[$w['mission_id']] ?? null;
        $out[] = $w + ['state' => $state, 'mission_n' => $ms['n'] ?? '', 'mission_title' => $ms['title'] ?? ''];
    }

    return $out;
}

/**
 * Книга для гостя (або акаунта без підтвердженого віку): відкриті слова — з місій, пройдених у цьому сеансі
 * ($_SESSION['bv_guest']['best']); лише перегляд, без вправ і «вивчено» (MAIN_TASK, розділ 6: прогрес — для акаунтів).
 * @return list<array>
 */
function bv_words_book_guest(PDO $pdo): array
{
    $best = (array) ($_SESSION['bv_guest']['best'] ?? []);
    $missions = bv_world_missions();
    $out = [];
    foreach (bv_words_all($pdo) as $w) {
        $ms = $missions[$w['mission_id']] ?? null;
        $out[] = $w + ['state' => ((int) ($best[$w['mission_id']] ?? 0)) > 0 ? 'open' : 'locked', 'mission_n' => $ms['n'] ?? '',
            'mission_title' => $ms['title'] ?? ''];
    }

    return $out;
}

/**
 * Вправа до відкритого слова: 4 варіанти значення з одноразовими id; правильний — у сесії.
 * @return array{ok:bool, error?:string, word?:string, question?:string, options?:list<array{id:string,text:string}>}
 */
function bv_word_quiz(PDO $pdo, int $userId, string $word): array
{
    $book = array_column(bv_words_book($pdo, $userId), null, 'key');
    $w = $book[$word] ?? null;
    if ($w === null) {
        return ['ok' => false, 'error' => 'not_found'];
    }
    if ($w['state'] === 'locked') {
        return ['ok' => false, 'error' => 'locked'];
    }
    $others = array_values(array_filter(array_column($book, 'meaning'), static fn($m) => $m !== $w['meaning']));
    shuffle($others);
    $texts = array_merge([$w['meaning']], array_slice($others, 0, 3));
    shuffle($texts);
    $options = [];
    $correct = '';
    foreach ($texts as $t) {
        $id = 'w' . bin2hex(random_bytes(3));
        $options[] = ['id' => $id, 'text' => $t];
        if ($t === $w['meaning']) {
            $correct = $id;
        }
    }
    $_SESSION['bv_word_quiz'][$word] = ['correct' => $correct, 'ids' => array_column($options, 'id')];

    return ['ok' => true, 'word' => $word, 'question' => 'Що означає «' . $word . '»?', 'options' => $options];
}

/**
 * Відповідь на вправу (одноразова: після перевірки треба нову вправу). Правильна → «вивчено» + значки.
 * @return array{ok:bool, error?:string, correct?:bool, meaning?:string, learned?:bool, new_badges?:list<array>, learned_count?:int}
 */
function bv_word_check(PDO $pdo, int $userId, string $word, string $option): array
{
    $quiz = $_SESSION['bv_word_quiz'][$word] ?? null;
    if (!is_array($quiz) || !in_array($option, (array) $quiz['ids'], true)) {
        return ['ok' => false, 'error' => 'no_quiz'];
    }
    unset($_SESSION['bv_word_quiz'][$word]);
    $w = bv_words_all($pdo)[$word] ?? null;
    if ($w === null) {
        return ['ok' => false, 'error' => 'not_found'];
    }
    $ok = hash_equals((string) $quiz['correct'], $option);
    $new = [];
    if ($ok) {
        $pdo->prepare('INSERT IGNORE INTO bv_user_words (user_id, word_key, learned_at) VALUES (:u, :w, :t)')
            ->execute([':u' => $userId, ':w' => $word, ':t' => bv_now()]);
        $new = bv_badges_check($pdo, $userId);
    }

    return ['ok' => true, 'correct' => $ok, 'meaning' => $w['meaning'], 'learned' => $ok, 'new_badges' => $new,
        'learned_count' => count(bv_words_learned($pdo, $userId))];
}
