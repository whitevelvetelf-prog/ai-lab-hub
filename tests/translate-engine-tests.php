<?php

declare(strict_types=1);

/**
 * AI LAB HUB — тести перекладу: адаптер провайдерів (DeepL Free + запасний Google), місячний ліміт символів, пауза після
 * збоїв, кнопка «Вимкнути», лише мови uk/en. Лише локально; ЖОДНИХ справжніх запитів до API — HTTP підмінено
 * ($GLOBALS['tr_test_http']), ключі тестові, лічильник — у вигаданому місяці 2099-01 і просторі стану «t:…».
 *
 *   php tests/translate-engine-tests.php http://ai-lab-hub.test
 *
 *  1. Розбиття текстів, плейсхолдери, захист назв / URL / e-mail.
 *  2. DeepL: формат запиту (ендпоінт Free, DeepL-Auth-Key, UK → EN-US), лічильник = фактично відправлені символи.
 *  3. Картка продукту UA→EN через чергу; повторний перегляд — без запитів і без зміни лічильника. EN→UA.
 *  4. Блог (HTML), оголошення Marketplace, повідомлення інтерфейсу.
 *  5. Ліміт вичерпано → null, оригінал із позначкою; ніяких запитів.
 *  6. Невірний ключ → запасний; 2 збої поспіль → пауза; у журналі ключа нема; порожні ключі → оригінал без запитів.
 *  7. «Вимкнути переклад»; ключ Елі не використовується для перекладу.
 *  8. HTTP: ?lang=de/fr/ru → 301 на адресу без lang і українська; hreflang / sitemap / перемикач лише uk+en;
 *     сторінка продукту без перекладу — позначка «Text in the original language»; повторні перегляди EN — без API.
 *  9. У файлах git немає ключів / токенів.
 * Прибирає лише свої записи.
 */

if (PHP_SAPI !== 'cli') {
    exit;
}
$base = rtrim((string) ($argv[1] ?? 'http://ai-lab-hub.test'), '/');
chdir(__DIR__ . '/..');
require_once __DIR__ . '/../app/translations.php';
require_once __DIR__ . '/../app/translate-worker.php';
require_once __DIR__ . '/../app/product-translation.php';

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
if (!tr_control_ready()) {
    echo "Застосуйте database/migration-2026-12-24-translation-providers.sql локально.\n";
    exit(1);
}
$logStart = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM translation_usage_log')->fetchColumn();
$usageRows = static fn(): int => (int) $pdo->query('SELECT COUNT(*) FROM translation_usage_log')->fetchColumn();
$errLog = tempnam(sys_get_temp_dir(), 'trt');
ini_set('error_log', $errLog);

// ---- Тестове оточення
$DEEPL_KEY = 'zz-test-deepl-key-0000-1111:fx';
$GOOGLE_KEY = 'zz-test-google-key-2222-3333';
$GLOBALS['tr_test_ns'] = true;
$GLOBALS['tr_test_month'] = '2099-01';
$cfgBase = [
    'provider' => 'deepl', 'fallback' => 'google', 'enabled_languages' => ['uk', 'en'],
    'deepl' => ['api_key' => $DEEPL_KEY, 'endpoint' => 'https://api-free.deepl.com', 'en_variant' => 'EN-US', 'monthly_limit_chars' => 400000],
    'google' => ['api_key' => $GOOGLE_KEY, 'monthly_limit_chars' => 400000],
    'gemini' => ['api_key' => ''],
    'failures_before_pause' => 2, 'pause_seconds' => 3600,
];
$GLOBALS['tr_test_provider_config'] = $cfgBase;
$http = ['calls' => [], 'deepl' => 200, 'google' => 200];
$GLOBALS['tr_test_http'] = static function (string $url, array $headers, string $body) use (&$http): array {
    $isDeepl = str_contains($url, 'deepl.com');
    $http['calls'][] = ['url' => $url, 'headers' => $headers, 'body' => $body];
    $code = $isDeepl ? $http['deepl'] : $http['google'];
    $data = json_decode($body, true);
    if ($code !== 200) {
        return [$code, $isDeepl ? '{"message":"Wrong auth key"}' : '{"error":{"code":403,"message":"API key not valid. Please pass a valid API key."}}'];
    }
    if ($isDeepl) {
        $tag = $data['target_lang'] === 'UK' ? '[UK] ' : '[EN] ';

        return [200, json_encode(['translations' => array_map(static fn(string $t): array => ['detected_source_language' => 'UK', 'text' => $tag . $t], $data['text'])], JSON_UNESCAPED_UNICODE)];
    }

    return [200, json_encode(['data' => ['translations' => array_map(static fn(string $t): array => ['translatedText' => '[G] ' . $t], $data['q'])]], JSON_UNESCAPED_UNICODE)];
};
$used = static fn(string $p): int => (int) tr_usage_month($p);

echo "== 1. Розбиття, перевірка, захист назв\n";
$t = "Перший абзац.\n\nДругий абзац довший.\n\n\nТретій.";
$sp = tr_split($t, 'text', 20);
$ok(count($sp['parts']) > 1 && tr_join($sp['parts'], $sp['glue']) === $t, 'текст ріжеться за абзацами й складається назад без втрат');
$ok(tr_valid('Привіт, {name}! У вас %d балів.', 'Hi, {name}! You have %d points.'), 'плейсхолдери збережені → валідно');
$ok(!tr_valid('<b>Увага</b> тут', 'Attention here'), 'зниклий тег → невалідно');
$p = tr_google_protect('Запитай Елю про Notion: https://notion.so/a?b=1&c=2 або help@example.com', 'en', ['Notion']);
$ok(str_contains($p, '>Elya<') && str_contains($p, '<span translate="no" data-g="1">Notion</span>'), 'Еля → Elya, назва продукту в translate="no"');
$ok(str_contains($p, '<span translate="no" data-g="1">https://notion.so/a?b=1&c=2</span>') && str_contains($p, '>help@example.com<'), 'URL і e-mail — у translate="no", без змін');
$ok(tr_enabled_codes() === ['uk', 'en'] && array_keys(tr_enabled_languages()) === ['uk', 'en'], 'увімкнені мови — лише uk, en');

echo "== 2. DeepL: формат запиту й лічильник\n";
$http['calls'] = [];
$u0 = $used('deepl');
$res = tr_translate(['Привіт, світ', "Рядок 1\nРядок 2"], 'en', 'uk');
$c = $http['calls'][0] ?? null;
$body = $c ? json_decode($c['body'], true) : [];
$ok(count($http['calls']) === 1 && str_starts_with((string) $c['url'], 'https://api-free.deepl.com/v2/translate'), 'один запит на ендпоінт DeepL Free');
$ok(in_array('Authorization: DeepL-Auth-Key ' . $DEEPL_KEY, (array) ($c['headers'] ?? []), true), 'заголовок Authorization: DeepL-Auth-Key …');
$ok(($body['source_lang'] ?? '') === 'UK' && ($body['target_lang'] ?? '') === 'EN-US' && ($body['tag_handling'] ?? '') === 'html', 'UK → EN-US, tag_handling=html');
$ok(is_array($res) && $res[0] === '[EN] Привіт, світ' && $res[1] === "[EN] Рядок 1\nРядок 2", 'переклади на місцях, переноси рядків збережено');
$sent = array_sum(array_map('mb_strlen', (array) ($body['text'] ?? [])));
$ok($used('deepl') - $u0 === $sent && $sent > 0, 'лічильник місяця += фактично відправлені символи (' . $sent . ')');
$GLOBALS['tr_test_provider_config']['deepl']['en_variant'] = 'EN-GB';
$http['calls'] = [];
tr_translate(['Колір'], 'en', 'uk');
$ok((json_decode($http['calls'][0]['body'] ?? '{}', true)['target_lang'] ?? '') === 'EN-GB', 'варіант EN-GB налаштовується');
$GLOBALS['tr_test_provider_config'] = $cfgBase;

echo "== 3. Картка продукту UA→EN, кеш, EN→UA\n";
// Справжній продукт без EN-перекладу short_description і без рядка черги (product_translations має FK на products);
// текст підмінено тестовим — у БД пишеться лише рядок перекладу цього поля, який прибирається наприкінці.
$PID = 0;
$hasQ = $pdo->prepare("SELECT COUNT(*) FROM translation_queue WHERE tbl = 'product_translations' AND item_key = :k AND lang = 'en'");
foreach (tr_fill_sources($pdo, 'en') as $it) {
    if ($it['tbl'] === 'product_translations' && $it['ex'] === null && $it['keys']['field_name'] === 'short_description') {
        $hasQ->execute([':k' => $it['keys']['product_id'] . '|short_description']);
        if ((int) $hasQ->fetchColumn() === 0) {
            $PID = (int) $it['keys']['product_id'];
            break;
        }
    }
}
if ($PID === 0) {
    echo "Нема продукту без EN-перекладу для тесту.\n";
    exit(1);
}
$prod = ['id' => $PID, 'name' => 'ZzTool', 'short_description' => 'ZzTool допомагає писати тексти швидше. Сайт: https://zztool.example'];
unset($GLOBALS['tr_original_shown']);
$shown = product_localized_field($pdo, $prod, 'short_description', 'en');
$ok($shown === $prod['short_description'] && !empty($GLOBALS['tr_original_shown']), 'перекладу ще нема → оригінал + позначка «Text in the original language»');
$qid = static function (string $tbl, string $itemKey, string $lang) use ($pdo): int {
    $st = $pdo->prepare('SELECT id FROM translation_queue WHERE tbl = :t AND item_key = :k AND lang = :l');
    $st->execute([':t' => $tbl, ':k' => $itemKey, ':l' => $lang]);

    return (int) $st->fetchColumn();
};
$id1 = $qid('product_translations', $PID . '|short_description', 'en');
$ok($id1 > 0, 'текст поставлено в чергу');
$http['calls'] = [];
$st = tr_queue_process(['only_ids' => [$id1], 'max_chars' => 5000]);
$ok(($st['done'] ?? 0) === 1 && count($http['calls']) === 1, 'черга переклала картку одним запитом');
$sentBody = json_decode($http['calls'][0]['body'] ?? '{}', true);
$ok(str_contains((string) ($sentBody['text'][0] ?? ''), '<span translate="no" data-g="1">ZzTool</span>') && str_contains((string) ($sentBody['text'][0] ?? ''), 'translate="no" data-g="1">https://zztool.example<'), 'назва продукту й URL пішли з translate="no"');
$calls = (int) ($GLOBALS['translation_api_calls'] ?? 0);
$u1 = $used('deepl');
$http['calls'] = [];
$again = product_localized_field($pdo, $prod, 'short_description', 'en');
$again2 = product_localized_field($pdo, $prod, 'short_description', 'en');
$ok(str_starts_with($again, '[EN] ') && $again === $again2, 'повторний перегляд — з кешу: ' . mb_substr($again, 0, 40));
$ok($http['calls'] === [] && (int) ($GLOBALS['translation_api_calls'] ?? 0) === $calls && $used('deepl') === $u1, 'повторні перегляди не роблять запитів і не збільшують лічильник');
$prod2 = $prod;
$prod2['short_description'] .= ' Нове речення.';
product_localized_field($pdo, $prod2, 'short_description', 'en');
$st2 = $pdo->prepare('SELECT status, source_hash FROM translation_queue WHERE id = :id');
$st2->execute([':id' => $id1]);
$r = $st2->fetch(PDO::FETCH_ASSOC);
$ok($r['status'] === 'pending' && $r['source_hash'] === tr_hash($prod2['short_description']), 'текст змінився → знову в черзі (за хешем оригіналу), лише це поле');
$http['calls'] = [];
$res = tr_translate(['Hello, world'], 'uk', 'en');
$b = json_decode($http['calls'][0]['body'] ?? '{}', true);
$ok(($b['source_lang'] ?? '') === 'EN' && ($b['target_lang'] ?? '') === 'UK' && ($res[0] ?? '') === '[UK] Hello, world', 'EN → UA: source EN, target UK');
$ok(tr_translate(['Hallo'], 'de', 'uk') === null && tr_translate(['Hallo'], 'uk', 'de') === null, 'вимкнена мова (de) — переклад не виконується');

echo "== 4. Блог (HTML), Marketplace, повідомлення інтерфейсу\n";
$http['calls'] = [];
$res = tr_translate(['<p>Абзац із <b>жирним</b> і <a href="https://x.example">посиланням</a>.</p>'], 'en', 'uk', 'html');
$ok(is_array($res) && str_contains((string) $res[0], '<b>') && str_contains((string) $res[0], 'href="https://x.example"') && tr_valid('<p>Абзац із <b>жирним</b> і <a href="https://x.example">посиланням</a>.</p>', (string) $res[0]), 'HTML статті: теги й посилання збережено');
$LID = 999999002;
$payload = json_encode(['title' => 'Курс з тестування', 'short_desc' => 'Навчимо писати автотести'], JSON_UNESCAPED_UNICODE);
tr_enqueue('mp_listing_translations', ['listing_id' => $LID], 'en', $payload, 'text', null, 'uk');
$id2 = $qid('mp_listing_translations', (string) $LID, 'en');
$st = tr_queue_process(['only_ids' => [$id2], 'max_chars' => 5000]);
$row = $pdo->query('SELECT title, short_desc, is_auto FROM mp_listing_translations WHERE listing_id = ' . $LID . " AND lang = 'en'")->fetch(PDO::FETCH_ASSOC);
$ok(($st['done'] ?? 0) === 1 && is_array($row) && $row['title'] === '[EN] Курс з тестування' && (int) $row['is_auto'] === 1, 'оголошення Marketplace перекладено по полях');
$KEY = 'zz_trtest_' . bin2hex(random_bytes(3));
$GLOBALS['TRANSLATIONS'][$KEY] = 'Повідомлення надіслано';
$first = ui_cached($KEY, 'Повідомлення надіслано', 'en');
$id3 = $qid('ui_translations', $KEY, 'en');
$st = tr_queue_process(['only_ids' => [$id3], 'max_chars' => 5000]);
$v = $pdo->prepare("SELECT translated_text FROM ui_translations WHERE key_name = :k AND lang = 'en'");
$v->execute([':k' => $KEY]);
$ok($first === 'Повідомлення надіслано' && $id3 > 0 && ($st['done'] ?? 0) === 1 && $v->fetchColumn() === '[EN] Повідомлення надіслано', 'повідомлення інтерфейсу: оригінал → черга → переклад');
$http['calls'] = [];
$dup = 'Безкоштовно назавжди';
tr_enqueue('ui_translations', ['key_name' => $KEY . 'm1'], 'en', $dup);
tr_enqueue('ui_translations', ['key_name' => $KEY . 'm2'], 'en', $dup);
$st = tr_queue_process(['only_ids' => [$qid('ui_translations', $KEY . 'm1', 'en'), $qid('ui_translations', $KEY . 'm2', 'en')], 'max_chars' => 5000]);
$sentN = count((array) (json_decode($http['calls'][0]['body'] ?? '{}', true)['text'] ?? []));
$ok(($st['done'] ?? 0) === 2 && count($http['calls']) === 1 && $sentN === 1, 'однаковий текст двічі → провайдеру лише один раз');
$http['calls'] = [];
tr_enqueue('ui_translations', ['key_name' => $KEY . 'm3'], 'en', $dup);
$st = tr_queue_process(['only_ids' => [$qid('ui_translations', $KEY . 'm3', 'en')], 'max_chars' => 5000]);
$ok(($st['done'] ?? 0) === 1 && $http['calls'] === [] && ($st['memory'] ?? 0) === 1, 'вже перекладений текст — з пам\'яті перекладів, без запиту');

echo "== 5. Місячний ліміт вичерпано\n";
$GLOBALS['tr_test_provider_config']['deepl']['monthly_limit_chars'] = $used('deepl') + 5;
$GLOBALS['tr_test_provider_config']['google']['monthly_limit_chars'] = 0;
$http['calls'] = [];
$res = tr_translate(['Цей текст довший за залишок ліміту'], 'en', 'uk');
$ok($res === null && $http['calls'] === [] && !empty($GLOBALS['tr_engine_down']), 'ліміт → null, жодного запиту, черга чекає');
$lim = $pdo->query('SELECT error FROM translation_usage_log WHERE id > ' . $logStart . " AND provider = 'deepl' AND error LIKE 'monthly limit%' ORDER BY id DESC LIMIT 1")->fetchColumn();
$ok(is_string($lim) && str_contains($lim, 'monthly limit'), 'у журналі: ' . (string) $lim);
unset($GLOBALS['tr_original_shown']);
$prod3 = ['id' => 999999011, 'name' => 'ZzOther', 'short_description' => 'Інший опис без перекладу'];
$shown = product_localized_field($pdo, $prod3, 'short_description', 'en');
$ok($shown === $prod3['short_description'] && !empty($GLOBALS['tr_original_shown']), 'сторінка показує оригінал із позначкою');
$GLOBALS['tr_test_provider_config'] = $cfgBase;

echo "== 6. Невірний / порожній ключ, пауза після збоїв\n";
$http['deepl'] = 403;
$http['calls'] = [];
$res = tr_translate(['Текст для запасного'], 'en', 'uk');
$ok(is_array($res) && ($res[0] ?? '') === '[G] Текст для запасного' && count($http['calls']) === 2, 'DeepL 403 → переклад зробив запасний Google');
$s = tr_state('deepl');
$ok((int) $s['fail_count'] === 1 && str_starts_with((string) $s['last_error'], 'auth:'), 'збій записано: ' . (string) $s['last_error']);
tr_translate(['Ще текст'], 'en', 'uk');
$ok(tr_paused('deepl'), 'другий збій поспіль → DeepL на паузі на годину');
$http['calls'] = [];
tr_translate(['Третій текст'], 'en', 'uk');
$ok(count($http['calls']) === 1 && str_contains($http['calls'][0]['url'], 'googleapis'), 'на паузі DeepL не викликається — одразу запасний');
$http['google'] = 403;
tr_state_save('deepl', ['paused_until' => null, 'fail_count' => 0]);
tr_translate(['Обидва впали'], 'en', 'uk');
tr_state_save('deepl', ['paused_until' => null, 'fail_count' => 0]);
tr_state_save('google', ['paused_until' => null, 'fail_count' => 0]);
tr_translate(['Обидва впали знову'], 'en', 'uk');
$ok(tr_paused('_all'), 'усі провайдери впали двічі поспіль → увесь переклад на паузі');
$http['calls'] = [];
$ok(tr_translate(['Під час паузи'], 'en', 'uk') === null && $http['calls'] === [], 'під час паузи — без запитів, null');
$logText = (string) implode("\n", $pdo->query('SELECT COALESCE(error, "") FROM translation_usage_log WHERE id > ' . $logStart)->fetchAll(PDO::FETCH_COLUMN))
    . implode("\n", $pdo->query("SELECT COALESCE(last_error, '') FROM translation_provider_state WHERE provider LIKE 't:%'")->fetchAll(PDO::FETCH_COLUMN))
    . (string) @file_get_contents($errLog);
$ok(!str_contains($logText, $DEEPL_KEY) && !str_contains($logText, $GOOGLE_KEY) && !str_contains($logText, 'Обидва впали'), 'у журналах нема ні ключів, ні тексту');
foreach (['deepl', 'google', '_all'] as $pn) {
    tr_state_save($pn, ['paused_until' => null, 'fail_count' => 0]);
}
$http['deepl'] = $http['google'] = 200;
$GLOBALS['tr_test_provider_config']['deepl']['api_key'] = '';
$GLOBALS['tr_test_provider_config']['google']['api_key'] = 'YOUR_API_KEY_HERE';
$http['calls'] = [];
$ok(tr_translate(['Без ключів'], 'en', 'uk') === null && $http['calls'] === [] && !empty($GLOBALS['tr_engine_down']), 'порожні ключі → null без запитів (сайт показує оригінал)');
$GLOBALS['tr_test_provider_config']['provider'] = 'none';
$GLOBALS['tr_test_provider_config']['fallback'] = 'none';
$ok(tr_provider_chain() === [] && tr_translate(['Вимкнено'], 'en', 'uk') === null, "provider = 'none' → оригінал");
$GLOBALS['tr_test_provider_config'] = $cfgBase;

echo "== 7. Кнопка «Вимкнути переклад», ключ Елі\n";
tr_set_switched_off(true);
$http['calls'] = [];
$ok(tr_translate(['Вимкнено кнопкою'], 'en', 'uk') === null && $http['calls'] === [], 'вимкнено → без запитів');
tr_set_switched_off(false);
$ok(is_array(tr_translate(['Знову ввімкнено'], 'en', 'uk')), 'увімкнено знову → перекладає');
$ai = is_file('config/ai-assistant.php') ? (require 'config/ai-assistant.php') : [];
$eliKey = is_array($ai) ? trim((string) ($ai['gemini_api_key'] ?? '')) : '';
if ($eliKey !== '') {
    $GLOBALS['tr_test_provider_config']['gemini']['api_key'] = $eliKey;
    $ok(tr_gemini_key() === '' && !(new GeminiTranslateProvider())->configured(), 'ключ Елі, вписаний у переклад, не використовується');
    $GLOBALS['tr_test_provider_config'] = $cfgBase;
}
$ok(tr_mask_key('abcdefghij1234') === '••••1234' && tr_mask_key('') === 'нема', 'маска ключа: лише останні 4 символи');

echo "== 8. HTTP: мови, hreflang, sitemap, позначка оригіналу\n";
$get = static function (string $url, string $cookie = '') {
    $ctx = stream_context_create(['http' => ['follow_location' => 0, 'ignore_errors' => true, 'timeout' => 60,
        'header' => $cookie !== '' ? "Cookie: {$cookie}\r\n" : '']]);
    $body = (string) @file_get_contents($url, false, $ctx);
    $code = 0;
    $loc = '';
    foreach ($http_response_header ?? [] as $h) {
        if (preg_match('~^HTTP/\S+\s+(\d+)~', $h, $m)) {
            $code = (int) $m[1];
        } elseif (stripos($h, 'Location:') === 0) {
            $loc = trim(substr($h, 9));
        }
    }

    return [$code, $loc, $body];
};
foreach (['/?lang=de' => '/', '/catalog.php?lang=fr' => '/catalog.php', '/?lang=ru&q=1' => '/?q=1', '/bugville.php?lang=zz' => '/bugville.php', '/?lang[]=x' => '/'] as $u => $want) {
    [$code, $loc] = $get($base . $u);
    $ok($code === 301 && rtrim(parse_url($loc, PHP_URL_PATH) ?: '/', '') . ((string) parse_url($loc, PHP_URL_QUERY) !== '' ? '?' . parse_url($loc, PHP_URL_QUERY) : '') === $want, $u . ' → 301 ' . $loc);
}
[$code, , $html] = $get($base . '/', 'alh_lang=de');
$ok($code === 200 && preg_match('~<html[^>]*\blang="uk"~', $html) === 1, 'кукі alh_lang=de → сторінка українською, без помилки');
[$code, $loc, $html] = $get($base . '/?lang=en');
$ok($code === 200 && $loc === '' && preg_match('~<html[^>]*\blang="en"~', $html) === 1, '?lang=en → 200 без перенаправлення, lang="en"');
preg_match_all('~hreflang="([^"]+)"~', $html, $m);
$hl = array_values(array_unique($m[1]));
sort($hl);
$ok($hl === ['en', 'uk', 'x-default'], 'hreflang: ' . implode(', ', $hl));
foreach (['/', '/bugville.php', '/blog.php', '/catalog.php'] as $u) {
    [, , $h] = $get($base . $u . (str_contains($u, '?') ? '&' : '?') . 'lang=en');
    preg_match_all('~data-set-lang="([^"]+)"~', $h, $m);
    $langs = array_values(array_unique($m[1]));
    sort($langs);
    $ok($langs === ['en', 'uk'], 'перемикач ' . $u . ': ' . implode(', ', $langs));
}
[, , $sm] = $get($base . '/sitemap.php');
preg_match_all('~hreflang="([^"]+)"~', $sm, $m);
$sl = array_values(array_unique($m[1]));
sort($sl);
$ok($sl !== [] && array_diff($sl, ['en', 'uk', 'x-default']) === [], 'sitemap hreflang: ' . implode(', ', $sl));
$missingPid = 0;
foreach (tr_fill_sources($pdo, 'en') as $it) {
    if ($it['tbl'] === 'product_translations' && $it['ex'] === null && in_array($it['keys']['field_name'], ['short_description', 'full_description'], true)) {
        $missingPid = (int) $it['keys']['product_id'];
        break;
    }
}
if ($missingPid > 0) {
    [$code, , $h] = $get($base . '/product.php?id=' . $missingPid . '&lang=en');
    $ok($code === 200 && str_contains($h, 'Text in the original language: UA') && preg_match('~Fatal error|Warning:|Deprecated:~', $h) !== 1, 'продукт #' . $missingPid . ' без EN: позначка «Text in the original language: UA», без помилок');
}
$before = $usageRows();
foreach (['/', '/catalog.php', '/blog.php', '/marketplace.php', '/bugville.php', '/product.php?id=' . max(1, $missingPid)] as $u) {
    $get($base . $u, 'alh_lang=en');
    $get($base . $u, 'alh_lang=en');
}
$ok($usageRows() === $before, 'перегляди EN-сторінок не звертаються до API (лише кеш і черга)');

echo "== 9. Ключі в git\n";
$pat = 'AIza[0-9A-Za-z_-]{35}|AQ\.Ab[0-9A-Za-z_-]{20,}|sk-ant-[0-9A-Za-z_-]{20,}|[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}:fx';
$files = trim((string) shell_exec('git grep -lE ' . escapeshellarg($pat) . ' -- . 2>&1'));
$ok($files === '', 'відстежувані файли без ключів' . ($files !== '' ? ': ' . str_replace("\n", ', ', $files) : ''));
$tracked = trim((string) shell_exec('git ls-files config/translation.php config/gemini.php config/ai-assistant.php 2>&1'));
$ok($tracked === '', 'config/translation.php, gemini.php, ai-assistant.php — не в git');
$ignored = trim((string) shell_exec('git check-ignore config/translation.php 2>&1'));
$ok($ignored === 'config/translation.php', 'config/translation.php у .gitignore');

echo "== Прибирання (лише свої записи)\n";
$pdo->exec('DELETE FROM product_translations WHERE product_id = ' . $PID . " AND field_name = 'short_description' AND lang = 'en'");
$pdo->exec('DELETE FROM mp_listing_translations WHERE listing_id = ' . $LID);
$d = $pdo->prepare('DELETE FROM ui_translations WHERE key_name LIKE :k');
$d->execute([':k' => $KEY . '%']);
$d = $pdo->prepare("DELETE FROM translation_queue WHERE (tbl = 'product_translations' AND item_key IN (:a, :b)) OR (tbl = 'mp_listing_translations' AND item_key = :c) OR (tbl = 'ui_translations' AND item_key LIKE :k)");
$d->execute([':a' => $PID . '|short_description', ':b' => '999999011|short_description', ':c' => (string) $LID, ':k' => $KEY . '%']);
$pdo->exec("DELETE FROM translation_usage WHERE month = '2099-01' OR provider LIKE 't:%'");
$pdo->exec("DELETE FROM translation_provider_state WHERE provider LIKE 't:%'");
$pdo->exec('DELETE FROM translation_usage_log WHERE id > ' . $logStart);
@unlink($errLog);
$left = (int) $pdo->query("SELECT COUNT(*) FROM translation_provider_state WHERE provider LIKE 't:%'")->fetchColumn()
    + (int) $pdo->query('SELECT COUNT(*) FROM product_translations WHERE product_id = ' . $PID . " AND field_name = 'short_description' AND lang = 'en'")->fetchColumn();
$ok($left === 0, 'тестових записів не лишилося');

echo "\nРазом: {$total}, помилок: {$fails}\n";
exit($fails > 0 ? 1 : 0);
