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

// Сайт працює лише uk + en; логіку Елі для інших мов перевіряємо, увімкнувши de лише в цьому процесі (CLI).
$GLOBALS['tr_test_provider_config'] = ['enabled_languages' => ['uk', 'en', 'de']];
$active = active_lang_codes();
$check('мова de увімкнена (лише для тесту)', in_array('de', $active, true));

$_COOKIE[LANG_COOKIE] = 'de';
$p = eli_system_prompt('[1] X | Video Editing | free | test', 'de');
$check('підказка: мова повною назвою (German)', str_contains($p, 'German'));
$check('підказка: вимога писати КОЖЕН step_title мовою відповіді', str_contains($p, 'КОЖЕН step_title'));
$check('підказка: приклад назви групи — мовою відповіді, а не «Recommended»', !str_contains($p, '"Recommended"') && str_contains($p, t('eli_recommend')));
$ps = eli_system_prompt('[1] X | Video Editing | free | test', 'de', true);
$check('спрощена підказка: German і вимога для step_title', str_contains($ps, 'German') && str_contains($ps, 'Every step_title'));

// Підкатегорія з перекладеною назвою в ui_translations (ключ cat_ . md5(назви)) — підставляємо тестовий переклад у кеш сторінки.
$sub = ['name' => 'Відеомонтаж', 'name_en' => 'Video Editing'];
$label = eli_sub_label($sub, 'de');
$check('eli_sub_label(de): не українська назва', $label !== 'Відеомонтаж');
$check('eli_sub_label(en): name_en', eli_sub_label($sub, 'en') === 'Video Editing');
$check('eli_sub_label(uk): оригінал', eli_sub_label($sub, 'uk') === 'Відеомонтаж');

$index = ['subcats' => [7 => $sub + ['k' => '']]];
$steps = [['step_title' => 'video editing', 'product_ids' => [1]], ['step_title' => 'Professioneller Videoschnitt', 'product_ids' => [2]]];
$out = eli_localize_step_titles($steps, $index, 'de');
$check('страховка: англійська назва підкатегорії → назва мовою відповіді (або без змін, якщо перекладу ще нема)', $out[0]['step_title'] === $label || ($label === 'Video Editing'));
$check('страховка: власна німецька назва моделі не чіпається', $out[1]['step_title'] === 'Professioneller Videoschnitt');
$check('страховка: для en нічого не змінює', eli_localize_step_titles($steps, $index, 'en') === $steps);
$check('страховка: для uk нічого не змінює', eli_localize_step_titles($steps, $index, 'uk') === $steps);
$ctx = eli_product_context(['products' => [1 => ['n' => 'X', 's' => [7], 'm' => 'free', 'pr' => '', 'd' => 'опис', 'de' => 'desc']], 'subcats' => $index['subcats']], [1], 'de');
$check('контекст для моделі: підкатегорія мовою відповіді', str_contains($ctx, '| ' . $label . ' |'));

// Пошук кандидатів німецькою: службові слова не впливають, перекладені назви підкатегорій — у індексі.
$kw = eli_keywords('Ich brauche ein Tool zum Erstellen von Präsentationen');
$check('стоп-слова de: лишається лише «Präsentationen»', count($kw) === 1 && str_starts_with('präsentationen', $kw[0]));
$check('стоп-слова: англійські значущі слова не відкидаються', in_array('application', eli_keywords('job application helper'), true));
$check('стоп-слова fr/pl: «outil pour», «narzędzie dla» відкидаються', eli_keywords('outil pour') === [] && eli_keywords('narzędzie dla') === []);
$check('індекс: мови для перекладених назв — без uk/en', !in_array('uk', eli_index_other_langs(), true) && !in_array('en', eli_index_other_langs(), true));

echo "\nПереклад «Відеомонтаж» → de зараз: «{$label}»\n";
echo "Разом: $n, помилок: $fail\n";
exit($fail > 0 ? 1 : 0);
