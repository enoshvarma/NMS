/*
 * Ahuva NMS network health page.
 * Copyright (C) 2026 Ahuva Enosh Varma. GNU GPL v3 or later.
 */
(function () {
    'use strict';

    const root = document.getElementById('ahuva-health');
    if (!root) {
        return;
    }

    const A = window.Ahuva;
    const cfg = JSON.parse(root.dataset.config);
    const S = cfg.strings;
    const SEV_ICON = {critical: 'fa-circle-exclamation', warning: 'fa-triangle-exclamation', info: 'fa-circle-info'};
    const SEV_CLASS = {critical: 'crit', warning: 'warn', info: 'info'};

    function stat(value, label, cls, extra) {
        return '<div class="an-stat ' + (cls || '') + '"><div class="v">' + A.esc(value) + '</div><div class="l">' + A.esc(label) + (extra ? ' <span class="an-badge accent">' + A.esc(extra) + '</span>' : '') + '</div></div>';
    }

    function issue(i, resolved) {
        let html = '<div class="an-issue ' + A.esc(i.severity) + (i.acknowledged ? ' acknowledged' : '') + '">';
        html += '<span class="an-badge ' + (SEV_CLASS[i.severity] || '') + '"><i class="fa ' + (SEV_ICON[i.severity] || 'fa-circle-info') + '"></i> ' + A.esc(i.type_label) + '</span>';
        if (i.count > 1) {
            html += '<span class="an-badge">×' + A.esc(i.count) + '</span>';
        }
        if (i.acknowledged) {
            html += '<span class="an-badge">' + A.esc(S.acknowledged_by.replace(':user', i.acknowledged_by || '')) + '</span>';
        }
        html += '<div class="t">' + A.esc(i.title) + '</div>';
        const local = [];
        if (i.device) {
            local.push(i.device_url ? '<a href="' + A.esc(i.device_url) + '">' + A.esc(i.device) + '</a>' : A.esc(i.device));
        }
        if (i.port) {
            local.push(i.port_url ? '<a href="' + A.esc(i.port_url) + '">' + A.esc(i.port) + '</a>' : A.esc(i.port));
        }
        let where = local.join(' / ');
        if (i.remote_device && i.remote_device !== i.device) {
            where += ' ↔ ' + A.esc(i.remote_device) + (i.remote_port ? ' / ' + A.esc(i.remote_port) : '');
        } else if (i.remote_port && i.remote_port !== i.port) {
            where += ' ↔ ' + A.esc(i.remote_port);
        }
        html += '<div class="an-small an-muted">' + where;
        html += (where ? ' · ' : '') + A.esc(resolved
            ? 'resolved ' + A.ago(i.resolved_at)
            : S.seen.replace(':first', A.ago(i.first_seen)).replace(':last', A.ago(i.last_seen)));
        html += '</div>';
        if (i.advice) {
            html += '<div class="advice"><b>' + A.esc(S.advice) + ':</b> ' + A.esc(i.advice) + '</div>';
        }
        if (!resolved && cfg.canAcknowledge) {
            html += '<div style="margin-top:6px"><button type="button" class="btn btn-default btn-xs" data-ack="' + A.esc(i.id) + '" data-value="' + (i.acknowledged ? '0' : '1') + '">' + A.esc(i.acknowledged ? S.unacknowledge : S.acknowledge) + '</button></div>';
        }
        return html + '</div>';
    }

    async function load() {
        try {
            const data = await A.fetchJson(cfg.urls.data);
            const s = data.summary;
            document.getElementById('an-stats').innerHTML = [
                stat(s.critical, S.summary.critical, s.critical ? 'crit' : 'ok'),
                stat(s.warning, S.summary.warning, s.warning ? 'warn' : 'ok'),
                stat(s.loops, S.summary.loops, s.loops ? 'crit' : 'ok'),
                stat(s.storms, S.summary.storms, s.storms ? 'crit' : 'ok'),
                stat(s.stp, S.summary.stp, s.stp ? 'warn' : 'ok'),
                '<a href="' + A.esc(cfg.urls.endpoints) + '" style="text-decoration:none;color:inherit">' + stat(s.endpoints, S.summary.endpoints, '', s.endpoints_new_24h ? '+' + s.endpoints_new_24h + ' ' + S.summary.new_24h : '') + '</a>',
            ].join('');
            document.getElementById('an-active').innerHTML = data.active.length
                ? data.active.map(i => issue(i, false)).join('')
                : '<div class="an-card an-empty"><i class="fa fa-circle-check" style="color:var(--an-ok)"></i> ' + A.esc(S.all_clear) + '</div>';
            document.getElementById('an-recent').innerHTML = data.recent.map(i => issue(i, true)).join('');
            document.getElementById('an-recent-count').textContent = data.recent.length;
            document.getElementById('an-last-check').textContent = data.last_check ? S.last_check.replace(':time', A.ago(data.last_check)) : S.never_checked;
        } catch (error) {
            document.getElementById('an-active').innerHTML = '<div class="an-empty">' + A.esc(error.message) + '</div>';
        }
    }

    root.addEventListener('click', async function (event) {
        const ack = event.target.closest('[data-ack]');
        if (!ack) {
            return;
        }
        try {
            await A.fetchJson(cfg.urls.acknowledge.replace('__ID__', ack.dataset.ack), {method: 'POST', body: {acknowledge: ack.dataset.value === '1'}});
        } catch (error) {
            A.notify(error.message, 'error');
        }
        load();
    });

    const check = document.getElementById('an-check');
    if (check) {
        check.addEventListener('click', async function () {
            this.disabled = true;
            try {
                const data = await A.fetchJson(cfg.urls.check, {method: 'POST'});
                A.notify(data.message, 'info');
                setTimeout(load, 4000);
                setTimeout(load, 12000);
            } catch (error) {
                A.notify(error.message, 'error');
            } finally {
                setTimeout(() => this.disabled = false, 5000);
            }
        });
    }

    load();
    setInterval(() => !document.hidden && load(), 30000);
})();
