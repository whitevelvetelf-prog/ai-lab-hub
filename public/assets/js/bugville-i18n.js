/*
 * Багвіль — переклад того, що гра малює в браузері (app/bugville/bv-i18n.php — серверна частина).
 *
 * Сторінку сервер віддає вже перекладеною. Тут:
 *  - MutationObserver: нові тексти й атрибути (aria-label, title, placeholder, alt) з кирилицею, коли мова ≠ uk,
 *    перекладаються за словником зі сторінки (#bv-i18n: рядки bugville.js), а невідомі — пакетом через
 *    bv-api.php (action 'tr', той самий кеш bv_translations). Речення з виділеннями (<b>, <em>, <a>) —
 *    цілим HTML-фрагментом, як і на сервері; теги в перекладі сервер бере з оригіналу.
 *  - window.alhLangInPlace(lang) для перемикача мови (assets/js/lang-switch.js): на сторінці місії, «Поломки дня»
 *    й іспиту тексти змінюються НА МІСЦІ, без перезавантаження — сцена, знахідки, бали лишаються як були.
 *    Назад на українську — із запамʼятованих оригіналів і зворотного словника сервера.
 * Не перекладаються: <script>, <style>, поля вводу, [translate="no"], [lang="en"] (чарівні англійські слова),
 * псевдоніми гравців.
 */
(function () {
    'use strict';
    var CYR = /[А-ЩЬЮЯҐЄІЇа-щьюяґєії]/;
    var ATTRS = ['aria-label', 'title', 'placeholder', 'alt'];
    var INLINE = { B: 1, STRONG: 1, EM: 1, I: 1, SPAN: 1, A: 1, BR: 1, CODE: 1, MARK: 1, U: 1, S: 1, SUB: 1, SUP: 1, KBD: 1, Q: 1, ABBR: 1 };
    var has = function (o, k) { return Object.prototype.hasOwnProperty.call(o, k); };
    var cfg = { lang: 'uk', src: 'uk', map: {}, rev: {} };
    try {
        var node = document.getElementById('bv-i18n');
        if (node) {
            cfg = JSON.parse(node.textContent || '{}');
        }
    } catch (e) { /* без словника — сторінка лишається як є */ }
    var lang = cfg.lang || 'uk';
    var src = cfg.src || 'uk';
    var map = cfg.map || {};      // uk → поточна мова
    var rev = {};                 // переклад → uk (HTML-ключі — у формі, як їх серіалізує браузер)
    var origText = new WeakMap(); // текстовий вузол → оригінал (uk)
    var origAttr = new WeakMap(); // елемент → { атрибут: оригінал }
    var origHtml = new WeakMap(); // елемент-речення → оригінальний innerHTML
    var queue = {};
    var timer = null;
    var inflight = 0;
    var waiters = [];
    var tpl = document.createElement('template');

    function norm(html) {
        tpl.innerHTML = html;
        return tpl.innerHTML.trim();
    }

    function addRev(tr, uk) {
        rev[/</.test(tr) ? norm(tr) : tr] = uk;
    }

    Object.keys(cfg.rev || {}).forEach(function (k) { addRev(k, cfg.rev[k]); });

    function csrf() {
        var m = document.querySelector('meta[name="csrf-token"]');
        return m ? m.getAttribute('content') : '';
    }

    function skipped(el) {
        if (!el || el.nodeType !== 1) {
            return true;
        }
        return !!el.closest('script,style,textarea,noscript,[translate="no"],:not(html)[lang="en"],.notranslate,[contenteditable="true"]');
    }

    function core(s) {
        return String(s).trim();
    }

    /* ---- Речення з виділеннями (як bv_tr_inline_tag() на сервері) ---- */
    function inlineTag(el) {
        if (!INLINE[el.tagName]) {
            return false;
        }
        for (var i = 0; i < el.attributes.length; i++) {
            if (CYR.test(el.attributes[i].value)) {
                return false;
            }
        }
        return el.tagName !== 'SPAN' || el.getAttribute('translate') === 'no' || el.getAttribute('lang') === 'en';
    }

    function deepInline(el) {
        for (var c = el.firstElementChild; c; c = c.nextElementSibling) {
            if (!INLINE[c.tagName] || !deepInline(c)) {
                return false;
            }
        }
        return true;
    }

    function rich(el) {
        var any = false;
        var top = '';
        for (var c = el.firstChild; c; c = c.nextSibling) {
            if (c.nodeType === 3) {
                top += c.nodeValue;
            } else if (c.nodeType === 1) {
                if (!inlineTag(c) || !deepInline(c)) {
                    return false;
                }
                any = true;
            }
        }
        return any && CYR.test(top);
    }

    function safeHtml(html) {
        tpl.innerHTML = html;
        var all = tpl.content.querySelectorAll('*');
        for (var i = 0; i < all.length; i++) {
            if (!INLINE[all[i].tagName]) {
                return false;
            }
            for (var j = 0; j < all[i].attributes.length; j++) {
                var a = all[i].attributes[j];
                if (/^on/i.test(a.name) || /^\s*javascript:/i.test(a.value)) {
                    return false;
                }
            }
        }
        return true;
    }

    function richEl(el) {
        var c = el.innerHTML.trim();
        if (has(rev, c)) {
            return;
        }
        if (has(map, c)) {
            if (map[c] !== c && safeHtml(map[c])) {
                if (!origHtml.has(el)) {
                    origHtml.set(el, el.innerHTML);
                }
                el.innerHTML = map[c];
            }
        } else {
            want(c);
        }
    }

    /* ---- Окремі тексти й атрибути ---- */
    function setText(n, uk, tr) {
        if (tr === uk) {
            return;
        }
        if (!origText.has(n)) {
            origText.set(n, n.nodeValue);
        }
        n.nodeValue = n.nodeValue.replace(uk, tr);
    }

    function textNode(n) {
        if (lang === src || !n.parentNode || skipped(n.parentNode)) {
            return;
        }
        var c = core(n.nodeValue);
        if (!c || !CYR.test(c) || has(rev, c)) {
            return;
        }
        if (has(map, c)) {
            setText(n, c, map[c]);
        } else {
            want(c);
        }
    }

    function attrs(el) {
        if (lang === src || skipped(el)) {
            return;
        }
        for (var i = 0; i < ATTRS.length; i++) {
            var v = el.getAttribute(ATTRS[i]);
            if (v === null) {
                continue;
            }
            var c = core(v);
            if (!c || !CYR.test(c) || has(rev, c)) {
                continue;
            }
            if (has(map, c)) {
                if (map[c] === c) {
                    continue;
                }
                var o = origAttr.get(el) || {};
                if (!(ATTRS[i] in o)) {
                    o[ATTRS[i]] = v;
                    origAttr.set(el, o);
                }
                el.setAttribute(ATTRS[i], map[c]);
            } else {
                want(c);
            }
        }
    }

    function walk(n) {
        if (!n || lang === src) {
            return;
        }
        if (n.nodeType === 3) {
            textNode(n);
            return;
        }
        if (n.nodeType !== 1 && n.nodeType !== 11) {
            return;
        }
        if (n.nodeType === 1) {
            if (skipped(n)) {
                return;
            }
            attrs(n);
            if (rich(n)) {
                richEl(n);
                return;
            }
        }
        for (var c = n.firstChild; c; c = c.nextSibling) {
            walk(c);
        }
    }

    /* ---- Невідомі рядки — пакетом із сервера ---- */
    function want(c) {
        if (c.length > 2000) {
            return;
        }
        queue[c] = true;
        if (!timer) {
            timer = setTimeout(flush, 30);
        }
    }

    function settle() {
        if (inflight === 0 && !timer && Object.keys(queue).length === 0) {
            var w = waiters;
            waiters = [];
            w.forEach(function (f) { f(); });
        }
    }

    function flush() {
        timer = null;
        var texts = Object.keys(queue).slice(0, 50);
        texts.forEach(function (t) { delete queue[t]; });
        if (!texts.length) {
            settle();
            return;
        }
        if (Object.keys(queue).length) {
            timer = setTimeout(flush, 30);
        }
        inflight++;
        fetch('/bv-api.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf() },
            body: JSON.stringify({ action: 'tr', texts: texts })
        }).then(function (r) { return r.ok ? r.json() : null; }).then(function (d) {
            var got = (d && d.ok && d.map) || {};
            Object.keys(got).forEach(function (k) {
                if (typeof got[k] === 'string' && got[k] !== '') {
                    map[k] = got[k];
                    addRev(got[k], k);
                }
            });
            // Без перекладу (бюджет / мережа) — лишаємо українською й більше не питаємо.
            texts.forEach(function (t) { if (!has(map, t)) { map[t] = t; } });
            walk(document.body);
            titleText();
        }).catch(function () {
            texts.forEach(function (t) { map[t] = t; });
        }).then(function () {
            inflight--;
            settle();
        });
    }

    /* ---- Заголовок вкладки ---- */
    function titleNode() {
        var t = document.querySelector('head > title');
        return t && t.firstChild && t.firstChild.nodeType === 3 ? t.firstChild : null;
    }

    function titleText() {
        var tn = titleNode();
        if (tn && lang !== src) {
            var c = core(tn.nodeValue);
            if (!c || !CYR.test(c) || has(rev, c)) {
                return;
            }
            if (has(map, c)) {
                setText(tn, c, map[c]);
            } else {
                want(c);
            }
        }
    }

    /* ---- Назад на мову оригіналу ---- */
    function restoreNode(n) {
        if (n.nodeType === 3) {
            if (origText.has(n)) {
                n.nodeValue = origText.get(n);
                origText.delete(n);
            } else {
                var c = core(n.nodeValue);
                if (c && has(rev, c)) {
                    n.nodeValue = n.nodeValue.replace(c, rev[c]);
                }
            }
            return;
        }
        if (n.nodeType !== 1 || (n !== document.body && skipped(n))) {
            return;
        }
        var o = origAttr.get(n);
        for (var i = 0; i < ATTRS.length; i++) {
            if (o && ATTRS[i] in o) {
                n.setAttribute(ATTRS[i], o[ATTRS[i]]);
            } else {
                var v = n.getAttribute(ATTRS[i]);
                if (v !== null && has(rev, core(v))) {
                    n.setAttribute(ATTRS[i], rev[core(v)]);
                }
            }
        }
        origAttr.delete(n);
        if (origHtml.has(n)) {
            n.innerHTML = origHtml.get(n);
            origHtml.delete(n);
            return;
        }
        var h = n.innerHTML.trim();
        if (/</.test(h) && has(rev, h)) {
            n.innerHTML = rev[h];
            return;
        }
        for (var c2 = n.firstChild; c2; c2 = c2.nextSibling) {
            restoreNode(c2);
        }
    }

    function start() {
        if (!document.body) {
            return;
        }
        walk(document.body);
        titleText();
        new MutationObserver(function (list) {
            if (lang === src) {
                return;
            }
            list.forEach(function (m) {
                if (m.type === 'characterData') {
                    var p = m.target.parentNode;
                    if (p && p.nodeType === 1 && !skipped(p) && rich(p)) {
                        richEl(p);
                    } else {
                        textNode(m.target);
                    }
                } else if (m.type === 'attributes') {
                    attrs(m.target);
                } else {
                    // Нові вузли всередині речення — перекладаємо речення цілим.
                    if (m.target.nodeType === 1 && m.target !== document.body && !skipped(m.target) && rich(m.target)) {
                        richEl(m.target);
                        return;
                    }
                    for (var i = 0; i < m.addedNodes.length; i++) {
                        walk(m.addedNodes[i]);
                    }
                }
            });
        }).observe(document.body, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ATTRS });
    }

    /*
     * Перемикання мови на місці — лише там, де перезавантаження зіпсувало б гру: сторінка місії, «Поломка дня»,
     * іспит (зі сценою чи питаннями, які вже на екрані). Інші сторінки гри перезавантажуються (тексти з сервера).
     */
    window.alhLangInPlace = function (next) {
        if (!document.querySelector('#bv-game, #bv-exam, #bv-words, [data-bv-live]')) {
            return false;
        }
        return new Promise(function (resolve) {
            if (next === src) {
                lang = src;
                var tn = titleNode();
                if (tn) {
                    restoreNode(tn);
                }
                restoreNode(document.body);
                document.documentElement.setAttribute('lang', next);
                resolve(true);
                return;
            }
            if (lang !== src && lang !== next) {
                resolve(false);   // інша мова перекладу — простіше з сервера
                return;
            }
            lang = next;
            document.documentElement.setAttribute('lang', next);
            waiters.push(function () { resolve(true); });
            walk(document.body);
            titleText();
            settle();
        });
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
