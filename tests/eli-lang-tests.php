<?php

declare(strict_types=1);

/**
 * Еля: назви груп (step_title) мовою інтерфейсу (2026-12-14). Без звернень до моделі.
 *
 *   php tests/eli-lang-tests.php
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

$_COOKIE[LANG_COOKIE] = 'en';
$p = eli_system_prompt('[1] X | Video Editing | free | test', 'en');
$check('підказка: мова повною назвою (English)', str_contains($p, 'English'));
$check('підказка: вимога писати КОЖЕН step_title мовою відповіді', str_contains($p, 'КОЖЕН step_title'));
$ps = eli_system_prompt('[1] X | Video Editing | free | test', 'en', true);
$check('спрощена підказка: English і вимога для step_title', str_contains($ps, 'English') && str_contains($ps, 'Every step_title'));

$sub = ['name' => 'Відеомонтаж', 'name_en' => 'Video Editing'];
$label = eli_sub_label($sub, 'en');
$check('eli_sub_label(en): не українська назва', $label !== 'Відеомонтаж');
$check('eli_sub_label(en): name_en', eli_sub_label($sub, 'en') === 'Video Editing');
$check('eli_sub_label(uk): оригінал', eli_sub_label($sub, 'uk') === 'Відеомонтаж');

$index = ['subcats' => [7 => $sub + ['k' => '']]];
$steps = [['step_title' => 'video editing', 'product_ids' => [1]], ['step_title' => 'Professioneller Videoschnitt', 'product_ids' => [2]]];
$check('страховка: для en нічого не змінює', eli_localize_step_titles($steps, $index, 'en') === $steps);
$check('страховка: для uk нічого не змінює', eli_localize_step_titles($steps, $index, 'uk') === $steps);
$ctx = eli_product_context(['products' => [1 => ['n' => 'X', 's' => [7], 'm' => 'free', 'pr' => '', 'd' => 'опис', 'de' => 'desc']], 'subcats' => $index['subcats']], [1], 'en');
$check('контекст для моделі: підкатегорія мовою відповіді', str_contains($ctx, '| ' . $label . ' |'));

// Пошук кандидатів німецькою: службові слова не впливають, перекладені назви підкатегорій — у індексі.
$kw = eli_keywords('Ich brauche ein Tool zum Erstellen von Präsentationen');
$check('стоп-слова de: лишається лише «Präsentationen»', count($kw) === 1 && str_starts_with('präsentationen', $kw[0]));
$check('стоп-слова: англійські значущі слова не відкидаються', in_array('application', eli_keywords('job application helper'), true));
$check('стоп-слова fr/pl: «outil pour», «narzędzie dla» відкидаються', eli_keywords('outil pour') === [] && eli_keywords('narzędzie dla') === []);

echo "
";
echo "Разом: $n, помилок: $fail\n";
exit($fail > 0 ? 1 : 0);
