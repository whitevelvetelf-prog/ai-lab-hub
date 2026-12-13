<?php

declare(strict_types=1);

/**
 * Апарат «Платіжний термінал»: сума, картка, PIN (лише заглушка: крапки замість цифр), обробка, «оплачено» або «відмовлено», чек.
 * PIN у грі вигаданий, жодних справжніх даних картки.
 */

return [
    'id' => 'terminal',
    'order' => 40,
    'tiers' => ['junior', 'middle', 'senior'],
    'title' => ['uk' => 'Платіжний термінал', 'en' => 'Card payment terminal'],
    'teaser' => ['uk' => 'Сума, PIN-екран, підтвердження чи відмова.', 'en' => 'Amount, PIN screen, approval or decline.'],
    'elements' => [
        'screen' => ['uk' => 'Екран', 'en' => 'Screen'],
        'amount' => ['uk' => 'Сума', 'en' => 'Amount'],
        'card' => ['uk' => 'Картка', 'en' => 'Card'],
        'pin' => ['uk' => 'Поле PIN', 'en' => 'PIN field'],
        'receipt' => ['uk' => 'Чек', 'en' => 'Receipt'],
    ],
    'build' => function (BvRng $rng, string $tier, string $L): array {
        $amount = 100 * $rng->int(61, 489) + ($tier === 'junior' ? 0 : $rng->pick([0, 50, 25, 90]));
        $enough = $rng->int(1, 100) <= 65;
        $balance = $enough ? $amount + 100 * $rng->int(20, 900) : max(1000, $amount - 100 * $rng->int(10, 60));
        $balance = (int) (round($balance / 100) * 100);
        if (!$enough && $balance >= $amount) {
            $balance = $amount - 1000;
        }
        $pinLen = 4;
        $m = static fn(int $c) => bvp_money($L, $c, true);
        $ok = bvp_t($L, 'Оплачено ✓', 'Approved ✓');
        $no = bvp_t($L, 'Відмовлено: недостатньо коштів', 'Declined: insufficient funds');
        $res = $enough ? $ok : $no;
        $rc = $enough ? bvp_t($L, 'Оплата ' . $m($amount) . ' — успішно', 'Payment ' . $m($amount) . ' — approved') : bvp_t($L, 'Відмова · ' . $m($amount) . ' · недостатньо коштів', 'Declined · ' . $m($amount) . ' · insufficient funds');
        $spec = [bvp_t($L, 'Покупка на ' . $m($amount) . '. На картці зараз ' . $m($balance) . '.', 'A purchase of ' . $m($amount) . '. The card currently holds ' . $m($balance) . '.'),
            bvp_t($L, 'PIN має бути прихований: на екрані лише крапки, по одній на цифру (у PIN 4 цифри).', 'The PIN must stay hidden: only dots on screen, one per digit (the PIN has 4 digits).'),
            bvp_t($L, 'Порядок: сума → картка → PIN → обробка → відповідь банку → чек. Якщо грошей не вистачає — відмова.', 'Order: amount → card → PIN → processing → bank answer → receipt. Not enough money — decline.')];
        $steps = [
            ['id' => 'amount', 'action' => bvp_t($L, 'Касир вводить суму покупки', 'The cashier types the purchase amount'),
                'els' => ['screen' => bvp_t($L, 'Прикладіть картку', 'Tap your card'), 'amount' => $m($amount), 'card' => '—', 'pin' => '—'], 'art' => ['card' => 'out'],
                'ok' => bvp_t($L, 'Сума на терміналі збігається з покупкою: ' . $m($amount) . '.', 'The amount on the terminal matches the purchase: ' . $m($amount) . '.')],
            ['id' => 'tap', 'action' => bvp_t($L, 'Прикладаєш картку', 'You tap your card'),
                'els' => ['screen' => bvp_t($L, 'Введіть PIN', 'Enter PIN'), 'amount' => $m($amount), 'card' => bvp_t($L, 'Прочитано', 'Read'), 'pin' => '_ _ _ _'], 'art' => ['card' => 'tap'],
                'ok' => bvp_t($L, 'Картку прочитано, і термінал просить PIN — саме так за порядком.', 'The card is read and the terminal asks for the PIN — right by the order.')],
            ['id' => 'pin', 'action' => bvp_t($L, 'Вводиш PIN (4 цифри)', 'You enter the PIN (4 digits)'),
                'els' => ['screen' => bvp_t($L, 'Натисніть OK', 'Press OK'), 'amount' => $m($amount), 'card' => bvp_t($L, 'Прочитано', 'Read'), 'pin' => '• • • •'], 'art' => ['card' => 'tap', 'keys' => true],
                'ok' => bvp_t($L, 'Замість цифр — 4 крапки: PIN ніхто не підгляне.', 'Four dots instead of digits: nobody can peek at the PIN.')],
            ['id' => 'process', 'action' => bvp_t($L, 'Натискаєш OK', 'You press OK'),
                'els' => ['screen' => bvp_t($L, 'Обробка… зачекайте', 'Processing… please wait'), 'amount' => $m($amount), 'card' => bvp_t($L, 'Прочитано', 'Read'), 'pin' => '• • • •'], 'art' => ['card' => 'tap', 'spin' => true],
                'ok' => bvp_t($L, 'Термінал питає банк і чесно показує, що чекає.', 'The terminal asks the bank and honestly shows it is waiting.')],
            ['id' => 'result', 'action' => bvp_t($L, 'Банк відповідає', 'The bank answers'),
                'els' => ['screen' => $res, 'amount' => $m($amount), 'card' => bvp_t($L, 'Можна забрати', 'You can take it'), 'pin' => '—'], 'art' => ['card' => 'out', 'res' => $enough ? 'ok' : 'no'],
                'ok' => $enough ? bvp_t($L, 'Грошей на картці (' . $m($balance) . ') вистачає на ' . $m($amount) . ' — оплату підтверджено.', 'The card has enough (' . $m($balance) . ') for ' . $m($amount) . ' — the payment is approved.')
                    : bvp_t($L, 'На картці ' . $m($balance) . ', а покупка ' . $m($amount) . ' — відмова правильна.', 'The card holds ' . $m($balance) . ' and the purchase is ' . $m($amount) . ' — declining is correct.')],
            ['id' => 'receipt', 'action' => bvp_t($L, 'Термінал друкує чек', 'The terminal prints a receipt'),
                'els' => ['screen' => bvp_t($L, 'Заберіть чек', 'Take your receipt'), 'amount' => $m($amount), 'receipt' => $rc], 'art' => ['card' => 'out', 'paper' => true],
                'ok' => bvp_t($L, 'У чеку та сама сума й той самий результат, що й на екрані.', 'The receipt shows the same amount and the same result as the screen.')],
        ];

        return ['intro' => bvp_t($L, 'Термінал у кав’ярні приймає картки. Оплати покупку й перевір кожен екран: суму, PIN і відповідь банку.',
            'The café terminal takes cards. Pay for a purchase and check every screen: the amount, the PIN and the bank answer.'),
            'spec' => $spec, 'steps' => $steps, 'p' => compact('amount', 'balance', 'enough', 'ok', 'no', 'rc')];
    },
    'bugs' => [
        'amount_mismatch' => ['kind' => 'mismatch', 'steps' => ['amount'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $a = $sc['p']['amount'];
            $uah = intdiv($a, 100);
            $swap = (int) strrev((string) $uah);
            $bad = [$swap !== $uah ? $swap * 100 + $a % 100 : $a + 900, intdiv($a, 10), $a * 10][$rng->int(0, 2)];
            $m = static fn(int $c) => bvp_money($L, $c, true);

            return ['el' => 'amount', 'set' => ['amount' => $m($bad)],
                'why' => bvp_t($L, 'Покупка — ' . $m($a) . ', а на терміналі ' . $m($bad) . '. Людина могла б заплатити не ту суму.', 'The purchase is ' . $m($a) . ', but the terminal shows ' . $m($bad) . '. Someone could pay the wrong amount.'),
                'exp' => $m($a), 'act' => $m($bad)];
        }],
        'pin_visible' => ['kind' => 'security', 'steps' => ['pin'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $v = $rng->int(0, 2);
            $d = [$rng->int(0, 9), $rng->int(0, 9), $rng->int(0, 9), $rng->int(0, 9)];
            $bad = [implode(' ', $d), '• • • ' . $d[3], implode('', $d)][$v];

            return ['el' => 'pin', 'set' => ['pin' => $bad],
                'why' => bvp_t($L, 'На екрані видно цифри PIN. Будь-хто поруч може їх підгледіти. PIN має бути лише крапками.', 'The PIN digits are visible on screen. Anyone nearby could see them. The PIN must be dots only.'),
                'exp' => '• • • •', 'act' => $bad];
        }],
        'pin_count' => ['kind' => 'mismatch', 'steps' => ['pin'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $n = [3, 5, 6][$rng->int(0, 2)];
            $bad = implode(' ', array_fill(0, $n, '•'));

            return ['el' => 'pin', 'set' => ['pin' => $bad],
                'why' => bvp_t($L, "Введено 4 цифри, а крапок {$n}. Людина не зрозуміє, чи правильно набрала PIN.", "4 digits were entered, but there are {$n} dots. People cannot tell if they typed the PIN right."),
                'exp' => '• • • •', 'act' => $bad];
        }],
        'wrong_decision' => ['kind' => 'limit', 'steps' => ['result'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $p = $sc['p'];
            $m = static fn(int $c) => bvp_money($L, $c, true);
            $rng->int(0, 2);
            $bad = $p['enough'] ? $p['no'] : $p['ok'];

            return ['el' => 'screen', 'set' => ['screen' => $bad], 'art' => ['res' => $p['enough'] ? 'no' : 'ok'],
                'why' => $p['enough'] ? bvp_t($L, 'На картці ' . $m($p['balance']) . ' — вистачає на ' . $m($p['amount']) . ', а термінал відмовив.', 'The card holds ' . $m($p['balance']) . ' — enough for ' . $m($p['amount']) . ', yet the terminal declined.')
                    : bvp_t($L, 'На картці лише ' . $m($p['balance']) . ', а покупка ' . $m($p['amount']) . '. Термінал мав відмовити, а він «оплатив».', 'The card holds only ' . $m($p['balance']) . ' and the purchase is ' . $m($p['amount']) . '. It should decline, but it “approved”.'),
                'exp' => $p['enough'] ? $p['ok'] : $p['no'], 'act' => $bad];
        }],
        'freeze' => ['kind' => 'freeze', 'steps' => ['result'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $v = $rng->int(0, 2);
            $txt = bvp_t($L, ['Обробка… зачекайте', 'Обробка… 0%', 'З’єднання…'][$v], ['Processing… please wait', 'Processing… 0%', 'Connecting…'][$v]);

            return ['el' => 'screen', 'set' => ['screen' => $txt, 'card' => bvp_t($L, 'Прочитано', 'Read')], 'art' => ['spin' => true, 'res' => ''],
                'why' => bvp_t($L, 'Банк уже мав відповісти, а термінал застряг на «обробці». Покупець не знає, списали гроші чи ні.', 'The bank should have answered, but the terminal is stuck on “processing”. The customer does not know whether money was taken.'),
                'exp' => $sc['p']['enough'] ? $sc['p']['ok'] : $sc['p']['no'], 'act' => $txt];
        }],
        'order' => ['kind' => 'order', 'steps' => ['tap'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $v = $rng->int(0, 2);
            $bad = [$sc['p']['ok'], bvp_t($L, 'Обробка… зачекайте', 'Processing… please wait'), bvp_t($L, 'Заберіть чек', 'Take your receipt')][$v];

            return ['el' => 'screen', 'set' => ['screen' => $bad, 'pin' => '—'],
                'why' => bvp_t($L, 'Термінал перескочив крок: PIN ще не введено, а він уже показує «' . $bad . '». Спершу має бути «Введіть PIN».', 'The terminal skipped a step: no PIN yet, but it already shows “' . $bad . '”. First it must ask “Enter PIN”.'),
                'exp' => bvp_t($L, 'Введіть PIN', 'Enter PIN'), 'act' => $bad];
        }],
        'receipt_typo' => ['kind' => 'typo', 'steps' => ['receipt'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $good = $sc['p']['rc'];
            $v = $rng->int(0, 2);
            $bad = $L === 'en' ? str_replace(['Payment', 'approved', 'Declined', 'insufficient', 'funds'], [['Paymnet', 'Payment', 'Payment'][$v], ['approved', 'aproved', 'approvde'][$v], ['Declnied', 'Declined', 'Declined'][$v], ['insufficient', 'insuficient', 'insufficient'][$v], ['funds', 'funds', 'fudns'][$v]], $good)
                : str_replace(['Оплата', 'успішно', 'Відмова', 'недостатньо', 'коштів'], [['Оплтаа', 'Оплата', 'Оплата'][$v], ['успішно', 'успшіно', 'успішно'][$v], ['Відмвоа', 'Відмова', 'Відмова'][$v], ['недостатньо', 'недостаньо', 'недостатньо'][$v], ['коштів', 'коштів', 'кощтів'][$v]], $good);
            if ($bad === $good) {
                $bad = $good . '..';
            }

            return ['el' => 'receipt', 'set' => ['receipt' => $bad],
                'why' => bvp_t($L, 'У чеку слово з помилкою. Чек — підтвердження оплати, він має бути без помилок.', 'A word on the receipt is misspelled. A receipt is proof of payment; it must be error-free.'),
                'exp' => $good, 'act' => $bad];
        }],
        'l10n' => ['kind' => 'l10n', 'steps' => ['process', 'tap'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $v = $rng->int(0, 2);
            $proc = $sc['steps'][$i]['id'] === 'process';
            $good = $proc ? bvp_t($L, 'Обробка… зачекайте', 'Processing… please wait') : bvp_t($L, 'Введіть PIN', 'Enter PIN');
            $foreign = $proc ? bvp_t($L, 'Processing… please wait', 'Обробка… зачекайте') : bvp_t($L, 'Enter PIN', 'Введіть PIN');
            $bad = [$foreign, $proc ? 'txt_processing' : 'txt_enter_pin', $proc ? '%s… %s' : '{pin_prompt}'][$v];

            return ['el' => 'screen', 'set' => ['screen' => $bad],
                'why' => [bvp_t($L, 'Напис не тією мовою, що весь термінал: його забули перекласти.', 'This label is in a different language from the rest of the terminal: someone forgot to translate it.'),
                    bvp_t($L, 'На екрані службовий ключ замість тексту.', 'The screen shows an internal key instead of text.'),
                    bvp_t($L, 'На екрані шаблон без підставлених слів.', 'The screen shows a template with nothing filled in.')][$v],
                'exp' => $good, 'act' => $bad];
        }],
    ],
];
