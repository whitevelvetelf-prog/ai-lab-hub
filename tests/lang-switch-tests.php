<?php

declare(strict_types=1);

/**
 * AI LAB HUB — тести перемикача мови (app/lang-switch.php, app/translations.php).
 *
 *   php tests/lang-switch-tests.php http://ai-lab-hub.test
 *
 * 1. Дві мови, lang/*.php, позначка «лише українською», жодних звернень до сервісів перекладу.
 * 2. lang_canonical(): ?lang= у canonical і переадресаціях.
 * 3. Сторінки по HTTP: <html lang>, dir="rtl" для ar, hreflang для всіх увімкнених мов + x-default, посилання
 *    перемикача на ту саму адресу з ?lang=xx і з іншими параметрами, невідома мова — без помилки й без 3xx.
 * Мови de/ar перевіряються лише, якщо вони ввімкнені в локальній БД.
 */

require_once __DIR__ . '/../app/translations.php';
require_once __DIR__ . '/../app/lang-switch.php';

$base = rtrim((string) ($argv[1] ?? 'http://ai-lab-hub.test'), '/');
$fails = 0;
$total = 0;
function ok(bool $cond, string $msg): void
{
    global $fails, $total;
    $total++;
    if (!$cond) {
        $fails++;
    }
    echo ($cond ? '  OK   ' : '  FAIL ') . $msg . "\n";
}

function fetch(string $url): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 30]);
    $body = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

    return [$code, $body];
}

$active = active_lang_codes();
echo "== 1. Мови й тексти\n";
ok($active === ['uk', 'en'], 'рівно дві мови: uk, en');
$_COOKIE[LANG_COOKIE] = 'en';
ok(t('nav_home') === 'Home', 't(): en — lang/en.php');
ok(lang_only_note('uk') !== '' && str_contains(lang_only_note('uk'), 'Available in Ukrainian only') && lang_only_note('en') === '', 'позначка «Available in Ukrainian only»');
$_COOKIE[LANG_COOKIE] = 'uk';
ok(t('nav_home') === 'Головна' && t('no_such_key_x') === 'no_such_key_x', 't(): uk; невідомий ключ — сам ключ');
unset($_COOKIE[LANG_COOKIE]);
// Жодного коду, що звертається до сервісів перекладу.
$hits = [];
foreach (['app', 'public', 'cron', 'config'] as $dir) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../' . $dir, FilesystemIterator::SKIP_DOTS)) as $f) {
        if ($f->getExtension() === 'php' && preg_match('~translation\.googleapis|language/translate|api(-free)?\.deepl\.com|cognitive\.microsofttranslator|\btr_(translate|enqueue|queue_process)\(~i', (string) file_get_contents($f->getPathname())) === 1) {
            $hits[] = $f->getFilename();
        }
    }
}
ok($hits === [], 'у коді сайту нема звернень до сервісів перекладу' . ($hits ? ': ' . implode(', ', $hits) : ''));

echo "== 2. canonical з ?lang=\n";
$_GET = ['lang' => 'en'];
ok(lang_canonical('https://x/listing.php?id=5') === 'https://x/listing.php?id=5&lang=en', 'додається &lang=en');
ok(lang_canonical('/a#top') === '/a?lang=en#top', 'якір лишається в кінці');
$_GET = ['lang' => 'zz'];
ok(lang_canonical('/a') === '/a', 'невідома мова — адреса без змін');
$_GET = [];

echo "== 3. Сторінки\n";
$expectAlt = count($active) + 1;
foreach (['/', '/catalog.php?sort=new', '/marketplace.php', '/blog.php', '/bugville-classic.php', '/eli.php'] as $path) {
    foreach ($active as $lang) {
        if (!in_array($lang, ['uk', 'en', 'de', 'ar'], true)) {
            continue;
        }
        $url = $base . $path . (str_contains($path, '?') ? '&' : '?') . 'lang=' . $lang;
        [$code, $html] = fetch($url);
        $tag = $path . ' ' . $lang;
        if ($code !== 200) {
            ok(false, "$tag: HTTP $code");
            continue;
        }
        $bad = preg_match('/<b>(Fatal error|Warning|Notice|Deprecated)<\/b>/', $html) === 1;
        preg_match('/<html[^>]*>/i', $html, $m);
        $htmlTag = $m[0] ?? '';
        $langOk = str_contains($htmlTag, 'lang="' . $lang . '"') || (preg_match('/setAttribute\("lang"|document\.documentElement\.lang/', $html) === 1);
        $rtlOk = $lang !== 'ar' || str_contains($html, 'setAttribute("dir","rtl")') || str_contains($htmlTag, 'dir="rtl"');
        $alts = preg_match_all('/<link rel="alternate" hreflang="[^"]+"/', $html);
        $xdef = str_contains($html, 'hreflang="x-default"');
        // Посилання перемикача: усі увімкнені мови, кожне — та сама сторінка з ?lang=xx і з іншими параметрами.
        preg_match_all('/<a class="site-lang__opt[^"]*" href="([^"]+)" data-set-lang="([^"]+)"/', $html, $links, PREG_SET_ORDER);
        $linksOk = count($links) >= count($active);
        foreach ($links as $l) {
            $href = html_entity_decode($l[1], ENT_QUOTES);
            $p = parse_url($href);
            parse_str((string) ($p['query'] ?? ''), $q);
            $linksOk = $linksOk && ($p['path'] ?? '') === parse_url($path, PHP_URL_PATH) && ($q['lang'] ?? '') === $l[2]
                && (!str_contains($path, 'sort=new') || ($q['sort'] ?? '') === 'new');
        }
        ok(!$bad && str_contains($htmlTag, 'lang=') && $rtlOk && $alts === $expectAlt && $xdef && $linksOk,
            "$tag: без помилок, html lang" . ($lang === 'ar' ? ', rtl' : '') . ", hreflang $alts/$expectAlt + x-default, посилання ?lang=xx"
            . ($bad ? ' [PHP-помилка]' : '') . (!$rtlOk ? ' [нема rtl]' : '') . (!$linksOk ? ' [посилання]' : '') . (!$langOk ? ' [lang]' : ''));
    }
}
// Гра «30 місць» перемикає мову сама (на місці, без переходу; перемикач — спільний site-lang): перевіряємо hreflang, canonical і версії скриптів.
foreach (['uk', 'en'] as $lang) {
    [$code, $html] = fetch($base . '/bugville.php?lang=' . $lang);
    ok($code === 200 && str_contains($html, '<html lang="' . $lang . '">') && preg_match_all('/<link rel="alternate" hreflang="[^"]+"/', $html) === $expectAlt
        && preg_match('#<link rel="canonical" href="[^"]+/bugville\.php\?lang=' . $lang . '"#', $html) === 1 && preg_match_all('#bugville-places/[a-z]+\.js\?v=\d+#', $html) === 7,
        "/bugville.php $lang: мова, hreflang, canonical, ?v= у скриптів");
}
// Сайт — лише увімкнені мови (uk + en): будь-який інший ?lang= → 301 на ту саму адресу без lang (українська), без помилки.
$ch = curl_init($base . '/catalog.php?lang=zz&sort=new');
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 30]);
$html = (string) curl_exec($ch);
$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
$loc = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
ok($code === 301 && str_ends_with($loc, '/catalog.php?sort=new') && !str_contains($html, '<b>Fatal error</b>'), 'невідома мова ?lang=zz — 301 на адресу без lang, без помилки');
[$code] = fetch($base . '/catalog.php?lang=en');
ok($code === 200, '?lang=en — сторінка одразу (200), без перенаправлення');

echo "\nРазом: $total, помилок: $fails\n";
exit($fails > 0 ? 1 : 0);
