{{-- Ahuva NMS menu layouts: parts that some themes show (see html/css/ahuva-nav.css) --}}
<nav class="ahuva-section" id="ahuva-section" aria-label="{{ __('ahuva.nav.section') }}"></nav>
<button type="button" class="ahuva-panel-toggle" id="ahuva-panel-toggle" aria-controls="ahuva-section" aria-expanded="true"
        aria-label="{{ __('ahuva.nav.panel') }}" title="{{ __('ahuva.nav.panel') }}"><i class="fa fa-angles-left" aria-hidden="true"></i></button>
<aside class="ahuva-toolrail" aria-label="{{ __('ahuva.nav.tools') }}">
    <button type="button" data-ahuva-search title="{{ __('ahuva.nav.search') }}" aria-label="{{ __('ahuva.nav.search') }}"><i class="fa fa-magnifying-glass" aria-hidden="true"></i></button>
    @can('viewAny', \App\Models\Alert::class)
    <a href="{{ route('faults') }}" title="{{ __('ahuva.nav.alerts') }}" aria-label="{{ __('ahuva.nav.alerts') }}"><i class="fa fa-bell" aria-hidden="true"></i></a>
    @endcan
    <a href="{{ route('notifications.index') }}" title="{{ __('ahuva.nav.notifications') }}" aria-label="{{ __('ahuva.nav.notifications') }}"><i class="fa fa-envelope" aria-hidden="true"></i></a>
    <a href="{{ route('ahuva.appearance') }}" title="{{ __('ahuva.menu.appearance') }}" aria-label="{{ __('ahuva.menu.appearance') }}"><i class="fa fa-palette" aria-hidden="true"></i></a>
    <a href="{{ route('preferences.index') }}" title="{{ __('My Settings') }}" aria-label="{{ __('My Settings') }}"><i class="fa fa-gear" aria-hidden="true"></i></a>
    <a href="{{ route('about') }}" title="{{ __('ahuva.nav.help') }}" aria-label="{{ __('ahuva.nav.help') }}"><i class="fa fa-circle-question" aria-hidden="true"></i></a>
</aside>
<nav class="ahuva-bottombar" aria-label="{{ __('ahuva.nav.bottom') }}">
    <a href="{{ route('home') }}"><i class="fa fa-house" aria-hidden="true"></i>{{ __('ahuva.nav.home') }}</a>
    @can('viewAny', \App\Models\Alert::class)
    <a href="{{ route('faults') }}"><i class="fa fa-bell" aria-hidden="true"></i>{{ __('ahuva.nav.alerts') }}</a>
    @endcan
    <a href="{{ route('devices') }}"><i class="fa fa-server" aria-hidden="true"></i>{{ __('ahuva.nav.devices') }}</a>
    <button type="button" data-ahuva-search><i class="fa fa-magnifying-glass" aria-hidden="true"></i>{{ __('ahuva.nav.search') }}</button>
</nav>
<script src="{{ asset('js/ahuva-nav.js?ver=1') }}"></script>
