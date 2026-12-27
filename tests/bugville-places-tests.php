<?php

declare(strict_types=1);

/**
 * AI LAB HUB — серверні тести нової гри «Багвіль: 30 місць» (app/bugville/bv-places.php): підрахунок балів із журналу,
 * неможливі результати, повторне надсилання, час, імпорт гостя, рейтинг.  php tests/bugville-places-tests.php
 * Тестові гравці (bvg…@example.test) видаляються наприкінці. Лише CLI, локальна БД.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../app/bugville/bv-places.php';
require_once __DIR__ . '/../app/bugville/bv-leaderboard.php';

$fails = $total = 0;
function check(bool $c, string $l): void
{
    global $fails, $total;
    $total++;
    $fails += $c ? 0 : 1;
    echo ($c ? '  OK   ' : '  FAIL ') . $l . "\n";
}

$u = random_int(1000, 9999);
$users = [];
$cleanup = static function () use ($pdo, &$users): void {
    foreach ($users as $id) {
        bv_delete_player_data($pdo, $id);
        $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
    }
};
$ago = static fn(string $t, int $sec) => $pdo->prepare('UPDATE bv_place_shifts SET started_at = ? WHERE token = ?')->execute([bv_now(-$sec), $t]);
$state = static fn(int $id): array => json_decode((string) json_encode(bvg_state($pdo, $id)), true);

try {
    foreach ([0, 1] as $i) {
        $pdo->prepare("INSERT INTO users (name, email, password_hash, role) VALUES ('Test Real Name', ?, 'x', 'user')")->execute(["bvg$u-$i@example.test"]);
        $users[] = $id = (int) $pdo->lastInsertId();
        bv_confirm_age($pdo, $id);
        bv_nick_set($pdo, $id, 'Фонтан' . $u . 'к' . $i);
    }
    [$a, $b] = $users;

    echo "Дані збігаються з places.js\n";
    $js = (string) file_get_contents(__DIR__ . '/../public/assets/js/bugville-places/places.js');
    preg_match_all('/\{id:"([a-z]+)",g:\d.*?how:"([a-z]+)"(?:,kind:"([a-z]+)")?/s', $js, $m, PREG_SET_ORDER);
    $kinds = ['pair' => 'wrong', 'tag' => 'wrong', 'month' => 'wrong', 'fish' => 'visual', 'filter' => 'visual', 'seat' => 'dup', 'name' => 'typo'];
    $want = [];
    foreach ($m as $x) {
        $want[$x[1]] = $x[2] === 'odd' ? ['odd', $kinds[$x[3]]] : [$x[2]];
    }
    check(count($want) === 30 && $want == BVG_PLACES, '30 місць, способи гри й слова ті самі');

    echo "Підрахунок\n";
    $r = bvg_score(['zoo:w:wrong', 'zoo:w:wrong', 'zoo:wg:wrong', 'zoo:wn:pass', 'zoo:', 'zoo:wf:wrong']);
    // 12 + 14 + (12+6)*3 + (12+8) + 0 + (10+4+2)*2
    check($r !== null && $r['score'] === 12 + 14 + 54 + 20 + 32 && $r['found'] === 4 && $r['mist'] === 1 && $r['fix'] === ['zoo' => 4] && $r['gold'] === ['zoo' => 1], 'бали, знайдене, золота');
    foreach ([
        'невідоме місце' => ['mars:w:wrong'], 'чуже слово' => ['zoo:w:typo'], 'перемога без слова' => ['zoo:w'], 'програш зі словом' => ['zoo::wrong'],
        'свято в першому завданні' => ['zoo:wf:wrong'], 'золота «справна»' => ['zoo:wng:pass'], '«справне» в машині' => ['wash:wn:pass'],
        'завдання після трьох помилок' => ['zoo:', 'zoo:', 'zoo:', 'zoo:w:wrong'], 'inter зарано' => ['home:w:inter'],
        'той самий спосіб поспіль у мішанці' => ['zoo:w:wrong', 'vet:w:wrong'], 'не рядок' => [['zoo']], 'не список' => ['x' => 'zoo:w:wrong'],
        'самі золоті' => array_fill(0, 12, 'zoo:wg:wrong'), 'самі свята' => array_merge(['zoo:w:wrong'], array_fill(0, 20, 'zoo:wf:wrong')),
        'надто довгий' => array_fill(0, 4001, 'zoo:w:wrong'), 'зайві символи' => ["zoo:w:wrong\n"],
    ] as $l => $log) {
        check(bvg_score($log) === null, 'відхилено: ' . $l);
    }

    echo "Зміна\n";
    $log = ['zoo:w:wrong', 'zoo:w:wrong', 'zoo:', 'zoo:', 'zoo:'];
    $t = bvg_shift_start($pdo, $a);
    $fast = bvg_shift_save($pdo, $a, $t, $log, true);
    check($fast['error'] === 'too_fast' && $fast['wait'] > 0 && $state($a)['xp'] === 0, '5 завдань за 0 с — не зараховано');
    $ago($t, 60);
    check(bvg_shift_save($pdo, $b, $t, $log, true)['error'] === 'not_found', 'чужа зміна — не знайдено');
    check(bvg_shift_save($pdo, $a, $t, array_slice($log, 0, 1), false)['score'] === 12 && $state($a)['xp'] === 12, 'проміжне збереження: 12 XP');
    check(bvg_shift_save($pdo, $a, $t, ['zoo:', 'zoo:w:wrong'], false)['error'] === 'conflict', 'переписаний початок журналу — відхилено');
    check(bvg_shift_save($pdo, $a, $t, $log, true)['score'] === 26, 'завершено: 26');
    $s = $state($a);
    check($s['xp'] === 26 && $s['best'] === 26 && $s['fix'] === ['zoo' => 2] && $s['words'] === ['wrong' => 1], 'XP, рекорд, наклейки, слова — без подвоєння проміжних');
    $again = bvg_shift_save($pdo, $a, $t, $log, true);
    check(($again['duplicate'] ?? false) && $state($a) === $s, 'повторне надсилання нічого не додає');
    check((bvg_shift_save($pdo, $a, $t, array_merge(array_slice($log, 0, 2), ['zoo:w:wrong']), true)['duplicate'] ?? false) && $state($a) === $s, 'завершену зміну не можна продовжити');
    $t2 = bvg_shift_start($pdo, $a);
    $ago($t2, 80 * 3600);
    check(bvg_shift_save($pdo, $a, $t2, $log, true)['error'] === 'expired', 'зміна, старша за 72 год, — відхилено');

    echo "Прогрес гостя\n";
    $g = ['gid' => bin2hex(random_bytes(16)), 'xp' => 200, 'best' => 120, 'fix' => ['zoo' => 5, 'pizza' => 3, 'hack' => 9], 'gold' => ['zoo' => 1], 'words' => ['func' => 1, '<b>' => 1],
        'seen' => ['hi' => 1], 'aud' => false, 'calm' => true];
    check((bvg_import($pdo, $a, $g)['xp'] ?? 0) === 200, 'додано 200 XP');
    $s = $state($a);
    check($s['xp'] === 226 && $s['best'] === 120 && $s['fix'] === ['zoo' => 7, 'pizza' => 3] && !isset($s['words']['<b>']) && $s['prefs']['calm'] === true, 'суми, рекорд, налаштування; зайві ключі відкинуто');
    check((bvg_import($pdo, $a, $g)['duplicate'] ?? false) && $state($a) === $s, 'удруге — без подвоєння');
    check((bvg_import($pdo, $b, $g)['duplicate'] ?? false) && $state($b)['xp'] === 0, 'в інший акаунт — теж ні');
    $bad = static fn(array $x): string => bvg_import($pdo, $b, $x + ['gid' => bin2hex(random_bytes(16))] + $g)['error'] ?? 'ok';
    check($bad(['xp' => 999999]) === 'impossible' && $bad(['xp' => -5]) === 'impossible' && $bad(['xp' => 10]) === 'impossible' && $bad(['best' => 201]) === 'impossible', 'неможливі суми — відхилено');
    check($bad(['xp' => '200']) === 'bad_request' && $bad(['fix' => 'x']) === 'bad_request' && $bad(['gid' => 'x']) === 'bad_request', 'неправильні типи — відхилено');
    $big = bvg_import($pdo, $b, ['gid' => bin2hex(random_bytes(16)), 'xp' => 90000, 'best' => 100, 'fix' => ['zoo' => 1000], 'gold' => []]);
    check(($big['xp'] ?? 0) === 20000, 'за весь час — не більше 20000 XP гостя');

    echo "Старі бали й рейтинг\n";
    $attempt = 2900000000 + $u % 1000000;
    $pdo->prepare("INSERT INTO bv_xp_log (user_id, attempt_id, mission_id, xp, stars, coins, source, created_at) VALUES (?, ?, 990101, 340, 3, 0, 'play', ?)")->execute([$a, $attempt, bv_now(-60)]);
    $s = $state($a);
    check($s['xp'] === 226 + 340 && $s['old']['xp'] === 340 && $s['old']['rank'][0] !== '' && preg_match('/[А-Яа-яіїє]/u', $s['old']['rank'][1]) === 0, 'старі 340 XP додано, старе звання — обома мовами: ' . implode(' / ', $s['old']['rank']));
    $tomorrow = (new DateTimeImmutable('tomorrow', bv_lb_tz()))->format('Y-m-d');
    $rows = bv_lb_compute($pdo, $tomorrow);
    foreach (['week', 'month', 'all'] as $p) {
        $mine = array_values(array_filter($rows[$p], static fn($r) => $r['user_id'] === $a));
        check(count($mine) === 1 && $mine[0]['score'] === 26 + 300, "$p: зміна (26) один раз + старі бали з денною межею (300)");
    }
    check(array_filter($rows['all'], static fn($r) => $r['user_id'] === $b) === [], 'перенесений прогрес гостя балів рейтингу не дає');
    $today = bv_lb_compute($pdo, bv_lb_today());
    check(array_filter($today['all'], static fn($r) => $r['user_id'] === $a) === [], 'сьогоднішня зміна — у завтрашньому знімку');

    echo "SQL\n";
    $sql = (string) preg_replace('/^\s*--.*$/m', '', (string) file_get_contents(__DIR__ . '/../database/bugville_places.sql'));
    check(preg_match('/\b(DROP|TRUNCATE|DELETE|USE|ALTER)\b/i', $sql) === 0 && substr_count($sql, 'CREATE TABLE IF NOT EXISTS') === 3, 'лише CREATE TABLE IF NOT EXISTS');
} finally {
    $cleanup();
}
echo "\n" . ($fails === 0 ? "PASS $total/$total" : "FAIL $fails з $total") . "\n";
exit($fails === 0 ? 0 : 1);
