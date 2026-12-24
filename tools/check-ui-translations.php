<?php

declare(strict_types=1);

/**
 * AI LAB HUB — перевірка, що для всіх текстів інтерфейсу є українська й англійська версії (без API, лише читання).
 *
 *   php tools/check-ui-translations.php            звіт пропущених ключів
 *   php tools/check-ui-translations.php --list     вивести всі пропущені ключі повністю (інакше — перші 30 на розділ)
 *
 * Що перевіряється:
 *   1. $GLOBALS['TRANSLATIONS'] (app/translations.php, uk) ↔ ui_translations lang='en' (непорожній переклад);
 *   2. словники розділів *_I18N (promo, listing, asset, mp-flow, mp-legal): пара [uk, en], обидва непорожні;
 *   3. назви категорій і підкатегорій: name (uk) і name_en.
 * Код виходу: 0 — усе є, 1 — є пропуски.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../app/translations.php';

$full = in_array('--list', $argv, true);
$pdo = translation_pdo();
$missing = [];

// 1. Інтерфейс
$en = [];
foreach ($pdo->query("SELECT key_name, translated_text FROM ui_translations WHERE lang = 'en'")->fetchAll(PDO::FETCH_NUM) as [$k, $t]) {
    $en[(string) $k] = trim((string) $t);
}
$ui = 0;
foreach ($GLOBALS['TRANSLATIONS'] ?? [] as $k => $uk) {
    if (!is_string($uk)) {
        continue;
    }
    $ui++;
    if (trim($uk) === '') {
        $missing['Інтерфейс: нема uk'][] = (string) $k;
    } elseif (($en[(string) $k] ?? '') === '') {
        $missing['Інтерфейс: нема en (ui_translations)'][] = (string) $k;
    }
}

// 2. Словники розділів
$dicts = ['promo-i18n.php' => 'PROMO_I18N', 'listing-i18n.php' => 'LST_I18N', 'asset-i18n.php' => 'AST_I18N',
    'mp-flow-i18n.php' => 'MPF_I18N', 'mp-legal-i18n.php' => 'MPL_I18N'];
$dictN = 0;
foreach ($dicts as $file => $const) {
    if (is_file(__DIR__ . '/../app/' . $file)) {
        require_once __DIR__ . '/../app/' . $file;
    }
    if (!defined($const)) {
        $missing['Словники: нема файлу / константи'][] = $const;
        continue;
    }
    foreach ((array) constant($const) as $k => $pair) {
        $dictN++;
        if (!is_array($pair) || trim((string) ($pair[0] ?? '')) === '') {
            $missing[$const . ': нема uk'][] = (string) $k;
        } elseif (trim((string) ($pair[1] ?? '')) === '') {
            $missing[$const . ': нема en'][] = (string) $k;
        }
    }
}

// 3. Категорії
$catN = 0;
foreach (['categories', 'subcategories'] as $tbl) {
    foreach ($pdo->query("SELECT id, name, name_en FROM {$tbl}")->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $catN++;
        if (trim((string) $r['name']) === '') {
            $missing[$tbl . ': нема uk'][] = '#' . $r['id'];
        } elseif (trim((string) ($r['name_en'] ?? '')) === '') {
            $missing[$tbl . ': нема name_en'][] = '#' . $r['id'] . ' ' . $r['name'];
        }
    }
}

echo "Перевірено: інтерфейс {$ui} ключів, словники розділів {$dictN}, категорії {$catN}.\n";
if ($missing === []) {
    echo "Пропусків нема: для всіх текстів є uk і en.\n";
    exit(0);
}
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
