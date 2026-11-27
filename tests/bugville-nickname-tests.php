<?php

declare(strict_types=1);

/**
 * AI LAB HUB — тести ігрового псевдоніма «Багвіля» (app/bugville/bv-nickname.php, міграція № 42).
 * php tests/bugville-nickname-tests.php
 *
 * Перевіряє: допустимі й недопустимі псевдоніми (довжина, символи, хоча б одна літера, пошта/телефон/посилання,
 * лайка, образи й мова ненависті укр./англ./рос., обходи — цифри замість літер, розділювачі, повтори, латиниця, схожа
 * на кирилицю, службові назви); слова, що лише схожі на заборонені, проходять; «Імʼя Прізвище» — попередження й
 * збереження лише з підтвердженням; нормалізація (регістр, O/0, l/1/І, кирилиця ↔ латиниця) і унікальність (також на
 * рівні UNIQUE-індексу); ліміт зміни раз на 30 днів (інше написання того самого — без ліміту; після скидання адміном —
 * вільно); не гравець і заблокований — відмова; повідомлення не називають заборонене слово.
 * Тестові акаунти й рядки видаляються. Лише CLI.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../app/bugville/bv-player.php';
require_once __DIR__ . '/../app/bugville/bv-nickname.php';
require_once __DIR__ . '/../app/bugville/bv-leaderboard.php';

$fails = 0;
$total = 0;
function check(bool $cond, string $label): void
{
    global $fails, $total;
    $total++;
    echo ($cond ? '  OK   ' : '  FAIL ') . $label . "\n";
    if (!$cond) {
        $fails++;
    }
}

try {
    $pdo->query('SELECT nickname_norm FROM bv_players LIMIT 0');
} catch (Throwable) {
    fwrite(STDERR, "apply database/migration-2026-11-27-bugville-leaderboard.sql first\n");
    exit(2);
}

echo "Перевірка без БД\n";
$ok = ['Котик_2010', 'Super-Cat', 'Сосиска', 'Чайка', 'Badminton', 'Class', 'Bob', 'Ghost', 'Шуруп', 'Зоряна сова', 'Ліс 77', 'Hey there',
    'Тестувальник', 'Ґудзик', 'Їжачок-3', 'Єнот', ' Кіт '];
foreach ($ok as $n) {
    $r = bv_nick_check($n);
    check($r['ok'], "дозволено: «{$n}»");
}
check(bv_nick_check(' Кіт ')['nickname'] === 'Кіт', 'пробіли по краях прибрано');
check(bv_nick_check('Ліс    77')['nickname'] === 'Ліс 77', 'кілька пробілів підряд → один');

$bad = [
    'ab' => 'length', 'abcdefghijklmnopqrstu' => 'length', 'ы-ы-ы' => 'chars', 'Ёжик' => 'chars', 'кіт.' => 'chars', '<script>' => 'chars',
    'a@b' => 'chars', 'кіт!' => 'chars', '1234' => 'letters', '__-' => 'letters',
    'Ivan0671234' => 'contact', '0 6 7 1 2 3 4 a' => 'contact', 'gmail boy' => 'contact', 'http site' => 'contact', 'tiktok_star' => 'contact',
    'telegram kit' => 'contact', 'Instagram_x' => 'contact',
    'fuck' => 'blocked', 'FuCk' => 'blocked', 'f_u_c_k' => 'blocked', 'fuuuuck' => 'blocked', 'phuck' => 'blocked', 'shit happens' => 'blocked',
    'сука' => 'blocked', 'CYKA' => 'blocked', 'c y k a' => 'blocked', 'хуй' => 'blocked', 'xyй' => 'blocked', 'х_у_й' => 'blocked', 'huy' => 'blocked',
    'п1зда' => 'blocked', 'pizda' => 'blocked', 'бляд' => 'blocked', 'blyat' => 'blocked', 'бл9дь' => 'blocked', 'єбать' => 'blocked',
    'мудак' => 'blocked', 'mudak' => 'blocked', 'гандон' => 'blocked', 'gand0n' => 'blocked', 'підор' => 'blocked', 'p1dor' => 'blocked',
    'шлюха' => 'blocked', 'залупа' => 'blocked', 'дебіл' => 'blocked', 'ублюдок' => 'blocked',
    'кацап' => 'blocked', 'москаль' => 'blocked', 'нігер' => 'blocked', 'Hitler' => 'blocked', 'nazi boy' => 'blocked', '1488' => 'letters', '1488gang' => 'blocked',
    'KKK' => 'blocked', 'b1tch' => 'blocked', 'a55hole' => 'blocked', 'n1gger' => 'blocked', 'pornstar' => 'blocked', 'faggot' => 'blocked',
    'sex' => 'blocked', 'Big Ass' => 'blocked', 'dick' => 'blocked', 'idiot' => 'blocked',
    'admin' => 'blocked', 'Admin 7' => 'blocked', 'адмін' => 'blocked', 'Moderator' => 'blocked', 'Гайка' => 'blocked', 'Bugville' => 'blocked',
];
foreach ($bad as $n => $err) {
    $r = bv_nick_check((string) $n);
    check(!$r['ok'] && ($r['error'] ?? '') === $err, "не дозволено ($err): «{$n}»" . (!$r['ok'] && ($r['error'] ?? '') !== $err ? ' — отримано ' . ($r['error'] ?? 'ok') : ''));
}

$w = bv_nick_check('Олена Петренко');
check($w['ok'] && ($w['warning'] ?? '') === 'real_name', '«Олена Петренко» — попередження про справжнє імʼя');
check(!isset(bv_nick_check('Зоряна сова')['warning']), '«Зоряна сова» (друге слово з малої) — без попередження');
foreach (['blocked', 'contact'] as $code) {
    $m = bv_nick_message($code);
    check(!preg_match('/забор|лайк|нецензур|fuck|сука/ui', $m), "повідомлення «{$code}» не називає заборонене слово");
}

echo "Нормалізація\n";
check(bv_nick_norm('CatO') === bv_nick_norm('cat0'), 'O / 0 і регістр — однаково');
check(bv_nick_norm('Lili') === bv_nick_norm('1ili') && bv_nick_norm('Іlia') === bv_nick_norm('lila'), 'l / 1 / І — однаково');
check(bv_nick_norm('Кот') === bv_nick_norm('KoT'), 'кирилиця, схожа на латиницю (К, о, т), — однаково');
check(bv_nick_norm('Super Cat') === bv_nick_norm('super_cat') && bv_nick_norm('super-cat') === bv_nick_norm('SUPERCAT'), 'без пробілів, «_» і «-»');
check(bv_nick_norm('Кіт') !== bv_nick_norm('Кит'), 'різні слова — різні');

echo "Збереження в БД\n";
$users = [];
$mk = static function (bool $age = true) use ($pdo, &$users): int {
    $pdo->prepare("INSERT INTO users (name, email, password_hash, role, created_at) VALUES ('Nick Test', :e, 'x', 'user', NOW())")
        ->execute([':e' => 'bv-nick-' . bin2hex(random_bytes(5)) . '@example.test']);
    $users[] = $id = (int) $pdo->lastInsertId();
    if ($age) {
        bv_confirm_age($pdo, $id);
    }

    return $id;
};
$suffix = substr(bin2hex(random_bytes(3)), 0, 5);   // різні запуски не заважають один одному
try {
    $a = $mk();
    $b = $mk();
    $c = $mk(false);
    $nickA = 'Сова' . $suffix;
    $r = bv_nick_set($pdo, $a, $nickA, false, true);
    check($r['ok'] && $r['nickname'] === $nickA, 'перший вибір псевдоніма');
    $st = bv_nick_state($pdo, $a);
    check($st['nickname'] === $nickA && $st['visible'] === true && $st['next_change_at'] !== null, 'збережено; видимість увімкнено; наступна зміна — через 30 днів');
    $r = bv_nick_set($pdo, $b, mb_strtoupper(str_replace('о', '0', $nickA)), false, true);
    check(!$r['ok'] && $r['error'] === 'taken', 'схожий псевдонім (регістр, 0 замість о) — зайнятий');
    $r = bv_nick_set($pdo, $a, 'Інша' . $suffix);
    check(!$r['ok'] && $r['error'] === 'too_soon' && str_contains($r['message'], '30 днів'), 'зміна раніше ніж за 30 днів — відмова з датою');
    $r = bv_nick_set($pdo, $a, mb_strtoupper($nickA));
    check($r['ok'] && bv_nick_state($pdo, $a)['nickname'] === mb_strtoupper($nickA), 'інше написання того самого — дозволено без ліміту');
    $pdo->prepare('UPDATE bv_players SET nickname_changed_at = :t WHERE user_id = :u')->execute([':t' => bv_now(-31 * 86400), ':u' => $a]);
    $r = bv_nick_set($pdo, $a, 'Інша' . $suffix);
    check($r['ok'], 'через 31 день — зміна дозволена');
    $r = bv_nick_set($pdo, $b, 'Олена Петренко');
    check(!$r['ok'] && $r['error'] === 'confirm' && bv_nick_state($pdo, $b)['nickname'] === null, '«Імʼя Прізвище» без підтвердження не зберігається');
    $r = bv_nick_set($pdo, $b, 'Мирон Лис' . $suffix[0], true, true);
    check($r['ok'], '«Імʼя Прізвище» з підтвердженням — збережено');
    $r = bv_nick_set($pdo, $c, 'Вовчик' . $suffix);
    check(!$r['ok'] && $r['error'] === 'not_player', 'без підтвердження віку (не гравець) — відмова');
    $r = bv_nick_set($pdo, $a, 'сука');
    check(!$r['ok'] && $r['error'] === 'blocked', 'заборонене слово не зберігається');

    // Обхід через пряму вставку: UNIQUE-індекс не дає двом гравцям однаковий nickname_norm.
    $dup = false;
    try {
        $pdo->prepare('UPDATE bv_players SET nickname = :n, nickname_norm = :nn WHERE user_id = :u')
            ->execute([':n' => 'x', ':nn' => bv_nick_norm('Інша' . $suffix), ':u' => $b]);
    } catch (PDOException $e) {
        $dup = (string) $e->getCode() === '23000';
    }
    check($dup, 'UNIQUE-індекс: два гравці з однаковим nickname_norm неможливі');

    // Адмін скидає псевдонім: шаблон «Гравець№…», ліміт знято.
    $admin = $mk();
    $res = bv_lb_admin_action($pdo, $admin, 'nick_reset', $a);
    $st = bv_nick_state($pdo, $a);
    check($res['ok'] && preg_match('/^Гравець№\d{5,6}$/u', (string) $st['nickname']) === 1 && $st['next_change_at'] === null,
        'скидання адміном: «Гравець№…», зміна знову вільна');
    $log = $pdo->prepare("SELECT COUNT(*) FROM bv_admin_log WHERE target_user_id = :u AND action = 'nick_reset' AND admin_id = :a");
    $log->execute([':u' => $a, ':a' => $admin]);
    check((int) $log->fetchColumn() === 1, 'дію записано в bv_admin_log');
    $r = bv_nick_set($pdo, $a, 'Нова' . $suffix);
    check($r['ok'], 'після скидання гравець одразу обирає новий псевдонім');
    bv_lb_admin_action($pdo, $admin, 'block', $a);
    $r = bv_nick_set($pdo, $a, 'Ще' . $suffix);
    check(!$r['ok'] && $r['error'] === 'locked', 'заблокований адміном не змінює псевдонім');

    check(bv_nick_set_visible($pdo, $b, false) && bv_nick_state($pdo, $b)['visible'] === false, '«Показувати мене в рейтингу» — вимкнено');
    check(!bv_nick_set_visible($pdo, $c, false), 'не гравцю перемикач недоступний');
} finally {
    foreach ($users as $u) {
        bv_delete_player_data($pdo, $u);
        $pdo->prepare('DELETE FROM bv_admin_log WHERE target_user_id = :u OR admin_id = :u2')->execute([':u' => $u, ':u2' => $u]);
        $pdo->prepare('DELETE FROM users WHERE id = :u')->execute([':u' => $u]);
    }
}
$left = 0;
foreach ($users as $u) {
    $st = $pdo->prepare('SELECT (SELECT COUNT(*) FROM users WHERE id = :u) + (SELECT COUNT(*) FROM bv_players WHERE user_id = :u2)');
    $st->execute([':u' => $u, ':u2' => $u]);
    $left += (int) $st->fetchColumn();
}
check($left === 0, 'тестові акаунти й рядки видалено');

echo "\n" . ($total - $fails) . "/$total\n";
exit($fails === 0 ? 0 : 1);
