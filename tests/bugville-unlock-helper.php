<?php

declare(strict_types=1);

/**
 * Тести Багвіля: місії Глави 1 відкриваються по черзі (Етап 0). Щоб тест міг грати, наприклад, 1.5 чи 3.1, гравець
 * (гість або акаунт — та сама кука $jar) чесно проходить усі попередні місії через bv-api.php, як у браузері:
 * start → scene_act (сирі дії) → scene_finish. Які дії знаходять поломку, помічник бере з правил варіанта
 * (bv_scene_rules за seed спроби з bv_attempts) — сервер нічого не знає про помічника, обходів у коді гри немає.
 *
 * bvt_unlock($base, $jar, $pdo, 105) — пройти 101…104 (усе, що в світі перед 105). Повертає кількість пройдених.
 */

require_once __DIR__ . '/../app/bugville/bv-world.php';
require_once __DIR__ . '/../app/bugville/bv-scene-form.php';

function bvt_http(string $jar, string $url, ?string $json = null, array $headers = []): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_TIMEOUT => 30,
        CURLOPT_USERAGENT => 'Mozilla/5.0 bugville-unlock-helper']);
    if ($json !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $json);
    }
    if ($headers !== []) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    }
    $body = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    unset($ch);   // PHP 8: кука записується в $jar лише тоді, коли дескриптор знищено
    // Ліміт частоти гравця (bugville_checks_per_min_player) — захист гри; довгі тести чекають нової хвилини й повторюють.
    static $waits = 0;
    if ($code === 429 && str_contains($body, 'rate_limited') && $waits < 20) {
        $waits++;
        sleep(62 - (int) date('s'));

        return bvt_http($jar, $url, $json, $headers);
    }

    return ['code' => $code, 'body' => $body, 'json' => json_decode($body, true)];
}

function bvt_unlock(string $base, string $jar, PDO $pdo, int $target): int
{
    $page = bvt_http($jar, $base . '/bugville-classic.php');
    $csrf = preg_match('/name="csrf-token" content="([a-f0-9]{64})"/', $page['body'], $m) === 1 ? $m[1] : '';
    $call = static fn(array $d) => bvt_http($jar, $base . '/bv-api.php', json_encode($d + ['lang' => 'uk'], JSON_UNESCAPED_UNICODE),
        ['Content-Type: application/json', 'X-CSRF-Token: ' . $csrf, 'Origin: ' . $base]);
    // Уже пройдені (кнопка «Ще раз» на сторінці міста) не переграємо — менше запитів, без упору в ліміт частоти.
    // Сторінка міста показує одну главу (?ch=N) — збираємо пройдені з усіх відкритих.
    $done = [];
    foreach ([$page['body'], bvt_http($jar, $base . '/bugville-classic.php?ch=1')['body'], bvt_http($jar, $base . '/bugville-classic.php?ch=2')['body'], bvt_http($jar, $base . '/bugville-classic.php?ch=3')['body'], bvt_http($jar, $base . '/bugville-classic.php?ch=4')['body'], bvt_http($jar, $base . '/bugville-classic.php?ch=5')['body']] as $html) {
        preg_match_all('~class="bvh-again" href="bugville-mission\.php\?m=(\d+)"~', $html, $dm);
        $done += array_flip(array_map('intval', $dm[1]));
    }
    $played = 0;
    foreach (bv_world_missions() as $id => $ms) {
        if ($id === $target) {
            break;
        }
        if ($ms['scene_gen'] === null || isset($done[$id])) {
            continue;
        }
        $st = $call(['action' => 'start', 'mission' => $id]);
        $tok = (string) ($st['json']['token'] ?? '');
        $GLOBALS['BVT_TOKENS'][] = $tok;
        if ($tok === '') {
            throw new RuntimeException('unlock: start ' . $id . ' → ' . $st['code'] . ' ' . $st['body']);
        }
        $seed = (string) $pdo->query('SELECT seed FROM bv_attempts WHERE token = ' . $pdo->quote($tok))->fetchColumn();
        $r = bv_scene_rules($ms['scene_gen'], $seed, $id);
        $act = static fn(string $op, mixed $in) => $call(['action' => 'scene_act', 'token' => $tok, 'op' => $op, 'input' => $in])['json'] ?? [];
        $ok = false;
        foreach (bvt_moves($r) as [$op, $in]) {
            $x = $act($op, $in);
            if (($x['can_submit'] ?? false) === true) {
                $ok = true;
                break;
            }
        }
        $fin = $call(['action' => 'scene_finish', 'token' => $tok]);
        if (!$ok || ($fin['json']['ok'] ?? false) !== true) {
            throw new RuntimeException('unlock: місію ' . $id . ' не здано: ' . $fin['body']);
        }
        $played++;
    }

    return $played;
}

/** Прибрати спроби, створені помічником (гостьові й акаунтні): bv_attempts за токенами. */
function bvt_cleanup(PDO $pdo): void
{
    $t = array_values(array_filter($GLOBALS['BVT_TOKENS'] ?? []));
    if ($t !== []) {
        $pdo->prepare('DELETE FROM bv_attempts WHERE token IN (' . implode(',', array_fill(0, count($t), '?')) . ')')->execute($t);
    }
    $GLOBALS['BVT_TOKENS'] = [];
}

/** Найкоротший шлях дозволеними кнопками зі стану $from у стан $to (схема BV_STATE_SCHEMA). @return list<string> */
function bvt_state_path(string $from, string $to): array
{
    $queue = [[$from, []]];
    $seen = [$from => true];
    while ($queue !== []) {
        [$s, $path] = array_shift($queue);
        if ($s === $to) {
            return $path;
        }
        foreach (BV_STATE_SCHEMA as [$f, $a, $t]) {
            if ($f === $s && !isset($seen[$t])) {
                $seen[$t] = true;
                $queue[] = [$t, array_merge($path, [$a])];
            }
        }
    }

    return [];
}

/** 10.3: 6 рядків, що покривають усі пари (квиток t: багаж b; оплата чергується: (t + b) % 2). @return list<int> */
function bvt_pairs_pick(array $combos): array
{
    $out = [];
    foreach ($combos as $i => [$t, $b, $p]) {
        if ($p === ($t + $b) % 2) {
            $out[] = $i;
        }
    }
    sort($out);

    return $out;
}

/** Сирі дії, що знаходять поломки варіанта (як їх зробив би гравець). @return list<array{0:string,1:mixed}> */
function bvt_moves(array $r): array
{
    $mv = [];
    if ($r['type'] === 'input_machine') {
        if (($r['kind'] ?? '') === 'change') {
            foreach ($r['bug_notes'] as $note) {
                $mv[] = ['buy', (string) $note];
                $mv[] = ['claim', (string) ($note - $r['price'])];
            }

            return $mv;
        }
        $mv[] = ['refill', ''];
        foreach (['0', '-2', '-1'] as $v) {
            $mv[] = ['buy', $v];
        }
        if (isset($r['max'])) {
            $mv[] = ['refill', ''];
            $mv[] = ['buy', (string) ($r['max'] + 1)];
        }
        if (($r['stock'] ?? null) !== null) {
            $mv[] = ['refill', ''];
            $mv[] = ['buy', (string) ($r['stock'] + 1)];
        }
        foreach (['a', '1.5', '2,5'] as $v) {
            $mv[] = ['buy', $v];
        }

        return $mv;
    }
    if ($r['type'] === 'form_scene') {
        $vals = array_column($r['fields'], 'value', 'key');
        $kinds = array_column($r['fields'], 'kind', 'key');
        foreach ($r['bugs'] as $b) {
            [$cat, $key] = array_pad(explode(':', $b, 2), 2, '');
            $v = $vals;
            switch ($cat) {
                case 'empty': $v[$key] = ''; break;
                case 'blank': $v[$key] = '   '; break;
                case 'long':
                    $f = array_values(array_filter($r['fields'], static fn($x) => $x['key'] === $key))[0] ?? [];
                    $v[$key] = str_repeat('Б', (int) ($f['maxlen'] ?? 20) + 1);
                    break;
                case 'dup': $mv[] = ['submit', $vals]; break;
                case 'email_space': case 'email_at_word': case 'email_double_at': case 'email_no_at':
                    $ek = array_search('email', $kinds, true);
                    $v[$ek] = ['email_space' => 'iv an@poshta.bv', 'email_at_word' => 'ivan(at)poshta.bv',
                        'email_double_at' => 'ivan@@poshta.bv', 'email_no_at' => 'ivan.poshta.bv'][$cat];
                    break;
                default:
                    if (isset(BV_LOOKALIKES[$b])) {   // phone_o, phone_l …: остання цифра номера → схожа літера
                        $pk = array_search('phone', $kinds, true);
                        $v[$pk] = (string) preg_replace('/\d(?=\D*$)/', BV_LOOKALIKES[$b][0][0], (string) $vals[$pk], 1);
                    }
                    break;
            }
            $mv[] = ['submit', $v];
        }

        return $mv;
    }
    if ($r['type'] === 'kiosk_scene') {   // «Квиткова каса» (Глава 2): відтворити / перевірити, тоді висновок
        $vals = array_column($r['fields'], 'value', 'key');
        $mv = match ($r['variant']) {
            'extra' => [['kiosk', ['do' => 'buy', 'values' => ['a' => (string) $r['max']]]]],
            'child' => [['kiosk', ['do' => 'buy', 'values' => ['a' => '1', 'c' => '2']]]],
            'zero' => [['kiosk', ['do' => 'buy', 'values' => ['a' => '0']]], ['kiosk', ['do' => 'buy', 'values' => ['a' => '-1']]]],
            default => [['kiosk', ['do' => 'buy', 'values' => ['a' => (string) ($r['max'] + 1)]]],
                ['kiosk', ['do' => 'plus', 'f' => 'a', 'values' => ['a' => (string) $r['max']]]]],
        };
        $mv[] = ['verdict', ['card' => $r['ok_card']]];

        return $mv;
    }
    if ($r['type'] === 'run_scene') {   // «Прогін» (Глава 3): кроки кожного кейсу, тоді позначки; у explore — покупка з поломкою + «Це поломка!»
        if ($r['mode'] === 'run') {
            foreach ($r['cases'] as $cs) {
                $mv[] = ['run', ['a' => (string) $cs['a'], 'c' => (string) $cs['c']]];
            }
            $mv[] = ['mark', ['marks' => $r['status']]];

            return $mv;
        }
        if ($r['mode'] === 'find') {   // 9.4: покупка зі стоп-поломкою, «Це поломка!», тоді правильний звіт
            $blk = $r['kiosk']['bug_kinds'][0];
            $mv[] = ['run', $blk === 'pay_child' ? ['a' => '0', 'c' => '1'] : ['a' => '1', 'c' => '0']];
            $mv[] = ['flag', []];
            $mv[] = ['report', ['slots' => $r['answer']]];

            return $mv;
        }
        $buy = ['child_full' => ['0', '1'], 'zero' => ['0', '0'], 'over' => [(string) ($r['kiosk']['m'] + 1), '0'], 'bulk' => ['3', '0'], 'combo' => ['1', '1']];
        // Дві проходки: одна покупка може викликати дві поломки одразу (1 дорослий + 1 дитячий: child_full і combo),
        // а «Це поломка!» записує одну — другу гравець записує, купивши так само ще раз.
        foreach ([1, 2] as $pass) {
            foreach ($r['bugs'] as $b) {
                $mv[] = ['run', ['a' => $buy[$b][0], 'c' => $buy[$b][1]]];
                $mv[] = ['flag', []];
            }
        }

        return $mv;
    }
    if ($r['type'] === 'state_scene') {   // «Карта станів» (Глава 4): дійти до стану з поломкою, натиснути зайву кнопку, «Це поломка!»
        foreach (bvt_state_path($r['start'], $r['bug']['from']) as $a) {
            $mv[] = ['press', ['a' => $a]];
        }
        $mv[] = ['press', ['a' => $r['bug']['action']]];
        $mv[] = ['flag', []];

        return $mv;
    }
    if ($r['type'] === 'api_scene') {   // «Консоль запитів» (Глава 5): запит доручення / запит із поломкою, тоді «Це поломка!»
        if ($r['mode'] === 'compose') {
            return [['send', ['m' => $r['goal']['m'], 'p' => $r['goal']['p'], 'n' => $r['goal']['n'], 'k' => true]]];
        }
        $b = $r['bug'];

        return [['send', ['m' => $b['m'], 'p' => $b['p'], 'n' => $b['m'] === 'post' ? 2 : 0, 'k' => $r['mode'] !== 'token']],
            ['flag', $r['mode'] === 'find' ? ['f' => $b['field']] : []]];
    }
    if ($r['type'] === 'spec_scene') {   // «Книга вимог» (Глава 3): правильне правило / варіанти / по значенню з кожної сімʼї
        $in = match ($r['mode']) {
            'pairs' => ['picks' => bvt_pairs_pick($r['answer']['combos'])],
            'case' => ['slots' => $r['answer']],
            'unclear' => ['pick' => $r['answer']['pick'], 'slots' => ['q' => $r['answer']['q']]],
            'classes' => ['picks' => array_values(array_map(static fn($c) => (int) array_search($c, $r['answer']['classes'], true), array_keys(BV_SPEC_CLASS_LABELS)))],
            default => ['pick' => $r['answer']['pick']],
        };

        return [['spec', $in]];
    }
    if ($r['type'] === 'board_scene') {   // «Дошка майстрів» (Глава 2): правильна розкладка з правил варіанта
        return [['board', ['at' => array_values($r['answer'])]]];
    }
    if ($r['type'] === 'report_scene') {   // «Скринька звітів» (Глава 2): правильний рядок / картки з правил варіанта
        $d = $r['bug_defs'][0];

        return [match ($r['mode']) {
            'shot' => ['shot', ['card' => $d['card']]],
            'fix' => ['fix', ['line' => $d['line'], 'card' => $d['card']]],
            'split' => ['split', $d['lines']],
            default => ['build', array_combine(array_column($r['slots'], 'key'), array_column($r['slots'], 'ok'))],
        }];
    }
    if (($r['mode'] ?? '') === 'report') {
        return [['report', ['expected' => (string) $r['expected'], 'actual' => (string) $r['actual']]]];
    }
    foreach ($r['bug_defs'] as $d) {
        $mv[] = ['check', array_slice($d['cells'], 0, 3)];
    }

    return $mv;
}
