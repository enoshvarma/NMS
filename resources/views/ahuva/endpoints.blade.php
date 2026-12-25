@extends('layouts.librenmsv1')

@section('title', __('ahuva.endpoints.title'))

@section('css')
    <link href="{{ asset('css/ahuva-network.css?ver=1') }}" rel="stylesheet">
@endsection

@section('content')
<div class="container-fluid ahuva-page" id="ahuva-endpoints"
     data-config="{{ json_encode([
        'urls' => ['data' => route('ahuva.endpoints.data'), 'export' => route('ahuva.endpoints.export')],
        'types' => $types,
        'strings' => __('ahuva.endpoints'),
        'filters' => request()->only(['device_id', 'port_id', 'type', 'search']),
     ]) }}">
    <h2>{{ __('ahuva.endpoints.title') }}</h2>
    <p class="an-intro">{{ __('ahuva.endpoints.intro') }}</p>

    <div class="an-chips" id="an-types"></div>

    <div class="an-toolbar">
        <input type="search" class="form-control input-sm" id="an-search" style="width:280px" placeholder="{{ __('ahuva.endpoints.search') }}">
        <span id="an-filter-note" class="an-small an-muted"></span>
        <span class="an-spacer"></span>
        <select class="form-control input-sm" id="an-per-page" aria-label="per page">
            <option>25</option><option selected>50</option><option>100</option><option>250</option>
        </select>
        <a class="btn btn-default btn-sm" id="an-export" href="#"><i class="fa fa-file-csv"></i> {{ __('ahuva.endpoints.export') }}</a>
    </div>

    <div class="an-card" style="padding:0;overflow-x:auto">
        <table class="an-table">
            <thead>
            <tr>
                <th data-sort="device_type">{{ __('ahuva.endpoints.columns.type') }}</th>
                <th data-sort="hostname">{{ __('ahuva.endpoints.columns.name') }}</th>
                <th data-sort="ip_address">{{ __('ahuva.endpoints.columns.ip') }}</th>
                <th data-sort="mac_address">{{ __('ahuva.endpoints.columns.mac') }}</th>
                <th data-sort="vendor">{{ __('ahuva.endpoints.columns.brand') }}</th>
                <th>{{ __('ahuva.endpoints.columns.location') }}</th>
                <th>{{ __('ahuva.endpoints.columns.vlan') }}</th>
                <th data-sort="last_seen">{{ __('ahuva.endpoints.columns.last_seen') }}</th>
            </tr>
            </thead>
            <tbody id="an-rows"><tr><td colspan="8" class="an-empty"><i class="fa fa-spinner fa-spin"></i></td></tr></tbody>
        </table>
    </div>
    <div class="an-toolbar">
        <span class="an-muted an-small" id="an-count"></span>
        <span class="an-spacer"></span>
        <ul class="pagination pagination-sm" id="an-pages" style="margin:0"></ul>
    </div>
</div>
@endsection

@section('scripts')
    <script type="text/javascript" src="{{ asset('js/ahuva-common.js?ver=1') }}"></script>
    <script type="text/javascript" src="{{ asset('js/ahuva-endpoints.js?ver=1') }}"></script>
@endsection
