<?php

declare(strict_types=1);

/**
 * AI LAB HUB — розбір черги перекладів (translation_queue) і наповнення нової мови.
 *
 *   tr_queue_process($opts)  — бере pending-рядки, перекладає пакетами (batch_items / batch_chars) ланцюжком
 *                              Gemini → Google (tr_translate), записує в таблицю перекладу з source_hash і позначає done.
 *                              Ліміти: run_max_chars за запуск і daily_max_chars за добу (config/translation-settings.php).
 *   tr_fill_language($lang)  — «перекласти все на мову X»: ставить у чергу все, чого цією мовою ще нема або що
 *                              застаріло (інтерфейс, словники, категорії, картки й тарифи, Marketplace, блог, Bugville).
 *                              З $dryRun = true — лише рахує тексти й символи, нічого не пише.
 *
 * Запуск: tools/translate-queue.php (вручну) і cron/translate-queue.php (розклад), адмінка crm-translations.php.
 */

require_once __DIR__ . '/translations.php';
require_once __DIR__ . '/translate-engine.php';

/** Таблиці черги з пріоритетом: написи інтерфейсу (ui_translations, у т. ч. назви категорій) і гра Bugville. */
const TR_PRIORITY_TABLES_SQL = "'ui_translations', 'bv_translations'";

/* --------------------------------------------------------------------------------------------------------------
 * Розбиття довгих текстів
 * ------------------------------------------------------------------------------------------------------------ */

/**
 * Ріже текст на шматки до $limit символів за межами абзаців (text) або блочних тегів (html).
 * text = parts[0] . glue[0] . parts[1] . … — роздільники в API не надсилаються.
 * @return array{parts: list<string>, glue: list<string>}
 */
function tr_split(string $text, string $format, int $limit): array
{
    if (mb_strlen($text) <= $limit) {
        return ['parts' => [$text], 'glue' => []];
    }
    $re = $format === 'html'
        ? '~(?<=</p>|</h1>|</h2>|</h3>|</h4>|</ul>|</ol>|</table>|</blockquote>|</pre>|</figure>|</div>|</section>|<br>|<br/>|<br />)(\s*)~i'
        : '~(\n\s*\n)~';
    $bits = preg_split($re, $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text];
    // $bits = [шматок0, роздільник0, шматок1, роздільник1, …, шматокN]
    $parts = [];
    $glue = [];
    $cur = (string) $bits[0];
    for ($k = 1; $k + 1 < count($bits); $k += 2) {
        $sep = (string) $bits[$k];
        $piece = (string) $bits[$k + 1];
        if ($cur !== '' && mb_strlen($cur) + mb_strlen($sep) + mb_strlen($piece) > $limit) {
            $parts[] = $cur;
            $glue[] = $sep;
            $cur = $piece;
        } else {
            $cur .= $sep . $piece;
        }
    }
    $parts[] = $cur;

    return ['parts' => $parts, 'glue' => $glue];
}

/** Збирає перекладені шматки назад. */
function tr_join(array $parts, array $glue): string
{
    $out = '';
    foreach ($parts as $i => $p) {
        $out .= $p . ($glue[$i] ?? '');
    }

    return $out;
}

/* --------------------------------------------------------------------------------------------------------------
 * Поля рядка черги
 * ------------------------------------------------------------------------------------------------------------ */

/** Поля для перекладу: field => [format, text]. JSON-рядки (Marketplace, блог) — по полю. @return array<string, array{0: string, 1: string}> */
function tr_row_fields(array $row): array
{
    $tbl = (string) $row['tbl'];
    $src = (string) $row['source_text'];
    if ($tbl === 'mp_listing_translations' || $tbl === 'blog_translations') {
        $data = json_decode($src, true);
        if (!is_array($data)) {
            return [];
        }
        $out = [];
        foreach ($data as $f => $v) {
            if (is_string($v) && trim($v) !== '') {
                $out[(string) $f] = [$tbl === 'blog_translations' && $f === 'html' ? 'html' : 'text', $v];
            }
        }

        return $out;
    }

    return ['_' => [(string) $row['format'] === 'html' ? 'html' : 'text', $src]];
}

/**
 * Записує готовий переклад рядка черги у його таблицю. $source = 'manual' — переклад, написаний людиною / Claude
 * (tools/translate-import.php): автопереклад його потім не перезаписує.
 *
 * @param array<string, string> $fields
 */
function tr_store_row(PDO $pdo, array $row, array $fields, string $source = 'auto'): void
{
    $source = $source === 'manual' ? 'manual' : 'auto';
    $auto = $source === 'auto' ? 1 : 0;
    $tbl = (string) $row['tbl'];
    $keys = json_decode((string) $row['keys_json'], true);
    $lang = (string) $row['lang'];
    $hash = (string) $row['source_hash'];
    if (!is_array($keys) || $keys === []) {
        throw new RuntimeException('bad keys_json');
    }
    if (in_array($tbl, ['ui_translations', 'product_translations', 'pricing_plan_translations', 'ad_creative_translations'], true)) {
        translation_store($pdo, $tbl, $keys, $lang, (string) $fields['_'], $source, $hash);

        return;
    }
    if ($tbl === 'mp_listing_translations') {
        $data = (array) json_decode((string) $row['source_text'], true);
        $cols = array_values(array_intersect(array_keys($data), ['title', 'short_desc', 'full_desc', 'features', 'for_whom']));
        if (!in_array('title', $cols, true) || trim((string) ($fields['title'] ?? '')) === '') {
            throw new RuntimeException('no title');
        }
        $withHash = translation_has_hash($pdo, $tbl);
        $params = [':id' => (int) $keys['listing_id'], ':lang' => $lang];
        foreach ($cols as $c) {
            $v = (string) ($fields[$c] ?? '');
            $params[':' . $c] = $c === 'title' ? mb_substr($v, 0, 200) : ($c === 'short_desc' ? ($v !== '' ? mb_substr($v, 0, 500) : null) : ($v !== '' ? $v : null));
        }
        $upd = array_map(static fn(string $c): string => "{$c} = IF(is_auto = 1, VALUES({$c}), {$c})", $cols);
        if ($withHash) {
            $params[':h'] = $hash;
            $upd[] = 'source_hash = IF(is_auto = 1, VALUES(source_hash), source_hash)';
        }
        $upd[] = 'is_auto = IF(is_auto = 1, VALUES(is_auto), is_auto)';   // останнім: умови вище бачать старе значення
        $params[':auto'] = $auto;
        $pdo->prepare('INSERT INTO mp_listing_translations (listing_id, lang, ' . implode(', ', $cols) . ', is_auto' . ($withHash ? ', source_hash' : '') . ')
                       VALUES (:id, :lang, :' . implode(', :', $cols) . ', :auto' . ($withHash ? ', :h' : '') . ')
                       ON DUPLICATE KEY UPDATE ' . implode(', ', $upd))->execute($params);

        return;
    }
    if ($tbl === 'mp_category_translations') {
        $pdo->prepare('INSERT INTO mp_category_translations (category_id, lang, name, is_auto) VALUES (:id, :l, :n, :a)
                       ON DUPLICATE KEY UPDATE name = IF(is_auto = 1, VALUES(name), name), is_auto = IF(is_auto = 1, VALUES(is_auto), is_auto)')
            ->execute([':id' => (int) $keys['category_id'], ':l' => $lang, ':n' => mb_substr((string) $fields['_'], 0, 150), ':a' => $auto]);

        return;
    }
    if ($tbl === 'blog_translations') {
        if (trim((string) ($fields['title'] ?? '')) === '' || trim((string) ($fields['html'] ?? '')) === '') {
            throw new RuntimeException('no title/html');
        }
        $pdo->prepare("INSERT INTO blog_translations (slug, lang, title, description, html, source_hash, source)
                       VALUES (:s, :l, :t, :d, :h, :sh, :src)
                       ON DUPLICATE KEY UPDATE title = IF(source = 'manual', title, VALUES(title)),
                           description = IF(source = 'manual', description, VALUES(description)),
                           html = IF(source = 'manual', html, VALUES(html)),
                           source_hash = IF(source = 'manual', source_hash, VALUES(source_hash)),
                           source = IF(source = 'manual', source, VALUES(source))")
            ->execute([':s' => (string) $keys['slug'], ':l' => $lang, ':t' => mb_substr((string) $fields['title'], 0, 500),
                ':d' => (string) ($fields['description'] ?? ''), ':h' => (string) $fields['html'], ':sh' => $hash, ':src' => $source]);

        return;
    }
    throw new RuntimeException('unknown table ' . $tbl);
}

/* --------------------------------------------------------------------------------------------------------------
 * Розбір черги
 * ------------------------------------------------------------------------------------------------------------ */

/**
 * Розбирає чергу. $opts: lang (лише ця мова), max_chars (ліміт запуску), dry_run, limit_rows, only_ids (лише ці id черги),
 * log (callable(string)).
 * @return array<string, mixed> статистика запуску
 */
function tr_queue_process(array $opts = []): array
{
    $cfg = tr_settings();
    $pdo = tr_pdo();
    $log = $opts['log'] ?? static function (string $m): void {};
    $dry = !empty($opts['dry_run']);
    $GLOBALS['tr_run_id'] = $GLOBALS['tr_run_id'] ?? gmdate('ymdHis') . substr(bin2hex(random_bytes(2)), 0, 3);
    $GLOBALS['tr_usage_totals'] = [];
    $GLOBALS['tr_queue_mode'] = true;
    $stats = ['rows' => 0, 'done' => 0, 'failed' => 0, 'skipped_budget' => 0, 'chars' => 0, 'batches' => 0, 'dry_run' => $dry, 'stopped' => null];

    $budget = (int) ($opts['max_chars'] ?? $cfg['run_max_chars']);
    $daily = (int) $cfg['daily_max_chars'];
    $GLOBALS['tr_priority_mode'] = false;
    if ($daily > 0) {
        $left = $daily - tr_chars_today();
        if ($left < (int) $cfg['batch_chars'] && (int) $cfg['priority_reserve_chars'] > 0) {
            // Денний ліміт вичерпало (майже: менше одного пакета) масове наповнення — далі лише інтерфейс і гра, з резерву.
            $GLOBALS['tr_priority_mode'] = true;
            $left = tr_daily_limit() - tr_chars_today();
        }
        $budget = min($budget, max(0, $left));
    }
    if ($budget <= 0 && !$dry) {
        $GLOBALS['tr_priority_mode'] = false;
        $stats['stopped'] = 'daily limit reached';
        $GLOBALS['tr_queue_mode'] = false;

        return $stats;
    }
    if (!$dry && (int) $pdo->query("SELECT GET_LOCK('alh_translate_queue', 0)")->fetchColumn() !== 1) {
        $stats['stopped'] = 'another run is in progress';

        return $stats;
    }

    try {
        $where = "status = 'pending' AND attempts < :max";
        if (!empty($GLOBALS['tr_priority_mode'])) {
            $where .= ' AND tbl IN (' . TR_PRIORITY_TABLES_SQL . ')';
        }
        $params = [':max' => (int) $cfg['max_attempts']];
        if (!empty($opts['lang'])) {
            $where .= ' AND lang = :lang';
            $params[':lang'] = (string) $opts['lang'];
        }
        if (!empty($opts['only_ids']) && is_array($opts['only_ids'])) {
            // лише ці рядки черги (тести: tests/translate-engine-tests.php)
            $where .= ' AND id IN (' . implode(',', array_map('intval', $opts['only_ids'])) . ')';
        }
        $enabled = array_keys(tr_enabled_languages());
        // Спершу те, що відвідувач бачить на кожній сторінці (написи інтерфейсу, гра), потім масове наповнення.
        $st = $pdo->prepare("SELECT * FROM translation_queue WHERE {$where}
                             ORDER BY CASE WHEN tbl IN (" . TR_PRIORITY_TABLES_SQL . ") THEN 0 ELSE 1 END"
                             . (tr_queue_has_hits() ? ', hits DESC' : '') . ", id
                             LIMIT " . max(1, (int) ($opts['limit_rows'] ?? 2000)));
        $st->execute($params);
        $rows = array_values(array_filter($st->fetchAll(PDO::FETCH_ASSOC), static fn(array $r): bool => in_array($r['lang'], $enabled, true)));
        $stats['rows'] = count($rows);

        $markDone = $pdo->prepare("UPDATE translation_queue SET status = 'done', last_error = NULL, attempts = attempts + 1 WHERE id = :id AND source_hash = :h");
        $markFail = $pdo->prepare("UPDATE translation_queue SET attempts = attempts + 1, last_error = :e,
                                      status = IF(attempts + 1 >= :max, 'failed', status) WHERE id = :id");
        $fail = static function (array $row, string $err) use ($markFail, $cfg, &$stats, $dry): void {
            $stats['failed']++;
            if (!$dry) {
                $markFail->execute([':e' => mb_substr($err, 0, 500), ':max' => (int) $cfg['max_attempts'], ':id' => (int) $row['id']]);
            }
        };

        // --- Bugville: власний конвеєр підготовки тексту (bv_tr_many), групуємо за мовою
        $bv = array_values(array_filter($rows, static fn(array $r): bool => $r['tbl'] === 'bv_translations'));
        $rows = array_values(array_filter($rows, static fn(array $r): bool => $r['tbl'] !== 'bv_translations'));
        if ($bv !== []) {
            require_once __DIR__ . '/bugville/bv-i18n.php';
            $byLang = [];
            foreach ($bv as $r) {
                $byLang[(string) $r['lang']][] = $r;
            }
            foreach ($byLang as $lang => $list) {
                foreach (array_chunk($list, (int) $cfg['batch_items']) as $chunk) {
                    $chars = array_sum(array_map(static fn(array $r): int => mb_strlen((string) $r['source_text']), $chunk));
                    if ($stats['chars'] + $chars > $budget && !$dry) {
                        $stats['skipped_budget'] += count($chunk);
                        continue;
                    }
                    $stats['chars'] += $chars;
                    if ($dry) {
                        continue;
                    }
                    $stats['batches']++;
                    // У черзі лише відсутні або поставлені на перепереклад рядки — тож кеш не читаємо (refresh).
                    $GLOBALS['tr_engine_down'] = false;
                    $map = bv_tr_many(array_map(static fn(array $r): string => (string) $r['source_text'], $chunk), (string) $lang, true, true);
                    if (!empty($GLOBALS['tr_engine_down'])) {
                        // Рушій недоступний (ліміт, пауза, ключ, вимкнено) — черга чекає: рядки pending без зарахованої спроби.
                        $stats['stopped'] = 'translation unavailable — queue waits';
                        $stats['skipped_budget'] += count($chunk);
                        break 2;
                    }
                    foreach ($chunk as $r) {
                        if (isset($map[trim((string) $r['source_text'])])) {
                            $markDone->execute([':id' => (int) $r['id'], ':h' => (string) $r['source_hash']]);
                            $stats['done']++;
                        } else {
                            $fail($r, 'bugville: not translated (budget / API / validation)');
                        }
                    }
                }
            }
        }

        // --- Решта таблиць: сегменти → пакети за (мова, мова оригіналу, формат)
        $segLimit = max(500, (int) $cfg['segment_chars']);
        $plan = [];       // rowIdx => field => ['split' => …, 'res' => list<?string>]
        $groups = [];     // key => list<[rowIdx, field, partIdx, text, hint]>
        foreach ($rows as $ri => $row) {
            $fields = tr_row_fields($row);
            if ($fields === []) {
                $fail($row, 'nothing to translate');
                continue;
            }
            foreach ($fields as $f => [$format, $text]) {
                $split = tr_split($text, $format, $segLimit);
                $plan[$ri][$f] = ['split' => $split, 'res' => array_fill(0, count($split['parts']), null)];
                foreach ($split['parts'] as $pi => $part) {
                    if (trim(html_entity_decode(strip_tags($part), ENT_QUOTES | ENT_HTML5, 'UTF-8')) === '') {
                        $plan[$ri][$f]['res'][$pi] = $part;
                        continue;
                    }
                    $groups[$row['lang'] . '|' . $row['source_lang'] . '|' . $format][] = [$ri, $f, $pi, $part, (string) ($row['hint'] ?? '')];
                }
            }
        }

        // Один текст — один переклад: однакові шматки в черзі (тарифи «Free», повтори в описах) йдуть провайдеру раз,
        // а вже перекладений колись текст (той самий sha1 оригіналу в product / pricing_plan / ui_translations)
        // береться з кешу без запиту — символи не витрачаються.
        $dupes = [];
        foreach ($groups as $gk => $segs) {
            [$gLang] = explode('|', $gk);
            $memory = tr_memory_lookup($pdo, $gLang, array_map(static fn(array $sg): string => $sg[3], $segs));
            $uniq = [];
            foreach ($segs as $sg) {
                $hk = sha1($sg[3]);
                if (isset($memory[$hk])) {
                    $plan[$sg[0]][$sg[1]]['res'][$sg[2]] = $memory[$hk];
                    $stats['memory'] = ($stats['memory'] ?? 0) + 1;
                    continue;
                }
                if (isset($uniq[$hk])) {
                    $dupes[] = [$uniq[$hk], $sg];
                    continue;
                }
                $uniq[$hk] = $sg;
            }
            $groups[$gk] = array_values($uniq);
            if ($groups[$gk] === []) {
                unset($groups[$gk]);
            }
        }

        $attempted = [];
        $waiting = [];   // рядки з пакета, на якому рушій був недоступний: чекають, спроба не рахується
        if ($stats['stopped'] !== null) {
            $groups = [];
        }
        foreach ($groups as $gk => $segs) {
            [$lang, $srcLang, $format] = explode('|', $gk);
            $batch = [];
            $bchars = 0;
            $flush = static function () use (&$batch, &$bchars, &$plan, &$attempted, &$waiting, &$stats, $lang, $srcLang, $format, $dry, $log): void {
                if ($batch === []) {
                    return;
                }
                $stats['batches']++;
                $stats['chars'] += $bchars;
                foreach ($batch as $s) {
                    $attempted[$s[0]] = true;
                }
                if (!$dry) {
                    $hints = array_map(static fn(array $s): array => $s[4] !== '' ? [$s[4]] : [], $batch);
                    $res = tr_translate(array_map(static fn(array $s): string => $s[3], $batch), $lang, $srcLang, $format, $hints);
                    foreach ($batch as $n => $s) {
                        $plan[$s[0]][$s[1]]['res'][$s[2]] = $res[$n] ?? null;
                    }
                    if ($res === null && !empty($GLOBALS['tr_engine_down'])) {
                        foreach ($batch as $s) {
                            $waiting[$s[0]] = true;
                        }
                        $stats['stopped'] = 'translation unavailable — queue waits';
                    }
                    $log(sprintf('%s: batch of %d texts, %d chars → %s', $lang, count($batch), $bchars,
                        $res === null ? 'FAILED' : count(array_filter($res, static fn($x) => $x !== null)) . ' ok'));
                }
                $batch = [];
                $bchars = 0;
            };
            foreach ($segs as $s) {
                $len = mb_strlen($s[3]);
                if ($batch !== [] && (count($batch) >= (int) tr_settings()['batch_items'] || $bchars + $len > (int) tr_settings()['batch_chars'])) {
                    $flush();
                    if ($stats['stopped'] !== null) {
                        break;
                    }
                }
                if (!$dry && $stats['chars'] + $bchars + $len > $budget) {
                    $stats['stopped'] = 'run limit ' . $budget . ' chars';
                    break;
                }
                $batch[] = $s;
                $bchars += $len;
            }
            $flush();
            if ($stats['stopped'] !== null) {
                break;
            }
        }

        foreach ($dupes as [$first, $dup]) {
            $plan[$dup[0]][$dup[1]]['res'][$dup[2]] = $plan[$first[0]][$first[1]]['res'][$first[2]] ?? null;
            if (isset($attempted[$first[0]])) {
                $attempted[$dup[0]] = true;
            }
            if (isset($waiting[$first[0]])) {
                $waiting[$dup[0]] = true;
            }
        }

        if (!$dry) {
            foreach ($rows as $ri => $row) {
                if (!isset($plan[$ri])) {
                    continue;
                }
                $out = [];
                $complete = true;
                foreach ($plan[$ri] as $f => $p) {
                    if (in_array(null, $p['res'], true)) {
                        $complete = false;
                        break;
                    }
                    $out[$f] = tr_join($p['res'], $p['split']['glue']);
                }
                if (!$complete) {
                    if (isset($attempted[$ri]) && !isset($waiting[$ri])) {
                        $fail($row, 'translation failed or invalid (see translation_usage_log)');
                    } else {
                        $stats['skipped_budget']++;
                    }
                    continue;
                }
                try {
                    tr_store_row($pdo, $row, $out);
                    $markDone->execute([':id' => (int) $row['id'], ':h' => (string) $row['source_hash']]);
                    $stats['done']++;
                } catch (Throwable $e) {
                    $fail($row, 'store: ' . $e->getMessage());
                }
            }
        }
    } finally {
        $GLOBALS['tr_priority_mode'] = false;
        $GLOBALS['tr_queue_mode'] = false;
        if (!$dry) {
            $pdo->query("SELECT RELEASE_LOCK('alh_translate_queue')");
        }
    }
    $stats['usage'] = $GLOBALS['tr_usage_totals'] ?? [];

    return $stats;
}

/**
 * Пам'ять перекладів: готові переклади цих текстів мовою $lang (за sha1 оригіналу в таблицях із source_hash).
 * @param list<string> $texts
 * @return array<string, string> sha1(текст) => переклад
 */
function tr_memory_lookup(PDO $pdo, string $lang, array $texts): array
{
    $hashes = array_values(array_unique(array_map('sha1', $texts)));
    $out = [];
    foreach (['product_translations', 'pricing_plan_translations', 'ui_translations'] as $tbl) {
        if ($hashes === [] || !translation_has_hash($pdo, $tbl)) {
            continue;
        }
        foreach (array_chunk($hashes, 300) as $chunk) {
            try {
                $in = implode(',', array_fill(0, count($chunk), '?'));
                $st = $pdo->prepare("SELECT source_hash, translated_text FROM {$tbl} WHERE lang = ? AND source_hash IN ({$in}) AND translated_text <> ''");
                $st->execute(array_merge([$lang], $chunk));
                foreach ($st->fetchAll(PDO::FETCH_NUM) as [$h, $t]) {
                    $out[(string) $h] ??= (string) $t;
                }
            } catch (Throwable $e) {
                // таблиці нема — без пам'яті
            }
        }
        $hashes = array_values(array_diff($hashes, array_keys($out)));
    }

    return $out;
}

/* --------------------------------------------------------------------------------------------------------------
 * «Перекласти все на мову X» / dry-run
 * ------------------------------------------------------------------------------------------------------------ */

/**
 * Усі тексти сайту, які треба мати мовою $lang: [section, tbl, keys, text, format, hint, source_lang, existing_hash, exists, manual].
 * @return iterable<array<string, mixed>>
 */
function tr_fill_sources(PDO $pdo, string $lang): iterable
{
    $src = translation_source_lang();
    $existing = static function (string $sql, array $params = []) use ($pdo): array {
        try {
            $st = $pdo->prepare($sql);
            $st->execute($params);
            $out = [];
            foreach ($st->fetchAll(PDO::FETCH_NUM) as $r) {
                $out[(string) $r[0]] = ['h' => $r[1] ?? null, 'm' => ($r[2] ?? '') === 'manual', 't' => trim((string) ($r[3] ?? 'x')) !== ''];
            }

            return $out;
        } catch (Throwable $e) {
            return [];
        }
    };
    $h = static fn(string $t): string => translation_has_hash($pdo, $t) ? 'source_hash' : 'NULL';
    $item = static fn(string $section, string $tbl, array $keys, string $text, ?array $ex, string $format = 'text', ?string $hint = null, ?string $sl = null): array =>
        ['section' => $section, 'tbl' => $tbl, 'keys' => $keys, 'text' => $text, 'format' => $format, 'hint' => $hint,
         'source_lang' => $sl ?? translation_source_lang(), 'ex' => $ex];

    // 1. Інтерфейс (app/translations.php) + словники розділів + назви категорій — усе в ui_translations
    $ui = $existing('SELECT key_name, ' . $h('ui_translations') . ', source, translated_text FROM ui_translations WHERE lang = :l', [':l' => $lang]);
    foreach ($GLOBALS['TRANSLATIONS'] ?? [] as $k => $text) {
        if (is_string($text) && trim($text) !== '') {
            yield $item('Інтерфейс', 'ui_translations', ['key_name' => (string) $k], $text, $ui[(string) $k] ?? null);
        }
    }
    if ($lang !== 'en') {
        foreach (['promo-i18n.php' => 'PROMO_I18N', 'listing-i18n.php' => 'LST_I18N', 'asset-i18n.php' => 'AST_I18N',
                     'mp-flow-i18n.php' => 'MPF_I18N', 'mp-legal-i18n.php' => 'MPL_I18N'] as $file => $const) {
            if (is_file(__DIR__ . '/' . $file)) {
                require_once __DIR__ . '/' . $file;
            }
            if (!defined($const)) {
                continue;
            }
            foreach ((array) constant($const) as $pair) {
                $uk = (string) ($pair[0] ?? '');
                if (trim($uk) !== '') {
                    $k = 'tx_' . md5($uk);
                    yield $item('Інтерфейс (розділи)', 'ui_translations', ['key_name' => $k], $uk, $ui[$k] ?? null);
                }
            }
        }
        foreach ($pdo->query('SELECT name FROM categories UNION SELECT name FROM subcategories')->fetchAll(PDO::FETCH_COLUMN) as $name) {
            $k = 'cat_' . md5((string) $name);
            yield $item('Категорії', 'ui_translations', ['key_name' => $k], (string) $name, $ui[$k] ?? null);
        }
    }

    // 2. Картки продуктів (опубліковані) і тарифні плани
    $pt = $existing("SELECT CONCAT(product_id, '|', field_name), " . $h('product_translations') . ', source, translated_text FROM product_translations WHERE lang = :l', [':l' => $lang]);
    $st = $pdo->query("SELECT id, name, short_description, full_description, main_features, target_audience FROM products
                        WHERE status = 'published' AND is_archived = 0 ORDER BY id");
    while ($p = $st->fetch(PDO::FETCH_ASSOC)) {
        foreach (['short_description', 'full_description', 'main_features', 'target_audience'] as $f) {
            $t = (string) ($p[$f] ?? '');
            if (trim($t) !== '') {
                yield $item('Картки продуктів', 'product_translations', ['product_id' => (int) $p['id'], 'field_name' => $f], $t,
                    $pt[$p['id'] . '|' . $f] ?? null, 'text', (string) $p['name']);
            }
        }
    }
    $pp = $existing("SELECT CONCAT(plan_id, '|', field_name), " . $h('pricing_plan_translations') . ', source, translated_text FROM pricing_plan_translations WHERE lang = :l', [':l' => $lang]);
    $st = $pdo->query("SELECT pp.id, p.name, pp.plan_name, pp.description FROM pricing_plans pp JOIN products p ON p.id = pp.product_id
                        WHERE p.status = 'published' AND p.is_archived = 0 ORDER BY pp.id");
    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
        foreach (['plan_name', 'description'] as $f) {
            $t = (string) ($r[$f] ?? '');
            if (trim($t) !== '') {
                yield $item('Тарифні плани', 'pricing_plan_translations', ['plan_id' => (int) $r['id'], 'field_name' => $f], $t,
                    $pp[$r['id'] . '|' . $f] ?? null, 'text', (string) $r['name']);
            }
        }
    }

    // 3. Marketplace: опубліковані оголошення / пропозиції і категорії
    try {
        $ml = $existing('SELECT listing_id, ' . $h('mp_listing_translations') . ", IF(is_auto = 1, 'auto', 'manual'), title FROM mp_listing_translations WHERE lang = :l", [':l' => $lang]);
        $st = $pdo->query("SELECT l.id, l.source_lang, t.title, t.short_desc, t.full_desc, t.features, t.for_whom
                             FROM mp_listings l JOIN mp_listing_translations t ON t.listing_id = l.id AND t.lang = l.source_lang
                            WHERE l.status = 'published' ORDER BY l.id");
        while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
            if ($r['source_lang'] === $lang) {
                continue;
            }
            $payload = [];
            foreach (['title', 'short_desc', 'full_desc', 'features', 'for_whom'] as $f) {
                $payload[$f] = (string) ($r[$f] ?? '');
            }
            yield $item('Marketplace', 'mp_listing_translations', ['listing_id' => (int) $r['id']],
                (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $ml[(string) $r['id']] ?? null, 'text', null, (string) $r['source_lang']);
        }
        $mc = $existing("SELECT category_id, NULL, IF(is_auto = 1, 'auto', 'manual'), name FROM mp_category_translations WHERE lang = :l", [':l' => $lang]);
        $st = $pdo->prepare('SELECT t.category_id, t.name FROM mp_category_translations t JOIN mp_categories c ON c.id = t.category_id AND c.is_active = 1 WHERE t.lang = :s');
        $st->execute([':s' => $src]);
        foreach ($st->fetchAll(PDO::FETCH_NUM) as [$cid, $name]) {
            yield $item('Marketplace', 'mp_category_translations', ['category_id' => (int) $cid], (string) $name, $mc[(string) $cid] ?? null);
        }
    } catch (Throwable $e) {
        // Marketplace-таблиць нема
    }

    // 4. Блог (статті без окремого файлу цією мовою)
    require_once __DIR__ . '/blog.php';
    $bt = $existing('SELECT slug, source_hash, source, title FROM blog_translations WHERE lang = :l', [':l' => $lang]);
    foreach (BLOG_ARTICLES as $slug => $files) {
        if (isset($files[$lang]) || $lang === BLOG_DEFAULT_LANG) {
            continue;
        }
        $s = blog_translation_source($files);
        if ($s !== null) {
            yield $item('Блог', 'blog_translations', ['slug' => (string) $slug], $s['payload'], $bt[(string) $slug] ?? null, 'html', null, BLOG_DEFAULT_LANG);
        }
    }

    // 5. Bugville: усі рядки гри, уже відомі з англійського перекладу — кеш bv_translations і ручний словник
    //    app/bugville/lang/en.php (звідти більшість назв, кнопок і підписів; у кеші їх нема).
    try {
        $bv = $existing('SELECT text_hash, NULL, source, translated_text FROM bv_translations WHERE lang = :l', [':l' => $lang]);
        $seen = [];
        $st = $pdo->query("SELECT text_hash, source_text FROM bv_translations WHERE lang = 'en'");
        while ($r = $st->fetch(PDO::FETCH_NUM)) {
            $seen[(string) $r[0]] = true;
            yield $item('Bugville', 'bv_translations', ['text_hash' => (string) $r[0]], (string) $r[1], $bv[(string) $r[0]] ?? null, 'html');
        }
        $manualFile = __DIR__ . '/bugville/lang/en.php';
        if (is_file($manualFile) && $lang !== 'en') {
            require_once __DIR__ . '/bugville/bv-i18n.php';
            $own = bv_tr_manual($lang);   // мова з власним ручним словником — ці рядки вже є
            foreach (array_keys(bv_tr_manual('en')) as $src) {
                $src = trim((string) $src);
                $h = sha1($src);
                if ($src === '' || isset($seen[$h]) || isset($own[$src]) || mb_strlen($src) > 2000) {
                    continue;
                }
                $seen[$h] = true;
                yield $item('Bugville', 'bv_translations', ['text_hash' => $h], $src, $bv[$h] ?? null, 'html');
            }
        }
    } catch (Throwable $e) {
        // гри нема
    }
}

/**
 * Ставить у чергу все, чого мовою $lang ще нема або що застаріло. $dryRun — лише рахує.
 * @return array{lang: string, items: int, chars: int, sections: array<string, array{items: int, chars: int, have: int}>, estimate: array<string, float|int>}
 */
function tr_fill_language(string $lang, bool $dryRun = false): array
{
    $pdo = tr_pdo();
    $out = ['lang' => $lang, 'items' => 0, 'chars' => 0, 'sections' => []];
    if ($lang === translation_source_lang() || !isset(tr_languages()[$lang])) {
        $out['estimate'] = tr_estimate_cost(0, 0);

        return $out;
    }
    // Фонове масове наповнення мови вимкнене (безкоштовні ліміти): перекладається лише те, що відкривають відвідувачі,
    // а наявний каталог — пакетами вручну (tools/translate-export.php / translate-import.php). Увімкнути — bulk_fill => true
    // у config/translation-settings.php.
    if (!$dryRun && empty(tr_settings()['bulk_fill'])) {
        $out['error'] = 'bulk fill is disabled';
        $out['estimate'] = tr_estimate_cost(0, 0);

        return $out;
    }
    if (!$dryRun && !isset(tr_enabled_languages()[$lang])) {
        $out['error'] = 'language is disabled';
        $out['estimate'] = tr_estimate_cost(0, 0);

        return $out;
    }
    foreach (tr_fill_sources($pdo, $lang) as $it) {
        $sec = $it['section'];
        $out['sections'][$sec] ??= ['items' => 0, 'chars' => 0, 'have' => 0];
        $ex = $it['ex'];
        $fresh = $ex !== null && $ex['t'] && ($ex['m'] || $ex['h'] === null || $ex['h'] === '' || $ex['h'] === tr_hash($it['text']));
        if ($fresh) {
            $out['sections'][$sec]['have']++;
            continue;
        }
        $len = mb_strlen($it['text']);
        $out['sections'][$sec]['items']++;
        $out['sections'][$sec]['chars'] += $len;
        $out['items']++;
        $out['chars'] += $len;
        if (!$dryRun) {
            tr_enqueue_bulk($it['tbl'], $it['keys'], $lang, $it['text'], $it['format'], $it['hint'], $it['source_lang']);
        }
    }
    $out['estimate'] = tr_estimate_cost($out['chars'], (int) ceil($out['items'] / max(1, (int) tr_settings()['batch_items'])));

    return $out;
}

/** tr_enqueue без ліміту «на одну сторінку» (для наповнення мови з CLI/адмінки). */
function tr_enqueue_bulk(string $tbl, array $keys, string $lang, string $text, string $format, ?string $hint, string $sourceLang): void
{
    $sl = $sourceLang;
    try {
        tr_pdo()->prepare(
            "INSERT INTO translation_queue (tbl, item_key, keys_json, lang, source_lang, source_text, source_hash, format, hint, created_at)
             VALUES (:t, :k, :kj, :l, :sl, :s, :h, :f, :hint, :c)
             ON DUPLICATE KEY UPDATE
                status = IF(source_hash <> VALUES(source_hash) OR status <> 'pending', 'pending', status),
                attempts = IF(source_hash <> VALUES(source_hash) OR status = 'failed', 0, attempts),
                source_text = VALUES(source_text), source_hash = VALUES(source_hash), source_lang = VALUES(source_lang),
                keys_json = VALUES(keys_json), format = VALUES(format), hint = VALUES(hint)"
        )->execute([':t' => $tbl, ':k' => mb_substr(implode('|', array_map('strval', $keys)), 0, 191),
            ':kj' => json_encode($keys, JSON_UNESCAPED_UNICODE), ':l' => $lang, ':sl' => $sl, ':s' => $text, ':h' => tr_hash($text),
            ':f' => $format === 'html' ? 'html' : 'text', ':hint' => $hint !== null ? mb_substr($hint, 0, 255) : null, ':c' => gmdate('Y-m-d H:i:s')]);
    } catch (Throwable $e) {
        error_log('[translate] enqueue: ' . $e->getMessage());
    }
}

/**
 * Орієнтовна вартість перекладу $chars символів пакетами ($batches запитів).
 * Токени на символ — з журналу витрат (фактичні), а поки журналу нема — 1 токен ≈ 3 символи.
 * @return array{input_tokens: int, output_tokens: int, usd_gemini: float, usd_google: float}
 */
function tr_estimate_cost(int $chars, int $batches): array
{
    $cfg = tr_settings();
    $inPerChar = 1 / 3;
    $outPerChar = 1 / 3;
    try {
        $r = tr_pdo()->query("SELECT SUM(chars), SUM(input_tokens), SUM(output_tokens), COUNT(*) FROM translation_usage_log
                               WHERE provider = 'gemini' AND ok = 1 AND chars > 0")->fetch(PDO::FETCH_NUM);
        if ($r && (int) $r[0] > 2000) {
            // фактичне співвідношення вже враховує системну інструкцію кожного запиту
            $inPerChar = (int) $r[1] / (int) $r[0];
            $outPerChar = (int) $r[2] / (int) $r[0];
            $batches = 0;
        }
    } catch (Throwable $e) {
        // журналу ще нема
    }
    $in = (int) round($chars * $inPerChar + $batches * 700);
    $outT = (int) round($chars * $outPerChar);

    return [
        'input_tokens' => $in,
        'output_tokens' => $outT,
        'usd_gemini' => round($in / 1e6 * (float) $cfg['gemini']['price_input_per_m'] + $outT / 1e6 * (float) $cfg['gemini']['price_output_per_m'], 2),
        'usd_google' => round($chars / 1e6 * (float) $cfg['google']['price_per_m_chars'], 2),
    ];
}

/**
 * «Перекласти Багвіль заново» (crm-translations.php): усі автоматичні переклади гри мовою $lang — знову в чергу
 * (ручні source='manual' не чіпаються). Потрібно після зміни правил перекладу гри (звертання, глосарій).
 * Повертає кількість поставлених рядків.
 */
function tr_requeue_bugville(string $lang): int
{
    $pdo = tr_pdo();
    $ins = $pdo->prepare(
        "INSERT INTO translation_queue (tbl, item_key, keys_json, lang, source_lang, source_text, source_hash, format, hint, created_at)
         VALUES ('bv_translations', :k, :kj, :l, :sl, :s, :h, 'html', NULL, :c)
         ON DUPLICATE KEY UPDATE status = 'pending', attempts = 0, last_error = NULL,
            source_text = VALUES(source_text), source_hash = VALUES(source_hash)"
    );
    $st = $pdo->prepare("SELECT text_hash, source_text FROM bv_translations WHERE lang = :l AND source = 'auto'");
    $st->execute([':l' => $lang]);
    $n = 0;
    $now = gmdate('Y-m-d H:i:s');
    while ($r = $st->fetch(PDO::FETCH_NUM)) {
        $h = (string) $r[0];
        $src = (string) $r[1];
        if (trim($src) === '') {
            continue;
        }
        $ins->execute([':k' => $h, ':kj' => json_encode(['text_hash' => $h]), ':l' => $lang, ':sl' => translation_source_lang(),
            ':s' => $src, ':h' => tr_hash($src), ':c' => $now]);
        $n++;
    }

    return $n;
}
