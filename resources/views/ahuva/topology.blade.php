@extends('layouts.librenmsv1')

@section('title', __('ahuva.topology.title'))

@section('css')
    <link href="{{ asset('css/ahuva-network.css?ver=2') }}" rel="stylesheet">
@endsection

@section('content')
<div class="container-fluid ahuva-page" id="ahuva-topology"
     data-config="{{ json_encode([
        'urls' => [
            'data' => route('ahuva.topology.data'),
            'path' => route('ahuva.topology.path'),
            'snapshots' => route('ahuva.topology.snapshots'),
            'diff' => url('ahuva/topology/snapshots/__ID__/diff'),
            'endpoints' => route('ahuva.endpoints'),
        ],
        'types' => $types,
        'canSeeHistory' => $canSeeHistory,
        'refreshSeconds' => 30,
        'strings' => __('ahuva.topology'),
     ]) }}">
    <div class="an-toolbar">
        <h2 style="margin-right:10px">{{ __('ahuva.topology.title') }}</h2>
        <div class="btn-group btn-group-sm" role="group" aria-label="{{ __('ahuva.topology.title') }}">
            <button type="button" class="btn btn-default active" data-view="l2">{{ __('ahuva.topology.physical') }}</button>
            <button type="button" class="btn btn-default" data-view="l3">{{ __('ahuva.topology.logical') }}</button>
        </div>
        <label class="checkbox-inline" style="margin-left:4px">
            <input type="checkbox" id="an-endpoints"> {{ __('ahuva.topology.end_devices') }}
        </label>
        <div class="btn-group btn-group-sm" role="group">
            <button type="button" class="btn btn-default active" data-layout="tiered"><i class="fa fa-sitemap"></i> {{ __('ahuva.topology.layout_tiered') }}</button>
            <button type="button" class="btn btn-default" data-layout="free"><i class="fa fa-diagram-project"></i> {{ __('ahuva.topology.layout_free') }}</button>
        </div>
        <select id="an-group" class="form-control input-sm" aria-label="{{ __('Device Groups') }}">
            <option value="">{{ __('ahuva.topology.all_devices') }}</option>
            @foreach($groups as $group)
                <option value="{{ $group->id }}">{{ $group->name }}</option>
            @endforeach
        </select>
        <input type="search" id="an-search" class="form-control input-sm" style="width:210px" placeholder="{{ __('ahuva.topology.search') }}">
        <button type="button" class="btn btn-default btn-sm" id="an-sites" hidden><i class="fa-solid fa-building" aria-hidden="true"></i> {{ __('ahuva.topology.all_sites') }}</button>
        <button type="button" class="btn btn-default btn-sm" id="an-trace"><i class="fa fa-route"></i> {{ __('ahuva.topology.trace') }}</button>
        @if($canSeeHistory)
        <div class="btn-group btn-group-sm">
            <button type="button" class="btn btn-default dropdown-toggle" data-toggle="dropdown" id="an-history-btn"><i class="fa fa-clock-rotate-left"></i> {{ __('ahuva.topology.history') }} <span class="caret"></span></button>
            <ul class="dropdown-menu scrollable-menu" id="an-history" style="max-height:360px;overflow-y:auto"></ul>
        </div>
        @endif
        <div class="btn-group btn-group-sm">
            <button type="button" class="btn btn-default dropdown-toggle" data-toggle="dropdown"><i class="fa fa-download"></i> <span class="caret"></span></button>
            <ul class="dropdown-menu dropdown-menu-right">
                <li><a href="#" data-export="png">{{ __('ahuva.topology.export_png') }}</a></li>
                <li><a href="#" data-export="drawio">{{ __('ahuva.topology.export_drawio') }}</a></li>
                <li><a href="#" data-export="json">{{ __('ahuva.topology.export_json') }}</a></li>
            </ul>
        </div>
        <button type="button" class="btn btn-default btn-sm" id="an-fit" title="{{ __('ahuva.topology.fit') }}"><i class="fa fa-expand"></i></button>
        <span class="an-spacer"></span>
        <button type="button" class="btn btn-link btn-sm" id="an-live" title="{{ __('ahuva.topology.live') }}">
            <span class="ahuva-live-dot" id="an-live-dot"></span><span id="an-live-text">{{ __('ahuva.topology.live') }}</span>
        </button>
        <span class="an-muted an-small" id="an-updated"></span>
    </div>

    <div class="ahuva-topology-wrap">
        <div id="ahuva-topology-canvas">
            <div class="ahuva-banner" id="an-banner" style="display:none"></div>
            <div class="ahuva-legend" id="an-legend">
                <b>{{ __('ahuva.topology.utilization') }}</b><br>
                <span class="sw" style="border-color:var(--ok)"></span>&lt; 50%
                <span class="sw" style="border-color:var(--warn);margin-left:6px"></span>50–80%
                <span class="sw" style="border-color:var(--crit);margin-left:6px"></span>&gt; 80%<br>
                <span class="sw dash" style="border-color:var(--unknown)"></span>{{ __('ahuva.topology.blocked') }}<br>
                <span class="sw dash" style="border-color:var(--down)"></span>{{ __('ahuva.topology.down') }}
                <span class="sw dot" style="border-color:var(--unknown);margin-left:6px"></span>{{ __('ahuva.topology.inferred') }}
            </div>
        </div>
        <div class="ahuva-topology-side" id="an-side">
            <div class="an-muted">{{ __('ahuva.topology.side_help') }}</div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
    <script type="text/javascript" src="{{ asset('js/vis-network.min.js') }}"></script>
    <script type="text/javascript" src="{{ asset('js/vis-data.min.js') }}"></script>
    <script type="text/javascript" src="{{ asset('js/ahuva-common.js?ver=1') }}"></script>
    <script type="text/javascript" src="{{ asset('js/ahuva-topology.js?ver=5') }}"></script>
@endsection
