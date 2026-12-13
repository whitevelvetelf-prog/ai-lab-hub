<?php

declare(strict_types=1);

/** Апарат «Автомат зі снеками» (дитячий): код комірки, ціна, залишок, видача, решта, неіснуючий код і порожня комірка. */

const BVP_SNACKS = [
    ['Чипси', 'Crisps'], ['Сік', 'Juice'], ['Батончик', 'Snack bar'], ['Горішки', 'Nuts'], ['Печиво', 'Cookies'],
    ['Яблучні чипси', 'Apple chips'], ['Вода', 'Water'], ['Вафлі', 'Wafers'], ['Йогурт', 'Yogurt'],
];

return [
    'id' => 'snack',
    'order' => 20,
    'tiers' => ['junior', 'middle', 'senior'],
    'title' => ['uk' => 'Автомат зі смаколиками', 'en' => 'Snack machine'],
    'teaser' => ['uk' => 'Код комірки, залишок і видача.', 'en' => 'Slot code, stock count and delivery.'],
    'elements' => [
        'display' => ['uk' => 'Табло', 'en' => 'Display'],
        'price' => ['uk' => 'Ціна', 'en' => 'Price'],
        'balance' => ['uk' => 'Внесено', 'en' => 'Paid'],
        'stock' => ['uk' => 'Залишок у комірці', 'en' => 'Items left in slot'],
        'change' => ['uk' => 'Решта', 'en' => 'Change'],
        'tray' => ['uk' => 'Лоток', 'en' => 'Tray'],
    ],
    'build' => function (BvRng $rng, string $tier, string $L): array {
        $codes = ['A1', 'A2', 'A3', 'B1', 'B2', 'B3', 'C1', 'C2', 'C3'];
        $items = $rng->shuffle(array_keys(BVP_SNACKS));
        $cells = $rng->shuffle($codes);
        $buy = ['code' => $cells[0], 'item' => $items[0], 'price' => $rng->int(12, 39), 'stock' => $rng->int(3, 7)];
        $other = ['code' => $cells[1], 'item' => $items[1], 'price' => $rng->int(12, 39), 'stock' => $rng->int(2, 6)];
        $empty = ['code' => $cells[2], 'item' => $items[2], 'price' => $rng->int(12, 39), 'stock' => 0];
        $pay = $rng->pick(array_values(array_filter([20, 50, 100], static fn($n) => $n > $buy['price'])));
        $ghost = $rng->pick(['D4', 'D9', 'E1', 'F7']);
        $nm = static fn(int $k) => BVP_SNACKS[$k][$L === 'en' ? 1 : 0];
        $u = static fn(int $n) => bvp_uah($L, $n);
        $item = $nm($buy['item']);
        $spec = [];
        foreach ([$buy, $other, $empty] as $c) {
            $spec[] = "{$c['code']} — " . $nm($c['item']) . ', ' . $u($c['price']) . bvp_t($L, ", у комірці: {$c['stock']} шт.", ", in slot: {$c['stock']}");
        }
        $spec[] = bvp_t($L, 'Комірки: від A1 до C3. Інших кодів немає — автомат має відповісти «Немає такого коду».', 'Slots go from A1 to C3. There are no other codes — the machine must answer “No such code”.');
        $spec[] = bvp_t($L, 'Порожню комірку (0 шт.) продавати не можна. Після покупки залишок зменшується на 1.', 'An empty slot (0 left) must not be sold. After a purchase the count drops by 1.');
        $steps = [
            ['id' => 'code', 'action' => bvp_t($L, "Набираєш код {$buy['code']}", "You type code {$buy['code']}"),
                'els' => ['display' => "{$buy['code']}: {$item}", 'price' => $u($buy['price']), 'balance' => $u(0), 'stock' => (string) $buy['stock'], 'tray' => '—'],
                'art' => ['lit' => $buy['code']],
                'ok' => bvp_t($L, "Табло показує код і товар з комірки {$buy['code']}, ціна — як у правилах: {$u($buy['price'])}.", "The display shows the code and the item in {$buy['code']}, and the price matches the rules: {$u($buy['price'])}.")],
            ['id' => 'pay', 'action' => bvp_t($L, "Вкидаєш {$u($pay)}", "You put in {$u($pay)}"),
                'els' => ['display' => bvp_t($L, "Внесено {$u($pay)}", "Paid {$u($pay)}"), 'price' => $u($buy['price']), 'balance' => $u($pay), 'stock' => (string) $buy['stock'], 'tray' => '—'],
                'art' => ['coin' => true],
                'ok' => bvp_t($L, "«Внесено» показує {$u($pay)} — стільки, скільки ти вкинув(ла).", "“Paid” shows {$u($pay)} — exactly what you put in.")],
            ['id' => 'drop', 'action' => bvp_t($L, 'Автомат видає товар', 'The machine drops the item'),
                'els' => ['display' => bvp_t($L, 'Заберіть товар і решту', 'Take your item and change'), 'price' => $u($buy['price']), 'balance' => $u(0),
                    'stock' => (string) ($buy['stock'] - 1), 'change' => $u($pay - $buy['price']), 'tray' => $item],
                'art' => ['drop' => true],
                'ok' => bvp_t($L, "У лотку «{$item}», решта {$pay} − {$buy['price']} = " . ($pay - $buy['price']) . " грн, а залишок зменшився з {$buy['stock']} до " . ($buy['stock'] - 1) . '.',
                    "The tray has “{$item}”, change is {$pay} − {$buy['price']} = " . ($pay - $buy['price']) . ", and the count dropped from {$buy['stock']} to " . ($buy['stock'] - 1) . '.')],
            ['id' => 'ghost', 'action' => bvp_t($L, "Набираєш код {$ghost} — такої комірки немає", "You type code {$ghost} — there is no such slot"),
                'els' => ['display' => bvp_t($L, 'Немає такого коду', 'No such code'), 'price' => '—', 'balance' => $u(0), 'stock' => '—', 'tray' => '—'],
                'art' => [],
                'ok' => bvp_t($L, "Коду {$ghost} немає, і автомат чесно про це каже, нічого не продаючи.", "Code {$ghost} does not exist, and the machine honestly says so without selling anything.")],
            ['id' => 'empty', 'action' => bvp_t($L, "Набираєш код {$empty['code']} — там 0 шт.", "You type code {$empty['code']} — it has 0 left"),
                'els' => ['display' => bvp_t($L, 'Товар закінчився', 'Sold out'), 'price' => $u($empty['price']), 'balance' => $u(0), 'stock' => '0', 'tray' => '—'],
                'art' => ['lit' => $empty['code']],
                'ok' => bvp_t($L, 'Комірка порожня, тож автомат пише «закінчився» і не бере грошей.', 'The slot is empty, so the machine says “sold out” and takes no money.')],
        ];

        return ['intro' => bvp_t($L, 'Яскравий автомат біля школи продає смаколики. Купи один товар, а потім перевір, як він поводиться з дивними кодами.',
            'A bright machine near the school sells snacks. Buy one item, then check how it handles odd codes.'),
            'spec' => $spec, 'steps' => $steps, 'p' => ['buy' => $buy, 'other' => $other, 'empty' => $empty, 'pay' => $pay, 'ghost' => $ghost, 'item' => $item]];
    },
    'bugs' => [
        'wrong_price' => ['kind' => 'mismatch', 'steps' => ['code'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $b = $sc['p']['buy'];
            $bad = [$b['price'] + 2, $sc['p']['other']['price'] === $b['price'] ? $b['price'] + 5 : $sc['p']['other']['price'], $b['price'] * 10][$rng->int(0, 2)];
            $u = static fn(int $n) => bvp_uah($L, $n);

            return ['el' => 'price', 'set' => ['price' => $u($bad)],
                'why' => bvp_t($L, "За правилами в {$b['code']} ціна {$u($b['price'])}, а табло просить {$u($bad)}.", "By the rules {$b['code']} costs {$u($b['price'])}, but the display asks {$u($bad)}."),
                'exp' => $u($b['price']), 'act' => $u($bad)];
        }],
        'no_response' => ['kind' => 'no_response', 'steps' => ['code'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $txt = bvp_t($L, ['Наберіть код', 'Наберіть код…', 'Оберіть товар'][$rng->int(0, 2)], ['Enter a code', 'Enter a code…', 'Choose an item'][$rng->int(0, 2)]);

            return ['el' => 'display', 'alt' => ['price'], 'set' => ['display' => $txt, 'price' => '—', 'stock' => '—'], 'art' => ['lit' => ''],
                'why' => bvp_t($L, 'Ти набрав(ла) код, а табло так і просить «набрати код»: клавіші не спрацювали.', 'You typed a code, but the display still asks you to enter one: the keys did not work.'),
                'exp' => "{$sc['p']['buy']['code']}: {$sc['p']['item']}", 'act' => $txt];
        }],
        'stale' => ['kind' => 'stale', 'steps' => ['drop'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $b = $sc['p']['buy'];
            $v = $rng->int(0, 2);
            $u = static fn(int $n) => bvp_uah($L, $n);
            if ($v === 0) {
                return ['el' => 'stock', 'set' => ['stock' => (string) $b['stock']],
                    'why' => bvp_t($L, "Товар видано, а залишок досі {$b['stock']}. Має стати " . ($b['stock'] - 1) . ', інакше автомат «продасть» те, чого вже немає.',
                        "The item came out, but the count is still {$b['stock']}. It should be " . ($b['stock'] - 1) . ', otherwise the machine will “sell” items it no longer has.'),
                    'exp' => (string) ($b['stock'] - 1), 'act' => (string) $b['stock']];
            }
            if ($v === 1) {
                return ['el' => 'balance', 'set' => ['balance' => $u($sc['p']['pay'])],
                    'why' => bvp_t($L, "Покупку завершено, решту видано, а «Внесено» досі {$u($sc['p']['pay'])}. Після покупки мало стати 0.",
                        "The purchase is done and change is out, but “Paid” still says {$u($sc['p']['pay'])}. It should be 0 after the purchase."),
                    'exp' => $u(0), 'act' => $u($sc['p']['pay'])];
            }
            $bad = bvp_t($L, "Внесено {$u($sc['p']['pay'])}", "Paid {$u($sc['p']['pay'])}");

            return ['el' => 'display', 'set' => ['display' => $bad],
                'why' => bvp_t($L, 'Товар уже в лотку, а табло показує старий напис. Воно мало попросити забрати товар і решту.', 'The item is in the tray, but the display shows the old text. It should ask you to take the item and change.'),
                'exp' => bvp_t($L, 'Заберіть товар і решту', 'Take your item and change'), 'act' => $bad];
        }],
        'wrong_item' => ['kind' => 'mismatch', 'steps' => ['drop'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $k = $rng->pick(array_values(array_filter(array_keys(BVP_SNACKS), static fn($k) => $k !== $sc['p']['buy']['item'])));
            $bad = BVP_SNACKS[$k][$L === 'en' ? 1 : 0];

            return ['el' => 'tray', 'set' => ['tray' => $bad],
                'why' => bvp_t($L, "Набрано {$sc['p']['buy']['code']} — «{$sc['p']['item']}», а в лотку «{$bad}». Автомат видав не з тієї комірки.", "You chose {$sc['p']['buy']['code']} — “{$sc['p']['item']}”, but the tray has “{$bad}”. It dropped from the wrong slot."),
                'exp' => $sc['p']['item'], 'act' => $bad];
        }],
        'wrong_change' => ['kind' => 'calc', 'steps' => ['drop'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $p = $sc['p'];
            $right = $p['pay'] - $p['buy']['price'];
            $bad = [$right - 1, $right + 10, $right - 10][$rng->int(0, 2)];
            if ($bad < 0) {
                $bad = $right + 2;
            }
            $u = static fn(int $n) => bvp_uah($L, $n);

            return ['el' => 'change', 'set' => ['change' => $u($bad)],
                'why' => bvp_t($L, "Решта: {$p['pay']} − {$p['buy']['price']} = {$right} грн, а не {$u($bad)}.", "Change: {$p['pay']} − {$p['buy']['price']} = {$right}, not {$u($bad)}."),
                'exp' => $u($right), 'act' => $u($bad)];
        }],
        'ghost_code' => ['kind' => 'limit', 'steps' => ['ghost'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $g = $sc['p']['ghost'];
            $v = $rng->int(0, 2);
            $bad = bvp_t($L, ["{$g}: вкиньте гроші", "{$g}: 0 грн", "{$g}: видаємо…"][$v], ["{$g}: insert money", "{$g}: UAH 0", "{$g}: dispensing…"][$v]);

            return ['el' => 'display', 'alt' => ['price'], 'set' => ['display' => $bad, 'price' => $v === 1 ? bvp_uah($L, 0) : '—'],
                'why' => bvp_t($L, "Комірки {$g} немає, а автомат поводиться так, ніби вона є. Він мав відповісти «Немає такого коду».", "Slot {$g} does not exist, but the machine acts as if it does. It should answer “No such code”."),
                'exp' => bvp_t($L, 'Немає такого коду', 'No such code'), 'act' => $bad];
        }],
        'sell_empty' => ['kind' => 'limit', 'steps' => ['empty'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $e = $sc['p']['empty'];
            $v = $rng->int(0, 2);
            $nm = BVP_SNACKS[$e['item']][$L === 'en' ? 1 : 0];
            $set = [['display' => bvp_t($L, 'Вкиньте гроші', 'Insert money')], ['stock' => '-1', 'display' => bvp_t($L, 'Заберіть товар', 'Take your item')], ['display' => bvp_t($L, "Видаємо: {$nm}", "Dispensing: {$nm}")]][$v];
            $el = $v === 1 ? 'stock' : 'display';

            return ['el' => $el, 'alt' => ['display', 'stock'], 'set' => $set,
                'why' => bvp_t($L, "У комірці {$e['code']} нуль товарів, а автомат готовий продати. Він мав сказати «Товар закінчився».", "Slot {$e['code']} has zero items, but the machine is ready to sell. It should say “Sold out”."),
                'exp' => bvp_t($L, 'Товар закінчився', 'Sold out'), 'act' => (string) reset($set)];
        }],
        'typo' => ['kind' => 'typo', 'steps' => ['empty', 'ghost'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $v = $rng->int(0, 2);
            $isEmpty = $sc['steps'][$i]['id'] === 'empty';
            $good = $isEmpty ? bvp_t($L, 'Товар закінчився', 'Sold out') : bvp_t($L, 'Немає такого коду', 'No such code');
            $bad = $isEmpty ? bvp_t($L, ['Товар закінчивя', 'Товар закінчилвся', 'Товар закнічився'][$v], ['Sodl out', 'Sold uot', 'Sould out'][$v])
                : bvp_t($L, ['Немає такго коду', 'Немає такого коуд', 'Нема такого коду'][$v], ['No such cdoe', 'No sucj code', 'No such coed'][$v]);

            return ['el' => 'display', 'set' => ['display' => $bad],
                'why' => bvp_t($L, 'Напис на табло з помилкою. Діти, які вчаться читати, можуть його не зрозуміти.', 'The display text has a mistake. Children who are learning to read may not understand it.'),
                'exp' => $good, 'act' => $bad];
        }],
    ],
];
