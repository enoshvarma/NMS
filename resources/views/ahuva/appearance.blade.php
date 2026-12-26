@extends('layouts.librenmsv1')

@section('title', __('ahuva.appearance.title'))

@section('css')
    <link href="{{ asset('css/ahuva-network.css?ver=2') }}" rel="stylesheet">
    <style>
        .ap-section { margin: 0 0 var(--gap); }
        .ap-section > h3 { margin: 0 0 8px; }
        .ap-help { color: var(--text2); margin: 2px 0 0; }
        .ap-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: var(--gap); }
        .ap-card {
            position: relative; display: block; width: 100%; padding: 0; text-align: left; cursor: pointer;
            background: var(--card); color: var(--text); border: 1px solid var(--line);
            border-radius: var(--r-card); box-shadow: var(--shadow); overflow: hidden;
            font-family: var(--font-body); font-size: var(--size);
        }
        .ap-card:hover { outline: 2px solid color-mix(in srgb, var(--primary) 50%, transparent); }
        .ap-card[aria-pressed="true"] { outline: 3px solid var(--primary); outline-offset: 2px; }
        .ap-card:disabled { cursor: not-allowed; opacity: .55; }
        .ap-top {
            display: flex; align-items: center; gap: 8px; height: 30px; padding: 0 10px;
            background: var(--top-fill); color: var(--top-text); font-family: var(--font-head);
            font-weight: var(--head-weight); font-size: 12px;
        }
        .ap-top .ap-dot { width: 10px; height: 10px; border-radius: 50%; background: var(--primary); flex: none; }
        .ap-top .ap-tab { margin-left: auto; padding: 2px 8px; border-radius: var(--r-chip); background: var(--active); color: var(--active-text); font-weight: 400; }
        .ap-body { display: flex; gap: 8px; padding: 10px; background: var(--bg); }
        .ap-side { width: 34px; flex: none; background: var(--side); border-radius: var(--r-control); border: 1px solid var(--line); }
        .ap-card[data-nav="top"] .ap-side, .ap-card[data-nav="top3"] .ap-side { display: none; }
        .ap-card[data-nav="rail"] .ap-side { width: 16px; }
        .ap-card[data-nav="top+panel"] .ap-side { width: 50px; background: var(--card); }
        .ap-navtype { display: block; color: var(--text2); font-size: 11px; }
        .ap-main { flex: 1; display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
        .ap-tile { background: var(--card); border: 1px solid var(--line); border-radius: var(--r-card); padding: 6px 8px; }
        .ap-tile small { display: block; color: var(--text2); font-size: 11px; }
        .ap-num { font-family: var(--font-num); font-size: 22px; line-height: 1.1; font-weight: var(--head-weight); color: var(--text); font-variant-numeric: tabular-nums; }
        .ap-bars { display: flex; align-items: flex-end; gap: 3px; height: 26px; margin-top: 4px; }
        .ap-bars i { flex: 1; border-radius: 2px 2px 0 0; }
        .ap-rows { grid-column: span 2; background: var(--card); border: 1px solid var(--line); border-radius: var(--r-card); }
        .ap-row { display: flex; align-items: center; justify-content: space-between; gap: 6px; padding: 3px 8px; border-top: 1px solid var(--line); font-size: 12px; }
        .ap-row:first-child { border-top: 0; background: var(--card2); font-weight: 600; }
        .ap-row .an-state { font-size: 12px; }
        .ap-dev { display: inline-flex; align-items: center; gap: 5px; min-width: 0; }
        .ap-dev .ai { --ai-size: 12px; }
        .ap-btn { display: inline-block; padding: 1px 10px; border-radius: var(--r-button); background: var(--primary); color: var(--on-primary); font-size: 11px; }
        .ap-name { display: flex; align-items: baseline; justify-content: space-between; gap: 8px; padding: 8px 10px; background: var(--card); border-top: 1px solid var(--line); }
        .ap-name strong { font-family: var(--font-head); font-weight: var(--head-weight); }
        .ap-name .ap-current { display: none; font-size: 11px; padding: 1px 8px; border-radius: var(--r-chip); background: var(--primary); color: var(--on-primary); }
        .ap-card[aria-pressed="true"] .ap-current { display: inline-block; }
        .ap-options { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: var(--gap); }
        .ap-choice { display: inline-flex; flex-wrap: wrap; gap: 6px; }
        .ap-choice label { display: inline-flex; align-items: center; gap: 6px; margin: 0; padding: 6px 12px; border: 1px solid var(--line); border-radius: var(--r-button); background: var(--card); cursor: pointer; font-weight: 400; }
        .ap-choice input { margin: 0; }
        .ap-choice label:has(input:checked) { border-color: var(--primary); box-shadow: inset 0 0 0 1px var(--primary); }
        .ap-choice label:has(input:disabled) { opacity: .5; cursor: not-allowed; }
        .ap-switch { display: flex; gap: 10px; align-items: flex-start; font-weight: 400; cursor: pointer; }
        .ap-switch input { margin-top: 4px; }
        .ap-states { display: flex; flex-wrap: wrap; gap: 8px 16px; }
        #ap-status { min-height: 20px; }
    </style>
@endsection

@section('content')
@php
    $modeLabels = __('ahuva.appearance.modes');
    $stateDemo = ['ok', 'warn', 'crit', 'down'];
@endphp
<div class="container-fluid ahuva-page" id="ahuva-appearance"
     data-config="{{ json_encode([
        'urls' => [
            'save' => route('ahuva.appearance.save'),
            'reset' => route('ahuva.appearance.reset'),
            'default' => route('ahuva.appearance.default'),
        ],
        'settings' => $settings,
        'midnightThemes' => \App\Services\Ahuva\Appearance\Appearance::MIDNIGHT_THEMES,
        'strings' => [
            'saved' => __('ahuva.appearance.saved'),
            'failed' => __('ahuva.appearance.save_failed'),
            'resetConfirm' => __('ahuva.appearance.reset_confirm'),
        ],
     ]) }}">
    <div class="an-toolbar">
        <h2 style="margin-right:10px">{{ __('ahuva.appearance.title') }}</h2>
        <span class="an-spacer"></span>
        <span id="ap-status" role="status" aria-live="polite" class="an-muted"></span>
        <button type="button" class="btn btn-default" id="ap-reset"><i class="fa fa-rotate-left" aria-hidden="true"></i> {{ __('ahuva.appearance.reset') }}</button>
    </div>
    <p class="ap-help" style="margin-bottom:var(--gap)">{{ __('ahuva.appearance.intro') }}</p>

    @if($settings['locked'])
        <div class="alert alert-info" id="ap-locked">{{ __('ahuva.appearance.locked') }}</div>
    @endif

    <div class="panel panel-default ap-section">
        <div class="panel-heading"><h3 class="panel-title">{{ __('ahuva.appearance.mode') }}</h3></div>
        <div class="panel-body">
            <div class="ap-choice" role="radiogroup" aria-label="{{ __('ahuva.appearance.mode') }}">
                @foreach(\App\Services\Ahuva\Appearance\Appearance::MODES as $mode)
                    <label data-mode-option="{{ $mode }}">
                        <input type="radio" name="ap-mode" value="{{ $mode }}" @checked($settings['mode'] === $mode)>
                        {{ $modeLabels[$mode] }}
                    </label>
                @endforeach
            </div>
            <p class="ap-help" id="ap-midnight-help">{{ __('ahuva.appearance.midnight_help') }}</p>
        </div>
    </div>

    <div class="ap-section">
        <h3>{{ __('ahuva.appearance.themes') }}</h3>
        <div class="ap-grid" id="ap-themes">
            @foreach($themes as $id => $theme)
                <button type="button" class="ap-card" data-theme-card="{{ $id }}"
                        data-theme="{{ $id }}" data-nav="{{ $theme['nav'] }}" data-mode="light" data-cvd="{{ $settings['cvd'] }}" data-contrast="{{ $settings['contrast'] }}"
                        aria-pressed="{{ $settings['theme'] === $id ? 'true' : 'false' }}"
                        aria-label="{{ __('ahuva.appearance.use') }}: {{ $theme['name'] }}"
                        @disabled($settings['locked'] && $settings['theme'] !== $id)>
                    <span class="ap-top"><span class="ap-dot"></span>Ahuva NMS<span class="ap-tab">{{ __('ahuva.appearance.preview_devices') }}</span></span>
                    <span class="ap-body">
                        <span class="ap-side"></span>
                        <span class="ap-main">
                            <span class="ap-tile"><small>{{ __('ahuva.appearance.preview_devices') }}</small><span class="ap-num">128</span>
                                <span class="ap-bars"><i style="height:45%;background:var(--c1)"></i><i style="height:70%;background:var(--c2)"></i><i style="height:55%;background:var(--c3)"></i><i style="height:90%;background:var(--c4)"></i><i style="height:35%;background:var(--c5)"></i></span>
                            </span>
                            <span class="ap-tile"><small>{{ __('ahuva.appearance.preview_alerts') }}</small><span class="ap-num" style="color:var(--crit)">3</span>
                                <span style="display:block;margin-top:6px"><span class="ap-btn">OK</span></span>
                            </span>
                            <span class="ap-rows">
                                <span class="ap-row"><span class="ap-dev"><x-ahuva.icon name="switch" state="ok" data-icons="{{ $theme['icons'] }}" />core-sw-01</span><x-ahuva.state state="ok" /></span>
                                <span class="ap-row"><span class="ap-dev"><x-ahuva.icon name="router" state="warn" data-icons="{{ $theme['icons'] }}" />edge-rtr-02</span><x-ahuva.state state="warn" /></span>
                                <span class="ap-row"><span class="ap-dev"><x-ahuva.icon name="access-point" state="down" data-icons="{{ $theme['icons'] }}" />ap-lobby-03</span><x-ahuva.state state="down" /></span>
                            </span>
                        </span>
                    </span>
                    <span class="ap-name"><span><strong>{{ $theme['name'] }}</strong><small class="ap-navtype">{{ __('ahuva.nav.types.' . $theme['nav']) }}</small></span><span class="ap-current">{{ __('ahuva.appearance.current') }}</span></span>
                </button>
            @endforeach
        </div>
    </div>

    <div class="panel panel-default ap-section">
        <div class="panel-body ap-options">
            <div>
                <h4>{{ __('ahuva.appearance.density') }}</h4>
                <div class="ap-choice">
                    @foreach(\App\Services\Ahuva\Appearance\Appearance::DENSITIES as $density)
                        <label><input type="radio" name="ap-density" value="{{ $density }}" @checked($settings['density'] === $density) @disabled($settings['locked'])> {{ __('ahuva.appearance.densities.' . $density) }}</label>
                    @endforeach
                </div>
            </div>
            <div>
                <h4>{{ __('ahuva.appearance.home') }}</h4>
                <div class="ap-choice">
                    @foreach(\App\Services\Ahuva\Appearance\Appearance::HOMES as $home)
                        <label><input type="radio" name="ap-home" value="{{ $home }}" @checked($settings['home'] === $home)> {{ __('ahuva.appearance.homes.' . $home) }}</label>
                    @endforeach
                </div>
            </div>
            <div id="ap-accent-block">
                <h4>{{ __('ahuva.appearance.accent') }}</h4>
                <div class="ap-choice">
                    @foreach(\App\Services\Ahuva\Appearance\Appearance::ACCENTS as $accent)
                        <label><input type="radio" name="ap-accent" value="{{ $accent }}" @checked($settings['accent'] === $accent)> {{ __('ahuva.appearance.accents.' . $accent) }}</label>
                    @endforeach
                </div>
                <p class="ap-help">{{ __('ahuva.appearance.accent_help') }}</p>
            </div>
            <label class="ap-switch"><input type="checkbox" id="ap-contrast" @checked($settings['contrast'] === 'high')>
                <span><strong>{{ __('ahuva.appearance.contrast') }}</strong><span class="ap-help" style="display:block">{{ __('ahuva.appearance.contrast_help') }}</span></span></label>
            <label class="ap-switch"><input type="checkbox" id="ap-cvd" @checked($settings['cvd'] === 'on')>
                <span><strong>{{ __('ahuva.appearance.cvd') }}</strong><span class="ap-help" style="display:block">{{ __('ahuva.appearance.cvd_help') }}</span></span></label>
            <label class="ap-switch"><input type="checkbox" id="ap-wall" @checked($settings['wall'] === 'on')>
                <span><strong>{{ __('ahuva.appearance.wall') }}</strong><span class="ap-help" style="display:block">{{ __('ahuva.appearance.wall_help') }}</span></span></label>
            <div>
                <h4>{{ __('Status') }}</h4>
                <div class="ap-states">
                    @foreach(['ok', 'info', 'warn', 'major', 'crit', 'down', 'maint', 'unknown', 'paused'] as $state)
                        <x-ahuva.state :state="$state" />
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    @if($isAdmin)
        <div class="panel panel-default ap-section" id="ap-admin">
            <div class="panel-heading"><h3 class="panel-title">{{ __('ahuva.appearance.admin') }}</h3></div>
            <div class="panel-body">
                <p class="ap-help">{{ __('ahuva.appearance.admin_help') }}</p>
                <form class="form-inline" id="ap-admin-form" style="margin-top:8px">
                    <div class="form-group">
                        <label for="ap-admin-theme" class="sr-only">{{ __('ahuva.appearance.themes') }}</label>
                        <select class="form-control" id="ap-admin-theme" name="theme">
                            @foreach($themes as $id => $theme)
                                <option value="{{ $id }}" @selected($defaults['theme'] === $id)>{{ $theme['name'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="ap-admin-density" class="sr-only">{{ __('ahuva.appearance.density') }}</label>
                        <select class="form-control" id="ap-admin-density" name="density">
                            @foreach(\App\Services\Ahuva\Appearance\Appearance::DENSITIES as $density)
                                <option value="{{ $density }}" @selected($defaults['density'] === $density)>{{ __('ahuva.appearance.densities.' . $density) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="ap-admin-home" class="sr-only">{{ __('ahuva.appearance.home') }}</label>
                        <select class="form-control" id="ap-admin-home" name="home">
                            @foreach(\App\Services\Ahuva\Appearance\Appearance::HOMES as $home)
                                <option value="{{ $home }}" @selected($defaults['home'] === $home)>{{ __('ahuva.appearance.homes.' . $home) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="checkbox" style="margin:0 12px">
                        <label><input type="checkbox" name="locked" id="ap-admin-locked" @checked($settings['locked'])> {{ __('ahuva.appearance.lock') }}</label>
                    </div>
                    <button type="submit" class="btn btn-primary">{{ __('ahuva.appearance.save_default') }}</button>
                </form>
            </div>
        </div>
    @endif
</div>
@endsection

@section('scripts')
<script>
window.ahuvaThemes = @json($themes);
(function () {
    'use strict';
    var page = document.getElementById('ahuva-appearance');
    var config = JSON.parse(page.getAttribute('data-config'));
    var settings = config.settings;
    var token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    var status = document.getElementById('ap-status');
    var statusTimer;

    function say(text) {
        status.textContent = text;
        clearTimeout(statusTimer);
        statusTimer = setTimeout(function () { status.textContent = ''; }, 2500);
    }

    function post(url, body) {
        return fetch(url, {
            method: 'POST',
            headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token},
            credentials: 'same-origin',
            body: JSON.stringify(body || {})
        }).then(function (response) {
            if (!response.ok) {
                throw new Error(response.status);
            }
            return response.json();
        });
    }

    function previewMode(theme) {
        var mode = settings.mode === 'system'
            ? (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light')
            : settings.mode;
        if (mode === 'midnight' && config.midnightThemes.indexOf(theme) === -1) {
            mode = 'dark';
        }
        return mode;
    }

    function render() {
        document.querySelectorAll('[data-theme-card]').forEach(function (card) {
            var id = card.getAttribute('data-theme-card');
            card.setAttribute('data-mode', previewMode(id));
            card.setAttribute('data-cvd', settings.cvd);
            card.setAttribute('data-contrast', settings.contrast);
            card.setAttribute('aria-pressed', id === settings.theme ? 'true' : 'false');
            if (id === 't08' && settings.accent && settings.accent !== 'jade') {
                card.setAttribute('data-accent', settings.accent);
            } else {
                card.removeAttribute('data-accent');
            }
        });
        var midnight = config.midnightThemes.indexOf(settings.theme) !== -1;
        var midnightInput = document.querySelector('input[name="ap-mode"][value="midnight"]');
        midnightInput.disabled = !midnight;
        document.getElementById('ap-midnight-help').style.display = midnight ? '' : 'none';
        document.getElementById('ap-accent-block').style.display = settings.theme === 't08' ? '' : 'none';
        document.querySelectorAll('input[name="ap-mode"]').forEach(function (input) {
            input.checked = input.value === settings.mode;
        });
    }

    function apply() {
        window.AhuvaTheme.apply({
            theme: settings.theme,
            mode: settings.mode,
            density: settings.density,
            contrast: settings.contrast,
            cvd: settings.cvd,
            wall: settings.wall,
            accent: settings.accent
        });
        render();
    }

    function change(values) {
        Object.keys(values).forEach(function (key) {
            if (key === 'contrast') {
                settings.contrast = values.contrast ? 'high' : 'normal';
            } else if (key === 'cvd' || key === 'wall') {
                settings[key] = values[key] ? 'on' : 'off';
            } else {
                settings[key] = values[key];
            }
        });
        if (settings.mode === 'midnight' && config.midnightThemes.indexOf(settings.theme) === -1) {
            settings.mode = 'dark';
            values.mode = 'dark';
        }
        apply();
        post(config.urls.save, values).then(function () {
            say(config.strings.saved);
        }).catch(function () {
            say(config.strings.failed);
        });
    }

    document.querySelectorAll('[data-theme-card]').forEach(function (card) {
        card.addEventListener('click', function () {
            if (!card.disabled) {
                change({theme: card.getAttribute('data-theme-card')});
            }
        });
    });
    document.querySelectorAll('input[name="ap-mode"]').forEach(function (input) {
        input.addEventListener('change', function () { change({mode: input.value}); });
    });
    document.querySelectorAll('input[name="ap-home"]').forEach(function (input) {
        input.addEventListener('change', function () { change({home: input.value}); });
    });
    document.querySelectorAll('input[name="ap-density"]').forEach(function (input) {
        input.addEventListener('change', function () { change({density: input.value}); });
    });
    document.querySelectorAll('input[name="ap-accent"]').forEach(function (input) {
        input.addEventListener('change', function () { change({accent: input.value}); });
    });
    ['contrast', 'cvd', 'wall'].forEach(function (key) {
        document.getElementById('ap-' + key).addEventListener('change', function (event) {
            var values = {};
            values[key] = event.target.checked;
            change(values);
        });
    });

    document.getElementById('ap-reset').addEventListener('click', function () {
        if (!window.confirm(config.strings.resetConfirm)) {
            return;
        }
        post(config.urls.reset).then(function (data) {
            settings = data.settings;
            document.querySelectorAll('input[name="ap-density"]').forEach(function (input) { input.checked = input.value === settings.density; });
            document.querySelectorAll('input[name="ap-home"]').forEach(function (input) { input.checked = input.value === settings.home; });
            document.querySelectorAll('input[name="ap-accent"]').forEach(function (input) { input.checked = input.value === settings.accent; });
            document.getElementById('ap-contrast').checked = settings.contrast === 'high';
            document.getElementById('ap-cvd').checked = settings.cvd === 'on';
            document.getElementById('ap-wall').checked = settings.wall === 'on';
            apply();
            say(config.strings.saved);
        }).catch(function () {
            say(config.strings.failed);
        });
    });

    var adminForm = document.getElementById('ap-admin-form');
    if (adminForm) {
        adminForm.addEventListener('submit', function (event) {
            event.preventDefault();
            post(config.urls.default, {
                theme: adminForm.theme.value,
                density: adminForm.density.value,
                home: adminForm.home.value,
                locked: adminForm.locked.checked
            }).then(function () {
                window.location.reload();
            }).catch(function () {
                say(config.strings.failed);
            });
        });
    }

    if (window.matchMedia) {
        window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', render);
    }
    render();
})();
</script>
@endsection
