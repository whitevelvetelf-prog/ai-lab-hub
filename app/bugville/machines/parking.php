<?php

declare(strict_types=1);

/**
 * Апарат «Паркомат»: квиток із часом заїзду, тривалість, тариф (кожна розпочата година, перші 15 хв безкоштовно),
 * денний максимум, оплата, решта, час виїзду (15 хв після оплати).
 */

function bvp_hm(int $min): string
{
    return sprintf('%02d:%02d', intdiv($min, 60) % 24, $min % 60);
}

function bvp_dur(string $L, int $min): string
{
    return bvp_t($L, intdiv($min, 60) . ' год ' . ($min % 60) . ' хв', intdiv($min, 60) . ' h ' . ($min % 60) . ' min');
}

return [
    'id' => 'parking',
    'order' => 60,
    'tiers' => ['junior', 'middle', 'senior'],
    'title' => ['uk' => 'Паркомат', 'en' => 'Parking pay station'],
    'teaser' => ['uk' => 'Тариф, час, оплата і квиток.', 'en' => 'Tariff, time, payment and ticket.'],
    'elements' => [
        'screen' => ['uk' => 'Екран', 'en' => 'Screen'],
        'time' => ['uk' => 'Час', 'en' => 'Time'],
        'duration' => ['uk' => 'Тривалість', 'en' => 'Duration'],
        'topay' => ['uk' => 'До сплати', 'en' => 'To pay'],
        'paid' => ['uk' => 'Внесено', 'en' => 'Paid'],
        'change' => ['uk' => 'Решта', 'en' => 'Change'],
        'ticket' => ['uk' => 'Квиток', 'en' => 'Ticket'],
    ],
    'build' => function (BvRng $rng, string $tier, string $L): array {
        $rate = $rng->pick([15, 20, 25, 30]);
        $cap = $rate * $rng->pick([6, 7, 8]);
        $in = 60 * $rng->int(7, 11) + 5 * $rng->int(0, 11);
        $dur = 60 * $rng->int(1, 3) + 5 * $rng->int(1, 11);   // не кратне годині: перевірка «кожна розпочата година»
        $now = $in + $dur;
        $hours = (int) ceil($dur / 60);
        $sum = min($cap, $hours * $rate);
        $pay = $rng->pick(array_values(array_filter([50, 100, 200], static fn($n) => $n > $sum)) ?: [200]);
        $exit = $now + 15;
        $in2 = 60 * $rng->int(6, 8) + 5 * $rng->int(0, 11);
        $dur2 = 60 * $rng->int(9, 12) + 5 * $rng->int(1, 11);
        $raw2 = (int) ceil($dur2 / 60) * $rate;
        $u = static fn(int $n) => bvp_uah($L, $n);
        $spec = [bvp_t($L, "Тариф: {$rate} грн за кожну розпочату годину. Перші 15 хвилин безкоштовно.", "Tariff: UAH {$rate} for every started hour. The first 15 minutes are free."),
            bvp_t($L, 'Денний максимум: ' . $u($cap) . ' — більше за день не беруть.', 'Daily maximum: ' . $u($cap) . ' — never more per day.'),
            bvp_t($L, 'Після оплати є 15 хвилин, щоб виїхати.', 'After paying you have 15 minutes to leave.')];
        $steps = [
            ['id' => 'ticket', 'action' => bvp_t($L, 'Вставляєш квиток', 'You insert your ticket'),
                'els' => ['screen' => bvp_t($L, 'Квиток прочитано', 'Ticket read'), 'time' => bvp_t($L, 'Заїзд ', 'In ') . bvp_hm($in) . ' · ' . bvp_t($L, 'зараз ', 'now ') . bvp_hm($now)],
                'art' => ['ticket' => 'in'],
                'ok' => bvp_t($L, 'Паркомат прочитав квиток і показує час заїзду й поточний час.', 'The station read the ticket and shows the entry time and the current time.')],
            ['id' => 'calc', 'action' => bvp_t($L, 'Паркомат рахує', 'The station calculates'),
                'els' => ['screen' => bvp_t($L, 'Сплатіть', 'Please pay'), 'time' => bvp_hm($in) . ' → ' . bvp_hm($now), 'duration' => bvp_dur($L, $dur),
                    'topay' => bvp_t($L, "{$hours} год × {$rate} = ", "{$hours} h × {$rate} = ") . $u($sum)],
                'art' => ['ticket' => 'in'],
                'ok' => bvp_t($L, 'Від ' . bvp_hm($in) . ' до ' . bvp_hm($now) . ' — ' . bvp_dur($L, $dur) . ". Розпочатих годин {$hours}, тож {$hours} × {$rate} = {$sum} грн.",
                    'From ' . bvp_hm($in) . ' to ' . bvp_hm($now) . ' is ' . bvp_dur($L, $dur) . ". That is {$hours} started hours, so {$hours} × {$rate} = {$sum}.")],
            ['id' => 'pay', 'action' => bvp_t($L, 'Вносиш ' . $u($pay), 'You pay ' . $u($pay)),
                'els' => ['screen' => bvp_t($L, 'Друкуємо квиток…', 'Printing ticket…'), 'topay' => $u($sum), 'paid' => $u($pay), 'change' => $u($pay - $sum)],
                'art' => ['ticket' => 'in', 'coins' => true],
                'ok' => bvp_t($L, "Решта: {$pay} − {$sum} = " . ($pay - $sum) . ' грн.', "Change: {$pay} − {$sum} = " . ($pay - $sum) . '.')],
            ['id' => 'exit', 'action' => bvp_t($L, 'Забираєш квиток', 'You take the ticket'),
                'els' => ['screen' => bvp_t($L, 'Щасливої дороги!', 'Have a good trip!'), 'ticket' => bvp_t($L, 'Оплачено. Виїзд до ', 'Paid. Exit by ') . bvp_hm($exit)],
                'art' => ['ticket' => 'out'],
                'ok' => bvp_t($L, 'Оплачено о ' . bvp_hm($now) . ' + 15 хв = виїзд до ' . bvp_hm($exit) . '.', 'Paid at ' . bvp_hm($now) . ' + 15 min = exit by ' . bvp_hm($exit) . '.')],
            ['id' => 'long', 'action' => bvp_t($L, 'Інше авто стояло цілий день', 'Another car stayed all day'),
                'els' => ['screen' => bvp_t($L, 'Сплатіть', 'Please pay'), 'time' => bvp_hm($in2) . ' → ' . bvp_hm($in2 + $dur2), 'duration' => bvp_dur($L, $dur2),
                    'topay' => $u($cap) . bvp_t($L, ' (денний максимум)', ' (daily maximum)')],
                'art' => ['ticket' => 'in'],
                'ok' => bvp_t($L, 'За годинами вийшло б ' . $u($raw2) . ', але денний максимум — ' . $u($cap) . ', тож правильно ' . $u($cap) . '.', 'By the hour it would be ' . $u($raw2) . ', but the daily maximum is ' . $u($cap) . ', so ' . $u($cap) . ' is correct.')],
        ];

        return ['intro' => bvp_t($L, 'Паркомат біля вокзалу рахує, скільки платити за стоянку. Звір кожне число з тарифом.',
            'The pay station near the station works out the parking fee. Check every number against the tariff.'),
            'spec' => $spec, 'steps' => $steps, 'p' => compact('rate', 'cap', 'in', 'dur', 'now', 'hours', 'sum', 'pay', 'exit', 'in2', 'dur2', 'raw2')];
    },
    'bugs' => [
        'rounding' => ['kind' => 'rounding', 'steps' => ['calc'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $p = $sc['p'];
            $v = $rng->int(0, 2);
            $h = [$p['hours'] - 1, $p['hours'] + 1, round($p['dur'] / 60, 1)][$v];
            $sum = (int) round($h * $p['rate']);
            $hs = $L === 'en' ? str_replace('.', '.', (string) $h) : str_replace('.', ',', (string) $h);
            $bad = bvp_t($L, "{$hs} год × {$p['rate']} = ", "{$hs} h × {$p['rate']} = ") . bvp_uah($L, $sum);

            return ['el' => 'topay', 'set' => ['topay' => $bad],
                'why' => bvp_t($L, 'Стояли ' . bvp_dur($L, $p['dur']) . ". Кожна розпочата година рахується повністю — це {$p['hours']} год, а не {$hs}.",
                    'The car stayed ' . bvp_dur($L, $p['dur']) . ". Every started hour counts in full — that is {$p['hours']} h, not {$hs}."),
                'exp' => bvp_uah($L, $p['sum']), 'act' => bvp_uah($L, $sum)];
        }],
        'duration' => ['kind' => 'calc', 'steps' => ['calc'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $p = $sc['p'];
            $bad = [$p['dur'] - 10, $p['dur'] + 60, $p['dur'] + 20][$rng->int(0, 2)];

            return ['el' => 'duration', 'set' => ['duration' => bvp_dur($L, $bad)],
                'why' => bvp_t($L, 'Від ' . bvp_hm($p['in']) . ' до ' . bvp_hm($p['now']) . ' минуло ' . bvp_dur($L, $p['dur']) . ', а не ' . bvp_dur($L, $bad) . '.',
                    'From ' . bvp_hm($p['in']) . ' to ' . bvp_hm($p['now']) . ' is ' . bvp_dur($L, $p['dur']) . ', not ' . bvp_dur($L, $bad) . '.'),
                'exp' => bvp_dur($L, $p['dur']), 'act' => bvp_dur($L, $bad)];
        }],
        'wrong_change' => ['kind' => 'calc', 'steps' => ['pay'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $p = $sc['p'];
            $right = $p['pay'] - $p['sum'];
            $bad = [$right - $p['rate'], $right + 5, $p['sum']][$rng->int(0, 2)];
            if ($bad === $right || $bad < 0) {
                $bad = $right + 10;
            }

            return ['el' => 'change', 'set' => ['change' => bvp_uah($L, $bad)],
                'why' => bvp_t($L, "Решта: {$p['pay']} − {$p['sum']} = {$right} грн, а не {$bad}.", "Change: {$p['pay']} − {$p['sum']} = {$right}, not {$bad}."),
                'exp' => bvp_uah($L, $right), 'act' => bvp_uah($L, $bad)];
        }],
        'exit_time' => ['kind' => 'mismatch', 'steps' => ['exit'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $p = $sc['p'];
            $bad = [$p['now'] + 5, $p['now'] - 15, $p['now'] + 75][$rng->int(0, 2)];

            return ['el' => 'ticket', 'set' => ['ticket' => bvp_t($L, 'Оплачено. Виїзд до ', 'Paid. Exit by ') . bvp_hm($bad)],
                'why' => bvp_t($L, 'Після оплати о ' . bvp_hm($p['now']) . ' є 15 хвилин — виїзд до ' . bvp_hm($p['exit']) . ', а на квитку ' . bvp_hm($bad) . '.',
                    'After paying at ' . bvp_hm($p['now']) . ' you get 15 minutes — exit by ' . bvp_hm($p['exit']) . ', but the ticket says ' . bvp_hm($bad) . '.'),
                'exp' => bvp_hm($p['exit']), 'act' => bvp_hm($bad)];
        }],
        'cap' => ['kind' => 'limit', 'steps' => ['long'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $p = $sc['p'];
            $v = $rng->int(0, 2);
            $bad = [$p['raw2'], $p['cap'] + $p['rate'], 2 * $p['cap']][$v];

            return ['el' => 'topay', 'set' => ['topay' => bvp_uah($L, $bad)],
                'why' => bvp_t($L, 'Денний максимум — ' . bvp_uah($L, $p['cap']) . ', а паркомат просить ' . bvp_uah($L, $bad) . '. Межа не спрацювала.', 'The daily maximum is ' . bvp_uah($L, $p['cap']) . ', but the station asks ' . bvp_uah($L, $bad) . '. The limit was not applied.'),
                'exp' => bvp_uah($L, $p['cap']), 'act' => bvp_uah($L, $bad)];
        }],
        'freeze' => ['kind' => 'freeze', 'steps' => ['exit'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $v = $rng->int(0, 2);
            $txt = bvp_t($L, ['Друкуємо квиток…', 'Друкуємо квиток… 0%', 'Зачекайте…'][$v], ['Printing ticket…', 'Printing ticket… 0%', 'Please wait…'][$v]);

            return ['el' => 'screen', 'alt' => ['ticket'], 'set' => ['screen' => $txt, 'ticket' => '—'], 'art' => ['ticket' => 'in'],
                'why' => bvp_t($L, 'Гроші внесено, а паркомат застряг на «друкуємо» і квиток не віддає. Без квитка не виїхати.', 'The money is paid, but the station is stuck on “printing” and keeps the ticket. You cannot leave without it.'),
                'exp' => bvp_t($L, 'Оплачено. Виїзд до ', 'Paid. Exit by ') . bvp_hm($sc['p']['exit']), 'act' => $txt];
        }],
        'typo' => ['kind' => 'typo', 'steps' => ['exit', 'ticket'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $v = $rng->int(0, 2);
            $isExit = $sc['steps'][$i]['id'] === 'exit';
            $good = $sc['steps'][$i]['els']['screen'];
            $bad = $isExit ? bvp_t($L, ['Щасливої дорогі!', 'Щасливої доргои!', 'Щаслвої дороги!'][$v], ['Have a good tirp!', 'Hvae a good trip!', 'Have a godo trip!'][$v])
                : bvp_t($L, ['Квиток прочиатно', 'Квиткок прочитано', 'Квиток прочитанно'][$v], ['Ticket raed', 'Tikcet read', 'Ticket reed'][$v]);

            return ['el' => 'screen', 'set' => ['screen' => $bad],
                'why' => bvp_t($L, 'Напис на екрані з помилкою — дрібна, але справжня поломка тексту.', 'The screen text is misspelled — small, but a real text bug.'),
                'exp' => $good, 'act' => $bad];
        }],
    ],
];
