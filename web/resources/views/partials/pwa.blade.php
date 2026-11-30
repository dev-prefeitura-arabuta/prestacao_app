{{-- PWA: permite instalar o portal na tela inicial (iPhone e Android). Incluir dentro do <head>. --}}
<link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
<meta name="theme-color" content="#0b4ea2">
<link rel="icon" type="image/png" sizes="32x32" href="{{ asset('assets/pwa/favicon-32.png') }}">
<link rel="apple-touch-icon" href="{{ asset('assets/pwa/apple-touch-icon.png') }}">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="Prestação">
<script>
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', function () {
            navigator.serviceWorker.register(@json(asset('sw.js'))).catch(function () {});
        });
    }
</script>
