<?php

declare(strict_types=1);

/**
 * Тести перевірки «чужої письменності» (2026-12-14): tr_foreign_script() і її використання в eli_parse_answer().
 * Модель (Gemini) зрідка вставляє посеред слова літери іншої письменності — «Videob<перські літери>dschnitt».
 *
 *   php tests/foreign-script-tests.php
 */

$_SERVER['REQUEST_METHOD'] = 'GET';
require_once __DIR__ . '/../app/eli.php';

$fail = 0;
$n = 0;
$check = static function (string $name, bool $ok) use (&$fail, &$n): void {
    $n++;
    echo ($ok ? '  OK   ' : '  FAIL ') . $name . "\n";
    if (!$ok) {
        $fail++;
    }
};

$bad = 'Professioneller Videob' . "\u{0627}\u{06CC}\u{0646}" . 'dschnitt';

$check('de: перські літери посеред слова — чужа письменність', tr_foreign_script($bad, 'de'));
$check('de: звичайний німецький текст — чисто', !tr_foreign_script('Professioneller Videoschnitt: Größe, Übersicht', 'de'));
$check('de: кирилиця (назва бренду) — не чужа', !tr_foreign_script('Monobank (Монобанк) ist eine Bank', 'de'));
$check('en: грецькі літери (формули) — не чужі', !tr_foreign_script('Area = π·r², Ω', 'en'));
$check('fa: перські літери у фарсі — свої', !tr_foreign_script("\u{0627}\u{06CC}\u{0646}", 'fa'));
$check('uk: китайські ієрогліфи — чужі', tr_foreign_script('Відео' . "\u{89C6}\u{9891}", 'uk'));
$check('ja: кандзі й кана — свої', !tr_foreign_script("\u{52D5}\u{753B}\u{7DE8}\u{96C6}\u{30C4}\u{30FC}\u{30EB}", 'ja'));
$check('ja: хангиль — чужий', tr_foreign_script("\u{D55C}\u{AE00}", 'ja'));
$check('de: письменність є в оригіналі (цитата) — дозволено', !tr_foreign_script('Das Wort ' . "\u{05E9}\u{05DC}\u{05D5}\u{05DD}", 'de', 'Слово ' . "\u{05E9}\u{05DC}\u{05D5}\u{05DD}"));
$check('de: назва продукту з ієрогліфами є в підказці (оригінал + назва) — дозволено', !tr_foreign_script('Website der Confucian Academy (' . "\u{5B54}\u{6559}\u{5B78}\u{9662}" . ')', 'de', 'Сайт академії. Confucian Academy (' . "\u{5B54}\u{6559}\u{5B78}\u{9662}" . ')'));
$check('zh-TW: ієрогліфи — свої (код із регіоном)', !tr_foreign_script("\u{5F71}\u{7247}", 'zh-TW'));

$valid = [8 => true, 9 => true];
$json = static fn(string $reply, string $title): string => json_encode(['reply_text' => $reply, 'steps' => [['step_title' => $title, 'product_ids' => [8, 9]]]], JSON_UNESCAPED_UNICODE);

$a = eli_parse_answer($json('Hier sind passende Tools.', $bad), $valid, 'de');
$check('Еля: зіпсована назва кроку → стандартна назва', $a !== null && $a['steps'][0]['step_title'] === t('eli_recommend') && !tr_foreign_script($a['steps'][0]['step_title'], 'de'));
$check('Еля: решта відповіді лишається', $a !== null && $a['reply_text'] === 'Hier sind passende Tools.' && $a['steps'][0]['product_ids'] === [8, 9]);

$b = eli_parse_answer($json('Hier ' . "\u{0627}\u{06CC}\u{0646}" . ' sind Tools.', 'Videoschnitt'), $valid, 'de');
$check('Еля: зіпсований reply_text → null (повторний запит, без кешу)', $b === null);

$c = eli_parse_answer($json('Here are suitable tools.', 'Video editing'), $valid, 'en');
$check('Еля: чиста відповідь — без змін', $c !== null && $c['steps'][0]['step_title'] === 'Video editing');

echo "\nРазом: $n, помилок: $fail\n";
exit($fail > 0 ? 1 : 0);
