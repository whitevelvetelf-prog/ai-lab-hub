<?php

declare(strict_types=1);

/**
 * AI LAB HUB — переклад сайту з командного рядка (черга translation_queue, app/translate-worker.php).
 *
 *   php tools/translate-queue.php                     розібрати чергу (ліміт run_max_chars, денний daily_max_chars)
 *   php tools/translate-queue.php --lang=de           лише мова de
 *   php tools/translate-queue.php --max-chars=50000   свій ліміт символів на цей запуск
 *   php tools/translate-queue.php --fill=de           «перекласти все на мову de»: поставити в чергу все, чого нема
 *                                                     або що застаріло (мова має бути ввімкнена), потім розібрати
 *   php tools/translate-queue.php --fill=de --dry-run порахувати тексти, символи й орієнтовну вартість без запитів до API
 *   php tools/translate-queue.php --dry-run           скільки символів зараз у черзі
 *   php tools/translate-queue.php --status            розмір черги за мовами й витрати за сьогодні
 *
 * Розклад на хостингу — cron/translate-queue.php (той самий розбір черги з журналом cron_runs).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../app/translate-worker.php';

$opt = getopt('', ['lang:', 'fill:', 'dry-run', 'max-chars:', 'status', 'no-process']);
$dry = isset($opt['dry-run']);
$say = static function (string $m): void {
    echo '[' . gmdate('H:i:s') . '] ' . $m . "\n";
};
$money = static fn(array $e): string => sprintf('~%s input + %s output tokens ≈ $%.2f Gemini (Google Translate ≈ $%.2f)',
    number_format($e['input_tokens'], 0, '.', ' '), number_format($e['output_tokens'], 0, '.', ' '), $e['usd_gemini'], $e['usd_google']);

if (isset($opt['status'])) {
    $pdo = tr_pdo();
    foreach ($pdo->query("SELECT lang, status, COUNT(*), SUM(CHAR_LENGTH(source_text)) FROM translation_queue GROUP BY lang, status ORDER BY lang, status")->fetchAll(PDO::FETCH_NUM) as $r) {
        $say(sprintf('queue %-6s %-8s %6d items %9d chars', $r[0], $r[1], $r[2], $r[3]));
    }
    $st = $pdo->prepare('SELECT provider, COUNT(*), SUM(chars), SUM(input_tokens), SUM(output_tokens), SUM(1 - ok) FROM translation_usage_log WHERE created_at >= :d GROUP BY provider');
    $st->execute([':d' => gmdate('Y-m-d 00:00:00')]);
    foreach ($st->fetchAll(PDO::FETCH_NUM) as $r) {
        $say(sprintf('today %-7s %d calls, %d chars, %d in / %d out tokens, %d errors', ...$r));
    }
    exit(0);
}

if (isset($opt['fill'])) {
    $lang = (string) $opt['fill'];
    $res = tr_fill_language($lang, $dry);
    if (isset($res['error'])) {
        $say("fill {$lang}: " . $res['error'] . ' — увімкніть мову в адмінці (crm-translations.php) або запустіть з --dry-run');
        exit(1);
    }
    foreach ($res['sections'] as $sec => $s) {
        $say(sprintf('%-22s потрібно %6d (%9d симв.), уже є %6d', $sec, $s['items'], $s['chars'], $s['have']));
    }
    $say(sprintf('%s %s: %d текстів, %d символів; %s', $dry ? 'DRY-RUN' : 'у черзі', $lang, $res['items'], $res['chars'], $money($res['estimate'])));
    if ($dry || isset($opt['no-process'])) {
        exit(0);
    }
    $opt['lang'] = $lang;
}

$stats = tr_queue_process([
    'lang' => $opt['lang'] ?? null,
    'max_chars' => isset($opt['max-chars']) ? (int) $opt['max-chars'] : null,
    'dry_run' => $dry,
    'log' => $say,
] + (isset($opt['max-chars']) ? [] : ['max_chars' => tr_settings()['run_max_chars']]));

$say(sprintf('%s: рядків %d, перекладено %d, помилок %d, відкладено (ліміт) %d, пакетів %d, символів %d%s',
    $dry ? 'DRY-RUN черги' : 'готово', $stats['rows'], $stats['done'], $stats['failed'], $stats['skipped_budget'],
    $stats['batches'], $stats['chars'], $stats['stopped'] ? ' — зупинка: ' . $stats['stopped'] : ''));
foreach ($stats['usage'] ?? [] as $prov => $u) {
    $say(sprintf('  %s: %d запитів, %d символів, %d вхідних / %d вихідних токенів, помилок %d',
        $prov, $u['calls'], $u['chars'], $u['input_tokens'], $u['output_tokens'], $u['errors']));
}
if ($dry) {
    $say('орієнтовно: ' . $money(tr_estimate_cost($stats['chars'], $stats['batches'])));
}
exit($stats['failed'] > 0 && $stats['done'] === 0 ? 1 : 0);
