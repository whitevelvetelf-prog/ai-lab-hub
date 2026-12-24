<?php

declare(strict_types=1);

/**
 * AI LAB HUB — запис перекладів із пакетів tools/translate-export.php (переклад вручну / Claude Code, без API).
 *
 *   php tools/translate-import.php storage/translate-batches/en/en-0001.json            перевірити й записати
 *   php tools/translate-import.php storage/translate-batches/en/en-0001.json --dry-run  лише перевірити
 *
 * Записує в product_translations / pricing_plan_translations / ui_translations / mp_listing_translations /
 * blog_translations з source = 'manual' (автопереклад такі рядки ніколи не перезаписує) і sha1 оригіналу — зміниться
 * оригінал, переклад стане застарілим і піде в чергу як звичайно. Рядок черги для цього тексту (якщо був) — done.
 *
 * Перевірка кожного елемента (помилка → елемент пропускається, решта пишеться):
 *   • заповнені всі поля з uk, жодного зайвого;
 *   • оригінал не змінився після вивантаження (source_hash);
 *   • довжина в межах 0.35–2.5 від оригіналу (короткі тексти до 40 символів — вільніше);
 *   • назва продукту (name), що є в оригіналі, є й у перекладі без змін; бренд-терміни глосарію збережено;
 *   • плейсхолдери (%s, {name}, [[…]]) і HTML-теги — ті самі (tr_valid); URL і e-mail з оригіналу — на місці;
 *   • у тексті англійською нема кирилиці (крім тієї, що є в назві).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../app/translations.php';
require_once __DIR__ . '/../app/translate-worker.php';

$args = array_values(array_filter(array_slice($argv, 1), static fn(string $a): bool => !str_starts_with($a, '--')));
$dry = in_array('--dry-run', $argv, true);
if ($args === []) {
    fwrite(STDERR, "Вкажіть файл пакета: php tools/translate-import.php storage/translate-batches/en/en-0001.json [--dry-run]\n");
    exit(1);
}

/**
 * Перевірка одного поля. null — добре, інакше причина.
 */
function tri_check_field(string $uk, string $tr, string $lang, ?string $name, string $format, array $glossaryKeep): ?string
{
    if (trim($tr) === '') {
        return 'порожній переклад';
    }
    $lu = mb_strlen($uk);
    $lt = mb_strlen($tr);
    if ($lu >= 40 && ($lt < $lu * 0.35 || $lt > $lu * 2.5)) {
        return 'довжина ' . $lt . ' проти ' . $lu . ' в оригіналі';
    }
    if ($lu < 40 && $lt > max(80, $lu * 4)) {
        return 'задовгий переклад короткого тексту';
    }
    if (!tr_valid($uk, $tr)) {
        return 'плейсхолдери або HTML-теги не збігаються з оригіналом';
    }
    if ($name !== null && trim($name) !== '' && mb_stripos($uk, trim($name)) !== false && mb_stripos($tr, trim($name)) === false) {
        return 'назву «' . $name . '» перекладено або пропущено';
    }
    foreach ($glossaryKeep as $term) {
        if (preg_match('~[A-Za-z]~', $term) === 1 && mb_stripos($uk, $term) !== false && mb_stripos($tr, $term) === false) {
            return 'бренд-термін «' . $term . '» не збережено';
        }
    }
    preg_match_all('~https?://[^\s<>"]+|[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}~u', $uk, $m);
    foreach (array_unique($m[0]) as $u) {
        if (!str_contains($tr, rtrim($u, '.,;:!?)'))) {
            return 'URL / e-mail змінено: ' . $u;
        }
    }
    if ($lang !== 'uk') {
        $rest = $name !== null ? str_ireplace(trim($name), '', $tr) : $tr;
        if (preg_match('~[А-ЩЬЮЯҐЄІЇа-щьюяґєії]~u', $rest) === 1 && preg_match('~[А-ЩЬЮЯҐЄІЇа-щьюяґєії]~u', (string) $name) !== 1) {
            // кирилиця лишилась (не переклали шматок) — допускаємо лише якщо вона є в оригіналі в лапках / дужках як назва
            if (preg_match('~[«"(][^»")]*[А-ЩЬЮЯҐЄІЇа-щьюяґєії][^»")]*[»")]~u', $tr) !== 1) {
                return 'у перекладі лишилась кирилиця';
            }
        }
    }
    if ($format === 'text' && substr_count($uk, "\n") > 0 && substr_count($tr, "\n") < (int) floor(substr_count($uk, "\n") / 2)) {
        return 'втрачено переноси рядків / структуру списку';
    }

    return null;
}

$pdo = tr_pdo();
$total = ['ok' => 0, 'skip' => 0, 'stale' => 0];
foreach ($args as $file) {
    $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
    if (!is_array($data) || !isset($data['items']) || !is_array($data['items'])) {
        fwrite(STDERR, "Не пакет перекладу: {$file}\n");
        exit(1);
    }
    $lang = (string) ($data['lang'] ?? 'en');
    if (!in_array($lang, tr_enabled_codes(), true) || $lang === translation_source_lang()) {
        fwrite(STDERR, "Мова {$lang} не ввімкнена.\n");
        exit(1);
    }
    $glossaryKeep = array_keys(array_filter(tr_glossary($lang), static fn($t): bool => $t === null));
    $current = [];
    foreach (tr_fill_sources($pdo, $lang) as $it) {
        $current[$it['tbl'] . ':' . implode(':', array_map('strval', $it['keys']))] = $it;
    }
    echo '== ' . basename($file) . ' (' . count($data['items']) . ' елементів, ' . $lang . ($dry ? ', dry-run' : '') . ")\n";
    $done = $pdo->prepare("UPDATE translation_queue SET status = 'done', last_error = NULL WHERE tbl = :t AND item_key = :k AND lang = :l AND source_hash = :h");
    foreach ($data['items'] as $item) {
        $id = (string) ($item['id'] ?? '?');
        $uk = (array) ($item['uk'] ?? []);
        $tr = (array) ($item[$lang] ?? []);
        $cur = $current[$id] ?? null;
        if ($cur === null || tr_hash($cur['text']) !== (string) ($item['source_hash'] ?? '')) {
            $total['stale']++;
            echo "  ~ {$id}: оригінал змінився або елемента вже нема — вивантажте пакет заново\n";
            continue;
        }
        $err = null;
        if (array_diff(array_keys($uk), array_keys($tr)) !== [] || array_diff(array_keys($tr), array_keys($uk)) !== []) {
            $err = 'набір полів не збігається з uk';
        }
        foreach ($uk as $f => $text) {
            if ($err !== null) {
                break;
            }
            $fmt = $cur['tbl'] === 'blog_translations' && $f === 'html' ? 'html' : (string) $cur['format'];
            $e = tri_check_field((string) $text, (string) ($tr[$f] ?? ''), $lang, $item['name'] ?? null, $fmt, $glossaryKeep);
            if ($e !== null) {
                $err = $f . ': ' . $e;
            }
        }
        if ($err !== null) {
            $total['skip']++;
            echo "  ✗ {$id}: {$err}\n";
            continue;
        }
        $isJson = in_array($cur['tbl'], ['mp_listing_translations', 'blog_translations'], true);
        $fields = $isJson ? array_map('strval', $tr) : ['_' => (string) $tr['text']];
        $row = ['tbl' => $cur['tbl'], 'keys_json' => json_encode($cur['keys'], JSON_UNESCAPED_UNICODE), 'lang' => $lang,
            'source_hash' => tr_hash($cur['text']), 'source_text' => $cur['text']];
        if (!$dry) {
            try {
                tr_store_row($pdo, $row, $fields, 'manual');
                $done->execute([':t' => $cur['tbl'], ':k' => mb_substr(implode('|', array_map('strval', $cur['keys'])), 0, 191), ':l' => $lang, ':h' => tr_hash($cur['text'])]);
            } catch (Throwable $e) {
                $total['skip']++;
                echo "  ✗ {$id}: запис не вдався (" . get_class($e) . ")\n";
                continue;
            }
        }
        $total['ok']++;
    }
}
echo ($dry ? 'Перевірено' : 'Записано') . ": {$total['ok']}, пропущено з помилкою: {$total['skip']}, застарілих: {$total['stale']}\n";
exit($total['skip'] > 0 ? 2 : 0);
