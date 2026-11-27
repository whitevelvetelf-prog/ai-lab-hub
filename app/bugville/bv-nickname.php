<?php

declare(strict_types=1);

/**
 * Багвіль — ігровий псевдонім для рейтингу (міграція № 42). Не повʼязаний з логіном, іменем акаунта чи поштою.
 *
 * Правила: 3–20 символів; українські й латинські літери, цифри, пробіл, «_», «-»; один пробіл підряд (зайві пробіли
 * прибираються самі); хоча б одна літера. Заборонено: пошта, телефони (7+ цифр), посилання й месенджери, лайка, образи,
 * мова ненависті, службові назви (config/bugville_blocklist.php, з обходами на кшталт цифр замість літер).
 * Два слова з великої літери («Олена Петренко») — не помилка, а попередження «не вказуйте справжнє ім'я»: зберігаємо
 * лише після підтвердження гравця.
 * Унікальність — за nickname_norm (регістр і схожі символи O/0, l/1/І, кирилиця/латиниця однакового вигляду; без пробілів,
 * «_» і «-»), UNIQUE-індекс у БД, тож і два одночасні запити не займуть один псевдонім.
 * Зміна — не частіше ніж раз на bugville_nickname_change_days днів (перший вибір і вибір після скидання адміном — вільні).
 * Повідомлення гравцю — дружні, без згадки, яке саме слово не підійшло.
 */

require_once __DIR__ . '/bv-config.php';

const BV_NICK_MIN = 3;
const BV_NICK_MAX = 20;
/** Дозволені символи: латиниця, українська абетка (без ы, э, ъ, ё), цифри, пробіл, _ і -. */
const BV_NICK_CHARS = '/^[A-Za-z0-9АБВГҐДЕЄЖЗИІЇЙКЛМНОПРСТУФХЦЧШЩЬЮЯабвгґдеєжзиіїйклмнопрстуфхцчшщьюя _-]+$/u';

const BV_NICK_MESSAGES = [
    'length' => 'Псевдонім має бути від 3 до 20 символів.',
    'chars' => 'У псевдонімі можна використовувати українські або латинські літери, цифри, пробіл, «_» і «-».',
    'letters' => 'Додайте в псевдонім хоча б одну літеру.',
    'contact' => 'Схоже на контакти. Не вказуйте пошту, номер телефону чи посилання — придумайте ігрове імʼя.',
    'blocked' => 'Такий псевдонім не підійде. Спробуйте інший — наприклад, з назвою улюбленої тварини чи предмета.',
    'taken' => 'Цей псевдонім уже зайнятий (або дуже схожий на зайнятий). Спробуйте інший.',
    'real_name' => 'Схоже на справжнє імʼя та прізвище. Не вказуйте справжнє імʼя — краще придумайте ігрове. Якщо це не ваше імʼя, підтвердіть вибір.',
    'too_soon' => 'Псевдонім можна змінювати раз на %d днів. Наступна зміна — з %s.',
    'not_player' => 'Спершу збережіть прогрес у грі (акаунт 16+), а тоді оберіть псевдонім.',
    'locked' => 'Зараз псевдонім змінити не можна. Якщо це помилка, напишіть нам через «Контакти».',
];

/** Підказка біля поля вводу. */
const BV_NICK_HINT = 'Не вказуйте справжнє імʼя, прізвище, пошту чи номер телефону.';

/** Прибрати зайві пробіли: обрізати краї, кілька пробілів підряд → один. */
function bv_nick_clean(string $raw): string
{
    return trim((string) preg_replace('/\s+/u', ' ', $raw));
}

/**
 * Нормалізація для унікальності: малі літери; схожі символи → один (O/0/о → o, l/1/I/і/ї → i, кирилиця, що виглядає як
 * латиниця, → латиниця); без пробілів, «_» і «-».
 */
function bv_nick_norm(string $nick): string
{
    $s = mb_strtolower(bv_nick_clean($nick), 'UTF-8');
    $s = strtr($s, [
        'а' => 'a', 'в' => 'b', 'е' => 'e', 'є' => 'e', 'з' => '3', 'і' => 'i', 'ї' => 'i', 'й' => 'i', 'к' => 'k', 'м' => 'm',
        'н' => 'h', 'о' => 'o', 'р' => 'p', 'с' => 'c', 'т' => 't', 'у' => 'y', 'х' => 'x', 'ь' => 'b',
        '0' => 'o', '1' => 'i', 'l' => 'i', '|' => 'i',
    ]);

    return mb_substr((string) preg_replace('/[\s_\-№]+/u', '', $s), 0, 40);
}

/** Кирилиця → латиниця для порівняння зі списком (лише для перевірки, не для показу). */
function bv_nick_translit(string $s): string
{
    return strtr($s, [
        'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'h', 'ґ' => 'g', 'д' => 'd', 'е' => 'e', 'є' => 'ie', 'ж' => 'zh', 'з' => 'z',
        'и' => 'i', 'і' => 'i', 'ї' => 'ii', 'й' => 'i', 'к' => 'k', 'л' => 'l', 'м' => 'm', 'н' => 'n', 'о' => 'o', 'п' => 'p',
        'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u', 'ф' => 'f', 'х' => 'h', 'ц' => 'c', 'ч' => 'ch', 'ш' => 'sh', 'щ' => 'shch',
        'ь' => '', 'ю' => 'iu', 'я' => 'ia', 'ы' => 'i', 'э' => 'e', 'ъ' => '', 'ё' => 'io',
    ]);
}

/** Спільна латинська форма: g/h/x → h, y → i, q → k, ck → k, kh → h, ph → f; лише літери; подвоєння згорнуто. */
function bv_nick_canon(string $latin): string
{
    $s = (string) preg_replace('/[^a-z]+/', '', $latin);   // спершу без розділювачів: «f_u_c_k» = «fuck»
    $s = strtr($s, ['ck' => 'k', 'kh' => 'h', 'ph' => 'f']);
    $s = strtr($s, ['g' => 'h', 'x' => 'h', 'y' => 'i', 'q' => 'k']);

    return (string) preg_replace('/(.)\1+/', '$1', $s);
}

/**
 * Форми тексту для порівняння зі списком заборонених: цифри як літери двома способами (3 → e / z, 4 → a / ch)
 * і третя — латинські літери й цифри, що виглядають як кириличні («CYKA» → «сука», «бл9дь» → «блядь»).
 * @return list<string>
 */
function bv_nick_forms(string $text): array
{
    $s = mb_strtolower($text, 'UTF-8');
    $common = ['0' => 'o', '1' => 'i', '5' => 's', '6' => 'b', '7' => 't', '8' => 'b', '9' => 'g', '@' => 'a', '$' => 's', '!' => 'i', '|' => 'i'];
    $forms = [
        bv_nick_canon(bv_nick_translit(strtr($s, $common + ['3' => 'e', '4' => 'a']))),
        bv_nick_canon(bv_nick_translit(strtr($s, $common + ['3' => 'z', '4' => 'ch']))),
        bv_nick_canon(bv_nick_translit(strtr($s, ['c' => 'с', 'y' => 'у', 'x' => 'х', 'p' => 'р', 'b' => 'в', 'h' => 'н', 'u' => 'и',
            'n' => 'п', '3' => 'з', '6' => 'б', '4' => 'ч', '9' => 'я', '0' => 'о', '1' => 'і']))),
    ];

    return array_values(array_unique($forms));
}

/** Список заборонених у підготовленому вигляді (кеш на запит; тести підміняють через $GLOBALS['bv_blocklist']). */
function bv_nick_blocklist(): array
{
    static $cache = null;
    if (isset($GLOBALS['bv_blocklist'])) {
        $cache = null;
    }
    if ($cache !== null) {
        return $cache;
    }
    $file = dirname(__DIR__, 2) . '/config/bugville_blocklist.php';
    $raw = $GLOBALS['bv_blocklist'] ?? (is_file($file) ? (array) require $file : []);
    $prep = static function (array $list): array {
        $out = [];
        foreach ($list as $w) {
            $c = bv_nick_canon(bv_nick_translit(mb_strtolower((string) $w, 'UTF-8')));
            if (strlen($c) >= 3) {
                $out[$c] = true;
            }
        }

        return array_keys($out);
    };
    $words = [];
    foreach ((array) ($raw['words'] ?? []) as $w) {
        $c = bv_nick_canon(bv_nick_translit(mb_strtolower((string) $w, 'UTF-8')));
        if ($c !== '') {
            $words[$c] = true;
        }
    }
    $cache = [
        'stems' => $prep(array_merge((array) ($raw['stems'] ?? []), (array) ($raw['reserved'] ?? []))),
        'contacts' => $prep((array) ($raw['contacts'] ?? [])),
        'words' => array_keys($words),
        'raw' => array_values(array_filter(array_map(static fn($r) => mb_strtolower((string) $r, 'UTF-8'), (array) ($raw['raw'] ?? [])))),
    ];

    return $cache;
}

/** Чи схоже на «Імʼя Прізвище»: рівно два слова, кожне з великої літери, далі малі. */
function bv_nick_looks_like_name(string $nick): bool
{
    return preg_match('/^\p{Lu}\p{Ll}{1,}[ _-]\p{Lu}\p{Ll}{1,}$/u', $nick) === 1;
}

/**
 * Перевірка без БД. @return array{ok:bool, nickname:string, norm:string, error?:string, warning?:string}
 * error: length | chars | letters | contact | blocked; warning: real_name (зберігати лише після підтвердження).
 */
function bv_nick_check(string $raw): array
{
    $nick = bv_nick_clean($raw);
    $out = ['ok' => false, 'nickname' => $nick, 'norm' => bv_nick_norm($nick)];
    $len = mb_strlen($nick, 'UTF-8');
    if ($len < BV_NICK_MIN || $len > BV_NICK_MAX) {
        return $out + ['error' => 'length'];
    }
    if (preg_match(BV_NICK_CHARS, $nick) !== 1) {
        return $out + ['error' => 'chars'];
    }
    if (preg_match('/\p{L}/u', $nick) !== 1) {
        return $out + ['error' => 'letters'];
    }
    if (preg_match_all('/\d/', $nick) >= 7) {
        return $out + ['error' => 'contact'];
    }
    $bl = bv_nick_blocklist();
    $lower = mb_strtolower($nick, 'UTF-8');
    foreach ($bl['raw'] as $r) {
        if (str_contains($lower, $r)) {
            return $out + ['error' => 'blocked'];
        }
    }
    $forms = bv_nick_forms($nick);
    foreach ($forms as $f) {
        foreach ($bl['contacts'] as $c) {
            if (str_contains($f, $c)) {
                return $out + ['error' => 'contact'];
            }
        }
    }
    foreach ($forms as $f) {
        foreach ($bl['stems'] as $st) {
            if (str_contains($f, $st)) {
                return $out + ['error' => 'blocked'];
            }
        }
    }
    // Короткі слова — лише як окреме слово псевдоніма або весь псевдонім.
    $tokens = preg_split('/[ _-]+/u', $nick, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $tokens[] = $nick;
    foreach ($tokens as $t) {
        foreach (bv_nick_forms($t) as $f) {
            if ($f !== '' && in_array($f, $bl['words'], true)) {
                return $out + ['error' => 'blocked'];
            }
        }
    }
    $out['ok'] = true;
    if (bv_nick_looks_like_name($nick)) {
        $out['warning'] = 'real_name';
    }

    return $out;
}

function bv_nick_message(string $code, array $r = []): string
{
    if ($code === 'too_soon') {
        $days = (int) (bv_cfg('bugville_nickname_change_days') ?: 30);
        $at = isset($r['next_change_at']) ? (new DateTimeImmutable((string) $r['next_change_at'], new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone('Europe/Kyiv'))->format('d.m.Y') : '';

        return sprintf(BV_NICK_MESSAGES['too_soon'], $days, $at);
    }

    return BV_NICK_MESSAGES[$code] ?? BV_NICK_MESSAGES['blocked'];
}

/** Стан гравця для форми: псевдонім, чи можна змінити, видимість. null — не гравець 16+ (або міграції № 42 немає). */
function bv_nick_state(PDO $pdo, int $userId): ?array
{
    try {
        $st = $pdo->prepare('SELECT nickname, nickname_changed_at, show_in_leaderboard, hidden_by_admin, blocked_by_admin, flagged, age_confirmed_at
                             FROM bv_players WHERE user_id = :u');
        $st->execute([':u' => $userId]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable) {
        return null;
    }
    if ($r === false || (string) $r['age_confirmed_at'] === '') {
        return null;
    }
    $next = null;
    if ($r['nickname'] !== null && $r['nickname_changed_at'] !== null) {
        $days = max(0, (int) (bv_cfg('bugville_nickname_change_days') ?? 30));
        $n = (new DateTimeImmutable((string) $r['nickname_changed_at'], new DateTimeZone('UTC')))->modify('+' . $days . ' days');
        if ($n > new DateTimeImmutable(bv_now(), new DateTimeZone('UTC'))) {
            $next = $n->format('Y-m-d H:i:s');
        }
    }

    return ['nickname' => $r['nickname'] !== null ? (string) $r['nickname'] : null, 'next_change_at' => $next,
        'visible' => (int) $r['show_in_leaderboard'] === 1, 'hidden' => (int) $r['hidden_by_admin'] === 1,
        'blocked' => (int) $r['blocked_by_admin'] === 1, 'flagged' => (int) $r['flagged'] === 1];
}

/**
 * Обрати / змінити псевдонім. $confirmName — гравець підтвердив, що «Імʼя Прізвище» не справжнє.
 * $show — разом із першим вибором: показувати в рейтингу (null — не змінювати).
 * @return array{ok:bool, nickname?:string, error?:string, warning?:string, message?:string, next_change_at?:string}
 */
function bv_nick_set(PDO $pdo, int $userId, string $raw, bool $confirmName = false, ?bool $show = null): array
{
    $state = bv_nick_state($pdo, $userId);
    if ($state === null) {
        return ['ok' => false, 'error' => 'not_player', 'message' => bv_nick_message('not_player')];
    }
    if ($state['blocked']) {
        return ['ok' => false, 'error' => 'locked', 'message' => bv_nick_message('locked')];
    }
    $c = bv_nick_check($raw);
    if (!$c['ok']) {
        return ['ok' => false, 'error' => $c['error'], 'message' => bv_nick_message($c['error'])];
    }
    $same = $state['nickname'] !== null && bv_nick_norm($state['nickname']) === $c['norm'];
    if (!$same && $state['next_change_at'] !== null) {
        return ['ok' => false, 'error' => 'too_soon', 'next_change_at' => $state['next_change_at'],
            'message' => bv_nick_message('too_soon', $state)];
    }
    if (isset($c['warning']) && !$confirmName) {
        return ['ok' => false, 'error' => 'confirm', 'warning' => $c['warning'], 'nickname' => $c['nickname'],
            'message' => bv_nick_message('real_name')];
    }
    try {
        if ($same) {
            // Лише інше написання того самого (регістр, пробіл) — без нового відліку 30 днів.
            $pdo->prepare('UPDATE bv_players SET nickname = :n' . ($show !== null ? ', show_in_leaderboard = :v' : '') . ' WHERE user_id = :u')
                ->execute([':n' => $c['nickname'], ':u' => $userId] + ($show !== null ? [':v' => $show ? 1 : 0] : []));
        } else {
            $pdo->prepare('UPDATE bv_players SET nickname = :n, nickname_norm = :nn, nickname_changed_at = :t'
                    . ($show !== null ? ', show_in_leaderboard = :v' : '') . ' WHERE user_id = :u')
                ->execute([':n' => $c['nickname'], ':nn' => $c['norm'], ':t' => bv_now(), ':u' => $userId]
                    + ($show !== null ? [':v' => $show ? 1 : 0] : []));
        }
    } catch (PDOException $e) {
        if ((string) $e->getCode() === '23000') {
            return ['ok' => false, 'error' => 'taken', 'message' => bv_nick_message('taken')];
        }
        throw $e;
    }

    return ['ok' => true, 'nickname' => $c['nickname']];
}

/** «Показувати мене в рейтингу»: вимкнення діє на поточну видачу одразу (сторінка фільтрує живим станом). */
function bv_nick_set_visible(PDO $pdo, int $userId, bool $visible): bool
{
    if (bv_nick_state($pdo, $userId) === null) {
        return false;
    }
    $pdo->prepare('UPDATE bv_players SET show_in_leaderboard = :v WHERE user_id = :u')->execute([':v' => $visible ? 1 : 0, ':u' => $userId]);

    return true;
}

/** Шаблонний псевдонім «Гравець№NNNNN» (адмін скидає образливий); унікальний за nickname_norm. */
function bv_nick_template(PDO $pdo): array
{
    $st = $pdo->prepare('SELECT 1 FROM bv_players WHERE nickname_norm = :n');
    for ($i = 0; $i < 50; $i++) {
        $nick = 'Гравець№' . random_int(10000, 99999);
        $norm = bv_nick_norm($nick);
        $st->execute([':n' => $norm]);
        if ($st->fetchColumn() === false) {
            return [$nick, $norm];
        }
    }
    $nick = 'Гравець№' . random_int(100000, 999999);

    return [$nick, bv_nick_norm($nick)];
}
