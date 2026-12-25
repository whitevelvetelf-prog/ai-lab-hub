<?php

declare(strict_types=1);

/**
 * AI LAB HUB — дві мови сайту: UA (оригінал) і EN.
 *
 * Тексти інтерфейсу — lang/uk.php і lang/en.php (ті самі ключі). Автоперекладу немає: сайт не звертається до сервісів
 * перекладу, обидві версії пише редакція. Англійські тексти карток, тарифів, категорій, статей і оголошень —
 * див. app/translation-cache.php.
 *
 * Підключати до будь-якого виводу, одразу після app/auth.php (або першим, якщо auth на сторінці не потрібен):
 *   require_once __DIR__ . '/../app/translations.php';
 * У шаблонах: <?= t('nav_home') ?>
 *
 * Поточна мова — current_lang() (єдине джерело правди): ?lang= при відкритті сторінки → кукі alh_lang →
 * сесія → профіль (users.ui_lang) → українська. Перемикання: посилання на ту саму сторінку з ?lang=xx;
 * фонові запити (fetch/XHR) ?lang= не змінюють.
 */

require_once __DIR__ . '/translation-cache.php';

// Сесія стартує в auth.php (з безпечними параметрами кукі: HttpOnly, SameSite=Lax) — щоб кукі не створювалась без них,
// якщо цей файл підключено раніше за auth.php.
require_once __DIR__ . '/auth.php';

/**
 * Посади директорів для приватних форм заявки (public/apply-ceo.php,
 * public/apply-exec-director.php) та кабінету (public/account.php).
 *   ключ         — у admin_requests.position і як технічний ідентифікатор форми;
 *   label        — людський підпис (зберігається в users.position, показується
 *                  в кабінеті/CRM замість ролі);
 *   capacity     — скільки людей можуть обіймати посаду одночасно
 *                  (Генеральний — 1, Виконавчий — 2).
 * Роль кандидата після підтвердження — 'admin' (рівень доступу до CRM).
 */
const DIRECTOR_POSITIONS = [
    'ceo'           => ['label' => 'Генеральний директор', 'capacity' => 1],
    'exec_director' => ['label' => 'Виконавчий директор',  'capacity' => 2],
];

/** Людський підпис посади директора за ключем, або null для невідомого/порожнього. */
function director_position_label(?string $key): ?string
{
    if ($key === null || $key === '') {
        return null;
    }

    return DIRECTOR_POSITIONS[$key]['label'] ?? null;
}

/** Скільки людей можуть обіймати цю посаду одночасно (0 — невідома посада). */
function director_position_capacity(?string $key): int
{
    if ($key === null || $key === '') {
        return 0;
    }

    return DIRECTOR_POSITIONS[$key]['capacity'] ?? 0;
}

/** Кукі з обраною мовою: зберігає вибір і для гостей, і після закінчення сесії (рік). */
const LANG_COOKIE = 'alh_lang';

/**
 * Поточна мова інтерфейсу — ЄДИНЕ джерело правди для сторінок, AJAX і API (ніяких власних перевірок $_GET['lang']):
 *   1) ?lang= в адресі — обробляється нижче (lang_apply_url_param()) лише для відкриття сторінки й одразу
 *      зберігається в кукі (path=/, рік), сесію й профіль;
 *   2) кукі alh_lang — вибір людини на цьому пристрої, головніша за сесію (сесія лише її дзеркало);
 *   3) сесія (кукі заблоковані / iPhone-застосунок загубив кукі — тоді кукі відновлюється з сесії);
 *   4) профіль залогіненого (users.ui_lang) — щоб вибір тримався на інших пристроях;
 *   5) заголовок X-Alh-Lang від fetch() сторінки (public/assets/js/lang-switch.js) — лише коли кукі нема;
 *   6) інакше — українська.
 * Неактивні коди мови ігноруються.
 */
function current_lang(): string
{
    $active = active_lang_codes();
    $ok = static fn($v): bool => is_string($v) && in_array($v, $active, true);

    $cookie = $_COOKIE[LANG_COOKIE] ?? null;
    if ($ok($cookie)) {
        // Сесія — лише дзеркало кукі: стара мова в сесії більше ніколи не перебиває новий вибір.
        if (session_status() === PHP_SESSION_ACTIVE && ($_SESSION['lang'] ?? null) !== $cookie) {
            $_SESSION['lang'] = $cookie;
        }

        return $cookie;
    }
    $sess = $_SESSION['lang'] ?? null;
    if ($ok($sess)) {
        lang_cookie_write($sess);   // кукі загубилась (iOS-застосунок, очищення) — відновлюємо

        return $sess;
    }
    $profile = lang_profile_get();
    if ($ok($profile)) {
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['lang'] = $profile;
        }
        lang_cookie_write($profile);

        return $profile;
    }
    $hdr = $_SERVER['HTTP_X_ALH_LANG'] ?? null;
    if ($ok($hdr)) {
        return $hdr;
    }
    return translation_source_lang();
}

/** Чи людина вже обирала мову на цьому пристрої (кукі alh_lang з увімкненою мовою). */
function lang_chosen(): bool
{
    $c = $_COOKIE[LANG_COOKIE] ?? null;

    return is_string($c) && in_array($c, active_lang_codes(), true);
}

/** Записує кукі alh_lang (path=/ на весь сайт, рік, не HttpOnly — її читає lang-switch.js). */
function lang_cookie_write(string $lang): void
{
    $_COOKIE[LANG_COOKIE] = $lang;
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }
    setcookie(LANG_COOKIE, $lang, [
        'expires'  => time() + 365 * 86400,
        'path'     => '/',
        'secure'   => function_exists('app_request_is_https') ? app_request_is_https() : !empty($_SERVER['HTTPS']),
        'httponly' => false,
        'samesite' => 'Lax',
    ]);
}

/** Мова з профілю залогіненого (users.ui_lang, міграція 2026-12-14) або null. Один запит на сторінку. */
function lang_profile_get(): ?string
{
    static $cache = [];
    $uid = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
    if ($uid <= 0) {
        return null;
    }
    if (!array_key_exists($uid, $cache)) {
        $cache[$uid] = null;
        try {
            $st = translation_pdo()->prepare('SELECT ui_lang FROM users WHERE id = ?');
            $st->execute([$uid]);
            $v = $st->fetchColumn();
            $cache[$uid] = is_string($v) && $v !== '' ? $v : null;
        } catch (Throwable $e) {
            // Колонки ще нема (міграція не виконана) — працюємо без профілю.
        }
    }

    return $cache[$uid];
}

/** Зберігає мову в профіль залогіненого (тихо, якщо колонки ще нема). */
function lang_profile_save(string $lang, ?int $uid = null): void
{
    $uid ??= isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
    if ($uid <= 0) {
        return;
    }
    try {
        translation_pdo()->prepare('UPDATE users SET ui_lang = ? WHERE id = ? AND (ui_lang IS NULL OR ui_lang <> ?)')
            ->execute([$lang, $uid, $lang]);
    } catch (Throwable $e) {
        // Колонки ще нема — вибір усе одно живе в кукі й сесії.
    }
}

/**
 * Після входу: пристрій уже має вибір (кукі) — він головний і йде в профіль; нема — мова з профілю (з іншого пристрою).
 * Викликає auth_login() (app/auth.php).
 */
function lang_after_login(int $uid): void
{
    if (lang_chosen()) {
        $lang = (string) $_COOKIE[LANG_COOKIE];
        $_SESSION['lang'] = $lang;
        lang_profile_save($lang, $uid);

        return;
    }
    $p = lang_profile_get();
    if ($p !== null && in_array($p, active_lang_codes(), true)) {
        $_SESSION['lang'] = $p;
        lang_cookie_write($p);
    }
}

/**
 * Адреса без параметра lang (та hl): для «повернутися сюди» (next, back) — щоб перехід назад не скидав
 * людину на мову, яка колись стояла в адресі. Шлях і решта параметрів — без змін.
 */
function lang_strip_param(string $uri): string
{
    $hash = '';
    if (($p = strpos($uri, '#')) !== false) {
        $hash = substr($uri, $p);
        $uri = substr($uri, 0, $p);
    }
    $q = strpos($uri, '?');
    if ($q === false) {
        return $uri . $hash;
    }
    $path = substr($uri, 0, $q);
    $parts = array_filter(explode('&', substr($uri, $q + 1)), static function (string $kv): bool {
        $k = strtolower(urldecode(explode('=', $kv, 2)[0]));

        return $kv !== '' && preg_match('/^(lang|hl)(\[.*\])?$/', $k) !== 1;
    });

    return $path . ($parts !== [] ? '?' . implode('&', $parts) : '') . $hash;
}

/**
 * Чи це відкриття сторінки людиною (перехід за посиланням, адресний рядок, закладка), а не фоновий запит
 * сторінки (fetch / XHR / картинка / скрипт). Лише відкриття сторінки з ?lang= змінює вибір мови: фоновий
 * запит реклами з &lang=uk (до 2026-12-14) мовчки повертав людині українську на наступній сторінці.
 */
function lang_request_is_navigation(): bool
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        return false;
    }
    if (($_SERVER['HTTP_X_ALH_LANG_ONLY'] ?? '') === '1') {
        return true;   // перемикач мови, що змінює тексти на місці (місія Багвіля) — явний вибір людини
    }
    if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) || isset($_SERVER['HTTP_X_ALH_LANG'])) {
        return false;
    }
    $mode = strtolower((string) ($_SERVER['HTTP_SEC_FETCH_MODE'] ?? ''));
    if ($mode !== '') {
        return $mode === 'navigate';
    }
    $dest = strtolower((string) ($_SERVER['HTTP_SEC_FETCH_DEST'] ?? ''));

    return $dest === '' || in_array($dest, ['document', 'iframe', 'frame'], true);
}

/**
 * Канонічна адреса з урахуванням ?lang=: сторінку відкрито з ?lang=xx (увімкнена мова) — canonical теж із ?lang=xx,
 * щоб він збігався з її hreflang (app/lang-switch.php: lang_hreflang_tags()). Без ?lang= — адреса без змін.
 */
function lang_canonical(string $url): string
{
    $lang = $_GET['lang'] ?? null;
    if (!is_string($lang) || !in_array($lang, active_lang_codes(), true) || preg_match('/[?&]lang=/', $url)) {
        return $url;
    }
    $hash = '';
    if (($p = strpos($url, '#')) !== false) {
        $hash = substr($url, $p);
        $url = substr($url, 0, $p);
    }

    return $url . (str_contains($url, '?') ? '&' : '?') . 'lang=' . rawurlencode($lang) . $hash;
}

/**
 * Зберігає обрану мову: кукі alh_lang на рік (path=/), сесія і профіль залогіненого — щоб вибір лишався на всіх
 * наступних сторінках, після закриття браузера й на інших пристроях. Неактивні коди тихо ігноруються.
 * Кукі функціональна (вибір самого користувача), тому не залежить від згоди на необовʼязкові кукі.
 */
function set_lang(string $lang): bool
{
    if (!in_array($lang, active_lang_codes(), true)) {
        return false;
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['lang'] = $lang;
    }
    lang_cookie_write($lang);
    lang_profile_save($lang);

    return true;
}

/**
 * Власне PDO-з'єднання для перекладу статичних написів — створюється
 * лише за потреби (кеш-міс у ui_translations, див. t() нижче), тож
 * сторінки, які й без цього не працюють з БД, зайвого з'єднання не платять.
 */
function translation_pdo(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = require __DIR__ . '/../config/database.php';
    }

    return $pdo;
}

/**
 * Напис за ключем поточною мовою: lang/<мова>.php. Ключа нема в EN — український текст; нема ніде — сам ключ.
 */
function t(string $key): string
{
    foreach ([current_lang(), translation_source_lang()] as $lang) {
        $v = lang_file($lang)[$key] ?? null;
        if (is_string($v) && $v !== '') {
            return $v;
        }
    }

    return $key;
}

/**
 * Пара «українською / англійською»: uk → [0], en → [1] (порожній — український текст).
 *
 * @param array{0: string, 1?: string} $pair
 */
function tr_pair(array $pair, ?string $lang = null): string
{
    $uk = (string) ($pair[0] ?? '');
    if (($lang ?? current_lang()) === translation_source_lang()) {
        return $uk;
    }
    $en = (string) ($pair[1] ?? '');

    return $en !== '' ? $en : $uk;
}

/**
 * tr_pair() для шаблону з плейсхолдерами {name}.
 *
 * @param array{0: string, 1?: string} $pair
 * @param array<string, string|int> $vars
 */
function tr_fmt(array $pair, array $vars = [], ?string $lang = null): string
{
    $map = [];
    foreach ($vars as $k => $v) {
        $map['{' . $k . '}'] = (string) $v;
    }

    return strtr(tr_pair($pair, $lang), $map);
}

/**
 * Двомовний документ (масиви однакової будови) поточною мовою.
 *
 * @param array<mixed> $uk
 * @param array<mixed> $en
 * @return array<mixed>
 */
function tr_doc(array $uk, array $en, ?string $lang = null): array
{
    return ($lang ?? current_lang()) === translation_source_lang() || $en === [] ? $uk : $en;
}

/** Open Graph: og:locale поточної мови. */
function og_locale(?string $lang = null): string
{
    return ($lang ?? current_lang()) === 'en' ? 'en_US' : 'uk_UA';
}

/**
 * Назва категорії/підкатегорії поточною мовою: name (UA) або name_en; англійської нема — українська.
 *
 * @param array{name: string, name_en?: string|null} $row
 */
function localized_name(array $row): string
{
    return tr_pair([(string) $row['name'], trim((string) ($row['name_en'] ?? ''))]);
}

/**
 * Текстове поле сутності з БД поточною мовою (тарифи, реклама): UA — $row[$field], EN — таблиця перекладів,
 * інакше український текст (cached_translation()).
 *
 * @param array<string, mixed> $row Рядок із БД; має містити 'id'.
 */
function localized_field(PDO $pdo, string $table, string $idColumn, array $row, string $field): string
{
    return cached_translation($pdo, $table, [$idColumn => (int) $row['id'], 'field_name' => $field], current_lang(), (string) ($row[$field] ?? ''));
}

/**
 * Короткі описи для карток списку (каталог, «Моя добірка») поточною мовою, одним запитом на 1000 карток.
 * EN-тексту нема — український, 'fallback' = true (картка показує позначку «Available in Ukrainian only»).
 *
 * @param list<array<string, mixed>> $products Рядки з 'id' і 'short_description'.
 * @return array<int, array{text: string, fallback: bool}> За id продукту.
 */
function localized_short_descriptions(PDO $pdo, array $products): array
{
    $lang = current_lang();
    $foreign = $lang !== translation_source_lang();
    $result = [];
    foreach ($products as $p) {
        $text = (string) ($p['short_description'] ?? '');
        $result[(int) $p['id']] = ['text' => $text, 'fallback' => $foreign && trim($text) !== ''];
    }
    if (!$foreign) {
        return $result;
    }
    foreach (array_chunk(array_keys($result), 1000) as $ids) {
        $st = $pdo->prepare(
            "SELECT product_id, translated_text FROM product_translations
              WHERE field_name = 'short_description' AND lang = ? AND translated_text <> '' AND product_id IN ("
            . implode(',', array_map('intval', $ids)) . ')'
        );
        $st->execute([$lang]);
        foreach ($st->fetchAll(PDO::FETCH_NUM) as [$pid, $text]) {
            $result[(int) $pid] = ['text' => (string) $text, 'fallback' => false];
        }
    }

    return $result;
}

/*
 * ?lang=<код> в адресі — так працює перемикач мови (app/lang-switch.php): посилання на ту саму сторінку з ?lang=xx.
 * Вибір зберігається (сесія + кукі alh_lang на рік) і сторінка показується одразу цією мовою — без перенаправлення,
 * параметр лишається в адресі (її можна скопіювати й поділитися). Невідома або вимкнена мова (сайт — лише uk і en) → українська і 301 на адресу без lang, без помилки.
 */
if (isset($_GET['lang']) && lang_request_is_navigation()) {
    $alhLangParam = is_string($_GET['lang']) ? strtolower(trim($_GET['lang'])) : '';
    if (!set_lang($alhLangParam)) {
        // Мови нема серед увімкнених (сайт лише uk + en; старі посилання ?lang=de, ?lang=fr, ?lang=ru …) — українська,
        // і 301 на ту саму адресу без lang (без помилки й без циклу: у новій адресі lang уже нема).
        set_lang(translation_source_lang());
        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            $alhTo = lang_strip_param((string) ($_SERVER['REQUEST_URI'] ?? '/'));
            if ($alhTo === '' || $alhTo[0] !== '/' || str_starts_with($alhTo, '//')) {
                $alhTo = '/';
            }
            header('Cache-Control: no-store');
            header('Location: ' . $alhTo, true, 301);
            exit;
        }
    }
    unset($alhLangParam);
    // Сторінка, що змінює тексти на місці (місія Багвіля, public/assets/js/lang-switch.js), запитує ту саму адресу
    // з ?lang=xx лише щоб зберегти вибір: кукі й сесію вже записано — сторінку не рендеримо (і не рахуємо переглядом).
    if (($_SERVER['HTTP_X_ALH_LANG_ONLY'] ?? '') === '1') {
        header('Cache-Control: no-store');
        http_response_code(204);
        exit;
    }
}
// Сторінки залежать від мови в кукі: проміжні кеші (хостинг, браузер) не мають віддати її іншою мовою.
if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('Vary: Cookie', false);
}
