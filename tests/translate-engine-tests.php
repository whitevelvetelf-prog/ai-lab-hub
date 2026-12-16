<?php

declare(strict_types=1);

/**
 * AI LAB HUB — тести рушія перекладу (app/translate-engine.php, app/translate-worker.php). Лише локально.
 *
 *   php tests/translate-engine-tests.php http://ai-lab-hub.test
 *
 * 1. Розбиття / складання довгих текстів, перевірка плейсхолдерів, захист імен для Google.
 * 2. Запасний ланцюжок: «зіпсований» ключ Gemini → переклад робить Google; обидва недоступні → null.
 * 3. Сторінка без перекладу: показ запасної мови (EN) / оригіналу і постановка в чергу, без звернень до API.
 * 4. Застарілий переклад (змінився оригінал) → у чергу; повторне відкриття сторінок не робить запитів до API.
 * Звертається до Google Translate на кілька десятків символів (пункт 2). Прибирає лише свої записи (ключі zz_trtest_).
 */

if (PHP_SAPI !== 'cli') {
    exit;
}
$base = rtrim((string) ($argv[1] ?? 'http://ai-lab-hub.test'), '/');
chdir(__DIR__ . '/..');
require_once __DIR__ . '/../app/translate-worker.php';

$pdo = tr_pdo();
$fails = 0;
$total = 0;
$ok = static function (bool $cond, string $msg) use (&$fails, &$total): void {
    $total++;
    if (!$cond) {
        $fails++;
    }
    echo ($cond ? '  OK   ' : '  FAIL ') . $msg . "\n";
};
$usageRows = static fn(): int => (int) $pdo->query('SELECT COUNT(*) FROM translation_usage_log')->fetchColumn();
$enabled = array_keys(tr_enabled_languages());
if (!in_array('de', $enabled, true)) {
    echo "Увімкніть мову de локально (UPDATE languages SET is_enabled = 1 WHERE code = 'de') і повторіть.\n";
    exit(1);
}

echo "== 1. Розбиття, перевірка, захист імен\n";
$t = "Перший абзац.\n\nДругий абзац довший.\n\n\nТретій.";
$sp = tr_split($t, 'text', 20);
$ok(count($sp['parts']) > 1 && tr_join($sp['parts'], $sp['glue']) === $t, 'текст ріжеться за абзацами й складається назад без втрат');
$h = '<p>Один</p>' . "\n" . '<ul><li>а</li><li>б</li></ul><p>Два</p>';
$sp = tr_split($h, 'html', 12);
$ok(tr_join($sp['parts'], $sp['glue']) === $h && !in_array('</ul>', $sp['parts'], true), 'HTML ріжеться лише між блоками (список цілим)');
$ok(tr_valid('Привіт, {name}! У вас %d балів.', 'Hi, {name}! You have %d points.'), 'плейсхолдери збережені → валідно');
$ok(!tr_valid('Привіт, {name}!', 'Hi, name!'), 'зниклий плейсхолдер → невалідно');
$ok(!tr_valid('<b>Увага</b> тут', 'Attention here'), 'зниклий тег → невалідно');
$p = tr_google_protect('Запитай Елю про Notion у грі Багвіль', 'de', ['Notion']);
$ok(str_contains($p, '>Elya<') && str_contains($p, '>Notion<') && str_contains($p, '>Bugville<'), 'Google: Елю → Elya, Багвіль → Bugville, назва продукту захищена');

echo "== 2. Запасний ланцюжок\n";
$GLOBALS['tr_test_gemini_key'] = 'AIzaInvalidTestKeyForFallback000000000';
// Без явного дозволу (масові тексти, CRM-картка) Google не викликається — лише Gemini.
$before = $usageRows();
$res = tr_translate(['Текст без дозволу на Google'], 'de', 'uk');
$prov = $pdo->query('SELECT provider FROM translation_usage_log ORDER BY id DESC LIMIT 1')->fetchColumn();
$ok($res === null && $usageRows() - $before === 1 && $prov === 'gemini', 'без tr_allow_google: тільки Gemini, у Google не пішло');
$GLOBALS['tr_allow_google'] = true;
$GLOBALS['tr_queue_mode'] = true;
$before = $usageRows();
$res = tr_translate(['Текст із черги'], 'de', 'uk');
$ok($res === null && $usageRows() - $before === 1 && !empty($GLOBALS['tr_gemini_down']), 'черга: тільки Gemini; невалідний ключ → tr_gemini_down (черга чекає)');
$GLOBALS['tr_queue_mode'] = false;
$why = null;
$ok(!tr_google_allowed([str_repeat('а', 301)], $why) && $why === 'too long for google', 'довгий текст (> max_text_chars) у Google не йде');
$GLOBALS['tr_test_settings'] = ['google' => ['daily_max_chars' => 1]];
$ok(!tr_google_allowed(['Привіт'], $why) && str_starts_with((string) $why, 'google daily limit'), 'денний ліміт Google: ' . $why);
unset($GLOBALS['tr_test_settings']);
$before = $usageRows();
$res = tr_translate(['Запитай Елю, який інструмент обрати'], 'de', 'uk');
$rows = $pdo->query('SELECT provider, ok, error FROM translation_usage_log ORDER BY id DESC LIMIT 2')->fetchAll(PDO::FETCH_ASSOC);
$prov = array_column($rows, 'provider');
$ok($usageRows() - $before === 2 && in_array('gemini', $prov, true) && in_array('google', $prov, true), 'зіпсований ключ: спершу Gemini (помилка), потім Google — обидва в журналі');
$gem = array_values(array_filter($rows, static fn(array $r): bool => $r['provider'] === 'gemini'))[0] ?? [];
$ok((int) ($gem['ok'] ?? 1) === 0 && (string) ($gem['error'] ?? '') !== '', 'Gemini записано як помилку: ' . mb_substr((string) ($gem['error'] ?? ''), 0, 70));
$ok(is_array($res) && is_string($res[0] ?? null) && str_contains($res[0], 'Elya') && !str_contains($res[0], 'Eli '), 'переклад зробив Google, ім\'я — Elya: ' . (string) ($res[0] ?? 'null'));

$GLOBALS['tr_test_settings'] = ['google' => ['enabled' => false]];
$res = tr_translate(['Ще один текст'], 'de', 'uk');
$ok($res === null, 'Gemini і Google недоступні → null (сторінка покаже оригінал / запасну мову)');
unset($GLOBALS['tr_test_settings'], $GLOBALS['tr_test_gemini_key'], $GLOBALS['tr_allow_google']);

echo "== 3. Нема перекладу: запасна мова й черга\n";
$key = 'zz_trtest_' . bin2hex(random_bytes(3));
$GLOBALS['TRANSLATIONS'][$key] = 'Тестовий напис для перекладу';
$pdo->prepare("INSERT INTO ui_translations (key_name, lang, translated_text, source) VALUES (:k, 'en', 'Test label for translation', 'manual')")->execute([':k' => $key]);
// рядок для пункту 4 — до першого читання карти перекладів (вона кешується на запит)
$pdo->prepare("INSERT INTO ui_translations (key_name, lang, translated_text, source, source_hash) VALUES (:k, 'de', 'Alte Übersetzung', 'auto', :h)")
    ->execute([':k' => $key . 'b', ':h' => tr_hash('Старий текст')]);
$calls = (int) ($GLOBALS['translation_api_calls'] ?? 0);
$_COOKIE[LANG_COOKIE] = 'de';
$shown = t($key);
$ok($shown === 'Test label for translation', 'DE без перекладу → англійська версія: ' . $shown);
$q = $pdo->prepare("SELECT status, source_hash FROM translation_queue WHERE tbl = 'ui_translations' AND item_key = :k AND lang = 'de'");
$q->execute([':k' => $key]);
$row = $q->fetch(PDO::FETCH_ASSOC);
$ok($row !== false && $row['status'] === 'pending' && $row['source_hash'] === tr_hash('Тестовий напис для перекладу'), 'текст поставлено в чергу (pending, з хешем оригіналу)');
$ok((int) ($GLOBALS['translation_api_calls'] ?? 0) === $calls, 'сторінка не зверталась до API');

echo "== 4. Застарілий переклад\n";
$GLOBALS['TRANSLATIONS'][$key . 'b'] = 'Новий текст';
$shown = (static function () use ($key): string {
    return ui_cached($key . 'b', 'Новий текст', 'de');
})();
$q->execute([':k' => $key . 'b']);
$row = $q->fetch(PDO::FETCH_ASSOC);
$ok($shown === 'Alte Übersetzung' && $row !== false && $row['source_hash'] === tr_hash('Новий текст'), 'оригінал змінився: показано старий переклад, новий текст — у черзі');

$ctx = stream_context_create(['http' => ['header' => "Cookie: alh_lang=de\r\n", 'timeout' => 60, 'ignore_errors' => true]]);
$pid = (int) $pdo->query("SELECT id FROM products WHERE status = 'published' AND is_archived = 0 ORDER BY id DESC LIMIT 1")->fetchColumn();
$pages = ['/', '/catalog.php', '/product.php?id=' . $pid, '/blog.php', '/marketplace.php', '/bugville.php'];
foreach ($pages as $u) {
    @file_get_contents($base . $u, false, $ctx);   // перше відкриття — може поставити тексти в чергу
}
$before = $usageRows();
$errors = 0;
foreach ($pages as $u) {
    $html = (string) @file_get_contents($base . $u, false, $ctx);
    $errors += preg_match('~Fatal error|Warning:|Deprecated:|Notice:~', $html) === 1 ? 1 : 0;
}
$ok($usageRows() === $before, 'повторне відкриття ' . count($pages) . ' сторінок DE — жодного запиту до API');
$ok($errors === 0, 'сторінки DE без PHP-помилок');

echo "== Прибирання (лише свої записи)\n";
$pdo->prepare("DELETE FROM ui_translations WHERE key_name IN (:a, :b)")->execute([':a' => $key, ':b' => $key . 'b']);
$pdo->prepare("DELETE FROM translation_queue WHERE tbl = 'ui_translations' AND item_key IN (:a, :b)")->execute([':a' => $key, ':b' => $key . 'b']);
$left = $pdo->prepare("SELECT COUNT(*) FROM ui_translations WHERE key_name LIKE :p");
$left->execute([':p' => $key . '%']);
$ok((int) $left->fetchColumn() === 0, 'тестових записів не лишилося');

echo "\nРазом: {$total}, помилок: {$fails}\n";
exit($fails > 0 ? 1 : 0);
