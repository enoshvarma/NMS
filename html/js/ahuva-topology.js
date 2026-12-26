/*
 * Ahuva NMS live topology map.
 * Copyright (C) 2026 Ahuva Enosh Varma. GNU GPL v3 or later.
 */
(function () {
    'use strict';

    const root = document.getElementById('ahuva-topology');
    if (!root || !window.vis) {
        return;
    }

    const A = window.Ahuva;
    const cfg = JSON.parse(root.dataset.config);
    const S = cfg.strings;
    const canvas = document.getElementById('ahuva-topology-canvas');
    const side = document.getElementById('an-side');
    const banner = document.getElementById('an-banner');
    const legend = document.getElementById('an-legend');

    const saved = JSON.parse(localStorage.getItem('ahuva-topology') || '{}');
    const state = {
        view: saved.view === 'l3' ? 'l3' : 'l2',
        endpoints: !!saved.endpoints,
        layout: saved.layout === 'free' ? 'free' : 'tiered',
        group: '',
        live: true,
        data: null,
        traceMode: 0, // 0 off, 1 waiting for start, 2 waiting for end
        traceFrom: null,
        highlight: null, // {nodes:Set, edges:Set}
        ghosts: [],
        timer: null,
        loading: false,
        site: null, // the open site in a large network (null: all sites as one node each)
    };

    const nodes = new vis.DataSet();
    const edges = new vis.DataSet();
    let network = null;
    let byId = {};
    let edgeById = {};

    // colours come from the selected theme (themes.css), so the map follows theme and light/dark changes
    function themeColour(name) {
        return getComputedStyle(document.documentElement).getPropertyValue(name).trim();
    }

    function alpha(colour, a) {
        const hex = /^#([0-9a-f]{6})$/i.exec(colour);
        if (hex) {
            const n = parseInt(hex[1], 16);
            return 'rgba(' + [(n >> 16) & 255, (n >> 8) & 255, n & 255, a].join(',') + ')';
        }
        return colour;
    }

    // the colour really behind the map: the canvas itself is see-through
    function surface() {
        for (let el = document.getElementById('ahuva-topology-canvas'); el && el.nodeType === 1; el = el.parentElement) {
            const bg = getComputedStyle(el).backgroundColor;
            if (bg && bg !== 'transparent' && !/^rgba\(.*,\s*0\)$/.test(bg)) {
                return bg;
            }
        }
        return themeColour('--bg');
    }

    function palette() {
        const card = themeColour('--card');
        return {
            nodeBg: card, label: themeColour('--text'), labelBg: alpha(card, 0.8), edge: themeColour('--text2'),
            faint: themeColour('--line'), up: themeColour('--ok'), down: themeColour('--down'), warn: themeColour('--warn'),
            info: themeColour('--info'), grey: themeColour('--unknown'), accent: themeColour('--primary'),
            dim: alpha(themeColour('--unknown'), 0.18), background: surface(),
        };
    }

    // device types use the theme's eight chart colours
    const TYPE_SLOTS = {
        router: 1, switch: 2, firewall: 4, 'wireless-ap': 5, server: 3, 'computer-windows': 6, 'computer-mac': 7,
        'computer-linux': 8, mobile: 5, printer: 4, camera: 7, nvr: 7, 'ip-phone': 2, ups: 8, storage: 3,
        media: 7, iot: 6, 'access-control': 4, subnet: 1,
    };

    function typeColour(type, p) {
        return TYPE_SLOTS[type] ? themeColour('--c' + TYPE_SLOTS[type]) : p.grey;
    }

    /*
     * Node icons follow the theme's icon style (themes.json "icons"): line icons come from the
     * local Tabler sprite (html/images/ahuva/icons.svg), solid icons from the local Font Awesome
     * font. Line icons are turned into small images once per colour and kept.
     */
    const iconSet = window.ahuvaIconSet || {icons: {}, types: {}, url: ''};
    const lineSymbols = {};
    const lineImages = {};
    let spriteLoad = null;

    function iconStyle() {
        return document.documentElement.getAttribute('data-icons') || 'line';
    }

    function lineIconName(type) {
        const key = String(type || '').toLowerCase();
        const meaning = iconSet.icons[key] ? key : (iconSet.types[key] || 'device');
        return (iconSet.icons[meaning] || iconSet.icons.device || ['device-desktop-analytics'])[0];
    }

    function loadSprite() {
        if (spriteLoad || !iconSet.url || !window.fetch || !window.DOMParser) {
            return spriteLoad || Promise.resolve();
        }
        spriteLoad = fetch(iconSet.url, {credentials: 'same-origin'}).then((r) => r.ok ? r.text() : '').then(function (text) {
            const doc = new DOMParser().parseFromString(text, 'image/svg+xml');
            doc.querySelectorAll('symbol[id^="ti-"]').forEach(function (sym) {
                lineSymbols[sym.id.slice(3)] = new XMLSerializer().serializeToString(sym).replace(/^<symbol[^>]*>|<\/symbol>$/g, '');
            });
        }).catch(() => null);
        return spriteLoad;
    }

    function safeColour(colour) {
        return /^[#a-z0-9(),.\s%-]+$/i.test(colour || '') ? colour : 'currentColor';
    }

    function lineImage(name, colour, duotone) {
        const inner = lineSymbols[name];
        if (!inner) {
            return null;
        }
        const stroke = parseFloat(themeColour('--icon-stroke')) || 1.5;
        const key = name + '|' + colour + '|' + stroke + '|' + (duotone ? 1 : 0);
        if (!lineImages[key]) {
            const c = safeColour(colour);
            const svgText = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="64" height="64" fill="' + (duotone ? c : 'none') + '" fill-opacity="' + (duotone ? 0.12 : 1)
                + '" stroke="' + c + '" stroke-width="' + stroke + '" stroke-linecap="round" stroke-linejoin="round">' + inner + '</svg>';
            const img = new Image();
            img.onload = function () {
                if (network) {
                    network.redraw();
                }
            };
            img.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svgText);
            lineImages[key] = img;
        }
        const img = lineImages[key];
        return img.complete && img.naturalWidth ? img : null;
    }

    function roundRect(ctx, x, y, w, h, r) {
        ctx.beginPath();
        ctx.moveTo(x + r, y);
        ctx.arcTo(x + w, y, x + w, y + h, r);
        ctx.arcTo(x + w, y + h, x, y + h, r);
        ctx.arcTo(x, y + h, x, y, r);
        ctx.arcTo(x, y, x + w, y, r);
        ctx.closePath();
    }

    function statusColor(n, p) {
        if (n.issue_level === 'critical') {
            return p.down;
        }
        switch (n.status) {
            case 'down': return p.down;
            case 'disabled':
            case 'ignored':
            case 'stale': return p.grey;
            case 'group': return p.warn;
            default: return n.issue_level === 'warning' ? p.warn : p.up;
        }
    }

    function truncate(text, max) {
        text = String(text || '');
        return text.length > max ? text.slice(0, max - 1) + '…' : text;
    }

    function radius(n) {
        if (n.kind === 'site') {
            return 26;
        }
        if (n.kind === 'device') {
            return ['router', 'firewall', 'switch'].indexOf(n.type) !== -1 ? 21 : 18;
        }
        return n.kind === 'subnet' ? 17 : (n.kind === 'endpoint-group' ? 16 : 13);
    }

    function renderer(n) {
        return function (args) {
            const ctx = args.ctx;
            const x = args.x;
            const y = args.y;
            const p = palette();
            const r = radius(n);
            const dimmed = state.highlight && !state.highlight.nodes.has(n.id);
            return {
                drawNode() {
                    ctx.save();
                    ctx.globalAlpha = dimmed ? 0.25 : 1;
                    if (args.state.selected || (state.highlight && state.highlight.nodes.has(n.id))) {
                        ctx.beginPath();
                        ctx.arc(x, y, r + 7, 0, 2 * Math.PI);
                        ctx.fillStyle = alpha(p.accent, 0.22);
                        ctx.fill();
                    }
                    const style = iconStyle();
                    const stateColour = statusColor(n, p);
                    const solidGlyph = function (colour, scale) {
                        ctx.fillStyle = colour;
                        ctx.font = '900 ' + Math.round(r * scale) + 'px "Font Awesome 6 Free"';
                        ctx.textAlign = 'center';
                        ctx.textBaseline = 'middle';
                        ctx.fillText(n.glyph || '\uf059', x, y + 1);
                    };
                    if (style === 'tile') {
                        // white solid icon on a square tile in the state colour
                        roundRect(ctx, x - r, y - r, r * 2, r * 2, Math.max(3, r * 0.22));
                        ctx.fillStyle = stateColour;
                        ctx.fill();
                        if (args.state.hover || n.status === 'stale' || n.indirect) {
                            ctx.lineWidth = 2;
                            ctx.strokeStyle = p.label;
                            if (n.status === 'stale' || n.indirect) {
                                ctx.setLineDash([3, 3]);
                            }
                            ctx.stroke();
                            ctx.setLineDash([]);
                        }
                        solidGlyph('#ffffff', 0.95);
                    } else {
                        ctx.beginPath();
                        ctx.arc(x, y, r, 0, 2 * Math.PI);
                        ctx.fillStyle = p.nodeBg;
                        ctx.fill();
                        ctx.lineWidth = args.state.hover ? 3.5 : 2.5;
                        ctx.strokeStyle = stateColour;
                        if (n.status === 'stale' || n.indirect) {
                            ctx.setLineDash([3, 3]);
                        }
                        ctx.stroke();
                        ctx.setLineDash([]);
                        const colour = typeColour(n.type, p);
                        const img = style.indexOf('solid') === 0 ? null : lineImage(lineIconName(n.type), colour, style === 'line-duotone');
                        if (img) {
                            const size = r * 1.15;
                            if (style === 'line-glow' && document.documentElement.getAttribute('data-mode') !== 'light') {
                                ctx.shadowColor = colour;
                                ctx.shadowBlur = 6;
                            }
                            ctx.drawImage(img, x - size / 2, y - size / 2, size, size);
                            ctx.shadowBlur = 0;
                        } else {
                            solidGlyph(colour, 0.9);
                        }
                        if (style === 'solid-badge') {
                            // state symbol at the bottom right, ringed in the card colour
                            const bx = x + r * 0.7;
                            const by = y + r * 0.7;
                            ctx.beginPath();
                            ctx.arc(bx, by, 6.5, 0, 2 * Math.PI);
                            ctx.fillStyle = p.nodeBg;
                            ctx.fill();
                            ctx.beginPath();
                            ctx.arc(bx, by, 5, 0, 2 * Math.PI);
                            ctx.fillStyle = stateColour;
                            ctx.fill();
                        }
                    }
                    if (n.issues) {
                        const bx = x + r * 0.72;
                        const by = y - r * 0.72;
                        ctx.beginPath();
                        ctx.arc(bx, by, 8, 0, 2 * Math.PI);
                        ctx.fillStyle = n.issue_level === 'critical' ? p.down : (n.issue_level === 'warning' ? p.warn : p.info);
                        ctx.fill();
                        ctx.fillStyle = '#ffffff';
                        ctx.font = 'bold 10px system-ui, sans-serif';
                        ctx.fillText(n.issues > 9 ? '9+' : String(n.issues), bx, by + 0.5);
                    }
                    ctx.restore();
                },
                drawExternalLabel() {
                    const text = truncate(n.label, n.kind === 'device' || n.kind === 'site' ? 36 : 24);
                    if (!text) {
                        return;
                    }
                    ctx.save();
                    ctx.globalAlpha = dimmed ? 0.3 : 1;
                    ctx.font = (n.kind === 'site' ? '700 14px' : (n.kind === 'device' ? '600 12px' : '11px')) + ' system-ui, -apple-system, Segoe UI, sans-serif';
                    ctx.textAlign = 'center';
                    ctx.textBaseline = 'top';
                    const w = ctx.measureText(text).width;
                    ctx.fillStyle = p.labelBg;
                    ctx.fillRect(x - w / 2 - 3, y + r + 3, w + 6, 16);
                    ctx.fillStyle = p.label;
                    ctx.fillText(text, x, y + r + 5);
                    ctx.restore();
                },
                nodeDimensions: {width: r * 2, height: r * 2},
            };
        };
    }

    function utilColor(u, p) {
        if (u === null || u === undefined) {
            return p.edge;
        }
        return u >= 80 ? p.down : (u >= 50 ? p.warn : p.up);
    }

    function edgeWidth(e) {
        if (e.kind === 'endpoint') {
            return 1;
        }
        const s = e.speed || 0;
        let w = s >= 40e9 ? 5 : s >= 10e9 ? 4 : s >= 1e9 ? 2.6 : s >= 100e6 ? 1.6 : 1.4;
        return e.lag ? w + 1.5 : w;
    }

    function nodeTitle(n) {
        const lines = [n.label, n.type_label];
        if (n.brand) {
            lines.push(n.brand);
        }
        if (n.ip) {
            lines.push(n.ip);
        }
        if (n.mac) {
            lines.push(n.mac);
        }
        if (n.port) {
            lines.push(n.port);
        }
        if (n.summary) {
            lines.push.apply(lines, n.summary);
        }
        if (n.issues) {
            lines.push(S.issues + ': ' + n.issues);
        }
        return lines.filter(Boolean).join('\n');
    }

    function edgeTitle(e) {
        const lines = [e.label];
        if (e.speed_label) {
            lines.push(e.speed_label + (e.utilization !== null && e.utilization !== undefined ? ' · ' + e.utilization + '%' : ''));
        }
        if (e.protocol) {
            lines.push(e.protocol);
        }
        if (e.status === 'blocking') {
            lines.push(S.blocked);
        }
        if (e.status === 'down') {
            lines.push(S.down);
        }
        return lines.filter(Boolean).join('\n');
    }

    function toVisNode(n) {
        const v = {
            id: n.id,
            shape: 'custom',
            ctxRenderer: renderer(n),
            title: nodeTitle(n),
            size: radius(n),
        };
        if (state.layout === 'tiered' && n.tier !== null && n.tier !== undefined) {
            v.level = n.tier;
        }
        return v;
    }

    function toVisEdge(e) {
        const p = palette();
        const dimmed = state.highlight && !state.highlight.edges.has(e.id);
        const highlighted = state.highlight && state.highlight.edges.has(e.id);
        let color = e.kind === 'endpoint' ? p.faint : utilColor(e.utilization, p);
        let dashes = false;
        if (e.status === 'down') {
            color = p.down;
            dashes = [6, 5];
        } else if (e.status === 'blocking') {
            color = p.grey;
            dashes = [6, 5];
        } else if (e.kind === 'inferred' || e.indirect) {
            dashes = [2, 4];
        }
        if (e.ghost) {
            color = p.down;
            dashes = [8, 6];
        }
        if (highlighted) {
            color = p.accent;
        }
        const showLabel = e.kind === 'link' && state.view === 'l2' && e.speed_label && !state.endpoints;
        return {
            id: e.id,
            from: e.from,
            to: e.to,
            width: highlighted ? edgeWidth(e) + 2.5 : edgeWidth(e),
            color: {color: color, highlight: p.accent, hover: p.accent, opacity: dimmed ? 0.15 : 1},
            dashes: dashes,
            title: edgeTitle(e),
            label: showLabel ? e.speed_label + (e.utilization ? ' · ' + e.utilization + '%' : '') : undefined,
            font: {size: 10, color: p.label, strokeWidth: 3, strokeColor: p.background, align: 'middle'},
            smooth: smoothFor(e),
        };
    }

    function smoothFor(e) {
        if (e._parCount > 1) {
            // spread parallel cables: 0 straight-ish, then alternate sides with growing curves
            const step = Math.ceil(e._par / 2) * 0.22 + 0.08;
            const clockwise = (e._par % 2 === 0) === (e.from < e.to);
            return {enabled: true, type: clockwise ? 'curvedCW' : 'curvedCCW', roundness: e._parCount === 2 ? 0.18 : step};
        }
        return state.layout === 'tiered' ? {enabled: true, type: 'cubicBezier', forceDirection: 'vertical', roundness: 0.35} : {enabled: true, type: 'continuous'};
    }

    function options() {
        const tiered = state.layout === 'tiered';
        return {
            autoResize: true,
            interaction: {hover: true, tooltipDelay: 180, hideEdgesOnDrag: true, navigationButtons: false, keyboard: {enabled: true, bindToWindow: false}, multiselect: false},
            layout: tiered ? {
                hierarchical: {
                    enabled: true,
                    direction: 'UD',
                    levelSeparation: state.endpoints ? 170 : 150,
                    nodeSpacing: state.endpoints ? 70 : 140,
                    treeSpacing: 180,
                    blockShifting: true,
                    edgeMinimization: true,
                    parentCentralization: true,
                    sortMethod: 'directed',
                    shakeTowards: 'roots',
                },
            } : {improvedLayout: true, randomSeed: 7},
            physics: tiered ? {enabled: false} : {
                enabled: true,
                solver: 'forceAtlas2Based',
                forceAtlas2Based: {gravitationalConstant: -60, centralGravity: 0.008, springLength: 110, springConstant: 0.06, avoidOverlap: 0.6},
                stabilization: {enabled: true, iterations: 400, fit: true},
            },
            edges: {selectionWidth: 1.5, hoverWidth: 0.8},
        };
    }

    function createNetwork() {
        if (network) {
            network.destroy();
        }
        state.shownMode = undefined;
        network = new vis.Network(canvas, {nodes: nodes, edges: edges}, options());
        network.on('click', onClick);
        network.on('stabilizationIterationsDone', function () {
            network.setOptions({physics: {enabled: false}});
        });
        // mark the first finished drawing with devices (used by the speed test and the wall view)
        network.on('afterDrawing', function () {
            if (nodes.length && !root.hasAttribute('data-drawn')) {
                root.setAttribute('data-drawn', String(nodes.length));
            }
        });
        // keep the overlays above the canvas
        if (legend) {
            canvas.appendChild(legend);
        }
        if (banner) {
            canvas.appendChild(banner);
        }
    }

    /*
     * Large networks (more than SITE_LIMIT devices) open grouped by site: one node per site with
     * its device and down counts, and one line per pair of connected sites. Clicking a site shows
     * its devices and their direct neighbours in other sites; search and trace path still reach
     * every device.
     */
    const SITE_LIMIT = 250;
    const ALL_SITES = '\u0000all';

    function siteOf(n) {
        return n.location || S.no_site;
    }

    function grouping(data) {
        if (state.group || state.site === ALL_SITES) {
            return null;
        }
        const devices = data.nodes.filter(n => n.kind === 'device');
        if (devices.length <= SITE_LIMIT) {
            return null;
        }
        return state.site === null ? 'sites' : 'site';
    }

    function siteView(data) {
        const sites = {};
        const siteByNode = {};
        data.nodes.forEach(function (n) {
            if (n.kind !== 'device') {
                return;
            }
            const name = siteOf(n);
            siteByNode[n.id] = name;
            const site = sites[name] = sites[name] || {devices: 0, down: 0};
            site.devices++;
            if (n.status === 'down') {
                site.down++;
            }
        });
        const nodesOut = Object.keys(sites).sort().map(function (name, i) {
            const site = sites[name];
            const node = {
                id: 'site:' + name,
                kind: 'site',
                site: name,
                label: name + ' (' + site.devices + (site.down ? ', ' + S.site_down.replace(':count', site.down) : '') + ')',
                type: 'building',
                type_label: S.site_devices.replace(':count', site.devices) + (site.down ? ' · ' + S.site_down.replace(':count', site.down) : ''),
                glyph: '\uf1ad',
                status: site.down ? 'down' : 'up',
                tier: null,
            };
            byId[node.id] = node;
            return node;
        });
        const pairs = {};
        data.edges.forEach(function (e) {
            const a = siteByNode[e.from];
            const b = siteByNode[e.to];
            if (!a || !b || a === b) {
                return;
            }
            const key = [a, b].sort().join('\u0001');
            const pair = pairs[key] = pairs[key] || {id: 'sites:' + key, from: 'site:' + a, to: 'site:' + b, kind: 'link', count: 0, down: 0, utilization: 0};
            pair.count++;
            if (e.status === 'down') {
                pair.down++;
            }
            pair.utilization = Math.max(pair.utilization, e.utilization || 0);
        });
        const edgesOut = Object.values(pairs).map(function (pair) {
            pair.status = pair.down && pair.down === pair.count ? 'down' : 'up';
            pair.speed_label = pair.count + ' ×';
            edgeById[pair.id] = pair;
            return pair;
        });
        return {nodes: nodesOut, edges: edgesOut};
    }

    function oneSite(data, name) {
        const inSite = new Set(data.nodes.filter(n => n.kind === 'device' && siteOf(n) === name).map(n => n.id));
        const keep = new Set(inSite);
        data.edges.forEach(function (e) {
            if (inSite.has(e.from)) {
                keep.add(e.to);
            }
            if (inSite.has(e.to)) {
                keep.add(e.from);
            }
        });
        return {
            nodes: data.nodes.filter(n => keep.has(n.id)),
            edges: data.edges.filter(e => keep.has(e.from) && keep.has(e.to)),
        };
    }

    function showSiteButton(mode) {
        const button = document.getElementById('an-sites');
        if (button) {
            button.hidden = mode === null && state.site !== ALL_SITES;
            button.classList.toggle('active', mode === 'sites');
        }
    }

    function openSite(name) {
        state.site = name;
        clearHighlight(false);
        nodes.clear();
        edges.clear();
        createNetwork();
        if (state.data) {
            applyData(state.data, true);
        } else {
            load(true);
        }
    }

    function applyData(data, refit) {
        state.data = data;
        byId = {};
        edgeById = {};
        data.nodes.forEach(n => byId[n.id] = n);
        data.edges.forEach(e => edgeById[e.id] = e);
        // several cables between the same two devices are drawn as separate curves
        const pairs = {};
        data.edges.concat(state.ghosts).forEach(function (e) {
            const key = [e.from, e.to].sort().join('|');
            e._par = pairs[key] = (pairs[key] === undefined ? 0 : pairs[key] + 1);
        });
        data.edges.concat(state.ghosts).forEach(function (e) {
            e._parCount = pairs[[e.from, e.to].sort().join('|')] + 1;
        });
        state.ghosts.forEach(e => edgeById[e.id] = e);

        const mode = grouping(data);
        let shown = {nodes: data.nodes, edges: data.edges.concat(state.ghosts.filter(g => byId[g.from] && byId[g.to]))};
        if (mode === 'sites') {
            shown = siteView(data);
        } else if (mode === 'site') {
            shown = oneSite({nodes: shown.nodes, edges: shown.edges}, state.site);
        }
        showSiteButton(mode);
        if (network && mode !== state.shownMode) {
            // a dozen site nodes read best spread out; the tiered layout returns when a site opens
            network.setOptions(mode === 'sites'
                ? {layout: {hierarchical: {enabled: false}}, physics: {enabled: false}}
                : options());
            state.shownMode = mode;
        }
        const visNodes = shown.nodes.map(toVisNode);
        if (mode === 'sites') {
            // sites on a circle, in name order, far enough apart for their names
            const ring = Math.max(260, visNodes.length * 60);
            visNodes.forEach(function (v, i) {
                const angle = -Math.PI / 2 + (2 * Math.PI * i) / visNodes.length;
                v.x = Math.round(ring * Math.cos(angle));
                v.y = Math.round(ring * 0.62 * Math.sin(angle));
                v.fixed = false;
            });
        }
        const visEdges = shown.edges.map(toVisEdge);

        const nodeIds = new Set(visNodes.map(n => n.id));
        const edgeIds = new Set(visEdges.map(e => e.id));
        nodes.remove(nodes.getIds().filter(id => !nodeIds.has(id)));
        edges.remove(edges.getIds().filter(id => !edgeIds.has(id)));
        nodes.update(visNodes);
        edges.update(visEdges);

        if (refit) {
            setTimeout(() => network && network.fit({animation: {duration: 400}}), 150);
        }

        // banner for empty states
        const links = data.edges.filter(e => e.kind !== 'endpoint').length;
        if (!data.nodes.length) {
            showBanner(S.empty);
        } else if (state.view === 'l2' && !links && data.nodes.filter(n => n.kind === 'device').length > 1) {
            showBanner(S.no_links);
        } else if (mode === 'sites') {
            showBanner(S.sites_overview.replace(':count', data.nodes.filter(n => n.kind === 'device').length).replace(':sites', shown.nodes.length));
        } else {
            showBanner('');
        }
        document.getElementById('an-updated').textContent = S.updated.replace(':time', new Date().toLocaleTimeString());
    }

    function showBanner(text) {
        banner.textContent = text;
        banner.style.display = text ? 'block' : 'none';
    }

    async function load(refit) {
        if (state.loading) {
            return;
        }
        state.loading = true;
        try {
            const data = await A.fetchJson(A.withQuery(cfg.urls.data, {view: state.view, endpoints: state.endpoints && state.view === 'l2', group: state.group}));
            applyData(data, refit);
        } catch (error) {
            showBanner(error.message);
        } finally {
            state.loading = false;
        }
    }

    function persist() {
        localStorage.setItem('ahuva-topology', JSON.stringify({view: state.view, endpoints: state.endpoints, layout: state.layout}));
    }

    function rebuild() {
        persist();
        clearHighlight(false);
        nodes.clear();
        edges.clear();
        createNetwork();
        load(true);
    }

    // ---- details panel ----

    function dl(rows) {
        return '<dl>' + rows.filter(r => r[1] !== null && r[1] !== undefined && r[1] !== '').map(r => '<dt>' + A.esc(r[0]) + '</dt><dd>' + (r[2] ? r[1] : A.esc(r[1])) + '</dd>').join('') + '</dl>';
    }

    function showNode(n) {
        let html = '<h4>' + A.typeIcon(n.glyph, '') + ' ' + A.esc(n.label) + '</h4>';
        if (n.kind === 'device') {
            html += dl([
                ['Type', n.type_label],
                ['Status', n.status],
                ['IP', n.ip],
                ['OS', n.os],
                ['Hardware', n.hardware],
                ['Location', n.location],
                [S.issues, n.issues ? '<span class="an-badge ' + (n.issue_level === 'critical' ? 'crit' : 'warn') + '">' + A.esc(n.issues) + '</span>' : null, true],
            ]);
            html += '<a class="btn btn-primary btn-xs" href="' + A.esc(n.url) + '">' + A.esc(S.open_device) + '</a> ';
            html += '<a class="btn btn-default btn-xs" href="' + A.esc(A.withQuery(cfg.urls.endpoints, {device_id: n.device_id})) + '">' + A.esc(S.show_endpoints_here) + '</a>';
        } else if (n.kind === 'endpoint') {
            html += dl([
                ['Type', A.esc(n.type_label) + ' ' + A.confidence(n.confidence), true],
                ['Brand', n.brand],
                ['Vendor', n.vendor],
                ['IP', n.ip],
                ['MAC', n.mac],
                ['Port', n.port + (n.indirect ? ' (uplink)' : '')],
                ['VLAN', n.vlan],
            ]);
            if (n.reasons && n.reasons.length) {
                html += '<ul class="an-reasons">' + n.reasons.map(r => '<li>' + A.esc(r) + '</li>').join('') + '</ul>';
            }
        } else if (n.kind === 'endpoint-group') {
            html += '<p>' + A.esc(n.type_label) + '</p><ul class="an-reasons">' + (n.summary || []).map(s => '<li>' + A.esc(s) + '</li>').join('') + '</ul>';
            html += '<a class="btn btn-default btn-xs" href="' + A.esc(A.withQuery(cfg.urls.endpoints, {port_id: n.port_id})) + '">' + A.esc(S.end_devices) + '</a>';
        } else {
            html += dl([['Type', n.type_label]]);
        }
        side.innerHTML = html;
    }

    function showEdge(e) {
        const a = byId[e.from];
        const b = byId[e.to];
        let html = '<h4><i class="fa fa-link"></i> ' + A.esc((a ? a.label : e.from) + ' ↔ ' + (b ? b.label : e.to)) + '</h4>';
        html += dl([
            [a ? a.label : 'A', e.from_port],
            [b ? b.label : 'B', e.to_port],
            ['Speed', e.speed_label],
            [S.utilization, e.utilization !== null && e.utilization !== undefined ? e.utilization + '%' : null],
            ['Status', e.status === 'blocking' ? S.blocked : e.status],
            ['Protocol', e.protocol],
            ['LAG', e.lag ? 'yes' : null],
        ]);
        side.innerHTML = html;
    }

    // ---- path trace ----

    function clearHighlight(redraw) {
        state.highlight = null;
        state.ghosts = [];
        if (redraw !== false && state.data) {
            applyData(state.data, false);
        }
    }

    async function tracePath(from, to) {
        try {
            const result = await A.fetchJson(A.withQuery(cfg.urls.path, {from: from, to: to, endpoints: state.endpoints}));
            if (!result.found) {
                A.notify(S.trace_none, 'warning');
                clearHighlight();
                return;
            }
            state.highlight = {nodes: new Set(result.nodes), edges: new Set(result.edges)};
            if (grouping(state.data) && result.nodes.some(id => !nodes.get(id))) {
                // the path leaves the open site: show every device
                state.site = ALL_SITES;
                nodes.clear();
                edges.clear();
                createNetwork();
            }
            applyData(state.data, false);
            network.fit({nodes: result.nodes, animation: {duration: 400}});
            let html = '<h4><i class="fa fa-route"></i> ' + A.esc(S.trace_found.replace(':hops', result.edges.length)) + '</h4><ol class="an-reasons">';
            result.nodes.forEach(function (id, i) {
                const n = byId[id];
                html += '<li>' + A.esc(n ? n.label : id);
                const e = edgeById[result.edges[i]];
                if (e && e.label) {
                    html += ' <span class="an-muted">— ' + A.esc(e.label) + (e.speed_label ? ', ' + A.esc(e.speed_label) : '') + '</span>';
                }
                html += '</li>';
            });
            side.innerHTML = html + '</ol>';
        } catch (error) {
            A.notify(error.message, 'error');
        }
    }

    function onClick(params) {
        const nodeId = params.nodes[0];
        if (nodeId && byId[nodeId] && byId[nodeId].kind === 'site') {
            openSite(byId[nodeId].site);
            return;
        }
        if (state.traceMode && nodeId) {
            if (state.traceMode === 1) {
                state.traceFrom = nodeId;
                state.traceMode = 2;
                side.innerHTML = '<p>' + A.esc(S.trace_pick_end) + '</p>';
            } else {
                state.traceMode = 0;
                document.getElementById('an-trace').classList.remove('active');
                tracePath(state.traceFrom, nodeId);
            }
            return;
        }
        if (nodeId && byId[nodeId]) {
            showNode(byId[nodeId]);
        } else if (params.edges[0] && edgeById[params.edges[0]]) {
            showEdge(edgeById[params.edges[0]]);
        } else if (state.highlight) {
            clearHighlight();
        }
    }

    // ---- history ----

    async function loadHistory() {
        const menu = document.getElementById('an-history');
        if (!menu) {
            return;
        }
        menu.innerHTML = '<li class="dropdown-header">…</li>';
        try {
            const list = await A.fetchJson(cfg.urls.snapshots);
            if (!list.length) {
                menu.innerHTML = '<li class="dropdown-header">' + A.esc(S.history_none) + '</li>';
                return;
            }
            menu.innerHTML = list.map(s => '<li><a href="#" data-snapshot="' + A.esc(s.id) + '">' + A.esc(new Date(s.taken_at).toLocaleString()) + ' <span class="an-muted">(' + A.esc(s.node_count) + ' / ' + A.esc(s.edge_count) + ')</span></a></li>').join('');
        } catch (error) {
            menu.innerHTML = '<li class="dropdown-header">' + A.esc(error.message) + '</li>';
        }
    }

    async function showDiff(id) {
        try {
            const diff = await A.fetchJson(cfg.urls.diff.replace('__ID__', id));
            const list = (obj, render) => Object.keys(obj).length ? '<ul class="an-reasons">' + Object.keys(obj).map(k => '<li>' + render(k, obj[k]) + '</li>').join('') + '</ul>' : '<p class="an-muted">—</p>';
            const nodeName = (k, v) => A.esc(v);
            const edgeName = (k, e) => A.esc(((byId[e.from] || {}).label || e.from) + ' ↔ ' + ((byId[e.to] || {}).label || e.to) + (e.label ? ' (' + e.label + ')' : ''));
            side.innerHTML = '<h4><i class="fa fa-clock-rotate-left"></i> ' + A.esc(S.history_since.replace(':time', new Date(diff.snapshot.taken_at).toLocaleString())) + '</h4>'
                + '<b>+ devices</b>' + list(diff.added_nodes, nodeName)
                + '<b>− devices</b>' + list(diff.removed_nodes, nodeName)
                + '<b>+ links</b>' + list(diff.added_edges, edgeName)
                + '<b>− links</b>' + list(diff.removed_edges, edgeName);
            // draw lost links as red ghosts and highlight new ones
            state.ghosts = Object.keys(diff.removed_edges).map(k => Object.assign({id: 'ghost-' + k, kind: 'link', ghost: true, status: 'down'}, diff.removed_edges[k]));
            const added = new Set(Object.keys(diff.added_edges).map(k => 'l' + k));
            const addedNodes = new Set(Object.keys(diff.added_nodes));
            state.highlight = added.size || addedNodes.size ? {nodes: new Set([...addedNodes, ...[...added].flatMap(id => edgeById[id] ? [edgeById[id].from, edgeById[id].to] : [])]), edges: added} : null;
            applyData(state.data, false);
        } catch (error) {
            A.notify(error.message, 'error');
        }
    }

    // ---- export ----

    function exportDrawio() {
        const xp = palette();
        const positions = network.getPositions();
        const xml = [];
        const escXml = s => String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        xml.push('<mxfile host="Ahuva NMS"><diagram name="Ahuva NMS topology"><mxGraphModel><root><mxCell id="0"/><mxCell id="1" parent="0"/>');
        let i = 2;
        const ids = {};
        state.data.nodes.forEach(function (n) {
            const pos = positions[n.id] || {x: 0, y: 0};
            const id = 'n' + (i++);
            ids[n.id] = id;
            const shape = n.kind === 'subnet' ? 'ellipse;shape=cloud' : (n.kind === 'device' ? 'rounded=1' : 'ellipse');
            const label = n.label + '\n' + (n.type_label || '') + (n.ip ? '\n' + n.ip : '');
            xml.push('<mxCell id="' + id + '" value="' + escXml(label) + '" style="' + shape + ';whiteSpace=wrap;html=0;fillColor=' + xp.nodeBg + ';fontColor=' + xp.label + ';strokeColor=' + typeColour(n.type, xp) + ';" vertex="1" parent="1"><mxGeometry x="' + Math.round(pos.x * 1.4) + '" y="' + Math.round(pos.y * 1.4) + '" width="' + (n.kind === 'device' ? 140 : 110) + '" height="' + (n.kind === 'device' ? 60 : 46) + '" as="geometry"/></mxCell>');
        });
        state.data.edges.forEach(function (e) {
            if (!ids[e.from] || !ids[e.to]) {
                return;
            }
            const dashed = e.status !== 'up' || e.kind === 'inferred' ? 'dashed=1;' : '';
            xml.push('<mxCell id="e' + (i++) + '" value="' + escXml(e.kind === 'endpoint' ? '' : e.label) + '" style="endArrow=none;' + dashed + 'strokeColor=' + (e.status === 'down' ? xp.down : xp.grey) + ';fontSize=9;" edge="1" parent="1" source="' + ids[e.from] + '" target="' + ids[e.to] + '"><mxGeometry relative="1" as="geometry"/></mxCell>');
        });
        xml.push('</root></mxGraphModel></diagram></mxfile>');
        A.download('ahuva-topology-' + new Date().toISOString().slice(0, 10) + '.drawio', xml.join(''), 'application/xml');
    }

    function exportPng() {
        const source = canvas.querySelector('canvas');
        if (!source) {
            return;
        }
        const out = document.createElement('canvas');
        out.width = source.width;
        out.height = source.height;
        const ctx = out.getContext('2d');
        ctx.fillStyle = palette().background;
        ctx.fillRect(0, 0, out.width, out.height);
        ctx.drawImage(source, 0, 0);
        out.toBlob(blob => A.download('ahuva-topology-' + new Date().toISOString().slice(0, 10) + '.png', blob));
    }

    // ---- search ----

    function search(query) {
        query = query.trim().toLowerCase();
        if (!query || !state.data) {
            return;
        }
        const macQuery = query.replace(/[^0-9a-f]/g, '');
        const match = state.data.nodes.find(function (n) {
            return [n.label, n.ip, n.brand, n.vendor].some(v => v && String(v).toLowerCase().indexOf(query) !== -1)
                || (macQuery.length >= 4 && n.mac && n.mac.replace(/[^0-9a-f]/g, '').indexOf(macQuery) !== -1);
        });
        if (!match) {
            A.notify(state.endpoints ? query + ': ?' : query + ': ? (' + S.end_devices + ')', 'warning');
            return;
        }
        if (!nodes.get(match.id) && grouping(state.data)) {
            // the device is inside a closed site: open its site, then move to it
            state.site = match.kind === 'device' ? siteOf(match) : ALL_SITES;
            applyData(state.data, false);
            setTimeout(() => search(query), 400);
            return;
        }
        network.selectNodes([match.id]);
        network.focus(match.id, {scale: 1.3, animation: {duration: 500}});
        showNode(match);
    }

    // ---- live refresh ----

    function schedule() {
        clearInterval(state.timer);
        state.timer = setInterval(function () {
            if (state.live && !document.hidden && !state.traceMode) {
                load(false);
            }
        }, (cfg.refreshSeconds || 30) * 1000);
    }

    function setLive(live) {
        state.live = live;
        document.getElementById('an-live-dot').classList.toggle('paused', !live);
        document.getElementById('an-live-text').textContent = live ? S.live : S.paused;
        if (live) {
            load(false);
        }
    }

    // ---- wire up the toolbar ----

    function setActive(selector, attr, value) {
        root.querySelectorAll(selector).forEach(b => b.classList.toggle('active', b.getAttribute(attr) === value));
    }

    root.querySelectorAll('[data-view]').forEach(b => b.addEventListener('click', function () {
        state.view = this.dataset.view;
        setActive('[data-view]', 'data-view', state.view);
        document.getElementById('an-endpoints').disabled = state.view === 'l3';
        rebuild();
    }));
    root.querySelectorAll('[data-layout]').forEach(b => b.addEventListener('click', function () {
        state.layout = this.dataset.layout;
        setActive('[data-layout]', 'data-layout', state.layout);
        rebuild();
    }));
    const endpointsBox = document.getElementById('an-endpoints');
    endpointsBox.checked = state.endpoints;
    endpointsBox.addEventListener('change', function () {
        state.endpoints = this.checked;
        rebuild();
    });
    document.getElementById('an-group').addEventListener('change', function () {
        state.group = this.value;
        rebuild();
    });
    const sitesButton = document.getElementById('an-sites');
    if (sitesButton) {
        sitesButton.addEventListener('click', function () {
            openSite(null);
        });
    }

    document.getElementById('an-search').addEventListener('keydown', function (event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            search(this.value);
        }
    });
    document.getElementById('an-fit').addEventListener('click', () => network.fit({animation: {duration: 400}}));
    document.getElementById('an-live').addEventListener('click', () => setLive(!state.live));
    document.getElementById('an-trace').addEventListener('click', function () {
        if (state.traceMode) {
            state.traceMode = 0;
            this.classList.remove('active');
            clearHighlight();
            return;
        }
        clearHighlight();
        state.traceMode = 1;
        this.classList.add('active');
        side.innerHTML = '<p>' + A.esc(S.trace_help) + '</p>';
    });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && (state.traceMode || state.highlight)) {
            state.traceMode = 0;
            document.getElementById('an-trace').classList.remove('active');
            clearHighlight();
        }
    });
    root.querySelectorAll('[data-export]').forEach(a => a.addEventListener('click', function (event) {
        event.preventDefault();
        if (!state.data) {
            return;
        }
        if (this.dataset.export === 'png') {
            exportPng();
        } else if (this.dataset.export === 'drawio') {
            exportDrawio();
        } else {
            A.download('ahuva-topology-' + new Date().toISOString().slice(0, 10) + '.json', JSON.stringify(state.data, null, 2), 'application/json');
        }
    }));
    const historyBtn = document.getElementById('an-history-btn');
    if (historyBtn) {
        historyBtn.addEventListener('click', loadHistory);
        document.getElementById('an-history').addEventListener('click', function (event) {
            const link = event.target.closest('[data-snapshot]');
            if (link) {
                event.preventDefault();
                showDiff(link.dataset.snapshot);
            }
        });
    }

    setActive('[data-view]', 'data-view', state.view);
    setActive('[data-layout]', 'data-layout', state.layout);
    endpointsBox.disabled = state.view === 'l3';

    // redraw with the new colours when the theme or light/dark changes
    function recolour() {
        if (network && state.data) {
            applyData(state.data, false);
            network.redraw();
        }
    }
    document.addEventListener('ahuva:themechange', recolour);
    new MutationObserver(recolour).observe(document.documentElement, {attributes: true, attributeFilter: ['class', 'data-mode', 'data-theme', 'data-icons']});

    // the icon font must be ready before the canvas draws glyphs
    const fontReady = document.fonts && document.fonts.load ? document.fonts.load('900 16px "Font Awesome 6 Free"', '\uf6ff') : Promise.resolve();
    Promise.all([fontReady.catch(() => null), loadSprite()]).then(function () {
        createNetwork();
        load(true);
        schedule();
    });
})();
