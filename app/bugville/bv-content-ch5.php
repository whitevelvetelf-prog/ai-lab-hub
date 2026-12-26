<?php

declare(strict_types=1);

/**
 * Багвіль — завдання іспитів Глави 5 (Етап S; іспити 9113–9115 і підсумковий 9120). Для кожної місії 1301–1505 —
 * генератор варіанта «один правильний вибір» на основі ТОГО САМОГО генератора сцени («Консоль запитів», «Скринька
 * звітів», дошки, «Таблиця», «Книга вимог»): ті самі правила, числа й пастки, лише замість дій у сцені — питання.
 * Сцени місій лишаються сценами; ці генератори — лише для іспитів.
 * Документ «Багвіль: Глава 5 — пропозиція», затверджений власницею 2026-12-01.
 */

require_once __DIR__ . '/bv-config.php';
require_once __DIR__ . '/bv-content.php';
require_once __DIR__ . '/bv-content-ch2.php';
require_once __DIR__ . '/bv-content-ch3.php';
require_once __DIR__ . '/bv-content-ch4.php';
require_once __DIR__ . '/bv-scenes.php';

function bv_content_ch5_generators(): array
{
    return [
        'ex_request' => 'bv_ex_request', 'ex_codes' => 'bv_ex_codes', 'ex_response' => 'bv_ex_response', 'ex_token' => 'bv_ex_token',
        'ex_mock' => 'bv_ex_mock', 'ex_query' => 'bv_ex_query', 'ex_data' => 'bv_ex_data', 'ex_database' => 'bv_ex_database',
        'ex_migration' => 'bv_ex_migration', 'ex_privacy' => 'bv_ex_privacy', 'ex_robot' => 'bv_ex_robot', 'ex_script' => 'bv_ex_script',
        'ex_assert' => 'bv_ex_assert', 'ex_flaky' => 'bv_ex_flaky', 'ex_pipeline' => 'bv_ex_pipeline',
    ];
}

// ---------- Рівень 13 «Телеграф» ----------------------------------------------------------------------------------

function bv_ex_request(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_api_gen_request($rng, 1301);
    $g = $r['goal'];
    $buy = $r['task'] === 'buy';
    $line = static fn(array $q) => bv_api_req_text($r, $q) . ($q['k'] ? ' · з ключем' : '');
    $good = $g + ['k' => true];
    $wrong = $buy
        ? [['k' => false] + $good, ['m' => 'get', 'n' => 0] + $good, ['p' => 'ticket'] + $good, ['n' => $g['n'] === 2 ? 3 : $g['n'] - 1] + $good]
        : [['k' => false] + $good, ['m' => 'get'] + $good, ['p' => 'tickets'] + $good, ['p' => 'nope'] + $good];
    $opts = array_map($line, array_merge([$good], array_slice($rng->shuffle($wrong), 0, 3)));

    return bv_pack(['kind' => 'request'], 'Застосунок квитків пише касі порту. Доручення: ' . bv_lcfirst($r['bug_defs'][0]['show']['inp']) . '.',
        'Який запит виконає доручення?', bv_ex_rows($opts, 0), $rng, bv_ex_explain($r['bug_defs'][0]['show']), $r['hints'][0],
        bv_ex_items(array_slice($r['facts'], 0, 2)));
}

function bv_ex_codes(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    return bv_ex4_board($rng, bv_board_gen_codes($rng, 1302), 'codes', 'Журнал відповідей каси на телеграфі.', []);
}

function bv_ex_response(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_api_gen_response($rng, 1303);
    $b = $r['bug'];
    $q = ['m' => $b['m'], 'p' => $b['p'], 'n' => $b['m'] === 'post' ? $rng->int(2, BV_API_MAX_N) : 0, 'k' => true];
    [, $lines] = bv_api_respond($r, $q);
    $ok = (int) array_search($b['field'], array_column($lines, 0), true);
    $opts = array_map(static fn(array $l) => $l[0] . ' (' . BV_API_FIELDS[$l[0]] . '): ' . bv_api_show($l[1]), $lines);

    return bv_pack(['kind' => 'response'], 'Застосунок надіслав касі порту запит: ' . bv_api_req_text($r, $q) . '. Каса відповіла кодом 200.',
        'Який рядок відповіді неправильний?', bv_ex_rows($opts, $ok), $rng, bv_ex_explain($r['bug_defs'][0]['show']), $r['hints'][1],
        bv_ex_items(array_merge(array_slice($r['facts'], 1, 3), ['Ваші квитки: №' . implode(', №', $r['own']) . '.'])), false);
}

function bv_ex_token(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_api_gen_token($rng, 1304);
    $line = static function (string $m, string $path) use ($r): string {
        $q = ['m' => $m, 'p' => $path, 'n' => $m === 'post' ? 2 : 0, 'k' => false];

        return bv_api_req_text($r, $q) . ' → ' . bv_api_respond($r, $q)[0];
    };
    $others = [];
    foreach (BV_API_TOKEN_BUGS as $key => [$m, $path]) {
        if ($key !== $r['bug']['key']) {
            $others[] = $line($m, $path);
        }
    }
    // Розклад без ключа теж дає 200 — і це правильно (пастка).
    $opts = array_merge([$line($r['bug']['m'], $r['bug']['p']), $line('get', 'schedule')], array_slice($rng->shuffle($others), 0, 2));

    return bv_pack(['kind' => 'token'], 'Касі порту надіслали чотири запити без ключа доступу. Журнал «запит → код відповіді»:', 'Який рядок журналу — поломка?',
        bv_ex_rows($opts, 0), $rng, bv_ex_explain($r['bug_defs'][0]['show']), $r['hints'][1], bv_ex_items(array_slice($r['facts'], 4, 2)));
}

function bv_ex_mock(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    return bv_ex3_slot($rng, bv_report_gen_mock($rng, 1305), 'mock', 'Налаштовуємо заглушку замість частини, якої ще немає.');
}

// ---------- Рівень 14 «Архів» -------------------------------------------------------------------------------------

function bv_ex_query(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_report_gen_query($rng, 1401);
    [$field, $cond, $value] = $r['slots'];
    $name = $field['options'][$field['ok']];
    $line = static fn(int $c, int $v) => $name . ' · ' . bv_lcfirst($cond['options'][$c]) . ' · ' . $value['options'][$v];
    $wrong = [];
    foreach (array_keys($cond['options']) as $c) {
        foreach (array_keys($value['options']) as $v) {
            if ($c !== $cond['ok'] || $v !== $value['ok']) {
                $wrong[] = $line($c, $v);
            }
        }
    }
    // «Не більше / не пізніше» з тією самою межею — обовʼязкова пастка: додає книжку якраз на межі.
    $edge = $line((int) array_search('query_edge', $cond['kinds'], true), $value['ok']);
    $rest = array_slice($rng->shuffle(array_values(array_diff($wrong, [$edge]))), 0, 2);
    $show = $r['bug_defs'][0]['show'];

    return bv_pack(['kind' => 'query'], 'Архіваріусці потрібні саме ці книжки, без зайвих: ' . $show['got'] . '.', 'Який фільтр знайде саме їх?',
        bv_ex_rows(array_merge([$line($cond['ok'], $value['ok']), $edge], $rest), 0), $rng, bv_ex_explain($show), $r['hints'][1], bv_ex_items($r['facts']));
}

function bv_ex_data(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_board_gen_data($rng, 1402);
    $text = static fn(int $i) => $r['cards'][$i]['text'];
    $take = array_keys($r['answer'], 'take', true);
    $gap = $rng->pick(array_values(array_filter($take, static fn($i) => $r['kinds'][$i] !== 'adult')));   // дорослих двоє — рівноцінні
    $skip = array_keys($r['answer'], 'skip', true);
    $opts = array_map($text, array_merge([$gap], $skip));

    return bv_pack(['kind' => 'data'], 'Архів: бланк читацького квитка. ' . implode('. ', $r['rules_text']) . '. Уже підготували записи:',
        'Якого запису ще бракує?', bv_ex_rows($opts, 0), $rng, bv_ex_explain($r['bug_defs'][0]['show']), $r['hints'][0],
        bv_ex_items(array_map($text, array_values(array_diff($take, [$gap])))));
}

function bv_ex_database(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_table_gen_database($rng, 1403);
    $opts = array_map(static fn($i) => $r['rows'][$i][0] . ' · на екрані ' . $r['rows'][$i][1] . ' · у базі ' . $r['rows'][$i][2], bv_ex4_rows($rng, $r));

    return bv_pack(['kind' => 'database'], $r['caption'], 'Де екран показує не те, що збережено в базі?', bv_ex_rows($opts, 0), $rng,
        bv_ex_explain($r['bug_defs'][0]['card']), $r['hints'][1]);
}

function bv_ex_migration(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_table_gen_migration($rng, 1404);
    $lines = array_map(static fn(array $row) => "{$row[0]}: було {$row[1]}, стало {$row[2]}", $r['rows']);
    $opts = array_map(static fn($i) => $r['rows'][$i][0], bv_ex4_rows($rng, $r));

    return bv_pack(['kind' => 'migration'], $r['caption'], 'Який підсумок показує, що переїзд щось зіпсував?', bv_ex_rows($opts, 0), $rng,
        bv_ex_explain($r['bug_defs'][0]['card']), $r['hints'][0], bv_ex_items($lines));
}

function bv_ex_privacy(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_table_gen_privacy($rng, 1405);
    $def = $rng->pick($r['bug_defs']);
    $real = [];
    foreach ($r['bug_defs'] as $d) {
        foreach ($d['cells'] as [$i, $c]) {
            $real["$i|$c"] = true;
        }
    }
    $fake = [];
    foreach ($r['rows'] as $i => $row) {
        foreach (array_slice($row, 1, null, true) as $c => $v) {
            if (!isset($real["$i|$c"])) {
                $fake[] = $v;
            }
        }
    }
    [$bi, $bc] = $def['cells'][0];
    $opts = array_merge([$r['rows'][$bi][$bc]], array_slice($rng->shuffle(array_values(array_unique($fake))), 0, 3));

    return bv_pack(['kind' => 'privacy'], $r['caption'], 'Яке з цих значень справжнє — його треба замінити вигаданим?', bv_ex_rows($opts, 0), $rng,
        bv_ex_explain($def['card']), $r['hints'][0]);
}

// ---------- Рівень 15 «Фабрика» -----------------------------------------------------------------------------------

function bv_ex_robot(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_board_gen_robot($rng, 1501);
    // Позначки «як часто» і «який результат» — частина умови, тож вони стоять у самій відповіді.
    foreach ($r['cards'] as $i => $c) {
        $r['cards'][$i]['text'] = $c['text'] . ' · ' . implode(' · ', $c['tags']);
    }

    return bv_ex4_board($rng, $r, 'automation', 'Фабрика ділить перевірки між роботом і людьми.', $r['rules_text']);
}

function bv_ex_script(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_board_gen_script($rng, 1502);
    $at = static fn(string $key) => $r['cards'][(int) array_search($key, $r['answer'], true)]['text'];
    [$q, $keys] = $rng->pick([
        ['Який крок автотесту має бути першим?', ['p1', 'p4', 'p5', 'aside']],
        ['Який крок автотесту має бути останнім?', ['p5', 'p1', 'p4', 'aside']],
        ['Якої картки робот не зрозуміє?', ['aside', 'p1', 'p4', 'p5']],
    ]);

    return bv_pack(['kind' => 'script', 'ask' => $keys[0]], 'Складаємо сценарій для робота-перевіряльника.', $q, bv_ex_rows(array_map($at, $keys), 0), $rng,
        bv_ex_explain($r['bug_defs'][0]['show']), $r['hints'][0], bv_ex_items($r['facts']));
}

function bv_ex_assert(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_spec_gen_assert($rng, 1503);
    $show = $r['bug_defs'][0]['show'];
    $show['exp'] .= '.';   // у картці сцени це підпис без крапки

    return bv_pack(['kind' => 'assert'], 'Робот звітує про нічний запуск:', 'Який автотест нічого не перевіряє?', bv_ex_rows($r['reqs'], $r['answer']['pick']),
        $rng, bv_ex_explain($show), $r['hints'][0], bv_ex_items($r['facts']));
}

function bv_ex_flaky(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_table_gen_flaky($rng, 1504);
    $cols = array_slice($r['cols'], 1, null, true);
    $lines = array_map(static fn(int $c, string $t) => $t . ': ' . implode(' ', array_column($r['rows'], $c)), array_keys($cols), $cols);
    $ok = $r['bug_defs'][0]['cells'][0][1] - 1;

    return bv_pack(['kind' => 'flaky'], $r['caption'], 'Який автотест нестабільний?', bv_ex_rows($cols, $ok), $rng,
        bv_ex_explain($r['bug_defs'][0]['card']), $r['hints'][1], bv_ex_items($lines));
}

function bv_ex_pipeline(PDO $pdo, BvRng $rng, array $p, string $lang): array
{
    $r = bv_table_gen_pipeline($rng, 1505);
    $opts = array_map(static fn($i) => 'Версія ' . $r['rows'][$i][0] . ' · збірка ' . $r['rows'][$i][1] . ' · перевірки: ' . $r['rows'][$i][2] . ' · ' . $r['rows'][$i][3],
        bv_ex4_rows($rng, $r));

    return bv_pack(['kind' => 'pipeline'], $r['caption'], 'Де конвеєр спрацював неправильно?', bv_ex_rows($opts, 0), $rng,
        bv_ex_explain($r['bug_defs'][0]['card']), $r['hints'][1]);
}
