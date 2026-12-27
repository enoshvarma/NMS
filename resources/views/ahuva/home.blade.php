@extends('layouts.librenmsv1')

@section('title', __('ahuva.home.title'))

@section('content')
<div class="container-fluid ahuva-home" id="ahuva-home" data-theme-layout="{{ $theme }}">
    <h1 class="sr-only">{{ __('ahuva.home.title') }}</h1>
    <div class="ah-bar">
        <span class="ah-updated" id="ah-updated" aria-live="polite"></span>
        <button type="button" class="btn btn-link btn-sm" id="ah-show-hidden" hidden>{{ __('ahuva.home.show_hidden') }}</button>
        <a class="btn btn-link btn-sm" href="{{ route('overview') }}">{{ __('ahuva.home.dashboards') }}</a>
        <a class="btn btn-link btn-sm" href="{{ route('ahuva.wall') }}"><i class="fa-solid fa-tv" aria-hidden="true"></i> {{ __('ahuva.wall.open') }}</a>
    </div>
    <div class="ah-grid" style="--cols: {{ $layout['columns'] }}">
        @foreach($layout['items'] as $i => $item)
            @include('ahuva.partials.home-item', ['item' => $item, 'id' => $theme . '-' . $i, 'parentCols' => $layout['columns'], 'parentFrac' => 1])
        @endforeach
    </div>
</div>
@endsection

@push('styles')
    <link href="{{ asset('css/ahuva-widgets.css?ver=4') }}" rel="stylesheet">
@endpush

@push('scripts')
    @php
        $homeConfig = [
            'theme' => $theme,
            'hidden' => $hidden,
            'poll' => $poll,
            'timezone' => $timezone,
            'urls' => [
                'data' => route('ahuva.home.data'),
                'hidden' => route('ahuva.home.hidden'),
                'topology' => route('ahuva.topology', ['bare' => 'yes']),
                'topologyData' => route('ahuva.topology.data'),
                'path' => route('ahuva.topology.path'),
                'device' => url('device') . '/',
                'devices' => url('devices') . '/',
                'alerts' => route('faults'),
                'eventlog' => url('eventlog'),
                'sensors' => url('health/metric=temperature'),
                'validate' => url('validate'),
                'poller' => url('poller'),
                'locations' => url('locations'),
                'groups' => url('device-groups'),
                'schedule' => url('alert-schedule'),
                'endpoints' => route('ahuva.endpoints'),
                'search' => url('search/search=device'),
            ],
            'text' => __('ahuva.home'),
        ];
    @endphp
    <script>
        window.ahuvaHome = {{ Js::from($homeConfig) }};
    </script>
    <script src="{{ asset('js/ahuva-widgets.js?ver=3') }}"></script>
@endpush
