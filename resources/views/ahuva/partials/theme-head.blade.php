{{-- Ahuva NMS themes: resolve "system" before any CSS loads so the wrong theme never flashes --}}
<script>
    (function (root) {
        if (root.getAttribute('data-mode') === 'system') {
            root.setAttribute('data-mode', window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
        }
        root.classList.toggle('dark', root.getAttribute('data-mode') !== 'light');
    })(document.documentElement);
</script>
<link href="{{ asset('fonts/ahuva/fonts.css?ver=1') }}" rel="stylesheet">
<link href="{{ asset('css/themes.css?ver=1') }}" rel="stylesheet">
