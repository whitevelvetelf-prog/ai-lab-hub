<?php

declare(strict_types=1);

/**
 * Багвіль — сцена «Карта станів» (state_scene, Глава 4, Етап L). Пульт порому «Чайка» в порту: табличка «Зараз: …»,
 * кнопки дій і схема дозволених переходів. Гравець натискає кнопки (op 'press' {a: ключ дії}), сервер повертає новий
 * стан; коли останній перехід не збігається зі схемою, гравець натискає «Це поломка!» (op 'flag').
 *
 * Поломка варіанта (одна, від seed): illegal — кнопка, якої в цьому стані на схемі немає, однаково спрацьовує;
 * wrong_target — дозволена кнопка веде не в той стан. Де поломка — лише в правилах від seed (bv_state_public() її не
 * містить). Хибне «Це поломка!» рахується як марна спроба; після bugville_table_max_wrong сцена блокується.
 * Місія 10.2 — з документа «Багвіль: Глава 4 — пропозиція» (затверджено власницею 2026-12-01).
 */

require_once __DIR__ . '/bv-config.php';
require_once __DIR__ . '/bv-content.php';

/** Стани порома: ключ → назва на табличці. */
const BV_STATE_STATES = ['dock' => 'Біля причалу', 'board' => 'Посадка', 'sail' => 'У рейсі', 'arrive' => 'Прибув: висадка'];
/** Кнопки пульта: ключ → напис. */
const BV_STATE_ACTIONS = ['open' => 'Почати посадку', 'depart' => 'Відплисти', 'moor' => 'Причалити', 'unload' => 'Висадити всіх', 'cancel' => 'Скасувати рейс'];
/** Дозволені переходи (схема): [зі стану, дія, у стан]. */
const BV_STATE_SCHEMA = [['dock', 'open', 'board'], ['board', 'depart', 'sail'], ['board', 'cancel', 'dock'], ['sail', 'moor', 'arrive'], ['arrive', 'unload', 'dock']];
/** Поломки, які трапляються насправді: [вид, стан, дія, куди веде насправді, пояснення для картки]. */
const BV_STATE_BUGS = [
    ['illegal', 'sail', 'open', 'board', 'Посадка посеред моря: пасажири не можуть зайти на пором, що пливе.'],
    ['illegal', 'sail', 'cancel', 'dock', 'Рейс скасовано посеред моря — і пором одразу «біля причалу», хоча ще пливе.'],
    ['illegal', 'arrive', 'depart', 'sail', 'Пором відплив, не висадивши пасажирів.'],
    ['illegal', 'dock', 'depart', 'sail', 'Пором відплив без посадки: квитки продано, а пасажири лишилися на березі.'],
    ['illegal', 'board', 'unload', 'dock', 'Під час посадки «висадили всіх», і пором став «біля причалу», хоча рейс не скасовано.'],
    ['wrong_target', 'sail', 'moor', 'dock', 'Після «Причалити» пором одразу «біля причалу»: висадку пропущено, нова посадка почнеться з пасажирами на борту.'],
    ['wrong_target', 'arrive', 'unload', 'board', 'Після висадки пором одразу на посадці, хоча посадку ще ніхто не починав.'],
    ['wrong_target', 'board', 'depart', 'arrive', 'Після «Відплисти» табличка одразу пише «Прибув»: рейс ніби тривав мить.'],
];

function bv_state_generators(): array
{
    return ['state_ferry' => 'bv_state_gen_ferry'];
}

function bv_state_max_wrong(): int
{
    return bv_scene_cfg_int('bugville_table_max_wrong', 6);
}

/** Куди веде дія за схемою (null — у цьому стані дії немає). */
function bv_state_target(string $from, string $action): ?string
{
    foreach (BV_STATE_SCHEMA as [$f, $a, $t]) {
        if ($f === $from && $a === $action) {
            return $t;
        }
    }

    return null;
}

/** 10.2 «Стани порома» (state): одна поломка зі списку; назва порома й рейс — від seed. */
function bv_state_gen_ferry(BvRng $rng, int $missionId): array
{
    [$kind, $from, $action, $to, $why] = $rng->pick(BV_STATE_BUGS);
    $ferry = $rng->pick(['Чайка', 'Хвиля', 'Дельфін', 'Бриз', 'Маяк']);
    $isle = $rng->pick(['Острів Годинників', 'Зелений острів', 'Острів Маяка', 'Піщана коса']);
    $schema = [];
    foreach (BV_STATE_SCHEMA as [$f, $a, $t]) {
        $schema[] = ['from' => BV_STATE_STATES[$f], 'action' => BV_STATE_ACTIONS[$a], 'to' => BV_STATE_STATES[$t]];
    }
    $exp = $kind === 'illegal' ? 'На схемі такого переходу немає: пором мав відмовити й лишитися в стані «' . BV_STATE_STATES[$from] . '».'
        : 'За схемою кнопка веде в стан «' . BV_STATE_STATES[(string) bv_state_target($from, $action)] . '».';
    $def = ['id' => 'state',
        'show' => ['title' => $kind === 'illegal' ? 'Зайвий перехід' : 'Не той стан',
            'inp' => 'Стан «' . BV_STATE_STATES[$from] . '» → кнопка «' . BV_STATE_ACTIONS[$action] . '»',
            'got' => 'Пором перейшов у «' . BV_STATE_STATES[$to] . '». ' . $why, 'exp' => $exp, 'labels' => ['Дія', 'Що сталося', 'Як мало бути'],
            'say' => 'Пором завжди в якомусь стані, і з кожного стану є лише дозволені переходи. Стан — це state; перевірка станів і переходів ловить «зайві» кнопки.']];

    return ['type' => 'state_scene', 'kind' => 'state', 'mode' => 'ferry', 'place_title' => "Пором «{$ferry}» · рейс до «{$isle}»", 'start' => 'dock',
        'schema' => $schema, 'bug' => ['kind' => $kind, 'from' => $from, 'action' => $action, 'to' => $to],
        'bugs' => ['state'], 'bug_defs' => [$def],
        'hints' => ['Пройдіть шлях порома по колу і після кожного натискання звіряйте табличку «Зараз» зі схемою.',
            'У кожному стані натисніть і ті кнопки, яких для нього на схемі немає: пором має відмовити.'],
        'intro' => 'Майстри порту оновили пульт порома. На схемі — які переходи <b>дозволені</b>. Натискайте кнопки й стежте за табличкою «Зараз». '
            . 'Коли пором перейде так, як <b>не мав</b>, натисніть «Це поломка!».'];
}

// ---------- Публічний вигляд, ввід, дія ------------------------------------------------------------------------

function bv_state_public(array $r): array
{
    return ['type' => 'state_scene', 'kind' => $r['kind'], 'mode' => $r['mode'], 'place_title' => $r['place_title'],
        'states' => BV_STATE_STATES, 'actions' => BV_STATE_ACTIONS, 'schema' => $r['schema'], 'start' => BV_STATE_STATES[$r['start']],
        'total' => count($r['bugs']), 'min_found' => (int) $r['min_found'], 'intro' => $r['intro'], 'hints' => count($r['hints']),
        'max_actions' => bv_scene_max_actions(), 'max_wrong' => bv_state_max_wrong()];
}

function bv_state_bug_card(array $r, string $bug): array
{
    foreach ($r['bug_defs'] as $b) {
        if ($b['id'] === $bug) {
            return $b['show'];
        }
    }

    return ['title' => 'Поломка', 'inp' => '', 'got' => '', 'exp' => '', 'say' => ''];
}

/** Очищення вводу: press → {a: ключ дії}; flag → будь-що порожнє. null — сміття; [] — чужа дія. */
function bv_state_clean(array $r, string $op, mixed $input): ?array
{
    if ($op === 'flag') {
        return $input === null || $input === [] ? ['flag' => true] : null;
    }
    if ($op !== 'press') {
        return [];
    }
    if (!is_array($input) || array_keys($input) !== ['a'] || !is_string($input['a']) || !isset(BV_STATE_ACTIONS[$input['a']])) {
        return null;
    }

    return ['a' => $input['a']];
}

/** Що робить пульт: [новий стан, чи це поломка варіанта]. Без поломки — за схемою або відмова (стан той самий). */
function bv_state_step(array $r, string $from, string $action): array
{
    $b = $r['bug'];
    if ($b['from'] === $from && $b['action'] === $action) {
        return [$b['to'], true];
    }

    return [bv_state_target($from, $action) ?? $from, false];
}

/**
 * Дія на пульті (press) або «Це поломка!» (flag). Реакція: tone, text, result (ok|bug|useless|info), now (назва стану),
 * moved (чи змінився стан), wrong_left, locked.
 * Стан спроби: st — ключ стану, lt — останній перехід {f, a, t, b (поломка?), r (відмова?)}.
 * @return array{0: array, 1: array}
 */
function bv_scene_state_act(array $r, array $state, string $op, array $in): array
{
    $cur = (string) ($state['st'] ?? $r['start']);
    $info = static fn(string $t, array $more = []) => [['tone' => 'info', 'text' => $t, 'result' => 'info', 'wallet' => null,
        'now' => BV_STATE_STATES[$cur] ?? ''] + $more, $state];
    if ($in === []) {
        return $info('Натискайте кнопки пульта. Коли пором перейде не за схемою, натисніть «Це поломка!».');
    }
    $wrongMax = bv_state_max_wrong();
    $hit = null;
    if ($op === 'press') {
        $a = $in['a'];
        [$to, $isBug] = bv_state_step($r, $cur, $a);
        $refused = !$isBug && bv_state_target($cur, $a) === null;
        $state['st'] = $to;
        $state['lt'] = ['f' => $cur, 'a' => $a, 't' => $to, 'b' => $isBug, 'r' => $refused];
        $react = ['tone' => 'ok', 'result' => 'ok', 'wallet' => null, 'now' => BV_STATE_STATES[$to], 'moved' => $to !== $cur,
            'text' => $refused ? 'Пульт: «Не можна: у стані «' . BV_STATE_STATES[$cur] . '» кнопка «' . BV_STATE_ACTIONS[$a] . '» не працює».'
                : 'Пульт: «' . BV_STATE_ACTIONS[$a] . '». Зараз: ' . BV_STATE_STATES[$to] . '.'];
    } else {
        if ((int) ($state['wr'] ?? 0) >= $wrongMax) {
            return $info('Забагато хибних спроб. Майстер просить почати з новим пультом.', ['locked' => true]);
        }
        $lt = $state['lt'] ?? null;
        if (!is_array($lt)) {
            return $info('Спершу натисніть якусь кнопку пульта: майстрові потрібен перехід, який можна перевірити.');
        }
        if (in_array('state', (array) $state['f'], true)) {
            return $info('Цю поломку ви вже знайшли. Здайте роботу майстру.');
        }
        if ($lt['b'] === true) {
            $hit = 'state';
            $state['lt'] = null;   // один перехід — одна знахідка
            $react = ['tone' => 'bad', 'result' => 'bug', 'wallet' => null, 'now' => BV_STATE_STATES[$cur], 'text' => 'Так! Такого переходу на схемі немає.'];
        } else {
            $state['wr'] = (int) ($state['wr'] ?? 0) + 1;
            $state['u'] = (int) $state['u'] + 1;
            $text = $lt['r'] ? 'Пором правильно відмовив: зі стану «' . BV_STATE_STATES[$lt['f']] . '» кнопки «' . BV_STATE_ACTIONS[$lt['a']] . '» на схемі немає.'
                : 'Цей перехід є на схемі: зі стану «' . BV_STATE_STATES[$lt['f']] . '» кнопка «' . BV_STATE_ACTIONS[$lt['a']] . '» веде в «' . BV_STATE_STATES[$lt['t']] . '».';
            $react = ['tone' => 'ok', 'result' => 'useless', 'wallet' => null, 'now' => BV_STATE_STATES[$cur], 'text' => $text,
                'wrong_left' => max(0, $wrongMax - (int) $state['wr']), 'locked' => (int) $state['wr'] >= $wrongMax];
        }
    }
    if ($hit !== null) {
        $state['f'][] = $hit;
        $card = bv_state_bug_card($r, $hit);
        $react += ['bug' => $card, 'bugs' => [$card], 'repeat_bug' => false];
    }
    $state['a'][] = ['o' => $op, 'i' => $op === 'press' ? $in['a'] : '', 'r' => $react['result'], 'b' => $hit];

    return [$react, $state];
}
