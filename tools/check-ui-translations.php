<?php

declare(strict_types=1);

/**
 * AI LAB HUB — перевірка англійської версії сайту (лише читання, без мережі).
 *
 *   php tools/check-ui-translations.php            звіт (перші 30 пропусків на розділ)
 *   php tools/check-ui-translations.php --list     усі пропуски
 *   php tools/check-ui-translations.php --files    лише мовні файли, без бази
 *
 * 1. lang/uk.php ↔ lang/en.php: однакові ключі, непорожні тексти, однакові плейсхолдери %s / %d / {name},
 *    жодної кирилиці чи зіпсованих символів в EN (крім LANG_CYR_OK).
 * 2. Категорії й підкатегорії: є name_en. 3. Опубліковані продукти: скільки без EN / із застарілою EN.
 * Код виходу: 0 — у файлах і категоріях пропусків нема, 1 — є.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../app/product-translation.php';

/** EN-тексти, де кирилиця навмисна (напис на стікері, назва мови). */
const LANG_CYR_OK = ['msg_sticker_hello_ua_silver', 'msg_sticker_hello_ua_black', 'msg_sticker_thanks_ua_silver',
    'msg_sticker_thanks_ua_black', 'msg_sticker_flask_thanks_ua'];

$missing = [];
$count = 0;
$walk = static function (array $uk, array $en, string $path) use (&$walk, &$missing, &$count): void {
    foreach ($uk as $k => $v) {
        $id = $path . $k;
        if (is_array($v)) {
            $walk($v, is_array($en[$k] ?? null) ? $en[$k] : [], $id . '.');
            continue;
        }
        $count++;
        $t = (string) ($en[$k] ?? '');
        if (trim((string) $v) === '' && trim($t) === '') {
            continue;
        }
        if (trim($t) === '') {
            $missing['нема в lang/en.php'][] = $id;
            continue;
        }
        preg_match_all('/%(?:\\d+\\$)?[sd]|\\{\\w+\\}/', (string) $v, $a);
        preg_match_all('/%(?:\\d+\\$)?[sd]|\\{\\w+\\}/', $t, $b);
        sort($a[0]);
        sort($b[0]);
        if ($a[0] !== $b[0]) {
            $missing['різні плейсхолдери'][] = $id . ' (' . implode(' ', $a[0]) . ' / ' . implode(' ', $b[0]) . ')';
        }
        if (preg_match('/[А-Яа-яІіЇїЄєҐґ]/u', $t) === 1 && !in_array($id, LANG_CYR_OK, true)) {
            $missing['кирилиця в EN'][] = $id . ' = ' . mb_substr($t, 0, 80);
        }
    }
    foreach (array_diff_key($en, $uk) as $k => $_) {
        $missing['зайве в lang/en.php (нема в uk)'][] = $path . $k;
    }
};
$walk(lang_file('uk'), lang_file('en'), '');
echo "Мовні файли: {$count} текстів.\n";

if (!in_array('--files', $argv, true)) {
    /** @var PDO $pdo */
    $pdo = require __DIR__ . '/../config/database.php';
    foreach (['categories', 'subcategories'] as $tbl) {
        foreach ($pdo->query("SELECT id, name FROM {$tbl} WHERE COALESCE(name_en, '') = ''")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $missing[$tbl . ': нема name_en'][] = '#' . $r['id'] . ' ' . $r['name'];
        }
    }
    $pub = "FROM products p WHERE p.status = 'published' AND p.is_archived = 0";
    echo 'Опубліковані продукти: ' . $pdo->query("SELECT COUNT(*) $pub")->fetchColumn()
        . ', без EN: ' . $pdo->query("SELECT COUNT(*) $pub AND " . product_missing_en_sql())->fetchColumn()
        . ', EN застаріла: ' . $pdo->query("SELECT COUNT(*) $pub AND " . product_stale_en_sql())->fetchColumn() . ".\n";
}

if ($missing === []) {
    echo "Пропусків нема.\n";
    exit(0);
}
$full = in_array('--list', $argv, true);
foreach ($missing as $sec => $keys) {
    echo "\n{$sec}: " . count($keys) . "\n";
    foreach ($full ? $keys : array_slice($keys, 0, 30) as $k) {
        echo "  - {$k}\n";
    }
    if (!$full && count($keys) > 30) {
        echo '  … ще ' . (count($keys) - 30) . " (--list)\n";
    }
}
exit(1);
