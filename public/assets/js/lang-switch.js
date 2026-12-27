/*
 * AI LAB HUB — перемикач мови (розмітка: app/lang-switch.php).
 *
 * Кнопка «🌐 UA» (<summary>) відкриває список увімкнених мов. Кожна мова — посилання на ТУ САМУ адресу з ?lang=xx
 * (інші параметри зберігаються); сервер запам'ятовує вибір і показує сторінку цією мовою, без перенаправлень.
 * Сторінка може змінити тексти на місці без перезавантаження — window.alhLangInPlace(lang) → Promise<boolean>
 * (сторінка місії Багвіля): тоді вибір зберігається запитом тієї ж адреси з ?lang=xx (заголовок X-Alh-Lang-Only).
 * Після завантаження ?lang= прибирається з адресного рядка: мова тримається через кукі alh_lang, не через адресу.
 *
 * Клавіатура: Enter/Пробіл/↓ на кнопці — відкрити (фокус на пошук або поточну мову); ↑/↓, Home/End — по мовах;
 * Enter — вибрати; Esc — закрити й повернути фокус на кнопку; Tab — звичайний порядок. Пошук — за рідною й
 * англійською назвою та кодом. Клік поза списком закриває його.
 */
(function () {
    'use strict';
    if (window.alhLangSwitchReady) {
        return;
    }
    window.alhLangSwitchReady = true;
    var busy = false;

    // Обрана мова — кукі alh_lang (ставить сервер, app/translations.php; не HttpOnly).
    function cookieLang() {
        var m = document.cookie.match(/(?:^|;\s*)alh_lang=([a-zA-Z-]{2,10})/);
        return m ? m[1] : '';
    }

    // ?lang= в адресі вже оброблено сервером (вибір у кукі, сесії й профілі) — прибираємо його з адресного рядка.
    // Інакше «Назад», оновлення сторінки, закладка чи «увійти й повернутися» знову ставили б ту, стару мову.
    // Для пошуковиків адреси з ?lang= лишаються (hreflang/canonical) — їм скрипт не потрібен.
    try {
        var here = new URL(window.location.href);
        if (here.searchParams.has('lang')) {
            here.searchParams.delete('lang');
            history.replaceState(history.state, '', here.pathname + (here.searchParams.toString() ? '?' + here.searchParams.toString() : '') + here.hash);
        }
    } catch (err) { /* старий браузер — адреса без змін */ }

    // Усі фонові запити сторінки до свого ж сайту несуть поточну мову (заголовок X-Alh-Lang): сервер відповідає нею,
    // навіть якщо кукі заблоковані. Вибір мови цей заголовок не змінює (лише перемикач).
    if (window.fetch && !window.fetch.alhLang) {
        var origFetch = window.fetch;
        var wrapped = function (input, init) {
            try {
                var lang = cookieLang() || document.documentElement.getAttribute('lang') || '';
                var url = typeof input === 'string' ? input : (input instanceof URL ? input.href : null);
                if (lang && url !== null && new URL(url, window.location.href).origin === window.location.origin) {
                    init = init ? Object.assign({}, init) : {};
                    var h = new Headers(init.headers || {});
                    if (!h.has('X-Alh-Lang')) {
                        h.set('X-Alh-Lang', lang);
                    }
                    init.headers = h;
                }
            } catch (err) { /* без заголовка — сервер візьме мову з кукі */ }
            return origFetch.call(window, input, init);
        };
        wrapped.alhLang = true;
        window.fetch = wrapped;
    }

    // Повернення кнопкою «Назад» зі збереженої копії сторінки (bfcache): перемикач знову активний, а якщо мову тим часом
    // змінено на іншій сторінці — копію показано старою мовою, тож беремо сторінку заново.
    window.addEventListener('pageshow', function (e) {
        busy = false;
        var box = document.querySelector('[data-lang-switch]');
        var want = cookieLang();
        if (e.persisted && box && want && box.getAttribute('data-current') !== want) {
            window.location.reload();
        }
    });

    function visibleOpts(dd) {
        var all = dd.querySelectorAll('.site-lang__opt');
        var out = [];
        for (var i = 0; i < all.length; i++) {
            if (!all[i].parentNode.hidden) {
                out.push(all[i]);
            }
        }
        return out;
    }

    function setExpanded(dd) {
        var s = dd.querySelector('summary');
        if (s) {
            s.setAttribute('aria-expanded', dd.open ? 'true' : 'false');
        }
    }

    function closeMenus(except, refocus) {
        var open = document.querySelectorAll('details.site-lang__dd[open]');
        for (var i = 0; i < open.length; i++) {
            if (open[i] !== except) {
                open[i].removeAttribute('open');
                setExpanded(open[i]);
                if (refocus) {
                    open[i].querySelector('summary').focus();
                }
            }
        }
    }

    function focusFirst(dd) {
        var inp = dd.querySelector('[data-lang-filter]');
        if (inp && window.matchMedia('(pointer: fine)').matches) {
            inp.focus();
            return;
        }
        var cur = dd.querySelector('.site-lang__opt.is-active') || visibleOpts(dd)[0];
        if (cur) {
            cur.focus();
        }
    }

    // Початковий стан aria-expanded (у розмітці — лише aria-haspopup).
    function initAria() {
        var dds = document.querySelectorAll('details.site-lang__dd');
        for (var i = 0; i < dds.length; i++) {
            setExpanded(dds[i]);
        }
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAria);
    } else {
        initAria();
    }

    function filter(inp) {
        var q = inp.value.trim().toLowerCase();
        var panel = inp.closest('.site-lang__panel');
        var items = panel.querySelectorAll('li[data-q]');
        var shown = 0;
        for (var i = 0; i < items.length; i++) {
            var hide = q !== '' && items[i].getAttribute('data-q').indexOf(q) === -1;
            items[i].hidden = hide;
            if (!hide) {
                shown++;
            }
        }
        var empty = panel.querySelector('.site-lang__empty');
        if (empty) {
            empty.hidden = shown > 0;
        }
    }

    document.addEventListener('toggle', function (e) {
        var d = e.target;
        if (!d || !d.classList || !d.classList.contains('site-lang__dd')) {
            return;
        }
        setExpanded(d);
        if (d.open) {
            closeMenus(d, false);
            // Відкрите мобільне меню сайту закриваємо — щоб панелі не перекривали одна одну.
            var nav = document.querySelector('.site-nav.is-open');
            var navBtn = document.querySelector('.site-nav__toggle[aria-expanded="true"]');
            if (nav && navBtn && !nav.contains(d)) {
                navBtn.click();
            }
            focusFirst(d);
        } else {
            var inp = d.querySelector('[data-lang-filter]');
            if (inp && inp.value !== '') {
                inp.value = '';
                filter(inp);
            }
        }
    }, true);

    document.addEventListener('input', function (e) {
        if (e.target && e.target.matches && e.target.matches('[data-lang-filter]')) {
            filter(e.target);
        }
    });

    document.addEventListener('click', function (e) {
        closeMenus(e.target && e.target.closest ? e.target.closest('details.site-lang__dd') : null, false);
    });

    document.addEventListener('keydown', function (e) {
        var t = e.target;
        var dd = t && t.closest ? t.closest('details.site-lang__dd') : null;
        if (e.key === 'Escape') {
            if (document.querySelector('details.site-lang__dd[open]')) {
                e.preventDefault();
                closeMenus(null, !!dd);
            }
            return;
        }
        if (!dd) {
            return;
        }
        var onSummary = t.tagName === 'SUMMARY';
        if (onSummary) {
            if (!dd.open && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) {
                e.preventDefault();
                dd.open = true; // toggle-подія поставить фокус
            } else if (dd.open && e.key === 'ArrowDown') {
                e.preventDefault();
                focusFirst(dd);
            }
            return;
        }
        if (!dd.open || ['ArrowDown', 'ArrowUp', 'Home', 'End', 'Enter'].indexOf(e.key) === -1) {
            return;
        }
        var opts = visibleOpts(dd);
        if (!opts.length) {
            return;
        }
        var idx = opts.indexOf(t);
        var isSearch = t.matches && t.matches('[data-lang-filter]');
        if (e.key === 'Enter') {
            if (isSearch) {
                e.preventDefault();
                opts[0].click(); // Enter у пошуку — перша знайдена мова
            }
            return; // Enter на посиланні — звичайний перехід
        }
        if (isSearch && (e.key === 'Home' || e.key === 'End')) {
            return; // курсор у полі пошуку
        }
        e.preventDefault();
        var next;
        if (e.key === 'Home') {
            next = 0;
        } else if (e.key === 'End') {
            next = opts.length - 1;
        } else if (e.key === 'ArrowDown') {
            next = idx < 0 ? 0 : Math.min(idx + 1, opts.length - 1);
        } else { // ArrowUp
            if (idx <= 0) {
                var inp = dd.querySelector('[data-lang-filter]');
                if (inp) {
                    inp.focus();
                    return;
                }
                next = 0;
            } else {
                next = idx - 1;
            }
        }
        opts[next].focus();
    });

    function mark(lang) {
        var boxes = document.querySelectorAll('[data-lang-switch]');
        for (var i = 0; i < boxes.length; i++) {
            boxes[i].setAttribute('data-current', lang);
            var links = boxes[i].querySelectorAll('[data-set-lang]');
            for (var j = 0; j < links.length; j++) {
                var on = links[j].getAttribute('data-set-lang') === lang;
                links[j].classList.toggle('is-active', on);
                var check = links[j].querySelector('.site-lang__check');
                if (on && !check) {
                    check = document.createElement('span');
                    check.className = 'site-lang__check';
                    check.setAttribute('aria-hidden', 'true');
                    check.textContent = '✓';
                    links[j].appendChild(check);
                } else if (!on && check) {
                    check.remove();
                }
                if (on) {
                    links[j].setAttribute('aria-current', 'true');
                    var cur = boxes[i].querySelector('.site-lang__cur');
                    var code = links[j].querySelector('.site-lang__code');
                    if (cur && code) {
                        cur.textContent = code.textContent;
                        cur.setAttribute('lang', lang);
                    }
                } else {
                    links[j].removeAttribute('aria-current');
                }
            }
        }
        document.documentElement.setAttribute('lang', lang);
    }
    window.alhLangMark = mark; // гра «30 місць» міняє мову сама й лише позначає її в перемикачі

    // Вибір мови: звичайний перехід за посиланням (та сама адреса з ?lang=xx), або — якщо сторінка вміє —
    // зміна текстів на місці.
    document.addEventListener('click', function (e) {
        var a = e.target && e.target.closest ? e.target.closest('a[data-set-lang]') : null;
        if (!a || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) {
            return;
        }
        var lang = a.getAttribute('data-set-lang');
        var box = a.closest('[data-lang-switch]');
        if (busy || (box && box.getAttribute('data-current') === lang)) {
            e.preventDefault();
            closeMenus(null, true);
            return;
        }
        var hook = window.alhLangInPlace;
        if (typeof hook !== 'function') {
            busy = true;
            return; // браузер іде за href
        }
        e.preventDefault();
        busy = true;
        // Мова зберігається так само, як при звичайному переході: запит ТІЄЇ Ж адреси з ?lang=xx
        // (сервер ставить кукі й сесію й відповідає 204 без рендеру) — без окремого обробника.
        fetch(a.href, { method: 'GET', credentials: 'same-origin', cache: 'no-store', redirect: 'error', headers: { 'X-Alh-Lang-Only': '1' } })
            .then(function (r) {
                if (!r.ok) {
                    throw new Error('HTTP ' + r.status);
                }
                return Promise.resolve(hook(lang));
            })
            .then(function (ok) {
                if (!ok) {
                    throw new Error('in place failed');
                }
                mark(lang);
                closeMenus(null, false);
                busy = false;
            })
            .catch(function () {
                window.location.href = a.href;
            });
    }, true);
})();
