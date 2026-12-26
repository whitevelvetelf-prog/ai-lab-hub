<?php

declare(strict_types=1);

/** Апарат «Банкомат»: баланс, зняття готівки купюрами, новий баланс, ліміт за одну операцію, повернення картки. */

/** Купюри для суми (жадібно 500 / 200 / 100). @return list<int> */
function bvp_atm_notes(int $sum): array
{
    $out = [];
    foreach ([500, 200, 100] as $n) {
        while ($sum >= $n) {
            $out[] = $n;
            $sum -= $n;
        }
    }

    return $out;
}

function bvp_atm_notes_text(array $notes): string
{
    return implode(' + ', array_map('strval', $notes));
}

return [
    'id' => 'atm',
    'order' => 50,
    'tiers' => ['junior', 'middle', 'senior'],
    'title' => ['uk' => 'Банкомат', 'en' => 'Cash machine (ATM)'],
    'teaser' => ['uk' => 'Баланс, зняття, ліміти й повідомлення.', 'en' => 'Balance, withdrawal, limits and messages.'],
    'elements' => [
        'screen' => ['uk' => 'Екран', 'en' => 'Screen'],
        'balance' => ['uk' => 'Баланс', 'en' => 'Balance'],
        'cash' => ['uk' => 'Лоток для грошей', 'en' => 'Cash slot'],
        'card' => ['uk' => 'Картка', 'en' => 'Card'],
    ],
    'build' => function (BvRng $rng, string $tier, string $L): array {
        $limit = $rng->pick([3000, 5000, 10000]);
        $bal = 50 * $rng->int(60, 240);
        $w = 100 * $rng->int(4, min(29, intdiv(min($bal, $limit), 100) - 1));
        $over = $limit + 100 * $rng->int(5, 30);
        $after = $bal - $w;
        $u = static fn(int $n) => bvp_uah($L, $n);
        $notes = bvp_atm_notes($w);
        $in = bvp_t($L, 'У банкоматі', 'In the ATM');
        $spec = [bvp_t($L, 'На рахунку ' . $u($bal) . '. За одну операцію можна зняти не більше ' . $u($limit) . '.', 'The account holds ' . $u($bal) . '. One withdrawal can be at most ' . $u($limit) . '.'),
            bvp_t($L, 'Купюри: 500, 200 і 100 грн. Сума купюр має дорівнювати запиту.', 'Notes: 500, 200 and 100. The notes must add up to the request.'),
            bvp_t($L, 'Після зняття баланс зменшується рівно на зняту суму. Наприкінці банкомат повертає картку.', 'After a withdrawal the balance drops by exactly that amount. At the end the ATM returns the card.')];
        $steps = [
            ['id' => 'card', 'action' => bvp_t($L, 'Вставляєш картку і вводиш PIN', 'You insert the card and enter the PIN'),
                'els' => ['screen' => bvp_t($L, 'Оберіть дію', 'Choose an action'), 'balance' => '—', 'cash' => '—', 'card' => $in], 'art' => ['card' => 'in'],
                'ok' => bvp_t($L, 'Після PIN банкомат пропонує обрати дію — так і має бути.', 'After the PIN the ATM asks you to choose an action — just as it should.')],
            ['id' => 'balance', 'action' => bvp_t($L, 'Обираєш «Баланс»', 'You choose “Balance”'),
                'els' => ['screen' => bvp_t($L, 'Ваш баланс', 'Your balance'), 'balance' => $u($bal), 'cash' => '—', 'card' => $in], 'art' => ['card' => 'in'],
                'ok' => bvp_t($L, 'Баланс збігається з правилами: ' . $u($bal) . '.', 'The balance matches the rules: ' . $u($bal) . '.')],
            ['id' => 'withdraw', 'action' => bvp_t($L, 'Знімаєш ' . $u($w), 'You withdraw ' . $u($w)),
                'els' => ['screen' => bvp_t($L, 'Заберіть гроші', 'Take your cash'), 'balance' => '—', 'cash' => bvp_atm_notes_text($notes), 'card' => $in], 'art' => ['card' => 'in', 'cash' => true],
                'ok' => bvp_t($L, 'Купюри ' . bvp_atm_notes_text($notes) . ' разом дають ' . $u($w) . ' — стільки, скільки просили.', 'Notes ' . bvp_atm_notes_text($notes) . ' add up to ' . $u($w) . ' — exactly what was asked.')],
            ['id' => 'after', 'action' => bvp_t($L, 'Знову дивишся баланс', 'You check the balance again'),
                'els' => ['screen' => bvp_t($L, 'Ваш баланс', 'Your balance'), 'balance' => $u($after), 'cash' => '—', 'card' => $in], 'art' => ['card' => 'in'],
                'ok' => bvp_t($L, "Баланс {$bal} − {$w} = {$after} грн.", "Balance {$bal} − {$w} = {$after}.")],
            ['id' => 'over', 'action' => bvp_t($L, 'Пробуєш зняти ' . $u($over) . ' — більше за ліміт', 'You try to withdraw ' . $u($over) . ' — over the limit'),
                'els' => ['screen' => bvp_t($L, 'Перевищено ліміт: не більше ' . $u($limit) . ' за раз', 'Limit exceeded: at most ' . $u($limit) . ' at a time'), 'balance' => $u($after), 'cash' => '—', 'card' => $in], 'art' => ['card' => 'in', 'warn' => true],
                'ok' => bvp_t($L, 'Запит більший за ліміт, і банкомат зрозуміло пояснює, скільки можна.', 'The request is over the limit, and the ATM clearly explains how much is allowed.')],
            ['id' => 'end', 'action' => bvp_t($L, 'Натискаєш «Завершити»', 'You press “Finish”'),
                'els' => ['screen' => bvp_t($L, 'Заберіть картку', 'Take your card'), 'balance' => '—', 'cash' => '—', 'card' => bvp_t($L, 'Повернуто', 'Returned')], 'art' => ['card' => 'out'],
                'ok' => bvp_t($L, 'Банкомат повертає картку і просить її забрати.', 'The ATM returns the card and asks you to take it.')],
        ];

        return ['intro' => bvp_t($L, 'Банкомат на площі оновили. Зніми гроші, перевір баланс до й після, а потім спробуй попросити більше, ніж можна.',
            'The ATM on the square was updated. Withdraw money, check the balance before and after, then try to ask for more than allowed.'),
            'spec' => $spec, 'steps' => $steps, 'p' => compact('limit', 'bal', 'w', 'over', 'after', 'notes')];
    },
    'bugs' => [
        'notes_sum' => ['kind' => 'calc', 'steps' => ['withdraw'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $p = $sc['p'];
            $v = $rng->int(0, 2);
            $notes = $p['notes'];
            if ($v === 0 && count($notes) > 1) {
                array_pop($notes);
            } elseif ($v === 1) {
                $notes[] = 100;
            } else {
                $notes[count($notes) - 1] = $notes[count($notes) - 1] === 100 ? 200 : 100;
            }
            $sum = array_sum($notes);
            if ($sum === $p['w']) {
                $notes[] = 100;
                $sum += 100;
            }

            return ['el' => 'cash', 'set' => ['cash' => bvp_atm_notes_text($notes)],
                'why' => bvp_t($L, 'Купюри ' . bvp_atm_notes_text($notes) . " разом дають {$sum} грн, а просили {$p['w']} грн.", 'Notes ' . bvp_atm_notes_text($notes) . " add up to {$sum}, but {$p['w']} was requested."),
                'exp' => bvp_uah($L, $p['w']), 'act' => bvp_uah($L, $sum)];
        }],
        'stale_balance' => ['kind' => 'stale', 'steps' => ['after'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $p = $sc['p'];
            $rng->int(0, 2);

            return ['el' => 'balance', 'set' => ['balance' => bvp_uah($L, $p['bal'])],
                'why' => bvp_t($L, 'Гроші вже зняли, а баланс той самий, що до зняття. Він мав зменшитися на ' . bvp_uah($L, $p['w']) . '.', 'The cash is out, but the balance is the same as before. It should drop by ' . bvp_uah($L, $p['w']) . '.'),
                'exp' => bvp_uah($L, $p['after']), 'act' => bvp_uah($L, $p['bal'])];
        }],
        'wrong_balance' => ['kind' => 'calc', 'steps' => ['after', 'over'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $p = $sc['p'];
            $bad = [$p['bal'] - 2 * $p['w'], $p['after'] - intdiv($p['w'], 100), $p['after'] + 1000][$rng->int(0, 2)];
            if ($bad === $p['after']) {
                $bad -= 50;
            }

            return ['el' => 'balance', 'set' => ['balance' => bvp_uah($L, $bad)],
                'why' => bvp_t($L, "Після зняття {$p['w']} грн баланс має бути {$p['bal']} − {$p['w']} = {$p['after']} грн, а показано {$bad} грн.", "After withdrawing {$p['w']} the balance should be {$p['bal']} − {$p['w']} = {$p['after']}, but it shows {$bad}."),
                'exp' => bvp_uah($L, $p['after']), 'act' => bvp_uah($L, $bad)];
        }],
        'limit' => ['kind' => 'limit', 'steps' => ['over'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $p = $sc['p'];
            $v = $rng->int(0, 2);
            $set = [['screen' => bvp_t($L, 'Заберіть гроші', 'Take your cash'), 'cash' => bvp_atm_notes_text(bvp_atm_notes($p['over']))],
                ['screen' => bvp_t($L, 'Заберіть гроші', 'Take your cash'), 'cash' => bvp_atm_notes_text(bvp_atm_notes($p['limit']))],
                ['screen' => bvp_t($L, 'Операція виконується…', 'Processing…'), 'balance' => bvp_uah($L, $p['after'] - $p['over'])]][$v];

            return ['el' => $v === 2 ? 'balance' : 'cash', 'alt' => ['screen', 'cash', 'balance'], 'set' => $set, 'art' => ['cash' => $v !== 2, 'warn' => false],
                'why' => bvp_t($L, 'Запит ' . bvp_uah($L, $p['over']) . ' більший за ліміт ' . bvp_uah($L, $p['limit']) . ', а банкомат усе одно почав видавати гроші. Він мав відмовити й пояснити ліміт.',
                    'The request of ' . bvp_uah($L, $p['over']) . ' is over the ' . bvp_uah($L, $p['limit']) . ' limit, yet the ATM started giving cash. It should refuse and explain the limit.'),
                'exp' => bvp_t($L, 'Перевищено ліміт', 'Limit exceeded'), 'act' => (string) reset($set)];
        }],
        'unclear_error' => ['kind' => 'l10n', 'steps' => ['over'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $v = $rng->int(0, 2);
            $bad = [bvp_t($L, 'Limit exceeded: max {limit}', 'Перевищено ліміт: не більше {limit}'), 'ERR_LIMIT_0x1F', bvp_t($L, 'Перевищено ліміт: не більше {limit} за раз', 'Limit exceeded: at most {limit} at a time')][$v];

            return ['el' => 'screen', 'set' => ['screen' => $bad],
                'why' => [bvp_t($L, 'Повідомлення не тією мовою і ще й із шаблоном замість суми.', 'The message is in the wrong language and has a template instead of the amount.'),
                    bvp_t($L, 'Замість пояснення — код помилки. Людина не зрозуміє, що робити.', 'Instead of an explanation there is an error code. People will not know what to do.'),
                    bvp_t($L, 'У повідомленні шаблон «{limit}» замість суми ліміту.', 'The message shows the template “{limit}” instead of the limit amount.')][$v],
                'exp' => bvp_t($L, 'Перевищено ліміт: не більше ' . bvp_uah($L, $sc['p']['limit']) . ' за раз', 'Limit exceeded: at most ' . bvp_uah($L, $sc['p']['limit']) . ' at a time'), 'act' => $bad];
        }],
        'card_kept' => ['kind' => 'order', 'steps' => ['end'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $v = $rng->int(0, 2);
            $scr = bvp_t($L, ['Дякуємо! До побачення', 'Оберіть дію', 'Вставте картку'][$v], ['Thank you! Goodbye', 'Choose an action', 'Insert your card'][$v]);

            return ['el' => 'card', 'alt' => ['screen'], 'set' => ['screen' => $scr, 'card' => bvp_t($L, 'У банкоматі', 'In the ATM')], 'art' => ['card' => 'in'],
                'why' => bvp_t($L, 'Операцію завершено, а картка лишилася в банкоматі, і екран уже перейшов далі. Банкомат мав спершу повернути картку.',
                    'The session is over, but the card stayed inside and the screen moved on. The ATM should return the card first.'),
                'exp' => bvp_t($L, 'Заберіть картку', 'Take your card'), 'act' => $scr];
        }],
        'typo' => ['kind' => 'typo', 'steps' => ['card', 'balance'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $v = $rng->int(0, 2);
            $isCard = $sc['steps'][$i]['id'] === 'card';
            $good = $sc['steps'][$i]['els']['screen'];
            $bad = $isCard ? bvp_t($L, ['Обреіть дію', 'Оберіть дюі', 'Оберіть ідю'][$v], ['Choose an acton', 'Chose an action', 'Choose an actoin'][$v])
                : bvp_t($L, ['Ваш бланс', 'Ваш баалнс', 'Вашь баланс'][$v], ['Your balnce', 'Yuor balance', 'Your balanse'][$v]);

            return ['el' => 'screen', 'set' => ['screen' => $bad],
                'why' => bvp_t($L, 'На екрані слово з помилкою. У банку це особливо насторожує: люди думають, що апарат підробний.', 'A word on the screen is misspelled. At a bank this is alarming: people may think the machine is fake.'),
                'exp' => $good, 'act' => $bad];
        }],
    ],
];
