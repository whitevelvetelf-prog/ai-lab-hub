<?php

declare(strict_types=1);

/**
 * Приховані боти: перегляд лишається 'hidden', доки браузер не підтвердить його через seen.php (локальна БД).
 *   php tests/hidden-bots-tests.php http://ai-lab-hub.test
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$base = rtrim((string) ($argv[1] ?? ''), '/');
if (!in_array(parse_url($base, PHP_URL_HOST), ['ai-lab-hub.test', 'localhost', '127.0.0.1'], true)) {
    exit("usage: php tests/hidden-bots-tests.php http://ai-lab-hub.test\n");
}
require_once __DIR__ . '/../app/analytics.php';
$pdo = require __DIR__ . '/../config/database.php';
[$n, $bad] = [0, 0];
$ok = static function (bool $c, string $w) use (&$n, &$bad): void {
    $n++;
    if (!$c) {
        $bad++;
        echo "FAIL $w\n";
    }
};
const DESK = 'Mozilla/5.0 (Windows NT 10.0) Chrome/140';
const PHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0) Mobile/15E148';
$req = static function (string $url, string $ua = DESK, ?string $post = null, array $hdr = []) use ($base): array {
    $h = curl_init("$base/$url");
    curl_setopt_array($h, [CURLOPT_RETURNTRANSFER => true, CURLOPT_USERAGENT => $ua, CURLOPT_HTTPHEADER => $hdr, CURLOPT_FOLLOWLOCATION => true]
        + ($post !== null ? [CURLOPT_POSTFIELDS => http_build_query(['v' => $post])] : []));
    $b = (string) curl_exec($h);

    return [curl_getinfo($h, CURLINFO_RESPONSE_CODE), $b];
};
$token = static fn(string $html): string => preg_match('~v:"(\d+\.\d+\.[bld]*\.[0-9a-f]{32})"~', $html, $m) ? $m[1] : '';
$class = static fn(string $tok): string => (string) $pdo->query('SELECT device_class FROM page_views WHERE id = ' . (int) $tok)->fetchColumn();

$one = static fn(string $sql): int => (int) $pdo->query($sql)->fetchColumn();
$product = $one("SELECT MIN(id) FROM products WHERE status = 'published'");
$cat = $one('SELECT MIN(id) FROM categories');
$urls = ['index.php', 'catalog.php', 'catalog.php?search=video', "category.php?id=$cat", "product.php?id=$product", 'blog.php', 'blog-post.php?slug=bugville-testing-game',
    'marketplace.php', 'marketplace.php?q=ai', 'assets.php'];
// Картки Marketplace й сторінка категорії — з посилань на самій головній Marketplace.
preg_match_all('~href="((?:listing|marketplace-offer|marketplace-category|asset)\.php\?id=[^"]+)"~', $req('marketplace.php')[1], $m);
$kinds = [];
foreach ($m[1] as $u) {
    $kinds[strtok($u, '?')] ??= html_entity_decode($u);
}
$ok(count($kinds) >= 3, 'види сторінок Marketplace: ' . implode(', ', array_keys($kinds)));
$urls = array_merge($urls, array_values($kinds));
$seller = $one("SELECT COALESCE(MIN(s.id), 0) FROM mp_sellers s JOIN mp_listings l ON l.seller_id = s.id WHERE l.status = 'published'");
if ($seller > 0) {
    $urls[] = "mp-seller.php?id=$seller";
}
$tok = '';
foreach ($urls as $u) {
    $before = $one('SELECT COALESCE(MAX(id), 0) FROM page_views');
    [$code, $html] = $req($u);
    $new = $one("SELECT COUNT(*) FROM page_views WHERE id > $before");
    $t = $token($html);
    echo str_pad($u, 48), " $code рядків $new, скрипт " . ($t !== '' ? 'є' : 'нема') . "\n";
    $ok($new === 0 ? $t === '' : $t !== '' && $class($t) === 'hidden', "$u: рядок є — скрипт є, клас hidden");
    $tok = $t !== '' ? $t : $tok;
}

// Відмови: підробка, чужий сайт, GET, бот, старий токен.
[$id, $time, $flags, $sig] = explode('.', $tok);
$fake = ["$id.$time.$flags." . str_repeat('0', 32), ((int) $id - 1) . ".$time.$flags.$sig", "$id.$time.bld.$sig", 'x', ''];
$oldT = (string) (time() - ANALYTICS_SEEN_MAX_AGE - 60);
$fake[] = "$id.$oldT.$flags." . analytics_seen_sig((int) $id, (int) $oldT, $flags);
foreach ($fake as $f) {
    $ok($req('seen.php', DESK, $f)[0] === 204 && $class($tok) === 'hidden', "підробка «{$f}»");
}
$req('seen.php', DESK, $tok, ['Origin: https://evil.example']);
$req('seen.php?v=' . $tok);
$req('seen.php', 'GPTBot/1.4', $tok);
$ok($class($tok) === 'hidden', 'чужий Origin, GET і бот не підтверджують');

// Справжнє підтвердження: статистика й час перегляду.
$range = [gmdate('Y-m-d H:i:s', time() - 3600), gmdate('Y-m-d H:i:s', time() + 60)];
$raw = static fn(): array => site_stats_in_utc($pdo, static fn() => site_stats_raw_count($pdo, ...$range));
$at = $pdo->query("SELECT viewed_at FROM page_views WHERE id = $id")->fetchColumn();
$a = $raw();
$req('seen.php', PHONE, $tok, ["Origin: $base"]);
$b = $raw();
$ok($class($tok) === 'mobile', 'підтвердження ставить справжній клас');
$ok($b['views'] === $a['views'] && $b['hidden'] === $a['hidden'] - 1 && $b['bots'] === $a['bots'] - 1 && $b['sessions'] === $a['sessions'] + 1, 'статистика: прихований → людина');
$ok($pdo->query("SELECT viewed_at FROM page_views WHERE id = $id")->fetchColumn() === $at, 'час перегляду не змінився');
$req('seen.php', DESK, $tok);
$ok($class($tok) === 'mobile', 'повтор нічого не змінює');
// Лічильники оголошень: до підтвердження — без змін, після — рівно +1, повтор токена нічого не додає.
foreach (['marketplace-offer.php' => 'bd', 'listing.php' => 'ld', 'asset.php' => 'b'] as $page => $want) {
    if (!isset($kinds[$page])) {
        echo "$page: нема оголошення для перевірки\n";
        continue;
    }
    preg_match('~id=(\d+)~', $kinds[$page], $m);
    $lid = (int) $m[1];
    $cnt = static fn(): array => [
        'b' => $one("SELECT views_count FROM mp_listings WHERE id = $lid"),
        'l' => $one("SELECT COALESCE(SUM(views), 0) FROM mp_listing_stats_daily WHERE listing_id = $lid"),
        'd' => $one("SELECT COALESCE(SUM(views), 0) FROM mp_listing_views_daily WHERE listing_id = $lid"),
    ];
    $c0 = $cnt();
    $req($kinds[$page], 'GPTBot/1.4');
    $lt = $token($req($kinds[$page])[1]);
    $got = explode('.', $lt)[2] ?? '';
    $ok($cnt() === $c0, "$page: бот і непідтверджений перегляд не рахуються");
    $req('seen.php', DESK, $lt);
    $req('seen.php', DESK, $lt);
    $exp = $c0;
    foreach (str_split($got) as $f) {
        $exp[$f] = ($exp[$f] ?? 0) + 1;
    }
    $ok(($got === $want || ($page === 'marketplace-offer.php' && $got === 'd')) && $cnt() === $exp, "$page: +1 після підтвердження ($got)");
    echo "$page: лічильники $got\n";
}

$ok($token($req('catalog.php', 'GPTBot/1.4')[1]) === '', 'відомому боту скрипт не потрібен');
$ok($token($req('contacts.php')[1]) === '', 'сторінка без обліку — без скрипта');
echo $bad === 0 ? "OK $n/$n\n" : "FAILED $bad з $n\n";
exit($bad === 0 ? 0 : 1);
