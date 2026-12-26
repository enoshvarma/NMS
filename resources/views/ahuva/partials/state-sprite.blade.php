{{-- State symbols: the shape takes the state colour, the sign takes --sign --}}
<svg xmlns="http://www.w3.org/2000/svg" style="display:none" aria-hidden="true">
<symbol id="s-ok" viewBox="0 0 16 16"><circle cx="8" cy="8" r="7" fill="currentColor"/><path d="M4.8 8.3l2.2 2.2 4.2-4.7" class="sign"/></symbol>
<symbol id="s-warn" viewBox="0 0 16 16"><path d="M8 1.2l7.2 13H.8z" fill="currentColor" stroke="currentColor" stroke-linejoin="round"/><path d="M8 5.6v4M8 12v.1" class="sign"/></symbol>
<symbol id="s-major" viewBox="0 0 16 16"><path d="M8 .8L15.2 8 8 15.2.8 8z" fill="currentColor"/><path d="M8 4.6v4M8 11.2v.1" class="sign"/></symbol>
<symbol id="s-crit" viewBox="0 0 16 16"><path d="M5.1 1h5.8L15 5.1v5.8L10.9 15H5.1L1 10.9V5.1z" fill="currentColor"/><path d="M8 4.4v4.2M8 11.4v.1" class="sign"/></symbol>
<symbol id="s-down" viewBox="0 0 16 16"><circle cx="8" cy="8" r="7" fill="currentColor"/><path d="M5.4 5.4l5.2 5.2M10.6 5.4l-5.2 5.2" class="sign"/></symbol>
<symbol id="s-info" viewBox="0 0 16 16"><rect x="1.2" y="1.2" width="13.6" height="13.6" rx="2.5" fill="currentColor"/><path d="M8 7.4v4M8 4.7v.1" class="sign"/></symbol>
<symbol id="s-maint" viewBox="0 0 16 16"><rect x="1.2" y="1.2" width="13.6" height="13.6" rx="2.5" fill="currentColor"/><path d="M4.6 11.4l3.7-3.7M11.6 5.2a2.3 2.3 0 1 1-2.5-1.1L9 5.7l1.2 1.1z" class="sign"/></symbol>
<symbol id="s-unknown" viewBox="0 0 16 16"><circle cx="8" cy="8" r="6.6" fill="none" stroke="currentColor" stroke-width="1.4" stroke-dasharray="2.6 1.55"/><path d="M6.2 6.3a1.85 1.85 0 1 1 2.6 1.7c-.6.3-.8.6-.8 1.2M8 11.5v.1" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></symbol>
<symbol id="s-paused" viewBox="0 0 16 16"><circle cx="8" cy="8" r="7" fill="currentColor"/><path d="M6.3 5.2v5.6M9.7 5.2v5.6" class="sign"/></symbol>
</svg>
<style>.sign{fill:none;stroke:var(--sign,#fff);stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}</style>
<script>window.ahuvaIconSet = {{ Js::from(['url' => asset('images/ahuva/icons.svg'), 'icons' => \App\Services\Ahuva\Appearance\Icons::all(), 'types' => \App\Services\Ahuva\Appearance\Icons::types()]) }};</script>
