<?php

declare(strict_types=1);

/**
 * AI LAB HUB — англійська версія картки продукту.
 *
 * Українські тексти — products.<поле> і pricing_plans.plan_name / description; англійські — product_translations і
 * pricing_plan_translations (lang = 'en'). Пише їх редакція у формах CRM (поля «UA» і «EN» поруч); порожнє поле EN
 * публікації не заважає — сайт покаже українську з позначкою «Available in Ukrainian only».
 *
 * source_hash поруч з EN — sha1 українського тексту, до якого він писався: якщо український потім змінили, CRM
 * позначає «EN застаріла» (product_en_status()), а сайт і далі показує наявний EN-текст.
 */

require_once __DIR__ . '/translation-cache.php';

/** Текстові поля продукту, що перекладаються (як на product.php). */
const PRODUCT_TRANSLATABLE_FIELDS = ['short_description', 'full_description', 'main_features', 'target_audience'];

/**
 * Зберігає EN-поля картки з форми CRM (manual). Порожнє значення очищає переклад, рядок у таблиці лишається.
 * Поле, якого нема в $en, не змінюється. Незмінений текст не переписується (зберігаються source і хеш),
 * крім випадку $confirm — редактор підтвердив, що EN відповідає новому українському тексту.
 *
 * @param array<string, string> $uk поле => український текст
 * @param array<string, string> $en поле => англійський текст
 */
function translation_save_fields(PDO $pdo, string $table, string $idColumn, int $id, array $uk, array $en, bool $confirm = false): int
{
    $n = 0;
    foreach ($en as $field => $text) {
        $text = trim((string) $text);
        $keys = [$idColumn => $id, 'field_name' => $field];
        $row = translation_lookup($pdo, $table, $keys, 'en');
        $old = trim((string) ($row['translated_text'] ?? ''));
        // Поле форми повертає переноси як \r\n — порівнюємо без різниці кінців рядків.
        $same = str_replace("\r\n", "\n", $old) === str_replace("\r\n", "\n", $text);
        if ($same && (!$confirm || $text === '')) {
            continue;
        }
        translation_store($pdo, $table, $keys, 'en', $text, 'manual', tr_hash((string) ($uk[$field] ?? '')));
        $n++;
    }

    return $n;
}

/**
 * Перед збереженням картки: EN-рядкам без хешу записує хеш українського тексту, який був ДО зміни ($before) — інакше
 * не було б видно, що оригінал змінили, а EN лишилася старою.
 *
 * @param array<string, mixed> $before рядок products до збереження
 */
function translation_keep_base(PDO $pdo, int $productId, array $before): void
{
    if (!translation_has_hash($pdo, 'product_translations')) {
        return;
    }
    $st = $pdo->prepare("UPDATE product_translations SET source_hash = :h, updated_at = updated_at
                          WHERE product_id = :p AND field_name = :f AND lang = 'en' AND COALESCE(source_hash, '') = ''");
    foreach (PRODUCT_TRANSLATABLE_FIELDS as $f) {
        $st->execute([':h' => tr_hash((string) ($before[$f] ?? '')), ':p' => $productId, ':f' => $f]);
    }
}

/**
 * EN-тексти сутностей: [id => [поле => ['text', 'source', 'hash']]].
 *
 * @param list<int> $ids
 * @return array<int, array<string, array{text: string, source: string, hash: ?string}>>
 */
function translation_en_rows(PDO $pdo, string $table, string $idColumn, array $ids): array
{
    $out = [];
    foreach (array_chunk(array_map('intval', $ids), 1000) as $chunk) {
        $st = $pdo->query("SELECT {$idColumn} AS id, field_name, translated_text, source, "
            . (translation_has_hash($pdo, $table) ? 'source_hash' : 'NULL AS source_hash')
            . " FROM {$table} WHERE lang = 'en' AND {$idColumn} IN (" . implode(',', $chunk) . ')');
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(int) $r['id']][(string) $r['field_name']] = ['text' => (string) $r['translated_text'],
                'source' => (string) $r['source'], 'hash' => $r['source_hash'] !== null ? (string) $r['source_hash'] : null];
        }
    }

    return $out;
}

/** Умова SQL «опублікованій картці бракує EN»: є український текст поля, а EN-рядка нема або він порожній. $p — псевдонім products. */
function product_missing_en_sql(string $p = 'p'): string
{
    $or = [];
    foreach (PRODUCT_TRANSLATABLE_FIELDS as $f) {
        $or[] = "(COALESCE({$p}.{$f}, '') <> '' AND NOT EXISTS (SELECT 1 FROM product_translations ten WHERE ten.product_id = {$p}.id"
            . " AND ten.field_name = '{$f}' AND ten.lang = 'en' AND ten.translated_text <> ''))";
    }
    $or[] = "EXISTS (SELECT 1 FROM pricing_plans pen WHERE pen.product_id = {$p}.id AND COALESCE(pen.description, '') <> ''"
        . " AND NOT EXISTS (SELECT 1 FROM pricing_plan_translations ptn WHERE ptn.plan_id = pen.id AND ptn.field_name = 'description'"
        . " AND ptn.lang = 'en' AND ptn.translated_text <> ''))";

    return '(' . implode(' OR ', $or) . ')';
}

/** Умова SQL «український текст змінили після EN» (за source_hash). */
function product_stale_en_sql(string $p = 'p'): string
{
    $or = [];
    foreach (PRODUCT_TRANSLATABLE_FIELDS as $f) {
        $or[] = "EXISTS (SELECT 1 FROM product_translations tst WHERE tst.product_id = {$p}.id AND tst.field_name = '{$f}' AND tst.lang = 'en'"
            . " AND tst.translated_text <> '' AND COALESCE(tst.source_hash, '') <> '' AND tst.source_hash <> SHA1(COALESCE({$p}.{$f}, '')))";
    }

    return '(' . implode(' OR ', $or) . ')';
}

/** Поле картки поточною мовою для product.php (нема EN — український текст і $GLOBALS['tr_original_shown']). */
function product_localized_field(PDO $pdo, array $product, string $field, ?string $lang = null): string
{
    $lang ??= current_lang();
    $source = (string) ($product[$field] ?? '');
    $text = cached_translation($pdo, 'product_translations', ['product_id' => (int) $product['id'], 'field_name' => $field], $lang, $source);
    if ($lang !== translation_source_lang() && $text === $source && preg_match('/[А-Яа-яІіЇїЄєҐґ]/u', $source) === 1) {
        $GLOBALS['tr_original_shown'] = true;
    }

    return $text;
}
