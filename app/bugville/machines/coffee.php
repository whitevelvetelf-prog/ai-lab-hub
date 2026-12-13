<?php

declare(strict_types=1);

/**
 * Апарат «Кавовий автомат» — ЗРАЗОК формату апарата (app/bugville/bv-play-engine.php).
 * Кроки: вибір напою → внесення купюри → «Готувати» → готово (стаканчик, решта) → забрати.
 * Правило детермінованості: спершу $rng (однаково для обох мов), потім тексти через bvp_t().
 */

const BVP_COFFEE_DRINKS = [
    ['Капучино', 'Cappuccino'], ['Американо', 'Americano'], ['Лате', 'Latte'], ['Какао', 'Cocoa'],
    ['Еспресо', 'Espresso'], ['Гарячий шоколад', 'Hot chocolate'], ['Чай з лимоном', 'Lemon tea'], ['Флет вайт', 'Flat white'],
];

return [
    'id' => 'coffee',
    'order' => 10,
    'tiers' => ['junior', 'middle', 'senior'],
    'title' => ['uk' => 'Кавовий автомат', 'en' => 'Coffee machine'],
    'teaser' => ['uk' => 'Напій, ціна, решта і стаканчик.', 'en' => 'A drink, a price, change and a cup.'],
    'elements' => [
        'screen' => ['uk' => 'Екран', 'en' => 'Screen'],
        'price' => ['uk' => 'Ціна', 'en' => 'Price'],
        'paid' => ['uk' => 'Внесено', 'en' => 'Paid'],
        'change' => ['uk' => 'Решта', 'en' => 'Change'],
        'cup' => ['uk' => 'Віконце видачі', 'en' => 'Cup slot'],
    ],
    'build' => function (BvRng $rng, string $tier, string $L): array {
        $idx = array_slice($rng->shuffle(array_keys(BVP_COFFEE_DRINKS)), 0, 3);
        $menu = [];
        foreach ($idx as $k) {
            $menu[] = ['d' => $k, 'price' => 5 * $rng->int(5, 13)];
        }
        if ($menu[1]['price'] === $menu[0]['price']) {
            $menu[1]['price'] += 5;
        }
        $choice = $rng->int(0, 2);
        $price = $menu[$choice]['price'];
        $note = $rng->pick(array_values(array_filter([50, 100, 200], static fn($n) => $n > $price)));
        $name = static fn(int $k) => BVP_COFFEE_DRINKS[$k][$L === 'en' ? 1 : 0];
        $drink = $name($menu[$choice]['d']);
        $u = static fn(int $n) => bvp_uah($L, $n);
        $spec = [bvp_t($L, 'Меню: ', 'Menu: ') . implode(', ', array_map(static fn($m) => $name($m['d']) . ' — ' . $u($m['price']), $menu)) . '.',
            bvp_t($L, 'Автомат приймає купюри 50, 100 і 200 грн і видає решту.', 'The machine takes UAH 50, 100 and 200 notes and gives change.'),
            bvp_t($L, 'Порядок: обрати напій → внести гроші → «Готувати» → забрати напій і решту.', 'Order: choose a drink → pay → “Brew” → take the drink and change.')];
        $none = '—';
        $steps = [
            ['id' => 'select', 'action' => bvp_t($L, "Натискаєш «{$drink}»", "You press “{$drink}”"),
                'els' => ['screen' => "{$drink} — " . $u($price), 'price' => $u($price), 'paid' => $u(0), 'change' => $none, 'cup' => $none],
                'art' => ['cup' => 'none', 'lit' => $choice],
                'ok' => bvp_t($L, "На екрані обраний напій і його ціна з меню: {$u($price)}.", "The screen shows the chosen drink and its menu price: {$u($price)}.")],
            ['id' => 'pay', 'action' => bvp_t($L, "Вносиш купюру {$u($note)}", "You insert a {$u($note)} note"),
                'els' => ['screen' => bvp_t($L, "Внесено {$u($note)}. Натисніть «Готувати»", "Paid {$u($note)}. Press “Brew”"), 'price' => $u($price), 'paid' => $u($note), 'change' => $none, 'cup' => $none],
                'art' => ['cup' => 'none', 'note' => true],
                'ok' => bvp_t($L, "Лічильник «Внесено» показує саме ту суму, яку ти вніс(ла): {$u($note)}.", "The “Paid” counter shows exactly what you inserted: {$u($note)}.")],
            ['id' => 'brew', 'action' => bvp_t($L, 'Натискаєш «Готувати»', 'You press “Brew”'),
                'els' => ['screen' => bvp_t($L, 'Готуємо: ' . mb_strtolower($drink) . '…', 'Brewing: ' . mb_strtolower($drink) . '…'), 'price' => $u($price), 'paid' => $u($note), 'change' => $none,
                    'cup' => bvp_t($L, 'Порожній стаканчик', 'Empty cup')],
                'art' => ['cup' => 'empty', 'steam' => true],
                'ok' => bvp_t($L, 'Спершу автомат ставить порожній стаканчик і пише, що готує. Решту дають наприкінці.', 'First the machine puts an empty cup and says it is brewing. Change comes at the end.')],
            ['id' => 'ready', 'action' => bvp_t($L, 'Чекаєш, поки напій буде готовий', 'You wait for the drink'),
                'els' => ['screen' => bvp_t($L, 'Готово! Заберіть напій і решту', 'Ready! Take your drink and change'), 'price' => $u($price), 'paid' => $u($note),
                    'change' => $u($note - $price), 'cup' => $drink],
                'art' => ['cup' => 'full', 'coins' => true],
                'ok' => bvp_t($L, "Решта правильна: {$note} − {$price} = " . ($note - $price) . " грн, і в стаканчику саме «{$drink}».",
                    "The change is right: {$note} − {$price} = " . ($note - $price) . ", and the cup holds “{$drink}”.")],
            ['id' => 'take', 'action' => bvp_t($L, 'Забираєш стаканчик і решту', 'You take the cup and the change'),
                'els' => ['screen' => bvp_t($L, 'Дякуємо! Смачного', 'Thank you! Enjoy'), 'price' => $none, 'paid' => $u(0), 'change' => $u(0), 'cup' => $none],
                'art' => ['cup' => 'none'],
                'ok' => bvp_t($L, 'Коли все забрали, лічильники обнуляються, а екран прощається — автомат готовий до наступного покупця.',
                    'Once everything is taken, the counters reset and the screen says goodbye — ready for the next customer.')],
        ];

        return ['intro' => bvp_t($L, 'Автомат у холі Багвіля варить напої. Пройди покупку крок за кроком і стеж, чи все так, як написано в правилах.',
            'This machine in the Bugville hall makes drinks. Go through a purchase step by step and check that everything matches the rules.'),
            'spec' => $spec, 'steps' => $steps, 'p' => ['price' => $price, 'note' => $note, 'drink' => $drink, 'menu' => $menu, 'choice' => $choice]];
    },
    'bugs' => [
        'wrong_price' => ['kind' => 'mismatch', 'steps' => ['select'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $p = $sc['p'];
            $v = $rng->int(0, 2);
            $other = $p['menu'][($p['choice'] + 1) % 3]['price'];
            $bad = [$p['price'] + 5, max(5, $p['price'] - 5), $other === $p['price'] ? $p['price'] + 10 : $other][$v];
            $u = static fn(int $n) => bvp_uah($L, $n);

            return ['el' => 'price', 'set' => ['price' => $u($bad), 'screen' => $p['drink'] . ' — ' . $u($bad)],
                'why' => bvp_t($L, "У меню «{$p['drink']}» коштує {$u($p['price'])}, а автомат просить {$u($bad)}. Ціна має збігатися з меню.",
                    "On the menu “{$p['drink']}” costs {$u($p['price'])}, but the machine asks {$u($bad)}. The price must match the menu."),
                'exp' => $u($p['price']), 'act' => $u($bad)];
        }],
        'stale_paid' => ['kind' => 'stale', 'steps' => ['pay', 'take'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $p = $sc['p'];
            $u = static fn(int $n) => bvp_uah($L, $n);
            if ($sc['steps'][$i]['id'] === 'take') {
                $v = $rng->int(0, 1);
                $el = $v === 0 ? 'change' : 'paid';
                $val = $v === 0 ? $u($p['note'] - $p['price']) : $u($p['note']);

                return ['el' => $el, 'set' => [$el => $val],
                    'why' => bvp_t($L, "Решту вже забрали, а «" . ($v === 0 ? 'Решта' : 'Внесено') . "» досі показує {$val}. Наступний покупець подумає, що гроші ще в автоматі.",
                        "The change was already taken, but “" . ($v === 0 ? 'Change' : 'Paid') . "” still shows {$val}. The next customer will think the money is still there."),
                    'exp' => $u(0), 'act' => $val];
            }
            $v = $rng->int(0, 1);
            if ($v === 0) {
                return ['el' => 'paid', 'set' => ['paid' => $u(0)],
                    'why' => bvp_t($L, "Ти вніс(ла) {$u($p['note'])}, а лічильник «Внесено» лишився на 0. Він мав оновитися.", "You inserted {$u($p['note'])}, but the “Paid” counter stayed at 0. It should have updated."),
                    'exp' => $u($p['note']), 'act' => $u(0)];
            }

            return ['el' => 'screen', 'set' => ['screen' => $p['drink'] . ' — ' . $u($p['price'])],
                'why' => bvp_t($L, 'Гроші внесено, а екран досі показує меню, ніби нічого не сталося. Він мав написати, скільки внесено, і що робити далі.',
                    'Money is in, but the screen still shows the menu as if nothing happened. It should say how much was paid and what to do next.'),
                'exp' => bvp_t($L, "Внесено {$u($p['note'])}", "Paid {$u($p['note'])}"), 'act' => $p['drink'] . ' — ' . $u($p['price'])];
        }],
        'wrong_change' => ['kind' => 'calc', 'steps' => ['ready'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $p = $sc['p'];
            $right = $p['note'] - $p['price'];
            $v = $rng->int(0, 2);
            $bad = [$right - 5, $right + 10, $p['price']][$v];
            if ($bad === $right || $bad < 0) {
                $bad = $right + 5;
            }
            $u = static fn(int $n) => bvp_uah($L, $n);

            return ['el' => 'change', 'set' => ['change' => $u($bad)],
                'why' => bvp_t($L, "Решта має бути {$p['note']} − {$p['price']} = {$right} грн, а автомат дав {$u($bad)}.", "Change should be {$p['note']} − {$p['price']} = {$right}, but the machine gave {$u($bad)}."),
                'exp' => $u($right), 'act' => $u($bad)];
        }],
        'wrong_drink' => ['kind' => 'mismatch', 'steps' => ['ready'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $p = $sc['p'];
            $others = array_values(array_filter(array_keys(BVP_COFFEE_DRINKS), static fn($k) => $k !== $p['menu'][$p['choice']]['d']));
            $k = $rng->pick($others);
            $bad = BVP_COFFEE_DRINKS[$k][$L === 'en' ? 1 : 0];

            return ['el' => 'cup', 'set' => ['cup' => $bad],
                'why' => bvp_t($L, "Обрано «{$p['drink']}», а в стаканчику — «{$bad}». Отримати треба те, що обрали.", "You chose “{$p['drink']}”, but the cup holds “{$bad}”. You must get what you chose."),
                'exp' => $p['drink'], 'act' => $bad];
        }],
        'typo' => ['kind' => 'typo', 'steps' => ['ready', 'pay'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $v = $rng->int(0, 2);
            $u = static fn(int $n) => bvp_uah($L, $n);
            if ($sc['steps'][$i]['id'] === 'pay') {
                $good = bvp_t($L, "Внесено {$u($sc['p']['note'])}. Натисніть «Готувати»", "Paid {$u($sc['p']['note'])}. Press “Brew”");
                $bad = bvp_t($L, ["Внсено {$u($sc['p']['note'])}. Натисніть «Готувати»", "Внесено {$u($sc['p']['note'])}. Натисніть «Готвати»", "Внесено {$u($sc['p']['note'])}. Натиснітт «Готувати»"][$v],
                    ["Piad {$u($sc['p']['note'])}. Press “Brew”", "Paid {$u($sc['p']['note'])}. Press “Brwe”", "Paid {$u($sc['p']['note'])}. Prees “Brew”"][$v]);
            } else {
                $good = bvp_t($L, 'Готово! Заберіть напій і решту', 'Ready! Take your drink and change');
                $bad = bvp_t($L, ['Готово! Заберіть напйо і решту', 'Готово! Забреіть напій і решту', 'Готово! Заберіть напій і решут'][$v],
                    ['Ready! Take yuor drink and change', 'Raedy! Take your drink and change', 'Ready! Take your drnik and change'][$v]);
            }

            return ['el' => 'screen', 'set' => ['screen' => $bad],
                'why' => bvp_t($L, 'На екрані слово з помилкою. Здається дрібницею, але люди перестають довіряти апарату, а слово може стати незрозумілим.',
                    'A word on the screen is misspelled. It looks small, but people stop trusting the machine, and the word may become unclear.'),
                'exp' => $good, 'act' => $bad];
        }],
        'freeze' => ['kind' => 'freeze', 'steps' => ['ready'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $p = $sc['p'];
            $v = $rng->int(0, 2);
            $txt = bvp_t($L, ['Готуємо: ' . mb_strtolower($p['drink']) . '…', 'Готуємо… 99%', 'Зачекайте…'][$v], ['Brewing: ' . mb_strtolower($p['drink']) . '…', 'Brewing… 99%', 'Please wait…'][$v]);

            return ['el' => 'screen', 'alt' => ['cup', 'change'], 'set' => ['screen' => $txt, 'cup' => bvp_t($L, 'Порожній стаканчик', 'Empty cup'), 'change' => '—'], 'art' => ['cup' => 'empty', 'steam' => false, 'coins' => false],
                'why' => bvp_t($L, 'Час минув, а автомат так і стоїть на екрані «готуємо»: стаканчик порожній, решти немає. Він завис.',
                    'Time has passed, but the machine is still on the “brewing” screen: the cup is empty and there is no change. It froze.'),
                'exp' => bvp_t($L, 'Готово! Заберіть напій і решту', 'Ready! Take your drink and change'), 'act' => $txt];
        }],
        'no_response' => ['kind' => 'no_response', 'steps' => ['brew'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $prev = $sc['steps'][$i - 1];
            $rng->int(0, 2);

            return ['el' => 'screen', 'alt' => ['cup'], 'set' => $prev['els'], 'art' => ['cup' => 'none', 'steam' => false],
                'why' => bvp_t($L, 'Ти натиснув(ла) «Готувати», а нічого не змінилося: той самий екран, стаканчика немає. Кнопка не спрацювала.',
                    'You pressed “Brew”, but nothing changed: the same screen and no cup. The button did not work.'),
                'exp' => bvp_t($L, 'Готуємо…', 'Brewing…'), 'act' => $prev['els']['screen']];
        }],
        'order' => ['kind' => 'order', 'steps' => ['brew'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $p = $sc['p'];
            $v = $rng->int(0, 2);
            $u = static fn(int $n) => bvp_uah($L, $n);
            if ($v === 0) {
                return ['el' => 'change', 'set' => ['change' => $u($p['note'] - $p['price'])], 'art' => ['coins' => true],
                    'why' => bvp_t($L, 'Решту видано ще до того, як напій приготовано. За правилами решта — наприкінці: якщо напій не вийде, гроші мають повернутися повністю.',
                        'Change came out before the drink was made. By the rules change comes at the end: if the drink fails, all the money must come back.'),
                    'exp' => '—', 'act' => $u($p['note'] - $p['price'])];
            }
            if ($v === 1) {
                return ['el' => 'cup', 'set' => ['cup' => $p['drink']], 'art' => ['cup' => 'full'],
                    'why' => bvp_t($L, 'Екран пише «готуємо», а напій уже в стаканчику. Стани переплутано: спершу порожній стаканчик, потім напій.',
                        'The screen says “brewing” but the drink is already in the cup. States are mixed up: first an empty cup, then the drink.'),
                    'exp' => bvp_t($L, 'Порожній стаканчик', 'Empty cup'), 'act' => $p['drink']];
            }
            $bad = bvp_t($L, 'Дякуємо! Смачного', 'Thank you! Enjoy');

            return ['el' => 'screen', 'set' => ['screen' => $bad],
                'why' => bvp_t($L, 'Автомат одразу прощається, хоча напій ще не готовий. Це екран останнього кроку — він показався зарано.',
                    'The machine says goodbye right away, though the drink is not ready. That is the last step’s screen — it showed up too early.'),
                'exp' => bvp_t($L, 'Готуємо…', 'Brewing…'), 'act' => $bad];
        }],
        'l10n' => ['kind' => 'l10n', 'steps' => ['take'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $v = $rng->int(0, 2);
            $bad = $L === 'en' ? ['Дякуємо! Смачного', 'Thank you! {drink_name}', 'MSG_THANK_YOU'][$v] : ['Thank you! Enjoy', 'Дякуємо! {drink_name}', 'MSG_THANK_YOU'][$v];
            $why = $v === 1 ? bvp_t($L, 'На екрані шаблон «{drink_name}» замість назви напою: текст не дозаповнили.', 'The screen shows the template “{drink_name}” instead of the drink name: the text was not filled in.')
                : ($v === 2 ? bvp_t($L, 'Замість тексту — службовий ключ «MSG_THANK_YOU». Для людей його мали замінити перекладом.', 'Instead of text there is an internal key “MSG_THANK_YOU”. It should have been replaced with a translation.')
                    : bvp_t($L, 'Увесь автомат українською, а тут раптом англійська. Текст забули перекласти.', 'The whole machine is in English, and suddenly this is Ukrainian. Someone forgot to translate it.'));

            return ['el' => 'screen', 'set' => ['screen' => $bad], 'why' => $why, 'exp' => bvp_t($L, 'Дякуємо! Смачного', 'Thank you! Enjoy'), 'act' => $bad];
        }],
    ],
];
