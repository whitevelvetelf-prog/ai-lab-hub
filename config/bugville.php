<?php

/**
 * AI LAB HUB — налаштування гри «Багвіль» (app/bugville/). Файл у git, секретів немає.
 * Сіль для хешу IP — лише в config/bugville.local.php (не в git): ['bugville_ip_salt' => '<64 hex>'].
 * Без солі гра IP не записує (ip_hash = NULL) і ліміт перевірок на IP вимкнено.
 */

return [
    // Акаунт гри (збереження прогресу, іспити, грамоти) — лише від цього віку; підтвердження — чекбокс / разово в грі.
    'bugville_min_age_for_account' => 16,
    // Перевірок відповіді за хвилину: на гравця або сесію гостя, і на IP (значно більше — клас школи за одним IP).
    'bugville_checks_per_min_player' => 30,
    'bugville_checks_per_min_ip' => 600,
    // Зарахування гостьових спроб після входу: не більше за один вхід і на акаунт за добу.
    'bugville_credit_max_per_login' => 20,
    'bugville_credit_max_per_day' => 50,
    // Запусків місій за хвилину (кожен запуск створює спробу): на гравця / сесію і на IP.
    'bugville_starts_per_min_player' => 60,
    'bugville_starts_per_min_ip' => 1200,
    // Нагороди (docs/bugville/MAIN_TASK.md, розділ 6). Зірки: 3 — з першої спроби без підказки, 2 — з підказкою або з
    // другої спроби, 1 — пізніше. XP місії = base + per_extra_star × (зірки − 1). Монети — лише акаунтам.
    'bugville_xp_mission_base' => 10,
    'bugville_xp_per_extra_star' => 5,
    'bugville_coins_mission' => 5,
    'bugville_coins_three_stars_bonus' => 5,
    // Повтор місії: нагорода лише за покращення найкращого результату (різниця), щоб повтори не стали «фермою балів».
    'bugville_reward_improvement_only' => true,
    // Іспит рівня (крок «Іспити»): прохідний бал, %; повтор не раніше ніж через N хвилин; нагорода.
    'bugville_exam_tasks' => 5,   // завдань в іспиті; пул за вагою — не менше 3 × цього числа
    'bugville_exam_pass_percent' => 70,
    'bugville_exam_retry_minutes' => 60,
    'bugville_exam_xp' => 50,
    'bugville_exam_coins' => 30,
    // Підсумковий іспит Junior (9010, Глава 3): відкривається після всіх 9 іспитів рівнів; завдання порівну з кожної глави.
    'bugville_final_exam' => ['tasks' => 15, 'pass_percent' => 80, 'retry_minutes' => 1440, 'xp' => 150, 'coins' => 100],
    // Підсумковий іспит Middle (9120, Глава 5): відкривається після 6 іспитів рівнів 10–15; по 8 завдань з Глав 4 і 5.
    'bugville_final_exam_middle' => ['tasks' => 16, 'pass_percent' => 80, 'retry_minutes' => 1440, 'xp' => 200, 'coins' => 150],
    // Сторінки гри (bugville*.php) для всіх; false — лише для admin (на хостингу, доки місії не наповнені кроком «Контент»).
    'bugville_public' => false,
    // Демо-місія 900001 (зразковий генератор) для локальної перевірки API; на хостингу — false.    'bugville_demo' => false,
    // Строк дії токена спроби (хв) і скільки годин зберігати незараховані спроби гостей (не менше 24).
    'bugville_attempt_ttl_minutes' => 120,
    'bugville_guest_attempt_keep_hours' => 24,
    // Інтерактивні сцени Розділу 1 (app/bugville/bv-scenes.php). Скільки поломок треба знайти, щоб здати місію
    // (не більше, ніж є у варіанті): за id місії або 'default'. 1.5 «Остання монета» — 3 з 5, як у прототипі.
    'bugville_scene_min_found' => ['default' => 1, 105 => 3, 804 => 2, 904 => 2, 1405 => 2],
    // «Вільний пошук» (8.4): скільки покупок на касі за спробу.
    'bugville_run_explore_buys' => 15,
    // Дій у сцені за спробу (журнал) і довжина одного вводу, символів.
    'bugville_scene_max_actions' => 50,
    'bugville_scene_max_input' => 30,
    // «Бібліотека»: клітинок за одну перевірку і скільки хибних позначок дозволено за спробу (далі — нова таблиця),
    // щоб поломку не можна було знайти, позначивши всю таблицю.
    'bugville_table_max_marks' => 3,
    'bugville_table_max_wrong' => 6,
    // Дій у сцені за хвилину (кожне «Купити» — запит до сервера): на гравця / сесію і на IP.
    'bugville_acts_per_min_player' => 120,
    'bugville_acts_per_min_ip' => 2400,
    // «Поломка дня» (app/bugville/bv-daily.php): одна коротка сцена на день, однакова для всіх. День — за цим поясом.
    'bugville_daily_timezone' => 'Europe/Kyiv',
    // Сіль вибору місії дня — лише в config/bugville.local.php (не в git). Порожня — похідна від bugville_ip_salt.
    'bugville_daily_salt' => '',
    // Типи сцен, з яких обирається місія дня (лише прийняті етапи).
    'bugville_daily_types' => ['input_machine', 'form_scene', 'table_scene'],
    // Коротка версія: поломок у варіанті і скільки треба знайти, щоб здати.
    'bugville_daily_bugs' => 3,
    'bugville_daily_min_found' => 2,
    // Нагорода за перший успішний прохід дня (лише акаунт 16+); повторний прохід того ж дня — без нагороди.
    'bugville_daily_xp' => 15,
    'bugville_daily_coins' => 2,
    // Мʼяка серія днів: скільки пропущених днів на ISO-тиждень не обривають серію (0 — без вихідних, максимум 1).
    'bugville_streak_rest_per_week' => 1,
    // ---------- Рейтинг гравців (app/bugville/bv-leaderboard.php, міграція № 42) ----------
    // Скільки рядків показувати (топ) і скільки днів зберігати щоденні знімки (для «зміни місця»).
    'bugville_lb_top' => 50,
    'bugville_lb_keep_days' => 14,
    // Межа XP за одну добу (Europe/Kyiv), що йде в бали рейтингу: усе понад неї того дня не рахується (захист від накрутки).
    // Уся Глава 1 разом з іспитами й «Поломкою дня» дає ~465 XP, тож новачок, що пройшов усе за день, отримає 300.
    'bugville_daily_xp_cap' => 300,
    // Секретний токен запуску cron/bugville_leaderboard.php (--token=…). Лише в config/bugville.local.php, не в git.
    // Порожній — скрипт відмовляється працювати.
    'bugville_cron_token' => '',
    // Псевдонім: змінювати не частіше ніж раз на N днів.
    'bugville_nickname_change_days' => 30,
    // Перегляди сторінки рейтингу з одного IP за хвилину (далі — 429; знімок і так кешується).
    'bugville_lb_views_per_min_ip' => 120,
    // Скарг на псевдоніми від одного акаунта за добу.
    'bugville_lb_reports_per_day' => 10,
    // Підозріла активність (позначка «до розгляду адміном», такі гравці не потрапляють у рейтинг):
    //   надто швидкі проходи — місія здана швидше ніж за N секунд, і таких проходів не менше M за 14 днів;
    'bugville_flag_fast_seconds' => 4,
    'bugville_flag_fast_count' => 5,
    //   багато акаунтів з одного IP за 7 днів (у школі один IP на клас — тому поріг високий);
    'bugville_flag_accounts_per_ip' => 12,
    //   однакова послідовність перших N зданих місій (місія + зірки + тривалість, округлена до 2 с) щонайменше в K
    //   акаунтів з одного IP. Лише місія + зірки не годиться: місії йдуть по черзі, і чесний клас часто має однакові.
    'bugville_flag_same_seq_len' => 6,
    'bugville_flag_same_seq_accounts' => 3,
    // Мова за замовчуванням (поки лише uk).
    'bugville_default_lang' => 'uk',
    'bugville_ip_salt' => '',
];
