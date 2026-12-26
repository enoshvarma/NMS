/*
 * Ahuva NMS wall view.
 *
 * Shows the chosen screens one after the other in two frames (the next one loads
 * hidden, then the two swap, so the wall never shows a half-drawn page). Always shows
 * the clock and the time of the last poll, keeps the screen awake where the browser
 * allows it, and reconnects by itself after a network or server outage. Read-only:
 * it only reads pages and the home summary.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * @copyright  2026 Ahuva Enosh Varma
 */
(function () {
    'use strict';

    var cfg = window.ahuvaWall;
    if (!cfg) {
        return;
    }
    var text = cfg.text || {};
    var $ = function (id) { return document.getElementById(id); };
    var frames = [$('aww-frame-a'), $('aww-frame-b')];
    var active = 0;          // index into frames of the frame on show
    var index = -1;          // index into cfg.screens of the screen on show
    var paused = false;
    var rotateTimer = null;
    var loadTimer = null;
    var loadToken = 0;
    var online = true;
    var signedOut = false;
    var retryDelay = 5;
    var retryTimer = null;
    var updated = null;      // last poll time on the server, unix seconds
    var clockOffset = 0;     // server time minus browser time, seconds
    var wakeLock = null;
    var noticeKey = null;

    function t(key, values) {
        var s = String(text[key] || key);
        Object.keys(values || {}).forEach(function (name) {
            s = s.split(':' + name).join(values[name]);
        });
        return s;
    }

    function screens() {
        return cfg.screens.filter(function (key) { return cfg.available[key]; });
    }

    // ---------- notices ----------
    function notice(key, message, kind) {
        var box = $('aww-notice');
        noticeKey = key;
        box.textContent = message;
        box.setAttribute('data-kind', kind || 'info');
        box.hidden = false;
    }

    function clearNotice(key) {
        if (key === undefined || key === noticeKey) {
            $('aww-notice').hidden = true;
            noticeKey = null;
        }
    }

    // ---------- screens ----------
    function drawDots() {
        var list = screens();
        var dots = $('aww-dots');
        dots.textContent = '';
        list.forEach(function (key, i) {
            var dot = document.createElement('span');
            dot.className = 'aww-dot' + (i === index ? ' aww-dot-on' : '');
            dots.appendChild(dot);
        });
        var name = list[index] ? cfg.available[list[index]].name : '';
        $('aww-screen').textContent = name + (list.length > 1 ? '  ·  ' + t('screen_of', { n: index + 1, total: list.length }) : '');
    }

    function fitFrame(frame) {
        // a 4K wall shows the page as on a 1920 px screen, only sharper
        try {
            var doc = frame.contentDocument;
            var zoom = Math.max(1, Math.min(3, frame.clientWidth / 1920));
            doc.documentElement.style.zoom = zoom > 1.05 ? String(zoom) : '';
        } catch (e) {
            // another origin: leave it
        }
    }

    function isLoginPage(frame) {
        try {
            return /\/login\/?$/.test(frame.contentWindow.location.pathname);
        } catch (e) {
            return false;
        }
    }

    function show(next) {
        var list = screens();
        $('aww-empty').hidden = list.length > 0;
        if (!list.length) {
            frames.forEach(function (f) { f.classList.remove('aww-on'); f.removeAttribute('src'); });
            return;
        }
        next = ((next % list.length) + list.length) % list.length;
        var screen = cfg.available[list[next]];
        var target = list.length === 1 && index === next ? frames[active] : frames[1 - active];
        var token = ++loadToken;

        clearTimeout(loadTimer);
        loadTimer = setTimeout(function () {
            // the page did not load in time: keep what is on show and try again later
            if (token === loadToken) {
                loadToken++;
                schedule();
            }
        }, 30000);

        target.onload = function () {
            if (token !== loadToken) {
                return;
            }
            clearTimeout(loadTimer);
            if (isLoginPage(target)) {
                setSignedOut();
                return;
            }
            fitFrame(target);
            var old = frames[active];
            target.title = screen.name;
            target.classList.add('aww-on');
            if (old !== target) {
                old.classList.remove('aww-on');
                // free the old page after the fade so memory stays flat on a 24-hour wall
                setTimeout(function () {
                    if (!old.classList.contains('aww-on')) {
                        old.onload = null;
                        old.src = 'about:blank';
                    }
                }, 1200);
            }
            active = frames.indexOf(target);
            index = next;
            drawDots();
            schedule();
        };
        target.src = screen.url;
    }

    function schedule() {
        clearTimeout(rotateTimer);
        if (paused || signedOut || screens().length < 2) {
            return;
        }
        rotateTimer = setTimeout(function () { show(index + 1); }, cfg.seconds * 1000);
    }

    function setPaused(value) {
        paused = value;
        var button = $('aww-pause');
        button.setAttribute('aria-pressed', String(paused));
        button.setAttribute('aria-label', paused ? t('resume') : t('pause'));
        button.title = paused ? t('resume') : t('pause');
        button.querySelector('i').className = paused ? 'fa-solid fa-play' : 'fa-solid fa-pause';
        schedule();
    }

    function setSignedOut() {
        signedOut = true;
        clearTimeout(rotateTimer);
        notice('signed_out', t('signed_out'), 'crit');
    }

    // ---------- clock and last update ----------
    var clockFormat;
    var dateFormat;
    try {
        clockFormat = new Intl.DateTimeFormat(undefined, { hour: '2-digit', minute: '2-digit', second: '2-digit', timeZone: cfg.timezone || undefined });
        dateFormat = new Intl.DateTimeFormat(undefined, { weekday: 'short', day: 'numeric', month: 'short', timeZone: cfg.timezone || undefined });
    } catch (e) {
        clockFormat = new Intl.DateTimeFormat(undefined, { hour: '2-digit', minute: '2-digit', second: '2-digit' });
        dateFormat = new Intl.DateTimeFormat(undefined, { weekday: 'short', day: 'numeric', month: 'short' });
    }

    function age(seconds) {
        seconds = Math.max(0, Math.round(seconds));
        if (seconds < 60) {
            return seconds + ' s';
        }
        if (seconds < 3600) {
            return Math.floor(seconds / 60) + ' min';
        }
        return Math.floor(seconds / 3600) + ' h ' + Math.floor((seconds % 3600) / 60) + ' min';
    }

    function tick() {
        var now = new Date(Date.now() + clockOffset * 1000);
        var clock = $('aww-clock');
        clock.textContent = clockFormat.format(now);
        clock.setAttribute('data-date', dateFormat.format(now));
        clock.dateTime = now.toISOString();

        var box = $('aww-updated');
        if (!updated) {
            box.textContent = t('updated_never');
            box.removeAttribute('data-stale');
            return;
        }
        var seconds = now.getTime() / 1000 - updated;
        var stale = seconds > 3 * (cfg.poll || 300);
        box.textContent = stale ? t('stale', { time: age(seconds) }) : t('updated', { time: age(seconds) });
        box.toggleAttribute('data-stale', stale);
    }

    // ---------- live summary and reconnect ----------
    function count(label, value, state) {
        var item = document.createElement('span');
        item.className = 'aww-count';
        item.setAttribute('data-state', value > 0 ? state : 'ok');
        var num = document.createElement('strong');
        num.textContent = String(value);
        item.appendChild(num);
        item.appendChild(document.createTextNode(' ' + label));
        return item;
    }

    function drawCounts(summary) {
        var box = $('aww-counts');
        box.textContent = '';
        if (!summary) {
            return;
        }
        box.appendChild(count(t('devices_down'), (summary.devices || {}).down || 0, 'down'));
        box.appendChild(count(t('critical'), (summary.alerts || {}).critical || 0, 'crit'));
        box.appendChild(count(t('warning'), (summary.alerts || {}).warning || 0, 'warn'));
    }

    function goneOffline() {
        if (online) {
            online = false;
            retryDelay = 5;
        } else {
            retryDelay = Math.min(60, retryDelay * 2);
        }
        var left = retryDelay;
        clearInterval(retryTimer);
        notice('offline', t('reconnecting', { seconds: left }), 'warn');
        retryTimer = setInterval(function () {
            left--;
            if (left <= 0) {
                clearInterval(retryTimer);
                poll();
                return;
            }
            notice('offline', t('reconnecting', { seconds: left }), 'warn');
        }, 1000);
    }

    function backOnline() {
        if (online) {
            return;
        }
        online = true;
        clearInterval(retryTimer);
        notice('online', t('reconnected'), 'ok');
        setTimeout(function () { clearNotice('online'); }, 4000);
        // the page on show may have missed updates or shown an error: load it again
        show(index < 0 ? 0 : index);
    }

    var pollTimer = null;

    function poll() {
        clearTimeout(pollTimer);
        if (signedOut) {
            return;
        }
        fetch(cfg.urls.data + '?sets=summary', { credentials: 'same-origin', headers: { Accept: 'application/json' }, cache: 'no-store' })
            .then(function (response) {
                if (response.status === 401 || response.status === 419 || (response.redirected && /\/login/.test(response.url))) {
                    setSignedOut();
                    return null;
                }
                if (!response.ok) {
                    throw new Error('HTTP ' + response.status);
                }
                return response.json();
            })
            .then(function (json) {
                if (!json) {
                    return;
                }
                clockOffset = (json.now || Date.now() / 1000) - Date.now() / 1000;
                if (Math.abs(clockOffset) < 2) {
                    clockOffset = 0;
                }
                updated = json.updated || null;
                drawCounts(json.sets && json.sets.summary);
                backOnline();
                tick();
                pollTimer = setTimeout(poll, 30000);
            })
            .catch(function () {
                if (!signedOut) {
                    goneOffline();
                }
            });
    }

    window.addEventListener('online', function () { if (!online) { poll(); } });

    // ---------- keep the screen awake ----------
    function keepAwake() {
        if (!('wakeLock' in navigator) || document.visibilityState !== 'visible') {
            if (!('wakeLock' in navigator)) {
                notice('awake', t('awake_failed'), 'info');
                setTimeout(function () { clearNotice('awake'); }, 10000);
            }
            return;
        }
        navigator.wakeLock.request('screen').then(function (lock) {
            wakeLock = lock;
            document.documentElement.setAttribute('data-awake', 'on');
            lock.addEventListener('release', function () {
                document.documentElement.removeAttribute('data-awake');
            });
        }).catch(function () {
            notice('awake', t('awake_failed'), 'info');
            setTimeout(function () { clearNotice('awake'); }, 10000);
        });
    }

    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'visible' && (!wakeLock || wakeLock.released)) {
            keepAwake();
        }
    });

    // ---------- controls ----------
    var idleTimer = null;

    function wake() {
        document.body.classList.remove('aww-idle');
        clearTimeout(idleTimer);
        idleTimer = setTimeout(function () {
            if (!document.querySelector('#aww-tools :focus-visible') && !$('aww-dialog').open) {
                document.body.classList.add('aww-idle');
            }
        }, 5000);
    }

    ['mousemove', 'pointerdown', 'keydown'].forEach(function (name) {
        document.addEventListener(name, wake, { passive: true });
    });

    $('aww-prev').addEventListener('click', function () { show(index - 1); });
    $('aww-next').addEventListener('click', function () { show(index + 1); });
    $('aww-pause').addEventListener('click', function () { setPaused(!paused); });
    $('aww-full').addEventListener('click', function () {
        if (document.fullscreenElement) {
            document.exitFullscreen();
        } else if (document.documentElement.requestFullscreen) {
            document.documentElement.requestFullscreen().catch(function () {});
        }
    });

    document.addEventListener('keydown', function (event) {
        if ($('aww-dialog').open || event.altKey || event.ctrlKey || event.metaKey) {
            return;
        }
        var tag = (event.target.tagName || '').toLowerCase();
        if (tag === 'input' || tag === 'select' || tag === 'textarea') {
            return;
        }
        if (event.key === 'ArrowRight') {
            show(index + 1);
        } else if (event.key === 'ArrowLeft') {
            show(index - 1);
        } else if (event.key === ' ' && tag !== 'button' && tag !== 'a') {
            event.preventDefault();
            setPaused(!paused);
        } else if (event.key === 'f' || event.key === 'F') {
            $('aww-full').click();
        }
    });

    // ---------- choose screens ----------
    var dialog = $('aww-dialog');
    var form = $('aww-form');

    $('aww-settings').addEventListener('click', function () {
        $('aww-error').hidden = true;
        dialog.showModal();
    });
    $('aww-cancel').addEventListener('click', function () { dialog.close(); });

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        var chosen = Array.prototype.map.call(form.querySelectorAll('input[name="screens"]:checked'), function (box) { return box.value; });
        var seconds = parseInt(form.elements.seconds.value, 10);
        if (!chosen.length) {
            $('aww-error').textContent = t('none');
            $('aww-error').hidden = false;
            return;
        }
        if (!(seconds >= 15 && seconds <= 600)) {
            form.elements.seconds.reportValidity();
            return;
        }
        var token = document.querySelector('meta[name="csrf-token"]');
        fetch(cfg.urls.save, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token ? token.content : '' },
            body: JSON.stringify({ screens: chosen, seconds: seconds }),
        }).then(function (response) {
            if (!response.ok) {
                throw new Error('HTTP ' + response.status);
            }
            cfg.screens = chosen;
            cfg.seconds = seconds;
            dialog.close();
            index = -1;
            show(0);
        }).catch(function (error) {
            $('aww-error').textContent = String(error.message || error);
            $('aww-error').hidden = false;
        });
    });

    // ---------- start ----------
    window.addEventListener('resize', function () { fitFrame(frames[active]); });
    tick();
    setInterval(tick, 1000);
    show(0);
    poll();
    keepAwake();
    wake();
    // a fresh page twice a day keeps a browser that runs for weeks lean
    setTimeout(function () {
        if (online && !signedOut) {
            window.location.reload();
        }
    }, 12 * 3600 * 1000);
})();
