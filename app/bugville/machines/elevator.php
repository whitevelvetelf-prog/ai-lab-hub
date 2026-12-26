<?php

declare(strict_types=1);

/** Апарат «Ліфт»: кнопки поверхів, підсвітка, двері, напрямок, індикатор поверху, вантажопідйомність. */

return [
    'id' => 'elevator',
    'order' => 70,
    'tiers' => ['junior', 'middle', 'senior'],
    'title' => ['uk' => 'Ліфт', 'en' => 'Lift'],
    'teaser' => ['uk' => 'Кнопки, двері й індикатор поверху.', 'en' => 'Buttons, doors and the floor indicator.'],
    'elements' => [
        'floor' => ['uk' => 'Індикатор поверху', 'en' => 'Floor indicator'],
        'arrow' => ['uk' => 'Стрілка напрямку', 'en' => 'Direction arrow'],
        'doors' => ['uk' => 'Двері', 'en' => 'Doors'],
        'button' => ['uk' => 'Підсвічена кнопка', 'en' => 'Lit button'],
        'message' => ['uk' => 'Табличка', 'en' => 'Message panel'],
    ],
    'build' => function (BvRng $rng, string $tier, string $L): array {
        $top = $rng->int(9, 16);
        $from = $rng->int(1, 3);
        $to = $rng->int($from + 4, $top);
        $mid = $rng->int($from + 1, $to - 1);
        $people = $rng->int(2, 4);
        $more = $rng->int(1, 3);
        $max = $rng->pick([6, 8, 10]);
        $op = bvp_t($L, 'Відчинені', 'Open');
        $cl = bvp_t($L, 'Зачинені', 'Closed');
        $closing = bvp_t($L, 'Зачиняються', 'Closing');
        $none = '—';
        $spec = [bvp_t($L, "У будинку поверхи від 1 до {$top}. Ліфт возить до {$max} людей.", "The building has floors 1 to {$top}. The lift carries up to {$max} people."),
            bvp_t($L, 'Натиснута кнопка світиться, доки ліфт не приїде на цей поверх. Під час руху двері зачинені.', 'A pressed button stays lit until the lift arrives at that floor. Doors stay closed while moving.'),
            bvp_t($L, 'Стрілка показує, куди їде ліфт: ▲ угору, ▼ униз.', 'The arrow shows the direction: ▲ up, ▼ down.')];
        $steps = [
            ['id' => 'call', 'action' => bvp_t($L, "Ти на {$from} поверсі, у ліфті вас {$people}. Натискаєш «{$to}»", "You are on floor {$from}, {$people} of you are inside. You press “{$to}”"),
                'els' => ['floor' => (string) $from, 'arrow' => '▲', 'doors' => $closing, 'button' => (string) $to, 'message' => $none],
                'art' => ['doors' => 'closing', 'floor' => $from],
                'ok' => bvp_t($L, "Кнопка «{$to}» світиться, стрілка ▲ (угору, бо {$to} > {$from}), двері зачиняються.", "Button “{$to}” is lit, the arrow is ▲ (up, since {$to} > {$from}), and the doors are closing.")],
            ['id' => 'move', 'action' => bvp_t($L, 'Ліфт їде', 'The lift is moving'),
                'els' => ['floor' => (string) $mid, 'arrow' => '▲', 'doors' => $cl, 'button' => (string) $to, 'message' => $none],
                'art' => ['doors' => 'closed', 'floor' => $mid, 'moving' => true],
                'ok' => bvp_t($L, "Між {$from} і {$to} — поверх {$mid}, їдемо вгору, двері зачинені, кнопка ще світиться.", "Floor {$mid} is between {$from} and {$to}, going up, doors closed, button still lit.")],
            ['id' => 'arrive', 'action' => bvp_t($L, 'Ліфт зупиняється', 'The lift stops'),
                'els' => ['floor' => (string) $to, 'arrow' => $none, 'doors' => $op, 'button' => $none, 'message' => bvp_t($L, "Поверх {$to}", "Floor {$to}")],
                'art' => ['doors' => 'open', 'floor' => $to],
                'ok' => bvp_t($L, "Приїхали на {$to}: двері відчинені, табличка називає поверх, стрілки й підсвітки вже немає.", "Arrived at {$to}: doors open, the panel names the floor, no arrow and the button light is off.")],
            ['id' => 'load', 'action' => bvp_t($L, "Заходять ще {$more} — разом " . ($people + $more), "{$more} more get in — " . ($people + $more) . ' in total'),
                'els' => ['floor' => (string) $to, 'arrow' => $none, 'doors' => $op, 'button' => $none, 'message' => $none],
                'art' => ['doors' => 'open', 'floor' => $to, 'crowd' => $people + $more],
                'ok' => bvp_t($L, 'Усередині ' . ($people + $more) . " людей, а можна до {$max} — перевантаження немає, табличка мовчить.", ($people + $more) . " people inside, up to {$max} allowed — no overload, the panel stays blank.")],
            ['id' => 'down', 'action' => bvp_t($L, 'Натискаєш «1»', 'You press “1”'),
                'els' => ['floor' => (string) $to, 'arrow' => '▼', 'doors' => $closing, 'button' => '1', 'message' => $none],
                'art' => ['doors' => 'closing', 'floor' => $to],
                'ok' => bvp_t($L, 'Кнопка «1» світиться, стрілка ▼ — униз, двері зачиняються.', 'Button “1” is lit, the arrow is ▼ — down, and the doors are closing.')],
        ];

        return ['intro' => bvp_t($L, 'У новій вежі Багвіля поставили ліфт. Покатайся й перевір: кнопки, двері, стрілку й табличку.',
            'A new lift was installed in the Bugville tower. Take a ride and check the buttons, doors, arrow and message panel.'),
            'spec' => $spec, 'steps' => $steps, 'p' => compact('top', 'from', 'to', 'mid', 'people', 'more', 'max', 'op', 'cl')];
    },
    'bugs' => [
        'wrong_floor' => ['kind' => 'mismatch', 'steps' => ['arrive'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $p = $sc['p'];
            $bad = [$p['to'] - 1, $p['to'] + 1, $p['mid']][$rng->int(0, 2)];

            return ['el' => 'floor', 'alt' => ['message'], 'set' => ['floor' => (string) $bad, 'message' => bvp_t($L, "Поверх {$bad}", "Floor {$bad}")], 'art' => ['floor' => $bad],
                'why' => bvp_t($L, "Натискали «{$p['to']}», а ліфт зупинився й відчинив двері на {$bad}.", "You pressed “{$p['to']}”, but the lift stopped and opened at {$bad}."),
                'exp' => (string) $p['to'], 'act' => (string) $bad];
        }],
        'arrow' => ['kind' => 'mismatch', 'steps' => ['move', 'down', 'call'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $down = $sc['steps'][$i]['id'] === 'down';
            $bad = $rng->pick($down ? ['▲', '◀', '—'] : ['▼', '▶', '—']);
            $good = $down ? '▼' : '▲';

            return ['el' => 'arrow', 'set' => ['arrow' => $bad],
                'why' => bvp_t($L, 'Ліфт їде ' . ($down ? 'вниз' : 'вгору') . ", а стрілка показує «{$bad}». Люди на поверхах не зрозуміють, чи сідати.", 'The lift goes ' . ($down ? 'down' : 'up') . ", but the arrow shows “{$bad}”. People on the floors will not know whether to get in."),
                'exp' => $good, 'act' => $bad];
        }],
        'doors_moving' => ['kind' => 'order', 'steps' => ['move'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $bad = $rng->pick([$sc['p']['op'], bvp_t($L, 'Відчиняються', 'Opening'), bvp_t($L, 'Напіввідчинені', 'Half open')]);

            return ['el' => 'doors', 'set' => ['doors' => $bad], 'art' => ['doors' => 'open'],
                'why' => bvp_t($L, "Ліфт рухається, а двері «{$bad}». Це небезпечно: під час руху двері мають бути зачинені.", "The lift is moving, but the doors are “{$bad}”. That is dangerous: doors must be closed while moving."),
                'exp' => $sc['p']['cl'], 'act' => $bad];
        }],
        'stale_button' => ['kind' => 'stale', 'steps' => ['arrive', 'load'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $p = $sc['p'];
            $rng->int(0, 2);

            return ['el' => 'button', 'set' => ['button' => (string) $p['to']],
                'why' => bvp_t($L, "Ліфт уже на {$p['to']}, а кнопка «{$p['to']}» досі світиться. Підсвітка мала згаснути після приїзду.", "The lift is already at {$p['to']}, but button “{$p['to']}” is still lit. The light should go off on arrival."),
                'exp' => '—', 'act' => (string) $p['to']];
        }],
        'no_response' => ['kind' => 'no_response', 'steps' => ['down'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $prev = $sc['steps'][$i - 1]['els'];
            $rng->int(0, 2);

            return ['el' => 'button', 'alt' => ['arrow', 'doors'], 'set' => $prev, 'art' => ['doors' => 'open'],
                'why' => bvp_t($L, 'Натиснули «1» — і нічого: кнопка не світиться, двері відчинені, стрілки немає.', 'You pressed “1” — and nothing: the button is not lit, the doors are open, no arrow.'),
                'exp' => '1', 'act' => '—'];
        }],
        'false_overload' => ['kind' => 'limit', 'steps' => ['load'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $p = $sc['p'];
            $v = $rng->int(0, 2);
            $bad = bvp_t($L, ['Перевантаження! Вийдіть, будь ласка', 'Перевантаження', 'Максимум ' . ($p['people'] + $p['more'] - 1) . ' людей'][$v],
                ['Overload! Please step out', 'Overload', 'Maximum ' . ($p['people'] + $p['more'] - 1) . ' people'][$v]);

            return ['el' => 'message', 'set' => ['message' => $bad],
                'why' => bvp_t($L, 'Усередині ' . ($p['people'] + $p['more']) . " людей, а ліфт возить до {$p['max']}. Перевантаження немає, а табличка кричить, що є — межу порахували неправильно.",
                    ($p['people'] + $p['more']) . " people are inside and the lift carries up to {$p['max']}. There is no overload, yet the panel says there is — the limit is wrong."),
                'exp' => '—', 'act' => $bad];
        }],
        'l10n' => ['kind' => 'l10n', 'steps' => ['arrive'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $v = $rng->int(0, 2);
            $p = $sc['p'];
            $bad = [bvp_t($L, "Floor {$p['to']}", "Поверх {$p['to']}"), bvp_t($L, 'Поверх {n}', 'Floor {n}'), 'lift.arrived'][$v];

            return ['el' => 'message', 'set' => ['message' => $bad],
                'why' => [bvp_t($L, 'Табличка говорить іншою мовою, ніж увесь ліфт.', 'The panel speaks a different language from the rest of the lift.'),
                    bvp_t($L, 'На табличці шаблон «{n}» замість номера поверху.', 'The panel shows the template “{n}” instead of the floor number.'),
                    bvp_t($L, 'На табличці службовий ключ замість тексту.', 'The panel shows an internal key instead of text.')][$v],
                'exp' => bvp_t($L, "Поверх {$p['to']}", "Floor {$p['to']}"), 'act' => $bad];
        }],
    ],
];
