/*
 * AI LAB HUB — перемикач мови UA/EN (розмітка: app/lang-switch.php).
 *
 * Клік по [data-set-lang] → POST /set-lang.php (мова в сесію + кукі alh_lang) → та сама сторінка за тією ж
 * адресою: або тексти змінюються на місці (сторінка надає window.alhLangInPlace(lang) → Promise<boolean>),
 * або location.reload(). Жодних переходів на інші адреси. Не вдалося зберегти — звичайне посилання ?lang=…
 * (сервер поверне на ту саму адресу).
 */
(function () {
    'use strict';
    if (window.alhLangSwitchReady) {
        return;
    }
    window.alhLangSwitchReady = true;
    var busy = false;

    function mark(lang) {
        var boxes = document.querySelectorAll('[data-lang-switch]');
        for (var i = 0; i < boxes.length; i++) {
            boxes[i].setAttribute('data-current', lang);
            var links = boxes[i].querySelectorAll('[data-set-lang]');
            for (var j = 0; j < links.length; j++) {
                var on = links[j].getAttribute('data-set-lang') === lang;
                links[j].classList.toggle('is-active', on);
                if (on) {
                    links[j].setAttribute('aria-current', 'true');
                } else {
                    links[j].removeAttribute('aria-current');
                }
            }
        }
        document.documentElement.setAttribute('lang', lang);
    }

    function reload() {
        // Сторінку відкрито POST-ом — беремо її GET-ом за тією ж адресою (без повторного надсилання форми).
        if (document.querySelector('[data-lang-switch][data-posted]')) {
            window.location.replace(window.location.href.split('#')[0]);
        } else {
            window.location.reload();
        }
    }

    document.addEventListener('click', function (e) {
        var a = e.target && e.target.closest ? e.target.closest('a[data-set-lang]') : null;
        if (!a || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) {
            return;
        }
        e.preventDefault();
        e.stopPropagation();
        var lang = a.getAttribute('data-set-lang');
        var box = a.closest('[data-lang-switch]');
        if (busy || (box && box.getAttribute('data-current') === lang)) {
            return;
        }
        busy = true;
        var body = new URLSearchParams();
        body.set('lang', lang);
        fetch('/set-lang.php', { method: 'POST', credentials: 'same-origin', body: body, headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.ok ? r.json() : Promise.reject(new Error('HTTP ' + r.status)); })
            .then(function (d) {
                if (!d || d.ok !== true) {
                    throw new Error('not saved');
                }
                var hook = window.alhLangInPlace;
                var res = typeof hook === 'function' ? hook(lang) : false;
                if (res && typeof res.then === 'function') {
                    return res.then(function (ok) {
                        if (ok) {
                            mark(lang);
                            busy = false;
                        } else {
                            reload();
                        }
                    }, reload);
                }
                reload();
            })
            .catch(function () {
                window.location.href = a.href;
            });
    }, true);
})();
