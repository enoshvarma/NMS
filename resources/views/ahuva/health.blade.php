@extends('layouts.librenmsv1')

@section('title', __('ahuva.health.title'))

@section('css')
    <link href="{{ asset('css/ahuva-network.css?ver=1') }}" rel="stylesheet">
@endsection

@section('content')
<div class="container-fluid ahuva-page" id="ahuva-health"
     data-config="{{ json_encode([
        'urls' => [
            'data' => route('ahuva.health.data'),
            'check' => route('ahuva.health.check'),
            'acknowledge' => url('ahuva/health/__ID__/acknowledge'),
            'endpoints' => route('ahuva.endpoints'),
        ],
        'canAcknowledge' => $canAcknowledge,
        'strings' => __('ahuva.health'),
     ]) }}">
    <div class="an-toolbar">
        <h2 style="margin-right:10px">{{ __('ahuva.health.title') }}</h2>
        <span class="an-spacer"></span>
        <span class="an-muted an-small" id="an-last-check"></span>
        @if($canAcknowledge)
            <button type="button" class="btn btn-default btn-sm" id="an-check"><i class="fa fa-rotate"></i> {{ __('ahuva.health.check_now') }}</button>
        @endif
    </div>
    <p class="an-intro">{{ __('ahuva.health.intro') }}</p>

    <div class="an-stats" id="an-stats"></div>

    <h4>{{ __('ahuva.health.active') }}</h4>
    <div id="an-active"><div class="an-empty"><i class="fa fa-spinner fa-spin"></i></div></div>

    <h4 style="margin-top:18px">
        <a href="#an-recent" data-toggle="collapse"><i class="fa fa-caret-right"></i> {{ __('ahuva.health.recent') }}</a>
        <span class="an-badge" id="an-recent-count">0</span>
    </h4>
    <div class="collapse" id="an-recent"></div>
</div>
@endsection

@section('scripts')
    <script type="text/javascript" src="{{ asset('js/ahuva-common.js?ver=1') }}"></script>
    <script type="text/javascript" src="{{ asset('js/ahuva-health.js?ver=1') }}"></script>
@endsection
