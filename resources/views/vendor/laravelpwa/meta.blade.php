<!-- Web Application Manifest -->
<link rel="manifest" href="{{ route('laravelpwa.manifest') }}">
<!-- Chrome for Android theme color -->
<meta name="theme-color" content="{{ $config['theme_color'] }}">

<!-- Add to homescreen for Chrome on Android -->
<meta name="mobile-web-app-capable" content="{{ $config['display'] == 'standalone' ? 'yes' : 'no' }}">
<meta name="application-name" content="{{ $config['short_name'] }}">
<link rel="icon" sizes="{{ data_get(end($config['icons']), 'sizes') }}"
    href="{{ data_get(end($config['icons']), 'src') }}">

<!-- Add to homescreen for Safari on iOS -->
<meta name="apple-mobile-web-app-capable" content="{{ $config['display'] == 'standalone' ? 'yes' : 'no' }}">
<meta name="apple-mobile-web-app-status-bar-style" content="{{ $config['status_bar'] }}">
<meta name="apple-mobile-web-app-title" content="{{ $config['short_name'] }}">
<link rel="apple-touch-icon" href="{{ data_get(end($config['icons']), 'src') }}">

{{--
  Do NOT emit every apple-touch-startup-image in <head>.
  PSI/Lighthouse was downloading ~1–2MB of splash PNGs on mobile page load.
  Manifest icons still cover install; splash remains available via manifest if needed.
--}}

<!-- Tile for Win8 -->
<meta name="msapplication-TileColor" content="{{ $config['background_color'] }}">
<meta name="msapplication-TileImage" content="{{ data_get(end($config['icons']), 'src') }}">

<script type="text/javascript">
    if ('serviceWorker' in navigator) {
        // Defer SW registration until after first paint / idle to avoid competing with LCP.
        var registerSw = function () {
            navigator.serviceWorker.register('/serviceworker.js', { scope: '.' }).then(function () {}, function () {});
        };
        if ('requestIdleCallback' in window) {
            requestIdleCallback(registerSw, { timeout: 4000 });
        } else {
            window.addEventListener('load', function () { setTimeout(registerSw, 1); });
        }
    }
</script>
