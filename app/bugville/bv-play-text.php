<?php

declare(strict_types=1);

/**
 * Багвіль — «Апарати»: мова, гроші, глосарій англійських термінів і рядки інтерфейсу (обидві мови написано вручну,
 * без машинного перекладу; корінь сторінки має translate="no", тож bugville-i18n.js його не чіпає).
 * Правило проєкту: в українських текстах — «АІ», не «ШІ».
 */

const BVP_LANGS = ['uk', 'en'];

/**
 * Мова «Апаратів»: uk або en (тексти апаратів генеруються лише цими двома мовами). Будь-яка інша мова сайту
 * (de, fr, pl…) — англійська: так гравець не бачить української посеред перекладеного сайту.
 */
function bvp_lang(?string $lang): string
{
    if ($lang === null || $lang === '') {
        return 'uk';
    }

    return in_array($lang, BVP_LANGS, true) ? $lang : 'en';
}

function bvp_t(string $lang, string $uk, string $en): string
{
    return $lang === 'en' ? $en : $uk;
}

/** {uk, en} → рядок мовою $lang. */
function bvp_pick_lang(array $pair, string $lang): string
{
    return (string) ($pair[$lang] ?? $pair['uk'] ?? reset($pair) ?? '');
}

function bvp_lcfirst(string $s): string
{
    return $s === '' ? '' : mb_strtolower(mb_substr($s, 0, 1)) . mb_substr($s, 1);
}

/** Гроші: uk «3 450 грн», «47,30 грн»; en «UAH 3,450», «UAH 47.30». $cents — сума в копійках. */
function bvp_money(string $lang, int $cents, ?bool $decimals = null): string
{
    $dec = $decimals ?? ($cents % 100 !== 0);
    $n = $lang === 'en' ? number_format($cents / 100, $dec ? 2 : 0, '.', ',') : number_format($cents / 100, $dec ? 2 : 0, ',', "\u{00A0}");

    return $lang === 'en' ? 'UAH ' . $n : $n . "\u{00A0}грн";
}

/** Гроші в цілих гривнях. */
function bvp_uah(string $lang, int $uah): string
{
    return bvp_money($lang, $uah * 100, false);
}

/**
 * Глосарій: ключ → [англійський термін, переклад, пояснення uk, пояснення en]. Вводиться поступово: термін показується
 * в розборі відповіді, а в підсумку — «що нового ти дізнався(лася)».
 */
const BVP_TERMS = [
    'bug'            => ['Bug', 'помилка, поломка', 'Програма чи апарат робить не так, як мають.', 'The program or machine does not do what it should.'],
    'expected'       => ['Expected result', 'очікуваний результат', 'Як має бути за правилами.', 'What should happen according to the rules.'],
    'actual'         => ['Actual result', 'фактичний результат', 'Що сталося насправді.', 'What really happened.'],
    'false_positive' => ['False positive', 'хибна тривога', 'Сказали «поломка», а все працює правильно.', 'You said “bug”, but everything works correctly.'],
    'missed'         => ['Missed bug', 'пропущена поломка', 'Поломка була, але її не помітили.', 'There was a bug, but nobody noticed it.'],
    'calc'           => ['Calculation error', 'помилка обчислення', 'Апарат неправильно порахував число: суму, решту, баланс.', 'The machine calculated a number wrong: a total, change, a balance.'],
    'stale'          => ['Stale value', 'застаріле значення', 'Число чи напис не оновилися після дії.', 'A number or a label did not update after an action.'],
    'typo'           => ['Typo', 'друкарська помилка', 'Помилка в слові на екрані чи в чеку.', 'A spelling mistake on the screen or on a receipt.'],
    'l10n'           => ['Localization bug', 'помилка перекладу', 'Текст не тією мовою або шаблон без підставленого значення.', 'Text in the wrong language, or a template with no value filled in.'],
    'rounding'       => ['Rounding error', 'помилка округлення', 'Число округлили не за правилом.', 'A number was rounded against the rule.'],
    'freeze'         => ['Freeze / hang', 'зависання', 'Апарат застряг на одному екрані й далі не йде.', 'The machine got stuck on one screen and does not move on.'],
    'state'          => ['State', 'стан', 'Апарат опинився не в тому стані або не в тому порядку.', 'The machine is in the wrong state, or states come in the wrong order.'],
    'no_response'    => ['Unresponsive button', 'кнопка не реагує', 'Натиснули — і нічого не змінилося.', 'You pressed it, and nothing changed.'],
    'mismatch'       => ['Mismatch', 'невідповідність', 'Отримали не те, що обрали чи ввели.', 'You got something other than what you chose or entered.'],
    'boundary'       => ['Boundary', 'межа', 'Обмеження (ліміт, найбільше чи найменше значення) не спрацювало.', 'A limit (maximum or minimum) was not enforced.'],
    'security'       => ['Security bug', 'поломка безпеки', 'Секретне (PIN, пароль) видно стороннім.', 'Something secret (a PIN, a password) is visible to others.'],
    'validation'     => ['Validation', 'перевірка введення', 'Поле має приймати правильне й зупиняти неправильне.', 'A field must accept valid input and stop invalid input.'],
    'step'           => ['Test step', 'крок перевірки', 'Одна дія і те, що після неї видно.', 'One action and what you see after it.'],
];

/** Картка терміна мовою $lang. */
function bvp_term(string $key, string $lang): ?array
{
    $t = BVP_TERMS[$key] ?? null;
    if ($t === null) {
        return null;
    }

    return ['key' => $key, 'en' => $t[0], 'tr' => $lang === 'en' ? '' : $t[1], 'about' => $lang === 'en' ? $t[3] : $t[2]];
}

function bvp_kind_label(string $kind, string $lang): string
{
    $k = BVP_KINDS[$kind] ?? null;

    return $k === null ? $kind : ($lang === 'en' ? $k[1] : $k[0]);
}

function bvp_tier_label(string $tier, string $lang): string
{
    return ucfirst($tier) . ($lang === 'en' ? '' : ['junior' => ' · початківець', 'middle' => ' · досвідчений', 'senior' => ' · майстер'][$tier] ?? '');
}

/** Рядки інтерфейсу сторінки (JS бере зі сторінки обидві мови й перемикається на місці). @return array{uk: array, en: array} */
function bvp_ui_strings(): array
{
    $pairs = [
        'campaign' => ['Кампанія', 'Campaign'],
        'free' => ['Вільна гра', 'Free play'],
        'marathon' => ['Марафон', 'Marathon'],
        'me' => ['Мій прогрес', 'My progress'],
        'rating' => ['Рейтинг', 'Leaderboard'],
        'story' => ['Історія міста', 'City story'],
        'campaign_about' => ['18 апаратів по черзі: від кавового автомата до форми на сайті. Наступний відкривається після першого проходження.',
            '18 machines in a row: from a coffee machine to a website form. The next one opens after your first pass.'],
        'free_about' => ['Обирай апарат і складність — і шукай поломки скільки хочеш. Щоразу інші числа й інші поломки.',
            'Pick a machine and a level — and hunt for bugs as long as you like. New numbers and new bugs every time.'],
        'marathon_about' => ['Апарат за апаратом без зупинки. Серія правильних відповідей множить очки. Три помилки — кінець серії.',
            'Machine after machine, non-stop. A streak of right answers multiplies points. Three mistakes end the run.'],
        'me_about' => ['Бали, звання, найкраща серія і пройдені рівні.', 'Points, rank, best streak and completed levels.'],
        'play' => ['Грати', 'Play'],
        'replay' => ['Повторити (новий варіант)', 'Replay (new variant)'],
        'continue' => ['Продовжити', 'Continue'],
        'locked' => ['Закрито', 'Locked'],
        'unlocked' => ['Відкрито', 'Open'],
        'completed' => ['Пройдено', 'Completed'],
        'passes' => ['Пройдено разів', 'Times passed'],
        'best' => ['Найкраще', 'Best'],
        'opens_after' => ['Відкриється після рівня', 'Opens after level'],
        'level' => ['Рівень', 'Level'],
        'machine' => ['Апарат', 'Machine'],
        'random' => ['Випадковий', 'Random'],
        'difficulty' => ['Складність', 'Difficulty'],
        'tier_locked' => ['відкриється в кампанії', 'opens in the campaign'],
        'start' => ['Почати', 'Start'],
        'rules' => ['Як має працювати', 'How it should work'],
        'step' => ['Крок', 'Step'],
        'of' => ['з', 'of'],
        'all_ok' => ['✔ Усе правильно', '✔ All correct'],
        'is_bug' => ['🐞 Тут поломка', '🐞 There is a bug'],
        'pick_el' => ['Де саме поломка? Торкнись частини апарата.', 'Where exactly is the bug? Tap a part of the machine.'],
        'pick_kind' => ['Який це вид поломки?', 'What kind of bug is it?'],
        'confirm' => ['Відповісти', 'Answer'],
        'cancel' => ['Скасувати', 'Cancel'],
        'next' => ['Далі', 'Next'],
        'to_result' => ['До підсумку', 'See results'],
        'right' => ['✔ Правильно', '✔ Correct'],
        'wrong' => ['✘ Неправильно', '✘ Wrong'],
        'expected' => ['Очікувано', 'Expected'],
        'actual' => ['Фактично', 'Actual'],
        'where' => ['Де', 'Where'],
        'kind' => ['Вид', 'Type'],
        'term' => ['Нове слово', 'New word'],
        'result' => ['Підсумок спроби', 'Run results'],
        'found' => ['Знайдено поломок', 'Bugs found'],
        'false' => ['Хибних тривог', 'False alarms'],
        'missed_n' => ['Пропущено', 'Missed'],
        'time' => ['Час', 'Time'],
        'points' => ['Очки', 'Points'],
        'xp' => ['Бали (XP)', 'Points (XP)'],
        'passed' => ['Випробування пройдено!', 'Challenge passed!'],
        'not_passed' => ['Цього разу не зараховано', 'Not counted this time'],
        'clean_run' => ['У цьому апараті поломок не було — і ти це помітив(ла).', 'This machine had no bugs — and you noticed it.'],
        'you_missed' => ['Ти пропустив(ла)', 'You missed'],
        'learned' => ['Що нового ти дізнався(лася)', 'What you learned'],
        'again' => ['Ще раз', 'Again'],
        'other_machine' => ['Інший апарат', 'Another machine'],
        'next_level' => ['Далі: наступний рівень', 'Next level'],
        'next_try' => ['Наступна спроба', 'Next try'],
        'to_map' => ['До карти рівнів', 'Level map'],
        'to_menu' => ['Меню', 'Menu'],
        'stop' => ['Завершити', 'Finish'],
        'lives' => ['Помилок до кінця', 'Mistakes left'],
        'streak' => ['Серія', 'Streak'],
        'mult' => ['Множник', 'Multiplier'],
        'best_streak' => ['Найкраща серія', 'Best streak'],
        'new_machine' => ['Новий апарат', 'New machine'],
        'repeat_coef' => ['Повторний прохід: бали ×', 'Repeat pass: points ×'],
        'bonus' => ['Бонус', 'Bonus'],
        'unrated' => ['Без балів', 'No points'],
        'unrated_fast' => ['спроба надто коротка', 'the run was too short'],
        'unrated_limit' => ['забагато спроб за годину', 'too many runs in an hour'],
        'guest_save' => ['Збережи бали: зареєструйся (16+)', 'Save your points: sign up (16+)'],
        'guest_note' => ['Ти граєш як гість: бали показано, але збережуться лише після реєстрації. Прогрес цього сеансу перейде в акаунт.',
            'You are playing as a guest: points are shown but saved only after you sign up. This session’s progress will move to your account.'],
        'would_earn' => ['Заробив(ла) б', 'Would earn'],
        'rank' => ['Звання', 'Rank'],
        'rank_up' => ['Нове звання', 'New rank'],
        'total_xp' => ['Усього балів', 'Total points'],
        'week_xp' => ['За цей тиждень', 'This week'],
        'runs' => ['Спроб', 'Runs'],
        'levels_done' => ['Рівнів пройдено', 'Levels completed'],
        'exam_offer' => ['Перевір себе: іспит', 'Test yourself: exam'],
        'exam_guest' => ['Іспити — після реєстрації.', 'Exams are available after signing up.'],
        'sound' => ['Звук', 'Sound'],
        'on' => ['увімк.', 'on'],
        'off' => ['вимк.', 'off'],
        'loading' => ['Завантаження…', 'Loading…'],
        'error' => ['Щось пішло не так. Спробуй ще раз.', 'Something went wrong. Please try again.'],
        'too_fast' => ['Не поспішай: роздивись апарат.', 'Slow down: look at the machine first.'],
        'rate' => ['Забагато дій. Зачекай хвилинку.', 'Too many actions. Wait a minute.'],
        'expired' => ['Спроба застаріла. Почни нову.', 'This run has expired. Start a new one.'],
        'locked_level' => ['Цей рівень ще закрито.', 'This level is still locked.'],
        'marathon_over' => ['Марафон завершено', 'Marathon over'],
        'record' => ['Новий рекорд!', 'New record!'],
        'answers' => ['Відповідей', 'Answers'],
        'how' => ['Як грати: виконуй крок, дивись на апарат і вирішуй — усе правильно чи тут поломка. Після кожної відповіді побачиш, чи вгадав(ла), і чому.',
            'How to play: do a step, look at the machine and decide — is everything correct, or is there a bug? After each answer you will see whether you were right, and why.'],
        'pass_rule' => ['Щоб пройти: знайти ≥ {pct}% поломок і не більше {fa} хибних тривог.', 'To pass: find ≥ {pct}% of bugs with no more than {fa} false alarms.'],
        'tier_junior' => ['Junior · початківець', 'Junior'],
        'tier_middle' => ['Middle · досвідчений', 'Middle'],
        'tier_senior' => ['Senior · майстер', 'Senior'],
        'tier_hint_junior' => ['Вирішуй: правильно чи поломка.', 'Decide: correct or a bug.'],
        'tier_hint_middle' => ['Ще й покажи, де саме поломка.', 'Also show where exactly the bug is.'],
        'tier_hint_senior' => ['Покажи, де поломка, і назви її вид.', 'Show where the bug is and name its type.'],
    ];
    $out = ['uk' => [], 'en' => []];
    foreach ($pairs as $k => [$uk, $en]) {
        $out['uk'][$k] = $uk;
        $out['en'][$k] = $en;
    }

    return $out;
}
