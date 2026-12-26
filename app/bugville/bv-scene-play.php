<?php

declare(strict_types=1);

/**
 * Багвіль — гра в інтерактивну сцену через API (scene_act / scene_finish). Правила сцени — app/bugville/bv-scenes.php.
 *
 * scene_act:    сира дія гравця (op + input) → реакція автомата від сервера; стан — у bv_attempts.scene_state_json.
 *               Оптимістичне блокування: UPDATE … WHERE act_count = :old AND used = 0 (дві паралельні дії не загублять
 *               одна одну й не подвоять знахідку). Не більше bugville_scene_max_actions дій, ввід ≤ bugville_scene_max_input.
 * scene_finish: «Здати роботу» — сервер рахує знайдені поломки ЗІ СВОГО стану (клієнт нічого не повідомляє), і лише
 *               при found ≥ min_found закриває токен (UPDATE … SET used = 1 WHERE … used = 0, перевірка rowCount) та
 *               нараховує нагороду тими самими правилами, що й check (bv_reward_checked).
 */

require_once __DIR__ . '/bv-player.php';
require_once __DIR__ . '/bv-daily.php';

const BV_SCENE_OPS = ['buy', 'claim', 'refill', 'submit', 'check', 'report', 'fix', 'split', 'build', 'board', 'shot', 'kiosk', 'verdict', 'spec', 'run', 'mark', 'flag', 'press', 'send'];

/** Ліміт дій у сцені: гравець / сесія і IP (окремо від лімітів перевірок — дій у сцені набагато більше). */
function bv_scene_rate_ok(PDO $pdo, array $ctx): bool
{
    $who = $ctx['user_id'] !== null ? 'u:' . $ctx['user_id'] : 'g:' . (string) bv_session_hash($ctx['guest_key']);
    if (!bv_rate_hit($pdo, 'bv_act_p', $who, (int) (bv_cfg('bugville_acts_per_min_player') ?? 120))) {
        return false;
    }
    $ipHash = bv_ip_hash((string) $ctx['ip']);

    return $ipHash === null || bv_rate_hit($pdo, 'bv_act_ip', $ipHash, (int) (bv_cfg('bugville_acts_per_min_ip') ?? 2400));
}

/**
 * Спроба сцени за токеном із перевіркою власника. @return array{0: ?array, 1: ?array, 2: ?array, 3: ?string}
 *   [рядок bv_attempts, місія, правила, помилка]
 */
function bv_scene_load(PDO $pdo, string $token, array $ctx): array
{
    if (preg_match('/^[A-Za-z0-9_-]{43}$/', $token) !== 1) {
        return [null, null, null, 'not_found'];
    }
    $st = $pdo->prepare('SELECT * FROM bv_attempts WHERE token = :t');
    $st->execute([':t' => $token]);
    $a = $st->fetch(PDO::FETCH_ASSOC);
    if (!$a || ($a['scene_state_json'] ?? null) === null) {
        return [null, null, null, 'not_found'];
    }
    $owner = $a['user_id'] !== null
        ? ($ctx['user_id'] !== null && (int) $a['user_id'] === (int) $ctx['user_id'])
        : (bv_session_hash($ctx['guest_key'] ?? ($_SESSION['bv_guest']['key'] ?? null)) === $a['session_hash']);
    if (!$owner) {
        return [null, null, null, 'forbidden'];
    }
    $mission = bv_mission((int) $a['mission_id']);
    $rules = $mission === null ? null : bv_scene_rules((string) ($mission['scene_gen'] ?? ''), (string) $a['seed'], (int) $a['mission_id']);
    if ($rules === null) {
        return [null, null, null, 'not_found'];
    }

    return [$a, $mission, $rules, null];
}

function bv_scene_expired(array $a): bool
{
    return strtotime($a['started_at'] . ' UTC') < time() - 60 * max(1, (int) bv_cfg('bugville_attempt_ttl_minutes'));
}

/** Очищення сирого вводу: лише друковані символи, без керівних; довжина — у символах. null — задовгий. */
function bv_scene_clean_input(mixed $input): ?string
{
    if ($input === null) {
        return '';
    }
    if (!is_string($input) && !is_int($input)) {
        return null;
    }
    $s = (string) $input;
    if (!mb_check_encoding($s, 'UTF-8')) {
        return null;
    }
    $s = (string) preg_replace('/[\x00-\x1F\x7F\x{200B}-\x{200F}\x{2028}-\x{202E}]/u', '', $s);

    return mb_strlen($s) > bv_scene_max_input() ? null : $s;
}

/**
 * Одна дія гравця. @return array{ok:bool, error?:string, reaction?:array, found?:int, total?:int, min_found?:int,
 *                                can_submit?:bool, acts_left?:int}
 */
function bv_scene_act(PDO $pdo, string $token, string $op, mixed $input, array $ctx): array
{
    if (!in_array($op, BV_SCENE_OPS, true)) {
        return ['ok' => false, 'error' => 'bad_request'];
    }
    $clean = is_array($input) ? null : bv_scene_clean_input($input);   // бланк (масив) чиститься після завантаження правил
    if ($clean === null && !is_array($input)) {
        return ['ok' => false, 'error' => 'too_long'];
    }
    if (!bv_scene_rate_ok($pdo, $ctx)) {
        return ['ok' => false, 'error' => 'rate_limited'];
    }
    [$a, , $rules, $err] = bv_scene_load($pdo, $token, $ctx);
    if ($err !== null) {
        return ['ok' => false, 'error' => $err];
    }
    if ((int) $a['used'] === 1) {
        return ['ok' => false, 'error' => 'already_checked'];
    }
    if (bv_scene_expired($a)) {
        return ['ok' => false, 'error' => 'expired'];
    }
    $count = (int) $a['act_count'];
    if ($count >= bv_scene_max_actions()) {
        return ['ok' => false, 'error' => 'too_many_actions'];
    }
    $state = (array) json_decode((string) $a['scene_state_json'], true) + bv_scene_initial_state($rules);
    if ($rules['type'] === 'form_scene') {
        $values = bv_form_clean($rules, is_array($input) ? $input : []);
        if ($values === null || !is_array($input)) {
            return ['ok' => false, 'error' => 'too_long'];
        }
        [$react, $state] = bv_scene_form_act($rules, $state, $op, $values);
    } elseif ($rules['type'] === 'table_scene') {
        $in = bv_table_clean($rules, $op, is_array($input) ? $input : null);
        if ($in === null) {
            return ['ok' => false, 'error' => 'too_long'];
        }
        [$react, $state] = bv_scene_table_act($rules, $state, $op, $in);
    } elseif ($rules['type'] === 'report_scene') {
        $in = bv_report_clean($rules, $op, is_array($input) ? $input : null);
        if ($in === null) {
            return ['ok' => false, 'error' => 'too_long'];
        }
        [$react, $state] = bv_scene_report_act($rules, $state, $op, $in);
    } elseif ($rules['type'] === 'board_scene') {
        $in = bv_board_clean($rules, $op, is_array($input) ? $input : null);
        if ($in === null) {
            return ['ok' => false, 'error' => 'too_long'];
        }
        [$react, $state] = bv_scene_board_act($rules, $state, $op, $in);
    } elseif ($rules['type'] === 'kiosk_scene') {
        $in = bv_kiosk_clean($rules, $op, is_array($input) ? $input : null);
        if ($in === null) {
            return ['ok' => false, 'error' => 'too_long'];
        }
        [$react, $state] = bv_scene_kiosk_act($rules, $state, $op, $in);
    } elseif ($rules['type'] === 'spec_scene') {
        $in = bv_spec_clean($rules, $op, is_array($input) ? $input : null);
        if ($in === null) {
            return ['ok' => false, 'error' => 'too_long'];
        }
        [$react, $state] = bv_scene_spec_act($rules, $state, $op, $in);
    } elseif ($rules['type'] === 'run_scene') {
        $in = bv_run_clean($rules, $op, is_array($input) ? $input : null);
        if ($in === null) {
            return ['ok' => false, 'error' => 'too_long'];
        }
        [$react, $state] = bv_scene_run_act($rules, $state, $op, $in);
    } elseif ($rules['type'] === 'state_scene') {
        $in = bv_state_clean($rules, $op, is_array($input) ? $input : ($input === null || $input === '' ? null : false));
        if ($in === null) {
            return ['ok' => false, 'error' => 'too_long'];
        }
        [$react, $state] = bv_scene_state_act($rules, $state, $op, $in);
    } elseif ($rules['type'] === 'api_scene') {
        $in = bv_api_clean($rules, $op, is_array($input) ? $input : ($input === null || $input === '' ? null : false));
        if ($in === null) {
            return ['ok' => false, 'error' => 'too_long'];
        }
        [$react, $state] = bv_scene_api_act($rules, $state, $op, $in);
    } elseif ($clean === null) {
        return ['ok' => false, 'error' => 'too_long'];
    } else {
        [$react, $state] = bv_scene_machine_act($rules, $state, $op, $clean);
    }
    $upd = $pdo->prepare('UPDATE bv_attempts SET scene_state_json = :s, act_count = act_count + 1
                          WHERE id = :id AND used = 0 AND act_count = :old');
    $upd->execute([':s' => json_encode($state, JSON_UNESCAPED_UNICODE), ':id' => (int) $a['id'], ':old' => $count]);
    if ($upd->rowCount() !== 1) {
        return ['ok' => false, 'error' => 'conflict'];   // паралельна дія або токен щойно закрито — клієнт повторить
    }
    $sum = bv_scene_summary($rules, $state);

    return ['ok' => true, 'reaction' => $react, 'found' => $sum['found'], 'total' => $sum['total'], 'min_found' => $sum['min_found'],
        'can_submit' => $sum['found'] >= $sum['min_found'], 'acts_left' => bv_scene_max_actions() - $count - 1];
}

/** Розбір після здачі: що знайдено і скільки лишилося (самі незнайдені поломки не розкриваються — для повтору). */
function bv_scene_explain(array $sum, string $type = 'input_machine', array $rules = []): string
{
    $kind = (string) ($rules['kind'] ?? '');
    if ($type === 'kiosk_scene') {
        return ($sum['missing'] > 0 ? 'Висновок ще не прийнято.' : 'Майстер прийняв висновок!')
            . ($sum['useless'] > 0 ? " Висновків, з якими майстер не погодився: {$sum['useless']}." : ' З першого разу!')
            . ($kind === 'repro' ? ' Поломку, яка буває не завжди, спершу відтворюють самі й записують умову: коли саме вона трапляється.'
                : ' Після виправлення перевіряють і те, що лагодили, і сусідні шляхи: інші числа, інші кнопки.');
    }
    if ($type === 'spec_scene') {
        return ($sum['missing'] > 0 ? 'Роботу ще не прийнято.' : 'Майстер прийняв роботу!')
            . ($sum['useless'] > 0 ? " Спроб, які майстер не прийняв: {$sum['useless']}." : ' З першого разу!')
            . (['requirement' => ' Перевіряємо за записаними правилами: кожне число й слово замовлення — з правилом із книги.',
                'case' => ' Тест-кейс — це передумова, точні кроки й конкретний очікуваний результат: його повторить будь-хто.',
                'class' => ' Зі сімʼї значень досить одного; а межі сімей — найменше й найбільше — перевіряють окремо.',
                'criteria' => ' Розмиту вимогу не перевіряють навмання — спершу питають, за якими числами чи ознаками вирішити, що готово.',
                'pairwise' => ' Перебирати всі поєднання довго; набір, де кожна пара значень трапляється хоча б раз, ловить більшість поломок за менше рядків.',
                'acceptance' => ' Замовник приймає роботу за записаними умовами: кожну звіряють із протоколом, «майже» не рахується.',
                'assert' => ' Добрий автотест уміє не пройти: якщо програма покаже хибне, його перевірка має це помітити.'][$kind] ?? '');
    }
    if ($type === 'state_scene') {
        return ($sum['missing'] > 0 ? 'Зайвий перехід ще не знайдено.' : 'Зайвий перехід знайдено!')
            . ($sum['useless'] > 0 ? " Разів, коли пором працював за схемою, а ви сказали «поломка»: {$sum['useless']}." : ' Без жодної хибної тривоги!')
            . ' Схема станів підказує перевірки: кожен дозволений перехід і кожну кнопку, якої в цьому стані бути не має.';
    }
    if ($type === 'api_scene') {
        return match ($kind) {
            'request' => ($sum['missing'] > 0 ? 'Доручення ще не виконано.' : 'Каса виконала доручення!')
                . ' Запит складається з частин: дія, адреса, дані й ключ. Код відповіді одразу каже, чи каса зрозуміла.',
            'token' => ($sum['missing'] > 0 ? 'Дірку без ключа ще не знайдено.' : 'Дірку без ключа знайдено!')
                . ($sum['useless'] > 0 ? " Разів, коли каса відповіла правильно, а ви сказали «поломка»: {$sum['useless']}." : ' Без жодної хибної тривоги!')
                . ' Кожну адресу перевіряють і з ключем, і без нього: без ключа чужі дані не віддають і нічого не змінюють.',
            default => ($sum['missing'] > 0 ? 'Дивну відповідь ще не знайдено.' : 'Дивну відповідь знайдено!')
                . ($sum['useless'] > 0 ? " Разів, коли відповідь була правильна, а ви сказали «поломка»: {$sum['useless']}." : ' Без жодної хибної тривоги!')
                . ' Код 200 ще не все: кожне поле відповіді звіряють з правилами — вид (число чи текст) і значення.',
        };
    }
    if ($type === 'board_scene' && $kind === 'data') {
        return ($sum['missing'] > 0 ? 'Дошку ще не розкладено.' : 'Дошку розкладено!')
            . ($sum['useless'] > 0 ? " Спроб, які майстер не прийняв: {$sum['useless']}." : ' З першого разу!')
            . ' Тестові дані покривають кожен випадок один раз: звичайні, на межі й порожні. І жодної справжньої людини.';
    }
    if ($type === 'board_scene' && in_array($kind, ['automation', 'script'], true)) {
        return ($sum['missing'] > 0 ? 'Дошку ще не розкладено.' : 'Дошку розкладено!')
            . ($sum['useless'] > 0 ? " Спроб, які майстер не прийняв: {$sum['useless']}." : ' З першого разу!')
            . ['automation' => ' Роботові віддають те, що повторюють часто й де результат однозначний; решту краще зробить людина.',
                'script' => ' Сценарій для робота — точні кроки по порядку, а останній крок перевіряє результат.'][$kind];
    }
    if ($type === 'table_scene' && in_array($kind, ['flaky', 'pipeline'], true)) {
        return ($sum['missing'] > 0 ? ['flaky' => 'Нестабільний автотест ще не знайдено.', 'pipeline' => 'Версію ще не знайдено.'][$kind]
                : ['flaky' => 'Нестабільний автотест знайдено!', 'pipeline' => 'Версію, яку мали зупинити, знайдено!'][$kind])
            . ($sum['useless'] > 0 ? " Хибних позначок: {$sum['useless']}." : ' Без жодної хибної позначки!')
            . ['flaky' => ' Результат автотесту має змінюватися лише разом із програмою. Якщо він стрибає сам, шукають причину.',
                'pipeline' => ' Конвеєр корисний, лише коли червоний крок справді зупиняє випуск.'][$kind];
    }
    if ($type === 'table_scene' && in_array($kind, ['database', 'migration', 'privacy'], true)) {
        return ($sum['missing'] > 0 ? ['database' => 'Різницю ще не знайдено.', 'migration' => 'Зіпсоване ще не знайдено.', 'privacy' => 'Не всі справжні дані знайдено.'][$kind]
                : ['database' => 'Різницю між екраном і базою знайдено!', 'migration' => 'Зіпсоване під час переїзду знайдено!', 'privacy' => 'Усі справжні дані знайдено!'][$kind])
            . ($sum['useless'] > 0 ? " Хибних позначок: {$sum['useless']}." : ' Без жодної хибної позначки!')
            . ['database' => ' Екран звіряють із базою поле за полем: інший вигляд дати — гаразд, інше значення — поломка.',
                'migration' => ' Після переїзду звіряють підсумки: кожна різниця має пояснення в плані, інакше дані зіпсовано.',
                'privacy' => ' У тестових даних — лише вигадане: справжні телефони, адреси й пошту замінюють.'][$kind];
    }
    if ($type === 'board_scene' && $kind === 'codes') {
        return ($sum['missing'] > 0 ? 'Дошку ще не розкладено.' : 'Дошку розкладено!')
            . ($sum['useless'] > 0 ? " Спроб, які майстер не прийняв: {$sum['useless']}." : ' З першого разу!')
            . ' Перша цифра коду каже, чия помилка: 2 — усе гаразд, 4 — помилка в запиті, 5 — зламався сервер.';
    }
    if ($type === 'run_scene' && $kind === 'blocker') {
        return ($sum['missing'] > 0 ? 'Стоп-поломку ще не описано.' : 'Стоп-поломку знайдено й описано!')
            . ($sum['useless'] > 0 ? " Спроб, які майстер не прийняв: {$sum['useless']}." : ' З першого разу!')
            . ' Не кожна поломка зупиняє випуск: blocker — та, через яку люди не можуть зробити головне.';
    }
    if ($type === 'run_scene') {
        return $kind === 'explore'
            ? "Знайдено поломок: {$sum['found']} з {$sum['total']}." . ($sum['useless'] > 0 ? " Разів, коли каса працювала правильно, а ви сказали «поломка»: {$sum['useless']}." : '')
                . ' Без сценарію допомагає план у голові: різні види квитків, нуль, межа і крок за нею, велика покупка.'
            : ($sum['missing'] > 0 ? 'Прогін ще не прийнято.' : 'Майстер прийняв прогін!')
                . ($sum['useless'] > 0 ? " Спроб, які майстер не прийняв: {$sum['useless']}." : ' З першого разу!')
                . ' Позначку ставлять лише після кроків: «пройшла», «не пройшла» або «заблокована», якщо кроки не вдалося виконати.';
    }
    if ($type === 'board_scene' && in_array($kind, ['guess', 'usecase', 'risk', 'unit', 'usability'], true)) {
        return ($sum['missing'] > 0 ? 'Дошку ще не розкладено.' : 'Дошку розкладено!')
            . ($sum['useless'] > 0 ? " Спроб, які майстер не прийняв: {$sum['useless']}." : ' З першого разу!')
            . ['guess' => ' Досвід підказує, де шукати: поломки часто повертаються туди, де вже були.',
                'usecase' => ' Сценарій використання дає перевірки для кожного шляху: і коли все гаразд, і коли щось пішло не так.',
                'risk' => ' Першими перевіряють частини, де поломка і ймовірна, і шкідлива; рідке й нешкідливе — наостанок.',
                'unit' => ' Спершу кожну деталь перевіряють окремо, потім — разом: так легше зрозуміти, де саме зламалося.',
                'usability' => ' Незручне — теж привід для звіту: річ має не лише працювати, а й бути зручною для людей.'][$kind];
    }
    if ($type === 'board_scene' && in_array($kind, ['smoke', 'regression', 'scope'], true)) {
        return ($sum['missing'] > 0 ? 'Дошку ще не розкладено.' : 'Дошку розкладено!')
            . ($sum['useless'] > 0 ? " Спроб, які майстер не прийняв: {$sum['useless']}." : ' З першого разу!')
            . ['smoke' => ' Спершу — головне: якщо воно не працює, решту перевіряти марно.',
                'regression' => ' Після змін ще раз перевіряють усе, чого зміна могла торкнутися.',
                'scope' => ' Час іде на те, що входить у випуск; решту перевірять, коли її доробять.'][$kind];
    }
    if ($type === 'board_scene' && in_array($kind, ['negative', 'checklist'], true)) {
        return ($sum['missing'] > 0 ? 'Дошку ще не розкладено.' : 'Дошку розкладено!')
            . ($sum['useless'] > 0 ? " Спроб, які майстер не прийняв: {$sum['useless']}." : ' З першого разу!')
            . ($kind === 'negative' ? ' Перевіряємо і те, що бланк має прийняти, і те, чому має відмовити.'
                : ' Чекліст — конкретні перевірки, кожна один раз, без загальних слів.');
    }
    if ($type === 'table_scene' && in_array($kind, ['integration', 'performance'], true)) {
        return ($sum['missing'] > 0 ? 'Поломку ще не знайдено.' : 'Поломку знайдено!')
            . ($sum['useless'] > 0 ? " Хибних позначок: {$sum['useless']}." : ' Без жодної хибної позначки!')
            . ($kind === 'integration' ? ' Деталі разом перевіряють окремо від кожної: числа, одиниці й формат мають збігатися з обох боків.'
                : ' Вимогу до швидкодії звіряють лише в її межах: що сказано про «до N людей», не стосується більшого навантаження.');
    }
    if ($type === 'table_scene' && in_array($kind, ['estimate', 'exit'], true)) {
        return ($sum['missing'] > 0 ? 'Помилку ще не знайдено.' : ($kind === 'exit' ? 'Невиконану умову знайдено!' : 'Помилку в оцінці знайдено!'))
            . ($sum['useless'] > 0 ? " Хибних позначок: {$sum['useless']}." : ' Без жодної хибної позначки!')
            . ($kind === 'exit' ? ' Умови завершення звіряють числами: «потрібно» і «зараз», а не позначкою, яку хтось поставив.'
                : ' Оцінку складають із частин і перевіряють: кожен рядок, суму і чи нічого не забули, як-от підготовку.');
    }
    if ($type === 'table_scene' && $kind === 'decision') {
        return ($sum['missing'] > 0 ? 'Хибний рядок ще не знайдено.' : 'Хибне рішення знайдено!')
            . ($sum['useless'] > 0 ? " Хибних позначок: {$sum['useless']}." : ' Без жодної хибної позначки!')
            . ' Таблиця рішень перебирає всі поєднання умов: так видно рядок, де результат не відповідає правилам.';
    }
    if ($type === 'table_scene' && $kind === 'coverage') {
        return ($sum['missing'] > 0 ? 'Дірку ще не знайдено.' : 'Дірку в покритті знайдено!')
            . ($sum['useless'] > 0 ? " Хибних позначок: {$sum['useless']}." : ' Без жодної хибної позначки!')
            . ' Кожна вимога має мати тест-кейс, який перевіряє саме її. Вимога без такого тест-кейсу — дірка в покритті.';
    }
    if ($type === 'table_scene' && in_array($kind, ['env', 'log'], true)) {
        return ($sum['missing'] > 0 ? 'Поломку в журналі ще не знайдено.' : 'Журнал прочитано, поломку знайдено!')
            . ($sum['useless'] > 0 ? " Хибних позначок: {$sum['useless']}." : ' Без жодної хибної позначки!')
            . ($kind === 'env' ? ' У звіті пишемо, де саме буває поломка: каса, екран, час — те, що спільне для всіх випадків.'
                : ' Журнал подій зберігає порядок: у ньому видно те, що сталося за мить і чого ніхто не помітив.');
    }
    if ($type === 'report_scene' && in_array($kind, ['shot', 'version', 'feature', 'summary', 'release', 'impact', 'plan', 'mock', 'query'], true)) {
        return ($sum['missing'] > 0 ? 'Звіт ще не прийнято.' : 'Майстер прийняв звіт!')
            . ($sum['useless'] > 0 ? " Спроб, які майстер не прийняв: {$sum['useless']}." : ' З першого разу!')
            . ['shot' => ' Доказ має бути чітким і показувати саму поломку.',
                'version' => ' Версія, після якої зламалося, допомагає майстрові знайти, що саме змінили.',
                'feature' => ' Не кожна скарга — поломка: спершу звіряємо з правилами.',
                'summary' => ' Звіт про прогін — чесні числа й висновок: що серйозне, а що можна виправити пізніше.',
                'release' => ' Рішення про випуск спирається на факти: відкриті стоп-поломки зупиняють випуск, дрібні — ні.',
                'impact' => ' Шкоду рахують числами: скільки людей зачепить і скільки грошей чи подій втратимо.',
                'plan' => ' У плані — що, де, хто, коли і за якими умовами закінчуємо; усе з фактів, без «як вийде».',
                'mock' => ' Заглушка відповідає так, як ви налаштували: так свою частину перевіряють і з успіхом, і з відмовою, не чекаючи чужої.',
                'query' => ' Фільтр перевіряють двічі: чи знайшлося все потрібне й чи не потрапило зайве — надто на межі.'][$kind];
    }
    if ($type === 'report_scene') {
        return ($sum['missing'] > 0 ? 'Записку ще не виправлено.' : 'Записку виправлено!')
            . ($sum['useless'] > 0 ? " Спроб, які майстер не прийняв: {$sum['useless']}." : ' З першого разу!')
            . ' Хороший звіт — це чіткий заголовок, кроки, очікувано і фактично, без здогадок і з однією поломкою.';
    }
    if ($type === 'board_scene') {
        return ($sum['missing'] > 0 ? 'Дошку ще не розкладено.' : 'Дошку розкладено!')
            . ($sum['useless'] > 0 ? " Спроб, які майстер не прийняв: {$sum['useless']}." : ' З першого разу!')
            . ' Дошка майстрів тримає порядок: кроки один за одним, серйозність за правилами, першим — те, що заважає зараз, і кожен звіт на своєму місці.';
    }
    $where = ['form_scene' => 'у бланку пошти', 'table_scene' => 'у таблиці бібліотеки'][$type] ?? 'в автоматі';
    $t = "Знайдено поломок: {$sum['found']} з {$sum['total']}.";
    if ($sum['missing'] > 0) {
        $t .= ' Ще ' . $sum['missing'] . ' ' . ($sum['missing'] === 1 ? 'ховається' : 'ховаються') . ' ' . $where . ' — їх можна пошукати під час повтору.';
    } else {
        $t .= ' Усі знайдено!';
    }
    if ($sum['useless'] > 0) {
        $t .= $type === 'table_scene'
            ? " Хибних позначок і звітів, які майстер не прийняв: {$sum['useless']}."
            : " Перевірок, де автомат працював правильно, а ви сказали «поломка»: {$sum['useless']}.";
    }

    if ($type === 'table_scene') {
        return $t . ' Таблиця має бути чесною: справжні дати, без двійників і порожніх клітинок, кожне значення у своєму стовпці. Звіт — «очікувано» і «фактично».';
    }

    return $t . ($type === 'form_scene' ? ' Форма має зупиняти те, що не можна прийняти: порожнє, задовге, неправильне чи повторне.'
        : ' Помилки люблять жити на межах: найменше, найбільше і на крок за ними.');
}

/**
 * «Здати роботу майстру». Знайдене рахує сервер. Повтор того самого токена — підсумок без нагороди.
 * @return array{ok:bool, error?:string, ...}
 */
function bv_scene_finish(PDO $pdo, string $token, array $ctx): array
{
    if (!bv_check_rate_ok($pdo, $ctx)) {
        return ['ok' => false, 'error' => 'rate_limited'];
    }
    [$a, , $rules, $err] = bv_scene_load($pdo, $token, $ctx);
    if ($err !== null) {
        return ['ok' => false, 'error' => $err];
    }
    $state = (array) json_decode((string) $a['scene_state_json'], true) + bv_scene_initial_state($rules);
    $sum = bv_scene_summary($rules, $state);
    $found = array_map(static fn(string $b) => bv_scene_bug_card($rules, $b)['title'], array_values(array_intersect($state['f'], $rules['bugs'])));
    $daily = bv_daily_attempt_day($a);
    if ((int) $a['used'] === 1) {
        return ['ok' => true, 'repeat' => true, 'awarded' => false, 'correct' => true, 'score' => (int) $a['score'], 'stars' => (int) $a['stars'],
            'summary' => $sum, 'explain' => bv_scene_explain($sum, (string) $rules['type'], $rules), 'saved' => $a['user_id'] !== null]
            + ($daily !== null ? ['daily' => ['day' => $daily, 'tomorrow' => true]] : []);
    }
    if (bv_scene_expired($a)) {
        return ['ok' => false, 'error' => 'expired'];
    }
    if ($sum['found'] < $sum['min_found']) {
        return ['ok' => false, 'error' => 'not_enough', 'found' => $sum['found'], 'min_found' => $sum['min_found']];
    }
    $score = (int) round(100 * $sum['found'] / max(1, $sum['total']));
    $stars = bv_stars_for($pdo, $a);
    $upd = $pdo->prepare('UPDATE bv_attempts SET used = 1, finished_at = :f, score = :sc, stars = :stars WHERE id = :id AND used = 0');
    $upd->execute([':f' => bv_now(), ':sc' => $score, ':stars' => $stars, ':id' => (int) $a['id']]);
    if ($upd->rowCount() !== 1) {   // паралельне «Здати» встигло першим
        return ['ok' => true, 'repeat' => true, 'awarded' => false, 'correct' => true, 'score' => $score, 'stars' => $stars,
            'summary' => $sum, 'explain' => bv_scene_explain($sum, (string) $rules['type'], $rules), 'saved' => $a['user_id'] !== null];
    }
    $r = ['ok' => true, 'repeat' => false, 'correct' => true, 'score' => $score, 'stars' => $stars, 'summary' => $sum,
        'found_titles' => $found, 'hint_used' => (int) $a['hint_used'] === 1, 'explain' => bv_scene_explain($sum, (string) $rules['type'], $rules)];

    if ($daily !== null) {   // «Поломка дня»: своя нагорода (раз на день), гостьова спроба не зараховується
        return bv_daily_reward($pdo, $a, $r);
    }

    return bv_reward_checked($pdo, $token, $r, $ctx);
}
