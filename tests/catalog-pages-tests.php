<?php

declare(strict_types=1);

/**
 * Каталог частинами й лічильник ботів (локальна БД; рядки лічильника тесту — у 2001 році, прибираються).
 *   php tests/catalog-pages-tests.php http://ai-lab-hub.test
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$base = rtrim((string) ($argv[1] ?? ''), '/');
if (!in_array(parse_url($base, PHP_URL_HOST), ['ai-lab-hub.test', 'localhost', '127.0.0.1'], true)) {
    exit("usage: php tests/catalog-pages-tests.php http://ai-lab-hub.test\n");
}
require_once __DIR__ . '/../app/site-stats.php';
$pdo = require __DIR__ . '/../config/database.php';
$bad = 0;
$n = 0;
$ok = static function (bool $c, string $w) use (&$bad, &$n): void {
    $n++;
    if (!$c) {
        $bad++;
        echo "FAIL $w\n";
    }
};
$get = static function (array $urls, string $ua = 'Mozilla/5.0 (Windows NT 10.0) Chrome/140') use ($base): array {
    $out = [];
    foreach (array_chunk($urls, 6) as $part) {
        $mh = curl_multi_init();
        $hs = [];
        foreach ($part as $u) {
            $hs[$u] = $h = curl_init("$base/$u");
            curl_setopt_array($h, [CURLOPT_RETURNTRANSFER => true, CURLOPT_USERAGENT => $ua, CURLOPT_COOKIE => 'alh_lang=en']);
            curl_multi_add_handle($mh, $h);
        }
        do {
            curl_multi_exec($mh, $run);
            curl_multi_select($mh, 0.2);
        } while ($run > 0);
        foreach ($hs as $u => $h) {
            $out[$u] = [curl_getinfo($h, CURLINFO_RESPONSE_CODE), (string) curl_multi_getcontent($h)];
        }
    }

    return $out;
};
$ids = static function (string $html): array {
    preg_match_all('~<a class="btn" href="product\.php\?id=(\d+)"~', $html, $m);

    return array_map('intval', $m[1]);
};

// Найбільші категорія й підкатегорія та весь каталог: разом сторінки дають рівно той самий список.
$cat = (int) $pdo->query("SELECT category_id FROM product_categories GROUP BY category_id ORDER BY COUNT(*) DESC LIMIT 1")->fetchColumn();
$sub = (int) $pdo->query("SELECT subcategory_id FROM product_subcategories GROUP BY subcategory_id ORDER BY COUNT(*) DESC LIMIT 1")->fetchColumn();
$lists = [
    '' => "SELECT id FROM products WHERE status = 'published' ORDER BY id",
    "category=$cat" => "SELECT p.id FROM products p JOIN product_categories x ON x.product_id = p.id WHERE x.category_id = $cat AND p.status = 'published' ORDER BY p.id",
    "subcategory=$sub" => "SELECT p.id FROM products p JOIN product_subcategories x ON x.product_id = p.id WHERE x.subcategory_id = $sub AND p.status = 'published' ORDER BY p.id",
];
foreach ($lists as $q => $sql) {
    $want = array_map('intval', $pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN));
    $pages = (int) ceil(count($want) / 60);
    $urls = [];
    for ($p = 1; $p <= $pages; $p++) {
        $urls[] = 'catalog.php?' . $q . ($q !== '' ? '&' : '') . "page=$p";
    }
    $got = [];
    $max = 0;
    foreach ($get($urls) as $u => [$code, $html]) {
        $ok($code === 200 && !preg_match('~Fatal error|Warning</b>~', $html), "$u: $code");
        $got = array_merge($got, $ids($html));
        $max = max($max, strlen($html));
    }
    $ok($got === $want, "список «{$q}»: " . count($got) . ' з ' . count($want));
    echo "«{$q}»: " . count($want) . " продуктів, $pages стор., до " . round($max / 1024) . " КБ\n";
}
$last = (int) ceil((int) $pdo->query("SELECT COUNT(*) FROM products WHERE status = 'published'")->fetchColumn() / 60);
$r = $get(['catalog.php', 'catalog.php?page=2', 'catalog.php?page=999999', 'catalog.php?page=-5', 'catalog.php?page=abc', 'catalog.php?page[]=2', "catalog.php?category=$cat&page=2",
    'catalog.php?category=99999999', 'catalog.php?subcategory=99999999&page=3', 'catalog.php?search=video', 'catalog.php?search=video&page=2']);
$ok(str_contains($r['catalog.php'][1], 'rel="next"') && !str_contains($r['catalog.php'][1], 'rel="prev"'), 'перша сторінка: лише «далі»');
$ok(str_contains($r['catalog.php?page=2'][1], 'rel="prev"') && str_contains($r['catalog.php?page=2'][1], 'Showing 61–120 of'), 'друга сторінка');
$ok($ids($r['catalog.php?page=999999'][1]) !== [] && str_contains($r['catalog.php?page=999999'][1], "Page $last of $last"), 'завелика сторінка → остання');
foreach (['catalog.php?page=-5', 'catalog.php?page=abc', 'catalog.php?page[]=2'] as $u) {
    $ok($r[$u][0] === 200 && $ids($r[$u][1]) === $ids($r['catalog.php'][1]), "$u → перша");
}
$ok(str_contains($r["catalog.php?category=$cat&page=2"][1], "catalog.php?category=$cat&amp;page=3"), 'посилання зберігають категорію');
$ok($r['catalog.php?category=99999999'][0] === 200 && $r['catalog.php?subcategory=99999999&page=3'][0] === 200, 'невідомий розділ');
$ok($ids($r['catalog.php?search=video'][1]) !== [] && $ids($r['catalog.php?search=video'][1]) !== $ids($r['catalog.php?search=video&page=2'][1])
    && str_contains($r['catalog.php?search=video'][1], 'search=video&amp;page=2'), 'сторінки пошуку працюють');

// Бот іде в лічильник, людина — рядком.
$c = static fn(): array => [(int) $pdo->query('SELECT COALESCE(SUM(views), 0) FROM page_views_bots')->fetchColumn(), (int) $pdo->query('SELECT COUNT(*) FROM page_views')->fetchColumn()];
$a = $c();
$get(['catalog.php?page=2', 'index.php', 'contacts.php'], 'Mozilla/5.0 (compatible; GPTBot/1.4)');
$b = $c();
$ok($b[0] > $a[0] && $b[1] === $a[1], 'бот: лічильник +' . ($b[0] - $a[0]) . ', рядків +' . ($b[1] - $a[1]));
$get(['catalog.php?page=2']);
$d = $c();
$ok($d[0] === $b[0] && $d[1] === $b[1] + 1, 'людина: рядок у page_views');

// Проміжок і неповна година.
$pdo->exec("INSERT INTO page_views_bots VALUES ('2001-01-01 10:00:00', 'home', 60), ('2001-01-01 10:00:00', 'other', 60), ('2001-01-01 11:00:00', 'home', 10)");
$ok(site_stats_bot_counter($pdo, '2001-01-01 00:00:00', '2001-01-02 00:00:00') === 130, 'лічильник за добу');
$ok(site_stats_bot_counter($pdo, '2001-01-01 00:00:00', '2001-01-01 10:30:00') === 60, 'пів години — половина');
$ok(site_stats_bot_counter($pdo, '2001-01-01 11:00:00', '2001-01-01 12:00:00') === 10, 'межа години');
$raw = site_stats_raw_count($pdo, '2001-01-01 00:00:00', '2001-01-02 00:00:00');
$ok($raw === ['views' => 130, 'sessions' => 0, 'bots' => 130, 'hidden' => 0], 'сума переглядів з ботами');
$pdo->exec("DELETE FROM page_views_bots WHERE hour_utc < '2002-01-01'");
site_stats_sync($pdo);
$s = site_stats_summary($pdo);
$ok($s['today']['bots'] > 0 && $s['today']['views'] >= $s['today']['bots'] && $s['month']['bots'] >= $s['today']['bots'], 'картки: боти сьогодні ' . $s['today']['bots'] . ' з ' . $s['today']['views']);
$ok($pdo->query("SELECT views FROM page_views_daily WHERE day = '" . site_stats_day() . "'")->fetchColumn() == $s['today']['views'], 'денний агрегат');
echo $bad === 0 ? "OK $n/$n\n" : "FAILED $bad з $n\n";
exit($bad === 0 ? 0 : 1);
