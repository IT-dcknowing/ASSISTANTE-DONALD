<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover, interactive-widget=resizes-content">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#000000">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Donalde">
    <title>{{ isset($titre) ? $titre.' · ' : '' }}Donalde</title>
    <meta name="description" content="Donalde, assistante générale IA : un seul planning, un suivi dynamique, une plume.">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="icon" href="{{ asset('images/icone-onglet.png') }}?v=b2d9622" type="image/png">
    <link rel="apple-touch-icon" href="{{ asset('images/icone-apple.png') }}?v=b2d9622">
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @auth
    {{-- Préchargement au survol (Chromium) : navigation quasi instantanée. Les écrans à effet de bord en sont exclus. --}}
    <script type="speculationrules" nonce="{{ Vite::cspNonce() }}">
        {"prefetch": [{"where": {"and": [{"href_matches": "/*"}, {"not": {"href_matches": "/finances/comptes/*"}}, {"not": {"href_matches": "/{{ config('core.chemins.administration') }}/*"}}, {"not": {"href_matches": "/securite*"}}, {"not": {"href_matches": "/mes-connexions/reconnecter/*"}}, {"not": {"selector_matches": "[data-sans-prechargement]"}}]}, "eagerness": "moderate"}]}
    </script>
    @endauth
</head>
<body class="grille min-h-screen antialiased">
    {{ $slot }}

    <div class="fixed right-4 bottom-24 md:bottom-4 z-[70] flex flex-col gap-2 w-[min(380px,calc(100%-32px))]" id="toasts" data-zone="toasts" aria-live="polite">
        @if(session('succes'))
            <div class="toast t-ok" data-auto-close><x-core::icone nom="check" class="text-ok" /><span>{{ session('succes') }}</span></div>
        @endif
        @if(session('alerte'))
            <div class="toast t-alerte" data-auto-close><x-core::icone nom="alerte" class="text-alerte" /><span>{{ session('alerte') }}</span></div>
        @endif
    </div>
</body>
</html>
