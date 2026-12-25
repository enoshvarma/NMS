/*
 * Ahuva NMS: helpers shared by the network intelligence pages.
 * Copyright (C) 2026 Ahuva Enosh Varma. GNU GPL v3 or later.
 */
(function (window) {
    'use strict';

    const csrf = () => (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

    function esc(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    async function fetchJson(url, options) {
        options = options || {};
        const init = {
            method: options.method || 'GET',
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        };
        if (init.method !== 'GET') {
            init.headers['X-CSRF-TOKEN'] = csrf();
            init.headers['Content-Type'] = 'application/json';
            init.body = JSON.stringify(options.body || {});
        }
        const response = await fetch(url, init);
        let data = null;
        try {
            data = await response.json();
        } catch (e) {
            data = null;
        }
        if (!response.ok) {
            let message = (data && data.message) || response.statusText || 'Request failed';
            if (data && data.errors) {
                message = Object.values(data.errors).flat().join(' ');
            }
            const error = new Error(message);
            error.status = response.status;
            error.data = data;
            throw error;
        }
        return data;
    }

    function withQuery(url, params) {
        const query = new URLSearchParams();
        Object.keys(params || {}).forEach(function (key) {
            const value = params[key];
            if (value !== null && value !== undefined && value !== '' && value !== false) {
                query.set(key, value === true ? '1' : value);
            }
        });
        const qs = query.toString();
        return qs ? url + (url.indexOf('?') === -1 ? '?' : '&') + qs : url;
    }

    function ago(iso) {
        if (!iso) {
            return '';
        }
        const seconds = Math.round((Date.now() - new Date(iso).getTime()) / 1000);
        if (seconds < 45) {
            return 'just now';
        }
        const units = [[31536000, 'year'], [2592000, 'month'], [86400, 'day'], [3600, 'hour'], [60, 'minute']];
        for (const [size, name] of units) {
            if (Math.abs(seconds) >= size) {
                const n = Math.round(seconds / size);
                return n + ' ' + name + (n === 1 ? '' : 's') + ' ago';
            }
        }
        return seconds + ' seconds ago';
    }

    function notify(message, type) {
        if (window.toastr) {
            window.toastr[type || 'info'](message);
        } else {
            window.alert(message);
        }
    }

    function typeIcon(glyph, label) {
        // glyph is a single Font Awesome character supplied by the server
        return '<span class="an-type"><i class="fa-solid" aria-hidden="true">' + esc(glyph) + '</i>' + esc(label) + '</span>';
    }

    function confidence(value) {
        const v = Math.max(0, Math.min(100, parseInt(value, 10) || 0));
        return '<span class="an-confidence" title="' + v + '%"><span style="width:' + v + '%"></span></span>';
    }

    function download(filename, content, mime) {
        const blob = content instanceof Blob ? content : new Blob([content], {type: mime || 'application/octet-stream'});
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = filename;
        document.body.appendChild(link);
        link.click();
        setTimeout(function () {
            URL.revokeObjectURL(link.href);
            link.remove();
        }, 500);
    }

    window.Ahuva = {esc, fetchJson, withQuery, ago, notify, typeIcon, confidence, download};
})(window);
