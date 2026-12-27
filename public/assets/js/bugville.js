/* AI LAB HUB — «Багвіль»: сторінки гри (крок 3).
 *
 * Шапка: «Назад» (history.back на тому ж сайті, інакше резервна адреса) і «Поділитися» (navigator.share або копія
 * посилання; без кнопок соцмереж — у грі немає зовнішніх посилань).
 * Місія (#bv-game): state → start → сцена; hint → підказка; check → результат, розбір, чарівне слово, нагорода.
 * Відповідей у браузері немає: сервер дає лише сцену з одноразовими id і після перевірки — розбір.
 * Тексти сервера вставляються лише через textContent. Нічого не пишеться в localStorage; у sessionStorage — лише те,
 * що гість закрив пропозицію «зберегти» (до кінця сеансу, MAIN_TASK розділ 8).
 *
 * Інтерактивні сцени Розділу 1 (window.BVScene, нижче): спільний шар — майстер Гайка (SVG, моргання, антена,
 * act('wave'|'jump'|'cheer')), штамп «Знайдено», сплив, колекція поломок як міні-звіт (ввели → сталося → мало бути),
 * журнал спроб, фінал із зірками й карткою чарівного слова, звук (вимкнено, вмикається кнопкою; Web Audio, без файлів).
 * Сцена «Автомат» (input_machine): кожне «Купити» — запит scene_act; що сталося і чи це поломка, вирішує лише сервер.
 */
(function () {
    'use strict';

    function el(tag, cls, text) {
        var n = document.createElement(tag);
        if (cls) { n.className = cls; }
        if (text !== undefined && text !== null) { n.textContent = String(text); }
        return n;
    }
    function svgEl(markup) {
        var t = document.createElement('template');
        t.innerHTML = markup.trim();   // лише власні сталі розмітки з цього файлу, без даних сервера
        return t.content.firstChild;
    }
    /** Текст сервера з <b>…</b>: усе екрануємо, дозволяємо лише b. */
    function setRich(node, text) {
        var safe = String(text).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/&lt;(\/?)b&gt;/g, '<$1b>');
        node.innerHTML = safe;
    }
    var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // ---------- Звук: вимкнено, поки гравець не ввімкне ----------
    var Sound = {
        on: false, ctx: null,
        tone: function (f, d, type, delay) {
            if (!Sound.on) { return; }
            try {
                Sound.ctx = Sound.ctx || new (window.AudioContext || window.webkitAudioContext)();
                var o = Sound.ctx.createOscillator(), g = Sound.ctx.createGain(), t = Sound.ctx.currentTime + (delay || 0);
                o.type = type || 'sine'; o.frequency.value = f;
                g.gain.setValueAtTime(0.12, t); g.gain.exponentialRampToValueAtTime(0.001, t + d);
                o.connect(g); g.connect(Sound.ctx.destination); o.start(t); o.stop(t + d);
            } catch (e) { /* без звуку */ }
        },
        button: function () {
            var b = el('button', 'bvs-chip__btn', 'Звук: вимк.');
            b.type = 'button';
            b.setAttribute('aria-pressed', 'false');
            b.addEventListener('click', function () {
                Sound.on = !Sound.on;
                b.textContent = 'Звук: ' + (Sound.on ? 'увімк.' : 'вимк.');
                b.setAttribute('aria-pressed', String(Sound.on));
                Sound.tone(660, 0.12);
            });
            return b;
        }
    };

    // ---------- Майстер Гайка (оригінальний SVG із затвердженого прототипу) ----------
    var MENTOR_SVG = '<svg class="bvs-mentor__svg" viewBox="0 0 120 124" aria-hidden="true" focusable="false"><g class="hero">'
        + '<g class="ant"><line x1="60" y1="16" x2="60" y2="30" stroke="#f2f5ff" stroke-width="4"/><circle cx="60" cy="12" r="7" fill="#ffd23f"/></g>'
        + '<g class="armL"><line x1="26" y1="88" x2="16" y2="68" stroke="#3a2a00" stroke-width="3" stroke-linecap="round"/><circle cx="15" cy="64" r="8" fill="#ff6b5b" stroke="#3a2a00" stroke-width="2"/></g>'
        + '<g class="armR"><line x1="94" y1="88" x2="104" y2="68" stroke="#3a2a00" stroke-width="3" stroke-linecap="round"/><circle cx="105" cy="64" r="8" fill="#ff6b5b" stroke="#3a2a00" stroke-width="2"/></g>'
        + '<rect x="24" y="30" width="72" height="62" rx="20" fill="#ffd23f" stroke="#3a2a00" stroke-width="3"/>'
        + '<rect x="42" y="92" width="36" height="24" rx="8" fill="#ff6b5b" stroke="#3a2a00" stroke-width="3"/>'
        + '<g class="eyes"><circle cx="46" cy="56" r="9" fill="#fff"/><circle cx="74" cy="56" r="9" fill="#fff"/>'
        + '<circle cx="48" cy="58" r="4.5" fill="#1b2559"/><circle cx="76" cy="58" r="4.5" fill="#1b2559"/></g>'
        + '<path class="mouth" d="M46 74 Q60 88 74 74" fill="none" stroke="#3a2a00" stroke-width="4" stroke-linecap="round"/></g></svg>';
    var MOODS = { happy: 'M46 74 Q60 88 74 74', neutral: 'M48 78 H72', wow: 'M52 76 Q60 94 68 76 Q60 68 52 76 Z' };

    function Mentor() {
        this.svg = svgEl(MENTOR_SVG);
        this.bubble = el('p', 'bvs-say');
        this.timer = null;
    }
    Mentor.prototype.say = function (text, mood) {
        setRich(this.bubble, text);
        var m = this.svg.querySelector('.mouth');
        m.setAttribute('d', MOODS[mood || 'happy']);
        m.setAttribute('fill', mood === 'wow' ? '#3a2a00' : 'none');
    };
    Mentor.prototype.act = function (kind, ms) {
        var s = this.svg;
        s.classList.remove('jump', 'wave', 'cheer');
        void s.getBoundingClientRect();
        s.classList.add(kind);
        clearTimeout(this.timer);
        this.timer = setTimeout(function () { s.classList.remove(kind); }, ms || 1200);
    };

    // ---------- Ефекти: штамп і сплив ----------
    function stamp(stage, text) {
        var d = el('div', 'bvs-stamp', text);
        d.setAttribute('aria-hidden', 'true');
        stage.appendChild(d);
        setTimeout(function () { if (d.parentNode) { d.parentNode.removeChild(d); } }, 1450);
    }
    function pop(stage, anchor, text) {
        var r = anchor.getBoundingClientRect(), p = stage.getBoundingClientRect();
        var d = el('div', 'bvs-pop', text);
        d.setAttribute('aria-hidden', 'true');
        d.style.left = Math.max(0, r.left - p.left + r.width / 2 - 30) + 'px';
        d.style.top = (r.top - p.top) + 'px';
        stage.appendChild(d);
        setTimeout(function () { if (d.parentNode) { d.parentNode.removeChild(d); } }, 1300);
    }

    // ---------- Колекція знайдених поломок (міні-звіт) ----------
    function Collection(total) {
        this.total = total;
        this.cards = [];
        this.list = el('ul', 'bvs-slots');
        this.count = el('span', null, '0');
        this.render();
    }
    Collection.prototype.add = function (card) {
        this.cards.push(card);
        this.render();
    };
    Collection.prototype.render = function () {
        var ul = this.list;
        while (ul.firstChild) { ul.removeChild(ul.firstChild); }
        for (var i = 0; i < this.total; i++) {
            var c = this.cards[i];
            if (!c) { ul.appendChild(el('li', 'bvs-slot', '? невідома поломка')); continue; }
            var li = el('li', 'bvs-slot is-found');
            li.appendChild(el('h4', null, '✓ ' + c.title));
            var dl = el('dl');
            var lb = c.labels || ['Ввели', 'Сталося', 'Мало бути'];   // «Скринька звітів» має свої підписи (Було / Стало / Чому)
            [[lb[0], c.inp], [lb[1], c.got], [lb[2], c.exp]].forEach(function (p) {
                dl.appendChild(el('dt', null, p[0]));
                dl.appendChild(el('dd', null, p[1]));
            });
            li.appendChild(dl);
            ul.appendChild(li);
        }
        this.count.textContent = String(this.cards.length);
    };

    // ---------- Журнал спроб ----------
    function Log() {
        this.items = [];
        this.list = el('ul', 'bvs-log');
        this.render();
    }
    Log.prototype.add = function (input, text, isBug) {
        this.items.unshift({ v: input === '' ? '—' : input, t: text, bug: isBug });
        this.render();
    };
    Log.prototype.render = function () {
        var ul = this.list;
        while (ul.firstChild) { ul.removeChild(ul.firstChild); }
        if (!this.items.length) { ul.appendChild(el('li', null, 'Поки порожньо. Спробуйте щось ввести.')); return; }
        this.items.slice(0, 12).forEach(function (e) {
            var li = el('li', e.bug === true ? 'is-bug' : '');
            li.appendChild(el('code', null, e.v));   // ввід гравця — лише textContent
            li.appendChild(el('span', null, (e.bug === true ? '⚠ ' : (e.bug === false ? '✓ ' : '')) + e.t));   // null — без оцінки
            ul.appendChild(li);
        });
    };

    // ---------- Фінал: зірки, нагорода, картка чарівного слова ----------
    var STAR = '<svg class="bvs-star" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 2l3 6.5 7 .9-5.2 4.8 1.4 7L12 17.8 5.8 21.2l1.4-7L2 9.4l7-.9z" fill="#ffd23f" stroke="#3a2a00" stroke-width="1.2" stroke-linejoin="round"/></svg>';

    /** o: {title, stars, chips: [text], word: {word, say, meaning}|null, note, extra(node), actions: [{text, href|onClick, primary}]} */
    function finale(o) {
        var ov = el('div', 'bvs-overlay');
        ov.setAttribute('role', 'dialog');
        ov.setAttribute('aria-modal', 'true');
        ov.setAttribute('aria-labelledby', 'bvs-rt');
        var box = el('div', 'bvs-result');
        var h = el('h2', null, o.title);
        h.id = 'bvs-rt';
        h.tabIndex = -1;
        box.appendChild(h);
        var row = el('div', 'bvs-starrow');
        row.setAttribute('role', 'img');
        row.setAttribute('aria-label', 'Зірок: ' + o.stars + ' з 3');
        for (var i = 1; i <= 3; i++) {
            var s = svgEl(STAR);
            if (i > o.stars) { s.classList.add('is-off'); }
            row.appendChild(s);
        }
        box.appendChild(row);
        var chips = el('div', 'bvs-reward');
        (o.chips || []).forEach(function (t) { chips.appendChild(el('span', 'bvs-chip', t)); });
        box.appendChild(chips);
        if (o.word && o.word.word) {
            var flip = el('button', 'bvs-flip');
            flip.type = 'button';
            flip.setAttribute('aria-pressed', 'false');
            flip.setAttribute('aria-label', 'Перевернути картку чарівного слова');
            var inner = el('span', 'bvs-flip__in');
            inner.appendChild(el('span', 'bvs-face bvs-face--f', 'Натисніть, щоб відкрити чарівне слово'));
            var back = el('span', 'bvs-face bvs-face--b');
            var w = el('strong', null, o.word.word);
            w.setAttribute('lang', 'en');
            back.appendChild(w);
            back.appendChild(el('em', null, o.word.meaning));
            back.appendChild(el('small', null, '[' + o.word.say + ']'));
            if (o.word.example) {
                flip.classList.add('has-example');
                var ex = el('small', 'bvs-face__ex', '«' + o.word.example + '»');
                ex.setAttribute('lang', 'en');
                back.appendChild(ex);
                if (o.word.example_tr) { back.appendChild(el('small', 'bvs-face__tr', o.word.example_tr)); }
            }
            var more = el('a', 'bvs-face__book', '📖 Книга чарівних слів');
            more.href = 'bugville-words.php';
            inner.appendChild(back);
            flip.appendChild(inner);
            flip.addEventListener('click', function () {
                var on = flip.classList.toggle('is-on');
                flip.setAttribute('aria-pressed', String(on));
                flip.setAttribute('aria-label', on ? 'Чарівне слово: ' + o.word.word + ' — ' + o.word.meaning : 'Перевернути картку чарівного слова');
            });
            box.appendChild(flip);
            box.appendChild(more);   // посилання на Книгу — під карткою слова
        }
        if (o.note) { box.appendChild(el('p', 'bvs-note', o.note)); }
        if (o.extra) { o.extra(box); }
        var act = el('p', 'bvs-actions');
        (o.actions || []).forEach(function (a) {
            var b = a.href ? el('a', 'bvs-btn' + (a.primary ? '' : ' bvs-btn--ghost'), a.text) : el('button', 'bvs-btn' + (a.primary ? '' : ' bvs-btn--ghost'), a.text);
            if (a.href) { b.href = a.href; } else { b.type = 'button'; b.addEventListener('click', function () { close(); a.onClick(); }); }
            act.appendChild(b);
        });
        box.appendChild(act);
        ov.appendChild(box);
        document.body.appendChild(ov);
        var prev = document.activeElement;
        function close() {
            document.removeEventListener('keydown', onKey);
            if (ov.parentNode) { ov.parentNode.removeChild(ov); }
            if (prev && prev.focus) { prev.focus(); }
        }
        function onKey(e) {   // фокус лишається всередині вікна
            if (e.key !== 'Tab') { return; }
            var f = box.querySelectorAll('button, a[href]');
            if (!f.length) { return; }
            var first = f[0], last = f[f.length - 1];
            if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
            else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
        }
        document.addEventListener('keydown', onKey);
        Sound.tone(523, 0.15); Sound.tone(659, 0.15, 'sine', 0.15); Sound.tone(784, 0.3, 'sine', 0.3);
        h.focus();
        return { close: close, box: box };
    }

    // ---------- Сцена «Автомат» ----------
    var BOTTLE_COLORS = ['#ffd23f', '#9be15d', '#ff9f43'];
    function bottle(c) {
        return svgEl('<svg viewBox="0 0 24 48" width="22" height="44" aria-hidden="true" focusable="false"><rect x="8" y="1" width="8" height="6" rx="2" fill="#e8ecff"/>'
            + '<path d="M8 7h8l3 9v28a3 3 0 0 1-3 3H8a3 3 0 0 1-3-3V16z" fill="' + c + '"/><rect x="5" y="22" width="14" height="12" fill="#fff" opacity=".85"/>'
            + '<circle cx="12" cy="28" r="3" fill="' + c + '"/><path d="M8 18v24" stroke="#fff" stroke-opacity=".5" stroke-width="2"/></svg>');
    }
    function coin() {
        return svgEl('<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="10" fill="#ffd23f" stroke="#a87a00" stroke-width="2"/><circle cx="12" cy="12" r="5.5" fill="none" stroke="#a87a00" stroke-width="1.5"/></svg>');
    }
    var BACKDROP = '<div class="bvs-backdrop" aria-hidden="true">'
        + '<svg class="bvs-stars" viewBox="0 0 400 200" preserveAspectRatio="none" focusable="false"><g fill="#fff" opacity=".9"><circle cx="30" cy="30" r="1.6"/><circle cx="90" cy="70" r="1.2"/><circle cx="150" cy="22" r="1.8"/><circle cx="240" cy="55" r="1.3"/><circle cx="310" cy="25" r="1.7"/><circle cx="370" cy="75" r="1.2"/><circle cx="200" cy="100" r="1"/><circle cx="60" cy="120" r="1.1"/></g></svg>'
        + '<svg class="bvs-houses" viewBox="0 0 400 90" preserveAspectRatio="none" focusable="false"><g fill="#1b2a6e"><path d="M0 90V50l30-22 30 22v40z"/><path d="M70 90V40h46v50z"/><path d="M290 90V46l34-24 34 24v44z"/><path d="M360 90V58h40v32z"/></g><g fill="#ffd23f"><rect x="22" y="56" width="10" height="12"/><rect x="80" y="50" width="10" height="12"/><rect x="98" y="50" width="10" height="12"/><rect x="316" y="52" width="10" height="12"/></g></svg></div>';

    /**
     * o: {host, scene, token, api(action, data) → Promise, word, onRestart(), nextUrl, reward(node, r), setWho(r), toast(msg), err(code)}
     */
    function machine(o) {
        var sc = o.scene;
        var busy = false;
        var done = false;
        var hints = null;
        var hintN = 0;
        var host = o.host;
        while (host.firstChild) { host.removeChild(host.firstChild); }
        host.setAttribute('aria-busy', 'false');

        var root = el('div', 'bvs');
        // верхній рядок: гаманець сцени (іграшковий) і звук
        var top = el('div', 'bvs-top');
        var stats = el('div', 'bvs-stats');
        var walletNum = el('span', null, String(sc.wallet || 0));
        if (!sc.claim) {
            var chipW = el('div', 'bvs-chip');
            chipW.title = 'Іграшкові монети автомата (не монети гри)';
            chipW.appendChild(el('i', null, '●'));
            chipW.appendChild(walletNum);
            chipW.appendChild(document.createTextNode(' у гаманці'));
            var refill = el('button', 'bvs-chip__btn', '+');
            refill.type = 'button';
            refill.setAttribute('aria-label', 'Поповнити гаманець');
            refill.addEventListener('click', function () { send('refill', ''); });
            chipW.appendChild(refill);
            stats.appendChild(chipW);
        }
        var chipS = el('div', 'bvs-chip');
        chipS.appendChild(Sound.button());
        stats.appendChild(chipS);
        top.appendChild(stats);
        root.appendChild(top);

        var grid = el('div', 'bvs-grid');
        // ----- сцена -----
        var stage = el('section', 'bvs-scene');
        stage.setAttribute('aria-label', 'Автомат: ' + sc.good);
        stage.appendChild(svgEl(BACKDROP));
        var mach = el('div', 'bvs-machine');
        var sign = el('div', 'bvs-sign', sc.sign);
        sign.appendChild(el('small', null, sc.sign_sub));
        mach.appendChild(sign);
        var body = el('div', 'bvs-mbody');
        var win = el('div', 'bvs-window');
        win.setAttribute('role', 'img');
        win.setAttribute('aria-label', 'У вітрині ' + sc.shelf + ' пляшок');
        var n = Math.min(12, sc.shelf || 0), k = 0;
        for (var r = 0; r < 3; r++) {
            var shelf = el('div', 'bvs-shelf');
            for (var i = 0; i < 4; i++) {
                if (k < n) { shelf.appendChild(bottle(BOTTLE_COLORS[(r + i) % 3])); } else { shelf.appendChild(el('span', 'bvs-gap')); }
                k++;
            }
            win.appendChild(shelf);
        }
        body.appendChild(win);
        var pad = el('div', 'bvs-pad');
        var lcdw = el('div', 'bvs-lcdwrap');
        var lab = el('label', null, sc.label);
        lab.htmlFor = 'bvs-qty';
        var lcd = el('input', 'bvs-lcd');
        lcd.id = 'bvs-qty';
        lcd.type = 'text';
        lcd.autocomplete = 'off';
        lcd.spellcheck = false;
        lcd.placeholder = sc.placeholder;
        lcd.maxLength = sc.max_input || 30;
        lcdw.appendChild(lab);
        lcdw.appendChild(lcd);
        pad.appendChild(lcdw);
        var msg = el('div', 'bvs-msg', sc.claim ? 'Внесіть суму: впишіть число або натисніть купюру.' : 'Введіть, скільки пляшок хочете.');
        msg.setAttribute('aria-live', 'polite');
        msg.setAttribute('role', 'status');
        pad.appendChild(msg);
        var keys = el('div', 'bvs-keys');
        if (sc.keys) {
            sc.keys.forEach(function (kk) {
                var b = el('button', null, kk === '-' ? '−' : kk);
                b.type = 'button';
                b.setAttribute('data-k', kk);
                if (kk === '-') { b.setAttribute('aria-label', 'мінус'); }
                if (kk === '.') { b.setAttribute('aria-label', 'крапка'); }
                keys.appendChild(b);
            });
            if (sc.letters) {
                var lt = el('button', 'is-wide', 'літери');
                lt.type = 'button';
                lt.setAttribute('data-k', 'abc');
                keys.appendChild(lt);
            }
            var cb = el('button', null, 'C');
            cb.type = 'button';
            cb.setAttribute('data-k', 'C');
            cb.setAttribute('aria-label', 'стерти');
            keys.appendChild(cb);
        } else if (sc.notes) {
            keys.classList.add('is-notes');
            sc.notes.forEach(function (nt) {
                var b = el('button', null, nt + ' грн');
                b.type = 'button';
                b.setAttribute('data-set', String(nt));
                keys.appendChild(b);
            });
        }
        keys.addEventListener('click', function (e) {
            var b = e.target.closest('button');
            if (!b) { return; }
            var kk = b.getAttribute('data-k');
            var set = b.getAttribute('data-set');
            if (set !== null) { lcd.value = set; }
            else if (kk === 'C') { lcd.value = ''; }
            else if (lcd.value.length + kk.length <= lcd.maxLength) { lcd.value += kk; }
            Sound.tone(440, 0.05, 'square');
        });
        pad.appendChild(keys);
        var buy = el('button', 'bvs-buy', sc.buy);
        buy.type = 'button';
        buy.addEventListener('click', function () { send('buy', lcd.value); });
        pad.appendChild(buy);
        var claim = null;
        if (sc.claim) {
            claim = el('button', 'bvs-claim', 'Решта неправильна');
            claim.type = 'button';
            claim.addEventListener('click', function () { send('claim', lcd.value); });
            pad.appendChild(claim);
        }
        lcd.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); send('buy', lcd.value); } });
        body.appendChild(pad);
        var stk = el('div', 'bvs-sticker');
        stk.appendChild(document.createTextNode(sc.sticker[0]));
        stk.appendChild(el('span', null, sc.sticker[1]));
        stk.appendChild(document.createTextNode(sc.sticker[2]));
        body.appendChild(stk);
        mach.appendChild(body);
        var tray = el('div', 'bvs-tray');
        tray.setAttribute('aria-label', 'Лоток автомата');
        tray.setAttribute('role', 'img');
        mach.appendChild(tray);
        stage.appendChild(mach);
        stage.appendChild(el('div', 'bvs-ground'));
        grid.appendChild(stage);

        // ----- бічна колонка (спільна для всіх сцен) -----
        var P = sidePanel(o, sc, {
            title: sc.good.charAt(0).toUpperCase() + sc.good.slice(1) + ': автомат перевірено!',
            again: 'Пройти ще раз (новий автомат)',
            busy: function () { return busy; },
            say: function (t) { msg.textContent = t; }
        });
        grid.appendChild(P.side);
        root.appendChild(grid);
        host.appendChild(root);
        var mentor = P.mentor, coll = P.coll, log = P.log;
        var found = 0;
        function updateSubmit(can) { P.update(found, can); }

        function drop(goods, change) {
            while (tray.firstChild) { tray.removeChild(tray.firstChild); }
            var items = [];
            for (var j = 0; j < Math.min(goods, 8); j++) { items.push(bottle(BOTTLE_COLORS[j % 3])); }
            if (change !== null && change !== undefined) {
                for (var c = 0; c < Math.min(4, Math.max(1, Math.round(change / 20))); c++) { items.push(coin()); }
                var lbl = el('span', 'bvs-tray__sum', 'решта ' + change + ' грн');
                items.push(lbl);
            }
            items.forEach(function (it, idx) {
                var d = el('div', 'bvs-drop');
                d.style.animationDelay = (idx * 0.12) + 's';
                d.appendChild(it);
                tray.appendChild(d);
                if (it.tagName && it.tagName.toLowerCase() === 'svg') { Sound.tone(300 + idx * 60, 0.1, 'triangle', idx * 0.12); }
            });
            tray.setAttribute('aria-label', 'Лоток: ' + (goods ? goods + ' шт.' : 'порожньо') + (change !== null && change !== undefined ? ', решта ' + change + ' грн' : ''));
        }
        function shake() {
            if (reduced) { return; }
            mach.classList.remove('is-shake');
            void mach.offsetWidth;
            mach.classList.add('is-shake');
        }

        function send(op, input, retry) {
            if (busy || P.done()) { return; }
            busy = true;
            buy.disabled = true;
            o.api('scene_act', { token: o.token, op: op, input: input }).then(function (r) {
                busy = false;
                buy.disabled = false;
                if (!r.ok) {
                    if (r.error === 'conflict' && !retry) { send(op, input, true); return; }
                    if (r.error === 'expired') { o.err('expired'); return; }
                    var t = { too_long: 'Задовге значення: не більше ' + (sc.max_input || 30) + ' символів.',
                        too_many_actions: 'Дій у цій спробі вже ' + sc.max_actions + '. Здайте роботу або почніть заново.',
                        already_checked: 'Роботу вже здано.', rate_limited: 'Забагато натискань за хвилину. Зачекайте трохи.' }[r.error];
                    msg.textContent = t || 'Автомат не відповідає. Спробуйте ще раз.';
                    msg.className = 'bvs-msg is-bad';
                    return;
                }
                var x = r.reaction;
                msg.textContent = (x.tone === 'bad' ? '⚠ ' : '') + x.text;
                msg.className = 'bvs-msg' + (x.tone === 'bad' ? ' is-bad' : '');
                if (x.wallet !== null && x.wallet !== undefined) { walletNum.textContent = String(x.wallet); }
                if (op !== 'refill' && x.result !== 'info') { drop(x.goods || 0, x.change); }
                if (x.result === 'info') {
                    found = r.found;
                    updateSubmit(r.can_submit);
                    return;
                }
                var shown = op === 'claim' ? 'решта ' + (input === '' ? '?' : input) : input;
                if (x.result === 'bug') {
                    shake();
                    Sound.tone(160, 0.35, 'sawtooth');
                    if (x.bug) {
                        log.add(shown, x.bug.title, true);
                        coll.add(x.bug);
                        stamp(stage, 'Знайдено поломку!');
                        pop(stage, lcd, '+1 поломка');
                        if (!reduced) { mentor.act('cheer', 1600); }
                        Sound.tone(660, 0.12, 'sine', 0.25); Sound.tone(880, 0.2, 'sine', 0.4);
                        mentor.say('Оце так! <b>' + x.bug.title + '</b>. ' + (x.bug.say || '') + ' Я записав це в колекцію.', 'wow');
                    } else {
                        log.add(shown, x.bug_title || 'поломка', true);
                        mentor.say('Цю поломку ви вже знайшли. Спробуйте щось інше.', 'neutral');
                    }
                } else if (x.result === 'useless') {
                    log.add(shown, 'майстер не погодився', null);
                    mentor.say(x.text, 'neutral');
                } else {
                    Sound.tone(520, 0.1);
                    if (!reduced) { mentor.act('jump', 600); }
                    // 1.1: правильна й поломана решта виглядають однаково — у журналі лише факт, без оцінки
                    log.add(shown, sc.claim && x.change !== null && x.change !== undefined ? 'решта ' + x.change + ' грн'
                        : (sc.claim ? 'гроші повернуто' : 'працює правильно'), sc.claim ? null : false);
                    mentor.say(sc.claim ? 'Порахуйте решту самі. Якщо автомат схибив, впишіть правильну суму й натисніть <b>«Решта неправильна»</b>.'
                        : 'Тут усе працює як на наліпці. Це теж корисно знати: так видно, де автомат на місці.', 'happy');
                }
                found = r.found;
                updateSubmit(r.can_submit);
            });
        }

        lcd.focus({ preventScroll: true });
    }

    /**
     * Спільна бічна колонка сцени: майстер Гайка з підказками, колекція, журнал, «Здати роботу» → фінал.
     * cfg: {title — заголовок фіналу, again — підпис повтору, busy() — сцена чекає сервера, say(text) — повідомлення сцени}.
     */
    function sidePanel(o, sc, cfg) {
        var done = false;
        var finishing = false;
        var hints = null;
        var hintN = 0;
        var side = el('aside', 'bvs-side');
        var mentor = new Mentor();
        var mc = el('section', 'bvs-card');
        mc.appendChild(el('h3', null, 'Майстер Гайка'));
        var mm = el('div', 'bvs-mentor');
        mm.appendChild(mentor.svg);
        var bub = el('div', 'bvs-bubble');
        bub.setAttribute('aria-live', 'polite');
        bub.appendChild(mentor.bubble);
        var hintBtn = el('button', 'bvs-hintbtn', 'Підказка (мінус одна зірка)');
        hintBtn.type = 'button';
        bub.appendChild(hintBtn);
        mm.appendChild(bub);
        mc.appendChild(mm);
        side.appendChild(mc);

        var coll = new Collection(sc.total);
        var cc = el('section', 'bvs-card');
        // «2 / 5», не «2 з 5»: у верхньому регістрі Rubik літера «З» схожа на цифру 3
        var ch = el('h3', null, 'Зібрані поломки: ');
        ch.appendChild(coll.count);
        ch.appendChild(document.createTextNode(' / ' + sc.total));
        cc.appendChild(ch);
        cc.appendChild(coll.list);
        side.appendChild(cc);

        var log = new Log();
        var lc = el('section', 'bvs-card');
        lc.appendChild(el('h3', null, cfg.logTitle || 'Що ви вводили'));
        lc.appendChild(log.list);
        side.appendChild(lc);

        var submit = el('button', 'bvs-submit');
        submit.type = 'button';
        side.appendChild(submit);
        function update(found, can) {
            submit.disabled = !can;
            submit.textContent = can ? 'Здати роботу майстру (знайдено ' + found + ' з ' + sc.total + ')'
                : 'Здати роботу майстру (потрібно знайти ' + sc.min_found + ')';
        }
        update(0, false);
        mentor.say(sc.intro, 'happy');
        if (!reduced) { mentor.act('wave', 1900); }

        hintBtn.addEventListener('click', function () {
            if (hints) {
                mentor.say(hints[hintN % hints.length], 'happy');
                hintN++;
                if (!reduced) { mentor.act('wave', 1900); }
                return;
            }
            hintBtn.disabled = true;
            o.api('hint', { token: o.token }).then(function (r) {
                hintBtn.disabled = false;
                if (!r.ok) { o.toast('Підказка недоступна'); return; }
                hints = (r.hints && r.hints.length) ? r.hints : [r.hint];
                hintBtn.textContent = 'Ще підказка (безкоштовно)';
                mentor.say(hints[0], 'happy');
                hintN = 1;
                if (!reduced) { mentor.act('wave', 1900); }
            });
        });

        submit.addEventListener('click', function () {
            if (cfg.busy() || done || finishing) { return; }
            finishing = true;
            submit.disabled = true;
            o.api('scene_finish', { token: o.token }).then(function (r) {
                finishing = false;
                if (!r.ok) {
                    if (r.error === 'not_enough') { update(0, false); cfg.say('Щоб здати роботу, знайдіть поломок: щонайменше ' + r.min_found + '.'); return; }
                    if (r.error === 'expired') { o.err('expired'); return; }
                    submit.disabled = false;
                    o.toast('Не вдалося здати роботу. Спробуйте ще раз.');
                    return;
                }
                done = true;
                o.setWho(r);
                var s = r.summary || {};
                var chips = ['Поломок: ' + s.found + ' з ' + s.total];
                var e = r.earned || (r.daily ? null : r.would_earn);   // гостю Поломки дня XP не обіцяємо
                if (e && e.xp > 0) { chips.unshift('+' + e.xp + ' XP'); }
                if (r.earned && r.earned.coins > 0) { chips.push('+' + r.earned.coins + (r.earned.coins % 10 >= 2 && r.earned.coins % 10 <= 4 && (r.earned.coins % 100 < 12 || r.earned.coins % 100 > 14) ? ' монети' : (r.earned.coins % 10 === 1 && r.earned.coins % 100 !== 11 ? ' монета' : ' монет'))); }
                finale({
                    title: o.daily ? o.daily.title + ': роботу здано!' : cfg.title, stars: r.stars || 0, chips: chips, word: o.word,
                    note: (r.explain || '') + (r.hint_used ? ' Підказку використано.' : '') + (r.daily ? ' Завтра буде нова поломка.' : ''),
                    extra: function (b) { o.reward(b, r); },
                    actions: [o.nextUrl ? { text: 'Наступна місія', href: o.nextUrl, primary: true } : null,
                        { text: o.daily ? 'Зіграти ще раз' : cfg.again, onClick: o.onRestart, primary: !o.nextUrl },
                        { text: 'До карти', href: 'bugville-classic.php' }].filter(Boolean)
                });
            });
        });

        return { side: side, mentor: mentor, coll: coll, log: log, update: update, done: function () { return done || finishing; } };
    }

    /** Знахідка(и) від сервера: штамп, сплив, колекція, реакція майстра. Спільне для сцен. */
    function showBugs(P, stage, anchor, x, shownInput) {
        var list = x.bugs || (x.bug ? [x.bug] : []);
        Sound.tone(160, 0.35, 'sawtooth');
        if (list.length) {
            list.forEach(function (b) { P.log.add(shownInput, b.title, true); P.coll.add(b); });
            stamp(stage, list.length > 1 ? 'Знайдено ' + list.length + ' поломки!' : 'Знайдено поломку!');
            pop(stage, anchor, '+' + list.length + ' поломка');
            if (!reduced) { P.mentor.act('cheer', 1600); }
            Sound.tone(660, 0.12, 'sine', 0.25); Sound.tone(880, 0.2, 'sine', 0.4);
            P.mentor.say('Оце так! <b>' + list[0].title + '</b>. ' + (list[0].say || '') + ' Я записав це в колекцію.', 'wow');
        } else {
            P.log.add(shownInput, x.bug_title || 'поломка', true);
            P.mentor.say('Цю поломку ви вже знайшли. Спробуйте щось інше.', 'neutral');
        }
    }

    // ---------- Сцена «Пошта» (form_scene) ----------
    var POST_SVG = '<svg class="bvs-post__svg" viewBox="0 0 120 70" aria-hidden="true" focusable="false">'
        + '<rect x="6" y="22" width="108" height="46" rx="4" fill="#1b2a6e" stroke="#3a4a9a" stroke-width="2"/>'
        + '<path d="M2 24 L60 2 L118 24 Z" fill="#ff6b5b" stroke="#3a2a00" stroke-width="2" stroke-linejoin="round"/>'
        + '<rect x="24" y="30" width="72" height="12" rx="3" fill="#ffd23f"/><text x="60" y="39.5" text-anchor="middle" font-size="8" font-weight="800" fill="#3a2a00" font-family="system-ui">ПОШТА</text>'
        + '<rect x="50" y="46" width="20" height="22" rx="2" fill="#0f1a3d"/><rect x="14" y="48" width="14" height="10" fill="#ffd23f"/><rect x="92" y="48" width="14" height="10" fill="#ffd23f"/></svg>';
    var ENVELOPE = '<svg viewBox="0 0 28 20" width="28" height="20" aria-hidden="true" focusable="false"><rect x="1" y="1" width="26" height="18" rx="2" fill="#fffbe0" stroke="#3a2a00" stroke-width="1.5"/><path d="M1 2 L14 12 L27 2" fill="none" stroke="#3a2a00" stroke-width="1.5"/></svg>';

    function form(o) {
        var sc = o.scene;
        var busy = false;
        var host = o.host;
        while (host.firstChild) { host.removeChild(host.firstChild); }
        host.setAttribute('aria-busy', 'false');
        var root = el('div', 'bvs');
        var top = el('div', 'bvs-top');
        var stats = el('div', 'bvs-stats');
        var chipS = el('div', 'bvs-chip');
        chipS.appendChild(Sound.button());
        stats.appendChild(chipS);
        top.appendChild(stats);
        root.appendChild(top);

        var grid = el('div', 'bvs-grid');
        var stage = el('section', 'bvs-scene bvs-post');
        stage.setAttribute('aria-label', 'Пошта Багвіля: бланк «' + sc.title + '»');
        stage.appendChild(svgEl(BACKDROP));
        var office = el('div', 'bvs-post__office');
        office.appendChild(svgEl(POST_SVG));
        stage.appendChild(office);

        var paper = el('form', 'bvs-paper');
        paper.noValidate = true;
        paper.setAttribute('autocomplete', 'off');
        var head = el('div', 'bvs-paper__head');
        head.appendChild(el('span', 'bvs-paper__org', 'Пошта Багвіля'));
        head.appendChild(el('h3', 'bvs-paper__title', sc.title));
        paper.appendChild(head);
        paper.appendChild(el('p', 'bvs-paper__note', sc.note));
        var inputs = {};
        var errs = {};
        var initial = {};
        sc.fields.forEach(function (f, i) {
            var row = el('div', 'bvs-field');
            var id = 'bvs-f' + i;
            var lab = el('label', null, f.label + (f.req ? ' *' : ''));
            lab.htmlFor = id;
            row.appendChild(lab);
            var inp = el('input', 'bvs-field__input');
            inp.id = id;
            inp.type = 'text';
            inp.value = f.value;
            inp.maxLength = sc.max_input || 30;
            inp.spellcheck = false;
            inp.setAttribute('autocomplete', 'off');
            inp.setAttribute('autocapitalize', 'off');
            if (f.input !== 'text') { inp.inputMode = f.input === 'numeric' ? 'numeric' : f.input; }
            if (f.req) { inp.setAttribute('aria-required', 'true'); }
            row.appendChild(inp);
            var meta = el('div', 'bvs-field__meta');
            var note = el('span', 'bvs-field__note', f.note || '');
            note.id = id + '-n';
            meta.appendChild(note);
            if (f.max) {
                var cnt = el('span', 'bvs-field__count');
                cnt.setAttribute('aria-hidden', 'true');
                var upd = function () { var n = inp.value.trim().length; cnt.textContent = n + ' / ' + f.max; cnt.classList.toggle('is-over', n > f.max); };
                inp.addEventListener('input', upd);
                upd();
                meta.appendChild(cnt);
            }
            row.appendChild(meta);
            var er = el('p', 'bvs-field__err');
            er.id = id + '-e';
            er.hidden = true;
            row.appendChild(er);
            inp.setAttribute('aria-describedby', note.id + ' ' + er.id);
            paper.appendChild(row);
            inputs[f.key] = inp;
            errs[f.key] = er;
            initial[f.key] = f.value;
        });
        var send = el('button', 'bvs-buy', 'Надіслати');
        send.type = 'submit';
        paper.appendChild(send);
        var msg = el('div', 'bvs-msg', 'Змініть бланк як завгодно й натисніть «Надіслати».');
        msg.setAttribute('aria-live', 'polite');
        msg.setAttribute('role', 'status');
        paper.appendChild(msg);
        stage.appendChild(paper);

        var jour = el('div', 'bvs-journal');
        jour.appendChild(el('h3', null, 'Журнал пошти'));
        var jl = el('ul', 'bvs-journal__list');
        jl.appendChild(el('li', 'bvs-journal__empty', 'Поки що жодного запису.'));
        jour.appendChild(jl);
        stage.appendChild(jour);
        stage.appendChild(el('div', 'bvs-ground'));
        grid.appendChild(stage);

        var P = sidePanel(o, sc, { title: '«' + sc.title + '»: бланк перевірено!', again: 'Пройти ще раз (новий бланк)',
            busy: function () { return busy; }, say: function (t) { msg.textContent = t; } });
        grid.appendChild(P.side);
        root.appendChild(grid);
        host.appendChild(root);

        function changed(vals) {
            var parts = [];
            sc.fields.forEach(function (f) {
                if (vals[f.key] !== initial[f.key]) {
                    var v = vals[f.key];
                    parts.push(f.label + ': ' + (v === '' ? '(порожньо)' : (v.trim() === '' ? '(пробіли)' : v)));
                }
            });
            return parts.length ? parts.join('; ') : 'без змін';
        }
        function record(rec) {
            var empty = jl.querySelector('.bvs-journal__empty');
            if (empty) { jl.removeChild(empty); }
            var li = el('li', 'bvs-drop');
            li.appendChild(svgEl(ENVELOPE));
            li.appendChild(el('b', null, '№ ' + rec.no));
            li.appendChild(el('span', null, rec.text));
            jl.insertBefore(li, jl.firstChild);
            Sound.tone(520, 0.08, 'triangle');
        }

        paper.addEventListener('submit', function (e) {
            e.preventDefault();
            go(false);
        });
        function go(retry) {
            if (busy || P.done()) { return; }
            var vals = {};
            Object.keys(inputs).forEach(function (k) { vals[k] = inputs[k].value; });
            busy = true;
            send.disabled = true;
            o.api('scene_act', { token: o.token, op: 'submit', input: vals }).then(function (r) {
                busy = false;
                send.disabled = false;
                if (!r.ok) {
                    if (r.error === 'conflict' && !retry) { busy = false; go(true); return; }
                    if (r.error === 'expired') { o.err('expired'); return; }
                    var t = { too_long: 'Задовге значення: не більше ' + (sc.max_input || 30) + ' символів у полі.',
                        too_many_actions: 'Дій у цій спробі вже ' + sc.max_actions + '. Здайте роботу або почніть заново.',
                        already_checked: 'Роботу вже здано.', rate_limited: 'Забагато натискань за хвилину. Зачекайте трохи.' }[r.error];
                    msg.textContent = t || 'Пошта не відповідає. Спробуйте ще раз.';
                    msg.className = 'bvs-msg is-bad';
                    return;
                }
                var x = r.reaction;
                Object.keys(errs).forEach(function (k) { errs[k].hidden = true; errs[k].textContent = ''; inputs[k].removeAttribute('aria-invalid'); });
                var fe = x.field_errors || {};
                Object.keys(fe).forEach(function (k) {
                    if (!errs[k]) { return; }
                    errs[k].textContent = '✗ ' + fe[k];
                    errs[k].hidden = false;
                    inputs[k].setAttribute('aria-invalid', 'true');
                });
                msg.textContent = (x.tone === 'bad' ? '⚠ ' : (x.accepted ? '✓ ' : '✗ ')) + x.text;
                msg.className = 'bvs-msg' + (x.tone === 'bad' ? ' is-bad' : (x.accepted ? '' : ' is-refused'));
                if (x.record) { record(x.record); }
                var shown = changed(vals);
                if (x.result === 'bug') {
                    if (!reduced) { paper.classList.remove('is-shake'); void paper.offsetWidth; paper.classList.add('is-shake'); }
                    showBugs(P, stage, send, x, shown);
                } else if (x.result === 'ok') {
                    if (!reduced) { P.mentor.act('jump', 600); }
                    P.log.add(shown, x.accepted ? 'прийнято, усе правильно' : 'пошта правильно відхилила', false);
                    P.mentor.say(x.accepted ? 'Бланк правильний, і пошта його прийняла. Тепер спробуйте щось зіпсувати.'
                        : 'Пошта помітила проблему й не пропустила бланк. Тут вона працює правильно.', 'happy');
                }
                P.update(r.found, r.can_submit);
            });
        }
        var first = inputs[sc.fields[0].key];
        if (first) { first.focus({ preventScroll: true }); }
    }

    // ---------- Сцена «Бібліотека» (table_scene) ----------
    var SHELF_SVG = '<svg class="bvs-lib__svg" viewBox="0 0 160 54" aria-hidden="true" focusable="false">'
        + '<rect x="2" y="48" width="156" height="5" rx="2" fill="#8a5a00"/><rect x="2" y="2" width="156" height="5" rx="2" fill="#8a5a00"/>'
        + '<g stroke="#3a2a00" stroke-width="1.5"><rect x="10" y="12" width="12" height="36" fill="#ff6b5b"/><rect x="23" y="16" width="10" height="32" fill="#ffd23f"/>'
        + '<rect x="34" y="10" width="14" height="38" fill="#4fe0b6"/><rect x="49" y="14" width="10" height="34" fill="#9be15d"/><rect x="60" y="12" width="12" height="36" fill="#ff9f43"/>'
        + '<rect x="88" y="16" width="12" height="32" fill="#ffd23f"/><rect x="101" y="11" width="14" height="37" fill="#ff6b5b"/><rect x="116" y="14" width="10" height="34" fill="#4fe0b6"/>'
        + '<rect x="127" y="12" width="12" height="36" fill="#9be15d"/><rect x="140" y="16" width="10" height="32" fill="#ff9f43"/></g>'
        + '<path d="M74 48 L86 20 L90 22 L79 48 Z" fill="#fffbe0" stroke="#3a2a00" stroke-width="1.5"/></svg>';

    function table(o) {
        var sc = o.scene;
        var busy = false;
        var locked = false;
        var host = o.host;
        while (host.firstChild) { host.removeChild(host.firstChild); }
        host.setAttribute('aria-busy', 'false');
        var root = el('div', 'bvs');
        var top = el('div', 'bvs-top');
        var stats = el('div', 'bvs-stats');
        var chipS = el('div', 'bvs-chip');
        chipS.appendChild(Sound.button());
        stats.appendChild(chipS);
        top.appendChild(stats);
        root.appendChild(top);

        var grid = el('div', 'bvs-grid');
        var stage = el('section', 'bvs-scene bvs-lib');
        stage.setAttribute('aria-label', (sc.org || 'Бібліотека Багвіля') + ': таблиця');
        stage.appendChild(svgEl(BACKDROP));
        var shelfBox = el('div', 'bvs-lib__shelf');
        shelfBox.appendChild(svgEl(SHELF_SVG));
        stage.appendChild(shelfBox);
        var book = el('div', 'bvs-ledger');
        book.appendChild(el('span', 'bvs-paper__org', sc.org || 'Бібліотека Багвіля'));
        book.appendChild(el('p', 'bvs-ledger__cap', sc.caption));
        var wrap = el('div', 'bvs-ledger__wrap');
        var tbl = el('table', 'bvs-ledger__table');
        var thead = el('thead');
        var hr = el('tr');
        sc.cols.forEach(function (c) { var th = el('th', null, c); th.scope = 'col'; hr.appendChild(th); });
        thead.appendChild(hr);
        tbl.appendChild(thead);
        var tbody = el('tbody');
        var cells = {};
        var marked = [];
        sc.rows.forEach(function (row, ri) {
            var tr = el('tr');
            row.forEach(function (v, ci) {
                var td = el('td');
                if (sc.mode === 'mark') {
                    var b = el('button', 'bvs-cell', v === '' ? ' ' : v);
                    b.type = 'button';
                    b.setAttribute('aria-pressed', 'false');
                    b.setAttribute('aria-label', sc.cols[ci] + ', рядок ' + (ri + 1) + ': ' + (v === '' ? 'порожньо' : v));
                    b.addEventListener('click', function () { toggle(ri, ci); });
                    cells[ri + ':' + ci] = b;
                    td.appendChild(b);
                } else {
                    td.textContent = v;
                }
                tr.appendChild(td);
            });
            tbody.appendChild(tr);
        });
        tbl.appendChild(tbody);
        wrap.appendChild(tbl);
        book.appendChild(wrap);

        var msg = el('div', 'bvs-msg', sc.mode === 'mark' ? 'Позначте до ' + sc.max_marks + ' клітинок, які здаються неправильними.' : 'Запишіть звіт для майстра.');
        msg.setAttribute('aria-live', 'polite');
        msg.setAttribute('role', 'status');
        var act = el('div', 'bvs-ledger__act');
        var go;
        var rep = {};
        if (sc.mode === 'mark') {
            go = el('button', 'bvs-buy', 'Перевірити позначене');
            go.type = 'button';
            go.addEventListener('click', function () { send('check', marked.slice()); });
            var clr = el('button', 'bvs-btn bvs-btn--ghost bvs-ledger__clear', 'Зняти позначки');
            clr.type = 'button';
            clr.addEventListener('click', function () { marked.slice().forEach(function (m) { toggle(m[0], m[1]); }); });
            act.appendChild(go);
            act.appendChild(clr);
        } else {
            var rf = el('form', 'bvs-report');
            rf.noValidate = true;
            [['expected', 'Очікувано'], ['actual', 'Фактично']].forEach(function (p, i) {
                var row = el('div', 'bvs-field');
                var lab = el('label', null, p[1] + ':');
                lab.htmlFor = 'bvs-rep' + i;
                var inp = el('input', 'bvs-field__input');
                inp.id = 'bvs-rep' + i;
                inp.type = 'text';
                inp.maxLength = sc.max_input || 30;
                inp.setAttribute('autocomplete', 'off');
                row.appendChild(lab);
                row.appendChild(inp);
                rf.appendChild(row);
                rep[p[0]] = inp;
            });
            go = el('button', 'bvs-buy', 'Записати звіт');
            go.type = 'submit';
            rf.appendChild(go);
            rf.addEventListener('submit', function (e) { e.preventDefault(); send('report', { expected: rep.expected.value, actual: rep.actual.value }); });
            act.appendChild(rf);
        }
        book.appendChild(act);
        book.appendChild(msg);
        stage.appendChild(book);
        stage.appendChild(el('div', 'bvs-ground'));
        grid.appendChild(stage);

        var P = sidePanel(o, sc, { title: sc.org && sc.org !== 'Бібліотека Багвіля' ? 'Журнал перевірено!' : 'Таблицю бібліотеки перевірено!', again: 'Пройти ще раз (нова таблиця)',
            busy: function () { return busy; }, say: function (t) { msg.textContent = t; } });
        grid.appendChild(P.side);
        root.appendChild(grid);
        host.appendChild(root);

        function toggle(r, c) {
            if (busy || locked || P.done()) { return; }
            var key = r + ':' + c;
            var b = cells[key];
            if (!b || b.classList.contains('is-found')) { return; }
            var i = -1;
            marked.forEach(function (m, j) { if (m[0] === r && m[1] === c) { i = j; } });
            if (i >= 0) {
                marked.splice(i, 1);
                b.setAttribute('aria-pressed', 'false');
            } else {
                if (marked.length >= sc.max_marks) { msg.textContent = 'За раз можна позначити не більше ' + sc.max_marks + ' клітинок.'; return; }
                marked.push([r, c]);
                b.setAttribute('aria-pressed', 'true');
                b.classList.remove('is-wrong');
            }
            go.textContent = 'Перевірити позначене' + (marked.length ? ' (' + marked.length + ')' : '');
            Sound.tone(440, 0.05, 'square');
        }
        function describe(op, input) {
            if (op === 'report') { return 'Очікувано: ' + input.expected + ' / Фактично: ' + input.actual; }
            return input.map(function (m) {
                var v = sc.rows[m[0]][m[1]];
                return '«' + sc.rows[m[0]][0] + '» · ' + sc.cols[m[1]] + ': ' + (v === '' ? '(порожньо)' : v);
            }).join('; ');
        }
        function send(op, input, retry) {
            if (busy || P.done()) { return; }
            busy = true;
            go.disabled = true;
            o.api('scene_act', { token: o.token, op: op, input: input }).then(function (r) {
                busy = false;
                go.disabled = locked;
                if (!r.ok) {
                    if (r.error === 'conflict' && !retry) { send(op, input, true); return; }
                    if (r.error === 'expired') { o.err('expired'); return; }
                    var t = { too_long: 'Задовге значення або забагато позначок.', too_many_actions: 'Дій у цій спробі вже ' + sc.max_actions + '. Здайте роботу або почніть заново.',
                        already_checked: 'Роботу вже здано.', rate_limited: 'Забагато натискань за хвилину. Зачекайте трохи.' }[r.error];
                    msg.textContent = t || (sc.org || 'Бібліотека') + ' не відповідає. Спробуйте ще раз.';
                    msg.className = 'bvs-msg is-bad';
                    return;
                }
                var x = r.reaction;
                msg.textContent = (x.tone === 'bad' ? '⚠ ' : '') + x.text + (x.wrong_left !== undefined && x.result !== 'bug' ? ' Хибних позначок ще можна: ' + x.wrong_left + '.' : '');
                msg.className = 'bvs-msg' + (x.tone === 'bad' ? ' is-bad' : '');
                (x.marks || []).forEach(function (m) {
                    var b = cells[m.r + ':' + m.c];
                    if (!b) { return; }
                    b.setAttribute('aria-pressed', 'false');
                    if (m.res === 'bug' || m.res === 'repeat') {
                        b.classList.add('is-found');
                        b.setAttribute('aria-label', b.getAttribute('aria-label') + ' — помилку знайдено');
                    } else {
                        b.classList.add('is-wrong');
                    }
                });
                if (op === 'check') { marked = []; go.textContent = 'Перевірити позначене'; }
                if (x.locked) {
                    locked = true;
                    go.disabled = true;
                    P.mentor.say('Забагато хибних позначок. Якщо вже є знахідка — здайте роботу, інакше почніть з <b>новою таблицею</b>.', 'neutral');
                }
                if (x.result === 'info') { P.update(r.found, r.can_submit); return; }
                var shown = describe(op, input);
                if (x.result === 'bug') {
                    if (!reduced) { book.classList.remove('is-shake'); void book.offsetWidth; book.classList.add('is-shake'); }
                    showBugs(P, stage, go, x, shown);
                } else if (x.result === 'useless') {
                    P.log.add(shown, op === 'report' ? 'майстер не погодився' : 'тут усе гаразд', null);
                    if (!x.locked) { P.mentor.say(x.text, 'neutral'); }
                } else {
                    P.log.add(shown, x.text, null);
                }
                P.update(r.found, r.can_submit);
            });
        }
        var firstBtn = tbody.querySelector('button') || rep.expected;
        if (firstBtn) { firstBtn.focus({ preventScroll: true }); }
    }

    // ---------- Сцена «Скринька звітів» (report_scene, Глава 2) ----------
    // Браузер показує записку й картки; який рядок зламано і яка картка правильна, знає лише сервер (scene_act).
    var BOX_SVG = '<svg class="bvs-hall__svg" viewBox="0 0 120 70" aria-hidden="true" focusable="false">'
        + '<rect x="20" y="22" width="80" height="44" rx="6" fill="#2116ad" stroke="#00032c" stroke-width="3"/>'
        + '<rect x="42" y="30" width="36" height="6" rx="3" fill="#00032c"/><path d="M50 4 h22 v28 h-22 z" fill="#fffbe0" stroke="#3a2a00" stroke-width="2"/>'
        + '<path d="M55 12 h12 M55 18 h12 M55 24 h8" stroke="#8a8a8a" stroke-width="2"/><rect x="30" y="46" width="60" height="10" rx="3" fill="#ffd23f"/></svg>';

    function report(o) {
        var sc = o.scene;
        var busy = false;
        var locked = false;
        var host = o.host;
        while (host.firstChild) { host.removeChild(host.firstChild); }
        host.setAttribute('aria-busy', 'false');
        var root = el('div', 'bvs');
        var top = el('div', 'bvs-top');
        var stats = el('div', 'bvs-stats');
        var chipS = el('div', 'bvs-chip');
        chipS.appendChild(Sound.button());
        stats.appendChild(chipS);
        top.appendChild(stats);
        root.appendChild(top);

        var grid = el('div', 'bvs-grid');
        var stage = el('section', 'bvs-scene bvs-hall');
        stage.setAttribute('aria-label', (sc.org || 'Ратуша Багвіля') + ': скринька звітів');
        stage.appendChild(svgEl(BACKDROP));
        var boxArt = el('div', 'bvs-hall__box');
        boxArt.appendChild(svgEl(BOX_SVG));
        stage.appendChild(boxArt);

        var desk = el('div', 'bvs-desk');
        var cs = el('section', 'bvs-case');
        cs.appendChild(el('h3', null, sc.facts_title || (sc.story ? 'Історія мешканця' : 'Що сталося насправді')));
        cs.appendChild(el('p', 'bvs-case__where', sc.place_title));
        if (sc.story) { cs.appendChild(el('p', 'bvs-case__story', sc.story)); }
        var fl = el('ul', 'bvs-case__facts');
        sc.facts.forEach(function (f) { fl.appendChild(el('li', null, f)); });
        cs.appendChild(fl);
        desk.appendChild(cs);

        var note = el('section', 'bvs-note');
        note.appendChild(el('span', 'bvs-paper__org', sc.mode === 'build' ? (sc.note_title || 'Новий звіт для майстра') : (sc.mode === 'shot' ? 'Звіт для майстра · від: ' : 'Записка зі скриньки · від: ') + sc.from));
        var lineBtns = [];
        var sel = [];   // позначені рядки (fix — один, split — кілька)
        var radios = {};
        var fieldsets = {};
        var go;
        var proof = null;
        if (sc.mode === 'shot') {
            var pl = el('ul', 'bvs-note__lines bvs-note__plain');
            sc.lines.forEach(function (l, i) {
                var li = el('li');
                li.appendChild(el('b', null, l.label + ': '));
                var t = el('span', null, l.text);
                li.appendChild(t);
                pl.appendChild(li);
                if (i === sc.lines.length - 1) { proof = { li: li, t: t }; }
            });
            note.appendChild(pl);
        } else if (sc.mode !== 'build') {
            var ol = el('ol', 'bvs-note__lines');
            sc.lines.forEach(function (l, i) {
                var li = el('li');
                var b = el('button', 'bvs-line');
                b.type = 'button';
                b.setAttribute('aria-pressed', 'false');
                b.appendChild(el('b', null, l.label + ': '));
                var t = el('span', 'bvs-line__t', l.text);
                b.appendChild(t);
                b.addEventListener('click', function () { pick(i); });
                li.appendChild(b);
                ol.appendChild(li);
                lineBtns.push({ b: b, t: t });
            });
            note.appendChild(ol);
        }
        function group(name, legend, options) {
            var fs = el('fieldset', 'bvs-cards');
            fs.appendChild(el('legend', null, legend));
            radios[name] = [];
            options.forEach(function (txt, k) {
                var lab = el('label', 'bvs-cardopt');
                var r = el('input');
                r.type = 'radio';
                r.name = 'bvs-' + name;
                r.value = String(k);
                r.addEventListener('change', function () { fs.classList.remove('is-wrong'); });
                lab.appendChild(r);
                lab.appendChild(el('span', null, txt));
                fs.appendChild(lab);
                radios[name].push(r);
            });
            fieldsets[name] = fs;
            return fs;
        }
        function chosen(name) {
            var v = null;
            (radios[name] || []).forEach(function (r) { if (r.checked) { v = parseInt(r.value, 10); } });
            return v;
        }
        var act = el('div', 'bvs-note__act');
        if (sc.mode === 'fix') {
            act.appendChild(group('card', 'Чим замінити позначений рядок?', sc.cards));
            go = el('button', 'bvs-buy', 'Замінити рядок');
            go.type = 'button';
            go.addEventListener('click', function () {
                if (sel.length !== 1) { msg.textContent = 'Спершу позначте рядок записки, який заважає.'; return; }
                if (chosen('card') === null) { msg.textContent = 'Виберіть картку, якою замінити рядок.'; return; }
                send('fix', { line: sel[0], card: chosen('card') });
            });
        } else if (sc.mode === 'shot') {
            var sfs = el('fieldset', 'bvs-cards bvs-shots');
            sfs.appendChild(el('legend', null, 'Який знімок додати до звіту?'));
            radios.card = [];
            sc.shots.forEach(function (sh, k) {
                var lab = el('label', 'bvs-cardopt bvs-shotopt');
                var r = el('input');
                r.type = 'radio';
                r.name = 'bvs-shot';
                r.value = String(k);
                r.addEventListener('change', function () { sfs.classList.remove('is-wrong'); });
                lab.appendChild(r);
                var box = el('span', 'bvs-shot');
                box.appendChild(el('span', 'bvs-shot__t', sh.title + (sh.fx === 'crop' ? ' (обрізаний)' : '')));
                var scr = el('span', 'bvs-shot__screen bvs-shot--' + sh.fx);
                if (sh.fx === 'blur') {
                    scr.setAttribute('aria-hidden', 'true');
                    box.appendChild(el('span', 'bvs-sr', 'Розмитий знімок: текст не прочитати.'));
                }
                sh.lines.forEach(function (t) { scr.appendChild(el('span', null, t)); });
                box.appendChild(scr);
                lab.appendChild(box);
                sfs.appendChild(lab);
                radios.card.push(r);
            });
            fieldsets.card = sfs;
            act.appendChild(sfs);
            go = el('button', 'bvs-buy', 'Додати до звіту');
            go.type = 'button';
            go.addEventListener('click', function () {
                if (chosen('card') === null) { msg.textContent = 'Виберіть знімок, який додати до звіту.'; return; }
                send('shot', { card: chosen('card') });
            });
        } else if (sc.mode === 'split') {
            go = el('button', 'bvs-buy', 'Перенести в новий звіт');
            go.type = 'button';
            go.addEventListener('click', function () { send('split', sel.slice()); });
        } else {
            sc.slots.forEach(function (s) { act.appendChild(group(s.key, s.label, s.options)); });
            go = el('button', 'bvs-buy', 'Віддати звіт майстру');
            go.type = 'button';
            go.addEventListener('click', function () {
                var v = {};
                sc.slots.forEach(function (s) { v[s.key] = chosen(s.key); });
                send('build', v);
            });
        }
        act.appendChild(go);
        note.appendChild(act);
        var msg = el('div', 'bvs-msg', { fix: 'Позначте рядок, що заважає, і виберіть йому заміну.', split: 'Позначте всі рядки другої поломки.',
            build: 'Для кожного поля виберіть одну картку.', shot: 'Виберіть знімок для звіту.' }[sc.mode]);
        msg.setAttribute('aria-live', 'polite');
        msg.setAttribute('role', 'status');
        note.appendChild(msg);
        desk.appendChild(note);
        var moved = el('section', 'bvs-note bvs-note--new');
        moved.hidden = true;
        desk.appendChild(moved);
        stage.appendChild(desk);
        stage.appendChild(el('div', 'bvs-ground'));
        grid.appendChild(stage);

        var P = sidePanel(o, sc, { title: 'Звіт виправлено!', again: 'Пройти ще раз (нова записка)', logTitle: 'Що ви робили',
            busy: function () { return busy; }, say: function (t) { msg.textContent = t; } });
        grid.appendChild(P.side);
        root.appendChild(grid);
        host.appendChild(root);

        function pick(i) {
            if (busy || locked || P.done()) { return; }
            var k = sel.indexOf(i);
            if (sc.mode === 'fix') {
                sel.forEach(function (j) { lineBtns[j].b.setAttribute('aria-pressed', 'false'); });
                sel = k >= 0 ? [] : [i];
            } else if (k >= 0) {
                sel.splice(k, 1);
            } else {
                sel.push(i);
            }
            lineBtns.forEach(function (lb, j) { lb.b.setAttribute('aria-pressed', sel.indexOf(j) >= 0 ? 'true' : 'false'); lb.b.classList.remove('is-wrong'); });
            if (sc.mode === 'split') { go.textContent = 'Перенести в новий звіт' + (sel.length ? ' (' + sel.length + ')' : ''); }
            Sound.tone(440, 0.05, 'square');
        }
        function describe(op, input) {
            if (op === 'fix') { return sc.lines[input.line].label + ' → «' + sc.cards[input.card] + '»'; }
            if (op === 'split') { return input.length ? input.map(function (i) { return sc.lines[i].label; }).join(', ') : '—'; }
            if (op === 'shot') { return sc.shots[input.card].title; }
            return 'звіт із ' + sc.slots.length + ' полів';
        }
        function send(op, input, retry) {
            if (busy || locked || P.done()) { return; }
            busy = true;
            go.disabled = true;
            o.api('scene_act', { token: o.token, op: op, input: input }).then(function (r) {
                busy = false;
                go.disabled = locked;
                if (!r.ok) {
                    if (r.error === 'conflict' && !retry) { send(op, input, true); return; }
                    if (r.error === 'expired') { o.err('expired'); return; }
                    var t = { too_long: 'Майстер не зміг прочитати цю дію. Спробуйте ще раз.', too_many_actions: 'Дій у цій спробі вже ' + sc.max_actions + '. Здайте роботу або почніть заново.',
                        already_checked: 'Роботу вже здано.', rate_limited: 'Забагато натискань за хвилину. Зачекайте трохи.' }[r.error];
                    msg.textContent = t || (sc.org || 'Ратуша') + ' не відповідає. Спробуйте ще раз.';
                    msg.className = 'bvs-msg is-bad';
                    return;
                }
                var x = r.reaction;
                msg.textContent = x.text + (x.wrong_left !== undefined && x.result !== 'bug' ? ' Хибних спроб ще можна: ' + x.wrong_left + '.' : '');
                msg.className = 'bvs-msg' + (x.result === 'useless' ? ' is-bad' : '');
                if (x.locked) {
                    locked = true;
                    go.disabled = true;
                    P.mentor.say('Забагато хибних спроб. Почніть з <b>новою запискою</b> — у ній буде інша поломка.', 'neutral');
                }
                if (x.result === 'info') { P.update(r.found, r.can_submit); return; }
                var shown = describe(op, input);
                if (x.result === 'bug') {
                    if (op === 'fix' && lineBtns[x.line]) {
                        lineBtns[x.line].t.textContent = x.new_text;
                        lineBtns[x.line].b.classList.add('is-found');
                    }
                    if (op === 'split') {
                        while (moved.firstChild) { moved.removeChild(moved.firstChild); }
                        moved.appendChild(el('span', 'bvs-paper__org', 'Новий звіт · друга поломка'));
                        var ul = el('ul', 'bvs-note__lines');
                        (x.lines || []).forEach(function (i) {
                            ul.appendChild(el('li', null, sc.lines[i].text));
                            lineBtns[i].b.classList.add('is-moved');
                            lineBtns[i].b.disabled = true;
                        });
                        moved.appendChild(ul);
                        moved.hidden = false;
                    }
                    if (op === 'build') { note.classList.add('is-done'); }
                    if (op === 'shot' && proof) { proof.t.textContent = sc.shots[input.card].title + ': ' + sc.shots[input.card].lines.join(' · '); proof.li.classList.add('is-found'); }
                    lineBtns.forEach(function (lb) { lb.b.setAttribute('aria-pressed', 'false'); });
                    sel = [];
                    if (op === 'split') { go.textContent = 'Перенести в новий звіт'; }
                    go.disabled = true;
                    if (!reduced) { note.classList.remove('is-shake'); void note.offsetWidth; note.classList.add('is-shake'); }
                    showBugs(P, stage, go, x, shown);
                } else {
                    if (x.wrong_line !== undefined && lineBtns[x.wrong_line]) { lineBtns[x.wrong_line].b.classList.add('is-wrong'); }
                    (x.slots_wrong || []).forEach(function (label) {
                        sc.slots.forEach(function (s) { if (s.label === label && fieldsets[s.key]) { fieldsets[s.key].classList.add('is-wrong'); } });
                    });
                    P.log.add(shown, 'майстер не прийняв', null);
                    if (!x.locked) { P.mentor.say(x.text, 'neutral'); }
                }
                P.update(r.found, r.can_submit);
            });
        }
        var first = lineBtns.length ? lineBtns[0].b : ((sc.slots ? radios[sc.slots[0].key] : radios.card) || [])[0];
        if (first) { first.focus({ preventScroll: true }); }
    }

    // ---------- Сцена «Дошка майстрів» (board_scene, Глава 2) ----------
    // Без перетягування: дотик до картки, потім до місця. Правильну розкладку знає лише сервер (scene_act, op 'board').
    var BOARD_SVG = '<svg class="bvs-hall__svg" viewBox="0 0 120 70" aria-hidden="true" focusable="false">'
        + '<rect x="8" y="6" width="104" height="58" rx="6" fill="#7a4a1e" stroke="#3a2a00" stroke-width="3"/><rect x="14" y="12" width="92" height="46" rx="3" fill="#c99a5b"/>'
        + '<rect x="20" y="17" width="22" height="16" rx="2" fill="#fffbe0"/><rect x="49" y="17" width="22" height="16" rx="2" fill="#ffd23f"/><rect x="78" y="17" width="22" height="16" rx="2" fill="#fffbe0"/>'
        + '<rect x="34" y="38" width="22" height="16" rx="2" fill="#ffd23f"/><rect x="64" y="38" width="22" height="16" rx="2" fill="#fffbe0"/>'
        + '<g fill="#e4572e"><circle cx="31" cy="18" r="2"/><circle cx="60" cy="18" r="2"/><circle cx="89" cy="18" r="2"/><circle cx="45" cy="39" r="2"/><circle cx="75" cy="39" r="2"/></g></svg>';

    function board(o) {
        var sc = o.scene;
        var busy = false;
        var locked = false;
        var finished = false;
        var host = o.host;
        while (host.firstChild) { host.removeChild(host.firstChild); }
        host.setAttribute('aria-busy', 'false');
        var root = el('div', 'bvs');
        var top = el('div', 'bvs-top');
        var stats = el('div', 'bvs-stats');
        var chipS = el('div', 'bvs-chip');
        chipS.appendChild(Sound.button());
        stats.appendChild(chipS);
        top.appendChild(stats);
        root.appendChild(top);

        var grid = el('div', 'bvs-grid');
        var stage = el('section', 'bvs-scene bvs-hall');
        stage.setAttribute('aria-label', 'Дошка майстрів: ' + sc.place_title);
        stage.appendChild(svgEl(BACKDROP));
        var art = el('div', 'bvs-hall__box');
        art.appendChild(svgEl(BOARD_SVG));
        stage.appendChild(art);

        var desk = el('div', 'bvs-desk bvs-desk--wide');
        var cs = el('section', 'bvs-case');
        cs.appendChild(el('h3', null, sc.story ? 'Історія мешканця' : (sc.rules_text.length ? 'Правила дошки' : 'Що відомо')));
        cs.appendChild(el('p', 'bvs-case__where', sc.place_title));
        if (sc.story) { cs.appendChild(el('p', 'bvs-case__story', sc.story)); }
        if (sc.facts.length) {
            var fl = el('ul', 'bvs-case__facts');
            sc.facts.forEach(function (f) { fl.appendChild(el('li', null, f)); });
            cs.appendChild(fl);
        }
        if (sc.rules_text.length) {
            var rl = el('ul', 'bvs-case__facts bvs-case__rules');
            sc.rules_text.forEach(function (f) { rl.appendChild(el('li', null, f)); });
            cs.appendChild(rl);
        }
        desk.appendChild(cs);

        var wrap = el('section', 'bvs-board' + (sc.mode === 'status' ? ' bvs-board--status' : ''));
        wrap.appendChild(el('span', 'bvs-paper__org', 'Дошка майстрів'));
        var at = (sc.start || []).slice();
        var sel = -1;
        var cardBtns = [];
        var boxes = {};   // ключ місця (або '' — лоток) → список карток
        var placeBtns = {};
        function placeBox(key, label, note, cls) {
            var sec = el('div', 'bvs-bplace' + (cls ? ' ' + cls : ''));
            var b = el('button', 'bvs-bplace__btn');
            b.type = 'button';
            b.appendChild(el('b', null, label));
            if (note) { b.appendChild(el('small', null, note)); }
            b.addEventListener('click', function () { drop(key); });
            sec.appendChild(b);
            var list = el('div', 'bvs-bplace__cards');
            sec.appendChild(list);
            boxes[key] = list;
            placeBtns[key] = b;
            return sec;
        }
        var tray = null;
        if (sc.mode !== 'status') {
            tray = placeBox('', 'Лоток', 'картки, які ще не на дошці', 'bvs-bplace--tray');
            wrap.appendChild(tray);
        }
        var placesBox = el('div', 'bvs-bplaces bvs-bplaces--' + sc.mode);
        sc.places.forEach(function (p) { placesBox.appendChild(placeBox(p.key, p.label, p.note, p.key === 'aside' ? 'bvs-bplace--aside' : '')); });
        wrap.appendChild(placesBox);
        sc.cards.forEach(function (c, i) {
            var b = el('button', 'bvs-bcard');
            b.type = 'button';
            b.setAttribute('aria-pressed', 'false');
            b.appendChild(el('span', 'bvs-bcard__t', c.text));
            if (c.tags && c.tags.length) {
                var tg = el('span', 'bvs-bcard__tags');
                c.tags.forEach(function (t) { tg.appendChild(el('span', null, t)); });
                b.appendChild(tg);
            }
            if (c.notes && c.notes.length) {
                var nl = el('span', 'bvs-bcard__notes');
                nl.appendChild(el('span', 'bvs-bcard__nh', 'Історія:'));
                c.notes.forEach(function (t) { nl.appendChild(el('span', null, t)); });
                b.appendChild(nl);
            }
            b.addEventListener('click', function () { pick(i); });
            cardBtns.push(b);
        });
        var go = el('button', 'bvs-buy', 'Віддати дошку майстру');
        go.type = 'button';
        go.addEventListener('click', function () { send(); });
        wrap.appendChild(go);
        var msg = el('div', 'bvs-msg', sc.mode === 'status' ? 'Торкніться картки, яка стоїть не там, а потім стовпця, куди її перенести.'
            : 'Торкніться картки, а потім місця на дошці.');
        msg.setAttribute('aria-live', 'polite');
        msg.setAttribute('role', 'status');
        wrap.appendChild(msg);
        desk.appendChild(wrap);
        stage.appendChild(desk);
        stage.appendChild(el('div', 'bvs-ground'));
        grid.appendChild(stage);

        var P = sidePanel(o, sc, { title: 'Дошку розкладено!', again: 'Пройти ще раз (нова дошка)', logTitle: 'Що ви віддавали майстру',
            busy: function () { return busy; }, say: function (t) { msg.textContent = t; } });
        grid.appendChild(P.side);
        root.appendChild(grid);
        host.appendChild(root);

        function labelOf(key) {
            if (!key) { return 'Лоток'; }
            var l = key;
            sc.places.forEach(function (p) { if (p.key === key) { l = p.label; } });
            return l;
        }
        function render() {
            cardBtns.forEach(function (b, i) {
                var box = boxes[at[i] || ''] || boxes[''];
                if (b.parentNode !== box) { box.appendChild(b); }
                b.setAttribute('aria-pressed', i === sel ? 'true' : 'false');
                b.setAttribute('aria-label', sc.cards[i].text + '. Зараз: ' + labelOf(at[i]) + (i === sel ? '. Вибрано' : ''));
            });
            Object.keys(boxes).forEach(function (k) {
                // порядок карток у місці — за номером картки, щоб дошка не «стрибала»
                var kids = Array.prototype.slice.call(boxes[k].children);
                kids.sort(function (a, b) { return cardBtns.indexOf(a) - cardBtns.indexOf(b); }).forEach(function (n) { boxes[k].appendChild(n); });
                if (placeBtns[k]) { placeBtns[k].classList.toggle('is-target', sel >= 0 && !locked && !finished); }
            });
            if (tray) { tray.classList.toggle('is-empty', !boxes[''].children.length); }
        }
        function pick(i) {
            if (busy || locked || finished || P.done()) { return; }
            sel = sel === i ? -1 : i;
            cardBtns.forEach(function (b) { b.classList.remove('is-wrong'); });
            msg.className = 'bvs-msg';
            msg.textContent = sel >= 0 ? 'Вибрано «' + sc.cards[i].text + '». Тепер торкніться місця на дошці.' : 'Вибір знято.';
            Sound.tone(440, 0.05, 'square');
            render();
        }
        function drop(key) {
            if (busy || locked || finished || P.done()) { return; }
            if (sel < 0) { msg.textContent = 'Спершу торкніться картки, яку хочете перекласти.'; return; }
            var i = sel;
            var cap = 0;
            sc.places.forEach(function (p) { if (p.key === key) { cap = p.cap; } });
            if (key && cap > 0) {
                var inside = [];
                at.forEach(function (v, j) { if (v === key && j !== i) { inside.push(j); } });
                if (inside.length >= cap) {   // місце зайняте — попередня картка міняється місцями з вибраною
                    at[inside[0]] = at[i] === undefined ? null : at[i];
                }
            }
            at[i] = key || null;
            sel = -1;
            msg.className = 'bvs-msg';
            msg.textContent = '«' + sc.cards[i].text + '» → ' + labelOf(key) + '.';
            Sound.tone(520, 0.06, 'sine');
            render();
            cardBtns[i].focus({ preventScroll: true });
        }
        function describe() {
            if (sc.mode === 'pick') {
                var f = at.indexOf('first');
                return f >= 0 ? 'Першим: «' + sc.cards[f].text + '»' : '—';
            }
            if (sc.mode === 'status') {
                var moved = [];
                at.forEach(function (v, i) { if (v !== sc.start[i]) { moved.push('«' + sc.cards[i].text + '» → ' + labelOf(v)); } });
                return moved.length ? moved.join('; ') : 'без змін';
            }
            if (sc.mode === 'order') {
                var steps = [];
                sc.places.forEach(function (p) { at.forEach(function (v, i) { if (v === p.key && p.key !== 'aside') { steps.push(sc.cards[i].text); } }); });
                return steps.join(' → ') || '—';
            }
            return 'дошка з ' + sc.cards.length + ' карток';
        }
        function send(retry) {
            if (busy || locked || finished || P.done()) { return; }
            busy = true;
            go.disabled = true;
            var input = { at: at.map(function (v) { return v || null; }) };
            var shown = describe();
            o.api('scene_act', { token: o.token, op: 'board', input: input }).then(function (r) {
                busy = false;
                go.disabled = locked;
                if (!r.ok) {
                    if (r.error === 'conflict' && !retry) { send(true); return; }
                    if (r.error === 'expired') { o.err('expired'); return; }
                    var t = { too_long: 'Майстер не зміг прочитати дошку. Спробуйте ще раз.', too_many_actions: 'Дій у цій спробі вже ' + sc.max_actions + '. Здайте роботу або почніть заново.',
                        already_checked: 'Роботу вже здано.', rate_limited: 'Забагато натискань за хвилину. Зачекайте трохи.' }[r.error];
                    msg.textContent = t || 'Диспетчерська не відповідає. Спробуйте ще раз.';
                    msg.className = 'bvs-msg is-bad';
                    return;
                }
                var x = r.reaction;
                msg.textContent = x.text + (x.wrong_left !== undefined && x.result !== 'bug' ? ' Хибних спроб ще можна: ' + x.wrong_left + '.' : '');
                msg.className = 'bvs-msg' + (x.result === 'useless' ? ' is-bad' : '');
                if (x.locked) {
                    locked = true;
                    go.disabled = true;
                    P.mentor.say('Забагато хибних спроб. Почніть з <b>новою дошкою</b> — на ній будуть інші картки.', 'neutral');
                }
                if (x.result === 'info') { P.update(r.found, r.can_submit); render(); return; }
                if (x.result === 'bug') {
                    finished = true;
                    sel = -1;
                    wrap.classList.add('is-done');
                    cardBtns.forEach(function (b) { b.disabled = true; });
                    Object.keys(placeBtns).forEach(function (k) { placeBtns[k].disabled = true; });
                    go.disabled = true;
                    if (!reduced) { wrap.classList.remove('is-shake'); void wrap.offsetWidth; wrap.classList.add('is-shake'); }
                    showBugs(P, stage, go, x, shown);
                } else {
                    (x.cards_wrong || []).forEach(function (i) { if (cardBtns[i]) { cardBtns[i].classList.add('is-wrong'); } });
                    P.log.add(shown, 'майстер не прийняв', null);
                    if (!x.locked) { P.mentor.say(x.text, 'neutral'); }
                }
                render();
                P.update(r.found, r.can_submit);
            });
        }
        render();
        if (cardBtns[0]) { cardBtns[0].focus({ preventScroll: true }); }
    }

    // ---------- Сцена «Квиткова каса» вокзалу (kiosk_scene, Глава 2) ----------
    // Як поводиться каса і який висновок правильний, знає лише сервер (scene_act: op 'kiosk' — покупка / «−» / «+», op 'verdict').
    var KIOSK_SVG = '<svg class="bvs-hall__svg" viewBox="0 0 120 70" aria-hidden="true" focusable="false">'
        + '<rect x="30" y="4" width="60" height="64" rx="6" fill="#1b2a6e" stroke="#00032c" stroke-width="3"/>'
        + '<rect x="38" y="12" width="44" height="22" rx="3" fill="#4fe0b6"/><text x="60" y="27" text-anchor="middle" font-size="9" font-weight="800" fill="#00032c" font-family="system-ui">КАСА</text>'
        + '<rect x="44" y="42" width="32" height="6" rx="2" fill="#00032c"/><path d="M48 48 h24 v14 l-4 -3 l-4 3 l-4 -3 l-4 3 l-4 -3 l-4 3 z" fill="#fffbe0" stroke="#3a2a00" stroke-width="1.5"/></svg>';

    function kiosk(o) {
        var sc = o.scene;
        var busy = false;
        var locked = false;
        var finished = false;
        var host = o.host;
        while (host.firstChild) { host.removeChild(host.firstChild); }
        host.setAttribute('aria-busy', 'false');
        var root = el('div', 'bvs');
        var top = el('div', 'bvs-top');
        var stats = el('div', 'bvs-stats');
        var chipS = el('div', 'bvs-chip');
        chipS.appendChild(Sound.button());
        stats.appendChild(chipS);
        top.appendChild(stats);
        root.appendChild(top);

        var grid = el('div', 'bvs-grid');
        var stage = el('section', 'bvs-scene bvs-hall');
        stage.setAttribute('aria-label', 'Вокзал Багвіля: квиткова каса');
        stage.appendChild(svgEl(BACKDROP));
        var art = el('div', 'bvs-hall__box');
        art.appendChild(svgEl(KIOSK_SVG));
        stage.appendChild(art);

        var desk = el('div', 'bvs-desk');
        var cs = el('section', 'bvs-case');
        cs.appendChild(el('h3', null, sc.report ? 'Звіт майстра' : 'Скарга пасажира'));
        cs.appendChild(el('p', 'bvs-case__where', 'Вокзал Багвіля'));
        cs.appendChild(el('p', 'bvs-case__story', sc.report || sc.complaint));
        desk.appendChild(cs);

        var box = el('section', 'bvs-kiosk');
        box.appendChild(el('span', 'bvs-paper__org', 'Квиткова каса'));
        var sign = el('ul', 'bvs-kiosk__sign');
        sc.sign.forEach(function (t) { sign.appendChild(el('li', null, t)); });
        box.appendChild(sign);
        var inputs = {};
        var steppers = [];
        sc.fields.forEach(function (f, i) {
            var row = el('div', 'bvs-kiosk__row');
            var id = 'bvs-k' + i;
            var lab = el('label', null, f.label);
            lab.htmlFor = id;
            row.appendChild(lab);
            var minus = el('button', 'bvs-kiosk__step', '−');
            minus.type = 'button';
            minus.setAttribute('aria-label', f.label + ': менше');
            var inp = el('input', 'bvs-field__input bvs-kiosk__inp');
            inp.id = id;
            inp.type = 'text';
            inp.value = f.value;
            inp.inputMode = 'text';   // мінус має вводитися й на телефоні
            inp.maxLength = sc.max_input || 30;
            inp.setAttribute('autocomplete', 'off');
            var plus = el('button', 'bvs-kiosk__step', '+');
            plus.type = 'button';
            plus.setAttribute('aria-label', f.label + ': більше');
            minus.addEventListener('click', function () { send('kiosk', { do: 'minus', f: f.key, values: values() }); });
            plus.addEventListener('click', function () { send('kiosk', { do: 'plus', f: f.key, values: values() }); });
            row.appendChild(minus);
            row.appendChild(inp);
            row.appendChild(plus);
            box.appendChild(row);
            inputs[f.key] = inp;
            steppers.push(minus, plus);
        });
        var buy = el('button', 'bvs-buy', 'Купити');
        buy.type = 'button';
        buy.addEventListener('click', function () { send('kiosk', { do: 'buy', values: values() }); });
        box.appendChild(buy);
        var receipt = el('div', 'bvs-kiosk__receipt');
        receipt.hidden = true;
        receipt.setAttribute('aria-live', 'polite');
        box.appendChild(receipt);

        var vfs = el('fieldset', 'bvs-cards bvs-kiosk__verdict');
        vfs.appendChild(el('legend', null, sc.kind === 'repro' ? 'Коли саме трапляється поломка?' : 'Що робити зі звітом?'));
        var radios = [];
        sc.cards.forEach(function (t, k) {
            var lab = el('label', 'bvs-cardopt');
            var r = el('input');
            r.type = 'radio';
            r.name = 'bvs-verdict';
            r.value = String(k);
            lab.appendChild(r);
            lab.appendChild(el('span', null, t));
            vfs.appendChild(lab);
            radios.push(r);
        });
        box.appendChild(vfs);
        var go = el('button', 'bvs-buy bvs-buy--alt', 'Віддати висновок майстру');
        go.type = 'button';
        go.addEventListener('click', function () {
            var v = null;
            radios.forEach(function (r) { if (r.checked) { v = parseInt(r.value, 10); } });
            if (v === null) { msg.textContent = 'Виберіть картку з висновком.'; return; }
            send('verdict', { card: v });
        });
        box.appendChild(go);
        var msg = el('div', 'bvs-msg', sc.kind === 'repro' ? 'Купуйте квитки й дивіться на чек.' : 'Перевірте касу самі: поле, кнопки «−» і «+».');
        msg.setAttribute('aria-live', 'polite');
        msg.setAttribute('role', 'status');
        box.appendChild(msg);
        desk.appendChild(box);
        stage.appendChild(desk);
        stage.appendChild(el('div', 'bvs-ground'));
        grid.appendChild(stage);

        var P = sidePanel(o, sc, { title: sc.kind === 'repro' ? 'Поломку відтворено!' : 'Виправлення перевірено!', again: 'Пройти ще раз (нова каса)',
            logTitle: 'Що ви робили біля каси', busy: function () { return busy; }, say: function (t) { msg.textContent = t; } });
        grid.appendChild(P.side);
        root.appendChild(grid);
        host.appendChild(root);

        function values() {
            var v = {};
            sc.fields.forEach(function (f) { v[f.key] = inputs[f.key].value; });
            return v;
        }
        function describe(op, input) {
            if (op === 'verdict') { return 'Висновок: «' + sc.cards[input.card] + '»'; }
            var parts = sc.fields.map(function (f) { return f.label + ' ' + input.values[f.key]; });
            return (input.do === 'buy' ? 'Купити: ' : (input.do === 'plus' ? '«+»: ' : '«−»: ')) + parts.join(', ');
        }
        function setDisabled(d) {
            buy.disabled = d;
            go.disabled = d;
            steppers.forEach(function (b) { b.disabled = d; });
        }
        function send(op, input, retry) {
            if (busy || locked || finished || P.done()) { return; }
            busy = true;
            setDisabled(true);
            o.api('scene_act', { token: o.token, op: op, input: input }).then(function (r) {
                busy = false;
                setDisabled(locked || finished);
                if (!r.ok) {
                    if (r.error === 'conflict' && !retry) { send(op, input, true); return; }
                    if (r.error === 'expired') { o.err('expired'); return; }
                    var t = { too_long: 'Каса не зрозуміла запит. Спробуйте ще раз.', too_many_actions: 'Дій у цій спробі вже ' + sc.max_actions + '. Здайте роботу або почніть заново.',
                        already_checked: 'Роботу вже здано.', rate_limited: 'Забагато натискань за хвилину. Зачекайте трохи.' }[r.error];
                    msg.textContent = t || 'Каса не відповідає. Спробуйте ще раз.';
                    msg.className = 'bvs-msg is-bad';
                    return;
                }
                var x = r.reaction;
                if (x.values) { Object.keys(x.values).forEach(function (k) { if (inputs[k]) { inputs[k].value = x.values[k]; } }); }
                msg.textContent = x.text + (x.wrong_left !== undefined && x.result !== 'bug' ? ' Хибних висновків ще можна: ' + x.wrong_left + '.' : '');
                msg.className = 'bvs-msg' + (x.result === 'useless' ? ' is-bad' : '');
                if (x.receipt) {
                    while (receipt.firstChild) { receipt.removeChild(receipt.firstChild); }
                    receipt.appendChild(el('b', null, 'Чек'));
                    x.receipt.forEach(function (t) { receipt.appendChild(el('span', null, t)); });
                    receipt.hidden = false;
                    receipt.classList.toggle('is-odd', !!x.repro);
                    if (!reduced) { receipt.classList.remove('is-print'); void receipt.offsetWidth; receipt.classList.add('is-print'); }
                    Sound.tone(620, 0.05, 'square');
                }
                if (x.repro) {
                    P.log.add(describe(op, input), 'дивно!', null);
                    P.mentor.say(sc.kind === 'repro' ? 'Ось вона! Поломку видно. Спробуйте ще кілька разів і виберіть, <b>коли саме</b> вона трапляється.'
                        : 'Ага, тут каса ще помиляється. Подумайте, що написати майстрові.', 'wow');
                } else if (op === 'kiosk' && input.do === 'buy') {
                    P.log.add(describe(op, input), x.receipt ? 'чек' : 'каса відмовила', null);
                }
                if (x.locked) {
                    locked = true;
                    setDisabled(true);
                    P.mentor.say('Забагато хибних висновків. Почніть з <b>новою касою</b>.', 'neutral');
                }
                if (x.result === 'bug') {
                    finished = true;
                    setDisabled(true);
                    if (!reduced) { box.classList.remove('is-shake'); void box.offsetWidth; box.classList.add('is-shake'); }
                    showBugs(P, stage, go, x, describe(op, input));
                } else if (x.result === 'useless') {
                    P.log.add(describe(op, input), 'майстер не погодився', null);
                    if (!x.locked) { P.mentor.say(x.text, 'neutral'); }
                }
                P.update(r.found, r.can_submit);
            });
        }
        inputs[sc.fields[0].key].focus({ preventScroll: true });
    }

    // ---------- Сцена «Книга вимог» (spec_scene, Глава 3) ----------
    // Зліва книга правил, справа робота: замовлення (violated), чернетка тест-кейсу (case), значення (classes)
    // або питання до розмитої вимоги (unclear: вимога в книзі + уточнювальне питання).
    // Яке правило порушено, які варіанти правильні й до якої сімʼї належить значення, знає лише сервер (scene_act, op 'spec').
    var BOOK_SVG = '<svg class="bvs-hall__svg" viewBox="0 0 120 70" aria-hidden="true" focusable="false">'
        + '<path d="M60 14C46 6 24 6 12 10v50c12-4 34-4 48 4z" fill="#fffbe0" stroke="#7a4a1e" stroke-width="3" stroke-linejoin="round"/>'
        + '<path d="M60 14c14-8 36-8 48-4v50c-12-4-34-4-48 4z" fill="#fff1dc" stroke="#7a4a1e" stroke-width="3" stroke-linejoin="round"/>'
        + '<g stroke="#c99a5b" stroke-width="2"><path d="M20 20h30M20 28h30M20 36h24M20 44h30"/><path d="M70 20h30M70 28h22M70 36h30M70 44h26"/></g>'
        + '<path d="M60 14v50" stroke="#7a4a1e" stroke-width="3"/><path d="M92 6v18l5-4 5 4V6" fill="#e4572e"/></svg>';

    function spec(o) {
        var sc = o.scene;
        var busy = false;
        var locked = false;
        var finished = false;
        var host = o.host;
        while (host.firstChild) { host.removeChild(host.firstChild); }
        host.setAttribute('aria-busy', 'false');
        var root = el('div', 'bvs');
        var top = el('div', 'bvs-top');
        var stats = el('div', 'bvs-stats');
        var chipS = el('div', 'bvs-chip');
        chipS.appendChild(Sound.button());
        stats.appendChild(chipS);
        top.appendChild(stats);
        root.appendChild(top);

        var grid = el('div', 'bvs-grid');
        var stage = el('section', 'bvs-scene bvs-hall');
        stage.setAttribute('aria-label', sc.place_title + ': ' + sc.book_title);
        stage.appendChild(svgEl(BACKDROP));
        var art = el('div', 'bvs-hall__box');
        art.appendChild(svgEl(BOOK_SVG));
        stage.appendChild(art);

        var desk = el('div', 'bvs-desk bvs-desk--wide');
        var book = el('section', 'bvs-case bvs-book');
        book.appendChild(el('h3', null, sc.book_title));
        book.appendChild(el('p', 'bvs-case__where', sc.place_title));
        var ol = el('ol', 'bvs-book__rules');
        var reqBtns = [];
        var pickIdx = null;
        sc.reqs.forEach(function (t, i) {
            var li = el('li', sc.focus === i ? 'is-focus' : null);
            if (sc.select === 'one') {
                var b = el('button', 'bvs-line');
                b.type = 'button';
                b.setAttribute('aria-pressed', 'false');
                b.appendChild(el('span', 'bvs-line__t', t));
                b.addEventListener('click', function () { pickReq(i); });
                li.appendChild(b);
                reqBtns.push(b);
            } else {
                li.appendChild(el('span', null, t));
                if (sc.focus === i) { li.appendChild(el('small', 'bvs-book__tag', 'це правило перевіряємо')); }
            }
            ol.appendChild(li);
        });
        book.appendChild(ol);
        desk.appendChild(book);

        var work = el('section', 'bvs-note bvs-spec');
        var radios = {};
        var fieldsets = {};
        var valBtns = [];
        var picks = [];
        if (sc.mode === 'case' || sc.mode === 'unclear') {
            if (sc.mode === 'case') {
                work.appendChild(el('span', 'bvs-paper__org', 'Чернетка тест-кейсу'));
                var ct = el('p', 'bvs-spec__title');
                ct.appendChild(el('b', null, 'Назва: '));
                ct.appendChild(el('span', null, sc.case_title));
                work.appendChild(ct);
            } else {
                work.appendChild(el('span', 'bvs-paper__org', 'Питання майстрам'));
                work.appendChild(el('p', 'bvs-spec__title', 'Спершу торкніться розмитої вимоги в книзі, потім виберіть питання.'));
            }
            sc.slots.forEach(function (s) {
                var fs = el('fieldset', 'bvs-cards');
                fs.appendChild(el('legend', null, s.label));
                radios[s.key] = [];
                s.options.forEach(function (txt, k) {
                    var lab = el('label', 'bvs-cardopt');
                    var r = el('input');
                    r.type = 'radio';
                    r.name = 'bvs-spec-' + s.key;
                    r.value = String(k);
                    r.addEventListener('change', function () { fs.classList.remove('is-wrong'); });
                    lab.appendChild(r);
                    lab.appendChild(el('span', null, txt));
                    fs.appendChild(lab);
                    radios[s.key].push(r);
                });
                fieldsets[s.key] = fs;
                work.appendChild(fs);
            });
        } else if (sc.mode === 'classes' || sc.mode === 'pairs') {
            work.appendChild(el('span', 'bvs-paper__org', sc.facts_title || 'Значення'));
            var vl = el('div', 'bvs-vals' + (sc.mode === 'pairs' ? ' bvs-vals--rows' : ''));
            vl.setAttribute('role', 'group');
            vl.setAttribute('aria-label', sc.mode === 'pairs' ? 'Поєднання для перевірки' : 'Значення для перевірки');
            sc.values.forEach(function (v, i) {
                var b = el('button', 'bvs-val', v);
                b.type = 'button';
                b.setAttribute('aria-pressed', 'false');
                b.addEventListener('click', function () { toggleVal(i); });
                vl.appendChild(b);
                valBtns.push(b);
            });
            work.appendChild(vl);
            var cnt = el('p', 'bvs-spec__count', countText(0));
            cnt.setAttribute('aria-live', 'polite');
            work.appendChild(cnt);
        } else {
            work.appendChild(el('span', 'bvs-paper__org', sc.facts_title || 'Замовлення'));
            var fl = el('ul', 'bvs-note__lines bvs-note__plain');
            sc.facts.forEach(function (f, i) { fl.appendChild(el('li', i === sc.facts.length - 1 ? 'bvs-spec__result' : null, f)); });
            work.appendChild(fl);
        }
        var go = el('button', 'bvs-buy', 'Віддати майстру');
        go.type = 'button';
        go.addEventListener('click', function () { send(); });
        work.appendChild(go);
        var msg = el('div', 'bvs-msg', sc.mode === 'unclear' ? 'Торкніться вимоги, яку неможливо перевірити, і виберіть питання.'
            : sc.pick_say ? sc.pick_say : sc.select === 'one' ? 'Торкніться правила в книзі, яке порушено.'
            : (sc.mode === 'case' ? 'Виберіть по одному варіанту в кожній частині.' : sc.mode === 'pairs' ? 'Торкніться рядків, які перевірите.' : 'Торкніться значень, які перевірите.'));
        msg.setAttribute('aria-live', 'polite');
        msg.setAttribute('role', 'status');
        work.appendChild(msg);
        desk.appendChild(work);
        stage.appendChild(desk);
        stage.appendChild(el('div', 'bvs-ground'));
        grid.appendChild(stage);

        var P = sidePanel(o, sc, { title: 'Майстер прийняв роботу!', again: 'Пройти ще раз (нова книга)', logTitle: 'Що ви віддавали майстру',
            busy: function () { return busy; }, say: function (t) { msg.textContent = t; } });
        grid.appendChild(P.side);
        root.appendChild(grid);
        host.appendChild(root);

        function idle() { return !(busy || locked || finished || P.done()); }
        function pickReq(i) {
            if (!idle()) { return; }
            pickIdx = pickIdx === i ? null : i;
            reqBtns.forEach(function (b, j) { b.setAttribute('aria-pressed', j === pickIdx ? 'true' : 'false'); b.classList.remove('is-wrong'); });
            msg.className = 'bvs-msg';
            msg.textContent = pickIdx === null ? 'Вибір знято.' : (sc.mode === 'unclear' ? 'Вибрано вимогу ' + (i + 1) + '. Виберіть питання й натисніть «Віддати майстру».'
                : sc.kind === 'assert' ? 'Вибрано автотест ' + (i + 1) + '. Тепер натисніть «Віддати майстру».'
                : 'Вибрано правило ' + (i + 1) + '. Тепер натисніть «Віддати майстру».');
            Sound.tone(440, 0.05, 'square');
        }
        function toggleVal(i) {
            if (!idle()) { return; }
            var k = picks.indexOf(i);
            if (k >= 0) { picks.splice(k, 1); } else { picks.push(i); }
            valBtns.forEach(function (b, j) { b.setAttribute('aria-pressed', picks.indexOf(j) >= 0 ? 'true' : 'false'); b.classList.remove('is-wrong'); });
            cnt.textContent = countText(picks.length);
            Sound.tone(picks.indexOf(i) >= 0 ? 520 : 380, 0.05, 'sine');
        }
        function countText(n) { return 'Вибрано: ' + n + (sc.pairs_min ? ' (менше ніж ' + sc.pairs_min + ' не вистачить)' : ''); }
        function slotVals() {
            var s = {};
            sc.slots.forEach(function (sl) {
                s[sl.key] = null;
                radios[sl.key].forEach(function (r) { if (r.checked) { s[sl.key] = parseInt(r.value, 10); } });
            });
            return s;
        }
        function input() {
            if (sc.mode === 'case') { return { slots: slotVals() }; }
            if (sc.mode === 'unclear') { return { pick: pickIdx, slots: slotVals() }; }
            if (sc.mode === 'classes' || sc.mode === 'pairs') { return { picks: picks.slice().sort(function (a, b) { return a - b; }) }; }
            return { pick: pickIdx };
        }
        function describe(inp) {
            if (sc.mode === 'case') {
                return sc.slots.map(function (sl) { var v = inp.slots[sl.key]; return v === null ? '—' : sl.options[v]; }).join(' · ');
            }
            if (sc.mode === 'classes') { return inp.picks.map(function (i) { return sc.values[i]; }).join(', ') || '—'; }
            if (sc.mode === 'pairs') { return inp.picks.length ? 'Рядків: ' + inp.picks.length : '—'; }
            if (sc.mode === 'unclear') {
                var qv = inp.slots.q;
                return (inp.pick === null ? '—' : 'Вимога ' + (inp.pick + 1)) + (qv === null || qv === undefined ? '' : ' · ' + sc.slots[0].options[qv]);
            }
            return inp.pick === null ? '—' : (sc.kind === 'assert' ? 'Автотест ' : 'Правило ') + (inp.pick + 1);
        }
        function send(retry) {
            if (!idle()) { return; }
            busy = true;
            go.disabled = true;
            var inp = input();
            o.api('scene_act', { token: o.token, op: 'spec', input: inp }).then(function (r) {
                busy = false;
                go.disabled = locked;
                if (!r.ok) {
                    if (r.error === 'conflict' && !retry) { send(true); return; }
                    if (r.error === 'expired') { o.err('expired'); return; }
                    var t = { too_long: 'Майстер не зміг прочитати відповідь. Спробуйте ще раз.', too_many_actions: 'Дій у цій спробі вже ' + sc.max_actions + '. Здайте роботу або почніть заново.',
                        already_checked: 'Роботу вже здано.', rate_limited: 'Забагато натискань за хвилину. Зачекайте трохи.' }[r.error];
                    msg.textContent = t || 'Пекарня не відповідає. Спробуйте ще раз.';
                    msg.className = 'bvs-msg is-bad';
                    return;
                }
                var x = r.reaction;
                msg.textContent = x.text + (x.wrong_left !== undefined && x.result !== 'bug' ? ' Хибних спроб ще можна: ' + x.wrong_left + '.' : '');
                msg.className = 'bvs-msg' + (x.result === 'useless' ? ' is-bad' : '');
                if (x.locked) {
                    locked = true;
                    go.disabled = true;
                    P.mentor.say('Забагато хибних спроб. Почніть з <b>новою книгою</b> — у ній будуть інші правила.', 'neutral');
                }
                if (x.result === 'info') { P.update(r.found, r.can_submit); return; }
                var shown = describe(inp);
                if (x.result === 'bug') {
                    finished = true;
                    work.classList.add('is-done');
                    if (pickIdx !== null && reqBtns[pickIdx]) { reqBtns[pickIdx].classList.add('is-found'); }
                    reqBtns.concat(valBtns).forEach(function (b) { b.disabled = true; });
                    Object.keys(radios).forEach(function (k) { radios[k].forEach(function (rr) { rr.disabled = true; }); });
                    go.disabled = true;
                    if (!reduced) { work.classList.remove('is-shake'); void work.offsetWidth; work.classList.add('is-shake'); }
                    showBugs(P, stage, go, x, shown);
                } else {
                    if (pickIdx !== null && reqBtns[pickIdx] && !(sc.mode === 'unclear' && x.slots_wrong && x.slots_wrong.length)) { reqBtns[pickIdx].classList.add('is-wrong'); }
                    (x.values_wrong || []).forEach(function (i) { if (valBtns[i]) { valBtns[i].classList.add('is-wrong'); } });
                    (x.slots_wrong || []).forEach(function (label) {
                        sc.slots.forEach(function (s) { if (s.label === label && fieldsets[s.key]) { fieldsets[s.key].classList.add('is-wrong'); } });
                    });
                    P.log.add(shown, 'майстер не прийняв', null);
                    if (!x.locked) { P.mentor.say(x.text, 'neutral'); }
                }
                P.update(r.found, r.can_submit);
            });
        }
        var first = reqBtns[0] || valBtns[0] || (sc.slots && sc.slots[0] ? radios[sc.slots[0].key][0] : null);
        if (first) { first.focus({ preventScroll: true }); }
    }

    // ---------- Сцена «Прогін» (run_scene, Глава 3) ----------
    // Каса каруселі (op 'run' {a, c}) і, у режимі run, тест-кейси з позначками (op 'mark'); у explore — «Це поломка!» (op 'flag');
    // у find (9.4) — застосунок «Свято Багвіля»: «Це поломка!», а після стоп-поломки — звіт із варіантів (op 'report' {slots}).
    // Як поводиться каса, які кейси ламаються й де поломки — лише на сервері.
    var RUN_MARKS = [['pass', '✓ Пройшла'], ['fail', '✗ Не пройшла'], ['blocked', '⏸ Заблокована']];

    function run(o) {
        var sc = o.scene;
        var busy = false;
        var locked = false;
        var finished = false;
        var explore = sc.mode === 'explore' || sc.mode === 'find';
        var find = sc.mode === 'find';
        var appName = sc.app_title || 'Каса на ярмарку';
        var host = o.host;
        while (host.firstChild) { host.removeChild(host.firstChild); }
        host.setAttribute('aria-busy', 'false');
        var root = el('div', 'bvs');
        var top = el('div', 'bvs-top');
        var stats = el('div', 'bvs-stats');
        var chipS = el('div', 'bvs-chip');
        chipS.appendChild(Sound.button());
        stats.appendChild(chipS);
        var chipB = null;
        if (explore && sc.max_buys) {
            chipB = el('div', 'bvs-chip', 'Покупок лишилося: ' + sc.max_buys);
            chipB.setAttribute('aria-live', 'polite');
            stats.appendChild(chipB);
        }
        top.appendChild(stats);
        root.appendChild(top);

        var grid = el('div', 'bvs-grid');
        var stage = el('section', 'bvs-scene bvs-hall');
        stage.setAttribute('aria-label', find ? appName + ': квитки на ' + sc.ride : 'Ярмарок: каса ' + sc.ride);
        stage.appendChild(svgEl(BACKDROP));
        var art = el('div', 'bvs-hall__box');
        art.appendChild(svgEl(KIOSK_SVG));
        stage.appendChild(art);

        var desk = el('div', 'bvs-desk' + (explore && !find ? '' : ' bvs-desk--wide'));
        var box = el('section', 'bvs-kiosk');
        box.appendChild(el('span', 'bvs-paper__org', appName));
        var sign = el('ul', 'bvs-kiosk__sign');
        sign.appendChild(el('li', null, sc.sticker));
        box.appendChild(sign);
        var inputs = {};
        [['a', 'Дорослі'], ['c', 'Дитячі']].forEach(function (f) {
            var row = el('div', 'bvs-kiosk__row bvs-run__row');
            var id = 'bvs-r' + f[0];
            var lab = el('label', null, f[1]);
            lab.htmlFor = id;
            row.appendChild(lab);
            var inp = el('input', 'bvs-field__input bvs-kiosk__inp');
            inp.id = id;
            inp.type = 'text';
            inp.value = find ? '0' : (f[0] === 'a' ? '1' : '0');
            inp.inputMode = 'numeric';
            inp.maxLength = 6;
            inp.setAttribute('autocomplete', 'off');
            inp.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); buyNow(); } });
            row.appendChild(inp);
            box.appendChild(row);
            inputs[f[0]] = inp;
        });
        var buy = el('button', 'bvs-buy', 'Купити');
        buy.type = 'button';
        buy.addEventListener('click', function () { buyNow(); });
        box.appendChild(buy);
        var receipt = el('div', 'bvs-kiosk__receipt');
        receipt.hidden = true;
        receipt.setAttribute('aria-live', 'polite');
        box.appendChild(receipt);
        var flag = null;
        if (explore) {
            flag = el('button', 'bvs-buy bvs-buy--alt', 'Це поломка!');
            flag.type = 'button';
            flag.disabled = true;
            flag.addEventListener('click', function () { send('flag', {}); });
            box.appendChild(flag);
        }
        desk.appendChild(box);

        var marks = sc.cases.map(function () { return null; });
        var caseRows = [];
        var go = null;
        var work = null;
        if (!explore) {
            work = el('section', 'bvs-note bvs-run');
            work.appendChild(el('span', 'bvs-paper__org', 'Тест-кейси прогону'));
            sc.cases.forEach(function (cs, i) {
                var item = el('div', 'bvs-run__case');
                var h = el('p', 'bvs-run__title');
                h.appendChild(el('b', null, cs.n + '. ' + cs.title));
                var tag = el('span', 'bvs-run__tag', 'ще не виконано');
                h.appendChild(tag);
                item.appendChild(h);
                var dl = el('dl', 'bvs-run__dl');
                dl.appendChild(el('dt', null, 'Кроки'));
                dl.appendChild(el('dd', null, cs.steps));
                dl.appendChild(el('dt', null, 'Очікувано'));
                dl.appendChild(el('dd', null, cs.exp));
                item.appendChild(dl);
                var grp = el('div', 'bvs-run__marks');
                grp.setAttribute('role', 'group');
                grp.setAttribute('aria-label', 'Позначка тест-кейсу ' + cs.n);
                var btns = [];
                RUN_MARKS.forEach(function (m) {
                    var b = el('button', 'bvs-run__mark bvs-run__mark--' + m[0], m[1]);
                    b.type = 'button';
                    b.setAttribute('aria-pressed', 'false');
                    b.addEventListener('click', function () { setMark(i, m[0]); });
                    grp.appendChild(b);
                    btns.push(b);
                });
                item.appendChild(grp);
                work.appendChild(item);
                caseRows.push({ item: item, tag: tag, btns: btns });
            });
            go = el('button', 'bvs-buy', 'Віддати результати прогону');
            go.type = 'button';
            go.addEventListener('click', function () { send('mark', { marks: marks.slice() }); });
            work.appendChild(go);
            desk.appendChild(work);
        }
        // 9.4: форма звіту про стоп-поломку — зʼявляється, коли сервер підтвердив стоп-поломку (варіанти приходять лише тоді).
        var rep = null;
        var repRadios = {};
        var repSets = {};
        var repGo = null;
        function buildReport(slots) {
            if (rep) { return; }
            sc.slots = slots;
            rep = el('section', 'bvs-note bvs-spec bvs-run__report');
            rep.appendChild(el('span', 'bvs-paper__org', 'Звіт про стоп-поломку для майстрів'));
            slots.forEach(function (s) {
                var fs = el('fieldset', 'bvs-cards');
                fs.appendChild(el('legend', null, s.label));
                repRadios[s.key] = [];
                s.options.forEach(function (txt, k) {
                    var lab = el('label', 'bvs-cardopt');
                    var r = el('input');
                    r.type = 'radio';
                    r.name = 'bvs-run-' + s.key;
                    r.value = String(k);
                    r.addEventListener('change', function () { fs.classList.remove('is-wrong'); });
                    lab.appendChild(r);
                    lab.appendChild(el('span', null, txt));
                    fs.appendChild(lab);
                    repRadios[s.key].push(r);
                });
                repSets[s.key] = fs;
                rep.appendChild(fs);
            });
            repGo = el('button', 'bvs-buy', 'Віддати звіт майстрам');
            repGo.type = 'button';
            repGo.addEventListener('click', function () {
                var v = {};
                slots.forEach(function (sl) {
                    v[sl.key] = null;
                    repRadios[sl.key].forEach(function (r) { if (r.checked) { v[sl.key] = parseInt(r.value, 10); } });
                });
                send('report', { slots: v });
            });
            rep.appendChild(repGo);
            rep.appendChild(msg);
            desk.appendChild(rep);
            var f0 = repRadios[slots[0].key][0];
            if (f0) { f0.focus({ preventScroll: true }); }
            if (rep.scrollIntoView) { rep.scrollIntoView({ block: 'nearest', behavior: reduced ? 'auto' : 'smooth' }); }
        }
        var msg = el('div', 'bvs-msg', find ? 'Купуйте різні квитки й порівнюйте з умовами. Не так? Натисніть «Це поломка!».'
            : explore ? 'Купуйте різне й порівнюйте з наліпкою. Не так? Натисніть «Це поломка!».'
            : 'Виконайте кроки кожного тест-кейсу на касі й поставте позначку.');
        msg.setAttribute('aria-live', 'polite');
        msg.setAttribute('role', 'status');
        (work || box).appendChild(msg);
        stage.appendChild(desk);
        stage.appendChild(el('div', 'bvs-ground'));
        grid.appendChild(stage);

        var P = sidePanel(o, sc, { title: find ? 'Стоп-поломку описано!' : explore ? 'Поломки знайдено!' : 'Прогін прийнято!',
            again: find ? 'Пройти ще раз (нова версія застосунку)' : 'Пройти ще раз (нова каса)',
            logTitle: explore ? 'Що ви купували' : 'Покупки й позначки', busy: function () { return busy; }, say: function (t) { msg.textContent = t; } });
        grid.appendChild(P.side);
        root.appendChild(grid);
        host.appendChild(root);

        function idle() { return !(busy || finished || P.done()); }
        function setMark(i, v) {
            if (!idle() || locked) { return; }
            marks[i] = marks[i] === v ? null : v;
            caseRows[i].btns.forEach(function (b, k) { b.setAttribute('aria-pressed', RUN_MARKS[k][0] === marks[i] ? 'true' : 'false'); });
            caseRows[i].item.classList.remove('is-wrong');
            Sound.tone(480, 0.05, 'sine');
        }
        function buyNow() { send('run', { a: inputs.a.value, c: inputs.c.value }); }
        function send(op, input, retry) {
            if (!idle()) { return; }
            if (op !== 'run' && locked) { return; }
            busy = true;
            buy.disabled = true;
            if (go) { go.disabled = true; }
            if (flag) { flag.disabled = true; }
            if (repGo) { repGo.disabled = true; }
            o.api('scene_act', { token: o.token, op: op, input: input }).then(function (r) {
                busy = false;
                buy.disabled = false;
                if (go) { go.disabled = locked; }
                if (repGo) { repGo.disabled = locked; }
                if (!r.ok) {
                    if (r.error === 'conflict' && !retry) { send(op, input, true); return; }
                    if (r.error === 'expired') { o.err('expired'); return; }
                    var t = { too_long: 'Каса не зрозуміла запит. Спробуйте ще раз.', too_many_actions: 'Дій у цій спробі вже ' + sc.max_actions + '. Здайте роботу або почніть заново.',
                        already_checked: 'Роботу вже здано.', rate_limited: 'Забагато натискань за хвилину. Зачекайте трохи.' }[r.error];
                    msg.textContent = t || 'Каса не відповідає. Спробуйте ще раз.';
                    msg.className = 'bvs-msg is-bad';
                    return;
                }
                var x = r.reaction;
                if (op === 'run') {
                    receipt.hidden = false;
                    receipt.textContent = x.text;
                    receipt.className = 'bvs-kiosk__receipt' + (x.kiosk_ok ? ' is-ok' : ' is-no');
                    var shownIn = 'Дорослі ' + input.a + ', дитячі ' + input.c;
                    P.log.add(shownIn, x.text.replace(/^(Каса|Застосунок): /, ''), null);
                    if (x.ran) {
                        var row = caseRows[x.ran - 1];
                        if (row) { row.tag.textContent = 'кроки виконано'; row.item.classList.add('is-ran'); }
                        msg.className = 'bvs-msg';
                        msg.textContent = 'Це кроки тест-кейсу ' + x.ran + '. Порівняйте відповідь каси з очікуваним і поставте позначку.';
                    } else if (x.buys_left === 0) {
                        msg.className = 'bvs-msg is-bad';
                        msg.textContent = x.text;
                    }
                    if (chipB && x.buys_left !== null && x.buys_left !== undefined) { chipB.textContent = 'Покупок лишилося: ' + x.buys_left; }
                    if (flag) { flag.disabled = locked; }
                    Sound.tone(x.kiosk_ok ? 660 : 300, 0.08, 'sine');
                    P.update(r.found, r.can_submit);
                    return;
                }
                msg.textContent = x.text + (x.wrong_left !== undefined && x.result !== 'bug' ? ' Хибних спроб ще можна: ' + x.wrong_left + '.' : '');
                msg.className = 'bvs-msg' + (x.result === 'useless' ? ' is-bad' : '');
                if (x.locked) {
                    locked = true;
                    if (go) { go.disabled = true; }
                    if (flag) { flag.disabled = true; }
                    P.mentor.say('Забагато хибних спроб. Почніть з <b>новою касою</b> — у ній будуть інші поломки.', 'neutral');
                }
                if (x.minor) { P.log.add(receipt.textContent.replace(/^(Каса|Застосунок): /, ''), 'дрібна поломка, не стоп', null); }
                if (x.minor || x.result === 'info') { P.update(r.found, r.can_submit); return; }
                var shown = op === 'report' ? (sc.slots || []).map(function (sl) { var v = input.slots[sl.key]; return v === null ? '—' : sl.options[v]; }).join(' · ')
                    : op === 'flag' ? receipt.textContent.replace(/^(Каса|Застосунок): /, '') : marks.map(function (m, i) { return (i + 1) + ': ' + (m === 'pass' ? '✓' : m === 'fail' ? '✗' : '⏸'); }).join(' ');
                if (x.result === 'bug') {
                    if (op === 'mark') {
                        finished = true;
                        work.classList.add('is-done');
                        caseRows.forEach(function (row) { row.btns.forEach(function (b) { b.disabled = true; }); });
                        go.disabled = true;
                    }
                    if (op === 'report') {
                        finished = true;
                        rep.classList.add('is-done');
                        Object.keys(repRadios).forEach(function (k) { repRadios[k].forEach(function (rr) { rr.disabled = true; }); });
                        repGo.disabled = true;
                    }
                    var target = op === 'flag' ? flag : op === 'report' ? repGo : go;
                    if (!reduced) { var shake = work || box; shake.classList.remove('is-shake'); void shake.offsetWidth; shake.classList.add('is-shake'); }
                    showBugs(P, stage, target, x, shown);
                    if (x.report && x.report.slots) {
                        if (flag) { flag.disabled = true; }
                        buildReport(x.report.slots);
                    }
                } else {
                    (x.slots_wrong || []).forEach(function (label) {
                        (sc.slots || []).forEach(function (s2) { if (s2.label === label && repSets[s2.key]) { repSets[s2.key].classList.add('is-wrong'); } });
                    });
                    var m = /^Тест-кейс (\d+)/.exec(x.text || '');
                    if (m && caseRows[m[1] - 1]) { caseRows[m[1] - 1].item.classList.add('is-wrong'); }
                    P.log.add(shown, 'майстер не прийняв', null);
                    if (!x.locked) { P.mentor.say(x.text, 'neutral'); }
                }
                P.update(r.found, r.can_submit);
            });
        }
        inputs.a.focus({ preventScroll: true });
    }

    // ---------- Сцена «Карта станів» (state_scene, Глава 4) ----------
    // Пульт порому: кнопки дій (op 'press' {a}) і «Це поломка!» про останній перехід (op 'flag'). Схема дозволених переходів
    // показана поруч; куди насправді веде кнопка і де поломка — лише на сервері.
    var FERRY_SVG = '<svg class="bvs-hall__svg" viewBox="0 0 120 70" aria-hidden="true" focusable="false">'
        + '<path d="M14 40h92l-10 16H24z" fill="#5b6fd6" stroke="#00032c" stroke-width="3" stroke-linejoin="round"/>'
        + '<rect x="34" y="24" width="48" height="16" rx="3" fill="#e8ecff" stroke="#00032c" stroke-width="2.5"/>'
        + '<g fill="#7fb3ff"><circle cx="46" cy="32" r="3.5"/><circle cx="58" cy="32" r="3.5"/><circle cx="70" cy="32" r="3.5"/></g>'
        + '<rect x="54" y="10" width="8" height="14" fill="#00032c"/><path d="M6 62q8-6 16 0t16 0 16 0 16 0 16 0 16 0 16 0" fill="none" stroke="#4fe0b6" stroke-width="3" stroke-linecap="round"/></svg>';

    function state(o) {
        var sc = o.scene;
        var busy = false;
        var locked = false;
        var finished = false;
        var host = o.host;
        while (host.firstChild) { host.removeChild(host.firstChild); }
        host.setAttribute('aria-busy', 'false');
        var root = el('div', 'bvs');
        var top = el('div', 'bvs-top');
        var stats = el('div', 'bvs-stats');
        var chipS = el('div', 'bvs-chip');
        chipS.appendChild(Sound.button());
        stats.appendChild(chipS);
        top.appendChild(stats);
        root.appendChild(top);

        var grid = el('div', 'bvs-grid');
        var stage = el('section', 'bvs-scene bvs-hall');
        stage.setAttribute('aria-label', 'Порт: ' + sc.place_title);
        stage.appendChild(svgEl(BACKDROP));
        var art = el('div', 'bvs-hall__box');
        art.appendChild(svgEl(FERRY_SVG));
        stage.appendChild(art);

        var desk = el('div', 'bvs-desk bvs-desk--wide');
        var box = el('section', 'bvs-kiosk bvs-state');
        box.appendChild(el('span', 'bvs-paper__org', 'Пульт · ' + sc.place_title));
        var now = el('p', 'bvs-state__now');
        now.appendChild(el('small', null, 'Зараз'));
        var nowT = el('b', null, sc.start);
        now.appendChild(nowT);
        now.setAttribute('aria-live', 'polite');
        box.appendChild(now);
        var keys = el('div', 'bvs-state__keys');
        keys.setAttribute('role', 'group');
        keys.setAttribute('aria-label', 'Кнопки пульта');
        var keyBtns = [];
        Object.keys(sc.actions).forEach(function (k) {
            var b = el('button', 'bvs-state__key', sc.actions[k]);
            b.type = 'button';
            b.addEventListener('click', function () { send('press', { a: k }); });
            keys.appendChild(b);
            keyBtns.push(b);
        });
        box.appendChild(keys);
        var receipt = el('div', 'bvs-kiosk__receipt');
        receipt.hidden = true;
        box.appendChild(receipt);
        var flag = el('button', 'bvs-buy bvs-buy--alt', 'Це поломка!');
        flag.type = 'button';
        flag.disabled = true;
        flag.addEventListener('click', function () { send('flag', {}); });
        box.appendChild(flag);
        desk.appendChild(box);

        var map = el('section', 'bvs-note bvs-state__map');
        map.appendChild(el('span', 'bvs-paper__org', 'Схема дозволених переходів'));
        var ul = el('ul', 'bvs-state__rules');
        sc.schema.forEach(function (t) {
            var li = el('li');
            li.appendChild(el('span', 'bvs-state__st', t.from));
            li.appendChild(el('span', 'bvs-state__act', '«' + t.action + '» →'));
            li.appendChild(el('span', 'bvs-state__st', t.to));
            ul.appendChild(li);
        });
        map.appendChild(ul);
        map.appendChild(el('p', 'bvs-spec__count', 'Інших переходів немає: на будь-яку іншу кнопку пором має відповісти «Не можна».'));
        var msg = el('div', 'bvs-msg', 'Натискайте кнопки й порівнюйте табличку «Зараз» зі схемою. Не так? Натисніть «Це поломка!».');
        msg.setAttribute('aria-live', 'polite');
        msg.setAttribute('role', 'status');
        map.appendChild(msg);
        desk.appendChild(map);
        stage.appendChild(desk);
        stage.appendChild(el('div', 'bvs-ground'));
        grid.appendChild(stage);

        var P = sidePanel(o, sc, { title: 'Зайвий перехід знайдено!', again: 'Пройти ще раз (новий пульт)', logTitle: 'Що ви натискали',
            busy: function () { return busy; }, say: function (t) { msg.textContent = t; } });
        grid.appendChild(P.side);
        root.appendChild(grid);
        host.appendChild(root);

        var lastPress = null;
        function idle() { return !(busy || finished || P.done()); }
        function send(op, input, retry) {
            if (!idle() || (op === 'flag' && locked)) { return; }
            busy = true;
            keyBtns.forEach(function (b) { b.disabled = true; });
            flag.disabled = true;
            o.api('scene_act', { token: o.token, op: op, input: input }).then(function (r) {
                busy = false;
                keyBtns.forEach(function (b) { b.disabled = false; });
                flag.disabled = locked || lastPress === null;
                if (!r.ok) {
                    if (r.error === 'conflict' && !retry) { send(op, input, true); return; }
                    if (r.error === 'expired') { o.err('expired'); return; }
                    var t = { too_long: 'Пульт не зрозумів натискання. Спробуйте ще раз.', too_many_actions: 'Дій у цій спробі вже ' + sc.max_actions + '. Здайте роботу або почніть заново.',
                        already_checked: 'Роботу вже здано.', rate_limited: 'Забагато натискань за хвилину. Зачекайте трохи.' }[r.error];
                    msg.textContent = t || 'Пульт не відповідає. Спробуйте ще раз.';
                    msg.className = 'bvs-msg is-bad';
                    return;
                }
                var x = r.reaction;
                if (x.now) { nowT.textContent = x.now; }
                if (op === 'press') {
                    lastPress = sc.actions[input.a];
                    receipt.hidden = false;
                    receipt.textContent = x.text;
                    receipt.className = 'bvs-kiosk__receipt' + (x.moved ? ' is-ok' : ' is-no');
                    if (x.moved && !reduced) { now.classList.remove('is-moved'); void now.offsetWidth; now.classList.add('is-moved'); }
                    P.log.add(lastPress, 'зараз: ' + x.now, null);
                    flag.disabled = locked;
                    Sound.tone(x.moved ? 620 : 300, 0.07, 'sine');
                    P.update(r.found, r.can_submit);
                    return;
                }
                msg.textContent = x.text + (x.wrong_left !== undefined && x.result !== 'bug' ? ' Хибних спроб ще можна: ' + x.wrong_left + '.' : '');
                msg.className = 'bvs-msg' + (x.result === 'useless' ? ' is-bad' : '');
                if (x.locked) {
                    locked = true;
                    flag.disabled = true;
                    P.mentor.say('Забагато хибних спроб. Почніть з <b>новим пультом</b> — у ньому буде інша поломка.', 'neutral');
                }
                if (x.result === 'info') { P.update(r.found, r.can_submit); return; }
                if (x.result === 'bug') {
                    finished = true;
                    box.classList.add('is-done');
                    keyBtns.forEach(function (b) { b.disabled = true; });
                    flag.disabled = true;
                    if (!reduced) { box.classList.remove('is-shake'); void box.offsetWidth; box.classList.add('is-shake'); }
                    showBugs(P, stage, flag, x, lastPress || '');
                } else {
                    P.log.add(lastPress || '—', 'майстер не прийняв', null);
                    if (!x.locked) { P.mentor.say(x.text, 'neutral'); }
                }
                P.update(r.found, r.can_submit);
            });
        }
        if (keyBtns[0]) { keyBtns[0].focus({ preventScroll: true }); }
    }

    // ---------- Сцена «Консоль запитів» (api_scene, Глава 5) ----------
    // Запит складається з кнопок: дія, адреса, кількість і ключ доступу (op 'send' {m, p, n, k}); відповідь каси — код і рядки
    // «поле: значення». У режимах find / token — «Це поломка!» про останню відповідь (op 'flag' {f} або {}). Як відповідає каса
    // і де поломка — лише на сервері; справжніх запитів у мережу немає.
    var WIRE_SVG = '<svg class="bvs-hall__svg" viewBox="0 0 120 70" aria-hidden="true" focusable="false">'
        + '<path d="M60 4v20M48 12h24" stroke="#00032c" stroke-width="3" stroke-linecap="round"/>'
        + '<rect x="22" y="24" width="76" height="40" rx="5" fill="#fff8e6" stroke="#00032c" stroke-width="3"/>'
        + '<rect x="30" y="32" width="60" height="18" rx="3" fill="#0f1a3d"/>'
        + '<g fill="#4fe0b6"><rect x="35" y="38" width="10" height="4"/><rect x="48" y="38" width="4" height="4"/><rect x="55" y="38" width="14" height="4"/></g>'
        + '<circle cx="60" cy="4" r="3" fill="#ffd23f"/><path d="M4 58q10-8 18 0M98 58q10-8 18 0" fill="none" stroke="#4fe0b6" stroke-width="3" stroke-linecap="round"/></svg>';

    function api(o) {
        var sc = o.scene;
        var busy = false;
        var locked = false;
        var finished = false;
        var host = o.host;
        while (host.firstChild) { host.removeChild(host.firstChild); }
        host.setAttribute('aria-busy', 'false');
        var root = el('div', 'bvs');
        var top = el('div', 'bvs-top');
        var stats = el('div', 'bvs-stats');
        var chipS = el('div', 'bvs-chip');
        chipS.appendChild(Sound.button());
        stats.appendChild(chipS);
        top.appendChild(stats);
        root.appendChild(top);

        var grid = el('div', 'bvs-grid');
        var stage = el('section', 'bvs-scene bvs-hall');
        stage.setAttribute('aria-label', 'Телеграф: ' + sc.place_title);
        stage.appendChild(svgEl(BACKDROP));
        var art = el('div', 'bvs-hall__box');
        art.appendChild(svgEl(WIRE_SVG));
        stage.appendChild(art);

        var desk = el('div', 'bvs-desk bvs-desk--wide');
        var box = el('section', 'bvs-kiosk bvs-api');
        box.appendChild(el('span', 'bvs-paper__org', 'Консоль запитів · ' + sc.place_title));
        var req = { m: 'get', p: 'schedule', n: 0, k: true };
        var groups = {};
        function group(key, title, opts) {
            var fs = el('div', 'bvs-api__row');
            fs.appendChild(el('span', 'bvs-api__lbl', title));
            var wrap = el('div', 'bvs-api__opts');
            wrap.setAttribute('role', 'group');
            wrap.setAttribute('aria-label', title);
            var btns = [];
            opts.forEach(function (op) {
                var b = el('button', 'bvs-api__opt', op[1]);
                b.type = 'button';
                b.addEventListener('click', function () { req[key] = op[0]; paint(); Sound.tone(480, 0.04, 'sine'); });
                wrap.appendChild(b);
                btns.push({ v: op[0], b: b });
            });
            fs.appendChild(wrap);
            box.appendChild(fs);
            groups[key] = btns;
        }
        group('m', 'Дія', Object.keys(sc.methods).map(function (k) { return [k, sc.methods[k]]; }));
        group('p', 'Адреса', Object.keys(sc.paths).map(function (k) { return [k, sc.paths[k]]; }));
        var ns = [[0, '—']];
        for (var i = 1; i <= sc.max_n; i++) { ns.push([i, String(i)]); }
        group('n', 'Кількість квитків', ns);
        group('k', 'Ключ доступу', [[true, 'З ключем'], [false, 'Без ключа']]);
        var line = el('p', 'bvs-api__line');
        line.setAttribute('aria-live', 'polite');
        box.appendChild(line);
        var sendB = el('button', 'bvs-buy', 'Надіслати');
        sendB.type = 'button';
        sendB.addEventListener('click', function () { send('send', { m: req.m, p: req.p, n: req.n, k: req.k }); });
        box.appendChild(sendB);
        desk.appendChild(box);

        var resp = el('section', 'bvs-note bvs-api__resp');
        resp.appendChild(el('span', 'bvs-paper__org', 'Відповідь каси'));
        var codeP = el('p', 'bvs-api__code', 'Ще нічого не надіслано');
        codeP.setAttribute('aria-live', 'polite');
        resp.appendChild(codeP);
        var body = el('ul', 'bvs-api__body');
        resp.appendChild(body);
        var picked = null;
        var lineBtns = [];
        var flag = null;
        if (sc.flag) {
            flag = el('button', 'bvs-buy bvs-buy--alt', 'Це поломка!');
            flag.type = 'button';
            flag.disabled = true;
            flag.addEventListener('click', function () { send('flag', sc.pick_line ? { f: picked } : {}); });
            resp.appendChild(flag);
        }
        var msg = el('div', 'bvs-msg', sc.mode === 'compose' ? 'Складіть запит із частин і натисніть «Надіслати».'
            : (sc.pick_line ? 'Надсилайте запити й читайте відповіді. Дивний рядок? Торкніться його й натисніть «Це поломка!».'
                : 'Перевірте кожну адресу без ключа. Каса віддала дані? Натисніть «Це поломка!».'));
        msg.setAttribute('aria-live', 'polite');
        msg.setAttribute('role', 'status');
        resp.appendChild(msg);
        desk.appendChild(resp);
        if (sc.facts && sc.facts.length) {
            var fx = el('section', 'bvs-case bvs-api__facts');
            var fl = el('ul', 'bvs-case__facts');
            sc.facts.forEach(function (f, j) { if (j === 0 && /:$/.test(f)) { fx.appendChild(el('h3', null, f.replace(/:$/, ''))); } else { fl.appendChild(el('li', null, f)); } });
            fx.appendChild(fl);
            desk.appendChild(fx);
        }
        stage.appendChild(desk);
        stage.appendChild(el('div', 'bvs-ground'));
        grid.appendChild(stage);

        var P = sidePanel(o, sc, { title: sc.mode === 'compose' ? 'Доручення виконано!' : 'Поломку знайдено!', again: 'Пройти ще раз (нова консоль)',
            logTitle: 'Що ви надсилали', busy: function () { return busy; }, say: function (t) { msg.textContent = t; } });
        grid.appendChild(P.side);
        root.appendChild(grid);
        host.appendChild(root);

        function show(v) {
            if (Array.isArray(v)) { return '[' + v.join(', ') + ']'; }
            return typeof v === 'number' ? String(v) : '"' + v + '"';
        }
        function reqText() {
            return req.m.toUpperCase() + ' ' + sc.paths[req.p] + (req.m === 'post' && req.n > 0 ? ' · кількість ' + req.n : '') + (req.k ? '' : ' · без ключа');
        }
        function paint() {
            Object.keys(groups).forEach(function (k) {
                groups[k].forEach(function (x) { x.b.setAttribute('aria-pressed', x.v === req[k] ? 'true' : 'false'); });
            });
            line.textContent = 'Запит: ' + reqText();
        }
        function setBusy(on) {
            busy = on;
            sendB.disabled = on || finished;
            Object.keys(groups).forEach(function (k) { groups[k].forEach(function (x) { x.b.disabled = on || finished; }); });
            lineBtns.forEach(function (b) { b.disabled = on || finished; });
        }
        function renderResponse(x) {
            codeP.textContent = x.code + ' · ' + x.code_text;
            codeP.className = 'bvs-api__code is-' + String(x.code).charAt(0) + 'xx';
            while (body.firstChild) { body.removeChild(body.firstChild); }
            lineBtns = [];
            picked = null;
            x.lines.forEach(function (l) {
                var li = el('li');
                var label = l[0] + ': ' + show(l[1]);
                if (sc.pick_line) {
                    var b = el('button', 'bvs-api__field');
                    b.type = 'button';
                    b.appendChild(el('code', null, label));
                    b.appendChild(el('small', null, sc.fields[l[0]] || ''));
                    b.setAttribute('aria-pressed', 'false');
                    b.addEventListener('click', function () {
                        picked = picked === l[0] ? null : l[0];
                        lineBtns.forEach(function (bb) { bb.setAttribute('aria-pressed', bb === b && picked !== null ? 'true' : 'false'); });
                        Sound.tone(520, 0.04, 'sine');
                    });
                    li.appendChild(b);
                    lineBtns.push(b);
                } else {
                    li.appendChild(el('code', null, label));
                    li.appendChild(el('small', null, sc.fields[l[0]] || ''));
                }
                body.appendChild(li);
            });
            if (!reduced) { resp.classList.remove('is-moved'); void resp.offsetWidth; resp.classList.add('is-moved'); }
        }

        var lastReq = null;
        function idle() { return !(busy || finished || P.done()); }
        function send(op, input, retry) {
            if (!idle() || (op === 'flag' && locked)) { return; }
            setBusy(true);
            if (flag) { flag.disabled = true; }
            o.api('scene_act', { token: o.token, op: op, input: input }).then(function (r) {
                setBusy(false);
                if (flag) { flag.disabled = locked || lastReq === null; }
                if (!r.ok) {
                    if (r.error === 'conflict' && !retry) { send(op, input, true); return; }
                    if (r.error === 'expired') { o.err('expired'); return; }
                    var t = { too_long: 'Консоль не зрозуміла запит. Спробуйте ще раз.', too_many_actions: 'Дій у цій спробі вже ' + sc.max_actions + '. Здайте роботу або почніть заново.',
                        already_checked: 'Роботу вже здано.', rate_limited: 'Забагато запитів за хвилину. Зачекайте трохи.' }[r.error];
                    msg.textContent = t || 'Телеграф не відповідає. Спробуйте ще раз.';
                    msg.className = 'bvs-msg is-bad';
                    return;
                }
                var x = r.reaction;
                if (op === 'send') {
                    lastReq = x.req;
                    renderResponse(x);
                    P.log.add(x.req, x.code + ' · ' + x.code_text, null);
                    Sound.tone(x.code === 200 ? 620 : 300, 0.07, 'sine');
                    msg.textContent = x.text;
                    msg.className = 'bvs-msg';
                    if (flag) { flag.disabled = locked; }
                    if (x.result === 'bug') {
                        finished = true;
                        box.classList.add('is-done');
                        setBusy(false);
                        showBugs(P, stage, sendB, x, x.req);
                    }
                    P.update(r.found, r.can_submit);
                    return;
                }
                msg.textContent = x.text + (x.wrong_left !== undefined && x.result !== 'bug' ? ' Хибних спроб ще можна: ' + x.wrong_left + '.' : '');
                msg.className = 'bvs-msg' + (x.result === 'useless' ? ' is-bad' : '');
                if (x.locked) {
                    locked = true;
                    if (flag) { flag.disabled = true; }
                    P.mentor.say('Забагато хибних спроб. Почніть з <b>новою консоллю</b> — у ній буде інша поломка.', 'neutral');
                }
                if (x.result === 'info') { P.update(r.found, r.can_submit); return; }
                if (x.result === 'bug') {
                    finished = true;
                    box.classList.add('is-done');
                    setBusy(false);
                    if (flag) { flag.disabled = true; }
                    if (!reduced) { resp.classList.remove('is-shake'); void resp.offsetWidth; resp.classList.add('is-shake'); }
                    showBugs(P, stage, flag, x, lastReq || '');
                } else {
                    P.log.add(lastReq || '—', 'майстер не прийняв', null);
                    if (!x.locked) { P.mentor.say(x.text, 'neutral'); }
                }
                P.update(r.found, r.can_submit);
            });
        }
        paint();
        if (groups.m[0]) { groups.m[0].b.focus({ preventScroll: true }); }
    }

    window.BVScene = { machine: machine, form: form, table: table, report: report, board: board, kiosk: kiosk, spec: spec, run: run, state: state, api: api, Mentor: Mentor, Collection: Collection, Log: Log, finale: finale, stamp: stamp, pop: pop, Sound: Sound };
})();

(function () {
    'use strict';

    var CSRF = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function el(tag, cls, text) {
        var n = document.createElement(tag);
        if (cls) { n.className = cls; }
        if (text !== undefined && text !== null) { n.textContent = String(text); }
        return n;
    }

    function toast(msg) {
        var t = document.getElementById('bv-toast');
        if (!t) { return; }
        t.textContent = msg;
        t.hidden = false;
        clearTimeout(toast.timer);
        toast.timer = setTimeout(function () { t.hidden = true; }, 3000);
    }

    /**
     * «Мітка: +60 XP, 3 ★. Примітка» — числа окремим <b>, речення окремими <span>. Так рядки для перекладу
     * (bugville-i18n.js) однакові за будь-яких балів: перекладаються один раз і одразу беруться зі словника.
     */
    function earned(cls, label, xp, stars, note) {
        var p = el('p', cls);
        p.appendChild(el('span', null, label));
        p.appendChild(document.createTextNode(' '));
        p.appendChild(el('b', null, '+' + xp + ' XP' + (stars ? ', ' + stars + ' ★' : '')));
        if (note) {
            p.appendChild(document.createTextNode('. '));
            p.appendChild(el('span', null, note));
        }
        return p;
    }

    /** Новини прогресу акаунта (звання, значки) з відповіді API (r.progress) — елемент або null. */
    function progressNews(p) {
        if (!p) { return null; }
        var lines = [];
        if (p.rank_up && p.rank) { lines.push('🎖 Нове звання: ' + p.rank.title + '!'); }
        (p.new_badges || []).forEach(function (b) { lines.push('★ Новий значок: ' + b.title + ' — ' + b.description); });
        if (p.daily && p.streak) {   // лише після Поломки дня: спокійно, без «втратили»
            if (p.streak.restarted) { lines.push('Нова серія починається сьогодні!'); }
            if (p.streak.rested) { lines.push('Пропущений день став вихідним — серія триває.'); }
            lines.push('Днів поспіль: ' + p.streak.current + '. Найкраща серія: ' + p.streak.best + '.');
        }
        if (!lines.length) { return null; }
        var box = el('div', 'bv-news');
        box.setAttribute('role', 'status');
        lines.forEach(function (t) { box.appendChild(el('p', null, t)); });
        if (p.rank_up || (p.new_badges || []).length) {   // свято: нове звання або значок
            box.classList.add('is-celebrate');
            setTimeout(function () { confetti(box.isConnected ? box : null, 46); }, 60);
        }
        return box;
    }

    /** Конфеті з точки (центр елемента або верх екрана). Лише декор: aria-hidden, без reduced-motion, саме прибирається. */
    var CONFETTI_COLORS = ['#2116ad', '#f2b632', '#e4572e', '#4caf7a', '#4c43d8'];
    function confetti(anchor, count) {
        if (reduced) { return; }
        var w = window.innerWidth, h = window.innerHeight;
        var x = w / 2, y = h * 0.3;
        if (anchor) {
            var r = anchor.getBoundingClientRect();
            if (r.bottom > 0 && r.top < h) { x = r.left + r.width / 2; y = r.top + Math.min(r.height / 2, 40); }
        }
        var layer = el('div', 'bv-confetti');
        layer.setAttribute('aria-hidden', 'true');
        for (var i = 0; i < (count || 36); i++) {
            var c = el('i');
            var a = Math.random() * Math.PI * 2, d = 80 + Math.random() * Math.min(220, w * 0.45);
            c.style.cssText = '--x:' + x + 'px;--y:' + y + 'px;--dx:' + Math.round(Math.cos(a) * d) + 'px;--dy:' + Math.round(Math.sin(a) * d * 0.7 + 140 + Math.random() * 120)
                + 'px;--r:' + Math.round(Math.random() * 720 - 360) + 'deg;--t:' + (900 + Math.round(Math.random() * 700)) + 'ms;background:' + CONFETTI_COLORS[i % CONFETTI_COLORS.length]
                + (i % 3 === 0 ? ';border-radius:50%;width:8px;height:8px' : '');
            layer.appendChild(c);
        }
        document.body.appendChild(layer);
        setTimeout(function () { layer.remove(); }, 1800);
    }
    /** Перезапуск короткої CSS-анімації класом (is-turn, is-oops). */
    function replay(node, cls) {
        node.classList.remove(cls);
        void node.offsetWidth;
        node.classList.add(cls);
        clearTimeout(node.bvReplay);
        node.bvReplay = setTimeout(function () { node.classList.remove(cls); }, 1500);
    }

    // ---------- Шапка ----------
    var back = document.querySelector('.bv-back');
    if (back) {
        back.addEventListener('click', function (e) {
            var ref = document.referrer;
            try {
                if (ref && new URL(ref).origin === location.origin && history.length > 1) {
                    e.preventDefault();
                    history.back();
                }
            } catch (err) { /* лишаємо резервну адресу */ }
        });
    }
    var share = document.querySelector('.bv-share');
    if (share) {
        share.addEventListener('click', function () {
            var data = { title: document.title, url: location.href.replace(/[?&]resume=[^&]*/, '') };
            if (navigator.share) {
                navigator.share(data).catch(function () { /* скасовано */ });
                return;
            }
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(data.url).then(function () { toast('Посилання скопійовано'); },
                    function () { toast(data.url); });
            } else {
                toast(data.url);
            }
        });
    }

    // ---------- Перша сторінка (Етап 0): будинок → шлях його місій. Без JS видно всі шляхи; стан (відкрито / закрито) — із сервера ----------
    var street = document.querySelector('.bvh-street');
    if (street) {
        var blds = street.querySelectorAll('.bvh-bld');
        var showLevel = function (lv, focusPanel) {
            blds.forEach(function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-level') === lv ? 'true' : 'false'); });
            document.querySelectorAll('.bvh-path').forEach(function (p) { p.hidden = p.getAttribute('data-level') !== lv; });
            var panel = document.getElementById('bvh-p' + lv);
            if (focusPanel && panel) {
                var r = panel.getBoundingClientRect();
                if (r.top > window.innerHeight - 80) { panel.scrollIntoView({ behavior: reduced ? 'auto' : 'smooth', block: 'start' }); }
            }
        };
        var pressed = street.querySelector('.bvh-bld[aria-pressed="true"]') || blds[0];
        if (pressed) { showLevel(pressed.getAttribute('data-level'), false); }
        street.addEventListener('click', function (e) {
            var b = e.target.closest('.bvh-bld');
            if (b) { showLevel(b.getAttribute('data-level'), true); }
        });
    }

    // ---------- Друк грамоти ----------
    document.querySelectorAll('[data-print]').forEach(function (b) {
        b.addEventListener('click', function () { window.print(); });
    });

    function post(action, data) {
        var body = Object.assign({ action: action, lang: 'uk' }, data || {});
        return fetch('bv-api.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF },
            body: JSON.stringify(body)
        }).then(function (r) {
            return r.json().catch(function () { return { ok: false, error: 'unavailable' }; });
        }, function () { return { ok: false, error: 'network' }; });
    }

    // ---------- Іспит (крок 4) ----------
    var exam = document.getElementById('bv-exam');
    if (exam) {
        (function () {
            var box = document.getElementById('bv-scene');
            var examId = parseInt(exam.getAttribute('data-exam'), 10);
            var minAge = exam.getAttribute('data-min-age') || '16';
            var token = '';
            var tasks = [];
            var idx = 0;
            var busy = false;
            var EXAM_ERR = {
                rate_limited: 'Забагато дій за хвилину. Зачекайте трохи.',
                expired: 'Час на іспит минув. Завершіть його, щоб побачити результат.',
                exam_unavailable: 'Іспит зараз недоступний.',
                locked: 'Цей будинок ще закритий. Спершу пройдіть попередні місії.',
                csrf: 'Сторінка застаріла. Оновіть її.',
                cross_site: 'Сторінка застаріла. Оновіть її.'
            };

            function clear() { while (box.firstChild) { box.removeChild(box.firstChild); } box.setAttribute('aria-busy', 'false'); }
            function btn(text, cls, onClick) {
                var b = el('button', 'bv-btn' + (cls ? ' ' + cls : ''), text);
                b.type = 'button';
                b.addEventListener('click', onClick);
                return b;
            }
            function link(text, href, cls) {
                var a = el('a', 'bv-btn' + (cls ? ' ' + cls : ''), text);
                a.href = href;
                return a;
            }
            function localTime(utc) {
                var d = new Date(String(utc).replace(' ', 'T') + 'Z');
                if (isNaN(d)) { return utc; }
                var t = d.toLocaleTimeString('uk-UA', { hour: '2-digit', minute: '2-digit' });
                // Підсумковий іспит — повтор через 24 год: тоді потрібна й дата.
                return d.toDateString() === new Date().toDateString() ? t : d.toLocaleDateString('uk-UA', { day: 'numeric', month: 'long' }) + ', ' + t;
            }

            function intro(s) {
                clear();
                if (!s.age_confirmed) {
                    box.appendChild(el('p', null, 'Іспити складають гравці з акаунтом від ' + minAge + ' років: так результат і грамота збережуться.'));
                    var row = el('p', 'bv-actions');
                    if (s.logged_in) {
                        row.appendChild(btn('Мені виповнилося ' + minAge + ' років', '', function () {
                            post('confirm_age', { confirm: true }).then(function (r) {
                                if (r.ok) { load(); } else { toast('Не вдалося підтвердити'); }
                            });
                        }));
                    } else {
                        row.appendChild(link('Зареєструватись', exam.getAttribute('data-register') || 'register.php'));
                        row.appendChild(link('Увійти', exam.getAttribute('data-login') || 'login.php', 'bv-btn--ghost'));
                    }
                    box.appendChild(row);
                    return;
                }
                if (s.passed) {
                    box.appendChild(el('p', 'bv-reward', '✓ Іспит уже складено.'));
                    if (s.certificate) {
                        var rowC = el('p', 'bv-actions');
                        rowC.appendChild(link('Грамота', 'bugville-certificate.php?c=' + encodeURIComponent(s.certificate)));
                        box.appendChild(rowC);
                    }
                    box.appendChild(el('p', 'bv-muted', 'Можна скласти ще раз для тренування; нагорода дається лише за перше складання.'));
                }
                if (s.retry_at && !s.open) {
                    box.appendChild(el('p', null, 'Наступна спроба — після ' + localTime(s.retry_at) + '. Поки що можна потренуватися в місіях.'));
                    var rowR = el('p', 'bv-actions');
                    rowR.appendChild(link('До карти', 'bugville-classic.php', 'bv-btn--ghost'));
                    box.appendChild(rowR);
                    return;
                }
                var rowS = el('p', 'bv-actions');
                rowS.appendChild(btn(s.open ? 'Продовжити іспит' : 'Почати іспит', '', begin));
                box.appendChild(rowS);
            }

            function load() {
                post('exam_state', { exam: examId }).then(function (s) {
                    if (!s.ok) { clear(); box.appendChild(el('p', 'bv-msg is-bad', EXAM_ERR[s.error] || 'Іспит зараз недоступний.')); return; }
                    intro(s);
                });
            }

            function begin() {
                if (busy) { return; }
                busy = true;
                post('exam_start', { exam: examId }).then(function (r) {
                    busy = false;
                    if (!r.ok) {
                        if (r.error === 'cooldown') { load(); return; }
                        toast(EXAM_ERR[r.error] || 'Не вдалося почати іспит');
                        return;
                    }
                    token = r.token;
                    tasks = r.tasks || [];
                    idx = 0;
                    while (idx < tasks.length && tasks[idx].answered) { idx++; }
                    show();
                });
            }

            function show() {
                clear();
                if (idx >= tasks.length) { finishView(); return; }
                var t = tasks[idx];
                var form = el('form', 'bv-scene');
                form.noValidate = true;
                var h = el('h2', 'bv-result__sub', 'Завдання ' + (idx + 1) + ' з ' + tasks.length);
                h.tabIndex = -1;
                form.appendChild(h);
                form.appendChild(el('p', 'bv-scene__text', t.scene.text));
                if (t.scene.items && t.scene.items.length) {
                    var ul = el('ul', 'bv-scene__items');
                    t.scene.items.forEach(function (it) { ul.appendChild(el('li', null, it.text)); });
                    form.appendChild(ul);
                }
                var fs = el('fieldset', 'bv-options');
                fs.appendChild(el('legend', 'bv-question', t.scene.question || 'Ваша відповідь'));
                (t.scene.options || []).forEach(function (o, i) {
                    var lab = el('label', 'bv-option');
                    var inp = el('input');
                    inp.type = 'radio';
                    inp.name = 'bv-answer';
                    inp.value = o.id;
                    inp.id = 'bv-e' + idx + '-' + i;
                    lab.appendChild(inp);
                    lab.appendChild(el('span', 'bv-option__text', o.text));
                    fs.appendChild(lab);
                });
                if (t.scene.input === 'number') {
                    var num = el('input', 'bv-input');
                    num.type = 'text';
                    num.inputMode = 'numeric';
                    num.name = 'bv-number';
                    num.setAttribute('aria-label', t.scene.question || 'Число');
                    fs.appendChild(num);
                }
                form.appendChild(fs);
                var msg = el('p', 'bv-msg');
                msg.setAttribute('role', 'alert');
                var row = el('p', 'bv-actions');
                var go = el('button', 'bv-btn', idx + 1 < tasks.length ? 'Відповісти й далі' : 'Відповісти');
                go.type = 'submit';
                row.appendChild(go);
                form.appendChild(row);
                form.appendChild(msg);
                form.addEventListener('submit', function (e) {
                    e.preventDefault();
                    if (busy) { return; }
                    var answer = null;
                    var picked = form.querySelector('input[name="bv-answer"]:checked');
                    if (picked) { answer = picked.value; }
                    var n = form.querySelector('input[name="bv-number"]');
                    if (n && n.value.trim() !== '') { answer = n.value.trim().replace(',', '.'); }
                    if (answer === null) { msg.textContent = 'Спершу оберіть відповідь.'; return; }
                    busy = true;
                    go.disabled = true;
                    post('exam_answer', { token: token, n: t.n, answer: answer }).then(function (r) {
                        busy = false;
                        if (!r.ok && r.error !== 'already_answered') {
                            go.disabled = false;
                            if (r.error === 'expired' || r.error === 'already_finished') { idx = tasks.length; show(); return; }
                            msg.textContent = EXAM_ERR[r.error] || 'Не вдалося зберегти відповідь. Спробуйте ще раз.';
                            return;
                        }
                        idx++;
                        show();
                    });
                });
                box.appendChild(form);
                h.focus();
            }

            function finishView() {
                box.appendChild(el('p', null, 'Усі завдання виконано. Завершіть іспит, щоб побачити результат.'));
                var row = el('p', 'bv-actions');
                row.appendChild(btn('Завершити іспит', '', finish));
                box.appendChild(row);
            }

            function finish() {
                if (busy) { return; }
                busy = true;
                post('exam_finish', { token: token }).then(function (r) {
                    busy = false;
                    clear();
                    if (!r.ok) { box.appendChild(el('p', 'bv-msg is-bad', EXAM_ERR[r.error] || 'Не вдалося завершити іспит.')); return; }
                    var res = el('section', 'bv-result ' + (r.passed ? 'is-good' : 'is-bad'));
                    var h = el('h2', 'bv-result__title', (r.passed ? '✓ Іспит складено: ' : '✗ Поки не складено: ') + r.score + '%');
                    h.tabIndex = -1;
                    res.appendChild(h);
                    res.appendChild(el('p', null, 'Правильних відповідей: ' + r.right + ' з ' + r.total + '.'));
                    if (r.earned && r.earned.xp > 0) {
                        res.appendChild(el('p', 'bv-reward', 'Збережено: +' + r.earned.xp + ' XP, +' + r.earned.coins + ' монет'));
                    }
                    var newsE = progressNews(r.progress);
                    if (newsE) { res.appendChild(newsE); }
                    var ol = el('ol', 'bv-exam-results');
                    (r.results || []).forEach(function (t) {
                        var li = el('li', t.correct ? 'is-right' : 'is-wrong');
                        li.appendChild(el('strong', null, t.correct ? '✓ правильно' : (t.answered ? '✗ неправильно' : '✗ без відповіді')));
                        if (t.explain) { li.appendChild(el('p', null, t.explain)); }
                        ol.appendChild(li);
                    });
                    res.appendChild(el('h3', 'bv-result__sub', 'Розбір'));
                    res.appendChild(ol);
                    var row = el('p', 'bv-actions');
                    if (r.certificate) { row.appendChild(link('Грамота', 'bugville-certificate.php?c=' + encodeURIComponent(r.certificate))); }
                    row.appendChild(link('До карти', 'bugville-classic.php', 'bv-btn--ghost'));
                    res.appendChild(row);
                    if (!r.passed && r.retry_at) {
                        res.appendChild(el('p', 'bv-muted', 'Наступна спроба — після ' + localTime(r.retry_at) + '.'));
                    }
                    box.appendChild(res);
                    h.focus();
                });
            }

            load();
        })();
    }

    // ---------- Книга чарівних слів: вправа «Що означає…?» (правильний варіант знає лише сервер) ----------
    var words = document.getElementById('bv-words');
    if (words && words.getAttribute('data-account') === '1') {
        var WERR = { auth_required: 'Вправи — лише для акаунтів із підтвердженим віком.', locked: 'Це слово ще не відкрито.',
            no_quiz: 'Вправа застаріла. Почніть її ще раз.', rate_limited: 'Забагато спроб за хвилину. Зачекайте трохи.' };
        var counter = document.getElementById('bv-words-count');
        words.addEventListener('click', function (e) {
            var b = e.target.closest('.bv-wquiz-btn');
            if (!b) { return; }
            var card = b.closest('.bv-wcard');
            var word = card.getAttribute('data-word');
            var box = card.querySelector('.bv-wquiz');
            b.disabled = true;
            post('word_quiz', { word: word }).then(function (r) {
                b.disabled = false;
                while (box.firstChild) { box.removeChild(box.firstChild); }
                box.hidden = false;
                if (!r.ok) { box.appendChild(el('p', 'bv-msg is-bad', WERR[r.error] || 'Вправа зараз недоступна.')); return; }
                var form = el('form', 'bv-wquiz__form');
                form.noValidate = true;
                var fs = el('fieldset', 'bv-options');
                var lg = el('legend', 'bv-question', r.question);
                fs.appendChild(lg);
                r.options.forEach(function (o, i) {
                    var lab = el('label', 'bv-option');
                    var inp = el('input');
                    inp.type = 'radio';
                    inp.name = 'bv-w-' + word;
                    inp.value = o.id;
                    inp.id = 'bv-w-' + word + '-' + i;
                    lab.appendChild(inp);
                    lab.appendChild(el('span', 'bv-option__text', o.text));
                    fs.appendChild(lab);
                });
                form.appendChild(fs);
                var row = el('p', 'bv-actions');
                var go = el('button', 'bv-btn bv-btn--small', 'Перевірити');
                go.type = 'submit';
                row.appendChild(go);
                form.appendChild(row);
                var msg = el('p', 'bv-msg');
                msg.setAttribute('role', 'status');
                form.appendChild(msg);
                form.addEventListener('submit', function (ev) {
                    ev.preventDefault();
                    var picked = form.querySelector('input:checked');
                    if (!picked) { msg.textContent = 'Спершу оберіть відповідь.'; return; }
                    go.disabled = true;
                    post('word_check', { word: word, option: picked.value }).then(function (c) {
                        if (!c.ok) { go.disabled = false; msg.className = 'bv-msg is-bad'; msg.textContent = WERR[c.error] || 'Не вдалося перевірити.'; return; }
                        form.querySelectorAll('input').forEach(function (i) { i.disabled = true; });
                        row.hidden = true;
                        msg.className = 'bv-msg ' + (c.correct ? 'is-good' : 'is-bad');
                        msg.textContent = c.correct ? '✓ Правильно! «' + word + '» — ' + c.meaning + '. Слово вивчено.'
                            : '✗ Не зовсім. «' + word + '» означає: ' + c.meaning + '. Спробуйте вправу ще раз.';
                        replay(card, c.correct ? 'is-turn' : 'is-oops');
                        if (c.correct && !card.classList.contains('is-learned')) {
                            setTimeout(function () { confetti(card, 28); }, 300);
                            card.classList.remove('is-open');
                            card.classList.add('is-learned');
                            var stEl = card.querySelector('.bv-wcard__state');
                            if (stEl) { stEl.textContent = '✓ Вивчено'; }
                            b.textContent = 'Повторити вправу';
                            if (counter && typeof c.learned_count === 'number') {
                                var strong = counter.querySelector('strong');
                                if (strong) { strong.textContent = String(c.learned_count); }
                            }
                        }
                        var news = progressNews({ new_badges: c.new_badges || [] });
                        if (news) { box.appendChild(news); }
                    });
                });
                box.appendChild(form);
                var first = form.querySelector('input');
                if (first) { first.focus(); }
            });
        });
    }

    // ---------- Майстерня: купити / вдягнути / зняти / аватар. Баланс і вигляд рахує сервер; після дії — свіжа сторінка ----------
    var ws = document.getElementById('bv-workshop');
    if (ws && ws.getAttribute('data-account') === '1') {
        var wsMsg = document.getElementById('bvw-msg');
        var flash = null;
        try { flash = sessionStorage.getItem('bvWsMsg'); sessionStorage.removeItem('bvWsMsg'); } catch (err) { flash = null; }
        if (flash && wsMsg) { wsMsg.className = 'bv-msg is-good'; wsMsg.textContent = flash; }
        var wsLook = ws.querySelector('.bvw-me .bvw-look');
        if (flash && wsLook && /^Куплено|^Вдягнуто/.test(flash)) { setTimeout(function () { confetti(wsLook, 36); }, 250); }
        // Примірка: показати предмет на своєму герої до покупки (лише в браузері, сервер нічого не змінює)
        var tryOrig = wsLook ? { html: wsLook.innerHTML, cls: wsLook.className } : null;
        var tryBtn = null;
        function tryReset() {
            if (!tryOrig) { return; }
            wsLook.innerHTML = tryOrig.html;   // власна розмітка сторінки, збережена вище
            wsLook.className = tryOrig.cls;
            if (tryBtn) { tryBtn.setAttribute('aria-pressed', 'false'); tryBtn.textContent = 'Приміряти'; }
            tryBtn = null;
        }
        ws.addEventListener('click', function (e) {
            var t = e.target.closest('.bvw-try');
            if (!t || !wsLook) { return; }
            var was = tryBtn === t;
            tryReset();
            if (was) { if (wsMsg) { wsMsg.className = 'bv-msg'; wsMsg.textContent = 'Примірку знято.'; } return; }
            var tpl = t.closest('.bvw-item').querySelector('template.bvw-try__svg');
            if (!tpl) { return; }
            wsLook.innerHTML = '';
            wsLook.appendChild(tpl.content.cloneNode(true));
            wsLook.className = 'bvw-look is-try bvw-bg--' + (t.getAttribute('data-bg') || 'none');
            t.setAttribute('aria-pressed', 'true');
            t.textContent = 'Зняти примірку';
            tryBtn = t;
            if (wsMsg) { wsMsg.className = 'bv-msg'; wsMsg.textContent = 'Примірка: «' + t.getAttribute('data-title') + '». Так ви виглядатимете після покупки.'; }
            var r = wsLook.getBoundingClientRect();
            if (r.bottom < 60 || r.top > window.innerHeight) { wsLook.scrollIntoView({ behavior: reduced ? 'auto' : 'smooth', block: 'center' }); }
        });
        var WSERR = { not_enough: 'Не вистачає монет. Пройдіть ще місії або іспит.', owned: 'Цей предмет уже ваш.',
            not_owned: 'Спершу купіть цей предмет.', not_found: 'Такого предмета немає.', auth_required: 'Майстерня — для акаунтів із підтвердженим віком.',
            rate_limited: 'Забагато дій за хвилину. Зачекайте трохи.' };
        ws.addEventListener('click', function (e) {
            var b = e.target.closest('button[data-action]');
            if (!b || b.disabled) { return; }
            var action = b.getAttribute('data-action');
            var data = action === 'ws_avatar' ? { avatar: b.getAttribute('data-item') }
                : { item: b.getAttribute('data-item') || '', kind: b.getAttribute('data-kind') || '' };
            b.disabled = true;
            post(action, data).then(function (r) {
                if (!r.ok) {
                    b.disabled = false;
                    if (wsMsg) { wsMsg.className = 'bv-msg is-bad'; wsMsg.textContent = WSERR[r.error] || 'Не вдалося. Спробуйте ще раз.'; }
                    return;
                }
                var t = action === 'ws_buy' ? 'Куплено: «' + r.item.title + '». Тепер його можна вдягнути.'
                    : (action === 'ws_avatar' ? 'Аватар змінено.' : (data.item ? 'Вдягнуто.' : 'Знято.'));
                try { sessionStorage.setItem('bvWsMsg', t); } catch (err) { /* без сховища — просто оновимо */ }
                location.reload();
            });
        });
    }

    // ---------- Місія ----------
    var game = document.getElementById('bv-game');
    if (!game) { return; }
    var box = document.getElementById('bv-scene');
    var mission = parseInt(game.getAttribute('data-mission'), 10);
    var isDaily = game.getAttribute('data-daily') === '1';   // «Поломка дня»: місію обирає сервер
    var nextUrl = game.getAttribute('data-next') || '';
    var loginUrl = game.getAttribute('data-login') || 'login.php';
    var registerUrl = game.getAttribute('data-register') || 'register.php';
    var minAge = game.getAttribute('data-min-age') || '16';
    var word = null;
    try { word = JSON.parse(game.getAttribute('data-word') || 'null'); } catch (e) { word = null; }

    var who = { guest: true, logged_in: false, age_confirmed: false };
    var token = '';
    var scene = null;
    var hintUsed = false;
    var busy = false;

    var ERR = {
        rate_limited: 'Забагато спроб за хвилину. Зачекайте трохи й спробуйте знову.',
        expired: 'Час на цю спробу минув. Почнімо нову.',
        not_found: 'Місія зараз недоступна.',
        locked: 'Ця місія ще закрита. Спершу пройдіть попередні.',
        no_variant: 'Місія зараз недоступна.',
        unavailable: 'Гра тимчасово недоступна.',
        csrf: 'Сторінка застаріла. Оновіть її.',
        cross_site: 'Сторінка застаріла. Оновіть її.',
        already_checked: 'Відповідь уже перевірено.',
        bad_answer: 'Оберіть відповідь.'
    };

    function api(action, data) {
        var body = Object.assign({ action: action, lang: 'uk' }, data || {});
        return fetch('bv-api.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF },
            body: JSON.stringify(body)
        }).then(function (r) {
            return r.json().catch(function () { return { ok: false, error: 'unavailable' }; });
        }, function () { return { ok: false, error: 'network' }; });
    }

    function setWho(r) {
        if (!r || r.ok === false) { return; }
        who = { guest: !!r.guest, logged_in: !!r.logged_in, age_confirmed: !!r.age_confirmed };
        if (r.credited && r.credited.credited > 0) {
            toast('Зараховано спроб із гостьового сеансу: ' + r.credited.credited);
        }
    }

    function clear() {
        while (box.firstChild) { box.removeChild(box.firstChild); }
    }

    function errorView(code) {
        clear();
        box.setAttribute('aria-busy', 'false');
        box.appendChild(el('p', 'bv-msg is-bad', ERR[code] || 'Щось пішло не так. Спробуйте ще раз.'));
        var row = el('p', 'bv-actions');
        var again = el('button', 'bv-btn', 'Спробувати ще раз');
        again.type = 'button';
        again.addEventListener('click', start);
        row.appendChild(again);
        var map = el('a', 'bv-btn bv-btn--ghost', 'До карти');
        map.href = 'bugville-classic.php';
        row.appendChild(map);
        box.appendChild(row);
    }

    // Акаунт без підтвердженого віку: одноразове «мені виповнилося N років» (інакше грає як гість).
    function ageBox() {
        if (!who.logged_in || who.age_confirmed || document.getElementById('bv-age')) { return; }
        var card = el('section', 'bv-card bv-age');
        card.id = 'bv-age';
        card.appendChild(el('p', null, 'Щоб зберігати XP, зірки й монети, підтвердьте вік. Поки що ви граєте як гість.'));
        var btn = el('button', 'bv-btn', 'Мені виповнилося ' + minAge + ' років');
        btn.type = 'button';
        btn.addEventListener('click', function () {
            btn.disabled = true;
            api('confirm_age', { confirm: true }).then(function (r) {
                if (r.ok) {
                    setWho(r);
                    card.parentNode.removeChild(card);
                    toast('Готово: тепер прогрес зберігається');
                } else {
                    btn.disabled = false;
                    toast(ERR[r.error] || 'Не вдалося підтвердити');
                }
            });
        });
        card.appendChild(btn);
        game.insertBefore(card, box);
    }

    function render(sc) {
        clear();
        box.setAttribute('aria-busy', 'false');
        var form = el('form', 'bv-scene');
        form.noValidate = true;
        form.appendChild(el('p', 'bv-scene__text', sc.text));
        if (sc.items && sc.items.length) {
            var ul = el('ul', 'bv-scene__items');
            sc.items.forEach(function (it) { ul.appendChild(el('li', null, it.text)); });
            form.appendChild(ul);
        }
        var fs = el('fieldset', 'bv-options');
        fs.appendChild(el('legend', 'bv-question', sc.question || 'Ваша відповідь'));
        if (sc.options && sc.options.length) {
            sc.options.forEach(function (o, i) {
                var lab = el('label', 'bv-option');
                lab.setAttribute('data-id', o.id);
                var inp = el('input');
                inp.type = 'radio';
                inp.name = 'bv-answer';
                inp.value = o.id;
                inp.id = 'bv-o' + i;
                lab.appendChild(inp);
                lab.appendChild(el('span', 'bv-option__text', o.text));
                lab.appendChild(el('span', 'bv-option__mark'));
                fs.appendChild(lab);
            });
        } else if (sc.input === 'number') {
            var inpN = el('input', 'bv-input');
            inpN.type = 'text';
            inpN.inputMode = 'numeric';
            inpN.name = 'bv-number';
            inpN.autocomplete = 'off';
            inpN.setAttribute('aria-label', sc.question || 'Число');
            fs.appendChild(inpN);
        }
        form.appendChild(fs);
        var hintP = el('p', 'bv-hint');
        hintP.hidden = true;
        hintP.id = 'bv-hint-text';
        form.appendChild(hintP);
        var row = el('p', 'bv-actions');
        var check = el('button', 'bv-btn', 'Перевірити');
        check.type = 'submit';
        row.appendChild(check);
        var hint = el('button', 'bv-btn bv-btn--ghost', 'Підказка');
        hint.type = 'button';
        hint.addEventListener('click', function () {
            if (busy || hintUsed) { return; }
            busy = true;
            api('hint', { token: token }).then(function (r) {
                busy = false;
                if (!r.ok) { toast(ERR[r.error] || 'Підказка недоступна'); return; }
                hintUsed = true;
                hint.disabled = true;
                hintP.textContent = 'Підказка: ' + r.hint + ' (з підказкою — до 2 зірок)';
                hintP.hidden = false;
            });
        });
        row.appendChild(hint);
        form.appendChild(row);
        var formMsg = el('p', 'bv-msg');
        formMsg.setAttribute('role', 'alert');
        form.appendChild(formMsg);
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            if (busy) { return; }
            var answer = null;
            var picked = form.querySelector('input[name="bv-answer"]:checked');
            if (picked) { answer = picked.value; }
            var num = form.querySelector('input[name="bv-number"]');
            if (num && num.value.trim() !== '') { answer = num.value.trim().replace(',', '.'); }
            if (answer === null) { formMsg.textContent = 'Спершу оберіть відповідь.'; return; }
            formMsg.textContent = '';
            busy = true;
            check.disabled = true;
            api('check', { token: token, answer: answer }).then(function (r) {
                busy = false;
                if (!r.ok) {
                    check.disabled = false;
                    if (r.error === 'expired') { errorView('expired'); return; }
                    formMsg.textContent = ERR[r.error] || 'Не вдалося перевірити. Спробуйте ще раз.';
                    return;
                }
                setWho(r);
                result(form, r, answer);
            });
        });
        box.appendChild(form);
    }

    function starsLine(n) {
        var s = el('p', 'bv-stars bv-stars--big');
        s.setAttribute('aria-label', 'Зірок: ' + n + ' з 3');
        for (var i = 0; i < 3; i++) {
            var st = el('span', 'bv-star' + (i < n ? ' is-on' : ''), i < n ? '★' : '☆');
            st.setAttribute('aria-hidden', 'true');
            s.appendChild(st);
        }
        return s;
    }

    function result(form, r, answer) {
        // Позначки на варіантах: значок + підпис, не лише колір.
        form.querySelectorAll('input').forEach(function (i) { i.disabled = true; });
        form.querySelectorAll('.bv-actions').forEach(function (n) { n.parentNode.removeChild(n); });
        var correct = r.correct_ids || [];
        form.querySelectorAll('.bv-option').forEach(function (lab) {
            var id = lab.getAttribute('data-id');
            var mark = lab.querySelector('.bv-option__mark');
            if (correct.indexOf(id) !== -1) {
                lab.classList.add('is-right');
                mark.textContent = '✓ поломка тут';
            } else if (id === answer) {
                lab.classList.add('is-wrong');
                mark.textContent = '✗ ваш вибір';
            }
        });

        var res = el('section', 'bv-result ' + (r.correct ? 'is-good' : 'is-bad'));
        res.setAttribute('aria-labelledby', 'bv-res-h');
        var h = el('h2', 'bv-result__title', r.correct ? '✓ Вірно! Поломку знайдено' : '✗ Не та відповідь');
        h.id = 'bv-res-h';
        h.tabIndex = -1;
        res.appendChild(h);
        if (r.correct) { res.appendChild(starsLine(r.stars || 0)); }
        if (r.explain) {
            res.appendChild(el('h3', 'bv-result__sub', 'Розбір'));
            res.appendChild(el('p', null, r.explain));
        }
        if (r.correct && word && word.word) {
            var wc = el('div', 'bv-word');
            wc.appendChild(el('p', 'bv-word__label', 'Чарівне слово'));
            var w = el('p', 'bv-word__word', word.word);
            w.setAttribute('lang', 'en');
            wc.appendChild(w);
            wc.appendChild(el('p', 'bv-word__say', '[' + word.say + '] — ' + word.meaning));
            res.appendChild(wc);
        }
        reward(res, r);
        var newsM = progressNews(r.progress);
        if (newsM) { res.appendChild(newsM); }

        var row = el('p', 'bv-actions');
        var again = el('button', 'bv-btn' + (r.correct && nextUrl ? ' bv-btn--ghost' : ''), r.correct ? 'Ще раз (новий варіант)' : 'Спробувати ще (новий варіант)');
        again.type = 'button';
        again.addEventListener('click', start);
        row.appendChild(again);
        if (r.correct && nextUrl) {
            var nx = el('a', 'bv-btn', 'Наступна місія');
            nx.href = nextUrl;
            row.insertBefore(nx, again);
        }
        var map = el('a', 'bv-btn bv-btn--ghost', 'До карти');
        map.href = 'bugville-classic.php';
        row.appendChild(map);
        res.appendChild(row);
        box.appendChild(res);
        h.focus({ preventScroll: false });
    }

    function reward(res, r) {
        if (r.repeat) { return; }
        if (r.daily) { dailyReward(res, r); return; }
        if (r.saved && r.earned) {
            var e = r.earned;
            if (e.xp > 0) {
                res.appendChild(el('p', 'bv-reward', 'Збережено: +' + e.xp + ' XP' + (e.coins > 0 ? ', +' + e.coins + ' монет' : '')));
            } else if (r.correct) {
                res.appendChild(el('p', 'bv-muted', 'Найкращий результат цієї місії вже збережено. Нагорода — лише за покращення.'));
            }
            return;
        }
        if (r.credit_limit) {
            res.appendChild(el('p', 'bv-muted', 'На сьогодні ліміт зарахувань вичерпано, цю спробу не збережено.'));
            return;
        }
        var we = r.would_earn;
        if (!r.correct || !we || we.xp <= 0) { return; }
        var hidden = false;
        try { hidden = sessionStorage.getItem('bvSaveHidden') === '1'; } catch (err) { hidden = false; }
        if (who.logged_in) {
            // Числа — окремими елементами: речення для перекладу (bugville-i18n.js) не залежать від балів.
            res.appendChild(earned('bv-muted', 'За цю місію:', we.xp, null, 'Не збережено: підтвердьте вік угорі сторінки.'));
            return;
        }
        if (hidden) {
            res.appendChild(earned('bv-muted', 'У цьому сеансі:', we.xp, null, null));
            return;
        }
        var save = el('aside', 'bv-save');
        save.appendChild(earned(null, 'У цьому сеансі:', we.xp, we.stars, 'Щоб зберегти, увійдіть або зареєструйтесь (від ' + minAge + ' років).'));
        var row = el('p', 'bv-actions');
        var reg = el('a', 'bv-btn bv-btn--small', 'Зареєструватись');
        reg.href = registerUrl;
        var lin = el('a', 'bv-btn bv-btn--small bv-btn--ghost', 'Увійти');
        lin.href = loginUrl;
        row.appendChild(reg);
        row.appendChild(lin);
        save.appendChild(row);
        var x = el('button', 'bv-save__close', '×');
        x.type = 'button';
        x.setAttribute('aria-label', 'Закрити пропозицію');
        x.addEventListener('click', function () {
            try { sessionStorage.setItem('bvSaveHidden', '1'); } catch (err) { /* без сховища — лише ховаємо */ }
            save.parentNode.removeChild(save);
        });
        save.appendChild(x);
        res.appendChild(save);
    }

    /** «Поломка дня»: нагорода раз на день; гостю — мʼяка пропозиція рахувати дні (без тиску, можна закрити). */
    function dailyReward(res, r) {
        if (r.saved && r.earned) {
            res.appendChild(el('p', r.earned.xp > 0 ? 'bv-reward' : 'bv-muted', r.earned.xp > 0
                ? 'Збережено: +' + r.earned.xp + ' XP' + (r.earned.coins > 0 ? ', +' + r.earned.coins + ' монети' : '') + '. День зараховано в серію.'
                : 'Нагороду за сьогоднішню поломку вже отримано. Грати ще можна скільки завгодно.'));
            return;
        }
        if (who.logged_in) {
            res.appendChild(el('p', 'bv-muted', 'Щоб рахувати дні підряд, підтвердьте вік угорі сторінки (від ' + minAge + ' років).'));
            return;
        }
        var hidden = false;
        try { hidden = sessionStorage.getItem('bvSaveHidden') === '1'; } catch (err) { hidden = false; }
        if (hidden) { return; }
        var save = el('aside', 'bv-save');
        save.appendChild(el('p', null, 'Зареєструйтесь, щоб рахувати дні підряд і зберігати XP (від ' + minAge + ' років). А можна просто грати далі.'));
        var row = el('p', 'bv-actions');
        var reg = el('a', 'bv-btn bv-btn--small', 'Зареєструватись');
        reg.href = registerUrl;
        var lin = el('a', 'bv-btn bv-btn--small bv-btn--ghost', 'Увійти');
        lin.href = loginUrl;
        row.appendChild(reg);
        row.appendChild(lin);
        save.appendChild(row);
        var x = el('button', 'bv-save__close', '×');
        x.type = 'button';
        x.setAttribute('aria-label', 'Закрити пропозицію');
        x.addEventListener('click', function () {
            try { sessionStorage.setItem('bvSaveHidden', '1'); } catch (err) { /* без сховища — лише ховаємо */ }
            save.parentNode.removeChild(save);
        });
        save.appendChild(x);
        res.appendChild(save);
    }

    function start() {
        if (busy) { return; }
        busy = true;
        hintUsed = false;
        clear();
        box.setAttribute('aria-busy', 'true');
        box.appendChild(el('p', 'bv-loading', 'Готуємо новий варіант…'));
        api('start', isDaily ? { daily: true } : { mission: mission }).then(function (r) {
            busy = false;
            if (!r.ok) { errorView(r.error); return; }
            setWho(r);
            ageBox();
            token = r.token;
            scene = r.scene;
            var sceneFn = scene && window.BVScene ? { input_machine: 'machine', form_scene: 'form', table_scene: 'table', report_scene: 'report', board_scene: 'board', kiosk_scene: 'kiosk', spec_scene: 'spec', run_scene: 'run', state_scene: 'state', api_scene: 'api' }[scene.type] : null;
            if (sceneFn) {
                game.classList.add('bv-game--scene');
                window.BVScene[sceneFn]({ host: box, scene: scene, token: token, api: api, word: word, nextUrl: nextUrl,
                    onRestart: start, daily: r.daily || null,
                    reward: function (n, res) {
                        reward(n, res);
                        var news = progressNews(res.progress && res.daily ? Object.assign({ daily: true }, res.progress) : res.progress);
                        if (news) { n.appendChild(news); }
                    },
                    setWho: setWho, toast: toast, err: errorView });
                return;
            }
            game.classList.remove('bv-game--scene');
            render(scene);
        });
    }

    api('state').then(function (r) {
        if (!r.ok) { errorView(r.error); return; }
        setWho(r);
        ageBox();
        start();
    });
})();
