/*
 * Ahuva NMS device discovery page.
 * Copyright (C) 2026 Ahuva Enosh Varma. GNU GPL v3 or later.
 */
(function () {
    'use strict';

    const root = document.getElementById('ahuva-discovery');
    if (!root) {
        return;
    }

    const A = window.Ahuva;
    const cfg = JSON.parse(root.dataset.config);
    const S = cfg.strings;
    const body = document.getElementById('an-hosts');
    const state = {status: 'new', recommendation: 'all', search: '', run: null, poll: null, searchTimer: null, hosts: {}};

    const REC_CLASS = {add: 'ok', needs_snmp: 'warn', add_ping: 'info', track: 'accent', none: ''};
    const PORT_NAMES = {22: 'SSH', 23: 'Telnet', 80: 'HTTP', 139: 'NetBIOS', 443: 'HTTPS', 445: 'SMB', 515: 'LPD', 548: 'AFP', 554: 'RTSP', 631: 'IPP', 3389: 'RDP', 4370: 'ZK', 5000: 'NAS', 5060: 'SIP', 8000: 'Video', 8080: 'HTTP-alt', 8291: 'Winbox', 9100: 'Printer', 37777: 'DVR', 62078: 'iPhone'};

    function hostRow(h) {
        const name = h.name || h.hostname || h.ip || h.address;
        let device = '<b>' + A.esc(name) + '</b>';
        if (h.brand || h.vendor) {
            device += '<br><span class="an-muted an-small">' + A.esc(h.brand || h.vendor) + '</span>';
        }
        if (h.sys_descr) {
            device += '<br><span class="an-muted an-small" title="' + A.esc(h.sys_descr) + '">' + A.esc(h.sys_descr.slice(0, 70)) + (h.sys_descr.length > 70 ? '…' : '') + '</span>';
        }

        let type = A.typeIcon(h.glyph, h.type_label) + '<br>' + A.confidence(h.confidence) + ' <span class="an-small an-muted">' + A.esc(h.confidence) + '%</span>';
        if (h.reasons && h.reasons.length) {
            type += ' <a href="#" class="an-small" data-why="' + A.esc(h.id) + '">' + A.esc(S.why) + '</a>';
            type += '<ul class="an-reasons an-small an-muted" id="why-' + A.esc(h.id) + '" style="display:none;padding-left:16px;margin:4px 0 0">' + h.reasons.map(r => '<li>' + A.esc(r) + '</li>').join('') + '</ul>';
        }

        let address = A.esc(h.ip || '—');
        if (h.mac) {
            address += '<br><span class="an-small an-muted">' + A.esc(h.mac) + '</span>';
        }
        if (h.vendor && h.vendor !== h.brand) {
            address += '<br><span class="an-small an-muted">' + A.esc(h.vendor) + '</span>';
        }

        let details = '';
        if (h.snmp) {
            details += '<span class="an-badge ok">SNMP ' + A.esc(h.snmp) + '</span>';
        }
        if (h.ping === true) {
            details += '<span class="an-badge">ping</span>';
        }
        (h.ports || []).forEach(p => details += '<span class="an-badge" title="TCP ' + A.esc(p) + '">' + A.esc(PORT_NAMES[p] || p) + '</span>');
        if (h.http_title) {
            details += '<br><span class="an-small an-muted"><i class="fa fa-globe"></i> ' + A.esc(h.http_title) + '</span>';
        }
        if (h.seen_via) {
            details += '<br><span class="an-small an-muted">' + A.esc(S.seen_via) + ': ' + A.esc(h.seen_via) + '</span>';
        } else if (h.sources && h.sources.length) {
            details += '<br><span class="an-small an-muted">' + A.esc(S.seen_via) + ': ' + A.esc(h.sources.join(', ')) + '</span>';
        }

        const recommendation = '<span class="an-badge ' + (REC_CLASS[h.recommendation] || '') + '">' + A.esc(S.recommendation[h.recommendation] || h.recommendation) + '</span>'
            + '<br><span class="an-small">' + A.esc(h.reason || '') + '</span>';

        let actions = '';
        if (h.device_url) {
            actions += '<a class="btn btn-default btn-xs" href="' + A.esc(h.device_url) + '"><i class="fa fa-arrow-up-right-from-square"></i></a> ';
        } else if (h.status !== 'ignored' && h.ip && h.monitorable) {
            if (h.snmp) {
                actions += '<button type="button" class="btn btn-success btn-xs" data-add="' + A.esc(h.id) + '"><i class="fa fa-plus"></i> ' + A.esc(S.add) + '</button> ';
            }
            if (h.ping) {
                actions += '<button type="button" class="btn btn-default btn-xs" data-add="' + A.esc(h.id) + '" data-ping="1">' + A.esc(S.add_ping) + '</button> ';
            }
        }
        if (!h.device_url) {
            actions += h.status === 'ignored'
                ? '<button type="button" class="btn btn-link btn-xs" data-ignore="' + A.esc(h.id) + '" data-value="0">' + A.esc(S.unignore) + '</button>'
                : '<button type="button" class="btn btn-link btn-xs" data-ignore="' + A.esc(h.id) + '" data-value="1">' + A.esc(S.ignore) + '</button>';
        }

        return '<tr data-host="' + A.esc(h.id) + '"><td>' + device + '</td><td>' + type + '</td><td>' + address + '</td><td>' + details + '</td><td style="max-width:320px">' + recommendation + '</td><td style="white-space:nowrap">' + actions + '</td></tr>';
    }

    async function loadHosts() {
        try {
            const data = await A.fetchJson(A.withQuery(cfg.urls.hosts, {status: state.status, recommendation: state.recommendation, search: state.search}));
            state.hosts = {};
            data.hosts.forEach(h => state.hosts[h.id] = h);
            body.innerHTML = data.hosts.length ? data.hosts.map(hostRow).join('') : '<tr><td colspan="6" class="an-empty">' + A.esc(S.none_found) + '</td></tr>';
            document.getElementById('an-total').textContent = data.total + (data.total > data.hosts.length ? ' (' + data.hosts.length + ')' : '');
            root.querySelector('[data-count="new"]').textContent = data.counts.new || '';
            root.querySelector('[data-count="known"]').textContent = data.counts.monitored || '';
            root.querySelector('[data-count="ignored"]').textContent = data.counts.ignored || '';
            const addAll = document.getElementById('an-add-recommended');
            addAll.style.display = data.counts.recommended ? '' : 'none';
            document.getElementById('an-recommended-count').textContent = data.counts.recommended;
            showRun(data.last_run, false);
        } catch (error) {
            body.innerHTML = '<tr><td colspan="6" class="an-empty">' + A.esc(error.message) + '</td></tr>';
        }
    }

    function showRun(run, fromPoll) {
        const progress = document.getElementById('an-scan-progress');
        const button = document.getElementById('an-scan');
        if (!run) {
            document.getElementById('an-last-scan').textContent = S.never;
            return;
        }
        const active = run.status === 'queued' || run.status === 'running';
        button.disabled = active;
        button.innerHTML = active ? '<i class="fa fa-spinner fa-spin"></i> ' + A.esc(S.scanning) : '<i class="fa fa-satellite-dish"></i> ' + A.esc(S.scan_now);
        progress.style.display = active ? '' : 'none';
        if (active) {
            const pct = run.targets ? Math.min(100, Math.round(run.scanned / run.targets * 100)) : 2;
            document.getElementById('an-progress-bar').style.width = Math.max(2, pct) + '%';
            document.getElementById('an-progress-text').textContent = S.progress.replace(':scanned', run.scanned || 0).replace(':targets', run.targets || 0).replace(':alive', run.alive || 0).replace(':snmp', run.snmp || 0);
            if (!state.poll) {
                pollRun(run.id);
            }
        } else {
            let text = S.last_scan.replace(':time', A.ago(run.finished_at || run.started_at || run.created_at));
            text += ' — ' + S.progress.replace(':scanned', run.scanned || 0).replace(':targets', run.targets || 0).replace(':alive', run.alive || 0).replace(':snmp', run.snmp || 0);
            if (run.status === 'failed' && run.message) {
                text += ' — ' + run.message;
            }
            document.getElementById('an-last-scan').textContent = text;
            if (fromPoll) {
                stopPolling();
                loadHosts();
            }
        }
    }

    function stopPolling() {
        clearInterval(state.poll);
        state.poll = null;
    }

    function pollRun(id) {
        let ticks = 0;
        state.poll = setInterval(async function () {
            ticks++;
            try {
                const data = await A.fetchJson(cfg.urls.run.replace('__ID__', id));
                showRun(data.run, true);
                if (ticks % 4 === 0) {
                    loadHosts();
                }
            } catch (error) {
                stopPolling();
            }
        }, 2000);
    }

    document.getElementById('an-scan').addEventListener('click', async function () {
        try {
            const data = await A.fetchJson(cfg.urls.scan, {method: 'POST'});
            if (data.message) {
                A.notify(data.message, 'info');
            }
            showRun(data.run, false);
        } catch (error) {
            A.notify(error.message, 'error');
            document.getElementById('an-settings').classList.add('in');
        }
    });

    document.getElementById('an-add-recommended').addEventListener('click', async function () {
        this.disabled = true;
        try {
            const data = await A.fetchJson(cfg.urls.addRecommended, {method: 'POST'});
            A.notify(data.message, data.added ? 'success' : 'warning');
            (data.failed || []).slice(0, 5).forEach(f => A.notify(f, 'warning'));
        } catch (error) {
            A.notify(error.message, 'error');
        } finally {
            this.disabled = false;
            loadHosts();
        }
    });

    body.addEventListener('click', async function (event) {
        const why = event.target.closest('[data-why]');
        if (why) {
            event.preventDefault();
            const list = document.getElementById('why-' + why.dataset.why);
            if (list) {
                list.style.display = list.style.display === 'none' ? '' : 'none';
            }
            return;
        }
        const add = event.target.closest('[data-add]');
        if (add) {
            add.disabled = true;
            add.innerHTML = '<i class="fa fa-spinner fa-spin"></i>';
            try {
                const data = await A.fetchJson(cfg.urls.add.replace('__ID__', add.dataset.add), {method: 'POST', body: {ping_only: !!add.dataset.ping}});
                A.notify(data.message, 'success');
            } catch (error) {
                A.notify(error.message, 'error');
            }
            loadHosts();
            return;
        }
        const ignore = event.target.closest('[data-ignore]');
        if (ignore) {
            try {
                await A.fetchJson(cfg.urls.ignore.replace('__ID__', ignore.dataset.ignore), {method: 'POST', body: {ignore: ignore.dataset.value === '1'}});
            } catch (error) {
                A.notify(error.message, 'error');
            }
            loadHosts();
        }
    });

    root.querySelectorAll('[data-status]').forEach(chip => chip.addEventListener('click', function () {
        state.status = this.dataset.status;
        root.querySelectorAll('[data-status]').forEach(c => c.classList.toggle('active', c === this));
        loadHosts();
    }));
    document.getElementById('an-recommendation').addEventListener('change', function () {
        state.recommendation = this.value;
        loadHosts();
    });
    document.getElementById('an-search').addEventListener('input', function () {
        clearTimeout(state.searchTimer);
        state.searchTimer = setTimeout(() => {
            state.search = this.value.trim();
            loadHosts();
        }, 300);
    });

    const form = document.getElementById('an-settings-form');
    form.addEventListener('submit', async function (event) {
        event.preventDefault();
        const payload = {
            networks: form.networks.value,
            exclude: form.exclude.value,
            scan_interval: parseInt(form.scan_interval.value, 10) || 0,
            enabled: form.enabled.checked,
            tcp_probes: form.tcp_probes.checked,
            auto_add: form.auto_add.checked,
        };
        try {
            const data = await A.fetchJson(cfg.urls.settings, {method: 'POST', body: payload});
            form.networks.value = data.networks.join('\n');
            form.exclude.value = data.exclude.join('\n');
            A.notify(data.message + ' (' + data.targets + ')', 'success');
        } catch (error) {
            A.notify(error.message, 'error');
        }
    });

    loadHosts();
    setInterval(function () {
        if (!document.hidden && !state.poll) {
            loadHosts();
        }
    }, 60000);
})();
