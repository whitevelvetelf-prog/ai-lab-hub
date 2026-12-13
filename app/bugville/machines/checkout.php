<?php

declare(strict_types=1);

/** Апарат «Каса в магазині»: сканування трьох товарів, лічильник і сума, знижка за карткою, решта, чек. Гроші — у копійках. */

const BVP_GROCERIES = [
    ['Молоко', 'Milk'], ['Хліб', 'Bread'], ['Сир', 'Cheese'], ['Яблука', 'Apples'], ['Гречка', 'Buckwheat'],
    ['Кава', 'Coffee'], ['Йогурт', 'Yogurt'], ['Банани', 'Bananas'], ['Мед', 'Honey'], ['Олія', 'Oil'],
];

return [
    'id' => 'checkout',
    'order' => 30,
    'tiers' => ['junior', 'middle', 'senior'],
    'title' => ['uk' => 'Каса в магазині', 'en' => 'Shop checkout'],
    'teaser' => ['uk' => 'Сканування, сума, знижка, решта і чек.', 'en' => 'Scanning, total, discount, change and receipt.'],
    'elements' => [
        'line' => ['uk' => 'Останній товар', 'en' => 'Last item'],
        'count' => ['uk' => 'Товарів', 'en' => 'Items'],
        'discount' => ['uk' => 'Знижка', 'en' => 'Discount'],
        'total' => ['uk' => 'До сплати', 'en' => 'To pay'],
        'paid' => ['uk' => 'Отримано', 'en' => 'Received'],
        'change' => ['uk' => 'Решта', 'en' => 'Change'],
        'receipt' => ['uk' => 'Чек', 'en' => 'Receipt'],
    ],
    'build' => function (BvRng $rng, string $tier, string $L): array {
        $ids = array_slice($rng->shuffle(array_keys(BVP_GROCERIES)), 0, 3);
        $items = [];
        foreach ($ids as $k) {
            // Junior — круглі гривні; Middle/Senior — копійки (90, 50, 45…)
            $c = $tier === 'junior' ? 100 * $rng->int(12, 79) : 100 * $rng->int(12, 79) + $rng->pick([0, 50, 90, 45, 30]);
            $items[] = ['k' => $k, 'c' => $c];
        }
        $pct = $rng->pick([5, 10, 15]);
        $nm = static fn(int $k) => BVP_GROCERIES[$k][$L === 'en' ? 1 : 0];
        $m = static fn(int $c) => bvp_money($L, $c, $tier !== 'junior');
        $sum1 = $items[0]['c'];
        $sum2 = $sum1 + $items[1]['c'];
        $sum3 = $sum2 + $items[2]['c'];
        $disc = (int) round($sum3 * $pct / 100);
        $total = $sum3 - $disc;
        $cash = 100 * (int) (ceil(($total + 1) / 10000) * 100);
        $cash = max($cash, 20000);
        $change = $cash - $total;
        $receipt = bvp_t($L, 'Чек: 3 товари, разом ' . $m($total) . ', решта ' . $m($change), 'Receipt: 3 items, total ' . $m($total) . ', change ' . $m($change));
        $spec = [bvp_t($L, 'Ціни: ', 'Prices: ') . implode(', ', array_map(static fn($it) => $nm($it['k']) . ' — ' . $m($it['c']), $items)) . '.',
            bvp_t($L, "Картка покупця дає знижку {$pct}% від суми, округлену до копійки.", "The loyalty card gives {$pct}% off the total, rounded to the nearest kopiyka."),
            bvp_t($L, 'Кожне сканування — +1 товар і ціна товару до суми. Чек має збігатися з екраном.', 'Each scan adds 1 item and its price to the total. The receipt must match the screen.')];
        $st = static fn(int $n, int $sum, int $k) => ['line' => $nm($items[$k]['k']) . ' — ' . $m($items[$k]['c']), 'count' => (string) $n, 'total' => $m($sum), 'discount' => '—'];
        $steps = [
            ['id' => 'scan1', 'action' => bvp_t($L, 'Касир сканує: ' . mb_strtolower($nm($items[0]['k'])), 'The cashier scans: ' . mb_strtolower($nm($items[0]['k']))),
                'els' => $st(1, $sum1, 0), 'art' => ['beep' => 1],
                'ok' => bvp_t($L, 'Перший товар: лічильник 1, сума дорівнює його ціні.', 'First item: count is 1 and the total equals its price.')],
            ['id' => 'scan2', 'action' => bvp_t($L, 'Касир сканує: ' . mb_strtolower($nm($items[1]['k'])), 'The cashier scans: ' . mb_strtolower($nm($items[1]['k']))),
                'els' => $st(2, $sum2, 1), 'art' => ['beep' => 2],
                'ok' => bvp_t($L, 'Лічильник 2, сума ' . $m($sum1) . ' + ' . $m($items[1]['c']) . ' = ' . $m($sum2) . '.', 'Count is 2, total ' . $m($sum1) . ' + ' . $m($items[1]['c']) . ' = ' . $m($sum2) . '.')],
            ['id' => 'scan3', 'action' => bvp_t($L, 'Касир сканує: ' . mb_strtolower($nm($items[2]['k'])), 'The cashier scans: ' . mb_strtolower($nm($items[2]['k']))),
                'els' => $st(3, $sum3, 2), 'art' => ['beep' => 3],
                'ok' => bvp_t($L, 'Лічильник 3, сума ' . $m($sum2) . ' + ' . $m($items[2]['c']) . ' = ' . $m($sum3) . '.', 'Count is 3, total ' . $m($sum2) . ' + ' . $m($items[2]['c']) . ' = ' . $m($sum3) . '.')],
            ['id' => 'disc', 'action' => bvp_t($L, "Ти показуєш картку покупця (−{$pct}%)", "You show your loyalty card (−{$pct}%)"),
                'els' => ['line' => bvp_t($L, "Картка покупця −{$pct}%", "Loyalty card −{$pct}%"), 'count' => '3', 'discount' => '−' . $m($disc), 'total' => $m($total)],
                'art' => ['card' => true],
                'ok' => bvp_t($L, "{$pct}% від " . $m($sum3) . ' = ' . $m($disc) . ', до сплати ' . $m($sum3) . ' − ' . $m($disc) . ' = ' . $m($total) . '.',
                    "{$pct}% of " . $m($sum3) . ' = ' . $m($disc) . ', to pay ' . $m($sum3) . ' − ' . $m($disc) . ' = ' . $m($total) . '.')],
            ['id' => 'pay', 'action' => bvp_t($L, 'Платиш готівкою: ' . $m($cash), 'You pay cash: ' . $m($cash)),
                'els' => ['count' => '3', 'discount' => '−' . $m($disc), 'total' => $m($total), 'paid' => $m($cash), 'change' => $m($change)],
                'art' => ['cash' => true],
                'ok' => bvp_t($L, 'Решта: ' . $m($cash) . ' − ' . $m($total) . ' = ' . $m($change) . '.', 'Change: ' . $m($cash) . ' − ' . $m($total) . ' = ' . $m($change) . '.')],
            ['id' => 'receipt', 'action' => bvp_t($L, 'Каса друкує чек', 'The till prints a receipt'),
                'els' => ['total' => $m($total), 'paid' => $m($cash), 'change' => $m($change), 'receipt' => $receipt],
                'art' => ['receipt' => true],
                'ok' => bvp_t($L, 'У чеку ті самі кількість, сума й решта, що й на екрані.', 'The receipt shows the same count, total and change as the screen.')],
        ];

        return ['intro' => bvp_t($L, 'Каса крамниці «Біля ринку» отримала нову програму. Простеж покупку від першого товару до чека.',
            'The “By the Market” shop till got new software. Follow a purchase from the first item to the receipt.'),
            'spec' => $spec, 'steps' => $steps, 'p' => compact('items', 'pct', 'sum1', 'sum2', 'sum3', 'disc', 'total', 'cash', 'change') + ['dec' => $tier !== 'junior']];
    },
    'bugs' => [
        'wrong_total' => ['kind' => 'calc', 'steps' => ['scan2', 'scan3'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $p = $sc['p'];
            $two = $sc['steps'][$i]['id'] === 'scan2';
            $right = $two ? $p['sum2'] : $p['sum3'];
            $prev = $two ? $p['sum1'] : $p['sum2'];
            $item = $p['items'][$two ? 1 : 2]['c'];
            $bad = [$right - 100, $prev + 2 * $item, $right + 1000][$rng->int(0, 2)];
            $m = static fn(int $c) => bvp_money($L, $c, $p['dec']);

            return ['el' => 'total', 'set' => ['total' => $m($bad)],
                'why' => bvp_t($L, 'Сума має бути ' . $m($prev) . ' + ' . $m($item) . ' = ' . $m($right) . ', а каса показує ' . $m($bad) . '.', 'The total should be ' . $m($prev) . ' + ' . $m($item) . ' = ' . $m($right) . ', but the till shows ' . $m($bad) . '.'),
                'exp' => $m($right), 'act' => $m($bad)];
        }],
        'stale_count' => ['kind' => 'stale', 'steps' => ['scan2', 'scan3'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $n = $sc['steps'][$i]['id'] === 'scan2' ? 2 : 3;
            $rng->int(0, 2);

            return ['el' => 'count', 'set' => ['count' => (string) ($n - 1)],
                'why' => bvp_t($L, "Відскановано ще один товар, і сума зросла, а лічильник лишився " . ($n - 1) . ". Має бути {$n}.", "One more item was scanned and the total grew, but the count stayed at " . ($n - 1) . ". It should be {$n}."),
                'exp' => (string) $n, 'act' => (string) ($n - 1)];
        }],
        'double_scan' => ['kind' => 'calc', 'steps' => ['scan2', 'scan3'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $p = $sc['p'];
            $two = $sc['steps'][$i]['id'] === 'scan2';
            $n = $two ? 2 : 3;
            $item = $p['items'][$two ? 1 : 2]['c'];
            $right = $two ? $p['sum2'] : $p['sum3'];
            $m = static fn(int $c) => bvp_money($L, $c, $p['dec']);
            $rng->int(0, 2);

            return ['el' => 'count', 'alt' => ['total'], 'set' => ['count' => (string) ($n + 1), 'total' => $m($right + $item)],
                'why' => bvp_t($L, 'Один «біп» — а товар пораховано двічі: і в лічильнику, і в сумі. Покупець переплатить ' . $m($item) . '.', 'One “beep” — but the item was counted twice, both in the count and in the total. The customer would overpay ' . $m($item) . '.'),
                'exp' => (string) $n, 'act' => (string) ($n + 1)];
        }],
        'rounding' => ['kind' => 'rounding', 'steps' => ['disc'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $p = $sc['p'];
            $v = $rng->int(0, 2);
            $exact = $p['sum3'] * $p['pct'] / 100;
            $bad = [(int) (floor($exact / 100) * 100), (int) (ceil($exact / 100) * 100), (int) (round($exact / 10) * 10) + 10][$v];
            if ($bad === $p['disc']) {
                $bad += 100;
            }
            $m = static fn(int $c) => bvp_money($L, $c, true);

            return ['el' => 'discount', 'alt' => ['total'], 'set' => ['discount' => '−' . $m($bad), 'total' => $m($p['sum3'] - $bad)],
                'why' => bvp_t($L, "{$p['pct']}% від " . $m($p['sum3']) . ' — це ' . $m($p['disc']) . ' (до копійки), а каса округлила до ' . $m($bad) . '.',
                    "{$p['pct']}% of " . $m($p['sum3']) . ' is ' . $m($p['disc']) . ' (to the kopiyka), but the till rounded it to ' . $m($bad) . '.'),
                'exp' => '−' . $m($p['disc']), 'act' => '−' . $m($bad)];
        }],
        'wrong_change' => ['kind' => 'calc', 'steps' => ['pay'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $p = $sc['p'];
            $bad = [$p['change'] - 1000, $p['change'] + $p['disc'], $p['cash'] - $p['sum3']][$rng->int(0, 2)];
            if ($bad === $p['change'] || $bad < 0) {
                $bad = $p['change'] + 500;
            }
            $m = static fn(int $c) => bvp_money($L, $c, $p['dec']);

            return ['el' => 'change', 'set' => ['change' => $m($bad)],
                'why' => bvp_t($L, 'Решта: ' . $m($p['cash']) . ' − ' . $m($p['total']) . ' = ' . $m($p['change']) . ', а каса показує ' . $m($bad) . '.', 'Change: ' . $m($p['cash']) . ' − ' . $m($p['total']) . ' = ' . $m($p['change']) . ', but the till shows ' . $m($bad) . '.'),
                'exp' => $m($p['change']), 'act' => $m($bad)];
        }],
        'receipt_mismatch' => ['kind' => 'mismatch', 'steps' => ['receipt'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $p = $sc['p'];
            $m = static fn(int $c) => bvp_money($L, $c, $p['dec']);
            $v = $rng->int(0, 2);
            $bad = [bvp_t($L, 'Чек: 3 товари, разом ' . $m($p['sum3']) . ', решта ' . $m($p['change']), 'Receipt: 3 items, total ' . $m($p['sum3']) . ', change ' . $m($p['change'])),
                bvp_t($L, 'Чек: 2 товари, разом ' . $m($p['total']) . ', решта ' . $m($p['change']), 'Receipt: 2 items, total ' . $m($p['total']) . ', change ' . $m($p['change'])),
                bvp_t($L, 'Чек: 3 товари, разом ' . $m($p['total']) . ', решта ' . $m($p['cash']), 'Receipt: 3 items, total ' . $m($p['total']) . ', change ' . $m($p['cash']))][$v];
            $why = [bvp_t($L, 'У чеку сума без знижки, хоча на екрані знижку пораховано.', 'The receipt shows the total without the discount, though the screen applied it.'),
                bvp_t($L, 'У чеку 2 товари, а купили 3.', 'The receipt says 2 items, but 3 were bought.'),
                bvp_t($L, 'У чеку решта дорівнює всім отриманим грошам — це не та решта, що на екрані.', 'The receipt’s change equals all the cash received — not the change shown on screen.')][$v];

            return ['el' => 'receipt', 'set' => ['receipt' => $bad], 'why' => $why . ' ' . bvp_t($L, 'Чек має збігатися з екраном.', 'The receipt must match the screen.'),
                'exp' => $sc['steps'][$i]['els']['receipt'], 'act' => $bad];
        }],
        'typo' => ['kind' => 'typo', 'steps' => ['receipt'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $good = $sc['steps'][$i]['els']['receipt'];
            $v = $rng->int(0, 2);
            $bad = $L === 'en' ? str_replace(['total', 'Receipt', 'change'][$v], ['totla', 'Reciept', 'chnage'][$v], $good)
                : str_replace(['разом', 'Чек', 'решта'][$v], ['рзаом', 'Чк', 'рещта'][$v], $good);

            return ['el' => 'receipt', 'set' => ['receipt' => $bad],
                'why' => bvp_t($L, 'У чеку слово з помилкою. Чек — документ: у ньому має бути все чисто й зрозуміло.', 'A word on the receipt is misspelled. A receipt is a document: it must be clean and clear.'),
                'exp' => $good, 'act' => $bad];
        }],
        'l10n' => ['kind' => 'l10n', 'steps' => ['disc'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $pct = $sc['p']['pct'];
            $v = $rng->int(0, 2);
            $bad = $L === 'en' ? ["Картка покупця −{$pct}%", 'Loyalty card −{percent}%', 'card.discount.label'][$v] : ["Loyalty card −{$pct}%", 'Картка покупця −{percent}%', 'card.discount.label'][$v];

            return ['el' => 'line', 'set' => ['line' => $bad],
                'why' => [bvp_t($L, 'Напис англійською посеред української каси — його забули перекласти.', 'A Ukrainian label in the middle of an English till — someone forgot to translate it.'),
                    bvp_t($L, 'Замість відсотка — шаблон «{percent}»: значення не підставили.', 'Instead of a number there is a template “{percent}”: the value was not filled in.'),
                    bvp_t($L, 'На екрані службовий ключ замість тексту для людей.', 'The screen shows an internal key instead of human text.')][$v],
                'exp' => bvp_t($L, "Картка покупця −{$pct}%", "Loyalty card −{$pct}%"), 'act' => $bad];
        }],
    ],
];
