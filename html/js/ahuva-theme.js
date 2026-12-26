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

    window.AhuvaTheme = {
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
