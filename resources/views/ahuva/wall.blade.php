@extends('layouts.librenmsv1')

@section('title', __('ahuva.wall.title'))

@section('content')
<div class="ahuva-wall" id="ahuva-wall">
    <header class="aww-bar">
        <span class="aww-brand">Ahuva NMS</span>
        <span class="aww-screen" id="aww-screen" aria-live="polite"></span>
        <span class="aww-dots" id="aww-dots" aria-hidden="true"></span>
        <span class="aww-counts" id="aww-counts"></span>
        <span class="aww-spacer"></span>
        <span class="aww-updated" id="aww-updated" aria-live="polite"></span>
        <time class="aww-clock" id="aww-clock"></time>
        <span class="aww-tools" id="aww-tools">
            <button type="button" class="aww-btn" id="aww-prev" title="{{ __('ahuva.wall.previous') }}" aria-label="{{ __('ahuva.wall.previous') }}"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i></button>
            <button type="button" class="aww-btn" id="aww-pause" title="{{ __('ahuva.wall.pause') }}" aria-label="{{ __('ahuva.wall.pause') }}" aria-pressed="false"><i class="fa-solid fa-pause" aria-hidden="true"></i></button>
            <button type="button" class="aww-btn" id="aww-next" title="{{ __('ahuva.wall.next') }}" aria-label="{{ __('ahuva.wall.next') }}"><i class="fa-solid fa-chevron-right" aria-hidden="true"></i></button>
            <button type="button" class="aww-btn" id="aww-full" title="{{ __('ahuva.wall.fullscreen') }}" aria-label="{{ __('ahuva.wall.fullscreen') }}"><i class="fa-solid fa-expand" aria-hidden="true"></i></button>
            <button type="button" class="aww-btn" id="aww-settings" title="{{ __('ahuva.wall.settings') }}" aria-label="{{ __('ahuva.wall.settings') }}" aria-haspopup="dialog"><i class="fa-solid fa-sliders" aria-hidden="true"></i></button>
            <a class="aww-btn" href="{{ route('ahuva.home') }}" title="{{ __('ahuva.wall.exit') }}" aria-label="{{ __('ahuva.wall.exit') }}"><i class="fa-solid fa-xmark" aria-hidden="true"></i></a>
        </span>
    </header>
    <div class="aww-notice" id="aww-notice" role="status" hidden></div>
    <main class="aww-stage" id="aww-stage">
        <iframe class="aww-frame" id="aww-frame-a" title="" tabindex="-1"></iframe>
        <iframe class="aww-frame" id="aww-frame-b" title="" tabindex="-1"></iframe>
        <p class="aww-empty" id="aww-empty" hidden>{{ __('ahuva.wall.none') }}</p>
    </main>

    <dialog class="aww-dialog" id="aww-dialog" aria-labelledby="aww-dialog-title">
        <form method="dialog" id="aww-form">
            <h2 id="aww-dialog-title">{{ __('ahuva.wall.settings') }}</h2>
            <fieldset>
                <legend class="sr-only">{{ __('ahuva.wall.settings') }}</legend>
                @foreach($available as $key => $screen)
                    <label class="aww-choice"><input type="checkbox" name="screens" value="{{ $key }}" @checked(in_array($key, $settings['screens'], true))> {{ $screen['name'] }}</label>
                @endforeach
            </fieldset>
            <label class="aww-seconds">{{ __('ahuva.wall.seconds') }}
                <input type="number" name="seconds" min="15" max="600" step="5" value="{{ $settings['seconds'] }}" class="form-control input-sm">
            </label>
            <p class="aww-help">{{ __('ahuva.wall.keys') }}</p>
            <p class="aww-error" id="aww-error" role="alert" hidden></p>
            <div class="aww-actions">
                <button type="button" class="btn btn-default" value="cancel" id="aww-cancel">{{ __('ahuva.wall.cancel') }}</button>
                <button type="submit" class="btn btn-primary" id="aww-save">{{ __('ahuva.wall.save') }}</button>
            </div>
        </form>
    </dialog>
</div>
@endsection

@push('styles')
    <link href="{{ asset('css/ahuva-wall.css?ver=1') }}" rel="stylesheet">
@endpush

@push('scripts')
    <script>
        window.ahuvaWall = {{ Js::from([
            'available' => $available,
            'screens' => $settings['screens'],
            'seconds' => $settings['seconds'],
            'poll' => $poll,
            'timezone' => $timezone,
            'urls' => ['data' => route('ahuva.home.data'), 'save' => route('ahuva.wall.save')],
            'text' => __('ahuva.wall'),
        ]) }};
    </script>
    <script src="{{ asset('js/ahuva-wall.js?ver=1') }}"></script>
@endpush
