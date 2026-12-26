/*
 * Ahuva NMS home page widgets.
 *
 * Each widget is built once and reads only the theme variables, so it works in every theme.
 * Every widget has a title, a menu (refresh, full screen, table, copy, CSV, PNG, hide), a loading
 * state, an empty state, an error state with retry, and a stale mark when its data is older than
 * two polling rounds. All text goes in with textContent; nothing from the data is parsed as HTML.
 */
(function () {
    'use strict';

    var cfg = window.ahuvaHome;
    var root = document.getElementById('ahuva-home');
    if (!cfg || !root) {
        return;
    }

    var T = cfg.text;
    var W = T.words;
    var NS = 'http://www.w3.org/2000/svg';
    var state = {range: '24h', data: {}, updated: null, now: null, hidden: cfg.hidden.slice(), loading: false};
    var widgets = [];
    var crosshairs = [];

    // ------------------------------------------------------------------ helpers

    function el(tag, attrs, children) {
        var node = document.createElement(tag);
        Object.keys(attrs || {}).forEach(function (key) {
            var value = attrs[key];
            if (value === null || value === undefined || value === false) {
                return;
            }
            if (key === 'text') {
                node.textContent = value;
            } else if (key === 'style') {
                node.style.cssText = value;
            } else if (key.indexOf('on') === 0) {
                node.addEventListener(key.slice(2), value);
            } else {
                node.setAttribute(key, value === true ? '' : value);
            }
        });
        (children || []).forEach(function (child) {
            if (child !== null && child !== undefined && child !== false) {
                node.appendChild(typeof child === 'string' || typeof child === 'number' ? document.createTextNode(String(child)) : child);
            }
        });
        return node;
    }

    function svg(tag, attrs, children) {
        var node = document.createElementNS(NS, tag);
        Object.keys(attrs || {}).forEach(function (key) {
            if (attrs[key] === null || attrs[key] === undefined) {
                return;
            }
            if (key === 'text') {
                node.textContent = attrs[key];
            } else if (key === 'style') {
                node.setAttribute('style', attrs[key]);
            } else {
                node.setAttribute(key, attrs[key]);
            }
        });
        (children || []).forEach(function (child) {
            if (child) {
                node.appendChild(child);
            }
        });
        return node;
    }

    function word(key) {
        return W[key] || String(key).replace(/[_-]+/g, ' ').replace(/^./, function (c) { return c.toUpperCase(); });
    }

    function get(object, path) {
        return String(path).split('.').reduce(function (o, k) { return o === null || o === undefined ? undefined : o[k]; }, object);
    }

    // states use the theme's state colours and the shared symbols (colour is never the only sign)
    var STATES = {
        up: 'ok', ok: 'ok', good: 'ok', down: 'down', critical: 'crit', crit: 'crit', poor: 'crit', error: 'crit',
        warning: 'warn', warn: 'warn', fair: 'warn', major: 'major', info: 'info', acknowledged: 'info',
        disabled: 'paused', ignored: 'paused', paused: 'paused', maint: 'maint', unknown: 'unknown'
    };

    function stateKey(name) {
        return STATES[name] || 'unknown';
    }

    function sign(name) {
        var key = stateKey(name);
        return svg('svg', {'class': 'sign aw-sign', 'aria-hidden': 'true', 'data-state': key, style: 'color: var(--' + key + ')'}, [svg('use', {href: '#s-' + key})]);
    }

    // device icon in the theme's icon style (AhuvaTheme.icon, same markup as <x-ahuva.icon>)
    function objectIcon(type, stateName) {
        return window.AhuvaTheme && window.AhuvaTheme.icon ? window.AhuvaTheme.icon(type, stateKey(stateName), 'object') : null;
    }

    function badge(name, text) {
        return el('span', {'class': 'aw-badge aw-badge-' + stateKey(name)}, [sign(name), el('span', {text: text || word(name)})]);
    }

    function series(i) {
        return 'var(--c' + ((i % 8) + 1) + ')';
    }

    var tz;
    try {
        new Intl.DateTimeFormat(undefined, {timeZone: cfg.timezone});
        tz = cfg.timezone;
    } catch (e) {
        tz = undefined;
    }
    var timeFormat = new Intl.DateTimeFormat(undefined, {timeZone: tz, hour: '2-digit', minute: '2-digit'});
    var dateFormat = new Intl.DateTimeFormat(undefined, {timeZone: tz, month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit'});
    var dayFormat = new Intl.DateTimeFormat(undefined, {timeZone: tz, month: 'short', day: 'numeric'});
    var numberFormat = new Intl.NumberFormat();

    var fmt = {
        num: function (v) { return v === null || v === undefined ? '—' : numberFormat.format(v); },
        pct: function (v, digits) { return v === null || v === undefined ? '—' : (+v).toFixed(digits === undefined ? (v >= 99.95 || v === 0 ? 0 : 1) : digits) + '%'; },
        bits: function (v) {
            if (v === null || v === undefined) {
                return '—';
            }
            var units = ['bit/s', 'Kbit/s', 'Mbit/s', 'Gbit/s', 'Tbit/s'];
            var i = 0;
            while (Math.abs(v) >= 1000 && i < units.length - 1) {
                v /= 1000;
                i++;
            }
            return (i === 0 ? Math.round(v) : v.toFixed(v < 10 ? 2 : 1)) + ' ' + units[i];
        },
        ms: function (v) { return v === null || v === undefined ? '—' : (+v).toFixed(v < 10 ? 2 : 0) + ' ms'; },
        time: function (t) { return t ? timeFormat.format(new Date(t * 1000)) : '—'; },
        date: function (t) { return t ? dateFormat.format(new Date(t * 1000)) : '—'; },
        day: function (t) { return t ? dayFormat.format(new Date(t * 1000)) : '—'; },
        age: function (seconds) {
            if (seconds === null || seconds === undefined || isNaN(seconds)) {
                return '—';
            }
            seconds = Math.max(0, seconds);
            if (seconds < 60) {
                return Math.round(seconds) + 's';
            }
            if (seconds < 3600) {
                return Math.round(seconds / 60) + 'm';
            }
            if (seconds < 86400) {
                return Math.round(seconds / 3600) + 'h';
            }
            return Math.round(seconds / 86400) + 'd';
        }
    };

    function formatter(kind) {
        return {cpu: fmt.pct, memory: fmt.pct, disk: fmt.pct, traffic: fmt.bits, latency: fmt.ms, percent: fmt.pct}[kind] || fmt.num;
    }

    // health percent in five colour steps
    function step(percent) {
        if (percent === null || percent === undefined) {
            return 'unknown';
        }
        return percent >= 95 ? 'ok' : percent >= 85 ? 'info' : percent >= 70 ? 'warn' : percent >= 50 ? 'major' : 'crit';
    }

    function deviceLink(id, text) {
        return el('a', {href: cfg.urls.device + encodeURIComponent(id), text: text});
    }

    function msg(text, kind) {
        return el('p', {'class': 'aw-msg' + (kind ? ' aw-' + kind : ''), text: text});
    }

    function niceMax(v) {
        if (!(v > 0)) {
            return 1;
        }
        var p = Math.pow(10, Math.floor(Math.log10(v)));
        var n = v / p;
        return (n <= 1 ? 1 : n <= 2 ? 2 : n <= 5 ? 5 : 10) * p;
    }

    // top of an axis for counts: four whole-number steps
    function intMax(v) {
        var stepSize = Math.max(1, Math.ceil((v || 0) / 4));
        if (stepSize > 5) {
            var p = Math.pow(10, Math.floor(Math.log10(stepSize)));
            stepSize = [1, 2, 2.5, 5, 10].map(function (m) { return m * p; }).filter(function (c) { return c >= stepSize && c % 1 === 0; })[0];
        }
        return stepSize * 4;
    }

    function table(rows, options) {
        options = options || {};
        var head = rows[0];
        var body = rows.slice(1);
        return el('div', {'class': 'aw-table-wrap'}, [
            el('table', {'class': 'table table-condensed aw-table'}, [
                el('thead', {}, [el('tr', {}, head.map(function (h) { return el('th', {scope: 'col', text: h}); }))]),
                el('tbody', {}, body.map(function (r) {
                    // a row takes the state of the first state symbol in it (table style "tinted")
                    var rowState = null;
                    r.forEach(function (c) {
                        if (!rowState && c instanceof Element) {
                            var mark = c.matches('.aw-sign[data-state]') ? c : c.querySelector('.aw-sign[data-state]');
                            rowState = mark ? mark.getAttribute('data-state') : null;
                        }
                    });
                    return el('tr', rowState && rowState !== 'ok' ? {'data-state': rowState} : {}, r.map(function (c) { return el('td', {}, [c instanceof Node ? c : String(c === null || c === undefined ? '—' : c)]); }));
                }))
            ])
        ]);
    }

    function spark(values, colour, width, height) {
        width = width || 120;
        height = height || 28;
        var nums = values.filter(function (v) { return v !== null && v !== undefined; });
        if (nums.length < 2) {
            return null;
        }
        var min = Math.min.apply(null, nums);
        var max = Math.max.apply(null, nums);
        var range = max - min || 1;
        var d = '';
        var pen = false;
        values.forEach(function (v, i) {
            if (v === null || v === undefined) {
                pen = false;
                return;
            }
            var x = (i / (values.length - 1)) * (width - 2) + 1;
            var y = height - 2 - ((v - min) / range) * (height - 4);
            d += (pen ? 'L' : 'M') + x.toFixed(1) + ' ' + y.toFixed(1);
            pen = true;
        });
        return svg('svg', {'class': 'aw-spark', viewBox: '0 0 ' + width + ' ' + height, width: width, height: height, 'aria-hidden': 'true'}, [
            svg('path', {d: d, style: 'fill: none; stroke: ' + (colour || series(0)) + '; stroke-width: 2'})
        ]);
    }

    function legend(items) {
        return el('ul', {'class': 'aw-legend'}, items.map(function (item) {
            return el('li', {}, [
                item.state ? sign(item.state) : item.dash ? svg('svg', {'class': 'aw-swatch-line', width: 18, height: 6, 'aria-hidden': 'true'}, [svg('line', {x1: 0, x2: 18, y1: 3, y2: 3, style: 'stroke: ' + item.colour + '; stroke-width: 2; stroke-dasharray: ' + (item.dash === true ? '5 4' : item.dash)})])
                    : el('span', {'class': 'aw-swatch', style: 'background: ' + item.colour}),
                el('span', {text: item.name}),
                item.value !== undefined ? el('strong', {text: item.value}) : null
            ]);
        }));
    }

    // ------------------------------------------------------------------ charts

    /*
     * Time chart: one or more plots stacked on one time axis (one value axis per plot).
     * plot: {series: [{name, values, colour}], fmt, max, kind: 'line'|'bars'|'area100', limits: [{name, value, state}], height}
     */
    // chart rule 2: more than 8 series keep the first 7 and group the rest as "Other" (in --c8)
    function groupOther(plot) {
        if (plot.series.length <= 8) {
            return plot;
        }
        var keep = plot.series.slice(0, 7);
        var rest = plot.series.slice(7);
        var values = rest[0].values.map(function (_, i) {
            var nums = rest.map(function (s) { return s.values[i]; }).filter(function (v) { return v !== null && v !== undefined; });
            if (!nums.length) {
                return null;
            }
            var sum = nums.reduce(function (a, b) { return a + b; }, 0);
            return plot.combine === 'avg' ? sum / nums.length : sum;
        });
        var copy = {};
        Object.keys(plot).forEach(function (k) { copy[k] = plot[k]; });
        copy.series = keep.concat([{name: word('other') + ' (' + rest.length + ')', colour: series(7), values: values, area: rest[0].area}]);
        return copy;
    }

    // the theme's colour-blind safe number of series (ahuva-theme.css --series-safe)
    function safeSeries() {
        return parseInt(getComputedStyle(document.documentElement).getPropertyValue('--series-safe'), 10) || 8;
    }

    function timeChart(box, times, plots, options) {
        options = options || {};
        var safe = safeSeries();
        var DASHES = ['5 4', '2 3', '8 3 2 3', '1 3'];
        plots = plots.map(groupOther).map(function (plot) {
            // series past the safe number are also told apart by a dash pattern, at any width
            if (plot.kind === 'bars' || plot.series.length <= safe) {
                return plot;
            }
            var copy = {};
            Object.keys(plot).forEach(function (k) { copy[k] = plot[k]; });
            copy.series = plot.series.map(function (sr, i) {
                if (i < safe || sr.dash) {
                    return sr;
                }
                var c = {};
                Object.keys(sr).forEach(function (k) { c[k] = sr[k]; });
                c.dash = DASHES[(i - safe) % DASHES.length];
                return c;
            });
            return copy;
        });
        var width = Math.max(240, box.clientWidth || 480);
        // left margin wide enough for the longest value label (about 6.4px a character at 11px)
        var ml = Math.max(40, Math.min(110, 10 + 6.4 * plots.reduce(function (longest, plot) {
            var top = 0;
            plot.series.forEach(function (sr) { sr.values.forEach(function (v) { if (v !== null && v !== undefined) { top = Math.max(top, v); } }); });
            (plot.limits || []).forEach(function (l) { top = Math.max(top, l.value); });
            var f = plot.fmt || fmt.num;
            return Math.max(longest, String(f(plot.max || niceMax(top * 1.05 * (plot.kind === 'bars' ? plot.series.length : 1)))).length, String(f(top * 0.75)).length);
        }, 3)));
        // above the safe number of series, lines are named at their ends as well as in the legend
        var endLabels = plots.some(function (p) { return p.kind !== 'bars' && p.series.length > safe; }) && width >= 360;
        var mr = endLabels ? 96 : 14;
        var gap = 14;
        var heights = plots.map(function (p) { return p.height || 150; });
        var total = heights.reduce(function (a, b) { return a + b + gap; }, 0) + 10;
        var root = svg('svg', {'class': 'aw-chart', width: width, height: total, viewBox: '0 0 ' + width + ' ' + total, role: 'img', 'aria-label': options.label || ''});
        var t0 = times[0];
        var t1 = times[times.length - 1];
        var span = Math.max(1, t1 - t0);
        var x = function (t) { return ml + (t - t0) / span * (width - ml - mr); };
        var top = 6;
        var frames = [];

        plots.forEach(function (plot, pi) {
            var h = heights[pi];
            var plotTop = top;
            var plotBottom = top + h - (pi === plots.length - 1 ? 20 : 4);
            var values = [];
            plot.series.forEach(function (s) { s.values.forEach(function (v) { if (v !== null && v !== undefined) { values.push(v); } }); });
            var stackedMax = 0;
            if (plot.kind === 'bars') {
                times.forEach(function (t, i) {
                    var sum = 0;
                    plot.series.forEach(function (s) { sum += s.values[i] || 0; });
                    stackedMax = Math.max(stackedMax, sum);
                });
            }
            var limitMax = Math.max.apply(null, (plot.limits || []).map(function (l) { return l.value; }).concat([0]));
            var max = plot.max || (plot.integer ? intMax(Math.max(stackedMax, limitMax, Math.max.apply(null, values.concat([0])))) : 0) || niceMax(Math.max(plot.kind === 'bars' ? stackedMax : Math.max.apply(null, values.concat([0])), limitMax) * 1.05);
            var y = function (v) { return plotBottom - (v / max) * (plotBottom - plotTop); };

            // grid and value axis
            for (var g = 0; g <= 4; g++) {
                var gv = max * g / 4;
                var gy = y(gv);
                root.appendChild(svg('line', {x1: ml, x2: width - mr, y1: gy, y2: gy, 'class': 'aw-grid'}));
                root.appendChild(svg('text', {x: ml - 6, y: gy + 4, 'class': 'aw-axis', 'text-anchor': 'end', text: (plot.fmt || fmt.num)(gv)}));
            }

            if (plot.kind === 'bars') {
                var stepWidth = (width - ml - mr) / Math.max(1, times.length);
                var barWidth = Math.max(1, Math.min(24, stepWidth * 0.7));
                times.forEach(function (t, i) {
                    var base = 0;
                    plot.series.forEach(function (s) {
                        var v = s.values[i];
                        if (!v) {
                            return;
                        }
                        var y1 = y(base + v);
                        var y0 = y(base);
                        root.appendChild(svg('rect', {x: x(t) - barWidth / 2, y: y1, width: barWidth, height: Math.max(1, y0 - y1 - (base > 0 ? 2 : 0)), rx: Math.min(4, barWidth / 2), style: 'fill: ' + s.colour}));
                        base += v;
                    });
                });
            } else {
                plot.series.forEach(function (s) {
                    var segments = [];
                    var current = [];
                    s.values.forEach(function (v, i) {
                        if (v === null || v === undefined) {
                            if (current.length) {
                                segments.push(current);
                            }
                            current = [];
                        } else {
                            current.push([x(times[i]), y(v)]);
                        }
                    });
                    if (current.length) {
                        segments.push(current);
                    }
                    segments.forEach(function (seg) {
                        var d = seg.map(function (p, i) { return (i ? 'L' : 'M') + p[0].toFixed(1) + ' ' + p[1].toFixed(1); }).join('');
                        if (s.area !== false) {
                            root.appendChild(svg('path', {d: d + 'L' + seg[seg.length - 1][0].toFixed(1) + ' ' + plotBottom + 'L' + seg[0][0].toFixed(1) + ' ' + plotBottom + 'Z', style: 'fill: ' + s.colour + '; fill-opacity: ' + (s.fill || 0.1) + '; stroke: none'}));
                        }
                        root.appendChild(svg('path', {d: d, style: 'fill: none; stroke: ' + s.colour + '; stroke-width: 2; stroke-linejoin: round' + (s.dash ? '; stroke-dasharray: ' + (s.dash === true ? '5 4' : s.dash) : '')}));
                        if (seg.length === 1) {
                            root.appendChild(svg('circle', {cx: seg[0][0], cy: seg[0][1], r: 4, style: 'fill: ' + s.colour}));
                        }
                    });
                });
            }

            if (endLabels && plot.kind !== 'bars' && plot.series.length > safe) {
                var ends = [];
                plot.series.forEach(function (s) {
                    for (var i = s.values.length - 1; i >= 0; i--) {
                        if (s.values[i] !== null && s.values[i] !== undefined) {
                            ends.push({s: s, x: x(times[i]), y: y(s.values[i])});
                            return;
                        }
                    }
                });
                ends.sort(function (a, b) { return a.y - b.y; });
                var lastY = -Infinity;
                ends.forEach(function (e) {
                    var ly = Math.min(plotBottom, Math.max(e.y, lastY + 11));
                    lastY = ly;
                    var name = String(e.s.name);
                    root.appendChild(svg('line', {x1: e.x + 2, x2: width - mr + 4, y1: e.y, y2: ly, style: 'stroke: ' + e.s.colour + '; stroke-width: 1; stroke-dasharray: 2 2'}));
                    root.appendChild(svg('text', {x: width - mr + 7, y: ly + 3.5, 'class': 'aw-axis aw-end-label', text: name.length > 13 ? name.slice(0, 12) + '…' : name}));
                });
            }

            (plot.limits || []).forEach(function (limit) {
                var ly = y(limit.value);
                root.appendChild(svg('line', {x1: ml, x2: width - mr, y1: ly, y2: ly, style: 'stroke: var(--' + stateKey(limit.state || 'warning') + '); stroke-width: 1.5; stroke-dasharray: 6 4'}));
                root.appendChild(svg('text', {x: width - mr - 4, y: ly - 4, 'class': 'aw-axis', 'text-anchor': 'end', text: limit.name + ' ' + (plot.fmt || fmt.num)(limit.value)}));
            });

            frames.push({plot: plot, top: plotTop, bottom: plotBottom, y: y});
            top += h + gap;
        });

        // time axis
        var last = frames[frames.length - 1];
        var ticks = Math.max(2, Math.min(6, Math.floor((width - ml - mr) / 90)));
        for (var k = 0; k <= ticks; k++) {
            var tt = t0 + span * k / ticks;
            root.appendChild(svg('text', {x: x(tt), y: last.bottom + 15, 'class': 'aw-axis', 'text-anchor': k === 0 ? 'start' : k === ticks ? 'end' : 'middle', text: span > 86400 * 1.5 ? fmt.day(tt) : fmt.time(tt)}));
        }

        // crosshair, shared by every time chart of the page
        var cross = svg('g', {'class': 'aw-cross', style: 'display: none'});
        var line = svg('line', {y1: frames[0].top, y2: last.bottom, 'class': 'aw-cross-line'});
        cross.appendChild(line);
        var dots = [];
        frames.forEach(function (f) {
            f.plot.series.forEach(function (s) {
                if (f.plot.kind === 'bars') {
                    return;
                }
                var dot = svg('circle', {r: 4, style: 'fill: ' + s.colour + '; stroke: var(--card); stroke-width: 2'});
                dots.push({dot: dot, s: s, f: f});
                cross.appendChild(dot);
            });
        });
        root.appendChild(cross);
        var overlay = svg('rect', {x: ml, y: frames[0].top, width: width - ml - mr, height: last.bottom - frames[0].top, style: 'fill: transparent'});
        root.appendChild(overlay);

        var tip = el('div', {'class': 'aw-tip', role: 'status', hidden: true});
        var holder = el('div', {'class': 'aw-chart-box'}, [root, tip]);

        function indexAt(t) {
            var best = 0;
            times.forEach(function (tt, i) { if (Math.abs(tt - t) < Math.abs(times[best] - t)) { best = i; } });
            return best;
        }

        var handle = {
            show: function (t, hovered) {
                if (t === null || t < t0 || t > t1) {
                    cross.style.display = 'none';
                    tip.hidden = true;
                    return;
                }
                var i = indexAt(t);
                var cx = x(times[i]);
                cross.style.display = '';
                line.setAttribute('x1', cx);
                line.setAttribute('x2', cx);
                dots.forEach(function (d) {
                    var v = d.s.values[i];
                    d.dot.style.display = v === null || v === undefined ? 'none' : '';
                    if (v !== null && v !== undefined) {
                        d.dot.setAttribute('cx', cx);
                        d.dot.setAttribute('cy', d.f.y(v));
                    }
                });
                if (!hovered) {
                    tip.hidden = true;
                    return;
                }
                tip.textContent = '';
                tip.appendChild(el('strong', {text: span > 86400 ? fmt.date(times[i]) : fmt.time(times[i])}));
                frames.forEach(function (f) {
                    f.plot.series.forEach(function (s) {
                        var v = s.values[i];
                        tip.appendChild(el('div', {}, [el('span', {'class': 'aw-swatch', style: 'background: ' + s.colour}), s.name + ': ' + (v === null || v === undefined ? '—' : (f.plot.fmt || fmt.num)(v))]));
                    });
                });
                tip.hidden = false;
                tip.style.left = Math.min(cx + 12, width - 180) + 'px';
            }
        };
        crosshairs.push({handle: handle, node: root});

        overlay.addEventListener('mousemove', function (event) {
            var rect = root.getBoundingClientRect();
            var px = (event.clientX - rect.left) * (width / rect.width);
            var t = t0 + (px - ml) / (width - ml - mr) * span;
            crosshairs.forEach(function (c) {
                if (document.body.contains(c.node)) {
                    c.handle.show(t, c.handle === handle);
                }
            });
        });
        overlay.addEventListener('mouseleave', function () {
            crosshairs.forEach(function (c) { c.handle.show(null); });
        });

        if (options.onSelect) {
            var start = null;
            var brush = svg('rect', {y: frames[0].top, height: last.bottom - frames[0].top, 'class': 'aw-brush', style: 'display: none'});
            root.insertBefore(brush, overlay);
            var toTime = function (event) {
                var rect = root.getBoundingClientRect();
                var px = (event.clientX - rect.left) * (width / rect.width);
                return Math.max(t0, Math.min(t1, t0 + (px - ml) / (width - ml - mr) * span));
            };
            overlay.addEventListener('mousedown', function (event) { start = toTime(event); brush.style.display = ''; brush.setAttribute('x', x(start)); brush.setAttribute('width', 0); });
            overlay.addEventListener('mousemove', function (event) {
                if (start !== null) {
                    var now = toTime(event);
                    brush.setAttribute('x', x(Math.min(start, now)));
                    brush.setAttribute('width', Math.abs(x(now) - x(start)));
                }
            });
            overlay.addEventListener('mouseup', function (event) {
                if (start !== null) {
                    var end = toTime(event);
                    if (Math.abs(end - start) > span / 100) {
                        options.onSelect(Math.min(start, end), Math.max(start, end));
                    } else {
                        brush.style.display = 'none';
                    }
                    start = null;
                }
            });
        }

        var all = [];
        plots.forEach(function (p) { p.series.forEach(function (s) { all.push({name: s.name, colour: s.colour, dash: s.dash}); }); });
        if (all.length >= 2 && !options.noLegend) {
            holder.appendChild(legend(all));
        }

        return holder;
    }

    function timeRows(times, plots) {
        var head = [word('time')];
        plots.forEach(function (p) { p.series.forEach(function (s) { head.push(s.name); }); });
        var rows = [head];
        times.forEach(function (t, i) {
            var row = [new Date(t * 1000).toISOString()];
            plots.forEach(function (p) { p.series.forEach(function (s) { row.push(s.values[i] === null || s.values[i] === undefined ? '' : s.values[i]); }); });
            rows.push(row);
        });
        return rows;
    }

    function donut(segments, options) {
        options = options || {};
        var size = options.size || 160;
        var r = size / 2 - 8;
        var thick = options.thick || 22;
        var total = segments.reduce(function (a, s) { return a + s.value; }, 0);
        var node = svg('svg', {'class': 'aw-donut', width: size, height: size, viewBox: '0 0 ' + size + ' ' + size, role: 'img', 'aria-label': options.label || ''});
        var c = size / 2;
        node.appendChild(svg('circle', {cx: c, cy: c, r: r - thick / 2, style: 'fill: none; stroke: var(--line); stroke-width: ' + thick}));
        var angle = -Math.PI / 2;
        segments.forEach(function (s) {
            if (!total || !s.value) {
                return;
            }
            var a = s.value / total * Math.PI * 2;
            var gapA = segments.filter(function (x) { return x.value; }).length > 1 ? 0.03 : 0;
            var a0 = angle + gapA / 2;
            var a1 = angle + a - gapA / 2;
            var rr = r - thick / 2;
            var large = a1 - a0 > Math.PI ? 1 : 0;
            var d = a >= Math.PI * 2 - 0.001
                ? 'M' + (c + rr) + ' ' + c + ' A' + rr + ' ' + rr + ' 0 1 1 ' + (c - rr) + ' ' + c + ' A' + rr + ' ' + rr + ' 0 1 1 ' + (c + rr) + ' ' + c
                : 'M' + (c + rr * Math.cos(a0)) + ' ' + (c + rr * Math.sin(a0)) + ' A' + rr + ' ' + rr + ' 0 ' + large + ' 1 ' + (c + rr * Math.cos(a1)) + ' ' + (c + rr * Math.sin(a1));
            node.appendChild(svg('path', {d: d, style: 'fill: none; stroke: ' + s.colour + '; stroke-width: ' + thick}, [svg('title', {text: s.name + ': ' + fmt.num(s.value)})]));
            angle += a;
        });
        node.appendChild(svg('text', {x: c, y: c + 4, 'text-anchor': 'middle', 'class': 'aw-donut-total', text: options.center !== undefined ? options.center : fmt.num(total)}));
        if (options.sub) {
            node.appendChild(svg('text', {x: c, y: c + 22, 'text-anchor': 'middle', 'class': 'aw-axis', text: options.sub}));
        }
        return node;
    }

    function donutWidget(segments, options) {
        segments = segments.filter(function (s) { return s.value > 0; });
        if (segments.length > 6) {
            var rest = segments.slice(5).reduce(function (a, s) { return a + s.value; }, 0);
            segments = segments.slice(0, 5).concat([{name: word('other'), value: rest, colour: 'var(--unknown)'}]);
        }
        var total = segments.reduce(function (a, s) { return a + s.value; }, 0);
        if (!total) {
            return null;
        }
        return {
            node: el('div', {'class': 'aw-donut-wrap'}, [donut(segments, options), legend(segments.map(function (s) { return {name: s.name, colour: s.colour, state: s.state, value: fmt.num(s.value)}; }))]),
            rows: [[word('name'), word('count')]].concat(segments.map(function (s) { return [s.name, s.value]; })),
            svg: true
        };
    }

    function stateSegments(map, order) {
        return order.filter(function (k) { return map[k] !== undefined; }).map(function (k) {
            return {name: word(k), value: +map[k] || 0, colour: 'var(--' + stateKey(k) + ')', state: k};
        });
    }

    function bars(items, options) {
        options = options || {};
        var f = options.fmt || fmt.num;
        if (!items.length) {
            return null;
        }
        var max = Math.max.apply(null, items.map(function (i) { return i.value; }).concat([options.max || 0])) || 1;
        if (options.vertical) {
            var box = el('div', {'class': 'aw-vbars'});
            items.forEach(function (item, i) {
                box.appendChild(el('div', {'class': 'aw-vbar', title: item.name + ': ' + f(item.value)}, [
                    el('span', {'class': 'aw-vbar-value', text: f(item.value)}),
                    el('span', {'class': 'aw-vbar-track'}, [el('span', {'class': 'aw-vbar-fill', style: 'height: ' + (item.value / max * 100) + '%; background: ' + (item.colour || series(0))})]),
                    item.link ? el('a', {'class': 'aw-vbar-label', href: item.link, text: item.name}) : el('span', {'class': 'aw-vbar-label', text: item.name})
                ]));
            });
            return box;
        }
        return el('ol', {'class': 'aw-bars'}, items.map(function (item) {
            return el('li', {}, [
                el('span', {'class': 'aw-bar-label'}, [item.link ? el('a', {href: item.link, text: item.name}) : el('span', {text: item.name})]),
                el('span', {'class': 'aw-bar-track'}, [el('span', {'class': 'aw-bar-fill', style: 'width: ' + Math.max(1, item.value / max * 100) + '%; background: ' + (item.colour || series(0))})]),
                el('span', {'class': 'aw-bar-value', text: f(item.value)})
            ]);
        }));
    }

    // ------------------------------------------------------------------ renderers
    // each returns {node, rows, svg} or null for the empty state

    var R = {};

    R.W01 = function (w, d) {
        var value = get(d, w.opt.path);
        if (value === null || value === undefined) {
            return null;
        }
        var unit = w.opt.unit || '';
        return {
            node: el('div', {'class': 'aw-number'}, [el('span', {'class': 'aw-big', text: (unit === '%' ? fmt.pct(value, 2).replace('%', '') : fmt.num(value))}), unit ? el('span', {'class': 'aw-unit', text: unit}) : null]),
            rows: [[w.title], [value]]
        };
    };

    R.W02 = function (w, d) {
        var value = w.opt.path === 'apps_failing'
            ? (d || []).reduce(function (a, app) { return a + (app.count - app.ok); }, 0)
            : get(d, w.opt.path);
        if (value === null || value === undefined) {
            return null;
        }
        var key = value > 0 ? stateKey(w.opt.state || 'warning') : 'neutral';
        w.el.setAttribute('data-fill', key);
        var node = el('div', {'class': 'aw-filled'}, [
            el('span', {'class': 'aw-big', text: fmt.num(value)}),
            value > 0 ? el('span', {'class': 'aw-filled-state'}, [sign(w.opt.state || 'warning'), el('span', {text: word({crit: 'critical', warn: 'warning'}[w.opt.state] || w.opt.state || 'warning')})])
                : el('span', {'class': 'aw-filled-state'}, [sign('ok'), el('span', {text: word('ok')})])
        ]);
        return {node: node, rows: [[w.title], [value]]};
    };

    R.W03 = function (w, d) {
        var c;
        if (w.opt.category === 'all') {
            c = {total: 0, up: 0};
            Object.keys(d).forEach(function (k) { c.total += d[k].total; c.up += d[k].up; });
            c.health = c.total ? Math.round(c.up / c.total * 1000) / 10 : null;
        } else {
            c = d[w.opt.category];
        }
        if (!c || !c.total) {
            return {node: msg(word('devices') + ': 0', 'empty'), rows: [[w.title, word('health')], ['', '']]};
        }
        var p = c.health;
        var size = 150;
        var r = 58;
        var cx = size / 2;
        var cy = 78;
        var node = svg('svg', {'class': 'aw-gauge', viewBox: '0 0 ' + size + ' 96', width: '100%', role: 'img', 'aria-label': w.title + ' ' + fmt.pct(p)});
        var arc = function (from, to, colour, width) {
            var a0 = Math.PI + from / 100 * Math.PI;
            var a1 = Math.PI + to / 100 * Math.PI;
            return svg('path', {d: 'M' + (cx + r * Math.cos(a0)) + ' ' + (cy + r * Math.sin(a0)) + ' A' + r + ' ' + r + ' 0 0 1 ' + (cx + r * Math.cos(a1)) + ' ' + (cy + r * Math.sin(a1)), style: 'fill: none; stroke: ' + colour + '; stroke-width: ' + width + '; stroke-linecap: butt'});
        };
        // the five steps as a thin scale, the value as a thick arc
        [[0, 50, 'crit'], [50, 70, 'major'], [70, 85, 'warn'], [85, 95, 'info'], [95, 100, 'ok']].forEach(function (s) {
            node.appendChild(arc(s[0] + 0.6, s[1] - 0.6, 'var(--' + s[2] + ')', 3));
        });
        node.appendChild(arc(0, 100, 'var(--line)', 12));
        if (p > 0) {
            node.appendChild(arc(0, Math.min(100, p), 'var(--' + step(p) + ')', 12));
        }
        node.appendChild(svg('text', {x: cx, y: cy - 6, 'text-anchor': 'middle', 'class': 'aw-gauge-value', text: fmt.pct(p)}));
        node.appendChild(svg('text', {x: cx, y: cy + 14, 'text-anchor': 'middle', 'class': 'aw-axis', text: c.up + ' / ' + c.total + ' ' + word('up').toLowerCase()}));
        return {node: el('div', {'class': 'aw-gauge-wrap'}, [node, badge(step(p) === 'ok' ? 'good' : step(p) === 'crit' || step(p) === 'major' ? 'poor' : 'fair')]), rows: [[w.title, word('health'), word('up'), word('total')], [w.title, p, c.up, c.total]], svg: true};
    };

    R.W04 = function (w, d) {
        var segments;
        if (w.opt.of === 'device_states') {
            segments = stateSegments(d.devices, ['up', 'down', 'disabled', 'ignored']);
        } else if (w.opt.of === 'sensors') {
            segments = [{name: word('ok'), value: d.sensors.total - d.sensors.alerting, colour: 'var(--ok)', state: 'ok'}, {name: word('over limit'), value: d.sensors.alerting, colour: 'var(--crit)', state: 'critical'}];
        } else {
            var counts = {};
            d.forEach(function (dev) { counts[dev.category] = (counts[dev.category] || 0) + 1; });
            segments = Object.keys(counts).sort(function (a, b) { return counts[b] - counts[a]; }).map(function (k, i) { return {name: word(k), value: counts[k], colour: series(i)}; });
        }
        return donutWidget(segments, {label: w.title});
    };

    R.W21 = function (w, d) {
        var result = donutWidget(stateSegments(d.alerts, ['critical', 'warning', 'ok']), {label: w.title, sub: d.alerts.acknowledged ? d.alerts.acknowledged + ' ' + word('acknowledged').toLowerCase() : null});
        return result || {node: el('div', {'class': 'aw-donut-wrap'}, [donut([], {center: '0'}), msg(T.state.all_clear, 'empty')]), rows: [[word('severity'), word('count')]]};
    };

    R.W05 = function (w, d) {
        var range = state.range;
        var cards = ['critical', 'warning'].map(function (sev) {
            var values = d.points.map(function (p) { return p.opened[sev] || 0; });
            var total = values.reduce(function (a, b) { return a + b; }, 0);
            return {sev: sev, total: total, values: values, active: d.points.length ? d.points[d.points.length - 1][sev] : 0};
        });
        return {
            node: el('div', {'class': 'aw-sevcards'}, cards.map(function (c) {
                return el('div', {'class': 'aw-sevcard aw-sev-' + stateKey(c.sev)}, [
                    badge(c.sev), el('span', {'class': 'aw-big', text: fmt.num(c.total)}),
                    el('span', {'class': 'aw-sub', text: word('new') + ' · ' + range + ' · ' + c.active + ' ' + word('devices').toLowerCase()}),
                    spark(c.values, 'var(--' + stateKey(c.sev) + ')', 140, 26)
                ]);
            })),
            rows: [[word('severity'), word('new'), word('devices')]].concat(cards.map(function (c) { return [word(c.sev), c.total, c.active]; })),
            svg: false
        };
    };

    R.W06 = function (w, d) {
        if (!d.length) {
            return {node: msg(T.state.all_clear, 'empty'), rows: [[word('issue'), word('affected'), word('new')]]};
        }
        var rows = [[word('issue'), word('affected'), word('new')]].concat(d.map(function (i) { return [word(i.name), i.affected, i.new === null ? '—' : '+' + i.new]; }));
        return {
            node: table([[word('issue'), word('affected'), word('new')]].concat(d.map(function (i) { return [el('span', {}, [sign(i.severity), ' ', word(i.name)]), fmt.num(i.affected), i.new === null ? '—' : '+' + i.new]; }))),
            rows: rows
        };
    };

    R.W07 = function (w, d) {
        if (!d.length) {
            return null;
        }
        var cats = ['network', 'wireless', 'firewall', 'server', 'storage', 'power', 'other'].filter(function (c) { return d.some(function (s) { return s.categories[c]; }); });
        var rows = [[word('site')].concat(cats.map(word)).concat([word('health')])];
        var body = d.map(function (s) {
            return [s.name || word('no_site')].concat(cats.map(function (c) { return s.categories[c] ? s.categories[c].health : null; })).concat([s.health]);
        });
        var node = el('div', {'class': 'aw-table-wrap'}, [el('table', {'class': 'aw-heat'}, [
            el('thead', {}, [el('tr', {}, rows[0].map(function (h) { return el('th', {scope: 'col', text: h}); }))]),
            el('tbody', {}, body.map(function (r) {
                return el('tr', {}, r.map(function (v, i) {
                    if (i === 0) {
                        return el('th', {scope: 'row', text: v});
                    }
                    if (v === null) {
                        return el('td', {'class': 'aw-heat-none', text: '—'});
                    }
                    return el('td', {'class': 'aw-heat-cell', 'data-step': step(v), title: fmt.pct(v), text: fmt.pct(v)});
                }));
            }))
        ])]);
        return {node: node, rows: rows.concat(body)};
    };

    R.sitescore = function (w, d) {
        if (!d.length) {
            return null;
        }
        var head = [word('site'), word('devices'), word('up'), word('down'), word('alerts'), word('score')];
        return {
            node: table([head].concat(d.map(function (s) {
                return [s.name || word('no_site'), s.total, s.up, s.down ? el('span', {}, [sign('down'), ' ' + s.down]) : '0', s.alerts,
                    s.score === null ? '—' : el('span', {'class': 'aw-limit'}, [el('span', {'class': 'aw-limit-track'}, [el('span', {'class': 'aw-limit-fill', 'data-step': step(s.score), style: 'width: ' + s.score + '%'})]), el('strong', {text: String(s.score)})])];
            }))),
            rows: [head].concat(d.map(function (s) { return [s.name, s.total, s.up, s.down, s.alerts, s.score]; }))
        };
    };

    R.W08 = function (w, d) {
        if (!d.points.length) {
            return null;
        }
        var times = d.points.map(function (p) { return p.t; });
        var plots = [
            {series: [{name: word('score'), values: d.points.map(function (p) { return p.score; }), colour: series(0)}], fmt: function (v) { return Math.round(v); }, max: 100, height: 150},
            {series: [
                {name: word('critical'), values: d.points.map(function (p) { return p.critical; }), colour: 'var(--crit)'},
                {name: word('warning'), values: d.points.map(function (p) { return p.warning; }), colour: 'var(--warn)'}
            ], kind: 'bars', height: 90, integer: true, fmt: function (v) { return Math.round(v); }}
        ];
        var note = el('p', {'class': 'aw-sub aw-select-note', 'aria-live': 'polite'});
        var box = el('div', {});
        var holder = el('div', {}, [box, note]);
        w.draw = function () {
            box.textContent = '';
            box.appendChild(timeChart(box, times, plots, {
                label: w.title,
                onSelect: function (from, to) {
                    var inside = d.points.filter(function (p) { return p.t >= from && p.t <= to; });
                    var worst = Math.max.apply(null, inside.map(function (p) { return p.critical + p.warning; }).concat([0]));
                    var low = Math.min.apply(null, inside.map(function (p) { return p.score; }).concat([100]));
                    note.textContent = word('selected') + ': ' + fmt.date(from) + ' – ' + fmt.date(to) + ' · ' + word('score') + ' ≥ ' + low + ' · ' + word('affected') + ' ≤ ' + worst;
                }
            }));
        };
        return {node: holder, rows: timeRows(times, plots), svg: true, after: function () { w.draw(); }};
    };

    R.W09 = function (w, d) {
        if (!d.length) {
            return null;
        }
        var width = 600;
        var rowH = 14;
        var node = svg('svg', {'class': 'aw-ribbon', viewBox: '0 0 ' + width + ' ' + (rowH * 3 + 22), width: '100%', role: 'img', 'aria-label': w.title});
        var rowsOrder = ['poor', 'fair', 'good'];
        var tick = width / d.length;
        rowsOrder.forEach(function (r, i) {
            node.appendChild(svg('rect', {x: 0, y: i * rowH + 1, width: width, height: rowH - 2, style: 'fill: var(--line); fill-opacity: .35'}));
        });
        d.forEach(function (p, i) {
            var row = rowsOrder.indexOf(p.state);
            node.appendChild(svg('rect', {x: i * tick, y: row * rowH + 1, width: Math.max(1, tick - (tick > 3 ? 1 : 0)), height: rowH - 2, style: 'fill: var(--' + stateKey(p.state) + ')'}, [svg('title', {text: fmt.time(p.t) + ' ' + word(p.state)})]));
        });
        node.appendChild(svg('text', {x: 0, y: rowH * 3 + 16, 'class': 'aw-axis', text: fmt.time(d[0].t)}));
        node.appendChild(svg('text', {x: width, y: rowH * 3 + 16, 'class': 'aw-axis', 'text-anchor': 'end', text: fmt.time(d[d.length - 1].t)}));
        var counts = {good: 0, fair: 0, poor: 0};
        d.forEach(function (p) { counts[p.state]++; });
        return {
            node: el('div', {}, [node, legend(rowsOrder.map(function (r) { return {name: word(r), state: r, value: Math.round(counts[r] / d.length * 100) + '%'}; }))]),
            rows: [[word('time'), word('health')]].concat(d.map(function (p) { return [new Date(p.t * 1000).toISOString(), p.state]; })),
            svg: true
        };
    };

    R.W10 = function (w, d) {
        if (!d.length) {
            return null;
        }
        var all = {name: word('all'), total: 0, up: 0, down: 0, alerts: 0, critical: 0, affected: 0};
        d.forEach(function (s) { ['total', 'up', 'down', 'alerts', 'critical', 'affected'].forEach(function (k) { all[k] += s[k] || 0; }); });
        all.health = all.total ? Math.round(all.up / all.total * 1000) / 10 : null;
        all.score = all.total ? Math.round(100 * (1 - all.affected / all.total)) : null;
        var sites = [all].concat(d);
        var selected = Math.min(w.selected || 0, sites.length - 1);
        var site = sites[selected];
        var select = el('select', {'class': 'form-control input-sm', 'aria-label': word('site'), onchange: function () { w.selected = +select.value; w.render(); }},
            sites.map(function (s, i) { return el('option', {value: i, text: s.name || word('no_site'), selected: i === selected}); }));
        var size = 300;
        var c = size / 2;
        var node = svg('svg', {'class': 'aw-orbit', viewBox: '0 0 ' + size + ' ' + size, width: '100%', role: 'img', 'aria-label': w.title});
        node.appendChild(svg('circle', {cx: c, cy: c, r: 100, style: 'fill: none; stroke: var(--line); stroke-dasharray: 3 5'}));
        node.appendChild(svg('circle', {cx: c, cy: c, r: 44, style: 'fill: var(--' + step(site.score) + '); fill-opacity: .14; stroke: var(--' + step(site.score) + '); stroke-width: 2'}));
        node.appendChild(svg('text', {x: c, y: c - 2, 'text-anchor': 'middle', 'class': 'aw-orbit-value', text: site.score === null ? '—' : String(site.score)}));
        node.appendChild(svg('text', {x: c, y: c + 16, 'text-anchor': 'middle', 'class': 'aw-axis', text: word('score')}));
        var subjects = [
            {name: word('devices'), value: site.total, state: site.total ? 'ok' : 'unknown'},
            {name: word('up'), value: site.up, state: 'ok'},
            {name: word('down'), value: site.down, state: site.down ? 'down' : 'ok'},
            {name: word('alerts'), value: site.alerts, state: site.alerts ? 'warning' : 'ok'},
            {name: word('critical'), value: site.critical, state: site.critical ? 'critical' : 'ok'}
        ];
        subjects.forEach(function (s, i) {
            var a = -Math.PI / 2 + i * Math.PI * 2 / subjects.length;
            var sx = c + 100 * Math.cos(a);
            var sy = c + 100 * Math.sin(a);
            node.appendChild(svg('circle', {cx: sx, cy: sy, r: 26, style: 'fill: var(--card); stroke: var(--' + stateKey(s.state) + '); stroke-width: 3'}));
            node.appendChild(svg('text', {x: sx, y: sy + 5, 'text-anchor': 'middle', 'class': 'aw-orbit-count', text: fmt.num(s.value)}));
            node.appendChild(svg('text', {x: sx, y: sy + 42, 'text-anchor': 'middle', 'class': 'aw-axis', text: s.name}));
        });
        return {node: el('div', {'class': 'aw-orbit-wrap'}, [select, node]), rows: [[word('name'), word('count')]].concat(subjects.map(function (s) { return [s.name, s.value]; })), svg: true};
    };

    R.W11 = function (w, d) {
        if (!d.length) {
            return null;
        }
        var worst = function (states) {
            var order = ['down', 'critical', 'warning', 'up', 'disabled', 'ignored'];
            return states.sort(function (a, b) { return order.indexOf(a) - order.indexOf(b); })[0] || 'unknown';
        };
        var tree = {name: word('all'), children: {}};
        d.forEach(function (dev) {
            var site = tree.children[dev.site || ''] = tree.children[dev.site || ''] || {name: dev.site || word('no_site'), children: {}};
            var cat = site.children[dev.category] = site.children[dev.category] || {name: word(dev.category), children: {}};
            cat.children[dev.id] = {name: dev.name, state: dev.state, id: dev.id};
        });
        var finish = function (n) {
            var kids = n.children ? Object.keys(n.children).map(function (k) { return finish(n.children[k]); }) : [];
            n.list = kids;
            n.count = kids.length ? kids.reduce(function (a, k) { return a + k.count; }, 0) : 1;
            n.state = n.state || worst(kids.map(function (k) { return k.state; }));
            return n;
        };
        finish(tree);
        var focus = w.focus || [];
        var node0 = tree;
        focus.forEach(function (name) { node0 = (node0.list || []).filter(function (k) { return k.name === name; })[0] || node0; });
        var size = 300;
        var c = size / 2;
        var view = svg('svg', {'class': 'aw-sunburst', viewBox: '0 0 ' + size + ' ' + size, width: '100%', role: 'img', 'aria-label': w.title});
        var ring = function (nodes, depth, a0, a1, path) {
            if (depth > 3) {
                return;
            }
            var total = nodes.reduce(function (a, n) { return a + n.count; }, 0);
            var angle = a0;
            nodes.forEach(function (n) {
                var a = (a1 - a0) * n.count / total;
                var r0 = 34 + (depth - 1) * 38;
                var r1 = r0 + 34;
                var s = angle + 0.01;
                var e = angle + a - 0.01;
                if (e > s) {
                    var large = e - s > Math.PI ? 1 : 0;
                    var p = 'M' + (c + r0 * Math.cos(s)) + ' ' + (c + r0 * Math.sin(s)) + 'L' + (c + r1 * Math.cos(s)) + ' ' + (c + r1 * Math.sin(s)) +
                        'A' + r1 + ' ' + r1 + ' 0 ' + large + ' 1 ' + (c + r1 * Math.cos(e)) + ' ' + (c + r1 * Math.sin(e)) +
                        'L' + (c + r0 * Math.cos(e)) + ' ' + (c + r0 * Math.sin(e)) + 'A' + r0 + ' ' + r0 + ' 0 ' + large + ' 0 ' + (c + r0 * Math.cos(s)) + ' ' + (c + r0 * Math.sin(s)) + 'Z';
                    var seg = svg('path', {d: p, 'class': 'aw-sun-seg', tabindex: '0', role: 'button', style: 'fill: var(--' + stateKey(n.state) + '); fill-opacity: ' + (1 - (depth - 1) * 0.18) + '; stroke: var(--card); stroke-width: 1'}, [svg('title', {text: n.name + ' · ' + n.count + ' · ' + word(n.state)})]);
                    var go = function () {
                        if (n.id) {
                            window.location.href = cfg.urls.device + encodeURIComponent(n.id);
                        } else {
                            w.focus = path.concat([n.name]);
                            w.render();
                        }
                    };
                    seg.addEventListener('click', go);
                    seg.addEventListener('keydown', function (event) { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); go(); } });
                    view.appendChild(seg);
                }
                if (n.list && n.list.length) {
                    ring(n.list, depth + 1, angle, angle + a, path.concat([n.name]));
                }
                angle += a;
            });
        };
        ring(node0.list, 1, -Math.PI / 2, Math.PI * 1.5, focus);
        var centre = svg('circle', {cx: c, cy: c, r: 30, tabindex: '0', role: 'button', style: 'fill: var(--card); stroke: var(--line); cursor: pointer'}, [svg('title', {text: '↑'})]);
        var up = function () { w.focus = focus.slice(0, -1); w.render(); };
        centre.addEventListener('click', up);
        centre.addEventListener('keydown', function (event) { if (event.key === 'Enter') { up(); } });
        view.appendChild(centre);
        view.appendChild(svg('text', {x: c, y: c + 4, 'text-anchor': 'middle', 'class': 'aw-orbit-count', style: 'pointer-events: none', text: fmt.num(node0.count)}));
        return {
            node: el('div', {}, [el('p', {'class': 'aw-sub', text: [word('all')].concat(focus).join(' › ')}), view, legend(['up', 'warning', 'critical', 'down', 'disabled'].map(function (s) { return {name: word(s), state: s}; }))]),
            rows: [[word('site'), word('type'), word('device'), word('health')]].concat(d.map(function (dev) { return [dev.site, dev.category, dev.name, dev.state]; })),
            svg: true
        };
    };

    R.W12 = function (w, d) {
        if (!d.length) {
            return null;
        }
        var list = el('div', {'class': 'aw-levels'}, d.map(function (r) {
            var total = r.causes.reduce(function (a, c) { return a + c.count; }, 0);
            return el('div', {'class': 'aw-level'}, [
                el('span', {'class': 'aw-level-name', text: word(r.metric)}),
                el('span', {'class': 'aw-level-pct', 'data-step': step(r.percent), text: r.percent === null ? '—' : fmt.pct(r.percent, r.percent >= 99.95 ? 0 : 2)}),
                el('span', {'class': 'aw-level-spark'}, [r.spark ? spark(r.spark, series(0), 160, 26) : el('span', {'class': 'aw-sub', text: r.total === null ? '' : fmt.num(r.good) + ' / ' + fmt.num(r.total)})]),
                el('span', {'class': 'aw-level-causes'}, r.causes.length ? r.causes.slice(0, 4).map(function (c, i) {
                    return el('span', {'class': 'aw-cause', title: word(c.name) + ': ' + c.count}, [el('span', {'class': 'aw-swatch', style: 'background: ' + series(i + 1)}), word(c.name) + ' ' + (total ? Math.round(c.count / total * 100) : 0) + '%']);
                }) : [el('span', {'class': 'aw-sub', text: '—'})])
            ]);
        }));
        return {node: list, rows: [[word('name'), '%', word('count'), word('total')]].concat(d.map(function (r) { return [word(r.metric), r.percent, r.good, r.total]; }))};
    };

    R.W13 = function (w, d) {
        var times = d.days.map(function (p) { return p.t; });
        var plots = [
            {series: [{name: word('end_devices'), values: d.days.map(function (p) { return p.count; }), colour: series(0)}], integer: true, fmt: function (v) { return Math.round(v); }, height: 150},
            {series: [{name: word('new'), values: d.days.map(function (p) { return p.new; }), colour: series(1)}, {name: word('changes'), values: d.days.map(function (p) { return p.moves; }), colour: series(2)}], kind: 'bars', integer: true, fmt: function (v) { return Math.round(v); }, height: 70}
        ];
        var box = el('div', {});
        w.draw = function () { box.textContent = ''; box.appendChild(timeChart(box, times, plots, {label: w.title})); };
        return {
            node: el('div', {}, [el('p', {'class': 'aw-sub', text: fmt.num(d.total) + ' ' + word('total').toLowerCase() + ' · ' + fmt.num(d.active) + ' ' + word('now').toLowerCase()}), box]),
            rows: timeRows(times, plots), svg: true, after: function () { w.draw(); }
        };
    };

    R.W14 = function (w, d) {
        var axes = ['availability', 'devices_up', 'ports_up', 'alert_free', 'services_ok', 'sensors_ok'].map(function (m) {
            var row = d.filter(function (r) { return r.metric === m; })[0];
            return {name: word(m), value: row ? row.percent : null};
        });
        var known = axes.filter(function (a) { return a.value !== null; });
        if (!known.length) {
            return null;
        }
        var score = Math.round(known.reduce(function (a, b) { return a + b.value; }, 0) / known.length);
        var size = 260;
        var c = size / 2;
        var r = 82;
        var node = svg('svg', {'class': 'aw-radar', viewBox: '-70 0 ' + (size + 140) + ' ' + size, width: '100%', role: 'img', 'aria-label': w.title + ' ' + score});
        [0.25, 0.5, 0.75, 1].forEach(function (f) {
            node.appendChild(svg('polygon', {points: axes.map(function (a, i) { var an = -Math.PI / 2 + i * Math.PI / 3; return (c + r * f * Math.cos(an)) + ',' + (c + r * f * Math.sin(an)); }).join(' '), 'class': 'aw-grid', style: 'fill: none'}));
        });
        axes.forEach(function (a, i) {
            var an = -Math.PI / 2 + i * Math.PI / 3;
            node.appendChild(svg('line', {x1: c, y1: c, x2: c + r * Math.cos(an), y2: c + r * Math.sin(an), 'class': 'aw-grid'}));
            node.appendChild(svg('text', {x: c + (r + 18) * Math.cos(an), y: c + (r + 18) * Math.sin(an) + 4, 'text-anchor': Math.abs(Math.cos(an)) < 0.2 ? 'middle' : Math.cos(an) > 0 ? 'start' : 'end', 'class': 'aw-axis', text: a.name + (a.value === null ? ' —' : '')}));
        });
        node.appendChild(svg('polygon', {points: axes.map(function (a, i) { var an = -Math.PI / 2 + i * Math.PI / 3; var v = (a.value || 0) / 100; return (c + r * v * Math.cos(an)) + ',' + (c + r * v * Math.sin(an)); }).join(' '), style: 'fill: ' + series(0) + '; fill-opacity: .1; stroke: ' + series(0) + '; stroke-width: 2'}));
        node.appendChild(svg('text', {x: c, y: c + 7, 'text-anchor': 'middle', 'class': 'aw-gauge-value', text: String(score)}));
        return {node: node, rows: [[word('name'), '%']].concat(axes.map(function (a) { return [a.name, a.value]; })), svg: true};
    };

    R.W15 = function (w, d) {
        var counts = {};
        if (w.opt.of === 'endpoint_types') {
            counts = d.types;
        } else {
            d.forEach(function (dev) { var k = dev.os || word('other'); counts[k] = (counts[k] || 0) + 1; });
        }
        var keys = Object.keys(counts).sort(function (a, b) { return counts[b] - counts[a]; }).slice(0, 8);
        if (!keys.length) {
            return null;
        }
        var max = counts[keys[0]];
        return {
            node: el('div', {'class': 'aw-bubbles'}, keys.map(function (k, i) {
                var size = Math.round(34 + Math.sqrt(counts[k] / max) * 62);
                return el('div', {'class': 'aw-bubble', title: word(k) + ': ' + counts[k], style: 'width: ' + size + 'px; height: ' + size + 'px; --bubble: ' + series(i)}, [el('strong', {text: fmt.num(counts[k])}), el('span', {text: word(k)})]);
            })),
            rows: [[word('type'), word('count')]].concat(keys.map(function (k) { return [k, counts[k]]; }))
        };
    };

    R.W16 = function (w, d) {
        var summary = d.summary;
        if (!summary) {
            return null;
        }
        var apps = d.apps ? d.apps.reduce(function (a, x) { return a + x.count; }, 0) : null;
        var layers = [
            {name: word('apps'), value: apps, state: d.apps && d.apps.some(function (x) { return x.ok < x.count; }) ? 'warning' : 'ok', colour: series(2)},
            {name: word('users'), value: summary.endpoints, state: 'ok', colour: series(1)},
            {name: word('network'), value: summary.devices.total, state: summary.devices.down ? 'down' : 'ok', colour: series(0)}
        ];
        return {
            node: el('div', {'class': 'aw-layers'}, layers.map(function (l, i) {
                var dots = [];
                for (var k = 0; k < Math.min(24, l.value || 0); k++) {
                    dots.push(el('span', {'class': 'aw-layer-dot', style: 'background: ' + l.colour}));
                }
                return el('div', {'class': 'aw-layer', style: '--layer: ' + i}, [
                    el('div', {'class': 'aw-layer-plane', style: 'border-color: ' + l.colour}, [el('span', {'class': 'aw-layer-dots'}, dots)]),
                    el('div', {'class': 'aw-layer-label'}, [sign(l.state), el('strong', {text: l.value === null ? '—' : fmt.num(l.value)}), el('span', {text: l.name})])
                ]);
            })),
            rows: [[word('name'), word('count')]].concat(layers.map(function (l) { return [l.name, l.value]; }))
        };
    };

    R.W17 = function (w, d) {
        var list = (d[w.opt.of] || []).slice(0, w.opt.limit || 10);
        if (!list.length) {
            return null;
        }
        var f = formatter(w.opt.of);
        var items = list.map(function (r) { return {name: r.name, value: r.value, link: cfg.urls.device + encodeURIComponent(r.id)}; });
        return {
            node: bars(items, {fmt: f, vertical: w.opt.vertical, max: ['cpu', 'memory', 'disk'].indexOf(w.opt.of) !== -1 ? 100 : 0}),
            rows: [[word('device'), word(w.opt.of)]].concat(list.map(function (r) { return [r.name, r.value]; }))
        };
    };

    R.W18 = function (w, d) {
        var sevs = ['critical', 'warning', 'ok'];
        var totals = d.points.map(function (p) { return sevs.reduce(function (a, s) { return a + (p.opened[s] || 0); }, 0); });
        if (!totals.some(function (t) { return t > 0; })) {
            return {node: msg(T.state.no_history, 'empty'), rows: [[word('time')]]};
        }
        var times = d.points.map(function (p) { return p.t; });
        var plots = [{series: sevs.map(function (s) {
            return {name: word(s), colour: 'var(--' + stateKey(s) + ')', values: d.points.map(function (p, i) { return totals[i] ? Math.round((p.opened[s] || 0) / totals[i] * 100) : null; })};
        }), kind: 'bars', max: 100, fmt: function (v) { return Math.round(v) + '%'; }, height: 180}];
        var box = el('div', {});
        w.draw = function () { box.textContent = ''; box.appendChild(timeChart(box, times, plots, {label: w.title})); };
        return {node: box, rows: timeRows(times, plots), svg: true, after: function () { w.draw(); }};
    };

    R.W19 = function (w, d) {
        var plots;
        if (w.opt.of === 'latency') {
            plots = [
                {series: [{name: word('latency'), values: d.latency || [], colour: series(0)}], fmt: fmt.ms, height: 140},
                {series: [{name: word('loss'), values: d.loss || [], colour: series(1)}], fmt: function (v) { return fmt.pct(v, 0); }, height: 80, max: Math.max(5, niceMax(Math.max.apply(null, (d.loss || []).filter(function (v) { return v !== null; }).concat([0]))))}
            ];
        } else {
            plots = [{series: [{name: word('in'), values: d['in'] || [], colour: series(0)}, {name: word('out'), values: d.out || [], colour: series(1)}], fmt: fmt.bits, height: 170}];
        }
        var box = el('div', {});
        w.draw = function () { box.textContent = ''; box.appendChild(timeChart(box, d.t, plots, {label: w.title})); };
        return {node: box, rows: timeRows(d.t, plots), svg: true, after: function () { w.draw(); }};
    };

    R.W20 = function (w, d) {
        if (!d.length) {
            return {node: el('div', {'class': 'aw-allclear'}, [sign('ok'), el('span', {text: T.state.all_clear})]), rows: [[word('severity'), word('device'), word('message'), word('age')]]};
        }
        var now = state.now || Date.now() / 1000;
        var compact = w.opt.compact;
        var head = compact ? [word('severity'), word('device'), word('age')] : [word('severity'), word('device'), word('message'), word('age'), word('owner'), ''];
        return {
            node: table([head].concat(d.map(function (a) {
                var row = [
                    el('span', {}, [sign(a.severity), ' ', word(a.severity), a.acknowledged ? el('span', {'class': 'aw-ack', text: ' · ' + word('acknowledged')}) : null]),
                    el('span', {}, [deviceLink(a.device_id, a.device), compact ? el('span', {'class': 'aw-sub aw-block', text: a.rule}) : null])
                ];
                if (!compact) {
                    row.push(a.rule);
                }
                row.push(fmt.age(now - a.since));
                if (!compact) {
                    row.push(a.note || '—');
                    row.push(el('a', {'class': 'btn btn-default btn-xs', href: cfg.urls.device + encodeURIComponent(a.device_id) + '/alerts', text: word('acknowledge')}));
                }
                return row;
            }))),
            rows: [[word('severity'), word('device'), word('message'), word('age'), word('acknowledged')]].concat(d.map(function (a) { return [a.severity, a.device, a.rule, Math.round(now - a.since), a.acknowledged ? 'yes' : 'no']; }))
        };
    };

    R.W22 = function (w) {
        if (!w.frame) {
            w.frame = el('iframe', {'class': 'aw-frame', src: cfg.urls.topology, title: w.title, loading: 'lazy'});
        }
        return {node: w.frame, rows: null, keep: true};
    };

    R.W26 = function (w, d) {
        if (!d.ports.length) {
            return null;
        }
        return {
            node: el('div', {}, [
                el('p', {'class': 'aw-sub'}, [deviceLink(d.device_id, d.device)]),
                el('div', {'class': 'aw-panel'}, d.ports.map(function (p, i) {
                    var tip = p.name + (p.alias ? ' · ' + p.alias : '') + ' · ' + word(p.state) + (p.speed ? ' · ' + fmt.bits(p.speed) : '') + (p.neighbour ? ' · ' + word('neighbour') + ': ' + p.neighbour : '') + (p.poe ? ' · ' + word('poe') : '');
                    return el('a', {'class': 'aw-port', href: cfg.urls.device + encodeURIComponent(d.device_id) + '/port/' + encodeURIComponent(p.id), title: tip, 'aria-label': tip, 'data-state': stateKey(p.state === 'error' ? 'major' : p.state)}, [
                        el('span', {text: String(i + 1)}), p.poe ? el('i', {'class': 'aw-poe', 'aria-hidden': 'true'}) : null
                    ]);
                })),
                legend([{name: word('up'), state: 'up'}, {name: word('down'), state: 'down'}, {name: word('disabled'), state: 'disabled'}, {name: word('error'), state: 'major'}])
            ]),
            rows: [[word('name'), word('health'), word('speed'), word('poe'), word('neighbour')]].concat(d.ports.map(function (p) { return [p.name, p.state, p.speed, p.poe ? 'yes' : 'no', p.neighbour || '']; }))
        };
    };

    R.W27 = function (w, d) {
        var keys = ['cpu', 'memory', 'disk'];
        if (!keys.some(function (k) { return d[k]; })) {
            return null;
        }
        return {
            node: el('div', {'class': 'aw-rings'}, keys.map(function (k) {
                var r = d[k];
                var v = r ? r.avg : null;
                var st = v === null ? 'unknown' : v >= r.crit ? 'critical' : v >= r.warn ? 'warning' : 'ok';
                return el('div', {'class': 'aw-ring'}, [
                    donut(v === null ? [] : [{name: word(k), value: v, colour: 'var(--' + stateKey(st) + ')'}, {name: '', value: 100 - v, colour: 'transparent'}], {size: 96, thick: 10, center: v === null ? '—' : Math.round(v) + '%', label: word(k)}),
                    el('strong', {text: word(k)}),
                    el('span', {'class': 'aw-sub', text: r ? 'max ' + fmt.pct(r.max, 0) : T.state.empty})
                ]);
            })),
            rows: [[word('name'), word('average'), 'max', word('limit')]].concat(keys.map(function (k) { return [word(k), d[k] ? d[k].avg : '', d[k] ? d[k].max : '', d[k] ? d[k].warn : '']; })),
            svg: false
        };
    };

    R.W28 = function (w, d) {
        var now = state.now || Date.now() / 1000;
        var value = function (r) {
            if (r.kind === 'time') {
                return r.value ? fmt.date(r.value) + ' (' + fmt.age(now - r.value) + ')' : '—';
            }
            if (r.kind === 'seconds') {
                return r.value + ' ' + word('seconds');
            }
            return typeof r.value === 'number' ? fmt.num(r.value) : String(r.value);
        };
        return {
            node: el('div', {}, [
                el('dl', {'class': 'aw-dl'}, [].concat.apply([], d.map(function (r) { return [el('dt', {text: word(r.label)}), el('dd', {text: value(r)})]; }))),
                el('div', {'class': 'aw-actions'}, [el('a', {'class': 'btn btn-default btn-xs', href: cfg.urls.validate, text: word('validate')}), el('a', {'class': 'btn btn-default btn-xs', href: cfg.urls.poller, text: word('poller')})])
            ]),
            rows: [[word('name'), word('value')]].concat(d.map(function (r) { return [word(r.label), value(r)]; }))
        };
    };

    R.W31 = function (w, d) {
        var groups = w.opt.of === 'groups' ? d.groups : d.map(function (s) { return {name: s.name || word('no_site'), devices: s.devices, count: s.devices.length}; });
        if (!groups.length) {
            return null;
        }
        return {
            node: el('div', {'class': 'aw-tree'}, groups.map(function (g, i) {
                var counts = {};
                g.devices.forEach(function (dev) { counts[dev.state] = (counts[dev.state] || 0) + 1; });
                return el('details', {open: i === 0 && groups.length < 4}, [
                    el('summary', {}, [el('span', {'class': 'aw-tree-name', text: g.name}), el('span', {'class': 'aw-tree-badges'}, Object.keys(counts).map(function (s) { return badge(s, String(counts[s])); }))]),
                    el('ul', {}, g.devices.map(function (dev) { return el('li', {}, [sign(dev.state), ' ', deviceLink(dev.id, dev.name)]); }))
                ]);
            })),
            rows: [[word('name'), word('device'), word('health')]].concat([].concat.apply([], groups.map(function (g) { return g.devices.map(function (dev) { return [g.name, dev.name, dev.state]; }); })))
        };
    };

    R.W32 = function (w, d) {
        var pills = [
            {state: 'up', count: d.devices.up, href: cfg.urls.devices + 'state=up'},
            {state: 'down', count: d.devices.down, href: cfg.urls.devices + 'state=down'},
            {state: 'disabled', count: d.devices.disabled, href: cfg.urls.devices + 'disabled=1'},
            {state: 'ignored', count: d.devices.ignored, href: cfg.urls.devices + 'ignore=1'},
            {state: 'critical', count: d.alerts.critical, href: cfg.urls.alerts},
            {state: 'warning', count: d.alerts.warning, href: cfg.urls.alerts},
            {state: 'acknowledged', count: d.alerts.acknowledged, href: cfg.urls.alerts}
        ];
        return {
            node: el('div', {'class': 'aw-pills'}, pills.map(function (p) {
                return el('a', {'class': 'aw-pill', href: p.href, 'data-state': stateKey(p.state)}, [sign(p.state), el('span', {text: word(p.state)}), el('strong', {text: fmt.num(p.count)})]);
            })),
            rows: [[word('health'), word('count')]].concat(pills.map(function (p) { return [p.state, p.count]; }))
        };
    };

    R.W33 = function (w, d) {
        if (!d.length) {
            return null;
        }
        var bar = function (s) {
            var lo = s.low !== null ? +s.low : Math.min(0, +s.value);
            var hi = s.high !== null ? +s.high : Math.max(+s.value * 1.25, 1);
            var range = hi - lo || 1;
            var pos = Math.max(0, Math.min(100, (s.value - lo) / range * 100));
            var st = (s.high !== null && s.value > s.high) || (s.low !== null && s.value < s.low) ? 'critical'
                : (s.high_warn !== null && s.value > s.high_warn) || (s.low_warn !== null && s.value < s.low_warn) ? 'warning' : 'ok';
            var marks = [];
            if (s.high_warn !== null) {
                marks.push(el('span', {'class': 'aw-limit-mark aw-limit-warn', style: 'left: ' + Math.max(0, Math.min(100, (s.high_warn - lo) / range * 100)) + '%'}));
            }
            return el('span', {'class': 'aw-limit', title: (s.low !== null ? s.low : '') + ' … ' + (s.high !== null ? s.high : '')}, [
                el('span', {'class': 'aw-limit-track'}, [el('span', {'class': 'aw-limit-fill', 'data-step': stateKey(st), style: 'width: ' + pos + '%'})].concat(marks)), sign(st)
            ]);
        };
        var head = [word('device'), word('name'), word('value'), word('limit')];
        return {
            node: table([head].concat(d.map(function (s) { return [deviceLink(s.device_id, s.device), s.name, fmt.num(Math.round(s.value * 100) / 100), bar(s)]; }))),
            rows: [[word('device'), word('name'), word('type'), word('value'), 'low', 'low warn', 'high warn', 'high']].concat(d.map(function (s) { return [s.device, s.name, s['class'], s.value, s.low, s.low_warn, s.high_warn, s.high]; }))
        };
    };

    R.W34 = function (w, d) {
        if (!d.length) {
            return null;
        }
        var counts = {};
        d.forEach(function (dev) { counts[dev.state] = (counts[dev.state] || 0) + 1; });
        // many devices: small squares without names, problems first, scrolling inside the card
        var compact = d.length > 120;
        var order = {down: 0, critical: 1, warning: 2, up: 3, disabled: 4, ignored: 5};
        var shown = compact ? d.slice().sort(function (a, b) { return (order[a.state] === undefined ? 9 : order[a.state]) - (order[b.state] === undefined ? 9 : order[b.state]); }) : d;
        return {
            node: el('div', {'class': 'aw-heatmap-wrap'}, [
                el('div', {'class': 'aw-tiles' + (compact ? ' aw-tiles-compact' : '')}, shown.map(function (dev) {
                    return el('a', {'class': 'aw-tile', href: cfg.urls.device + encodeURIComponent(dev.id), 'data-state': stateKey(dev.state), title: dev.name + ' · ' + word(dev.state), 'aria-label': dev.name + ' · ' + word(dev.state)}, compact ? [] : [objectIcon(dev.category, dev.state), el('span', {text: dev.name})]);
                })),
                donutWidget(stateSegments(counts, ['up', 'warning', 'critical', 'down', 'disabled', 'ignored']), {size: 120, thick: 14, label: w.title}).node
            ]),
            rows: [[word('device'), word('health')]].concat(d.map(function (dev) { return [dev.name, dev.state]; })),
            svg: false
        };
    };

    R.W35 = function (w, d) {
        if (!d.length) {
            return null;
        }
        var r = d.length > 200 ? 9 : d.length > 60 ? 14 : 22;
        var hw = Math.sqrt(3) * r;
        var width = Math.max(300, w.el.querySelector('.aw-body').clientWidth || 600);
        var perRow = Math.max(1, Math.floor((width - hw / 2) / hw));
        var rows = Math.ceil(d.length / perRow);
        var height = rows * r * 1.5 + r * 0.5 + 4;
        var node = svg('svg', {'class': 'aw-honey', viewBox: '0 0 ' + width + ' ' + height, width: '100%', role: 'img', 'aria-label': w.title});
        d.forEach(function (dev, i) {
            var row = Math.floor(i / perRow);
            var col = i % perRow;
            var cx = hw / 2 + col * hw + (row % 2 ? hw / 2 : 0) + 1;
            var cy = r + row * r * 1.5 + 1;
            var pts = [];
            for (var k = 0; k < 6; k++) {
                var a = Math.PI / 6 + k * Math.PI / 3;
                pts.push((cx + (r - 1) * Math.cos(a)).toFixed(1) + ',' + (cy + (r - 1) * Math.sin(a)).toFixed(1));
            }
            var link = svg('a', {href: cfg.urls.device + encodeURIComponent(dev.id)}, [svg('polygon', {points: pts.join(' '), style: 'fill: var(--' + stateKey(dev.state) + '); stroke: var(--card); stroke-width: 1.5'}, [svg('title', {text: dev.name + ' · ' + word(dev.state)})])]);
            node.appendChild(link);
        });
        var counts = {};
        d.forEach(function (dev) { counts[dev.state] = (counts[dev.state] || 0) + 1; });
        return {
            node: el('div', {}, [node, legend(Object.keys(counts).map(function (s) { return {name: word(s), state: s, value: fmt.num(counts[s])}; }))]),
            rows: [[word('device'), word('health')]].concat(d.map(function (dev) { return [dev.name, dev.state]; })),
            svg: true
        };
    };

    R.W36 = function (w, d) {
        var byId = {};
        d.forEach(function (dev) { byId[dev.id] = dev; });
        if (!w.pathUi) {
            var from = el('select', {'class': 'form-control input-sm', 'aria-label': word('from')});
            var to = el('select', {'class': 'form-control input-sm', 'aria-label': word('to')});
            var result = el('div', {'class': 'aw-path', 'aria-live': 'polite'});
            var form = el('form', {'class': 'aw-path-form'}, [el('label', {}, [word('from') + ' ', from]), el('label', {}, [word('to') + ' ', to]), el('button', {type: 'submit', 'class': 'btn btn-primary btn-sm', text: word('find')})]);
            w.pathUi = {node: el('div', {}, [form, result]), from: from, to: to, result: result, nodes: null};
            fetch(cfg.urls.topologyData, {headers: {Accept: 'application/json'}, credentials: 'same-origin'}).then(function (r) { return r.json(); }).then(function (graph) {
                w.pathUi.nodes = {};
                var devices = graph.nodes.filter(function (n) { return n.device_id; }).sort(function (a, b) { return String(a.label).localeCompare(String(b.label)); });
                graph.nodes.forEach(function (n) { w.pathUi.nodes[n.id] = n; });
                devices.forEach(function (n, i) {
                    from.appendChild(el('option', {value: n.id, text: n.label, selected: i === 0}));
                    to.appendChild(el('option', {value: n.id, text: n.label, selected: i === devices.length - 1}));
                });
            }).catch(function () { result.textContent = T.state.error; });
            form.addEventListener('submit', function (event) {
                event.preventDefault();
                result.textContent = T.state.loading;
                var url = cfg.urls.path + '?from=' + encodeURIComponent(from.value) + '&to=' + encodeURIComponent(to.value);
                fetch(url, {headers: {Accept: 'application/json'}, credentials: 'same-origin'}).then(function (r) { return r.json(); }).then(function (path) {
                    result.textContent = '';
                    w.pathRows = [[word('hops'), word('device'), word('latency'), word('loss')]];
                    if (!path.found || !path.nodes.length) {
                        result.appendChild(msg(word('no_path'), 'empty'));
                        return;
                    }
                    path.nodes.forEach(function (id, i) {
                        var n = w.pathUi.nodes[id] || {label: id};
                        var dev = n.device_id ? byId[n.device_id] : null;
                        if (i) {
                            result.appendChild(el('span', {'class': 'aw-hop-link', 'aria-hidden': 'true'}));
                        }
                        result.appendChild(el('div', {'class': 'aw-hop', 'data-state': stateKey(dev ? dev.state : 'unknown')}, [
                            el('span', {'class': 'aw-hop-n', text: String(i + 1)}),
                            objectIcon(n.type || (dev && dev.category), dev ? dev.state : 'unknown'),
                            dev ? deviceLink(dev.id, n.label) : el('strong', {text: n.label}),
                            el('span', {'class': 'aw-sub', text: word('latency') + ' ' + fmt.ms(dev ? dev.latency : null)}),
                            el('span', {'class': 'aw-sub', text: word('loss') + ' ' + (dev && dev.loss !== null ? fmt.pct(dev.loss, 0) : '—')})
                        ]));
                        w.pathRows.push([i + 1, n.label, dev ? dev.latency : '', dev ? dev.loss : '']);
                    });
                }).catch(function () { result.textContent = T.state.error; });
            });
        }
        return {node: w.pathUi.node, rows: w.pathRows || [[word('hops')]], keep: true};
    };

    R.W37 = function (w, d) {
        var delta = function (v) { return v === null ? '' : (v > 0 ? ' (+' + v + ')' : v < 0 ? ' (' + v + ')' : ''); };
        return {
            node: el('ol', {'class': 'aw-changes'}, d.map(function (c) {
                var changed = c.nodes_change || c.links_change;
                return el('li', {}, [sign(changed ? 'warning' : 'ok'), el('div', {}, [
                    el('strong', {text: fmt.date(c.time)}),
                    el('span', {'class': 'aw-sub aw-block', text: word('nodes') + ' ' + c.nodes + delta(c.nodes_change) + ' · ' + word('links') + ' ' + c.links + delta(c.links_change)})
                ])]);
            })),
            rows: [[word('time'), word('nodes'), word('links'), word('end_devices')]].concat(d.map(function (c) { return [new Date(c.time * 1000).toISOString(), c.nodes, c.links, c.endpoints]; }))
        };
    };

    R.W39 = function (w, d) {
        return {
            node: el('div', {}, [
                el('p', {'class': 'aw-number'}, [el('span', {'class': 'aw-big', text: d.average === null ? '—' : fmt.pct(d.average, 2)}), el('span', {'class': 'aw-unit', text: word('day')})]),
                el('div', {'class': 'aw-calendar', role: 'img', 'aria-label': word('outage_minutes')}, d.calendar.map(function (c) {
                    return el('span', {'data-state': c.minutes === 0 ? 'ok' : c.minutes < 60 ? 'warn' : 'crit', title: fmt.day(c.day) + ': ' + c.minutes + ' min'});
                })),
                el('ol', {'class': 'aw-bars aw-avail'}, d.devices.slice(0, 8).map(function (dev) {
                    return el('li', {}, [el('span', {'class': 'aw-bar-label'}, [deviceLink(dev.id, dev.name)]),
                        el('span', {'class': 'aw-bar-track'}, [el('span', {'class': 'aw-bar-fill', 'data-step': step(dev.day), style: 'width: ' + (dev.day || 0) + '%'})]),
                        el('span', {'class': 'aw-bar-value', text: fmt.pct(dev.day, 2)})]);
                }))
            ]),
            rows: [[word('device'), word('day'), word('week'), word('month')]].concat(d.devices.map(function (dev) { return [dev.name, dev.day, dev.week, dev.month]; }))
        };
    };

    R.W40 = function (w, d) {
        if (!w.events) {
            w.filter = '';
            w.source = '';
            var input = el('input', {type: 'search', 'class': 'form-control input-sm', placeholder: word('filter'), 'aria-label': word('filter'), oninput: function () { w.filter = input.value.toLowerCase(); w.render(); }});
            var source = el('select', {'class': 'form-control input-sm', 'aria-label': word('type'), onchange: function () { w.source = source.value; w.render(); }}, [
                el('option', {value: '', text: word('all')}), el('option', {value: 'event', text: T.titles.events}), el('option', {value: 'syslog', text: 'Syslog'})
            ]);
            var pause = el('button', {type: 'button', 'class': 'btn btn-default btn-sm', 'aria-pressed': 'false', text: word('pause'), onclick: function () {
                w.paused = !w.paused;
                pause.textContent = w.paused ? word('resume') : word('pause');
                pause.setAttribute('aria-pressed', w.paused ? 'true' : 'false');
                if (!w.paused) {
                    w.render();
                }
            }});
            w.events = {bar: el('div', {'class': 'aw-toolbar'}, [input, source, pause]), list: el('ol', {'class': 'aw-stream'})};
        }
        if (!w.paused) {
            w.shown = d;
        }
        var list = (w.shown || d).filter(function (e) {
            return (!w.source || e.source === w.source) && (!w.filter || (e.message + ' ' + e.device + ' ' + e.type).toLowerCase().indexOf(w.filter) !== -1);
        });
        var level = function (e) {
            if (e.source === 'syslog') {
                return e.severity <= 3 ? 'critical' : e.severity === 4 ? 'warning' : 'info';
            }
            return e.severity >= 5 ? 'critical' : e.severity === 4 ? 'warning' : e.severity === 1 ? 'ok' : 'info';
        };
        w.events.list.textContent = '';
        list.slice(0, 60).forEach(function (e) {
            w.events.list.appendChild(el('li', {}, [sign(level(e)), el('time', {text: fmt.date(e.time)}),
                e.device_id ? deviceLink(e.device_id, e.device) : el('span', {text: e.device || '—'}),
                el('span', {'class': 'aw-sub', text: e.type}), el('span', {'class': 'aw-stream-msg', text: e.message})]));
        });
        if (!list.length) {
            w.events.list.appendChild(el('li', {'class': 'aw-msg', text: word('nothing_found')}));
        }
        return {node: el('div', {}, [w.events.bar, w.events.list]), rows: [[word('time'), word('device'), word('type'), word('message')]].concat(list.map(function (e) { return [new Date(e.time * 1000).toISOString(), e.device, e.type, e.message]; })), keepNode: true};
    };

    R.W41 = function (w, d) {
        if (!w.ask) {
            var input = el('input', {type: 'search', 'class': 'form-control', placeholder: word('ask'), 'aria-label': word('ask')});
            var answers = el('div', {'class': 'aw-answers', 'aria-live': 'polite', hidden: true});
            var form = el('form', {'class': 'aw-ask', role: 'search'}, [input, el('button', {type: 'submit', 'class': 'btn btn-primary', text: word('search')})]);
            form.addEventListener('submit', function (event) {
                event.preventDefault();
                var q = input.value.trim().toLowerCase();
                answers.textContent = '';
                answers.hidden = !q;
                if (!q) {
                    return;
                }
                var data = w.data || {};
                var found = [];
                (data.devices || []).forEach(function (dev) {
                    if ((dev.name + ' ' + dev.site + ' ' + dev.os + ' ' + dev.type + ' ' + word(dev.state)).toLowerCase().indexOf(q) !== -1) {
                        found.push({text: dev.name + ' · ' + word(dev.state) + (dev.site ? ' · ' + dev.site : ''), href: cfg.urls.device + encodeURIComponent(dev.id), from: word('devices'), state: dev.state});
                    }
                });
                (data.sites || []).forEach(function (s) {
                    if ((s.name || '').toLowerCase().indexOf(q) !== -1) {
                        found.push({text: s.name + ' · ' + s.up + '/' + s.total + ' ' + word('up').toLowerCase(), href: cfg.urls.locations, from: word('site'), state: s.down ? 'down' : 'up'});
                    }
                });
                (data.alerts || []).forEach(function (a) {
                    if ((a.rule + ' ' + a.device + ' ' + a.severity).toLowerCase().indexOf(q) !== -1) {
                        found.push({text: a.rule + ' · ' + a.device, href: cfg.urls.device + encodeURIComponent(a.device_id) + '/alerts', from: word('alerts'), state: a.severity});
                    }
                });
                (data.events || []).forEach(function (e) {
                    if ((e.message + ' ' + e.device).toLowerCase().indexOf(q) !== -1) {
                        found.push({text: e.device + ': ' + e.message, href: cfg.urls.eventlog, from: T.titles.events, state: 'info'});
                    }
                });
                if (!found.length) {
                    answers.appendChild(msg(word('nothing_found'), 'empty'));
                }
                answers.appendChild(el('ul', {}, found.slice(0, 12).map(function (f) {
                    return el('li', {}, [sign(f.state), el('a', {href: f.href, text: f.text}), el('span', {'class': 'aw-sub', text: ' · ' + f.from})]);
                })));
            });
            w.ask = el('div', {}, [answers, form, el('p', {'class': 'aw-sub', text: word('ask_hint')})]);
        }
        w.data = d;
        return {node: w.ask, rows: null, keep: true};
    };

    R.W43 = function (w) {
        if (!w.bar) {
            var buttons = Object.keys({'1h': 1, '24h': 1, '7d': 1}).map(function (r) {
                return el('button', {type: 'button', 'class': 'btn btn-default btn-sm', 'data-range': r, 'aria-pressed': r === state.range ? 'true' : 'false', text: r, onclick: function () { setRange(r); }});
            });
            w.bar = el('div', {'class': 'aw-timebar'}, [el('span', {'class': 'aw-live'}, [el('span', {'class': 'aw-live-dot', 'aria-hidden': 'true'}), T.state.live]),
                el('span', {'class': 'aw-sub', text: word('range')}), el('div', {'class': 'btn-group', role: 'group', 'aria-label': word('range')}, buttons),
                el('span', {'class': 'aw-sub aw-timebar-now'})]);
        }
        w.bar.querySelectorAll('[data-range]').forEach(function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-range') === state.range ? 'true' : 'false'); });
        w.bar.querySelector('.aw-timebar-now').textContent = state.now ? fmt.date(state.now) : '';
        return {node: w.bar, rows: null, keep: true};
    };

    R.W29 = function () {
        return {missing: true};
    };

    R.objcard = function (w, d) {
        var items = [
            {name: word('devices'), value: d.devices.total, parts: [['up', d.devices.up], ['down', d.devices.down], ['disabled', d.devices.disabled]]},
            {name: word('ports'), value: d.ports.total, parts: [['up', d.ports.up], ['down', d.ports.down], ['disabled', d.ports.admin_down]]},
            {name: word('sensors'), value: d.sensors.total, parts: [['ok', d.sensors.total - d.sensors.alerting], ['critical', d.sensors.alerting]]},
            {name: word('services'), value: d.services.total, parts: [['ok', d.services.ok], ['warning', d.services.warning], ['critical', d.services.critical]]},
            {name: word('alerts'), value: d.alerts.total, parts: [['critical', d.alerts.critical], ['warning', d.alerts.warning], ['acknowledged', d.alerts.acknowledged]]}
        ];
        return {
            node: el('div', {'class': 'aw-objcard'}, items.map(function (i) {
                return el('div', {'class': 'aw-obj'}, [el('span', {'class': 'aw-obj-name', text: i.name}), el('strong', {'class': 'aw-big', text: fmt.num(i.value)}),
                    el('span', {'class': 'aw-obj-parts'}, i.parts.filter(function (p) { return p[1] > 0; }).map(function (p) { return badge(p[0], String(p[1])); }))]);
            })),
            rows: [[word('name'), word('total')]].concat(items.map(function (i) { return [i.name, i.value]; }))
        };
    };

    R.views = function () {
        var links = [[word('devices'), cfg.urls.devices], [word('ports'), cfg.urls.devices.replace(/devices\/$/, 'ports')], [word('sensors'), cfg.urls.sensors], [word('alerts'), cfg.urls.alerts], [T.titles.events, cfg.urls.eventlog], [T.titles.topology, cfg.urls.topology.replace(/\?bare=yes$/, '')], [word('end_devices'), cfg.urls.endpoints]];
        return {node: el('ul', {'class': 'aw-views'}, links.map(function (l) { return el('li', {}, [el('a', {href: l[1], text: l[0]})]); })), rows: null};
    };

    R.schedule = function (w, d) {
        if (!d.length) {
            return {node: el('div', {}, [el('div', {'class': 'aw-allclear'}, [sign('ok'), el('span', {text: T.state.all_clear})]), el('a', {href: cfg.urls.schedule, 'class': 'btn btn-link btn-xs', text: T.titles.planned_work})]), rows: [[word('name')]]};
        }
        return {
            node: el('ol', {'class': 'aw-changes'}, d.map(function (s) {
                return el('li', {}, [sign(s.active ? 'maint' : 'info'), el('div', {}, [el('strong', {text: s.title}),
                    el('span', {'class': 'aw-sub aw-block', text: s.recurring ? word('recurring') + (s.days ? ' (' + s.days + ')' : '') : fmt.date(s.start) + ' – ' + fmt.date(s.end)})])]);
            })),
            rows: [[word('name'), word('from'), word('to'), word('recurring')]].concat(d.map(function (s) { return [s.title, s.start ? new Date(s.start * 1000).toISOString() : '', s.end ? new Date(s.end * 1000).toISOString() : '', s.recurring ? 'yes' : 'no']; }))
        };
    };

    R.devtable = function (w, d) {
        if (!d.length) {
            return null;
        }
        var head = [word('health'), word('device'), word('type'), word('site'), word('latency')];
        return {
            node: table([head].concat(d.slice(0, 200).map(function (dev) { return [el('span', {}, [sign(dev.state), ' ', word(dev.state)]), el('span', {'class': 'aw-with-icon'}, [objectIcon(dev.category, dev.state), deviceLink(dev.id, dev.name)]), word(dev.category), dev.site || '—', fmt.ms(dev.latency)]; }))),
            rows: [head].concat(d.map(function (dev) { return [dev.state, dev.name, dev.category, dev.site, dev.latency]; }))
        };
    };

    // t13: topology on top, a drag bar, tabs below
    R.split = function (w) {
        if (!w.splitUi) {
            var frame = el('iframe', {'class': 'aw-frame', src: cfg.urls.topology, title: w.title, loading: 'lazy'});
            var saved = parseInt(window.localStorage ? localStorage.getItem('ahuva-split') : '', 10);
            var topPane = el('div', {'class': 'aw-split-top', style: 'height: ' + (saved > 150 ? saved : 420) + 'px'}, [frame]);
            var bar = el('div', {'class': 'aw-split-bar', role: 'separator', tabindex: '0', 'aria-orientation': 'horizontal', 'aria-label': word('drag'), title: word('drag')});
            var tabs = el('div', {'class': 'aw-tabs', role: 'tablist'});
            var panel = el('div', {'class': 'aw-tabpanel', role: 'tabpanel'});
            var setHeight = function (h) {
                h = Math.max(150, Math.min(window.innerHeight - 160, h));
                topPane.style.height = h + 'px';
                try { localStorage.setItem('ahuva-split', String(Math.round(h))); } catch (e) { /* private mode */ }
            };
            bar.addEventListener('pointerdown', function (event) {
                var startY = event.clientY;
                var startH = topPane.offsetHeight;
                frame.style.pointerEvents = 'none';
                var move = function (e) { setHeight(startH + e.clientY - startY); };
                var upHandler = function () { frame.style.pointerEvents = ''; window.removeEventListener('pointermove', move); window.removeEventListener('pointerup', upHandler); };
                window.addEventListener('pointermove', move);
                window.addEventListener('pointerup', upHandler);
            });
            bar.addEventListener('keydown', function (event) {
                if (event.key === 'ArrowUp' || event.key === 'ArrowDown') {
                    event.preventDefault();
                    setHeight(topPane.offsetHeight + (event.key === 'ArrowUp' ? -40 : 40));
                }
            });
            w.tab = 0;
            w.items.forEach(function (item, i) {
                var b = el('button', {type: 'button', role: 'tab', 'class': 'aw-tab', 'aria-selected': i === 0 ? 'true' : 'false', text: T.titles[item.title] || item.title, onclick: function () {
                    w.tab = i;
                    tabs.querySelectorAll('[role=tab]').forEach(function (t, k) { t.setAttribute('aria-selected', k === i ? 'true' : 'false'); });
                    w.render();
                }});
                tabs.appendChild(b);
            });
            w.splitUi = {node: el('div', {'class': 'aw-split'}, [topPane, bar, tabs, panel]), panel: panel};
        }
        var item = w.items[w.tab];
        var sub = {el: w.el, opt: item.opt || {}, title: T.titles[item.title] || item.title, render: w.render};
        var data = state.data[item.set];
        w.splitUi.panel.textContent = '';
        var out = data === undefined ? {node: msg(T.state.loading, 'loading')} : data && data.error ? {node: msg(T.state.error, 'error')} : data === null ? {node: msg(T.state.no_history, 'empty')} : (R[item.w](sub, data) || {node: msg(T.state.empty, 'empty')});
        w.splitUi.panel.appendChild(out.node);
        if (out.after) {
            out.after();
        }
        return {node: w.splitUi.node, rows: out.rows, keep: true};
    };

    // ------------------------------------------------------------------ widget shell

    function setsOf(w) {
        var sets = w.set ? w.set.split(',') : [];
        (w.items || []).forEach(function (i) { if (i.set) { sets.push(i.set); } });
        return sets;
    }

    function dataFor(w) {
        var sets = w.set ? w.set.split(',') : [];
        if (sets.length > 1) {
            var out = {};
            var any = false;
            var missing = false;
            sets.forEach(function (s) {
                if (state.data[s] === undefined) {
                    missing = true;
                }
                if (state.data[s] && state.data[s].error) {
                    out.error = true;
                }
                out[s] = state.data[s] || null;
                any = any || !!state.data[s];
            });
            return missing ? undefined : out.error ? {error: true} : any ? out : null;
        }
        return sets.length ? state.data[sets[0]] : true;
    }

    function render(w) {
        var body = w.body;
        var data = dataFor(w);
        w.rows = null;
        w.hasSvg = false;
        var result;
        if (w.w !== 'split' && w.set && data === undefined) {
            if (!body.querySelector('.aw-content')) {
                body.textContent = '';
                body.appendChild(msg(T.state.loading, 'loading'));
            }
            return;
        }
        if (data && data.error) {
            body.textContent = '';
            body.appendChild(el('div', {'class': 'aw-msg aw-error'}, [el('span', {text: T.state.error + ' '}), el('button', {type: 'button', 'class': 'btn btn-default btn-xs', text: T.state.retry, onclick: function () { load(setsOf(w)); }})]));
            return;
        }
        if (w.opt.missing || (w.w === 'W29')) {
            body.textContent = '';
            body.appendChild(msg(T.state.no_source, 'empty'));
            return;
        }
        if (data === null) {
            body.textContent = '';
            body.appendChild(msg(['latency', 'traffic', 'history', 'endpoints', 'availability', 'changes'].indexOf(w.set) !== -1 ? T.state.no_history : T.state.empty, 'empty'));
            return;
        }
        var renderer = R[w.w];
        try {
            result = renderer ? renderer(w, data === true ? null : data) : null;
        } catch (e) {
            if (window.console) {
                console.error('Ahuva widget ' + w.w, e);
            }
            result = {node: el('div', {'class': 'aw-msg aw-error'}, [el('span', {text: T.state.error + ' '}), el('button', {type: 'button', 'class': 'btn btn-default btn-xs', text: T.state.retry, onclick: function () { load(setsOf(w)); }})])};
        }
        if (!result) {
            result = {node: msg(T.state.empty, 'empty')};
        }
        if (result.missing) {
            body.textContent = '';
            body.appendChild(msg(T.state.no_source, 'empty'));
            return;
        }
        w.rows = result.rows || null;
        w.hasSvg = !!result.svg;
        if (w.view === 'table' && w.rows && w.rows.length > 1) {
            body.textContent = '';
            body.appendChild(el('div', {'class': 'aw-content'}, [table(w.rows)]));
        } else {
            var content = body.querySelector(':scope > .aw-content');
            if (!(result.keep && content && content.firstChild === result.node)) {
                body.textContent = '';
                body.appendChild(el('div', {'class': 'aw-content'}, [result.node]));
            }
            if (result.after) {
                result.after();
            }
        }
        updateMenu(w);
    }

    function renderAll() {
        crosshairs = crosshairs.filter(function (c) { return document.body.contains(c.node); });
        widgets.forEach(function (w) {
            if (!w.hiddenNow) {
                render(w);
            }
        });
        markStale();
    }

    function markStale() {
        var limit = 2 * cfg.poll;
        var stale = state.updated && state.now && state.now - state.updated > limit;
        var minutes = stale ? Math.round((state.now - state.updated) / 60) : 0;
        widgets.forEach(function (w) {
            var mark = w.el.querySelector('.aw-stale');
            var uses = setsOf(w).length > 0;
            if (mark) {
                mark.hidden = !(stale && uses);
                mark.textContent = '';
                mark.removeAttribute('title');
                if (stale && uses) {
                    var full = T.state.stale.replace(':minutes', minutes);
                    mark.title = full;
                    mark.setAttribute('aria-label', full);
                    mark.appendChild(sign('unknown'));
                    mark.appendChild(el('span', {'class': 'aw-stale-text', text: T.state.stale_short.replace(':age', fmt.age(state.now - state.updated))}));
                }
            }
        });
        var updated = document.getElementById('ah-updated');
        if (updated) {
            updated.textContent = state.updated ? word('last_poll') + ': ' + fmt.date(state.updated) : '';
        }
    }

    // ------------------------------------------------------------------ menu

    function download(name, type, content) {
        var url = URL.createObjectURL(content instanceof Blob ? content : new Blob([content], {type: type}));
        var a = el('a', {href: url, download: name});
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(function () { URL.revokeObjectURL(url); }, 2000);
    }

    function csv(rows) {
        return rows.map(function (r) {
            return r.map(function (c) {
                var s = c === null || c === undefined ? '' : String(c);
                if (/^[=+\-@]/.test(s)) {
                    s = "'" + s; // keep spreadsheets from running formulas
                }
                return /[",\n;]/.test(s) ? '"' + s.replace(/"/g, '""') + '"' : s;
            }).join(',');
        }).join('\n');
    }

    function fileName(w, ext) {
        return (w.title || 'widget').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') + '.' + ext;
    }

    // copies computed colours into the SVG so the PNG looks like the screen
    function png(w) {
        var source = w.body.querySelector('svg.aw-chart, svg.aw-gauge, svg.aw-donut, svg.aw-ribbon, svg.aw-orbit, svg.aw-sunburst, svg.aw-radar, svg.aw-honey');
        if (!source) {
            return;
        }
        var clone = source.cloneNode(true);
        var from = source.querySelectorAll('*');
        var to = clone.querySelectorAll('*');
        ['fill', 'stroke', 'stroke-width', 'stroke-dasharray', 'fill-opacity', 'opacity', 'font-size', 'font-family', 'font-weight', 'display'].forEach(function () {});
        from.forEach(function (node, i) {
            var cs = getComputedStyle(node);
            var target = to[i];
            ['fill', 'stroke', 'stroke-width', 'stroke-dasharray', 'fill-opacity', 'stroke-opacity', 'opacity', 'font-size', 'font-family', 'font-weight', 'display'].forEach(function (p) {
                target.style.setProperty(p, cs.getPropertyValue(p));
            });
        });
        var box = source.getBoundingClientRect();
        clone.setAttribute('width', box.width);
        clone.setAttribute('height', box.height);
        clone.setAttribute('xmlns', NS);
        var bg = getComputedStyle(w.el).backgroundColor;
        var data = new XMLSerializer().serializeToString(clone);
        var img = new Image();
        img.onload = function () {
            var canvas = document.createElement('canvas');
            canvas.width = box.width * 2;
            canvas.height = box.height * 2;
            var ctx = canvas.getContext('2d');
            ctx.fillStyle = bg;
            ctx.fillRect(0, 0, canvas.width, canvas.height);
            ctx.scale(2, 2);
            ctx.drawImage(img, 0, 0, box.width, box.height);
            canvas.toBlob(function (blob) { download(fileName(w, 'png'), 'image/png', blob); });
        };
        img.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(data);
    }

    function buildMenu(w) {
        var head = w.el.querySelector('.aw-head');
        var id = w.el.id + '-menu';
        var button = el('button', {type: 'button', 'class': 'aw-menu-btn', 'aria-haspopup': 'true', 'aria-expanded': 'false', 'aria-controls': id, title: T.menu.menu, 'aria-label': T.menu.menu + ': ' + w.title}, [el('i', {'class': 'fa fa-ellipsis-vertical', 'aria-hidden': 'true'})]);
        var list = el('ul', {'class': 'aw-menu', id: id, role: 'menu', hidden: true});
        var item = function (key, action) {
            var b = el('button', {type: 'button', role: 'menuitem', 'data-action': key, text: T.menu[key], onclick: function () { close(); action(); }});
            list.appendChild(el('li', {role: 'none'}, [b]));
            return b;
        };
        var close = function () { list.hidden = true; button.setAttribute('aria-expanded', 'false'); };
        button.addEventListener('click', function () {
            var open = list.hidden;
            document.querySelectorAll('.aw-menu').forEach(function (m) { m.hidden = true; });
            document.querySelectorAll('.aw-menu-btn').forEach(function (b) { b.setAttribute('aria-expanded', 'false'); });
            list.hidden = !open;
            button.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (open) {
                var first = list.querySelector('button:not([hidden])');
                if (first) {
                    first.focus();
                }
            }
        });
        list.addEventListener('keydown', function (event) {
            var items = Array.prototype.slice.call(list.querySelectorAll('button')).filter(function (b) { return !b.closest('li').hidden; });
            var i = items.indexOf(document.activeElement);
            if (event.key === 'Escape') {
                close();
                button.focus();
            } else if (event.key === 'ArrowDown') {
                event.preventDefault();
                items[(i + 1) % items.length].focus();
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();
                items[(i - 1 + items.length) % items.length].focus();
            }
        });
        item('refresh', function () { load(setsOf(w)); });
        item('fullscreen', function () {
            if (document.fullscreenElement) {
                document.exitFullscreen();
            } else if (w.el.requestFullscreen) {
                w.el.requestFullscreen().then(function () { render(w); });
            }
        });
        w.tableItem = item('table', function () { w.view = w.view === 'table' ? 'chart' : 'table'; render(w); });
        w.copyItem = item('copy', function () {
            if (w.rows && navigator.clipboard) {
                navigator.clipboard.writeText(w.rows.map(function (r) { return r.join('\t'); }).join('\n')).then(function () {
                    button.title = T.menu.copied;
                    setTimeout(function () { button.title = T.menu.menu; }, 1500);
                });
            }
        });
        w.csvItem = item('csv', function () { if (w.rows) { download(fileName(w, 'csv'), 'text/csv', csv(w.rows)); } });
        w.pngItem = item('png', function () { png(w); });
        item('hide', function () {
            state.hidden.push(w.id);
            applyHidden();
            saveHidden();
        });
        head.appendChild(el('div', {'class': 'aw-menu-wrap'}, [button, list]));
        document.addEventListener('click', function (event) {
            if (!head.contains(event.target)) {
                close();
            }
        });
    }

    function updateMenu(w) {
        var rows = !!(w.rows && w.rows.length > 1);
        w.tableItem.closest('li').hidden = !rows || (!w.hasSvg && w.view !== 'table');
        w.tableItem.textContent = w.view === 'table' ? T.menu.chart : T.menu.table;
        w.copyItem.closest('li').hidden = !rows;
        w.csvItem.closest('li').hidden = !rows;
        w.pngItem.closest('li').hidden = !w.hasSvg || w.view === 'table';
    }

    function applyHidden() {
        widgets.forEach(function (w) {
            w.hiddenNow = state.hidden.indexOf(w.id) !== -1;
            w.el.hidden = w.hiddenNow;
        });
        var show = document.getElementById('ah-show-hidden');
        if (show) {
            show.hidden = !state.hidden.length;
        }
    }

    function saveHidden() {
        var token = document.querySelector('meta[name="csrf-token"]');
        fetch(cfg.urls.hidden, {
            method: 'POST', credentials: 'same-origin',
            headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token ? token.content : ''},
            body: JSON.stringify({theme: cfg.theme, hidden: state.hidden})
        });
    }

    // ------------------------------------------------------------------ data

    function load(sets) {
        sets = sets.filter(function (s, i) { return s && sets.indexOf(s) === i; });
        if (!sets.length) {
            renderAll();
            return Promise.resolve();
        }
        var url = cfg.urls.data + '?sets=' + encodeURIComponent(sets.join(',')) + '&range=' + encodeURIComponent(state.range);
        return fetch(url, {headers: {Accept: 'application/json'}, credentials: 'same-origin'}).then(function (response) {
            if (!response.ok) {
                throw new Error('HTTP ' + response.status);
            }
            return response.json();
        }).then(function (json) {
            Object.keys(json.sets).forEach(function (s) { state.data[s] = json.sets[s]; });
            state.updated = json.updated;
            state.now = json.now;
            renderAll();
        }).catch(function () {
            sets.forEach(function (s) { state.data[s] = {error: true}; });
            renderAll();
        });
    }

    function visibleSets() {
        var sets = [];
        widgets.forEach(function (w) {
            if (!w.hiddenNow) {
                sets = sets.concat(setsOf(w));
            }
        });
        return sets;
    }

    function setRange(range) {
        state.range = range;
        ['history', 'latency', 'traffic', 'issues'].forEach(function (s) { delete state.data[s]; });
        document.querySelectorAll('[data-tabs] .ah-tab').forEach(function (t) { t.setAttribute('aria-selected', t.getAttribute('data-range') === range ? 'true' : 'false'); });
        load(visibleSets());
    }

    // ------------------------------------------------------------------ start

    document.querySelectorAll('#ahuva-home .aw').forEach(function (node) {
        var w = {
            el: node,
            id: node.getAttribute('data-id'),
            w: node.getAttribute('data-w'),
            set: node.getAttribute('data-set'),
            opt: JSON.parse(node.getAttribute('data-opt') || '{}') || {},
            items: node.hasAttribute('data-items') ? JSON.parse(node.getAttribute('data-items')) : null,
            title: (node.querySelector('.aw-title') || {}).textContent || '',
            body: node.querySelector('.aw-body'),
            view: 'chart'
        };
        w.render = function () { render(w); };
        buildMenu(w);
        widgets.push(w);
        if (window.ResizeObserver) {
            var lastWidth = 0;
            var timer;
            new ResizeObserver(function (entries) {
                var width = Math.round(entries[0].contentRect.width);
                if (Math.abs(width - lastWidth) > 8 && w.draw) {
                    clearTimeout(timer);
                    timer = setTimeout(function () { if (w.view !== 'table' && w.draw) { w.draw(); } }, 150);
                }
                lastWidth = width;
            }).observe(w.body);
        }
    });

    // range tabs on cards that have them
    document.querySelectorAll('[data-tabs] > .ah-card-head').forEach(function (head) {
        var group = el('div', {'class': 'ah-tabs', role: 'tablist', 'aria-label': word('range')}, ['24h', '7d'].map(function (r) {
            return el('button', {type: 'button', role: 'tab', 'class': 'ah-tab', 'data-range': r, 'aria-selected': r === state.range ? 'true' : 'false', text: r, onclick: function () { setRange(r); }});
        }));
        head.appendChild(group);
    });

    var showHidden = document.getElementById('ah-show-hidden');
    if (showHidden) {
        showHidden.addEventListener('click', function () {
            state.hidden = [];
            applyHidden();
            saveHidden();
            load(visibleSets());
        });
    }

    applyHidden();
    renderAll();
    load(visibleSets());

    // new data every polling round at most once a minute, and not while the page is in the background
    setInterval(function () {
        if (!document.hidden) {
            load(visibleSets());
        }
    }, Math.max(60, Math.min(cfg.poll, 300)) * 1000);
    document.addEventListener('visibilitychange', function () {
        if (!document.hidden && state.now && Date.now() / 1000 - state.now > 60) {
            load(visibleSets());
        }
    });
    document.addEventListener('ahuva:themechange', function () {
        // a new theme can change the home layout: the server knows the theme's grid
        if (document.documentElement.getAttribute('data-theme') !== cfg.theme) {
            window.location.reload();
        } else {
            renderAll();
        }
    });
})();
