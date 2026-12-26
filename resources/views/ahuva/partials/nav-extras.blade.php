{{-- Ahuva NMS menu layouts: parts that some themes show (see html/css/ahuva-nav.css) --}}
<nav class="ahuva-section" id="ahuva-section" aria-label="{{ __('ahuva.nav.section') }}"></nav>
<button type="button" class="ahuva-panel-toggle" id="ahuva-panel-toggle" aria-controls="ahuva-section" aria-expanded="true"
        aria-label="{{ __('ahuva.nav.panel') }}" title="{{ __('ahuva.nav.panel') }}"><i class="fa fa-angles-left" aria-hidden="true"></i></button>
<aside class="ahuva-toolrail" aria-label="{{ __('ahuva.nav.tools') }}">
    <button type="button" data-ahuva-search title="{{ __('ahuva.nav.search') }}" aria-label="{{ __('ahuva.nav.search') }}"><x-ahuva.icon name="search" kind="tool" /></button>
    @can('viewAny', \App\Models\Alert::class)
    <a href="{{ route('faults') }}" title="{{ __('ahuva.nav.alerts') }}" aria-label="{{ __('ahuva.nav.alerts') }}"><x-ahuva.icon name="alerts" kind="tool" /></a>
    @endcan
    <a href="{{ route('notifications.index') }}" title="{{ __('ahuva.nav.notifications') }}" aria-label="{{ __('ahuva.nav.notifications') }}"><x-ahuva.icon name="notifications" kind="tool" /></a>
    <a href="{{ route('ahuva.appearance') }}" title="{{ __('ahuva.menu.appearance') }}" aria-label="{{ __('ahuva.menu.appearance') }}"><x-ahuva.icon name="appearance" kind="tool" /></a>
    <a href="{{ route('preferences.index') }}" title="{{ __('My Settings') }}" aria-label="{{ __('My Settings') }}"><x-ahuva.icon name="settings" kind="tool" /></a>
    <a href="{{ route('about') }}" title="{{ __('ahuva.nav.help') }}" aria-label="{{ __('ahuva.nav.help') }}"><x-ahuva.icon name="help" kind="tool" /></a>
</aside>
<nav class="ahuva-bottombar" aria-label="{{ __('ahuva.nav.bottom') }}">
    <a href="{{ route('home') }}"><x-ahuva.icon name="home" kind="tool" />{{ __('ahuva.nav.home') }}</a>
    @can('viewAny', \App\Models\Alert::class)
    <a href="{{ route('faults') }}"><x-ahuva.icon name="alerts" kind="tool" />{{ __('ahuva.nav.alerts') }}</a>
    @endcan
    <a href="{{ route('devices') }}"><x-ahuva.icon name="devices" kind="tool" />{{ __('ahuva.nav.devices') }}</a>
    <button type="button" data-ahuva-search><x-ahuva.icon name="search" kind="tool" />{{ __('ahuva.nav.search') }}</button>
</nav>
<script src="{{ asset('js/ahuva-nav.js?ver=1') }}"></script>
