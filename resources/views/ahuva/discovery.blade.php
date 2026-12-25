@extends('layouts.librenmsv1')

@section('title', __('ahuva.discovery.title'))

@section('css')
    <link href="{{ asset('css/ahuva-network.css?ver=1') }}" rel="stylesheet">
@endsection

@section('content')
<div class="container-fluid ahuva-page" id="ahuva-discovery"
     data-config="{{ json_encode([
        'urls' => [
            'hosts' => route('ahuva.discovery.hosts'),
            'scan' => route('ahuva.discovery.scan'),
            'run' => url('ahuva/discovery/scan/__ID__'),
            'add' => url('ahuva/discovery/hosts/__ID__/add'),
            'ignore' => url('ahuva/discovery/hosts/__ID__/ignore'),
            'addRecommended' => route('ahuva.discovery.add-recommended'),
            'settings' => route('ahuva.discovery.settings'),
        ],
        'strings' => __('ahuva.discovery'),
     ]) }}">
    <h2>{{ __('ahuva.discovery.title') }}</h2>
    <p class="an-intro">{{ __('ahuva.discovery.intro') }}</p>

    @unless($hasSnmpCredentials)
        <div class="alert alert-warning" id="an-no-snmp">
            {{ __('ahuva.discovery.no_snmp') }}
            @if($canEditSettings)
                <a class="btn btn-default btn-xs" style="margin-left:6px" href="{{ route('settings', ['tab' => 'poller', 'section' => 'snmp']) }}">{{ __('ahuva.discovery.add_snmp') }}</a>
            @endif
        </div>
    @endunless

    <div class="an-card">
        <div class="an-toolbar" style="margin-bottom:0">
            <button type="button" class="btn btn-primary" id="an-scan"><i class="fa fa-satellite-dish"></i> {{ __('ahuva.discovery.scan_now') }}</button>
            <button type="button" class="btn btn-success" id="an-add-recommended" style="display:none"><i class="fa fa-plus"></i> {{ __('ahuva.discovery.add_recommended') }} <span class="badge" id="an-recommended-count">0</span></button>
            <span class="an-muted an-small" id="an-last-scan"></span>
            <span class="an-spacer"></span>
            <button type="button" class="btn btn-default btn-sm" data-toggle="collapse" data-target="#an-settings"><i class="fa fa-gear"></i> {{ __('ahuva.discovery.settings') }}</button>
        </div>
        <div id="an-scan-progress" style="display:none">
            <div class="an-progress"><span id="an-progress-bar"></span></div>
            <div class="an-small an-muted" id="an-progress-text"></div>
        </div>
        <div class="an-small an-muted" style="margin-top:6px"><i class="fa fa-shield-halved"></i> {{ __('ahuva.discovery.safety') }}</div>

        <div class="collapse {{ $settings['networks'] === '' ? 'in' : '' }}" id="an-settings" style="margin-top:12px">
            <form id="an-settings-form" class="row">
                <div class="col-md-4">
                    <label for="an-networks">{{ __('ahuva.discovery.networks') }}</label>
                    <textarea class="form-control" id="an-networks" name="networks" rows="4" placeholder="192.168.1.0/24" @disabled(! $canEditSettings)>{{ $settings['networks'] }}</textarea>
                    <p class="help-block an-small">{{ __('ahuva.discovery.networks_help') }}</p>
                </div>
                <div class="col-md-4">
                    <label for="an-exclude">{{ __('ahuva.discovery.exclude') }}</label>
                    <textarea class="form-control" id="an-exclude" name="exclude" rows="4" placeholder="192.168.1.50" @disabled(! $canEditSettings)>{{ $settings['exclude'] }}</textarea>
                    <p class="help-block an-small">{{ __('ahuva.discovery.exclude_help') }}</p>
                </div>
                <div class="col-md-4">
                    <label for="an-interval">{{ __('ahuva.discovery.interval') }}</label>
                    <input type="number" min="0" max="168" class="form-control" id="an-interval" name="scan_interval" value="{{ $settings['scan_interval'] }}" @disabled(! $canEditSettings)>
                    <div class="checkbox"><label><input type="checkbox" name="enabled" @checked($settings['enabled']) @disabled(! $canEditSettings)> {{ __('ahuva.discovery.enabled') }}</label></div>
                    <div class="checkbox"><label><input type="checkbox" name="tcp_probes" @checked($settings['tcp_probes']) @disabled(! $canEditSettings)> {{ __('ahuva.discovery.tcp_probes') }}</label></div>
                    <div class="checkbox"><label><input type="checkbox" name="auto_add" @checked($settings['auto_add']) @disabled(! $canEditSettings)> {{ __('ahuva.discovery.auto_add') }}</label></div>
                    @if($canEditSettings)
                        <button type="submit" class="btn btn-primary btn-sm">{{ __('ahuva.discovery.save') }}</button>
                    @endif
                </div>
            </form>
        </div>
    </div>

    <div class="an-toolbar">
        <div class="an-chips" id="an-status" style="margin:0">
            @foreach(['new', 'known', 'ignored', 'all'] as $status)
                <button type="button" class="an-chip {{ $status === 'new' ? 'active' : '' }}" data-status="{{ $status }}">{{ __('ahuva.discovery.filter.' . $status) }} <b data-count="{{ $status }}"></b></button>
            @endforeach
        </div>
        <select class="form-control input-sm" id="an-recommendation" aria-label="{{ __('ahuva.discovery.columns.recommendation') }}">
            <option value="all">{{ __('ahuva.discovery.columns.recommendation') }}: {{ __('ahuva.discovery.filter.all') }}</option>
            @foreach(['add', 'needs_snmp', 'add_ping', 'track', 'none'] as $rec)
                <option value="{{ $rec }}">{{ __('ahuva.discovery.recommendation.' . $rec) }}</option>
            @endforeach
        </select>
        <input type="search" class="form-control input-sm" id="an-search" style="width:240px" placeholder="IP, MAC, name, brand…">
        <span class="an-spacer"></span>
        <span class="an-muted an-small" id="an-total"></span>
    </div>

    <div class="an-card" style="padding:0;overflow-x:auto">
        <table class="an-table">
            <thead>
            <tr>
                <th>{{ __('ahuva.discovery.columns.device') }}</th>
                <th>{{ __('ahuva.discovery.columns.type') }}</th>
                <th>{{ __('ahuva.discovery.columns.address') }}</th>
                <th>{{ __('ahuva.discovery.columns.details') }}</th>
                <th>{{ __('ahuva.discovery.columns.recommendation') }}</th>
                <th></th>
            </tr>
            </thead>
            <tbody id="an-hosts">
            <tr><td colspan="6" class="an-empty"><i class="fa fa-spinner fa-spin"></i></td></tr>
            </tbody>
        </table>
    </div>
</div>
@endsection

@section('scripts')
    <script type="text/javascript" src="{{ asset('js/ahuva-common.js?ver=1') }}"></script>
    <script type="text/javascript" src="{{ asset('js/ahuva-discovery.js?ver=1') }}"></script>
@endsection
