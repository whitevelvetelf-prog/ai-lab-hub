<?php

declare(strict_types=1);

/**
 * Багвіль — «Апарати» (кампанія, вільна гра, марафон): УСІ налаштування, які може змінити власниця, — тут, в одному місці.
 *
 * Як змінити без правки коду: додати ключ у config/bugville.local.php (на хостингу) — наприклад
 *   'play_repeat_coef' => [100, 70, 50, 30],
 * Значення з config мають перевагу над типовими нижче (bvp_cfg()).
 */

require_once __DIR__ . '/bv-config.php';

const BVP_DEFAULTS = [
    // Поріг успіху спроби: знайдено ≥ N % поломок і хибних тривог не більше M. «Чиста» спроба (поломок 0) — лише умова M.
    'play_pass_min_found_pct' => 60,
    'play_pass_max_false' => 2,

    // Бали за повтор того самого рівня (кампанія) / того самого апарата й складності за день (вільна гра), у %:
    // 1-й прохід 100 %, 2-й 60 %, 3-й 40 %, далі — останнє значення (25 %), але ніколи 0.
    'play_repeat_coef' => [100, 60, 40, 25],

    // XP за ідеальну спробу за складністю (менший результат — пропорційно).
    'play_xp_base' => ['junior' => 20, 'middle' => 30, 'senior' => 40],
    // Бонуси (не зменшуються коефіцієнтом повтору): новий набір поломок, рекордний час, серія вдалих спроб поспіль.
    'play_bonus_new_variant' => 4,
    'play_bonus_record_time' => 3,
    'play_bonus_streak' => 3,          // за кожну вдалу спробу, якщо перед нею ≥ play_bonus_streak_from вдалих поспіль
    'play_bonus_streak_from' => 2,
    // Місії сюжету (історії міста): повтор пройденої місії теж дає XP з тими самими коефіцієнтами (false — вимкнути).
    'play_story_replay_xp' => true,
    // Монети гри — лише за ПЕРШЕ проходження рівня кампанії (щоб не «фармили» Майстерню).
    'play_coins_first_pass' => 5,

    // Очки всередині спроби: правильне «усе гаразд», знайдена поломка, правильно названий тип (Senior), штраф за хибну тривогу.
    'play_pts_ok' => 5,
    'play_pts_found' => 20,
    'play_pts_type' => 10,
    'play_pts_false' => 10,

    // Скільки поломок у спробі за складністю (обирається випадково зі списку) і шанс «чистої» спроби без поломок, %.
    'play_bugs_per_tier' => ['junior' => [1, 1, 2], 'middle' => [1, 2, 2, 3], 'senior' => [2, 2, 3]],
    'play_clean_pct' => ['junior' => 12, 'middle' => 12, 'senior' => 10],

    // Марафон: помилок до кінця серії; множник = 1 + 0,5 за кожні N правильних поспіль (не більше max); XP = очки / divisor (≤ cap).
    'play_marathon_lives' => 3,
    'play_marathon_mult_every' => 5,
    'play_marathon_mult_max' => 3.0,
    'play_marathon_xp_divisor' => 4,
    'play_marathon_xp_cap' => 60,
    'play_marathon_max_steps' => 300,

    // Захист від накрутки: мінімум між показом кроку і відповіддю (мс), мінімальна тривалість рейтингової спроби (с),
    // ліміти стартів і рейтингових спроб. Спроби, коротші за мінімум або понад ліміт, зберігаються, але без балів.
    'play_min_step_ms' => 1200,
    'play_min_run_seconds' => 10,
    'play_starts_per_min' => 12,
    'play_rated_per_hour' => 60,
    'play_answers_per_min' => 90,
    'play_run_ttl_minutes' => 120,
    // Скільки годин зберігати незараховані гостьові спроби (прибирає cron bugville-daily разом з іншими гостьовими).
    'play_guest_keep_hours' => 72,
];

/** Значення налаштування «Апаратів»: config/bugville*.php (ключ play_*) або типове. */
function bvp_cfg(string $key): mixed
{
    $v = bv_cfg($key);

    return $v ?? (BVP_DEFAULTS[$key] ?? null);
}

function bvp_cfg_int(string $key): int
{
    return (int) bvp_cfg($key);
}

/** Коефіцієнт (%) для N-го проходу (1 — перший). Ніколи не 0. */
function bvp_repeat_coef(int $passNo): int
{
    $list = array_values(array_map('intval', (array) bvp_cfg('play_repeat_coef')));
    if ($list === []) {
        $list = BVP_DEFAULTS['play_repeat_coef'];
    }
    $v = $list[max(0, min(count($list) - 1, $passNo - 1))];

    return max(1, min(100, $v));
}
