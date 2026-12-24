<?php

declare(strict_types=1);

/**
 * AI LAB HUB — вивантаження текстів без англійського перекладу пакетами (безкоштовний ручний переклад каталогу, без API).
 *
 *   php tools/translate-export.php --stats                 скільки елементів без EN, за розділами і категоріями (нічого не пише)
 *   php tools/translate-export.php                          усі пакети по 25 елементів у storage/translate-batches/en/
 *   php tools/translate-export.php --size=30 --limit=3      лише перші 3 пакети по 30 (найпопулярніші категорії першими)
 *   php tools/translate-export.php --section=products       лише розділ: ui | products | plans | marketplace | blog
 *   php tools/translate-export.php --apply-memory           спершу записати те, що вже є в пам'яті перекладів (той самий
 *                                                           текст уже перекладено в іншому продукті / тарифі) — без API
 *
 * Порядок: інтерфейс → картки продуктів і тарифи за популярністю категорії (перегляди сторінок продуктів за 90 днів),
 * усередині — популярніші продукти першими → Marketplace → блог.
 *
 * Файл пакета (JSON): items[] з id, tbl, keys, section, name (назва — НЕ перекладати), category, format,
 * source_hash, uk {поле: текст} і порожнім en {поле: ""}. Англійський текст вписується в en (людиною або Claude Code),
 * потім: php tools/translate-import.php storage/translate-batches/en/en-0001.json  (див. там же --dry-run).
 * Тека storage/ — у .gitignore.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../app/translations.php';
require_once __DIR__ . '/../app/translate-worker.php';

$opt = getopt('', ['stats', 'size:', 'limit:', 'section:', 'lang:', 'out:', 'apply-memory']);
$lang = (string) ($opt['lang'] ?? 'en');
$size = max(5, min(60, (int) ($opt['size'] ?? 25)));
$limit = isset($opt['limit']) ? max(1, (int) $opt['limit']) : PHP_INT_MAX;
$onlySection = isset($opt['section']) ? (string) $opt['section'] : null;
$outDir = (string) ($opt['out'] ?? (__DIR__ . '/../storage/translate-batches/' . $lang));
if (!in_array($lang, tr_enabled_codes(), true) || $lang === translation_source_lang()) {
    fwrite(STDERR, "Мова {$lang} не ввімкнена або це мова оригіналу.\n");
    exit(1);
}
$pdo = tr_pdo();

$sectionKey = ['Інтерфейс' => 'ui', 'Інтерфейс (розділи)' => 'ui', 'Категорії' => 'ui', 'Картки продуктів' => 'products',
    'Тарифні плани' => 'plans', 'Marketplace' => 'marketplace', 'Блог' => 'blog', 'Bugville' => 'bugville'];

// Популярність: перегляди сторінок продуктів за 90 днів; категорія продукту — перша за id.
$views = [];
try {
    $st = $pdo->query("SELECT page_id, COUNT(*) FROM page_views WHERE page_type = 'product' AND viewed_at >= NOW() - INTERVAL 90 DAY GROUP BY page_id");
    foreach ($st->fetchAll(PDO::FETCH_NUM) as [$pid, $n]) {
        $views[(int) $pid] = (int) $n;
    }
} catch (Throwable $e) {
}
$cat = [];
foreach ($pdo->query('SELECT pc.product_id, c.id, c.name FROM product_categories pc JOIN categories c ON c.id = pc.category_id ORDER BY pc.product_id, c.id')->fetchAll(PDO::FETCH_NUM) as [$pid, $cid, $cname]) {
    $cat[(int) $pid] ??= ['id' => (int) $cid, 'name' => (string) $cname];
}
$planProduct = [];
foreach ($pdo->query('SELECT id, product_id FROM pricing_plans')->fetchAll(PDO::FETCH_NUM) as [$plid, $pid]) {
    $planProduct[(int) $plid] = (int) $pid;
}
$catViews = [];
foreach ($cat as $pid => $c) {
    $catViews[$c['id']] = ($catViews[$c['id']] ?? 0) + ($views[$pid] ?? 0);
}

$items = [];
foreach (tr_fill_sources($pdo, $lang) as $it) {
    $ex = $it['ex'];
    $fresh = $ex !== null && $ex['t'] && ($ex['m'] || $ex['h'] === null || $ex['h'] === '' || $ex['h'] === tr_hash($it['text']));
    $sec = $sectionKey[$it['section']] ?? 'other';
    if ($fresh || $sec === 'bugville' || ($onlySection !== null && $sec !== $onlySection)) {
        continue;
    }
    $keys = $it['keys'];
    $pid = isset($keys['product_id']) ? (int) $keys['product_id'] : (isset($keys['plan_id']) ? ($planProduct[(int) $keys['plan_id']] ?? 0) : 0);
    $c = $cat[$pid] ?? null;
    $isJson = in_array($it['tbl'], ['mp_listing_translations', 'blog_translations'], true);
    $uk = $isJson ? (array) json_decode($it['text'], true) : ['text' => $it['text']];
    $uk = array_filter($uk, static fn($v): bool => is_string($v) && trim($v) !== '');
    if ($uk === []) {
        continue;
    }
    $rank = match ($sec) {
        'ui' => [0, 0, 0],
        'products', 'plans' => [1, -($catViews[$c['id'] ?? 0] ?? 0), -($views[$pid] ?? 0)],
        'marketplace' => [2, 0, 0],
        default => [3, 0, 0],
    };
    $items[] = [
        'rank' => array_merge($rank, [$pid, $sec === 'plans' ? 1 : 0]),
        'item' => [
            'id' => $it['tbl'] . ':' . implode(':', array_map('strval', $keys)),
            'tbl' => $it['tbl'],
            'keys' => $keys,
            'section' => $sec,
            'name' => $it['hint'],
            'category' => $c['name'] ?? null,
            'format' => $it['format'],
            'source_lang' => $it['source_lang'],
            'source_hash' => tr_hash($it['text']),
            'uk' => $uk,
            $lang => array_fill_keys(array_keys($uk), ''),
        ],
    ];
}
usort($items, static fn(array $a, array $b): int => $a['rank'] <=> $b['rank']);

// Пам'ять перекладів: той самий текст уже перекладений в іншому місці — пакет не потрібен.
$single = array_filter($items, static fn(array $x): bool => array_keys($x['item']['uk']) === ['text']);
$memory = tr_memory_lookup($pdo, $lang, array_map(static fn(array $x): string => $x['item']['uk']['text'], $single));
$fromMemory = 0;
foreach ($items as $k => $x) {
    $it = $x['item'];
    $h = array_keys($it['uk']) === ['text'] ? sha1($it['uk']['text']) : null;
    if ($h === null || !isset($memory[$h])) {
        continue;
    }
    $fromMemory++;
    if (isset($opt['apply-memory'])) {
        tr_store_row($pdo, ['tbl' => $it['tbl'], 'keys_json' => json_encode($it['keys'], JSON_UNESCAPED_UNICODE), 'lang' => $lang,
            'source_hash' => $it['source_hash'], 'source_text' => $it['uk']['text']], ['_' => $memory[$h]], 'auto');
    }
    unset($items[$k]);
}
$items = array_values($items);
echo "З пам'яті перекладів (вже перекладений такий самий текст): {$fromMemory}" . (isset($opt['apply-memory']) ? ' — записано' : ' — запишіть: --apply-memory') . "\n";

// Статистика
$bySec = [];
$byCat = [];
$chars = 0;
foreach ($items as $x) {
    $it = $x['item'];
    $n = array_sum(array_map('mb_strlen', $it['uk']));
    $chars += $n;
    $bySec[$it['section']] = [($bySec[$it['section']][0] ?? 0) + 1, ($bySec[$it['section']][1] ?? 0) + $n];
    if ($it['category'] !== null) {
        $byCat[$it['category']] = [($byCat[$it['category']][0] ?? 0) + 1, ($byCat[$it['category']][1] ?? 0) + $n, $x['rank'][1]];
    }
}
echo 'Без перекладу (' . $lang . '): ' . count($items) . ' елементів, ' . number_format($chars, 0, ',', ' ') . " символів оригіналу\n";
foreach ($bySec as $k => [$n, $c]) {
    echo sprintf("  %-12s %6d елементів  %9s символів\n", $k, $n, number_format($c, 0, ',', ' '));
}
if ($byCat !== []) {
    echo "Категорії в порядку перекладу (за переглядами за 90 днів):\n";
    foreach ($byCat as $name => [$n, $c, $negViews]) {
        echo '  ' . mb_str_pad(mb_strimwidth((string) $name, 0, 38, '…'), 40) . sprintf("%5d  %8s симв.  %5d перегл.\n", $n, number_format($c, 0, ',', ' '), -$negViews);
    }
}
echo 'Пакетів по ' . $size . ': ' . (int) ceil(count($items) / $size) . "\n";
if (isset($opt['stats'])) {
    exit(0);
}

if (!is_dir($outDir) && !mkdir($outDir, 0775, true) && !is_dir($outDir)) {
    fwrite(STDERR, "Не вдалося створити {$outDir}\n");
    exit(1);
}
$written = 0;
foreach (array_chunk(array_column($items, 'item'), $size) as $i => $chunk) {
    if ($written >= $limit) {
        break;
    }
    $file = $outDir . '/' . sprintf('%s-%04d.json', $lang, $i + 1);
    file_put_contents($file, json_encode([
        'lang' => $lang,
        'batch' => $i + 1,
        'created_at' => gmdate('Y-m-d H:i:s') . ' UTC',
        'rules' => 'Fill "' . $lang . '" for every item: natural English, same meaning and facts. Do NOT translate "name" (product / brand '
            . 'names), URLs, e-mails, code, placeholders like %s or {name}; keep line breaks and list structure. Write «AI», never «ШІ».',
        'items' => $chunk,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
    $written++;
    echo 'Записано ' . str_replace('\\', '/', $file) . ' (' . count($chunk) . ")\n";
}
