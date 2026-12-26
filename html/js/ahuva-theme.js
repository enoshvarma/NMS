/*
 * Ahuva NMS theme engine (browser side).
 * The server writes data-theme, data-mode, data-density, data-contrast, data-cvd and data-wall on <html>;
 * a short script in <head> resolves "system" before the CSS loads. This file switches themes without a
 * reload, follows the light/dark switch of the user menu and computes readable text on status colours.
 */
(function () {
    'use strict';

    var root = document.documentElement;
    var STATES = ['ok', 'warn', 'major', 'crit', 'down', 'info', 'unknown', 'maint'];
    var WHITE = '#ffffff';
    var BLACK = '#111111';
    var darkQuery = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;

    function parseColour(value) {
        value = (value || '').trim();
        var m = value.match(/^#([0-9a-f]{3}|[0-9a-f]{6})$/i);
        if (m) {
            var hex = m[1].length === 3 ? m[1].replace(/(.)/g, '$1$1') : m[1];
            return [parseInt(hex.substr(0, 2), 16), parseInt(hex.substr(2, 2), 16), parseInt(hex.substr(4, 2), 16)];
        }
        m = value.match(/^rgba?\(\s*(\d+)[ ,]+(\d+)[ ,]+(\d+)/i);
        return m ? [+m[1], +m[2], +m[3]] : null;
    }

    function luminance(rgb) {
        var c = rgb.map(function (v) {
            v /= 255;
            return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4);
        });
        return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2];
    }

    function contrast(a, b) {
        var la = luminance(a), lb = luminance(b);
        return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05);
    }

    function cssVar(name) {
        return getComputedStyle(root).getPropertyValue(name);
    }

    /** Readable text and symbol colours for the current theme, and the tone of the top menu. */
    function refreshDerivedColours() {
        var white = parseColour(WHITE), black = parseColour(BLACK);
        var card = parseColour(cssVar('--card')) || white;
        var weak = [];

        STATES.forEach(function (state) {
            var colour = parseColour(cssVar('--' + state));
            if (!colour) {
                return;
            }
            var onWhite = contrast(colour, white), onBlack = contrast(colour, black);
            // text on a filled tile: whichever has more contrast
            root.style.setProperty('--on-' + state, onWhite >= onBlack ? WHITE : BLACK);
            // a state mark that is hard to see on the card gets a thin outline
            if (contrast(colour, card) < 3) {
                weak.push(state);
            }
        });
        root.setAttribute('data-weak-states', weak.join(' '));

        // the logo sits on the header strip in the three-row menu, on the top bar otherwise
        var top = parseColour(cssVar(root.getAttribute('data-nav') === 'top3' ? '--strip' : '--top'));
        if (top) {
            root.setAttribute('data-top-tone', contrast(top, white) >= contrast(top, black) ? 'dark' : 'light');
        }

        var meta = document.querySelector('meta[name="theme-color"]');
        var bg = cssVar('--top').trim();
        if (meta && bg) {
            meta.setAttribute('content', bg);
        }
    }

    function resolvedMode(mode) {
        if (mode === 'system') {
            return darkQuery && darkQuery.matches ? 'dark' : 'light';
        }
        return mode;
    }

    /**
     * Apply settings without a reload. Keys: theme, mode (light|dark|system|midnight), density,
     * contrast (normal|high), cvd (on|off), wall (on|off), accent.
     */
    function apply(settings) {
        settings = settings || {};
        if (settings.theme) {
            root.setAttribute('data-theme', settings.theme);
            var config = (window.ahuvaThemes || {})[settings.theme];
            if (config) {
                ['nav', 'number', 'table', 'icons'].forEach(function (key) {
                    root.setAttribute('data-' + key, config[key]);
                });
            }
        }
        if (settings.mode) {
            root.setAttribute('data-mode-pref', settings.mode);
            var mode = resolvedMode(settings.mode);
            var theme = root.getAttribute('data-theme');
            if (mode === 'midnight' && theme !== 't01' && theme !== 't02') {
                mode = 'dark';
            }
            root.setAttribute('data-mode', mode);
            setDarkClass(mode !== 'light');
        }
        ['density', 'contrast', 'cvd', 'wall'].forEach(function (key) {
            if (settings[key]) {
                root.setAttribute('data-' + key, settings[key]);
            }
        });
        if (settings.accent !== undefined) {
            if (settings.accent && settings.accent !== 'jade') {
                root.setAttribute('data-accent', settings.accent);
            } else {
                root.removeAttribute('data-accent');
            }
        }

        refreshDerivedColours();
        document.dispatchEvent(new CustomEvent('ahuva:themechange', {detail: current()}));
    }

    var syncingDarkClass = false;

    function setDarkClass(dark) {
        if (root.classList.contains('dark') === dark) {
            return;
        }
        syncingDarkClass = true;
        if (typeof window.applySiteStyle === 'function') {
            window.applySiteStyle(dark ? 'dark' : 'light'); // graphs follow too
        } else {
            root.classList.toggle('dark', dark);
        }
        syncingDarkClass = false;
    }

    function current() {
        var settings = {};
        ['theme', 'mode', 'density', 'contrast', 'cvd', 'wall', 'accent'].forEach(function (key) {
            settings[key] = root.getAttribute('data-' + key);
        });
        settings.modePref = root.getAttribute('data-mode-pref') || settings.mode;
        return settings;
    }

    /** The light / dark switch in the user menu toggles the "dark" class: follow it. */
    function followDarkClass() {
        if (syncingDarkClass) {
            return;
        }
        var dark = root.classList.contains('dark');
        var mode = root.getAttribute('data-mode');
        if (root.hasAttribute('data-wall-view')) {
            // a wall screen is always dark, whatever the user's own light / dark choice
            if (!dark) {
                root.classList.add('dark');
            }
            return;
        }
        if (dark && mode === 'light') {
            root.setAttribute('data-mode', 'dark');
            refreshDerivedColours();
        } else if (!dark && mode !== 'light') {
            root.setAttribute('data-mode', 'light');
            refreshDerivedColours();
        }
    }

    new MutationObserver(followDarkClass).observe(root, {attributes: true, attributeFilter: ['class']});

    if (darkQuery) {
        var onSystemChange = function () {
            if (root.getAttribute('data-mode-pref') === 'system') {
                apply({mode: 'system'});
            }
        };
        if (darkQuery.addEventListener) {
            darkQuery.addEventListener('change', onSystemChange);
        } else if (darkQuery.addListener) {
            darkQuery.addListener(onSystemChange);
        }
    }

    /*
     * Icon by meaning, the same markup as the <x-ahuva.icon> Blade component: a line icon and a
     * solid icon are both drawn and the theme's icon style picks one with CSS.
     * kind: 'object' (devices, can carry a state) or 'tool' (menus and tools).
     */
    var ICON_STATES = ['ok', 'down', 'crit', 'major', 'warn', 'info', 'maint', 'unknown', 'paused'];
    function icon(name, state, kind, label) {
        var set = window.ahuvaIconSet || {icons: {}, types: {}, url: ''};
        var key = String(name || '').toLowerCase();
        var meaning = set.icons[key] ? key : (set.types[key] || 'device');
        var pair = set.icons[meaning] || set.icons.device || ['device-desktop-analytics', 'hard-drive'];
        var ns = 'http://www.w3.org/2000/svg';
        var i = document.createElement('i');
        i.className = 'ai ai-' + (kind === 'tool' ? 'tool' : 'object');
        i.setAttribute('data-ai', meaning);
        if (label) {
            i.setAttribute('role', 'img');
            i.setAttribute('aria-label', label);
        } else {
            i.setAttribute('aria-hidden', 'true');
        }
        var line = document.createElementNS(ns, 'svg');
        line.setAttribute('class', 'ai-line');
        line.setAttribute('focusable', 'false');
        var use = document.createElementNS(ns, 'use');
        use.setAttribute('href', set.url + '#ti-' + pair[0]);
        line.appendChild(use);
        i.appendChild(line);
        var solid = document.createElement('span');
        solid.className = 'ai-solid fa-solid fa-' + pair[1];
        solid.setAttribute('aria-hidden', 'true');
        i.appendChild(solid);
        if (ICON_STATES.indexOf(state) !== -1) {
            i.setAttribute('data-state', state);
            var badge = document.createElementNS(ns, 'svg');
            badge.setAttribute('class', 'ai-badge');
            badge.setAttribute('focusable', 'false');
            var b = document.createElementNS(ns, 'use');
            b.setAttribute('href', '#s-' + state);
            badge.appendChild(b);
            i.appendChild(badge);
        }
        return i;
    }

    /*
     * Table cells the CSS cannot recognise on its own: percent values get a thin bar (table style
     * "bars") and IP / MAC addresses get the monospace font (t07). Runs only in themes that use
     * them, on load and when tables change (bootgrid redraws its rows), at most every 250 ms.
     */
    var PCT = /^(\d{1,3}(?:[.,]\d+)?)\s?%$/;
    var ADDR = /^(?:\d{1,3}(?:\.\d{1,3}){3}(?:\/\d{1,2})?|[0-9a-f]{2}(?::[0-9a-f]{2}){5}|[0-9a-f]{0,4}(?::[0-9a-f]{0,4}){2,7}(?:\/\d{1,3})?)$/i;
    var cellTimer = null;
    var cellObserver = null;

    var phone = window.matchMedia ? window.matchMedia('(max-width: 767px)') : null;

    function isPhone() {
        return !!(phone && phone.matches);
    }

    function wantsBars() {
        return root.getAttribute('data-table') === 'bars' || root.getAttribute('data-theme') === 't07';
    }

    function wantsCells() {
        return wantsBars() || isPhone();
    }

    /*
     * Phones show each table row as a card: every cell gets the name of its column (data-label),
     * which the CSS writes before the value. Widget tables keep their own compact layout.
     */
    function labelTables() {
        var tables = document.querySelectorAll('table.table');
        for (var t = 0; t < tables.length && t < 200; t++) {
            var table = tables[t];
            if (!table.tHead || !table.tHead.rows.length || table.closest('.aw')) {
                continue;
            }
            var heads = table.tHead.rows[table.tHead.rows.length - 1].cells;
            if (heads.length < 2) {
                continue;
            }
            var labels = [];
            for (var h = 0; h < heads.length; h++) {
                var label = (heads[h].textContent || '').replace(/\s+/g, ' ').trim();
                // short column names such as "S." get their full name from the title or the column id
                var longer = heads[h].title || heads[h].getAttribute('aria-label') || (heads[h].getAttribute('data-column-id') || '').replace(/[_-]+/g, ' ');
                if (label.length <= 3 && longer) {
                    label = longer.charAt(0).toUpperCase() + longer.slice(1);
                }
                labels.push(label);
                for (var extra = 1; extra < (heads[h].colSpan || 1); extra++) {
                    labels.push('');
                }
            }
            table.classList.add('ah-cards');
            for (var b = 0; b < table.tBodies.length; b++) {
                var rows = table.tBodies[b].rows;
                for (var r = 0; r < rows.length && r < 5000; r++) {
                    var col = 0;
                    for (var c = 0; c < rows[r].cells.length; c++) {
                        var cell = rows[r].cells[c];
                        if (!cell.hasAttribute('data-label')) {
                            cell.setAttribute('data-label', (cell.colSpan || 1) > 1 ? '' : (labels[col] || ''));
                        }
                        col += cell.colSpan || 1;
                    }
                }
            }
        }
    }

    function markCells() {
        cellTimer = null;
        if (!wantsCells() || !document.body) {
            return;
        }
        if (isPhone()) {
            labelTables();
        }
        if (!wantsBars()) {
            return;
        }
        var cells = document.querySelectorAll('table.table > tbody > tr > td:not([data-ah-cell]), table.aw-table > tbody > tr > td:not([data-ah-cell])');
        for (var i = 0; i < cells.length && i < 20000; i++) {
            var td = cells[i];
            td.setAttribute('data-ah-cell', '1');
            if (td.children.length > 2) {
                continue;
            }
            var text = (td.textContent || '').trim();
            if (text.length > 45) {
                continue;
            }
            var m = PCT.exec(text);
            if (m) {
                var v = parseFloat(m[1].replace(',', '.'));
                if (v >= 0 && v <= 100) {
                    var bar = document.createElement('span');
                    bar.className = 'ah-cellbar';
                    bar.setAttribute('aria-hidden', 'true');
                    bar.setAttribute('data-step', v >= 90 ? 'crit' : (v >= 75 ? 'warn' : 'ok'));
                    var fill = document.createElement('span');
                    fill.style.setProperty('--pct', v + '%');
                    bar.appendChild(fill);
                    td.appendChild(bar);
                }
            } else if (ADDR.test(text) && /[.:]/.test(text)) {
                td.classList.add('ah-addr');
            }
        }
    }

    function queueCells() {
        if (cellTimer === null) {
            cellTimer = setTimeout(markCells, 250);
        }
    }

    function watchCells() {
        if (!wantsCells()) {
            if (cellObserver) {
                cellObserver.disconnect();
                cellObserver = null;
            }
            return;
        }
        queueCells();
        if (!cellObserver && window.MutationObserver && document.body) {
            cellObserver = new MutationObserver(function (list) {
                for (var i = 0; i < list.length; i++) {
                    if (list[i].addedNodes.length) {
                        queueCells();
                        return;
                    }
                }
            });
            cellObserver.observe(document.body, {childList: true, subtree: true});
        }
    }

    document.addEventListener('ahuva:themechange', watchCells);
    if (phone && phone.addEventListener) {
        phone.addEventListener('change', watchCells);
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', watchCells);
    } else {
        watchCells();
    }

    window.AhuvaTheme = {
        icon: icon,
        apply: apply,
        current: current,
        refresh: refreshDerivedColours,
        contrast: function (a, b) {
            var ca = parseColour(a), cb = parseColour(b);
            return ca && cb ? contrast(ca, cb) : null;
        }
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', refreshDerivedColours);
    } else {
        refreshDerivedColours();
    }
})();
