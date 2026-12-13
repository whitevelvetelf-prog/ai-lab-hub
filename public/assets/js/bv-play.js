/*
 * Багвіль — «Апарати» (public/bugville-play.php): кампанія, вільна гра, марафон, мій прогрес.
 * Сервер (public/bv-play-api.php) будує спробу від seed і сам оцінює кожну відповідь; тут лише показ:
 * апарат (власні SVG), частини апарата з написами, кнопки «Усе правильно» / «Тут поломка», розбір ✔/✘ із поясненням,
 * підсумок. Тексти обома мовами приходять із сервера; перемикач UA/EN — на місці (window.alhLangInPlace).
 * Звук вимкнено за замовчуванням (перемикач, localStorage), анімації вимикаються з prefers-reduced-motion.
 */
(function () {
    'use strict';
    var app = document.getElementById('bvp-app');
    var cfgNode = document.getElementById('bvp-config');
    if (!app || !cfgNode) {
        return;
    }
    var cfg = JSON.parse(cfgNode.textContent || '{}');
    var lang = cfg.lang || 'uk';
    var S = cfg.str[lang] || cfg.str.uk;
    var root = document.getElementById('bv-main');
    var data = null;          // відповідь state
    var screen = cfg.mode;    // campaign | free | marathon | me | run
    var run = null;           // {token, view, start: {...}}
    var pick = null;          // {phase: 'el' | 'kind', el}
    var busy = false;
    var readyAt = 0;
    var freeSel = { machine: cfg.machine || 'random', tier: 'junior' };
    var marSel = { tier: 'junior' };
    var MIN_STEP_MS = 1300;
    var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var TOKEN_KEY = 'bvp_token';

    function t(k) {
        return S[k] !== undefined ? S[k] : k;
    }

    function esc(s) {
        return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function csrf() {
        var m = document.querySelector('meta[name="csrf-token"]');
        return m ? m.getAttribute('content') : '';
    }

    function api(action, payload) {
        var body = Object.assign({ action: action }, payload || {});
        return fetch(cfg.api, {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': csrf() },
            body: JSON.stringify(body)
        }).then(function (r) {
            return r.json().catch(function () { return { ok: false, error: 'http_' + r.status }; });
        }).catch(function () { return { ok: false, error: 'network' }; });
    }

    // ---------- Звук (вимкнено за замовчуванням) ----------
    var soundOn = false;
    try { soundOn = localStorage.getItem('bvp_sound') === '1'; } catch (e) { /* приватний режим */ }
    var actx = null;
    function beep(good) {
        if (!soundOn) {
            return;
        }
        try {
            actx = actx || new (window.AudioContext || window.webkitAudioContext)();
            var o = actx.createOscillator();
            var g = actx.createGain();
            o.type = 'sine';
            o.frequency.value = good ? 880 : 220;
            g.gain.setValueAtTime(0.08, actx.currentTime);
            g.gain.exponentialRampToValueAtTime(0.0001, actx.currentTime + 0.25);
            o.connect(g);
            g.connect(actx.destination);
            o.start();
            o.stop(actx.currentTime + 0.26);
        } catch (e) { /* без звуку */ }
    }

    function toast(msg) {
        var el = document.getElementById('bv-toast');
        if (!el) {
            return;
        }
        el.textContent = msg;
        el.hidden = false;
        clearTimeout(toast.tm);
        toast.tm = setTimeout(function () { el.hidden = true; }, 3200);
    }

    function errText(e) {
        return { too_fast: t('too_fast'), rate_limited: t('rate'), expired: t('expired'), locked: t('locked_level') }[e] || t('error');
    }

    // ---------- Малюнки апаратів (власні SVG у стилі гри) ----------
    function svg(inner, vb) {
        return '<svg class="bvp-art__svg" viewBox="' + (vb || '0 0 240 200') + '" aria-hidden="true" focusable="false">' + inner + '</svg>';
    }

    var ART = {
        coffee: function (a) {
            var cup = a.cup || 'none';
            var lit = a.lit === undefined ? -1 : a.lit;
            var btn = '';
            for (var i = 0; i < 3; i++) {
                btn += '<rect x="150" y="' + (46 + i * 22) + '" width="54" height="16" rx="5" fill="' + (i === lit ? '#ffd23f' : '#e9fff7') + '" stroke="#0d6b55" stroke-width="2"/>';
            }
            var c = cup === 'none' ? '' : '<path d="M92 142h36l-4 34h-28z" fill="#fff" stroke="#00032c" stroke-width="3"/>'
                + (cup === 'full' ? '<path d="M94 148h32l-1 10h-30z" fill="#8a4b20"/>' : '')
                + (a.steam ? '<path d="M104 136c-4-6 4-8 0-14M116 136c-4-6 4-8 0-14" stroke="#fff" stroke-width="3" fill="none" stroke-linecap="round" class="bvp-steam"/>' : '');
            return svg('<rect x="40" y="10" width="176" height="184" rx="16" fill="#2dd4a7" stroke="#0d6b55" stroke-width="4"/>'
                + '<rect x="54" y="24" width="84" height="44" rx="8" fill="#0f1a3d"/><rect x="62" y="34" width="58" height="6" rx="3" fill="#9be15d"/><rect x="62" y="46" width="40" height="6" rx="3" fill="#9be15d"/>'
                + btn + '<rect x="150" y="116" width="54" height="22" rx="4" fill="#0b2a22"/><rect x="158" y="124" width="38" height="6" rx="3" fill="#ffd23f"/>'
                + '<rect x="70" y="84" width="82" height="100" rx="10" fill="#0b2a22"/>' + c
                + (a.coins ? '<g fill="#ffd23f" stroke="#8a6a00" stroke-width="2"><circle cx="186" cy="170" r="7"/><circle cx="198" cy="176" r="7"/></g>' : '')
                + (a.note ? '<rect x="156" y="120" width="42" height="14" rx="2" fill="#9be15d" stroke="#3d6b1f" stroke-width="2"/>' : ''));
        },
        snack: function (a) {
            var codes = ['A1', 'A2', 'A3', 'B1', 'B2', 'B3', 'C1', 'C2', 'C3'];
            var cols = ['#ff9f43', '#9be15d', '#ffd23f', '#7fb3ff', '#ff6b5b', '#ffd23f', '#9be15d', '#ff9f43', '#7fb3ff'];
            var g = '';
            codes.forEach(function (c, i) {
                var x = 34 + (i % 3) * 40;
                var y = 30 + Math.floor(i / 3) * 40;
                var on = a.lit === c;
                g += '<rect x="' + x + '" y="' + y + '" width="34" height="30" rx="5" fill="' + cols[i] + '"' + (on ? ' stroke="#fff" stroke-width="4"' : '') + '/>'
                    + '<text x="' + (x + 17) + '" y="' + (y + 20) + '" text-anchor="middle" font-size="11" font-weight="700" fill="#00032c">' + c + '</text>';
            });
            return svg('<rect x="18" y="8" width="204" height="186" rx="16" fill="#ff6b9a" stroke="#7a1f45" stroke-width="4"/>'
                + '<rect x="28" y="22" width="128" height="128" rx="8" fill="#e8f4ff" stroke="#7a1f45" stroke-width="3"/>' + g
                + '<rect x="166" y="24" width="46" height="26" rx="5" fill="#0f1a3d"/><rect x="172" y="34" width="34" height="6" rx="3" fill="#9be15d"/>'
                + '<g fill="#fff">' + [0, 1, 2, 3, 4, 5].map(function (k) { return '<rect x="' + (168 + (k % 2) * 22) + '" y="' + (58 + Math.floor(k / 2) * 18) + '" width="18" height="13" rx="3"/>'; }).join('') + '</g>'
                + (a.coin ? '<circle cx="189" cy="128" r="8" fill="#ffd23f" stroke="#8a6a00" stroke-width="2"/>' : '<rect x="183" y="122" width="12" height="14" rx="3" fill="#7a1f45"/>')
                + '<rect x="36" y="158" width="112" height="26" rx="6" fill="#4a1230"/>'
                + (a.drop ? '<rect x="74" y="162" width="36" height="18" rx="4" fill="#ffd23f" stroke="#8a6a00" stroke-width="2" class="bvp-pop"/>' : ''));
        },
        checkout: function (a) {
            return svg('<rect x="10" y="130" width="220" height="60" rx="8" fill="#c9a26b" stroke="#6b4a12" stroke-width="4"/>'
                + '<rect x="132" y="20" width="96" height="70" rx="8" fill="#2c3a85" stroke="#00032c" stroke-width="4"/><rect x="142" y="30" width="76" height="50" rx="4" fill="#e8ecff"/>'
                + '<rect x="150" y="40" width="50" height="6" rx="3" fill="#2116ad"/><rect x="150" y="52" width="36" height="6" rx="3" fill="#2116ad"/><rect x="150" y="64" width="56" height="6" rx="3" fill="#2116ad"/>'
                + '<rect x="174" y="90" width="12" height="40" fill="#00032c"/>'
                + '<path d="M30 130l20-36h40l10 36z" fill="#3a3a3a"/><rect x="46" y="98" width="40" height="6" fill="' + (a.beep ? '#ff6b5b' : '#5a5a5a') + '"/>'
                + '<rect x="20" y="112" width="26" height="18" rx="3" fill="#9be15d"/><rect x="96" y="104" width="22" height="26" rx="4" fill="#ffd23f"/>'
                + (a.card ? '<rect x="60" y="140" width="44" height="28" rx="4" fill="#2116ad" stroke="#fff" stroke-width="2"/><rect x="66" y="148" width="14" height="8" rx="2" fill="#ffd23f"/>' : '')
                + (a.cash ? '<rect x="112" y="148" width="50" height="22" rx="3" fill="#9be15d" stroke="#3d6b1f" stroke-width="2"/>' : '')
                + (a.receipt ? '<path d="M196 92h30v62l-5-4-5 4-5-4-5 4-5-4-5 4z" fill="#fff" stroke="#6b4a12" stroke-width="2" class="bvp-pop"/>' : ''), '0 0 240 200');
        },
        terminal: function (a) {
            var res = a.res === 'ok' ? '<circle cx="120" cy="66" r="18" fill="#1d7a4b"/><path d="M110 66l7 7 13-14" stroke="#fff" stroke-width="5" fill="none" stroke-linecap="round"/>'
                : (a.res === 'no' ? '<circle cx="120" cy="66" r="18" fill="#a1361a"/><path d="M112 58l16 16M128 58l-16 16" stroke="#fff" stroke-width="5" stroke-linecap="round"/>' : '');
            var keys = '';
            for (var k = 0; k < 12; k++) {
                keys += '<rect x="' + (86 + (k % 3) * 24) + '" y="' + (106 + Math.floor(k / 3) * 18) + '" width="20" height="14" rx="3" fill="' + (a.keys && k < 4 ? '#ffd23f' : '#e8ecff') + '"/>';
            }
            return svg('<rect x="74" y="10" width="92" height="184" rx="16" fill="#3b3f58" stroke="#00032c" stroke-width="4"/>'
                + '<rect x="84" y="24" width="72" height="72" rx="6" fill="#dff3ec"/>' + res
                + (a.spin ? '<circle cx="120" cy="60" r="14" fill="none" stroke="#2116ad" stroke-width="5" stroke-dasharray="20 60" class="bvp-spin"/>' : '')
                + keys
                + (a.card === 'tap' ? '<g class="bvp-pop"><rect x="150" y="40" width="64" height="40" rx="6" fill="#2116ad" stroke="#fff" stroke-width="2" transform="rotate(-12 182 60)"/><path d="M196 30c8 6 8 18 0 24" stroke="#ffd23f" stroke-width="3" fill="none"/></g>' : '')
                + (a.paper ? '<path d="M96 0h48v14H96z" fill="#fff" stroke="#00032c" stroke-width="2"/>' : ''));
        },
        atm: function (a) {
            return svg('<rect x="30" y="6" width="180" height="190" rx="10" fill="#d8dcef" stroke="#2c3a85" stroke-width="4"/>'
                + '<rect x="40" y="16" width="160" height="22" rx="4" fill="#2116ad"/><rect x="52" y="24" width="60" height="6" rx="3" fill="#fff"/>'
                + '<rect x="56" y="48" width="128" height="64" rx="6" fill="#0f1a3d"/><rect x="68" y="62" width="80" height="6" rx="3" fill="#9be15d"/><rect x="68" y="76" width="56" height="6" rx="3" fill="#9be15d"/>'
                + (a.warn ? '<path d="M158 92l12-22 12 22z" fill="#ffd23f"/><rect x="169" y="78" width="2.5" height="8" fill="#00032c"/>' : '')
                + '<rect x="70" y="122" width="100" height="10" rx="5" fill="#2c3a85"/>'
                + (a.card === 'in' ? '<rect x="104" y="114" width="32" height="10" rx="2" fill="#ffd23f"/>' : '<rect x="150" y="150" width="44" height="28" rx="4" fill="#2116ad" stroke="#fff" stroke-width="2" class="bvp-pop"/>')
                + '<rect x="60" y="150" width="80" height="12" rx="4" fill="#3b3f58"/>'
                + (a.cash ? '<g class="bvp-pop"><rect x="66" y="132" width="68" height="22" rx="2" fill="#9be15d" stroke="#3d6b1f" stroke-width="2"/><circle cx="100" cy="143" r="6" fill="#3d6b1f"/></g>' : ''));
        },
        parking: function (a) {
            return svg('<rect x="70" y="6" width="100" height="160" rx="12" fill="#ffd23f" stroke="#8a6a00" stroke-width="4"/><rect x="108" y="166" width="24" height="30" fill="#8a6a00"/>'
                + '<rect x="82" y="20" width="76" height="46" rx="5" fill="#0f1a3d"/><text x="120" y="50" text-anchor="middle" font-size="20" font-weight="800" fill="#ffd23f">P</text>'
                + '<rect x="90" y="80" width="60" height="8" rx="4" fill="#00032c"/>'
                + (a.ticket === 'in' ? '<rect x="104" y="70" width="32" height="14" rx="2" fill="#fff" stroke="#00032c" stroke-width="2"/>' : '<rect x="150" y="96" width="40" height="22" rx="3" fill="#fff" stroke="#00032c" stroke-width="2" class="bvp-pop"/>')
                + '<rect x="92" y="104" width="22" height="22" rx="4" fill="#e8ecff"/><rect x="124" y="104" width="22" height="22" rx="4" fill="#e8ecff"/>'
                + (a.coins ? '<g fill="#e8ecff" stroke="#8a6a00" stroke-width="2"><circle cx="100" cy="146" r="7"/><circle cx="114" cy="150" r="7"/></g>' : '<rect x="92" y="138" width="56" height="16" rx="4" fill="#8a6a00"/>'));
        },
        elevator: function (a) {
            var d = a.doors || 'closed';
            var gap = d === 'open' ? 44 : (d === 'closing' ? 18 : 0);
            var crowd = '';
            for (var p = 0; p < Math.min(10, a.crowd || 0); p++) {
                crowd += '<circle cx="' + (92 + (p % 5) * 14) + '" cy="' + (120 + Math.floor(p / 5) * 30) + '" r="6" fill="#ffd23f"/><rect x="' + (87 + (p % 5) * 14) + '" y="' + (128 + Math.floor(p / 5) * 30) + '" width="10" height="16" rx="4" fill="#ff9f43"/>';
            }
            return svg('<rect x="40" y="4" width="160" height="192" rx="8" fill="#e8ecff" stroke="#2c3a85" stroke-width="4"/>'
                + '<rect x="90" y="12" width="60" height="26" rx="5" fill="#0f1a3d"/><text x="120" y="32" text-anchor="middle" font-size="18" font-weight="800" fill="#9be15d">' + esc(a.floor || '') + '</text>'
                + '<rect x="64" y="46" width="112" height="146" fill="#2c3a85"/>' + (gap > 0 ? '<rect x="' + (120 - gap) + '" y="48" width="' + (2 * gap) + '" height="142" fill="#fff8e6"/>' + crowd : '')
                + '<rect x="64" y="46" width="' + (56 - gap) + '" height="146" fill="#b4bdf0" stroke="#2c3a85" stroke-width="2" class="bvp-door"/>'
                + '<rect x="' + (120 + gap) + '" y="46" width="' + (56 - gap) + '" height="146" fill="#b4bdf0" stroke="#2c3a85" stroke-width="2" class="bvp-door"/>'
                + (a.moving ? '<path d="M186 120l8-12 8 12M186 140l8-12 8 12" stroke="#2116ad" stroke-width="3" fill="none"/>' : ''));
        },
        webform: function (a) {
            var row = a.row || 1;
            var r = '';
            for (var i = 1; i <= 4; i++) {
                var y = 46 + (i - 1) * 32;
                r += '<rect x="28" y="' + y + '" width="184" height="22" rx="4" fill="#fff" stroke="' + (i === row ? '#2116ad' : '#b4bdf0') + '" stroke-width="' + (i === row ? 3 : 2) + '"/>'
                    + (i === row && a.err ? '<rect x="28" y="' + (y + 25) + '" width="110" height="4" rx="2" fill="#a1361a"/>' : '');
            }
            return svg('<rect x="10" y="8" width="220" height="186" rx="10" fill="#f6f6fb" stroke="#2c3a85" stroke-width="4"/>'
                + '<rect x="10" y="8" width="220" height="26" rx="10" fill="#2c3a85"/><g fill="#fff"><circle cx="26" cy="21" r="4"/><circle cx="40" cy="21" r="4"/><circle cx="54" cy="21" r="4"/></g>'
                + '<rect x="70" y="15" width="140" height="12" rx="6" fill="#e8ecff"/>' + r
                + '<rect x="28" y="' + (row === 5 ? 172 : 174) + '" width="80" height="14" rx="7" fill="#2116ad"/>'
                + (a.done ? '<circle cx="186" cy="178" r="12" fill="#1d7a4b" class="bvp-pop"/><path d="M180 178l5 5 8-9" stroke="#fff" stroke-width="3" fill="none"/>' : ''));
        }
    };

    function art(machine, flags) {
        var f = ART[machine];
        return f ? f(flags || {}) : '';
    }

    function machineIcon(machine) {
        return '<span class="bvp-mini" aria-hidden="true">' + art(machine, { cup: 'full', lit: 1, doors: 'open', floor: '5', card: 'in', ticket: 'in', row: 2 }) + '</span>';
    }

    // ---------- Загальне: вкладки режимів ----------
    function tabs(active) {
        var items = [['campaign', t('campaign')], ['free', t('free')], ['marathon', t('marathon')], ['me', t('me')]];
        var h = '<nav class="bvp-tabs" aria-label="' + esc(t('to_menu')) + '">';
        items.forEach(function (it) {
            h += '<button type="button" data-go="' + it[0] + '"' + (it[0] === active ? ' class="is-on" aria-current="page"' : '') + '>' + esc(it[1]) + '</button>';
        });
        h += '<a href="' + esc(cfg.rating) + '">' + esc(t('rating')) + '</a><a href="' + esc(cfg.story) + '">' + esc(t('story')) + '</a>';
        h += '<button type="button" class="bvp-sound" data-sound aria-pressed="' + (soundOn ? 'true' : 'false') + '">🔊 ' + esc(t('sound')) + ': ' + esc(soundOn ? t('on') : t('off')) + '</button>';
        return h + '</nav>';
    }

    function guestNote() {
        if (!data || !data.guest) {
            return '';
        }
        return '<p class="bvp-guest">' + esc(t('guest_note')) + ' <a class="bvp-link" href="' + esc(cfg.register) + '">' + esc(t('guest_save')) + '</a></p>';
    }

    function tierLabel(tier) {
        return t('tier_' + tier);
    }

    function stateChip(l) {
        if (l.state === 'completed') {
            return '<span class="bvp-chip is-done">✔ ' + esc(t('completed')) + ' · ' + esc(t('passes')) + ': ' + l.passes + '</span>';
        }
        if (l.state === 'unlocked') {
            return '<span class="bvp-chip is-open">▶ ' + esc(t('unlocked')) + '</span>';
        }
        return '<span class="bvp-chip is-locked">🔒 ' + esc(t('locked')) + '</span>';
    }

    // ---------- Карта кампанії ----------
    function renderCampaign() {
        var h = tabs('campaign') + '<section class="bvp-card"><h1 class="bvp-h1">' + esc(t('campaign')) + '</h1><p>' + esc(t('campaign_about')) + '</p>'
            + '<p class="bvp-muted">' + esc(t('how')) + '</p><p class="bvp-muted">' + esc(t('pass_rule').replace('{pct}', data.pass_rule.pct).replace('{fa}', data.pass_rule.fa)) + '</p>' + guestNote() + '</section>';
        ['junior', 'middle', 'senior'].forEach(function (tier) {
            var lv = data.levels.filter(function (l) { return l.tier === tier; });
            if (!lv.length) {
                return;
            }
            h += '<section class="bvp-tier" aria-labelledby="bvp-t-' + tier + '"><h2 id="bvp-t-' + tier + '">' + esc(tierLabel(tier)) + '<small>' + esc(t('tier_hint_' + tier)) + '</small></h2><ol class="bvp-levels">';
            lv.forEach(function (l) {
                var next = data.levels.filter(function (x) { return x.id === l.id + 1; })[0];
                var btns = '';
                if (l.state === 'unlocked') {
                    btns = '<button type="button" class="bvp-btn" data-level="' + l.id + '">' + esc(t('play')) + '</button>';
                } else if (l.state === 'completed') {
                    btns = '<button type="button" class="bvp-btn bvp-btn--ghost" data-level="' + l.id + '">' + esc(t('replay')) + '</button>'
                        + (next && next.state !== 'locked' ? '<button type="button" class="bvp-btn" data-level="' + next.id + '">' + esc(t('continue')) + ' →</button>' : '');
                } else {
                    btns = '<p class="bvp-muted">' + esc(t('opens_after')) + ' ' + (l.id - 1) + '</p>';
                }
                h += '<li class="bvp-level is-' + l.state + '">' + machineIcon(l.machine)
                    + '<div class="bvp-level__b"><p class="bvp-level__n">' + esc(t('level')) + ' ' + l.id + '</p><h3>' + esc(l.title) + '</h3>' + stateChip(l)
                    + (l.attempts > 0 ? '<p class="bvp-muted">' + esc(t('runs')) + ': ' + l.attempts + ' · ' + esc(t('best')) + ': ' + l.best + '%</p>' : '')
                    + '<div class="bvp-level__btns">' + btns + '</div></div></li>';
            });
            h += '</ol></section>';
        });
        app.innerHTML = h;
    }

    // ---------- Вільна гра ----------
    function tierPicker(sel, name) {
        var h = '<fieldset class="bvp-pick"><legend>' + esc(t('difficulty')) + '</legend>';
        ['junior', 'middle', 'senior'].forEach(function (tier) {
            var open = data.tiers[tier];
            h += '<label class="bvp-opt' + (open ? '' : ' is-locked') + '"><input type="radio" name="' + name + '" value="' + tier + '"' + (sel === tier ? ' checked' : '') + (open ? '' : ' disabled') + '>'
                + '<span>' + esc(tierLabel(tier)) + '<small>' + esc(open ? t('tier_hint_' + tier) : '🔒 ' + t('tier_locked')) + '</small></span></label>';
        });
        return h + '</fieldset>';
    }

    function renderFree() {
        if (!data.tiers[freeSel.tier]) {
            freeSel.tier = 'junior';
        }
        var h = tabs('free') + '<section class="bvp-card"><h1 class="bvp-h1">' + esc(t('free')) + '</h1><p>' + esc(t('free_about')) + '</p>' + guestNote() + '</section>'
            + '<section class="bvp-card"><fieldset class="bvp-pick bvp-pick--machines"><legend>' + esc(t('machine')) + '</legend>'
            + '<label class="bvp-opt"><input type="radio" name="bvp-m" value="random"' + (freeSel.machine === 'random' ? ' checked' : '') + '><span><span class="bvp-mini bvp-mini--q" aria-hidden="true">?</span>' + esc(t('random')) + '</span></label>';
        data.machines.forEach(function (m) {
            var ok = m.tiers.indexOf(freeSel.tier) >= 0;
            h += '<label class="bvp-opt' + (ok ? '' : ' is-locked') + '"><input type="radio" name="bvp-m" value="' + esc(m.id) + '"' + (freeSel.machine === m.id ? ' checked' : '') + (ok ? '' : ' disabled') + '>'
                + '<span>' + machineIcon(m.id) + esc(m.title) + '<small>' + esc(m.teaser) + '</small></span></label>';
        });
        h += '</fieldset>' + tierPicker(freeSel.tier, 'bvp-ft') + '<p><button type="button" class="bvp-btn bvp-btn--big" data-start-free>' + esc(t('start')) + '</button></p></section>';
        app.innerHTML = h;
    }

    // ---------- Марафон ----------
    function renderMarathon() {
        if (!data.tiers[marSel.tier]) {
            marSel.tier = 'junior';
        }
        app.innerHTML = tabs('marathon') + '<section class="bvp-card"><h1 class="bvp-h1">' + esc(t('marathon')) + '</h1><p>' + esc(t('marathon_about')) + '</p>'
            + (data.me && data.me.best_streak ? '<p>' + esc(t('best_streak')) + ': <b>' + data.me.best_streak + '</b></p>' : '') + guestNote()
            + tierPicker(marSel.tier, 'bvp-mt') + '<p><button type="button" class="bvp-btn bvp-btn--big" data-start-mar>' + esc(t('start')) + '</button></p></section>';
    }

    // ---------- Мій прогрес ----------
    function renderMe() {
        var m = data.me || {};
        var rows = [[t('rank'), m.rank + (m.next_rank ? ' → ' + m.next_rank + ' (' + m.to_next + ' XP)' : '')], [t('total_xp'), m.xp]];
        if (!m.guest) {
            rows.push([t('week_xp'), m.week_xp]);
        }
        rows.push([t('levels_done'), m.levels_done + ' / ' + m.levels_total], [t('runs'), m.runs], [t('best_streak'), m.best_streak]);
        var h = tabs('me') + '<section class="bvp-card"><h1 class="bvp-h1">' + esc(t('me')) + '</h1><p>' + esc(t('me_about')) + '</p><dl class="bvp-stats">';
        rows.forEach(function (r) { h += '<div><dt>' + esc(r[0]) + '</dt><dd>' + esc(r[1]) + '</dd></div>'; });
        h += '</dl>' + guestNote() + '<p><a class="bvp-btn" href="' + esc(cfg.rating) + '">' + esc(t('rating')) + '</a></p></section>';
        app.innerHTML = h;
    }

    // ---------- Спроба ----------
    function hud(v) {
        var c = v.counters;
        if (v.mode === 'marathon') {
            var hearts = '';
            for (var i = 0; i < 3; i++) {
                hearts += '<span class="' + (i < c.lives ? 'is-on' : '') + '" aria-hidden="true">♥</span>';
            }
            return '<div class="bvp-hud"><span class="bvp-lives" aria-label="' + esc(t('lives') + ': ' + c.lives) + '">' + hearts + '</span>'
                + '<span>' + esc(t('streak')) + ': <b>' + c.streak + '</b></span><span>' + esc(t('mult')) + ': <b>×' + c.mult + '</b></span>'
                + '<span>' + esc(t('points')) + ': <b>' + c.points + '</b></span>'
                + '<button type="button" class="bvp-btn bvp-btn--ghost bvp-btn--sm" data-stop>' + esc(t('stop')) + '</button></div>';
        }
        return '<div class="bvp-hud"><span>' + esc(t('found')) + ': <b>' + c.found + '</b></span><span>' + esc(t('false')) + ': <b>' + c.false + '</b></span>'
            + '<span>' + esc(t('points')) + ': <b>' + c.points + '</b></span>'
            + '<button type="button" class="bvp-btn bvp-btn--ghost bvp-btn--sm" data-stop>' + esc(t('to_menu')) + '</button></div>';
    }

    function tiles(step, fb, picking) {
        var h = '<ul class="bvp-tiles" role="list">';
        step.els.forEach(function (e) {
            var bad = fb && fb.el_key === e.k;
            var sel = pick && pick.el === e.k;
            var inner = '<span class="bvp-tile__l">' + esc(e.label) + '</span><span class="bvp-tile__v">' + esc(e.v) + '</span>' + (bad ? '<span class="bvp-tile__bug">🐞</span>' : '');
            h += '<li>' + (picking
                ? '<button type="button" class="bvp-tile is-pickable' + (sel ? ' is-sel' : '') + '" data-el="' + esc(e.k) + '" aria-pressed="' + (sel ? 'true' : 'false') + '">' + inner + '</button>'
                : '<div class="bvp-tile' + (bad ? ' is-bad' : '') + '">' + inner + '</div>') + '</li>';
        });
        return h + '</ul>';
    }

    function termCard(term) {
        if (!term) {
            return '';
        }
        return '<p class="bvp-term"><span class="bvp-term__l">' + esc(t('term')) + ':</span> <b lang="en">' + esc(term.en) + '</b>' + (term.tr ? ' — ' + esc(term.tr) : '') + '. ' + esc(term.about) + '</p>';
    }

    // Заголовок розбору без повтору слова зі значка: «✘ Неправильно» + «тут була поломка».
    function fbTitle(title, badge) {
        var word = badge.replace(/^[^A-Za-zА-Яа-яІіЇїЄєҐґ]+/, '');
        if (word && title.indexOf(word) === 0) {
            title = title.slice(word.length).replace(/^[\s:.!—-]+/, '');
            title = title.charAt(0).toLocaleUpperCase() + title.slice(1);
        }
        return title;
    }

    function feedbackHtml(fb, v) {
        var ok = fb.correct;
        var h = '<section class="bvp-fb ' + (ok ? 'is-ok' : 'is-bad') + '" aria-labelledby="bvp-fb-h" tabindex="-1" id="bvp-fb">'
            + '<h2 id="bvp-fb-h"><span class="bvp-fb__badge">' + esc(ok ? t('right') : t('wrong')) + '</span> ' + esc(fbTitle(fb.title || '', ok ? t('right') : t('wrong'))) + '</h2>'
            + '<p>' + esc(fb.why) + '</p>';
        if (fb.exp || fb.act) {
            h += '<dl class="bvp-ea">' + (fb.el ? '<div><dt>' + esc(t('where')) + '</dt><dd>' + esc(fb.el) + '</dd></div>' : '')
                + (fb.kind ? '<div><dt>' + esc(t('kind')) + '</dt><dd>' + esc(fb.kind) + '</dd></div>' : '')
                + '<div><dt>' + esc(t('expected')) + ' <span lang="en">(Expected)</span></dt><dd>' + esc(fb.exp) + '</dd></div>'
                + '<div><dt>' + esc(t('actual')) + ' <span lang="en">(Actual)</span></dt><dd>' + esc(fb.act) + '</dd></div></dl>';
        }
        if (fb.kind_note) {
            h += '<p class="bvp-muted">' + esc(fb.kind_note) + '</p>';
        }
        h += termCard(fb.term) + (fb.term2 && (!fb.term || fb.term2.key !== fb.term.key) ? termCard(fb.term2) : '');
        if (fb.new_machine && v.head) {
            h += '<p class="bvp-chip is-open">' + esc(t('new_machine')) + ': ' + esc(v.head.title) + '</p>';
        }
        h += '<p><button type="button" class="bvp-btn bvp-btn--big" data-next>' + esc(v.summary ? t('to_result') : t('next')) + '</button></p></section>';
        return h;
    }

    function renderRun(showFeedback) {
        var v = run.view;
        if (v.summary && !showFeedback) {
            return renderSummary();
        }
        var fb = showFeedback ? v.feedback : null;
        var head = fb && v.last_head ? v.last_head : v.head;
        var step = v.step;
        var shown = fb ? (v.last_step || step) : step;
        if (!shown) {
            return renderSummary();
        }
        var picking = !fb && pick && pick.phase === 'el';
        var h = '<div class="bvp-run">' + hud(v)
            + '<section class="bvp-card bvp-head"><p class="bvp-level__n">' + esc(v.mode === 'campaign' ? t('level') + ' ' + v.level : t(v.mode)) + ' · ' + esc(tierLabel(v.tier)) + '</p>'
            + '<h1 class="bvp-h1">' + esc(head.title) + '</h1>'
            + '<details class="bvp-rules"' + (shown.n === 1 && !fb ? ' open' : '') + '><summary>' + esc(t('rules')) + '</summary><p>' + esc(head.intro) + '</p><ul>'
            + head.spec.map(function (s) { return '<li>' + esc(s) + '</li>'; }).join('') + '</ul></details></section>'
            + '<div class="bvp-stage"><div class="bvp-machine"><div class="bvp-art bvp-art--' + esc(head.machine) + '">' + art(head.machine, shown.art) + '</div>'
            + tiles(shown, fb, picking) + '</div><div class="bvp-side">'
            + '<p class="bvp-stepno">' + esc(t('step')) + ' ' + shown.n + ' ' + esc(t('of')) + ' ' + shown.total + '</p>'
            + '<h2 class="bvp-action" id="bvp-action" tabindex="-1">' + esc(shown.action) + '</h2>';
        if (fb) {
            h += feedbackHtml(fb, v);
        } else if (pick && pick.phase === 'kind') {
            h += '<p class="bvp-prompt">' + esc(t('pick_kind')) + '</p><div class="bvp-kinds">'
                + (step.kinds || []).map(function (k) { return '<button type="button" class="bvp-btn bvp-btn--ghost" data-kind="' + esc(k.k) + '">' + esc(k.label) + '</button>'; }).join('')
                + '</div><p><button type="button" class="bvp-btn bvp-btn--sm bvp-btn--ghost" data-cancel>' + esc(t('cancel')) + '</button></p>';
        } else if (picking) {
            h += '<p class="bvp-prompt">' + esc(t('pick_el')) + '</p><p><button type="button" class="bvp-btn bvp-btn--sm bvp-btn--ghost" data-cancel>' + esc(t('cancel')) + '</button></p>';
        } else {
            h += '<div class="bvp-verdict"><button type="button" class="bvp-btn bvp-btn--ok" data-verdict="ok" disabled>' + esc(t('all_ok')) + '</button>'
                + '<button type="button" class="bvp-btn bvp-btn--bug" data-verdict="bug" disabled>' + esc(t('is_bug')) + '</button></div>'
                + '<p class="bvp-muted">' + esc(t('tier_hint_' + v.tier)) + '</p>';
        }
        h += '</div></div></div>';
        app.innerHTML = h;
        if (!fb && !pick) {
            var wait = Math.max(0, readyAt - Date.now());
            setTimeout(function () {
                app.querySelectorAll('[data-verdict]').forEach(function (b) { b.disabled = false; });
            }, wait);
        }
        var focus = document.getElementById(fb ? 'bvp-fb' : 'bvp-action');
        if (focus && run.focus) {
            focus.focus({ preventScroll: false });
            run.focus = false;
        }
    }

    function fmtTime(s) {
        var m = Math.floor(s / 60);
        var r = s % 60;
        return m + ':' + (r < 10 ? '0' : '') + r;
    }

    function renderSummary() {
        var v = run.view;
        var s = v.summary;
        var rw = s.reward || null;
        var title = v.mode === 'marathon' ? t('marathon_over') : (s.passed ? t('passed') : t('not_passed'));
        var h = '<section class="bvp-card bvp-sum ' + (s.passed ? 'is-ok' : 'is-bad') + '" aria-labelledby="bvp-sum-h"><p class="bvp-level__n">' + esc(t('result')) + '</p>'
            + '<h1 class="bvp-h1" id="bvp-sum-h" tabindex="-1"><span aria-hidden="true">' + (s.passed ? '🏆' : '🔧') + '</span> ' + esc(title) + '</h1>';
        if (s.clean && s.passed) {
            h += '<p class="bvp-chip is-done">✔ ' + esc(t('clean_run')) + '</p>';
        }
        h += '<dl class="bvp-stats">'
            + '<div><dt>' + esc(t('found')) + '</dt><dd>' + s.found + ' ' + esc(t('of')) + ' ' + s.bugs + '</dd></div>'
            + '<div><dt>' + esc(t('false')) + '</dt><dd>' + s.false + '</dd></div>'
            + '<div><dt>' + esc(t('missed_n')) + '</dt><dd>' + s.missed + '</dd></div>'
            + '<div><dt>' + esc(t('time')) + '</dt><dd>' + fmtTime(s.time_sec) + '</dd></div>'
            + '<div><dt>' + esc(t('points')) + '</dt><dd>' + s.points + ' (' + s.score + '%)</dd></div>'
            + (v.mode === 'marathon' ? '<div><dt>' + esc(t('best_streak')) + '</dt><dd>' + s.best_streak + '</dd></div><div><dt>' + esc(t('answers')) + '</dt><dd>' + s.answered + '</dd></div>' : '')
            + '<div class="bvp-stats__xp"><dt>' + esc(rw && rw.guest ? t('would_earn') : t('xp')) + '</dt><dd>+' + (s.xp + s.bonus_xp) + ' XP</dd></div></dl>';
        if (s.pass_no > 1) {
            h += '<p class="bvp-muted">' + esc(t('repeat_coef')) + s.coef + '% (' + esc(t('passes')) + ': ' + s.pass_no + ')</p>';
        }
        (s.bonus || []).forEach(function (b) {
            h += '<p class="bvp-chip is-open">' + esc(t('bonus')) + ' +' + b.xp + ' XP</p>';
        });
        if (!s.rated) {
            h += '<p class="bvp-chip is-locked">' + esc(t('unrated')) + ': ' + esc(s.unrated_reason === 'limit' ? t('unrated_limit') : t('unrated_fast')) + '</p>';
        }
        if (!s.passed && v.mode !== 'marathon') {
            h += '<p class="bvp-muted">' + esc(t('pass_rule').replace('{pct}', s.pass_rule.pct).replace('{fa}', s.pass_rule.fa)) + '</p>';
        }
        if (rw && rw.progress && rw.progress.rank_up) {
            h += '<p class="bvp-chip is-done">⭐ ' + esc(t('rank_up')) + ': ' + esc(rw.progress.rank.title) + '</p>';
        }
        if (rw && rw.guest) {
            h += '<p class="bvp-guest"><a class="bvp-link" href="' + esc(cfg.register) + '">' + esc(t('guest_save')) + '</a></p>';
        }
        if (s.missed_list && s.missed_list.length) {
            h += '<h2>' + esc(t('you_missed')) + '</h2><ul class="bvp-missed">';
            s.missed_list.forEach(function (m) {
                h += '<li><b>' + esc(m.machine) + ' · ' + esc(t('step')) + ' ' + m.step + ':</b> ' + esc(m.action) + ' — <i>' + esc(m.el) + '</i> (' + esc(m.kind) + '). '
                    + esc(m.why) + ' <span class="bvp-muted">' + esc(t('expected')) + ': ' + esc(m.exp) + ' · ' + esc(t('actual')) + ': ' + esc(m.act) + '</span></li>';
            });
            h += '</ul>';
        }
        if (s.terms && s.terms.length) {
            h += '<h2>' + esc(t('learned')) + '</h2><ul class="bvp-terms">' + s.terms.map(function (x) {
                return '<li><b lang="en">' + esc(x.en) + '</b>' + (x.tr ? ' — ' + esc(x.tr) : '') + ': ' + esc(x.about) + '</li>';
            }).join('') + '</ul>';
        }
        // дії
        var acts = '';
        var st = run.start || {};
        if (v.mode === 'free') {
            acts += '<button type="button" class="bvp-btn bvp-btn--big" data-again>' + esc(t('next_try')) + '</button><button type="button" class="bvp-btn bvp-btn--ghost" data-go="free">' + esc(t('other_machine')) + '</button>';
        } else if (v.mode === 'marathon') {
            acts += '<button type="button" class="bvp-btn bvp-btn--big" data-again>' + esc(t('again')) + '</button><button type="button" class="bvp-btn bvp-btn--ghost" data-go="me">' + esc(t('me')) + '</button>';
        } else {
            acts += '<button type="button" class="bvp-btn bvp-btn--ghost" data-again>' + esc(t('again')) + '</button><button type="button" class="bvp-btn bvp-btn--ghost" data-go="free">' + esc(t('other_machine')) + '</button>';
            var nxt = data && data.levels.filter(function (l) { return l.id === (st.level || v.level) + 1; })[0];
            if (nxt && nxt.state !== 'locked') {
                acts += '<button type="button" class="bvp-btn bvp-btn--big" data-level="' + nxt.id + '">' + esc(t('next_level')) + ' →</button>';
            }
            acts += '<button type="button" class="bvp-btn bvp-btn--ghost" data-go="campaign">' + esc(t('to_map')) + '</button>';
        }
        h += '<div class="bvp-acts">' + acts + '</div>';
        if (v.mode === 'campaign' && s.passed && s.pass_no === 1) {
            h += data && data.exam ? '<p><a class="bvp-link" href="' + esc(data.exam.href) + '">' + esc(t('exam_offer')) + ': ' + esc(data.exam.title) + '</a></p>'
                : (data && data.guest ? '<p class="bvp-muted">' + esc(t('exam_guest')) + '</p>' : '');
        }
        h += '</section>';
        app.innerHTML = tabs(v.mode === 'campaign' ? 'campaign' : v.mode) + h;
        var f = document.getElementById('bvp-sum-h');
        if (f && run.focus !== false) {
            f.focus();
        }
    }

    // ---------- Дії ----------
    function loadState() {
        return api('state').then(function (r) {
            if (r.ok) {
                data = r;
                if (r.credited && r.credited.credited > 0) {
                    toast('+' + r.credited.xp + ' XP');
                }
            }
            return r;
        });
    }

    function render() {
        if (!data) {
            app.innerHTML = '<p class="bvp-card">' + esc(t('error')) + '</p>';
            return;
        }
        if (screen === 'run' && run) {
            return renderRun(run.showFb);
        }
        ({ campaign: renderCampaign, free: renderFree, marathon: renderMarathon, me: renderMe }[screen] || renderCampaign)();
    }

    function go(s) {
        screen = s;
        run = null;
        pick = null;
        try { sessionStorage.removeItem(TOKEN_KEY); } catch (e) { /* */ }
        var url = new URL(window.location.href);
        url.searchParams.set('mode', s);
        url.searchParams.delete('level');
        history.replaceState(null, '', url.toString());
        loadState().then(render);
        window.scrollTo(0, 0);
    }

    function start(opts) {
        if (busy) {
            return;
        }
        busy = true;
        api('start', opts).then(function (r) {
            busy = false;
            if (!r.ok) {
                toast(errText(r.error));
                return;
            }
            run = { token: r.token, view: r.view, start: opts, showFb: false, focus: true };
            try { sessionStorage.setItem(TOKEN_KEY, r.token); } catch (e) { /* */ }
            pick = null;
            screen = 'run';
            readyAt = Date.now() + MIN_STEP_MS;
            render();
            window.scrollTo(0, 0);
        });
    }

    function answer(verdict, el, kind) {
        if (busy || !run || !run.view.step) {
            return;
        }
        busy = true;
        var step = run.view.step;
        api('answer', { token: run.token, n: step.n, verdict: verdict, el: el || null, kind: kind || null }).then(function (r) {
            busy = false;
            if (!r.ok) {
                if (r.error === 'too_fast') {
                    readyAt = Date.now() + (r.wait_ms || 800);
                    toast(t('too_fast'));
                    render();
                    return;
                }
                if (r.view) {
                    run.view = r.view;
                    render();
                }
                toast(errText(r.error));
                return;
            }
            run.view = r.view;
            run.showFb = true;
            run.focus = true;
            pick = null;
            beep(r.view.feedback && r.view.feedback.correct);
            if (r.view.summary) {
                try { sessionStorage.removeItem(TOKEN_KEY); } catch (e) { /* */ }
                loadState();
            }
            render();
        });
    }

    function next() {
        if (!run) {
            return;
        }
        run.showFb = false;
        run.focus = true;
        readyAt = Date.now() + MIN_STEP_MS;
        if (run.view.summary) {
            loadState().then(function () { renderSummary(); window.scrollTo(0, 0); });
            return;
        }
        render();
        var a = document.getElementById('bvp-action');
        if (a && a.scrollIntoView) {
            a.scrollIntoView({ block: 'nearest', behavior: reduced ? 'auto' : 'smooth' });
        }
    }

    function stop() {
        if (!run || busy) {
            return;
        }
        busy = true;
        api('stop', { token: run.token }).then(function (r) {
            busy = false;
            try { sessionStorage.removeItem(TOKEN_KEY); } catch (e) { /* */ }
            if (r.ok && r.view.summary && run.view.mode === 'marathon') {
                run.view = r.view;
                run.showFb = false;
                loadState().then(renderSummary);
                return;
            }
            go(run.view.mode === 'campaign' ? 'campaign' : run.view.mode);
        });
    }

    app.addEventListener('click', function (e) {
        var b = e.target.closest('button, a');
        if (!b || !app.contains(b)) {
            return;
        }
        if (b.hasAttribute('data-go')) {
            go(b.getAttribute('data-go'));
        } else if (b.hasAttribute('data-sound')) {
            soundOn = !soundOn;
            try { localStorage.setItem('bvp_sound', soundOn ? '1' : '0'); } catch (x) { /* */ }
            b.setAttribute('aria-pressed', soundOn ? 'true' : 'false');
            b.textContent = '🔊 ' + t('sound') + ': ' + (soundOn ? t('on') : t('off'));
            beep(true);
        } else if (b.hasAttribute('data-level')) {
            start({ mode: 'campaign', level: parseInt(b.getAttribute('data-level'), 10) });
        } else if (b.hasAttribute('data-start-free')) {
            var m = app.querySelector('input[name="bvp-m"]:checked');
            freeSel.machine = m ? m.value : 'random';
            start({ mode: 'free', machine: freeSel.machine, tier: freeSel.tier });
        } else if (b.hasAttribute('data-start-mar')) {
            start({ mode: 'marathon', tier: marSel.tier });
        } else if (b.hasAttribute('data-again')) {
            start(run && run.start ? run.start : { mode: 'free', machine: 'random', tier: 'junior' });
        } else if (b.hasAttribute('data-verdict')) {
            var verdict = b.getAttribute('data-verdict');
            if (verdict === 'ok' || run.view.tier === 'junior') {
                answer(verdict);
            } else {
                pick = { phase: 'el', el: null };
                renderRun(false);
            }
        } else if (b.hasAttribute('data-el')) {
            pick.el = b.getAttribute('data-el');
            if (run.view.tier === 'senior') {
                pick.phase = 'kind';
                renderRun(false);
            } else {
                answer('bug', pick.el);
            }
        } else if (b.hasAttribute('data-kind')) {
            answer('bug', pick.el, b.getAttribute('data-kind'));
        } else if (b.hasAttribute('data-cancel')) {
            pick = null;
            renderRun(false);
        } else if (b.hasAttribute('data-next')) {
            next();
        } else if (b.hasAttribute('data-stop')) {
            stop();
        }
    });

    app.addEventListener('change', function (e) {
        var n = e.target;
        if (n.name === 'bvp-ft') {
            freeSel.tier = n.value;
            var m = app.querySelector('input[name="bvp-m"]:checked');
            freeSel.machine = m ? m.value : 'random';
            renderFree();
        } else if (n.name === 'bvp-mt') {
            marSel.tier = n.value;
        } else if (n.name === 'bvp-m') {
            freeSel.machine = n.value;
        }
    });

    // ---------- Перемикач мови на місці ----------
    var prevHook = window.alhLangInPlace;
    window.alhLangInPlace = function (next) {
        var p = typeof prevHook === 'function' ? prevHook(next) : true;
        return Promise.resolve(p).then(function (ok) {
            if (ok === false) {
                return false;
            }
            lang = next;
            S = cfg.str[lang] || cfg.str.uk;
            if (root) {
                root.setAttribute('lang', lang);
            }
            var jobs = [loadState()];
            if (run) {
                jobs.push(api('view', { token: run.token }).then(function (r) {
                    if (r.ok) {
                        // розбір і крок, на який щойно відповіли, сервер повертає вже новою мовою
                        run.view = r.view;
                        run.showFb = run.showFb && !!r.view.feedback;
                    }
                }));
            }
            return Promise.all(jobs).then(function () {
                render();
                return true;
            });
        });
    };

    // ---------- Старт сторінки ----------
    var saved = null;
    try { saved = sessionStorage.getItem(TOKEN_KEY); } catch (e) { /* */ }
    loadState().then(function () {
        if (saved) {
            return api('view', { token: saved }).then(function (r) {
                if (r.ok && r.view.status === 'active' && r.view.step && r.view.mode === cfg.mode) {
                    run = { token: saved, view: r.view, showFb: false, focus: true,
                        start: { mode: r.view.mode, level: r.view.level, tier: r.view.tier, machine: r.view.mode === 'free' && r.view.head ? r.view.head.machine : '' } };
                    screen = 'run';
                    readyAt = Date.now() + MIN_STEP_MS;
                } else {
                    try { sessionStorage.removeItem(TOKEN_KEY); } catch (e) { /* */ }
                }
            });
        }
        if (!run && cfg.mode === 'campaign' && cfg.level > 0 && data) {
            var lv = data.levels.filter(function (l) { return l.id === cfg.level; })[0];
            if (lv && lv.state !== 'locked') {
                start({ mode: 'campaign', level: lv.id });
            }
        }
    }).then(render);
})();
