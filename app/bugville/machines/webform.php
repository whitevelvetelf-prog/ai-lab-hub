<?php

declare(strict_types=1);

/**
 * Апарат «Форма на сайті» (лише Middle і Senior — перехід від «залізних» апаратів до вебу): замовлення листівок —
 * ім'я, пошта (неправильна, потім правильна), пароль (коротший за правило), кількість × ціна, «Замовити».
 */

const BVP_FORM_NAMES = [['Оля', 'Olia', 'olia'], ['Тарас', 'Taras', 'taras'], ['Ніна', 'Nina', 'nina'], ['Марко', 'Marko', 'marko'], ['Злата', 'Zlata', 'zlata']];

return [
    'id' => 'webform',
    'order' => 80,
    'tiers' => ['middle', 'senior'],
    'title' => ['uk' => 'Форма замовлення на сайті', 'en' => 'Website order form'],
    'teaser' => ['uk' => 'Поля, перевірки, сума і підтвердження.', 'en' => 'Fields, checks, total and confirmation.'],
    'elements' => [
        'field' => ['uk' => 'Поле', 'en' => 'Field'],
        'error' => ['uk' => 'Підказка під полем', 'en' => 'Message under the field'],
        'total' => ['uk' => 'Сума', 'en' => 'Total'],
        'button' => ['uk' => 'Кнопка', 'en' => 'Button'],
        'result' => ['uk' => 'Повідомлення', 'en' => 'Confirmation'],
    ],
    'build' => function (BvRng $rng, string $tier, string $L): array {
        $who = $rng->pick(BVP_FORM_NAMES);
        $name = $L === 'en' ? $who[1] : $who[0];
        $user = $who[2];
        $bad = $rng->pick(["{$user}@mail", "{$user}.mail.com", "{$user}@@mail.com", "{$user} @mail.com"]);
        $good = $user . '@' . $rng->pick(['mail.com', 'post.ua', 'example.org']);
        $minLen = $rng->pick([8, 10]);
        $pass = substr($rng->pick(['sunflower', 'rainbow12', 'kitten77', 'bugville']), 0, $rng->int(5, $minLen - 2));
        $qty = $rng->int(2, 6);
        $price = 5 * $rng->int(3, 12);
        $order = $rng->int(1000, 9899);
        $u = static fn(int $n) => bvp_uah($L, $n);
        $btn = bvp_t($L, 'Замовити', 'Order');
        $dots = str_repeat('•', strlen($pass));
        $passErr = bvp_t($L, "Пароль: щонайменше {$minLen} символів", "Password: at least {$minLen} characters");
        $done = bvp_t($L, "Замовлення №{$order} прийнято. Лист надіслано на {$good}", "Order #{$order} accepted. Email sent to {$good}");
        $spec = [bvp_t($L, 'Пошта має вигляд «ім’я@домен.зона», без пробілів і з одним «@».', 'An email looks like “name@domain.zone”, with no spaces and exactly one “@”.'),
            bvp_t($L, "Пароль — щонайменше {$minLen} символів, на екрані — лише крапки.", "Password — at least {$minLen} characters, shown only as dots."),
            bvp_t($L, 'Листівка коштує ' . $u($price) . '. Сума = кількість × ціна. Після «Замовити» — одне замовлення й лист на вказану пошту.', 'A postcard costs ' . $u($price) . '. Total = quantity × price. After “Order” — one order and an email to the address given.')];
        $steps = [
            ['id' => 'name', 'action' => bvp_t($L, "Вводиш ім'я «{$name}»", "You type the name “{$name}”"),
                'els' => ['field' => bvp_t($L, "Ім'я: {$name}", "Name: {$name}"), 'error' => '—', 'button' => $btn], 'art' => ['row' => 1],
                'ok' => bvp_t($L, "Ім'я заповнене, і форма його прийняла без помилки.", 'The name is filled in and the form accepted it without an error.')],
            ['id' => 'email_bad', 'action' => bvp_t($L, "Вводиш пошту «{$bad}»", "You type the email “{$bad}”"),
                'els' => ['field' => bvp_t($L, "Пошта: {$bad}", "Email: {$bad}"), 'error' => bvp_t($L, 'Неправильна адреса пошти', 'Invalid email address'), 'button' => $btn], 'art' => ['row' => 2, 'err' => true],
                'ok' => bvp_t($L, "«{$bad}» не схожа на адресу пошти, тож форма правильно показує помилку.", "“{$bad}” is not a valid email, so the form is right to show an error.")],
            ['id' => 'email_ok', 'action' => bvp_t($L, "Виправляєш на «{$good}»", "You fix it to “{$good}”"),
                'els' => ['field' => bvp_t($L, "Пошта: {$good}", "Email: {$good}"), 'error' => '—', 'button' => $btn], 'art' => ['row' => 2],
                'ok' => bvp_t($L, 'Адреса правильна — помилка зникла.', 'The address is valid — the error is gone.')],
            ['id' => 'pass', 'action' => bvp_t($L, 'Вводиш пароль із ' . strlen($pass) . ' символів', 'You type a ' . strlen($pass) . '-character password'),
                'els' => ['field' => bvp_t($L, 'Пароль: ', 'Password: ') . $dots, 'error' => $passErr, 'button' => $btn], 'art' => ['row' => 3, 'err' => true],
                'ok' => bvp_t($L, 'Пароль коротший за ' . $minLen . ' символів, тож підказка правильна, а сам пароль прихований крапками.', 'The password is shorter than ' . $minLen . ' characters, so the message is right, and the password is hidden by dots.')],
            ['id' => 'qty', 'action' => bvp_t($L, "Обираєш {$qty} листівки", "You choose {$qty} postcards"),
                'els' => ['field' => bvp_t($L, "Кількість: {$qty}", "Quantity: {$qty}"), 'error' => '—', 'total' => $u($qty * $price), 'button' => $btn], 'art' => ['row' => 4],
                'ok' => bvp_t($L, "{$qty} × {$price} = " . ($qty * $price) . ' грн.', "{$qty} × {$price} = " . ($qty * $price) . '.')],
            ['id' => 'submit', 'action' => bvp_t($L, 'Виправляєш пароль і натискаєш «Замовити»', 'You fix the password and press “Order”'),
                'els' => ['total' => $u($qty * $price), 'button' => $btn, 'result' => $done], 'art' => ['row' => 5, 'done' => true],
                'ok' => bvp_t($L, 'Одне замовлення, лист на правильну пошту ' . $good . '.', 'One order, and the email goes to the right address ' . $good . '.')],
        ];

        return ['intro' => bvp_t($L, 'Сайт листівок Багвіля оновив форму замовлення. Заповни її як звичайна людина — з помилками й виправленнями — і стеж за кожною реакцією.',
            'The Bugville postcard site updated its order form. Fill it in like a real person — with mistakes and fixes — and watch every reaction.'),
            'spec' => $spec, 'steps' => $steps, 'p' => compact('name', 'bad', 'good', 'minLen', 'pass', 'qty', 'price', 'order', 'btn', 'passErr', 'done', 'dots')];
    },
    'bugs' => [
        'accepts_bad_email' => ['kind' => 'validation', 'steps' => ['email_bad'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $v = $rng->int(0, 2);
            $err = ['—', bvp_t($L, 'Готово ✓', 'Looks good ✓'), '—'][$v];

            return ['el' => 'error', 'set' => ['error' => $err],
                'why' => bvp_t($L, "Адреса «{$sc['p']['bad']}» неправильна, а форма її прийняла. Лист із замовленням нікуди не дійде.", "The address “{$sc['p']['bad']}” is invalid, but the form accepted it. The order email will never arrive."),
                'exp' => bvp_t($L, 'Неправильна адреса пошти', 'Invalid email address'), 'act' => $err];
        }],
        'rejects_good_email' => ['kind' => 'validation', 'steps' => ['email_ok'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $rng->int(0, 2);
            $err = bvp_t($L, 'Неправильна адреса пошти', 'Invalid email address');

            return ['el' => 'error', 'set' => ['error' => $err], 'art' => ['err' => true],
                'why' => bvp_t($L, "«{$sc['p']['good']}» — правильна адреса, а помилка не зникла. Людина не зможе оформити замовлення.", "“{$sc['p']['good']}” is a valid address, but the error stayed. The person cannot place the order."),
                'exp' => '—', 'act' => $err];
        }],
        'wrong_rule' => ['kind' => 'validation', 'steps' => ['pass'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $p = $sc['p'];
            $n = [$p['minLen'] - 2, $p['minLen'] + 2, strlen($p['pass'])][$rng->int(0, 2)];
            $bad = bvp_t($L, "Пароль: щонайменше {$n} символів", "Password: at least {$n} characters");

            return ['el' => 'error', 'set' => ['error' => $bad],
                'why' => bvp_t($L, "За правилами пароль — щонайменше {$p['minLen']} символів, а підказка каже {$n}. Людина зробить пароль за неправильним правилом.", "By the rules the password needs at least {$p['minLen']} characters, but the message says {$n}. People will follow the wrong rule."),
                'exp' => $p['passErr'], 'act' => $bad];
        }],
        'pass_visible' => ['kind' => 'security', 'steps' => ['pass'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $p = $sc['p'];
            $v = $rng->int(0, 2);
            $shown = [$p['pass'], substr($p['dots'], 0, -1) . substr($p['pass'], -1), strtoupper($p['pass'])][$v];

            return ['el' => 'field', 'set' => ['field' => bvp_t($L, 'Пароль: ', 'Password: ') . $shown],
                'why' => bvp_t($L, 'Пароль видно на екрані. Хтось за спиною може його прочитати — має бути лише крапками.', 'The password is visible on screen. Someone behind you could read it — it must be dots only.'),
                'exp' => $p['dots'], 'act' => $shown];
        }],
        'wrong_total' => ['kind' => 'calc', 'steps' => ['qty', 'submit'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $p = $sc['p'];
            $right = $p['qty'] * $p['price'];
            $bad = [($p['qty'] - 1) * $p['price'], $p['qty'] + $p['price'], $right + $p['price']][$rng->int(0, 2)];

            return ['el' => 'total', 'set' => ['total' => bvp_uah($L, $bad)],
                'why' => bvp_t($L, "Сума: {$p['qty']} × {$p['price']} = {$right} грн, а форма показує {$bad} грн.", "Total: {$p['qty']} × {$p['price']} = {$right}, but the form shows {$bad}."),
                'exp' => bvp_uah($L, $right), 'act' => bvp_uah($L, $bad)];
        }],
        'email_mismatch' => ['kind' => 'mismatch', 'steps' => ['submit'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $p = $sc['p'];
            $to = [$p['bad'], str_replace('@', '@@', $p['good']), 'test@example.com'][$rng->int(0, 2)];
            $bad = bvp_t($L, "Замовлення №{$p['order']} прийнято. Лист надіслано на {$to}", "Order #{$p['order']} accepted. Email sent to {$to}");

            return ['el' => 'result', 'set' => ['result' => $bad],
                'why' => bvp_t($L, "Пошту виправили на {$p['good']}, а лист пішов на «{$to}».", "The email was fixed to {$p['good']}, but the message went to “{$to}”."),
                'exp' => $p['good'], 'act' => $to];
        }],
        'double_order' => ['kind' => 'order', 'steps' => ['submit'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $p = $sc['p'];
            $n = $rng->int(1, 3);
            $bad = bvp_t($L, "Замовлення №{$p['order']} і №" . ($p['order'] + $n) . ' прийнято', "Orders #{$p['order']} and #" . ($p['order'] + $n) . ' accepted');

            return ['el' => 'result', 'set' => ['result' => $bad],
                'why' => bvp_t($L, 'Одне натискання — а замовлень два. Людина заплатить двічі.', 'One click — but two orders. The person will pay twice.'),
                'exp' => bvp_t($L, 'Одне замовлення', 'One order'), 'act' => $bad];
        }],
        'l10n' => ['kind' => 'l10n', 'steps' => ['name', 'qty'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $v = $rng->int(0, 2);
            $bad = [bvp_t($L, 'Order', 'Замовити'), 'btn.submit', '{{ order_button }}'][$v];

            return ['el' => 'button', 'set' => ['button' => $bad],
                'why' => [bvp_t($L, 'Кнопка іншою мовою, ніж уся форма.', 'The button is in a different language from the rest of the form.'),
                    bvp_t($L, 'На кнопці службовий ключ замість слова.', 'The button shows an internal key instead of a word.'),
                    bvp_t($L, 'На кнопці шаблон, який забули заповнити.', 'The button shows a template that was never filled in.')][$v],
                'exp' => $sc['p']['btn'], 'act' => $bad];
        }],
        'typo' => ['kind' => 'typo', 'steps' => ['email_bad', 'submit'], 'apply' => function (BvRng $rng, array $sc, int $i, string $L): array {
            $v = $rng->int(0, 2);
            if ($sc['steps'][$i]['id'] === 'email_bad') {
                $good = bvp_t($L, 'Неправильна адреса пошти', 'Invalid email address');
                $bad = bvp_t($L, ['Неправильна адерса пошти', 'Неправильна адреса поштт', 'Неправильнна адреса пошти'][$v], ['Invalid emial address', 'Invalid email adress', 'Invaild email address'][$v]);

                return ['el' => 'error', 'set' => ['error' => $bad], 'why' => bvp_t($L, 'У підказці слово з помилкою.', 'The message contains a misspelled word.'), 'exp' => $good, 'act' => $bad];
            }
            $good = $sc['p']['done'];
            $bad = $L === 'en' ? str_replace(['accepted', 'Email', 'sent'][$v], ['acepted', 'Emial', 'snet'][$v], $good) : str_replace(['прийнято', 'Лист', 'надіслано'][$v], ['прийянто', 'Лтис', 'надісално'][$v], $good);

            return ['el' => 'result', 'set' => ['result' => $bad], 'why' => bvp_t($L, 'У повідомленні про замовлення слово з помилкою.', 'The confirmation contains a misspelled word.'), 'exp' => $good, 'act' => $bad];
        }],
    ],
];
