<?php

declare(strict_types=1);

/**
 * Багвіль — сцена «Скринька звітів» (report_scene, Глава 2, Етап D). У Ратуші мешканці кидають у скриньку записки про
 * поломки; поруч гравець бачить, що сталося насправді. «Поломка» тут — у самому звіті: розмитий заголовок, здогадка
 * замість факту, дві поломки в одному звіті, неповний звіт.
 *
 * Режими (поле mode):
 *   fix   — позначити рядок записки й вибрати картку, якою його замінити (4.1 title, 4.3 result);
 *   split — позначити рядки другої поломки, щоб перенести їх у новий звіт (4.4 issue);
 *   build — скласти звіт із карток: заголовок, кроки, очікувано, фактично (4.5 description).
 * Оцінювання лише на сервері: правильні індекси карток і рядків є тільки в правилах (від seed спроби), браузер отримує
 * bv_report_public() — тексти без позначок «правильно». Після bugville_table_max_wrong хибних відповідей записка
 * блокується (як таблиця бібліотеки).
 * Місії, ідеї й приклади — з документа «Багвіль: Глава 2 — пропозиція» (Рівень 4), затвердженого власницею 2026-11-28.
 */

require_once __DIR__ . '/bv-config.php';
require_once __DIR__ . '/bv-content.php';
require_once __DIR__ . '/bv-scene-form.php';

const BV_REPORT_GOODS_ACC = ['лимонад' => 'лимонад', 'сік' => 'сік', 'вода' => 'воду', 'какао' => 'какао', 'компот' => 'компот', 'кефір' => 'кефір'];
const BV_REPORT_PLACES = ['automat' => 'Автомат біля парку', 'post' => 'Пошта', 'library' => 'Бібліотека'];
const BV_REPORT_KINDS = ['automat' => ['change', 'zero', 'over', 'price'], 'post' => ['phone', 'empty', 'email', 'long'], 'library' => ['dup', 'date']];

/** Чому картка-пастка не підходить (вид пастки → пояснення майстра). */
const BV_REPORT_WHY = [
    'emotion' => 'Емоції зрозумілі, але з такого рядка майстер не дізнається, що саме зламалося.',
    'urgent'  => '«Терміново» нічого не каже про поломку. Майстер не знає, що саме лагодити.',
    'vague'   => 'Тут немає подробиць: що саме, де і з якими числами?',
    'guess'   => 'Це здогадка про причину. У звіт пишемо лише те, що бачили на власні очі.',
    'swap'    => 'Це переплутано: «очікувано» — як мало бути, «фактично» — що сталося насправді.',
    'wrong'   => 'Це не збігається з тим, що сталося насправді. Подивіться ще раз на картку ситуації.',
    'missing' => 'Тут пропущено крок — майстер не зможе повторити поломку.',
    'extra'   => 'Тут є зайвий крок, який не стосується поломки.',
];

function bv_report_generators(): array
{
    return ['report_title' => 'bv_report_gen_title', 'report_result' => 'bv_report_gen_result', 'report_issue' => 'bv_report_gen_issue',
        'report_build' => 'bv_report_gen_build'];
}

function bv_report_max_wrong(): int
{
    return bv_scene_cfg_int('bugville_table_max_wrong', 6);
}

function bv_lcfirst(string $s): string
{
    return mb_strtolower(mb_substr($s, 0, 1)) . mb_substr($s, 1);
}

/** «замість 5 монет», «замість 1 монети» (родовий відмінок). */
function bv_coins_gen(int $n): string
{
    return bv_pl($n, 'монети', 'монет', 'монет');
}

// ---------- Поломки-випадки: з чого будуються записки ----------------------------------------------------------

/**
 * Один випадок (поломка з Глави 1, яку тепер треба описати). Тексти з чисел варіанта.
 * @return array{kind:string, place:string, facts:list<string>, story:string, title:string, vague:string, emotion:string,
 *               steps:list<string>, expected:string, actual:string, wrong:string, guess:string, extra:string}
 */
function bv_report_incident(BvRng $rng, string $kind): array
{
    $name = $rng->pick(BV_NAMES);
    $good = $rng->pick(BV_SCENE_BOTTLE_GOODS);
    $acc = BV_REPORT_GOODS_ACC[$good] ?? $good;
    switch ($kind) {
        case 'change':
            $p = $rng->int(3, 9);
            $paid = $rng->pick([10, 20]);
            $due = $paid - $p;
            $shown = $due - $rng->int(1, 2);
            $i = ['place' => 'automat', 'facts' => ["Ціна: {$good} — " . bv_coins($p), 'Внесли: ' . bv_coins($paid), 'На лотку: ' . bv_coins($shown) . ' решти'],
                'story' => "{$name} купує {$acc} за " . bv_coins($p) . ', вкидає ' . bv_coins($paid) . ' і натискає «Купити». На лотку — пляшка і ' . bv_coins($shown) . ' решти.',
                'title' => "Автомат дає решту {$shown} замість " . bv_coins_gen($due), 'vague' => 'Проблема з рештою',
                'steps' => ["Вибрати {$acc}", 'Вкинути ' . bv_coins($paid), 'Натиснути «Купити»'],
                'expected' => 'Автомат видає решту ' . bv_coins($due), 'actual' => 'Автомат видав решту ' . bv_coins($shown),
                'wrong' => 'Автомат видав решту ' . bv_coins($shown + 3), 'guess' => 'Мабуть, в автоматі скінчилися монети', 'extra' => 'Подивитися на годинник'];
            break;
        case 'zero':
            $p = $rng->int(3, 9);
            $i = ['place' => 'automat', 'facts' => ['Кількість: 0', 'Натиснули «Купити»', 'Списано ' . bv_coins($p) . ', нічого не видано'],
                'story' => "{$name} випадково вводить кількість 0 і натискає «Купити». Автомат списує " . bv_coins($p) . ', а лоток порожній.',
                'title' => 'Автомат списує ' . bv_coins($p) . ' за кількість 0', 'vague' => 'Щось не так із кількістю',
                'steps' => ["Вибрати {$acc}", 'Ввести кількість 0', 'Натиснути «Купити»'],
                'expected' => 'Автомат відмовляє: кількість має бути від 1', 'actual' => 'Автомат списав ' . bv_coins($p) . ' і нічого не видав',
                'wrong' => 'Автомат списав ' . bv_coins($p + 2) . ' і видав пляшку', 'guess' => 'Мабуть, автомат не любить нулі', 'extra' => 'Протерти скло вітрини'];
            break;
        case 'over':
            $m = $rng->int(3, 8);
            $n = $m + 1;
            $i = ['place' => 'automat', 'facts' => ["Наліпка: від 1 до {$m} шт. за раз", "Ввели кількість {$n}", "Автомат видав {$n} шт."],
                'story' => "На наліпці автомата: від 1 до {$m} шт. за раз. {$name} вводить {$n} і натискає «Купити». Автомат видає {$n} шт.",
                'title' => "Автомат продає {$n} шт. за раз, хоча межа {$m}", 'vague' => 'Автомат продає забагато',
                'steps' => ["Вибрати {$acc}", "Ввести кількість {$n}", 'Натиснути «Купити»'],
                'expected' => "Автомат відмовляє: можна від 1 до {$m} шт.", 'actual' => "Автомат продав {$n} шт.",
                'wrong' => 'Автомат продав ' . ($n + 2) . ' шт.', 'guess' => 'Мабуть, наліпку наклеїли не ту', 'extra' => 'Сфотографувати парк'];
            break;
        case 'price':
            $s = $rng->int(10, 15);
            $scr = $s + $rng->int(2, 4);
            $i = ['place' => 'automat', 'facts' => ["Наліпка: {$good} — " . bv_coins($s), 'На екрані: ' . bv_coins($scr), 'Списано ' . bv_coins($scr)],
                'story' => "На наліпці {$good} коштує " . bv_coins($s) . ". {$name} вибирає {$acc}, а на екрані — " . bv_coins($scr) . '. Автомат списує ' . bv_coins($scr) . '.',
                'title' => "Ціна на екрані ({$scr}) не збігається з наліпкою ({$s})", 'vague' => 'Ціни якісь дивні',
                'steps' => ["Вибрати {$acc}", 'Подивитися ціну на екрані', 'Натиснути «Купити»'],
                'expected' => 'Автомат бере ' . bv_coins($s) . ', як на наліпці', 'actual' => 'Автомат списав ' . bv_coins($scr),
                'wrong' => 'Автомат списав ' . bv_coins($scr + 5), 'guess' => 'Мабуть, ціни вже підняли', 'extra' => 'Порахувати пляшки на полиці'];
            break;
        case 'phone':
            $val = '0' . $rng->pick(['67', '50', '63', '93']) . $rng->pick(['абв', 'ооо', 'аб', 'хх']) . $rng->int(1000, 9999);
            $i = ['place' => 'post', 'facts' => ["Поле «Телефон»: {$val}", 'Натиснули «Надіслати»', 'Бланк: «Прийнято!»'],
                'story' => "{$name} заповнює бланк посилки й у полі «Телефон» пише {$val}. Після «Надіслати» бланк каже: «Прийнято!»",
                'title' => 'Поле «Телефон» приймає літери', 'vague' => 'Бланк поганий',
                'steps' => ['Відкрити бланк посилки', "Ввести в «Телефон» {$val}", 'Натиснути «Надіслати»'],
                'expected' => 'Бланк показує помилку: у телефоні лише цифри', 'actual' => "Бланк прийнято з телефоном {$val}",
                'wrong' => 'Бланк прийнято з порожнім телефоном', 'guess' => 'Мабуть, клавіатура зламалася', 'extra' => 'Купити марку'];
            break;
        case 'empty':
            $i = ['place' => 'post', 'facts' => ['Поле «Імʼя» (обовʼязкове): порожньо', 'Натиснули «Надіслати»', 'Бланк: «Прийнято!»'],
                'story' => "{$name} забуває вписати імʼя й натискає «Надіслати». Бланк каже: «Прийнято!», хоча «Імʼя» — обовʼязкове поле.",
                'title' => 'Бланк надсилається з порожнім обовʼязковим полем «Імʼя»', 'vague' => 'Щось із бланком',
                'steps' => ['Відкрити бланк посилки', 'Залишити «Імʼя» порожнім', 'Натиснути «Надіслати»'],
                'expected' => 'Бланк показує: поле «Імʼя» обовʼязкове', 'actual' => 'Бланк прийнято без імені',
                'wrong' => 'Бланк не відкрився', 'guess' => 'Мабуть, пошта перевантажена', 'extra' => 'Купити листівку'];
            break;
        case 'email':
            $lat = BV_LATIN_NAMES[$name] ?? 'ivan';
            $addr = $lat . '.poshta.bv';
            $i = ['place' => 'post', 'facts' => ["Поле «Пошта»: {$addr}", 'Натиснули «Надіслати»', 'Бланк: «Прийнято!»'],
                'story' => "{$name} вписує адресу пошти {$addr} — без знака @. Бланк приймає її й каже: «Прийнято!»",
                'title' => 'Поле «Пошта» приймає адресу без @', 'vague' => 'Адреса якась не така',
                'steps' => ['Відкрити бланк посилки', "Ввести в «Пошта» {$addr}", 'Натиснути «Надіслати»'],
                'expected' => 'Бланк показує помилку: в адресі має бути @', 'actual' => "Бланк прийнято з адресою {$addr}",
                'wrong' => "Бланк прийнято з адресою {$lat}@poshta.bv", 'guess' => 'Мабуть, інтернет повільний', 'extra' => 'Наклеїти марку'];
            break;
        case 'long':
            $len = $rng->pick([25, 26, 27, 28, 29, 30, 35, 36, 37, 38, 39, 40]);   // «з 26 літер»: числа без форми «літери»
            $i = ['place' => 'post', 'facts' => ['Межа поля «Імʼя»: 20 літер', "Ввели імʼя з {$len} літер", 'Збережено лише перші 20, без попередження'],
                'story' => "{$name} вписує в бланк повне імʼя з {$len} літер. Бланк зберігає лише перші 20 і нічого не каже.",
                'title' => "Поле «Імʼя» мовчки обрізає імʼя з {$len} літер до 20", 'vague' => 'Імʼя зберігається дивно',
                'steps' => ['Відкрити бланк посилки', "Ввести імʼя з {$len} літер", 'Натиснути «Надіслати»'],
                'expected' => 'Бланк попереджає: не більше 20 літер', 'actual' => "Бланк мовчки зберіг лише 20 літер із {$len}",
                'wrong' => "Бланк мовчки зберіг лише 10 літер із {$len}", 'guess' => 'Мабуть, бланк дуже старий', 'extra' => 'Зважити посилку'];
            break;
        case 'dup':
            $book = $rng->pick(BV_BOOKS);
            $r = $rng->int(2, 6);
            $r2 = $r + 1;
            $i = ['place' => 'library', 'facts' => ["Таблиця видачі, рядок {$r}: «{$book}»", "Рядок {$r2}: «{$book}» — те саме", 'Видали лише одну книжку'],
                'story' => "{$name} бере в бібліотеці «{$book}». У таблиці видачі книжка зʼявляється двічі: у рядках {$r} і {$r2}.",
                'title' => "Книжка «{$book}» записана двічі (рядки {$r} і {$r2})", 'vague' => 'Таблиця дивна',
                'steps' => ['Відкрити таблицю видачі', "Видати книжку «{$book}» один раз", "Подивитися рядки {$r} і {$r2}"],
                'expected' => 'Книжка записана один раз', 'actual' => "Книжка записана двічі: рядки {$r} і {$r2}",
                'wrong' => 'Книжка записана тричі', 'guess' => 'Мабуть, хтось двічі натиснув кнопку', 'extra' => 'Поставити книжку на полицю'];
            break;
        default:   // date
            $d = $rng->pick(['30.02', '31.02', '31.04', '31.06', '31.09', '31.11']);
            $i = ['place' => 'library', 'facts' => ["Дата повернення: {$d}", 'Таблиця зберегла рядок', 'Такого дня в календарі немає'],
                'story' => "{$name} записує книжку й випадково вводить дату повернення {$d}. Таблиця зберігає рядок без жодної помилки.",
                'title' => "Таблиця приймає неможливу дату повернення {$d}", 'vague' => 'Дати поламалися',
                'steps' => ['Відкрити таблицю видачі', "Вписати дату повернення {$d}", 'Зберегти рядок'],
                'expected' => 'Таблиця показує помилку: такої дати немає', 'actual' => "Таблиця зберегла дату {$d}",
                'wrong' => 'Таблиця зберегла дату 01.01', 'guess' => 'Мабуть, календар у бібліотеці старий', 'extra' => 'Витерти пил із полиці'];
            $kind = 'date';
    }
    $i['emotion'] = ['automat' => 'Нічого не працює!!!', 'post' => 'Жах, а не бланк!', 'library' => 'Усе зламалося!!!'][$i['place']];

    return ['kind' => $kind, 'from' => $name] + $i;
}

/** Випадковий вид поломки: з усіх місць або з одного. */
function bv_report_kind(BvRng $rng, ?string $place = null): string
{
    $kinds = $place !== null ? BV_REPORT_KINDS[$place] : array_merge(...array_values(BV_REPORT_KINDS));

    return $rng->pick($kinds);
}

function bv_report_steps_text(array $steps): string
{
    return implode(' → ', $steps);
}

/** Картки на вибір: [[текст, вид], …] (вид 'ok' — правильна) → перемішані тексти, індекс правильної, види за індексом. */
function bv_report_cards(BvRng $rng, array $cards): array
{
    $cards = $rng->shuffle($cards);
    $ok = 0;
    foreach ($cards as $k => $c) {
        if ($c[1] === 'ok') {
            $ok = $k;
        }
    }

    return ['texts' => array_column($cards, 0), 'ok' => $ok, 'kinds' => array_column($cards, 1)];
}

/** Рядок записки: label (Заголовок / Кроки / Очікувано / Фактично / Ще) + text. */
function bv_rl(string $label, string $text): array
{
    return ['label' => $label, 'text' => $text];
}

/** Основа правил сцени. */
function bv_report_rules(array $inc, string $kind, string $mode, array $lines, array $bugDefs, array $hints, string $intro, array $extra = []): array
{
    return ['type' => 'report_scene', 'kind' => $kind, 'mode' => $mode, 'place' => $inc['place'], 'place_title' => BV_REPORT_PLACES[$inc['place']],
        'from' => $inc['from'], 'facts' => $inc['facts'], 'story' => $extra['story'] ?? null, 'lines' => $lines,
        'bugs' => array_column($bugDefs, 'id'), 'bug_defs' => $bugDefs, 'hints' => $hints, 'intro' => $intro] + $extra;
}

// ---------- Місії Рівня 4 «Ратуша» -----------------------------------------------------------------------------

/** 4.1 «Розмитий заголовок» (title): заголовок записки замінити на чіткий. */
function bv_report_gen_title(BvRng $rng, int $missionId): array
{
    $inc = bv_report_incident($rng, bv_report_kind($rng));
    $pool = ['emotion' => $inc['emotion'], 'urgent' => 'Терміново полагодьте!', 'vague' => $inc['vague'], 'guess' => $inc['guess']];
    $badKind = $rng->pick(['emotion', 'urgent', 'vague']);
    $bad = $pool[$badKind];
    unset($pool[$badKind]);
    $cards = [[$inc['title'], 'ok']];
    foreach ($pool as $k => $t) {
        $cards[] = [$t, $k];
    }
    $c = bv_report_cards($rng, $cards);
    $lines = [bv_rl('Заголовок', $bad), bv_rl('Кроки', bv_report_steps_text($inc['steps'])), bv_rl('Очікувано', $inc['expected']),
        bv_rl('Фактично', $inc['actual'])];
    $def = ['id' => 'title', 'line' => 0, 'card' => $c['ok'], 'kinds' => $c['kinds'],
        'show' => ['title' => 'Чіткий заголовок', 'inp' => '«' . $bad . '»', 'got' => '«' . $inc['title'] . '»',
            'exp' => 'Заголовок каже, що саме зламалося, де і з якими числами.', 'labels' => ['Було', 'Стало', 'Чому так краще'],
            'say' => 'Тепер майстер розуміє все з одного рядка. Короткий і точний заголовок звіту — це title.']];

    return bv_report_rules($inc, 'title', 'fix', $lines, [$def],
        ['Подивіться на заголовок: чи зрозуміло з нього, що саме зламалося?', 'Хороший заголовок має місце, дію і числа з картки «Що сталося насправді».'],
        'Привіт! Я майстер Гайка. У Ратуші скринька повна записок, а майстри не розуміють, що лагодити. '
        . 'Вище, на синій картці, — що сталося насправді. Знайдіть <b>рядок записки, що заважає</b>, і замініть його кращим.',
        ['cards' => $c['texts']]);
}

/** 4.3 «Факт, а не здогадка» (result): рядок «Фактично» (або «Очікувано») із здогадкою замінити фактом. */
function bv_report_gen_result(BvRng $rng, int $missionId): array
{
    $inc = bv_report_incident($rng, bv_report_kind($rng));
    $onActual = $rng->int(1, 3) <= 2;
    if ($onActual) {
        $badKind = $rng->pick(['guess', 'vague']);
        $bad = $badKind === 'guess' ? $inc['guess'] : $rng->pick(['Усе погано', 'Щось пішло не так']);
        $cards = [[$inc['actual'], 'ok'], [$inc['expected'], 'swap'], [$inc['wrong'], 'wrong'],
            $badKind === 'guess' ? ['Щось пішло не так', 'vague'] : [$inc['guess'], 'guess']];
        $line = 3;
        $show = ['title' => 'Факт замість здогадки', 'say' => 'Фактично — те, що видно: числа, слова на екрані, що видав автомат. Те, що вийшло насправді, — це result.'];
    } else {
        $bad = $rng->pick(['Мабуть, має працювати нормально', 'Щоб усе було добре']);
        $cards = [[$inc['expected'], 'ok'], [$inc['actual'], 'swap'], ['Щоб усе працювало', 'vague'], [$inc['guess'], 'guess']];
        $line = 2;
        $show = ['title' => 'Точне «очікувано»', 'say' => 'Очікувано — як мало бути за правилом, точно й без «мабуть». Тоді майстер порівняє це з результатом — result.'];
    }
    $c = bv_report_cards($rng, $cards);
    $lines = [bv_rl('Заголовок', $inc['title']), bv_rl('Кроки', bv_report_steps_text($inc['steps'])),
        bv_rl('Очікувано', $onActual ? $inc['expected'] : $bad), bv_rl('Фактично', $onActual ? $bad : $inc['actual'])];
    $def = ['id' => 'result', 'line' => $line, 'card' => $c['ok'], 'kinds' => $c['kinds'],
        'show' => $show + ['inp' => '«' . $bad . '»', 'got' => '«' . $c['texts'][$c['ok']] . '»',
            'exp' => 'У звіті лише те, що бачили, без здогадок про причину.', 'labels' => ['Було', 'Стало', 'Чому так краще']]];

    return bv_report_rules($inc, 'result', 'fix', $lines, [$def],
        ['Шукайте рядок, де написано «мабуть» або нічого конкретного.', 'Порівняйте рядки записки з карткою «Що сталося насправді»: факт має збігатися з нею.'],
        'Ця записка майже готова, але один рядок зіпсовано здогадкою. Знайдіть <b>рядок, де немає факту</b>, і замініть його тим, що сталося насправді.',
        ['cards' => $c['texts']]);
}

/** 4.4 «Одна поломка — один звіт» (issue): у записці дві поломки, рядки другої — у новий звіт. */
function bv_report_gen_issue(BvRng $rng, int $missionId): array
{
    $place = $rng->pick(array_keys(BV_REPORT_KINDS));
    [$ka, $kb] = array_slice($rng->shuffle(BV_REPORT_KINDS[$place]), 0, 2);
    $a = bv_report_incident($rng, $ka);
    $b = bv_report_incident($rng, $kb);
    $body = [bv_rl('Кроки', bv_report_steps_text($a['steps'])), bv_rl('Очікувано', $a['expected']), bv_rl('Фактично', $a['actual'])];
    // Рядки другої поломки мають ті самі підписи (Кроки / Фактично / Очікувано): відрізнити їх можна лише за змістом —
    // вони не про те, що в заголовку й на картці «Що сталося насправді».
    $extraB = [bv_rl('Фактично', $b['actual']), bv_rl('Очікувано', $b['expected'])];
    if ($rng->int(0, 1) === 1) {
        array_unshift($extraB, bv_rl('Кроки', bv_report_steps_text($b['steps'])));
    }
    // Рядки другої поломки — у випадкові місця тіла записки; порядок рядків кожної поломки між собою зберігається.
    $n = count($body) + count($extraB);
    $bPos = array_slice($rng->shuffle(range(0, $n - 1)), 0, count($extraB));
    sort($bPos);
    $mixed = [];
    $ia = 0;
    $ib = 0;
    for ($k = 0; $k < $n; $k++) {
        $mixed[] = in_array($k, $bPos, true) ? $extraB[$ib++] + ['b' => true] : $body[$ia++];
    }
    $lines = array_merge([bv_rl('Заголовок', $a['title'])], $mixed);
    $bLines = [];
    foreach ($lines as $k => $l) {
        if (!empty($l['b'])) {
            $bLines[] = $k;
        }
        unset($lines[$k]['b']);
    }
    $lines = array_values($lines);
    $def = ['id' => 'issue', 'lines' => $bLines,
        'show' => ['title' => 'Дві поломки — два звіти', 'inp' => 'Один звіт про дві поломки', 'got' => 'Новий звіт: «' . $b['title'] . '»',
            'exp' => 'Кожну поломку лагодять і перевіряють окремо, тому й звіт — окремий.', 'labels' => ['Було', 'Стало', 'Чому так краще'],
            'say' => 'Тепер одну поломку можна полагодити, не чекаючи на іншу. Одна поломка в одному звіті — це issue.']];

    return bv_report_rules($a, 'issue', 'split', $lines, [$def],
        ['Заголовок записки — про першу поломку. Які рядки говорять про щось зовсім інше?', 'Друга поломка займає 2 або 3 рядки. Перенесіть їх усі разом.'],
        'У цій записці змішалися <b>дві різні поломки</b>. Позначте всі рядки другої поломки й перенесіть їх у новий звіт. Заголовок лишається з першою.',
        ['split_title' => $b['title']]);
}

/** 4.5 «Звіт від початку до кінця» (description): скласти звіт із карток за історією мешканця. */
function bv_report_gen_build(BvRng $rng, int $missionId): array
{
    $inc = bv_report_incident($rng, bv_report_kind($rng));
    $steps = $inc['steps'];
    $missing = $steps;
    array_splice($missing, 1, 1);
    $extra = $steps;
    array_splice($extra, $rng->int(1, 2), 0, [$inc['extra']]);
    $slots = [];
    foreach ([
        'title'    => ['Заголовок', [[$inc['title'], 'ok'], [$inc['vague'], 'vague'], [$inc['emotion'], 'emotion']]],
        'steps'    => ['Кроки', [[bv_report_steps_text($steps), 'ok'], [bv_report_steps_text($missing), 'missing'], [bv_report_steps_text($extra), 'extra']]],
        'expected' => ['Очікувано', [[$inc['expected'], 'ok'], [$inc['guess'], 'guess'], [$inc['actual'], 'swap']]],
        'actual'   => ['Фактично', [[$inc['actual'], 'ok'], ['Щось пішло не так', 'vague'], [$inc['wrong'], 'wrong']]],
    ] as $key => [$label, $cards]) {
        $c = bv_report_cards($rng, $cards);
        $slots[] = ['key' => $key, 'label' => $label, 'options' => $c['texts'], 'ok' => $c['ok'], 'kinds' => $c['kinds']];
    }
    $def = ['id' => 'report',
        'show' => ['title' => 'Повний звіт', 'inp' => $inc['title'], 'got' => bv_report_steps_text($steps),
            'exp' => 'Очікувано: ' . $inc['expected'] . '. Фактично: ' . $inc['actual'] . '.', 'labels' => ['Заголовок', 'Кроки', 'Результат'],
            'say' => 'Заголовок, кроки, очікувано і фактично — майстер може повторити й полагодити. Такий опис поломки — це description.']];

    return bv_report_rules($inc, 'build', 'build', [], [$def],
        ['Для кожного поля є одна картка без здогадок, емоцій і зайвого.', 'Кроки мають повторювати історію: усі дії, які призвели до поломки, і нічого зайвого.'],
        'Мешканець розповів історію, а записати її не встиг. Складіть <b>повний звіт</b>: для кожного поля виберіть одну картку й віддайте звіт майстру.',
        ['story' => $inc['story'], 'slots' => $slots]);
}

// ---------- Публічний вигляд, ввід, дія ------------------------------------------------------------------------

/** Що бачить браузер: тексти записки, картки й поля без позначок «правильно» (ok, kinds, line, lines — лише на сервері). */
function bv_report_public(array $r): array
{
    $pub = ['type' => 'report_scene', 'kind' => $r['kind'], 'mode' => $r['mode'], 'place' => $r['place'], 'place_title' => $r['place_title'],
        'from' => $r['from'], 'facts' => $r['facts'], 'story' => $r['story'], 'lines' => $r['lines'], 'total' => count($r['bugs']),
        'min_found' => (int) $r['min_found'], 'intro' => $r['intro'], 'hints' => count($r['hints']), 'max_actions' => bv_scene_max_actions(),
        'max_wrong' => bv_report_max_wrong()];
    if ($r['mode'] === 'fix') {
        $pub['cards'] = $r['cards'];
    }
    if ($r['mode'] === 'build') {
        $pub['slots'] = array_map(static fn(array $s) => ['key' => $s['key'], 'label' => $s['label'], 'options' => $s['options']], $r['slots']);
    }

    return $pub;
}

function bv_report_bug_card(array $r, string $bug): array
{
    foreach ($r['bug_defs'] as $b) {
        if ($b['id'] === $bug) {
            return $b['show'];
        }
    }

    return ['title' => 'Поломка', 'inp' => '', 'got' => '', 'exp' => '', 'say' => ''];
}

/** Очищення вводу: fix → {line, card}; split → список рядків (унікальні, у межах записки); build → {ключ поля: варіант}. */
function bv_report_clean(array $r, string $op, mixed $input): ?array
{
    if (!is_array($input)) {
        return null;
    }
    $isIdx = static fn($v, int $n): bool => is_int($v) && $v >= 0 && $v < $n;
    if ($op === 'fix' && $r['mode'] === 'fix') {
        if (array_diff(array_keys($input), ['line', 'card']) !== [] || !$isIdx($input['line'] ?? null, count($r['lines']))
            || !$isIdx($input['card'] ?? null, count($r['cards']))) {
            return null;
        }

        return ['line' => $input['line'], 'card' => $input['card']];
    }
    if ($op === 'split' && $r['mode'] === 'split') {
        if (!array_is_list($input) || count($input) > count($r['lines'])) {
            return null;
        }
        foreach ($input as $v) {
            if (!$isIdx($v, count($r['lines']))) {
                return null;
            }
        }
        $out = array_values(array_unique($input));
        sort($out);

        return $out;
    }
    if ($op === 'build' && $r['mode'] === 'build') {
        $out = [];
        foreach ($r['slots'] as $s) {
            $v = $input[$s['key']] ?? null;
            if ($v !== null && !$isIdx($v, count($s['options']))) {
                return null;
            }
            $out[$s['key']] = $v;
        }
        if (array_diff(array_keys($input), array_keys($out)) !== []) {
            return null;
        }

        return $out;
    }

    return [];   // чужа для режиму дія — реакція «info» у bv_scene_report_act
}

/**
 * Дія в записці. Реакція: tone, text, result (bug|useless|info|ok), line/lines (для показу), wrong_left, locked,
 * slots_wrong (лише назви полів, у яких помилка, — без правильних варіантів).
 * @return array{0: array, 1: array}
 */
function bv_scene_report_act(array $r, array $state, string $op, array $in): array
{
    $react = ['tone' => 'ok', 'text' => '', 'result' => 'ok', 'wallet' => null];
    $wrongMax = bv_report_max_wrong();
    $def = $r['bug_defs'][0];
    $hit = false;
    $wrong = false;
    $expectOp = ['fix' => 'fix', 'split' => 'split', 'build' => 'build'][$r['mode']];
    if ($op !== $expectOp || $in === []) {
        $txt = ['fix' => 'Позначте рядок записки, виберіть картку й натисніть «Замінити рядок».',
            'split' => 'Позначте рядки другої поломки й натисніть «Перенести в новий звіт».',
            'build' => 'Виберіть картку для кожного поля й натисніть «Віддати звіт майстру».'][$r['mode']];

        return [['tone' => 'info', 'text' => $txt, 'result' => 'info', 'wallet' => null], $state];
    }
    if ((int) ($state['wr'] ?? 0) >= $wrongMax) {
        return [['tone' => 'info', 'text' => 'Забагато хибних спроб. Майстер просить почати з новою запискою.', 'result' => 'info',
            'locked' => true, 'wallet' => null], $state];
    }
    if (in_array($def['id'], (array) $state['f'], true)) {
        return [['tone' => 'info', 'text' => 'Цю записку вже виправлено. Здайте роботу майстру.', 'result' => 'info', 'wallet' => null], $state];
    }
    if ($r['mode'] === 'fix') {
        if ($in['line'] !== $def['line']) {
            $wrong = true;
            $react['wrong_line'] = $in['line'];
            $react['text'] = 'Рядок «' . $r['lines'][$in['line']]['label'] . '» у порядку — він збігається з тим, що сталося. Шукайте інший.';
        } elseif ($in['card'] !== $def['card']) {
            $wrong = true;
            $react['text'] = 'Рядок вибрано правильно, але картка не підходить. ' . (BV_REPORT_WHY[$def['kinds'][$in['card']] ?? 'wrong'] ?? '');
        } else {
            $hit = true;
            $react['text'] = 'Так краще! Майстер прочитав рядок і все зрозумів.';
            $react['line'] = $in['line'];
            $react['new_text'] = $r['cards'][$in['card']];
        }
    } elseif ($r['mode'] === 'split') {
        $need = $def['lines'];
        $extra = array_values(array_diff($in, $need));
        $miss = array_values(array_diff($need, $in));
        if ($extra === [] && $miss === []) {
            $hit = true;
            $react['text'] = 'Готово: друга поломка тепер у своєму звіті.';
            $react['lines'] = $need;
        } else {
            $wrong = true;
            $parts = [];
            if (in_array(0, $extra, true)) {
                $parts[] = 'Заголовок говорить про першу поломку — він лишається.';
            } elseif ($extra !== []) {
                $parts[] = 'Серед позначених є рядок про першу поломку.';
            }
            if ($miss !== []) {
                $parts[] = 'Про другу поломку є ще рядки, які ви не позначили.';
            }
            $react['text'] = implode(' ', $parts);
        }
    } else {
        $bad = [];
        $why = [];
        foreach ($r['slots'] as $s) {
            $v = $in[$s['key']];
            if ($v === null) {
                return [['tone' => 'info', 'text' => 'Виберіть картку для кожного поля: «' . $s['label'] . '» ще порожнє.', 'result' => 'info', 'wallet' => null], $state];
            }
            if ($v !== $s['ok']) {
                $bad[] = $s['label'];
                $why[] = '«' . $s['label'] . '»: ' . bv_lcfirst(BV_REPORT_WHY[$s['kinds'][$v] ?? 'wrong'] ?? '');
            }
        }
        if ($bad === []) {
            $hit = true;
            $react['text'] = 'Майстер прочитав звіт від початку до кінця: усе зрозуміло, можна лагодити.';
        } else {
            $wrong = true;
            $react['text'] = 'Майстер повернув звіт. ' . implode(' ', $why);
            $react['slots_wrong'] = $bad;
        }
    }
    if ($hit) {
        $state['f'][] = $def['id'];
        $card = bv_report_bug_card($r, $def['id']);
        $react = ['tone' => 'bad', 'result' => 'bug', 'bug' => $card, 'bugs' => [$card], 'repeat_bug' => false] + $react;
    }
    if ($wrong) {
        $state['wr'] = (int) ($state['wr'] ?? 0) + 1;
        $state['u'] = (int) $state['u'] + 1;
        $react['result'] = 'useless';
        $react['wrong_left'] = max(0, $wrongMax - (int) $state['wr']);
        $react['locked'] = (int) $state['wr'] >= $wrongMax;
    }
    $state['a'][] = ['o' => $op, 'i' => mb_substr(json_encode($in, JSON_UNESCAPED_UNICODE), 0, 200), 'r' => $react['result'], 'b' => $hit ? $def['id'] : null];

    return [$react, $state];
}
