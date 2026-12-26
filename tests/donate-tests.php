<?php

declare(strict_types=1);

/**
 * AI LAB HUB — донати: посилання на банку monobank і (за прапорцем) номер картки,
 * налаштування не затираються релізами, імпортами SQL і старими формами; зміни
 * пишуться в журнал аудиту без значень; у репозиторії немає реальних номерів карток.
 *   php tests/donate-tests.php            — усе (частина з БД — лише якщо є config/database.php)
 *   php tests/donate-tests.php --no-build — без збірки архіву (build-deploy.ps1)
 * Лише CLI. Тестові значення в site_settings ставляться тимчасово; наприкінці відновлюються
 * попередні значення, а ключі, яких до тесту не було, видаляються за ключем (PK таблиці).
 * Тестовий номер — явно вигаданий «0000 0000 0000 0000»; після тесту його прибрано.
 * Записи журналу аудиту, створені тестом, видаляються за id. Реальні значення тест не друкує.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
$fails = 0;
$total = 0;
$skips = 0;
function check(bool $cond, string $label): void
{
    global $fails, $total;
    $total++;
    echo ($cond ? '  OK   ' : '  FAIL ') . $label . "\n";
    if (!$cond) {
        $fails++;
    }
}
function skip(string $label): void
{
    global $skips;
    $skips++;
    echo "  SKIP {$label}\n";
}

require_once $root . '/app/donations.php';

const T_JAR = 'https://send.monobank.ua/jar/TESTdonate001';
const T_CARD = '0000 0000 0000 0000';   // явно вигаданий тестовий номер
const T_CARD_DIGITS = '0000000000000000';
const T_HOLDER = 'Тест Тестовий';

// ---------------------------------------------------------------- 1. Перевірка посилання
echo "1. Перевірка посилання на банку\n";
foreach ([T_JAR, 'https://monobank.ua/jar/abc', 'https://SEND.monobank.ua/jar/abc'] as $u) {
    check(donate_jar_url_ok($u), "приймає {$u}");
}
foreach (['http://send.monobank.ua/jar/abc', 'https://evil.com/send.monobank.ua', 'https://send.monobank.ua.evil.com/jar',
          'https://x@send.monobank.ua/jar', 'https://send.monobank.ua:8443/jar', 'https://send.monobank.ua/jar/a"onclick',
          'javascript:alert(1)', '', 'https://privat24.ua/x'] as $u) {
    check(!donate_jar_url_ok($u), 'відхиляє ' . ($u === '' ? '(порожнє)' : $u));
}
[$vals, $errs] = donate_validate(['donate_jar_url' => 'https://evil.com/x', 'donate_enabled' => '1']);
check($errs !== [], 'форма: чужий домен — помилка');
[$vals, $errs] = donate_validate(['donate_jar_url' => T_JAR, 'donate_enabled' => '1', 'donate_card_number' => T_CARD]);
check($errs === [] && $vals['donate_jar_url'] === T_JAR, 'форма: коректне посилання зберігається');
check(!array_key_exists('donate_card_number', $vals), 'без маркера donate_card_form форма не чіпає номер картки');
check(array_keys($vals) === array_values(array_diff(array_keys(DONATE_FIELDS), DONATE_CARD_FIELDS)), 'без маркера — лише поля, крім картки');

echo "1b. Перевірка номера картки\n";
$card = static fn(string $n, string $show = '1'): array => donate_validate(['donate_card_form' => '1', 'donate_card_number' => $n, 'donate_show_card' => $show]);
[$vals, $errs] = $card('0000000000000000');
check($errs === [] && $vals['donate_card_number'] === T_CARD, '16 цифр без пробілів → зберігається групами по 4');
[$vals, $errs] = $card(' 0000 0000  0000 0000 ');
check($errs === [] && $vals['donate_card_number'] === T_CARD, 'зайві пробіли нормалізуються');
foreach (['0000-0000-0000-0000', '0000 0000 0000 000', '0000 0000 0000 00000', '0000 0000 0000 000a', '+380 0000 0000 0000'] as $n) {
    check($card($n)[1] !== [], "хибний формат відхилено: «{$n}»");
}
[$vals, $errs, $notes] = $card('0000 0000 0000 0001');
check($errs === [] && $notes !== [] && str_contains(implode(' ', $notes), 'Луна'), 'хибна сума Луна — зберігається з попередженням');
[$vals, $errs] = $card('');
check($errs === [] && $vals['donate_card_number'] === '' && $vals['donate_show_card'] === '1', 'порожній номер дозволено (очищення)');
[$vals, $errs] = donate_validate(['donate_card_form' => '1', 'donate_card_holder' => "<b>Тест</b>\nрядок"]);
check($errs !== [], 'отримувач: лише один рядок');

// ---------------------------------------------------------------- 2. Код: IBAN ніде не виводиться
echo "2. Код сторінок не виводить IBAN/SWIFT\n";
foreach (['public/donate.php', 'app/donations-admin.php', 'public/crm-donations.php', 'app/donation-history.php', 'app/footer.php'] as $f) {
    $src = (string) @file_get_contents($root . '/' . $f);
    check($src !== '' && !preg_match('/donate_iban|donate_swift/', $src), "{$f}: немає полів IBAN/SWIFT");
}
check(!preg_match('#https://(send\.)?monobank\.ua/jar/[A-Za-z0-9]{6,}#', (string) file_get_contents($root . '/public/donate.php')), 'donate.php: посилання не зашите в коді');

// ---------------------------------------------------------------- 3. Підвал
echo "3. Підвал\n";
check((bool) preg_match('#<a\b[^>]*href="/donate\.php"#', (string) file_get_contents($root . '/app/footer.php')), 'app/footer.php: пункт «Донат» веде на /donate.php');

// ---------------------------------------------------------------- 4. SQL не затирає налаштування донатів
echo "4. SQL-файли (database/, hosting-upload/)\n";
$sqlFiles = array_merge(glob($root . '/database/*.sql') ?: [], glob($root . '/database/batches/*.sql') ?: [], glob($root . '/hosting-upload/*/*.sql') ?: []);
$bad = [];
foreach ($sqlFiles as $f) {
    $t = (string) file_get_contents($f);
    if (preg_match("/(INSERT|REPLACE|UPDATE)[^;]*site_settings[^;]*'donate_/is", $t)
        || preg_match('/(DROP\s+TABLE|TRUNCATE|DELETE\s+FROM|REPLACE\s+INTO|UPDATE)\s+[`]?site_settings/is', $t)
        || preg_match('/INSERT\s+INTO\s+[`]?site_settings(?![^;]*ON\s+DUPLICATE\s+KEY\s+UPDATE\s+setting_value\s*=\s*setting_value)/is', $t)) {
        $bad[] = basename($f);
    }
}
check(count($sqlFiles) > 10, 'знайдено SQL-файли (' . count($sqlFiles) . ')');
check($bad === [], 'жоден SQL не перезаписує site_settings / donate_*' . ($bad ? ': ' . implode(', ', $bad) : ''));

// ---------------------------------------------------------------- 5–6. З БД: рендер сторінки й імпорт SQL
$pdo = null;
if (is_file($root . '/config/database.php')) {
    try {
        $pdo = require $root . '/config/database.php';
        $pdo->query('SELECT 1 FROM site_settings LIMIT 1');
    } catch (Throwable $e) {
        $pdo = null;
    }
}

function render_donate(string $lang = 'uk'): string
{
    // Окремий процес: свіжий кеш site_settings і сесія. Раннер — тимчасовий файл
    // (escapeshellarg на Windows прибирає подвійні лапки з коду для php -r).
    static $runner = null;
    if ($runner === null) {
        $runner = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'donate-render-' . getmypid() . '.php';
        file_put_contents($runner, '<?php $_SERVER["REQUEST_METHOD"] = "GET"; $_SERVER["HTTP_HOST"] = "ai-lab-hub.test";'
            . ' $_COOKIE["alh_lang"] = $argv[1] ?? "uk";'
            . ' $_SERVER["REQUEST_URI"] = "/donate.php"; $_SERVER["SCRIPT_NAME"] = "/donate.php";'
            . ' chdir(' . var_export(dirname(__DIR__) . '/public', true) . '); include "donate.php";');
        register_shutdown_function(static fn() => @unlink($runner));
    }

    return (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($runner) . ' ' . escapeshellarg($lang) . ' 2>&1');
}

if ($pdo === null) {
    skip('5–6: немає config/database.php або таблиці site_settings — тести з БД пропущено');
} else {
    $keys = ['donate_enabled', 'donate_jar_url', 'donate_show_qr', 'donate_card_number', 'donate_show_card', 'donate_card_holder'];
    $auditFrom = null;
    try {
        $auditFrom = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM admin_audit_log')->fetchColumn();
    } catch (Throwable $e) {
        skip('немає таблиці admin_audit_log — застосуйте database/migration-2026-12-18-admin-audit-log.sql');
    }
    $in = implode(',', array_fill(0, count($keys), '?'));
    $st = $pdo->prepare("SELECT setting_key, setting_value FROM site_settings WHERE setting_key IN ($in)");
    $st->execute($keys);
    $saved = $st->fetchAll(PDO::FETCH_KEY_PAIR);
    try {
        echo "5. Сторінка /donate.php\n";
        // 5a. Порожній номер: сторінка працює, блоку картки немає, банка працює.
        site_settings_save($pdo, ['donate_enabled' => '1', 'donate_jar_url' => T_JAR, 'donate_show_qr' => '1', 'donate_card_number' => '', 'donate_show_card' => '1', 'donate_card_holder' => T_HOLDER]);
        $html = render_donate();
        check(str_contains($html, '</html>'), 'порожній номер: сторінка дорендерена');
        check(!str_contains($html, 'data-donate-card') && !str_contains($html, T_HOLDER), 'порожній номер: блоку картки немає');
        check((bool) preg_match('#class="donate-btn" href="' . preg_quote(T_JAR, '#') . '"#', $html), 'порожній номер: кнопка банки є');
        check(str_contains($html, 'data-qr="' . T_JAR . '"'), 'порожній номер: QR того ж посилання');

        // 5b. Тестовий номер + прапорець: блок видно.
        site_settings_save($pdo, ['donate_card_number' => T_CARD, 'donate_show_card' => '1']);
        $html = render_donate();
        check(str_contains($html, 'data-donate-card') && str_contains($html, '>' . T_CARD . '</span>'), 'номер + прапорець: блок картки з номером групами по 4');
        check(str_contains($html, 'data-copy="' . T_CARD_DIGITS . '"') && str_contains($html, 'class="donate-copy"'), 'кнопка «Скопіювати» копіює цифри без пробілів');
        check(str_contains($html, 'window.DONATE_I18N') && str_contains($html, '"copied":"Скопійовано"') && str_contains($html, '/assets/js/donate.js'), 'підтвердження «Скопійовано» й скрипт копіювання підключено');
        check(str_contains($html, T_HOLDER) && str_contains($html, 'Отримувач') && str_contains($html, 'Картка monobank'), 'UA: підписи «Картка monobank», «Номер картки», «Отримувач»');
        check(substr_count($html, 'href="' . T_JAR . '"') >= 2, 'поруч із карткою — посилання на банку');
        $en = render_donate('en');
        check(str_contains($en, 'monobank card') && str_contains($en, 'Card number') && str_contains($en, 'Recipient') && str_contains($en, '"copied":"Copied"') && str_contains($en, '>Copy</span>'), 'EN: підписи блоку перекладено');
        check(str_contains($en, '<html lang="en"'), 'EN: сторінка англійською');
        check(str_contains($html, 'name="viewport"') && str_contains($html, '@media (max-width: 420px)'), 'мобільна верстка (viewport + 390 px)');

        site_settings_save($pdo, ['donate_jar_url' => '']);
        $html = render_donate();
        check(str_contains($html, 'data-donate-card') && !str_contains($html, 'class="donate-btn"'), 'без посилання, з номером: лише блок картки');
        site_settings_save($pdo, ['donate_jar_url' => T_JAR]);

        site_settings_save($pdo, ['donate_card_number' => '1234']);
        check(!str_contains(render_donate(), 'data-donate-card'), 'некоректний номер у БД не публікується');
        site_settings_save($pdo, ['donate_card_number' => T_CARD]);

        // 5c. Вимкнути прапорець — блок зникає.
        site_settings_save($pdo, ['donate_show_card' => '0']);
        $html = render_donate();
        check(!str_contains($html, 'data-donate-card') && !str_contains($html, T_CARD), 'прапорець вимкнено: блоку й номера немає');
        $st5 = donate_status($pdo);
        check($st5['card'] === 'заповнено' && !$st5['card_shown'], 'стан: «заповнено, показ вимкнено»');
        require_once $root . '/app/config-status.php';
        $rows = array_values(array_filter(config_status($pdo), static fn(array $r): bool => str_contains($r['name'], 'реквізити донатів')));
        check(count($rows) === 1 && !str_contains(json_encode($rows, JSON_UNESCAPED_UNICODE), T_CARD_DIGITS) && !str_contains(json_encode($rows, JSON_UNESCAPED_UNICODE), T_CARD), 'стан системи: рядок «Реквізити донатів» без значення');
        site_settings_save($pdo, ['donate_show_card' => '1']);
        check((bool) preg_match('#<a\b[^>]*href="/donate\.php"#', $html), 'підвал сторінки: пункт «Донат» → /donate.php');

        site_settings_save($pdo, ['donate_jar_url' => '', 'donate_show_card' => '0']);
        $html = render_donate();
        check(!str_contains($html, 'class="donate-btn"') && !str_contains($html, 'monobank.ua/jar'), 'без посилання: кнопки немає');
        check(str_contains($html, 'Скоро'), 'без посилання: текст «Скоро»');
        check(donate_status($pdo)['configured'] === false && str_contains(donate_status_warning_html($pdo), 'не налаштовано'), 'без посилання: CRM — «не налаштовано» з попередженням');

        site_settings_save($pdo, ['donate_jar_url' => 'https://evil.com/jar/x']);
        $html = render_donate();
        check(!str_contains($html, 'evil.com'), 'некоректне посилання в БД не публікується');

        site_settings_save($pdo, ['donate_jar_url' => T_JAR, 'donate_enabled' => '0']);
        check(!str_contains(render_donate(), 'class="donate-btn"'), 'сторінку вимкнено: кнопки немає');

        echo "6. Імпорт SQL / синхронізація / стара форма не затирають значення\n";
        site_settings_save($pdo, ['donate_enabled' => '1', 'donate_jar_url' => T_JAR, 'donate_card_number' => T_CARD, 'donate_show_card' => '1']);
        $ran = 0;
        foreach ($sqlFiles as $f) {
            $t = (string) file_get_contents($f);
            if (!str_contains($t, 'site_settings')) {
                continue;
            }
            $t = preg_replace('/^\s*--.*$/m', '', $t) ?? '';
            foreach (preg_split('/;\s*\n/', $t) ?: [] as $stmt) {
                if (preg_match('/^\s*(CREATE\s+TABLE\s+IF\s+NOT\s+EXISTS\s+site_settings|INSERT\s+IGNORE\s+INTO\s+site_settings)/is', $stmt)) {
                    $pdo->exec($stmt);
                    $ran++;
                }
            }
        }
        site_settings($pdo, true);
        $cfg = donate_config($pdo);
        check($ran > 0, "виконано інструкцій SQL для site_settings: {$ran}");
        check($cfg['donate_jar_url'] === T_JAR && $cfg['donate_enabled'] === '1', 'після імпорту посилання й перемикач не змінилися');
        check($cfg['donate_card_number'] === T_CARD && $cfg['donate_show_card'] === '1', 'після імпорту номер картки й прапорець не змінилися');
        check(donate_status($pdo)['configured'], 'після імпорту: «налаштовано»');

        // Стара/закешована форма без полів картки (немає donate_card_form) не затирає номер.
        [$vals] = donate_validate(['donate_enabled' => '1', 'donate_jar_url' => T_JAR]);
        site_settings_save($pdo, $vals);
        site_settings($pdo, true);
        check(donate_config($pdo)['donate_card_number'] === T_CARD, 'форма без полів картки: номер не затерто');

        echo "6b. Журнал аудиту й попередження\n";
        if ($auditFrom === null) {
            skip('журнал аудиту — немає таблиці');
        } else {
            $before = donate_config($pdo);
            site_settings_save($pdo, ['donate_card_number' => '']);
            admin_audit_settings($pdo, 1, 'donate_settings', $before, ['donate_card_number' => ''] + $before, ['donate_show_card']);
            $before = donate_config($pdo);
            [$vals] = $card(T_CARD);
            site_settings_save($pdo, $vals);
            admin_audit_settings($pdo, 1, 'donate_settings', $before, $vals, ['donate_show_card']);
            $log = $pdo->query('SELECT target, detail FROM admin_audit_log WHERE id > ' . $auditFrom . ' ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
            check(in_array(['target' => 'donate_card_number', 'detail' => 'cleared'], $log, true) && in_array(['target' => 'donate_card_number', 'detail' => 'filled'], $log, true), 'журнал: зафіксовано «очищено» і «заповнено» номера');
            $dump = json_encode($pdo->query('SELECT * FROM admin_audit_log WHERE id > ' . $auditFrom)->fetchAll(PDO::FETCH_ASSOC), JSON_UNESCAPED_UNICODE);
            check(!str_contains($dump, T_CARD_DIGITS) && !str_contains($dump, T_CARD), 'журнал: значення номера не записано');
            check(donate_status_warning_html($pdo) === '' || !str_contains(donate_status_warning_html($pdo), 'раніше було заповнено'), 'номер заповнено — попередження немає');
            // Імітація затирання поза адмінкою (наприклад, імпорт старого дампу).
            site_settings_save($pdo, ['donate_card_number' => '']);
            $w = donate_status_warning_html($pdo);
            check(str_contains($w, 'Номер картки порожній (раніше було заповнено)') && str_contains($w, 'не через цю форму'), 'затерто поза адмінкою: попередження «Номер картки порожній (раніше було заповнено)»');
            check(!str_contains($w, T_CARD_DIGITS), 'попередження без значення');
        }
    } finally {
        // Відновлення: попередні значення назад, нові ключі — видалити за ключем.
        $restore = array_intersect_key($saved, array_flip($keys));
        if ($restore !== []) {
            site_settings_save($pdo, $restore);
        }
        $del = $pdo->prepare('DELETE FROM site_settings WHERE setting_key = :k');
        foreach (array_diff($keys, array_keys($saved)) as $k) {
            $del->execute([':k' => $k]);
        }
        $st->execute($keys);
        check($st->fetchAll(PDO::FETCH_KEY_PAIR) == $saved, 'тестові значення прибрано, попередні відновлено');
        if ($auditFrom !== null) {
            $pdo->prepare('DELETE FROM admin_audit_log WHERE id > :id')->execute([':id' => $auditFrom]);
            check((int) $pdo->query('SELECT COUNT(*) FROM admin_audit_log WHERE id > ' . $auditFrom)->fetchColumn() === 0, 'тестові записи журналу аудиту прибрано');
        }
        site_settings($pdo, true);
        check(!str_contains(json_encode(site_settings($pdo)), T_CARD_DIGITS) && !str_contains(json_encode(site_settings($pdo), JSON_UNESCAPED_UNICODE), T_CARD), 'тестового номера в site_settings не лишилося');
    }
}

// ---------------------------------------------------------------- 6c. Репозиторій без номерів карток
echo "6c. У файлах репозиторію немає номерів карток\n";
$cardLike = static function (string $text): bool {
    if (!preg_match_all('/(?<!\d)\d{4}([ -]?)\d{4}\1\d{4}\1\d{4}(?!\d)/', $text, $m)) {
        return false;
    }
    foreach ($m[0] as $hit) {
        $d = donate_digits($hit);
        if (!preg_match('/^0+$/', $d) && donate_luhn_ok($d)) {
            return true;
        }
    }
    return false;
};
$tracked = array_filter(explode("\n", (string) shell_exec('git -C ' . escapeshellarg($root) . ' ls-files')));
$hits = [];
foreach ($tracked as $rel) {
    if (!preg_match('/\.(php|js|sql|txt|md|json|html|csv|ps1)$/', $rel) || str_contains($rel, '/vendor/')) {
        continue;
    }
    $c = (string) @file_get_contents($root . '/' . $rel);
    if ($cardLike($c)) {
        $hits[] = $rel;
    }
}
check(count($tracked) > 100, 'файлів у git: ' . count($tracked));
check($hits === [], 'жодного 16-значного номера з коректною сумою Луна (php/js/sql/txt/…)' . ($hits ? ': ' . implode(', ', $hits) : ''));

// ---------------------------------------------------------------- 7. Збірка
echo "7. Збірка build-deploy.ps1\n";
if (in_array('--no-build', $argv, true) || PHP_OS_FAMILY !== 'Windows') {
    skip('збірку пропущено');
} else {
    $zip = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'donate-test-' . getmypid() . '.zip';
    $out = (string) shell_exec('powershell -NoProfile -ExecutionPolicy Bypass -File ' . escapeshellarg($root . '\\scripts\\build-deploy.ps1')
        . ' -Output ' . escapeshellarg($zip) . ' 2>&1');
    if (!is_file($zip)) {
        if (str_contains($out, 'uncommitted changes')) {
            skip('збірку не зібрано: незакомічені зміни в public/ чи app/ (запустіть після коміту)');
        } else {
            check(false, 'архів зібрано: ' . trim(substr($out, 0, 400)));
        }
    } else {
        // Розпакувати (tar є у Windows 10+; розширення zip у PHP може не бути) і перевірити вміст.
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'donate-test-' . getmypid();
        @mkdir($dir);
        $tar = (getenv('SystemRoot') ?: 'C:\Windows') . '\System32\tar.exe';   // не GNU tar із Git (не розуміє «C:»)
        shell_exec(escapeshellarg($tar) . ' -xf ' . escapeshellarg($zip) . ' -C ' . escapeshellarg($dir) . ' 2>&1');
        $cfgEntries = [];
        $leak = [];
        $count = 0;
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $fi) {
            $n = str_replace(DIRECTORY_SEPARATOR, '/', substr($fi->getPathname(), strlen($dir) + 1));
            $count++;
            if (str_starts_with($n, 'config/') && $n !== 'config/languages.php') {
                $cfgEntries[] = $n;
            }
            if (preg_match('/\.(php|sql|md|js)$/', $n)) {
                $c = (string) file_get_contents($fi->getPathname());
                if (preg_match('#https://(send\.)?monobank\.ua/jar/[A-Za-z0-9]{6,}#', $c) || (!str_contains($n, '/vendor/') && $cardLike($c))
                    || preg_match("/(INSERT|REPLACE|UPDATE)[^;]*site_settings[^;]*'donate_/is", $c)) {
                    $leak[] = $n;
                }
            }
        }
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $fi) {
            $fi->isDir() ? @rmdir($fi->getPathname()) : @unlink($fi->getPathname());
        }
        @rmdir($dir);
        @unlink($zip);
        check($count > 100, "архів розпаковано ({$count} файлів)");
        check(str_contains($out, 'Done:'), 'архів зібрано');
        check($cfgEntries === [], 'в архіві немає config/, крім languages.php' . ($cfgEntries ? ': ' . implode(', ', $cfgEntries) : ''));
        check($leak === [], 'в архіві немає посилання на банку й SQL, що пише donate_*' . ($leak ? ': ' . implode(', ', $leak) : ''));
    }
}

echo "\nУсього: {$total}, провалено: {$fails}, пропущено: {$skips}\n";
exit($fails === 0 ? 0 : 1);
