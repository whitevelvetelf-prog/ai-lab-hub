<?php

declare(strict_types=1);

/**
 * Багвіль — рушій «Апаратів» (чисті функції, без БД): бібліотека апаратів, генерація спроби від seed, оцінка відповіді.
 *
 * Новий апарат = новий файл app/bugville/machines/<id>.php, який повертає масив (див. machines/coffee.php):
 *   id, order, tiers (на яких складностях є), title/teaser {uk,en}, elements {ключ: {uk,en}} — що видно на апараті,
 *   build(BvRng $rng, string $tier, string $lang): ['intro', 'spec' => [правила], 'steps' => [['id', 'action', 'els', 'art', 'ok'], …]]
 *   bugs: {тип: ['kind' => вид поломки (BVP_KINDS), 'steps' => [id кроків], 'tiers' => null|[…],
 *          'apply' => fn(BvRng, array $sc, int $i, string $lang): ?['el', 'set' => [ел => значення], 'art'?, 'why', 'exp', 'act']]}
 * Рушій нічого не знає про конкретні апарати: підхоплює всі файли з теки (bvp_machines()).
 *
 * Детермінованість: той самий (апарат, складність, seed) дає ту саму спробу будь-якою мовою — build() і apply()
 * мають брати з $rng однаково для uk і en (спершу вибір, потім текст). Тому перемикання мови посеред спроби не міняє поломок.
 */

require_once __DIR__ . '/bv-play-config.php';
require_once __DIR__ . '/bv-play-text.php';

const BVP_TIERS = ['junior', 'middle', 'senior'];
const BVP_MODES = ['campaign', 'free', 'marathon'];

/**
 * Види поломок (для вибору типу на Senior і для пояснень): ключ → [uk, en, термін].
 * Термін — ключ глосарію BVP_TERMS (bv-play-text.php).
 */
const BVP_KINDS = [
    'calc'        => ['Неправильний розрахунок', 'Wrong calculation', 'calc'],
    'stale'       => ['Значення не оновилося', 'Value not updated', 'stale'],
    'typo'        => ['Помилка в тексті', 'Typo in the text', 'typo'],
    'l10n'        => ['Помилка перекладу', 'Translation error', 'l10n'],
    'rounding'    => ['Невірне округлення', 'Wrong rounding', 'rounding'],
    'freeze'      => ['Зависання', 'Freeze', 'freeze'],
    'order'       => ['Неправильний порядок станів', 'Wrong order of states', 'state'],
    'no_response' => ['Кнопка не реагує', 'Button does not respond', 'no_response'],
    'mismatch'    => ['Не те, що обрали', 'Not what was chosen', 'mismatch'],
    'limit'       => ['Не спрацювало обмеження', 'Limit not enforced', 'boundary'],
    'security'    => ['Відкрито секретні дані', 'Secret data exposed', 'security'],
    'validation'  => ['Неправильна перевірка поля', 'Wrong field validation', 'validation'],
];

/** Усі апарати з теки machines/, за порядком. @return array<string, array> */
function bvp_machines(): array
{
    static $all = null;
    if ($all !== null) {
        return $all;
    }
    $all = [];
    foreach (glob(__DIR__ . '/machines/*.php') ?: [] as $file) {
        $m = require $file;
        if (is_array($m) && isset($m['id'], $m['build'], $m['bugs'], $m['elements']) && is_callable($m['build'])) {
            $all[(string) $m['id']] = $m + ['order' => 100, 'tiers' => BVP_TIERS];
        }
    }
    uasort($all, static fn(array $a, array $b) => [$a['order'], $a['id']] <=> [$b['order'], $b['id']]);

    return $all;
}

function bvp_machine(string $id): ?array
{
    return bvp_machines()[$id] ?? null;
}

/** Апарати для складності. @return list<string> */
function bvp_machines_for(string $tier): array
{
    return array_values(array_keys(array_filter(bvp_machines(), static fn(array $m) => in_array($tier, (array) $m['tiers'], true))));
}

/**
 * Карта кампанії: 18 рівнів, по 6 на складність. Рівень = апарат + складність. Невідомий апарат (файл прибрали) — рівень
 * пропускається, нумерація лишається стабільною (id рівня = номер у цьому списку).
 */
const BVP_CAMPAIGN = [
    1 => ['coffee', 'junior'], 2 => ['snack', 'junior'], 3 => ['checkout', 'junior'],
    4 => ['parking', 'junior'], 5 => ['elevator', 'junior'], 6 => ['terminal', 'junior'],
    7 => ['atm', 'middle'], 8 => ['webform', 'middle'], 9 => ['checkout', 'middle'],
    10 => ['terminal', 'middle'], 11 => ['parking', 'middle'], 12 => ['coffee', 'middle'],
    13 => ['webform', 'senior'], 14 => ['atm', 'senior'], 15 => ['elevator', 'senior'],
    16 => ['snack', 'senior'], 17 => ['checkout', 'senior'], 18 => ['terminal', 'senior'],
];

/** Рівні кампанії, які можна грати. @return array<int, array{machine:string, tier:string}> */
function bvp_campaign(): array
{
    $out = [];
    foreach (BVP_CAMPAIGN as $id => [$m, $tier]) {
        if (bvp_machine($m) !== null) {
            $out[$id] = ['machine' => $m, 'tier' => $tier];
        }
    }

    return $out;
}

/** Перший рівень складності в кампанії (з нього відкривається ця складність у вільній грі). */
function bvp_tier_first_level(string $tier): ?int
{
    foreach (bvp_campaign() as $id => $lv) {
        if ($lv['tier'] === $tier) {
            return $id;
        }
    }

    return null;
}

// ---------- Генерація спроби ---------------------------------------------------------------------------------------

/**
 * Сценарій спроби від seed: кроки (що бачить гравець) + приховані поломки. @return array|null
 *   ['machine', 'tier', 'lang', 'title', 'intro', 'spec', 'steps' => [[id, action, els, art, ok, bug?]], 'bugs' => [типи], 'fp']
 */
function bvp_generate(string $machineId, string $tier, string $seed, string $lang): ?array
{
    $m = bvp_machine($machineId);
    if ($m === null || !in_array($tier, (array) $m['tiers'], true) || $seed === '') {
        return null;
    }
    $lang = bvp_lang($lang);
    $rng = new BvRng('bvp|' . $machineId . '|' . $tier . '|' . $seed);
    $sc = ($m['build'])($rng, $tier, $lang);
    $sc['machine'] = $machineId;
    $sc['tier'] = $tier;
    $sc['lang'] = $lang;
    $sc['title'] = bvp_pick_lang($m['title'], $lang);

    $cleanPct = (int) (((array) bvp_cfg('play_clean_pct'))[$tier] ?? 10);
    $counts = array_values(array_map('intval', (array) (((array) bvp_cfg('play_bugs_per_tier'))[$tier] ?? [1, 2])));
    $clean = $rng->int(1, 100) <= $cleanPct;
    $want = $clean ? 0 : $rng->pick($counts === [] ? [1] : $counts);

    $types = array_keys(array_filter($m['bugs'], static fn(array $b) => !isset($b['tiers']) || in_array($tier, (array) $b['tiers'], true)));
    $types = $rng->shuffle($types);
    $used = [];
    $applied = [];
    foreach ($types as $type) {
        if (count($applied) >= $want) {
            break;
        }
        $def = $m['bugs'][$type];
        $cand = [];
        foreach ($sc['steps'] as $i => $st) {
            if (!isset($used[$i]) && in_array($st['id'], (array) $def['steps'], true)) {
                $cand[] = $i;
            }
        }
        if ($cand === []) {
            continue;
        }
        $i = $rng->pick($cand);
        $res = ($def['apply'])($rng, $sc, $i, $lang);
        if (!is_array($res) || !isset($res['el'])) {
            continue;
        }
        foreach ((array) ($res['set'] ?? []) as $k => $v) {
            $sc['steps'][$i]['els'][$k] = (string) $v;
        }
        if (isset($res['art'])) {
            $sc['steps'][$i]['art'] = array_merge((array) ($sc['steps'][$i]['art'] ?? []), (array) $res['art']);
        }
        $sc['steps'][$i]['bug'] = ['type' => $type, 'kind' => (string) $def['kind'], 'el' => (string) $res['el'],
            'alt' => array_values(array_map('strval', (array) ($res['alt'] ?? []))),
            'why' => (string) $res['why'], 'exp' => (string) ($res['exp'] ?? ''), 'act' => (string) ($res['act'] ?? '')];
        $used[$i] = true;
        $applied[] = $type;
    }
    sort($applied);
    $sc['bugs'] = $applied;
    $sc['fp'] = substr(hash('sha256', $machineId . '|' . $tier . '|' . implode(',', $applied)), 0, 16);
    // Варіанти «виду поломки» для Senior: правильний + 3 інші (порядок від seed, однаковий для обох мов).
    $kinds = array_keys(BVP_KINDS);
    foreach ($sc['steps'] as $i => $st) {
        $sc['steps'][$i]['kopts'] = array_slice($rng->shuffle($kinds), 0, 6);
    }

    return $sc;
}

/** Варіанти виду поломки для кроку: правильний (якщо є) + інші, разом 4, порядок від seed. @return list<string> */
function bvp_kind_options(array $step): array
{
    $opts = (array) ($step['kopts'] ?? array_keys(BVP_KINDS));
    $right = $step['bug']['kind'] ?? null;
    $out = $right !== null ? [$right] : [];
    foreach ($opts as $k) {
        if (count($out) >= 4) {
            break;
        }
        if (!in_array($k, $out, true)) {
            $out[] = $k;
        }
    }
    // перемішати детерміновано від порядку kopts: правильний не завжди перший
    usort($out, static fn($a, $b) => array_search($a, $opts, true) <=> array_search($b, $opts, true));

    return $out;
}

/** Те, що бачить браузер про крок: без поломки, без пояснень. */
function bvp_public_step(array $sc, int $i): array
{
    $m = bvp_machine($sc['machine']);
    $st = $sc['steps'][$i];
    $els = [];
    foreach ($m['elements'] as $key => $label) {
        if (array_key_exists($key, $st['els'])) {
            $els[] = ['k' => $key, 'label' => bvp_pick_lang($label, $sc['lang']), 'v' => (string) $st['els'][$key]];
        }
    }
    $out = ['n' => $i + 1, 'total' => count($sc['steps']), 'action' => (string) $st['action'], 'els' => $els, 'art' => (object) ($st['art'] ?? [])];
    if ($sc['tier'] === 'senior') {
        $out['kinds'] = array_map(static fn(string $k) => ['k' => $k, 'label' => bvp_kind_label($k, $sc['lang'])], bvp_kind_options($st));
    }

    return $out;
}

/** Шапка спроби для браузера. */
function bvp_public_head(array $sc): array
{
    $m = bvp_machine($sc['machine']);

    return ['machine' => $sc['machine'], 'tier' => $sc['tier'], 'title' => $sc['title'], 'intro' => (string) $sc['intro'],
        'spec' => array_values(array_map('strval', (array) $sc['spec'])), 'steps' => count($sc['steps']),
        'pick_el' => $sc['tier'] !== 'junior', 'pick_kind' => $sc['tier'] === 'senior',
        'teaser' => bvp_pick_lang($m['teaser'] ?? ['uk' => '', 'en' => ''], $sc['lang'])];
}

/**
 * Оцінка відповіді на крок. $ans: ['verdict' => ok|bug, 'el' => ?string, 'kind' => ?string].
 * @return array{result: string, correct: bool, mistake: bool, pts_kind: string, kind_ok: ?bool, fb: array}
 *   result: ok_right | found | wrong_el | missed | false_alarm
 */
function bvp_evaluate(array $sc, int $i, array $ans): array
{
    $st = $sc['steps'][$i];
    $L = $sc['lang'];
    $bug = $st['bug'] ?? null;
    $m = bvp_machine($sc['machine']);
    $elLabel = static fn(?string $k) => $k !== null && isset($m['elements'][$k]) ? bvp_pick_lang($m['elements'][$k], $L) : '';
    $verdict = $ans['verdict'];
    $fb = ['why' => '', 'exp' => '', 'act' => '', 'term' => null, 'el' => null, 'kind' => null];
    $kindOk = null;
    if ($bug === null) {
        if ($verdict === 'ok') {
            $res = 'ok_right';
            $fb['title'] = bvp_t($L, 'Правильно: тут усе працює як треба.', 'Correct: everything works as it should here.');
            $fb['why'] = (string) $st['ok'];
            $fb['term'] = bvp_term('expected', $L);
        } else {
            $res = 'false_alarm';
            $fb['title'] = bvp_t($L, 'Хибна тривога: так і має працювати.', 'False alarm: this is how it should work.');
            $fb['why'] = bvp_t($L, 'Так має працювати, тому що ', 'This is correct because ') . bvp_lcfirst((string) $st['ok']);
            $fb['term'] = bvp_term('false_positive', $L);
        }
    } else {
        $fb['exp'] = $bug['exp'];
        $fb['act'] = $bug['act'];
        $fb['el'] = $elLabel($bug['el']);
        $fb['el_key'] = $bug['el'];
        $fb['kind'] = bvp_kind_label($bug['kind'], $L);
        $fb['term'] = bvp_term(BVP_KINDS[$bug['kind']][2] ?? 'bug', $L);
        $fb['term2'] = bvp_term('bug', $L);
        if ($verdict === 'ok') {
            $res = 'missed';
            $fb['title'] = bvp_t($L, 'Неправильно: тут була поломка.', 'Wrong: there was a bug here.');
            $fb['why'] = $bug['why'];
        } elseif ($sc['tier'] !== 'junior' && !in_array($ans['el'] ?? null, array_merge([$bug['el']], (array) ($bug['alt'] ?? [])), true)) {
            $res = 'wrong_el';
            $fb['title'] = bvp_t($L, 'Майже: поломка є, але не там.', 'Almost: there is a bug, but not there.');
            $fb['why'] = bvp_t($L, 'Ти показав(ла) на «' . $elLabel($ans['el'] ?? null) . '», а зламано «' . $fb['el'] . '». ',
                'You pointed at “' . $elLabel($ans['el'] ?? null) . '”, but “' . $fb['el'] . '” is broken. ') . $bug['why'];
        } else {
            $res = 'found';
            $fb['title'] = bvp_t($L, 'Правильно: це поломка!', 'Correct: that is a bug!');
            $fb['why'] = $bug['why'];
            if ($sc['tier'] === 'senior') {
                $kindOk = ($ans['kind'] ?? null) === $bug['kind'];
                $fb['kind_note'] = $kindOk ? bvp_t($L, 'Вид поломки названо правильно.', 'You named the bug type correctly.')
                    : bvp_t($L, 'Вид поломки інший: це «' . $fb['kind'] . '».', 'The bug type is different: it is “' . $fb['kind'] . '”.');
            }
        }
    }
    $correct = in_array($res, ['ok_right', 'found'], true);

    return ['result' => $res, 'correct' => $correct, 'mistake' => !$correct, 'kind_ok' => $kindOk, 'fb' => $fb];
}

/** Очки за один результат (до множника марафону). */
function bvp_points_for(array $ev): int
{
    return match ($ev['result']) {
        'ok_right' => bvp_cfg_int('play_pts_ok'),
        'found' => bvp_cfg_int('play_pts_found') + ($ev['kind_ok'] === true ? bvp_cfg_int('play_pts_type') : 0),
        'false_alarm' => -bvp_cfg_int('play_pts_false'),
        default => 0,
    };
}

/** Найбільше можливих очок за сценарій. */
function bvp_max_points(array $sc): int
{
    $max = 0;
    foreach ($sc['steps'] as $st) {
        $max += isset($st['bug']) ? bvp_cfg_int('play_pts_found') + ($sc['tier'] === 'senior' ? bvp_cfg_int('play_pts_type') : 0) : bvp_cfg_int('play_pts_ok');
    }

    return max(1, $max);
}

/** Чи пройдено спробу: знайдено ≥ поріг і хибних тривог ≤ межі. */
function bvp_passed(int $found, int $bugs, int $false): bool
{
    if ($false > bvp_cfg_int('play_pass_max_false')) {
        return false;
    }
    if ($bugs === 0) {
        return true;
    }

    return 100 * $found >= bvp_cfg_int('play_pass_min_found_pct') * $bugs;
}
