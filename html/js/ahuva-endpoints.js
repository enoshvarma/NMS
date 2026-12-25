/*
 * Ahuva NMS end devices page.
 * Copyright (C) 2026 Ahuva Enosh Varma. GNU GPL v3 or later.
 */
(function () {
    'use strict';

    const root = document.getElementById('ahuva-endpoints');
    if (!root) {
        return;
    }

    const A = window.Ahuva;
    const cfg = JSON.parse(root.dataset.config);
    const S = cfg.strings;
    const filters = cfg.filters || {};
    const state = {
        search: filters.search || '',
        type: filters.type || '',
        device_id: filters.device_id || '',
        port_id: filters.port_id || '',
        page: 1,
        per_page: 50,
        sort: 'last_seen',
        direction: 'desc',
        timer: null,
    };

    document.getElementById('an-search').value = state.search;
    if (state.device_id || state.port_id) {
        document.getElementById('an-filter-note').innerHTML = '<a href="?">✕</a> ' + A.esc(state.port_id ? 'port ' + state.port_id : 'device ' + state.device_id);
    }

    function params(extra) {
        return Object.assign({search: state.search, type: state.type, device_id: state.device_id, port_id: state.port_id}, extra || {});
    }

    function row(e) {
        let type = A.typeIcon(e.glyph, e.type_label);
        type += '<br><span title="' + A.esc((e.reasons || []).join('\n')) + '">' + A.confidence(e.confidence) + ' <span class="an-small an-muted">' + A.esc(S.confidence.replace(':value', e.confidence)) + '</span></span>';
        let location = '';
        if (e.switch) {
            location = (e.switch_url ? '<a href="' + A.esc(e.switch_url) + '">' + A.esc(e.switch) + '</a>' : A.esc(e.switch));
            if (e.port) {
                location += ' / ' + (e.port_url ? '<a href="' + A.esc(e.port_url) + '">' + A.esc(e.port) + '</a>' : A.esc(e.port));
            }
            if (e.port_alias) {
                location += '<br><span class="an-small an-muted">' + A.esc(e.port_alias) + '</span>';
            }
            if (e.indirect) {
                location += '<br><span class="an-small an-muted"><i class="fa fa-arrow-turn-up"></i> ' + A.esc(S.behind) + '</span>';
            }
        }
        let name = A.esc(e.name || '');
        if (e.http_title && e.http_title !== e.name) {
            name += (name ? '<br>' : '') + '<span class="an-small an-muted"><i class="fa fa-globe"></i> ' + A.esc(e.http_title) + '</span>';
        }
        let brand = A.esc(e.brand || '');
        if (e.vendor && e.vendor !== e.brand) {
            brand += (brand ? '<br>' : '') + '<span class="an-small an-muted">' + A.esc(e.vendor) + '</span>';
        }
        return '<tr><td>' + type + '</td><td>' + name + '</td><td>' + A.esc(e.ip || '') + '</td><td><span class="an-mono">' + A.esc(e.mac) + '</span></td><td>' + brand + '</td><td>' + location + '</td><td>' + A.esc(e.vlan || '') + '</td><td title="' + A.esc(e.last_seen || '') + '">' + A.esc(A.ago(e.last_seen)) + '</td></tr>';
    }

    function chips(summary) {
        const total = Object.values(summary).reduce((a, b) => a + b, 0);
        let html = '<button type="button" class="an-chip' + (state.type ? '' : ' active') + '" data-type="">' + A.esc(S.all_types) + ' <b>' + A.esc(total) + '</b></button>';
        Object.keys(summary).sort((a, b) => summary[b] - summary[a]).forEach(function (type) {
            const def = cfg.types[type] || {label: type, glyph: '\uf059'};
            html += '<button type="button" class="an-chip' + (state.type === type ? ' active' : '') + '" data-type="' + A.esc(type) + '"><i class="fa-solid">' + A.esc(def.glyph) + '</i> ' + A.esc(def.label) + ' <b>' + A.esc(summary[type]) + '</b></button>';
        });
        document.getElementById('an-types').innerHTML = html;
    }

    function pages(total) {
        const count = Math.max(1, Math.ceil(total / state.per_page));
        const list = [];
        const add = (p, label, disabled, active) => list.push('<li class="' + (disabled ? 'disabled' : '') + (active ? ' active' : '') + '"><a href="#" data-page="' + p + '">' + label + '</a></li>');
        add(state.page - 1, '&laquo;', state.page <= 1, false);
        for (let p = Math.max(1, state.page - 3); p <= Math.min(count, state.page + 3); p++) {
            add(p, String(p), false, p === state.page);
        }
        add(state.page + 1, '&raquo;', state.page >= count, false);
        document.getElementById('an-pages').innerHTML = list.join('');
    }

    async function load() {
        try {
            const data = await A.fetchJson(A.withQuery(cfg.urls.data, params({page: state.page, per_page: state.per_page, sort: state.sort, direction: state.direction})));
            document.getElementById('an-rows').innerHTML = data.rows.length ? data.rows.map(row).join('') : '<tr><td colspan="8" class="an-empty">' + A.esc(S.none) + '</td></tr>';
            document.getElementById('an-count').textContent = data.total ? ((data.page - 1) * data.per_page + 1) + '–' + Math.min(data.total, data.page * data.per_page) + ' / ' + data.total : '';
            chips(data.summary || {});
            pages(data.total);
            document.getElementById('an-export').href = A.withQuery(cfg.urls.export, params());
        } catch (error) {
            document.getElementById('an-rows').innerHTML = '<tr><td colspan="8" class="an-empty">' + A.esc(error.message) + '</td></tr>';
        }
    }

    document.getElementById('an-types').addEventListener('click', function (event) {
        const chip = event.target.closest('[data-type]');
        if (chip) {
            state.type = chip.dataset.type;
            state.page = 1;
            load();
        }
    });
    document.getElementById('an-pages').addEventListener('click', function (event) {
        const link = event.target.closest('[data-page]');
        if (link) {
            event.preventDefault();
            if (!link.parentElement.classList.contains('disabled')) {
                state.page = parseInt(link.dataset.page, 10);
                load();
            }
        }
    });
    document.getElementById('an-search').addEventListener('input', function () {
        clearTimeout(state.timer);
        state.timer = setTimeout(() => {
            state.search = this.value.trim();
            state.page = 1;
            load();
        }, 300);
    });
    document.getElementById('an-per-page').addEventListener('change', function () {
        state.per_page = parseInt(this.value, 10);
        state.page = 1;
        load();
    });
    root.querySelectorAll('th[data-sort]').forEach(th => th.addEventListener('click', function () {
        if (state.sort === this.dataset.sort) {
            state.direction = state.direction === 'asc' ? 'desc' : 'asc';
        } else {
            state.sort = this.dataset.sort;
            state.direction = 'asc';
        }
        load();
    }));

    load();
    setInterval(() => !document.hidden && load(), 60000);
})();
