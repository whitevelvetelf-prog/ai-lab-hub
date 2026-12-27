<?php

declare(strict_types=1);

/**
 * AI LAB HUB — іспит Junior нової гри (app/bugville/bv-places-exam.php): перевірка результату, повтори, прогрес гостя,
 * рейтинг без балів іспиту, API і сторінка грамоти.  php tests/bugville-junior-tests.php [http://ai-lab-hub.test]
 * 1500 справжніх проходжень exam.js виконує node (tests/bugville-junior-sim.js). Тестові гравці видаляються наприкінці.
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
$sim = static fn(string $args): mixed => json_decode((string) shell_exec('node ' . escapeshellarg(__DIR__ . '/bugville-junior-sim.js') . ' ' . $args), true);
$u = random_int(1000, 9999);
$users = [];
$state = static fn(int $id): array => json_decode((string) json_encode(bvx_state($pdo, $id)), true);
$key = static fn(): string => bin2hex(random_bytes(16));
$ten = array_fill_keys(BVX_TASKS, 10);
$res = static fn(array $over = [], array $pts = []): array => $over + ['level' => 'junior', 'total' => 100, 'points' => $pts + $ten, 'passed' => true];

try {
    foreach ([0, 1] as $i) {
        $pdo->prepare("INSERT INTO users (name, email, password_hash, role) VALUES ('Test Real Name', ?, 'x', 'user')")->execute(["bvx$u-$i@example.test"]);
        $users[] = $id = (int) $pdo->lastInsertId();
        bv_confirm_age($pdo, $id);
    }
    [$a, $b] = $users;

    echo "Збіг із exam.js\n";
    $ids = $sim('1 ids');
    sort($ids);
    $mine = BVX_TASKS;
    sort($mine);
    check($ids === $mine, 'ті самі десять завдань');
    $run = $sim('1500');
    $rs = $run['results'] ?? [];
    $rejected = array_filter($rs, static fn($r) => bvx_check($r) === null);
    $pass = count(array_filter($rs, static fn($r) => $r['passed']));
    check(count($rs) === 1500 && $rejected === [], '1500 проходжень: сервер прийняв усі' . ($rejected ? ' — відхилено ' . count($rejected) . ' ' . json_encode(reset($rejected)) : ''));
    check($pass > 50 && $pass < 1450, "серед них і складені, і ні ($pass складено)");

    echo "Неможливі результати\n";
    foreach ([
        'інший рівень' => $res(['level' => 'middle']), 'total рядком' => $res(['total' => '100']), 'total дробовий' => $res(['total' => 99.5]),
        'total понад 100' => $res(['total' => 101]), 'сума не та' => $res(['total' => 90]), 'passed не bool' => $res(['passed' => 1]),
        'бал понад 10' => $res([], ['sql' => 11]), 'бал від\'ємний' => $res([], ['sql' => -1]), 'бал рядком' => $res([], ['sql' => '10']),
        'бал із сотими' => $res([], ['sql' => 9.99]), 'зайве завдання' => $res([], ['hack' => 0]),
        'бракує завдання' => ['points' => array_slice($ten, 0, 9, true), 'total' => 90] + $res(), 'points списком' => ['points' => array_fill(0, 10, 10)] + $res(),
        'passed при 74' => $res(['total' => 74], ['sql' => 0, 'net' => 0, 'sev' => 4]), 'passed із формою 5,9' => $res(['total' => 96], ['form' => 5.9]),
        'passed зі звітом 5,5' => $res(['total' => 96], ['report' => 5.5]), 'не складено, хоча умову виконано' => $res(['passed' => false]),
    ] as $l => $r) {
        check(bvx_check($r) === null, 'відхилено: ' . $l);
    }
    check(bvx_check($res(['total' => 75], ['sql' => 0, 'net' => 0, 'sev' => 5]))['passed'] === true, 'рівно 75 — складено');
    check(bvx_check($res(['total' => 92], ['form' => 6, 'report' => 6]))['passed'] === true, 'форма 6 і звіт 6 — складено');
    check(bvx_save_result($pdo, $a, 'x', $res())['error'] === 'bad_result' && $state($a)['tries'] === 0, 'без ключа — не збережено');

    echo "Збереження\n";
    $k = $key();
    bvx_save_result($pdo, $a, $k, $res(['total' => 70, 'passed' => false], ['sql' => 0, 'net' => 0, 'sev' => 0]));
    check($state($a) === ['train' => [], 'best' => 70, 'tries' => 1, 'passed' => 0], 'нескладений: best 70, спроб 1');
    check(bvx_save_result($pdo, $a, $k, $res(['total' => 70, 'passed' => false], ['sql' => 0, 'net' => 0, 'sev' => 0]))['duplicate'] === true && $state($a)['tries'] === 1, 'повторне надсилання спроби не додає');
    bvx_save_result($pdo, $a, $key(), $res(['total' => 96], ['sql' => 6]));
    $s = $state($a);
    check($s['best'] === 96 && $s['tries'] === 2 && abs($s['passed'] / 1000 - time()) < 5, 'складено: best 96, дата — зараз');
    $pdo->prepare('UPDATE bv_place_exam SET passed_at = ? WHERE user_id = ?')->execute(['2026-12-27 10:00:00', $a]);
    bvx_save_result($pdo, $a, $key(), $res(['total' => 80], ['sql' => 0, 'net' => 0]));
    $s = $state($a);
    check($s['best'] === 96 && $s['tries'] === 3 && $s['passed'] === 1000 * gmmktime(10, 0, 0, 12, 27, 2026), 'гірший результат: best і перша дата лишилися');
    bvx_save_train($pdo, $a, ['form' => 1, 'sql' => true, 'hack' => 1, 'net' => 0]);
    check($state($a)['train'] === ['form' => 1, 'sql' => 1], 'тренування: лише відомі й пройдені');
    check($state($b)['tries'] === 0, 'інший гравець не змінився');

    echo "Прогрес гостя\n";
    $g = ['train' => ['form' => 1, 'net' => 1], 'best' => 88, 'tries' => 9, 'passed' => 1000 * gmmktime(8, 0, 0, 12, 27, 2026) + 123];
    $want = ['train' => ['form' => 1, 'net' => 1, 'sql' => 1], 'best' => 96, 'tries' => 9, 'passed' => 1000 * gmmktime(8, 0, 0, 12, 27, 2026)];
    bvx_merge($pdo, $a, $g);
    $s = $state($a);
    ksort($s['train']);
    check($s === $want, 'тренування разом, best найбільший, tries більше, passed найраніша');
    bvx_merge($pdo, $a, $g);
    $s = $state($a);
    ksort($s['train']);
    check($s === $want, 'удруге — без змін');
    bvx_merge($pdo, $a, ['best' => 80, 'tries' => 1, 'passed' => 1000 * gmmktime(9, 0, 0, 12, 27, 2026)]);
    check($state($a)['passed'] === $want['passed'] && $state($a)['tries'] === 9, 'пізніша дата й менше спроб нічого не змінюють');
    bvx_merge($pdo, $b, ['best' => 80, 'tries' => 1, 'passed' => 1000 * (time() + 9000000)]);
    check(abs($state($b)['passed'] / 1000 - time()) < 5, 'дата з майбутнього — береться поточна');
    foreach (['best 101' => ['best' => 101, 'tries' => 1], 'складено з 50' => ['best' => 50, 'tries' => 1, 'passed' => 1], 'best без спроб' => ['best' => 50], 'рядки' => ['best' => '80', 'tries' => 1], 'tries < 0' => ['tries' => -1]] as $l => $bad) {
        check(bvx_merge($pdo, $a, $bad)['ok'] === false, 'відхилено: ' . $l);
    }

    echo "Рейтинг, видалення, SQL\n";
    check(bvg_state($pdo, $a)['xp'] === 0 && array_filter(bv_lb_compute($pdo, (new DateTimeImmutable('tomorrow', bv_lb_tz()))->format('Y-m-d'))['all'], static fn($r) => $r['user_id'] === $a) === [], 'іспит не дає ні XP, ні балів рейтингу');
    $del = bv_delete_player_data($pdo, $b);
    check($del['bv_place_exam'] === 1 && $state($b)['tries'] === 0, 'дані іспиту видаляються разом із даними гравця');
    $sql = (string) preg_replace('/^\s*--.*$/m', '', (string) file_get_contents(__DIR__ . '/../database/bugville_exam.sql'));
    check(preg_match('/\b(DROP|TRUNCATE|DELETE|USE|ALTER)\b/i', $sql) === 0 && substr_count($sql, 'CREATE TABLE IF NOT EXISTS') === 2, 'SQL: лише CREATE TABLE IF NOT EXISTS');

    if (isset($argv[1])) {
        echo "Сторінки\n";
        $get = static function (string $p) use ($argv): array {
            $body = (string) file_get_contents($argv[1] . '/' . $p, false, stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 20]]));
            return [(int) substr($http_response_header[0], 9, 3), $body];
        };
        [$c, $h] = $get('bugville.php?lang=en');
        preg_match_all('~<script src="[^"]*/(\w+)\.js\?v=\d+"~', $h, $m);
        check($c === 200 && $m[1] === ['places', 'texts', 'audio', 'scenes', 'exam', 'cloud', 'game'], 'порядок скриптів, усі з ?v=');
        check(preg_match('~bugville-places-exam\.css\?v=\d+~', $h) === 1 && !str_contains($h, 'bugville-exam.php'), 'exam.css підключено, старих іспитів у новій грі немає');
        check($get('bugville-junior.php')[0] === 404, 'грамота гостю — 404');
        check(str_contains($get('bugville-classic.php')[1], 'bugville-exam.php') || str_contains($get('bugville-classic.php')[1], 'спит'), 'іспити старої гри — у старій версії');
    }
} finally {
    foreach ($users as $id) {
        bv_delete_player_data($pdo, $id);
        $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
    }
}
echo "\n" . ($fails === 0 ? "PASS $total/$total" : "FAIL $fails з $total") . "\n";
exit($fails === 0 ? 0 : 1);
